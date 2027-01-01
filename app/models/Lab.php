<?php

class Lab
{
    private $db;
    private ?array $locationTreeCache = null;
    private $allowedLocsCache = false; // false = لم يُحسب بعد
    private static bool $schemaChecked = false;
    private static bool $locationsSynced = false;

    /** حقول مجموعة الأجهزة القابلة للحفظ */
    public const GROUP_FIELDS = [
        'device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network',
        'device_count', 'monitor_type', 'monitor_count', 'upgrade_status',
        'windows', 'software', 'notes', 'spec_id',
    ];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTables();
    }

    public function ensureTables(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        // فحص المخطط (CREATE/SHOW/INFORMATION_SCHEMA) بكل طلب ثقيل على
        // الاستضافة المشتركة: بعد نجاحه مرة، تخطاه ساعة داخل الجلسة.
        // الفشل ما ينحفظ نجاحاً، والجلسة الجديدة تعيد الفحص كامل.
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_lab_schema_checked_v2'] ?? 0)) < 3600) {
            return;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `labs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(190) NOT NULL,
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `location_id` INT NULL,
                `notes` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_lab_campus_name` (`campus`, `name`),
                KEY `idx_lab_location` (`location_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `lab_device_groups` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `lab_id` INT UNSIGNED NOT NULL,
                `device_type` VARCHAR(190) NOT NULL DEFAULT '',
                `cpu` VARCHAR(190) NOT NULL DEFAULT '',
                `gpu` VARCHAR(190) NOT NULL DEFAULT '',
                `ram` VARCHAR(100) NOT NULL DEFAULT '',
                `storage` VARCHAR(100) NOT NULL DEFAULT '',
                `psu` VARCHAR(100) NOT NULL DEFAULT '',
                `os` VARCHAR(190) NOT NULL DEFAULT '',
                `network` VARCHAR(100) NOT NULL DEFAULT '',
                `device_count` INT NOT NULL DEFAULT 0,
                `monitor_type` VARCHAR(190) NOT NULL DEFAULT '',
                `monitor_count` INT NOT NULL DEFAULT 0,
                `upgrade_status` VARCHAR(190) NOT NULL DEFAULT '',
                `windows` VARCHAR(190) NOT NULL DEFAULT '',
                `software` TEXT NULL,
                `notes` TEXT NULL,
                `spec_hash` CHAR(40) NOT NULL DEFAULT '',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_group_lab` (`lab_id`),
                UNIQUE KEY `uq_group_lab_hash` (`lab_id`, `spec_hash`),
                CONSTRAINT `fk_lab_group_lab` FOREIGN KEY (`lab_id`) REFERENCES `labs` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lab_device_groups' AND COLUMN_NAME = 'spec_id' LIMIT 1");
            if (!$this->db->single()) {
                $this->db->query("ALTER TABLE `lab_device_groups` ADD COLUMN `spec_id` INT UNSIGNED NULL");
                $this->db->execute();
            }
            $this->normalizePlaceholderGroups();
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_lab_schema_checked_v2'] = time();
            }
        } catch (Throwable $e) {
            error_log('[Lab::ensureTables] ' . $e->getMessage());
        }
    }

    /**
     * مجموعات محفوظة قبل V146 فيها نوع placeholder («/» ونحوها):
     * تُفرَّغ قيمها وتُعاد بصمتها، وإلا إعادة استيراد نفس الملف
     * تُدخل مجموعة مكررة بدل تحديث القائمة. الاصطدام بمجموعة
     * مطابقة بعد التطبيع يدمج بالأكبر عدداً (أعداد حصر لا تُجمع).
     */
    private function normalizePlaceholderGroups(): void
    {
        $placeholders = ['-', '/', '\\', '\\\\', 'n/a', 'na', 'none', 'null', 'غير محدد', 'لا يوجد'];
        $in = implode(', ', array_map(fn($i) => ':ph' . $i, array_keys($placeholders)));
        $this->db->query("SELECT * FROM lab_device_groups
                          WHERE LOWER(TRIM(device_type)) IN ({$in})
                             OR LOWER(TRIM(monitor_type)) IN ({$in})");
        foreach ($placeholders as $i => $v) {
            $this->db->bind(':ph' . $i, $v);
        }
        foreach ($this->db->resultSet() ?: [] as $row) {
            $g = self::normalizeGroup(get_object_vars($row));
            $hash = self::specHash($g);
            $this->db->query("SELECT * FROM lab_device_groups
                              WHERE lab_id = :lab AND spec_hash = :hash AND id <> :id LIMIT 1");
            $this->db->bind(':lab', (int)$row->lab_id);
            $this->db->bind(':hash', $hash);
            $this->db->bind(':id', (int)$row->id);
            $twin = $this->db->single();
            if ($twin) {
                $this->db->query("UPDATE lab_device_groups
                                  SET device_count = GREATEST(device_count, :dc),
                                      monitor_count = GREATEST(monitor_count, :mc)
                                  WHERE id = :id");
                $this->db->bind(':dc', (int)$row->device_count);
                $this->db->bind(':mc', (int)$row->monitor_count);
                $this->db->bind(':id', (int)$twin->id);
                $this->db->execute();
                $this->db->query("DELETE FROM lab_device_groups WHERE id = :id");
                $this->db->bind(':id', (int)$row->id);
                $this->db->execute();
            } else {
                $this->db->query("UPDATE lab_device_groups
                                  SET device_type = :dt, monitor_type = :mt, spec_hash = :hash
                                  WHERE id = :id");
                $this->db->bind(':dt', (string)$g['device_type']);
                $this->db->bind(':mt', (string)$g['monitor_type']);
                $this->db->bind(':hash', $hash);
                $this->db->bind(':id', (int)$row->id);
                $this->db->execute();
            }
        }
    }

    /** توحيد صيغ مواصفات المجموعة قبل الحفظ والبصمة (16G ram = 16GB) */
    public static function normalizeGroup(array $g): array
    {
        if (class_exists('DeviceSpec')) {
            $g = DeviceSpec::normalizeSpecFields($g);
        }
        foreach (['device_type', 'monitor_type'] as $f) {
            if (array_key_exists($f, $g)) {
                $v = trim(preg_replace('/\s+/u', ' ', (string)$g[$f]) ?? '');
                // قيم ناقصة بملفات الحصر («/» و«\\») تعني لا قيمة،
                // لا نوع جهاز أو شاشة اسمه شرطة مائلة يلوث الكتالوج
                $g[$f] = in_array(mb_strtolower($v),
                    ['', '-', '/', '\\', '\\\\', 'n/a', 'na', 'none', 'null', 'غير محدد', 'لا يوجد'], true)
                    ? '' : $v;
            }
        }
        return $g;
    }

    /** بصمة هوية المجموعة: المواصفات الأساسية بدون الأعداد والحالات المتغيرة */
    public static function specHash(array $g): string
    {
        $g = self::normalizeGroup($g);
        $parts = [];
        foreach (['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'monitor_type'] as $f) {
            $parts[] = mb_strtolower(trim((string)($g[$f] ?? '')));
        }
        return sha1(implode('|', $parts));
    }

    public function getAll(string $q = '', string $campus = '', ?array $allowedLocs = null): array
    {
        if ($allowedLocs !== null && $allowedLocs === []) {
            return [];
        }
        $where = [];
        $params = [];
        if ($q !== '') {
            $search = "(l.name LIKE :q OR l.campus LIKE :q OR EXISTS (
                SELECT 1 FROM lab_device_groups g2 WHERE g2.lab_id = l.id
                AND (g2.device_type LIKE :q OR g2.cpu LIKE :q)))";
            $params[':q'] = Database::likeContains($q);
            // بحث «مبنى G» يلقى الاسم المحفوظ «G - F1-8» والعكس
            if (class_exists('Location')) {
                foreach (Location::buildingSearchPrefixes($q) as $i => $prefix) {
                    $key = ':building_q_' . $i;
                    $search .= " OR l.name LIKE {$key} ESCAPE '\\\\'";
                    $params[$key] = Database::likeStartsWith($prefix . ' - ');
                }
            }
            $where[] = '(' . $search . ')';
        }
        if ($campus !== '') {
            $where[] = "l.campus = :campus";
            $params[':campus'] = $campus;
        }
        if ($allowedLocs !== null) {
            $placeholders = [];
            foreach (array_values(array_unique(array_map('intval', $allowedLocs))) as $i => $lid) {
                $placeholders[] = ':loc_' . $i;
                $params[':loc_' . $i] = $lid;
            }
            $where[] = "l.location_id IN (" . implode(',', $placeholders) . ")";
        }
        $sql = "SELECT l.*,
                       loc.name_ar AS location_name,
                       COUNT(g.id) AS groups_count,
                       COALESCE(SUM(g.device_count), 0) AS devices_total,
                       COALESCE(SUM(g.monitor_count), 0) AS monitors_total
                FROM labs l
                LEFT JOIN locations loc ON loc.id = l.location_id
                LEFT JOIN lab_device_groups g ON g.lab_id = l.id"
            . ($where ? " WHERE " . implode(' AND ', $where) : "")
            . " GROUP BY l.id ORDER BY l.campus ASC, l.name ASC";
        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            // locations قد لا تكون موجودة في بعض النسخ: أعد المحاولة بدونها
            try {
                $sql2 = str_replace(
                    ["loc.name_ar AS location_name,", "LEFT JOIN locations loc ON loc.id = l.location_id"],
                    ["NULL AS location_name,", ""],
                    $sql
                );
                $this->db->query($sql2);
                foreach ($params as $k => $v) {
                    $this->db->bind($k, $v);
                }
                return $this->db->resultSet() ?: [];
            } catch (Throwable $e2) {
                error_log('[Lab::getAll] ' . $e2->getMessage());
                return [];
            }
        }
    }

    public function getCampuses(?array $allowedLocs = null): array
    {
        if ($allowedLocs !== null && $allowedLocs === []) {
            return [];
        }
        try {
            $sql = "SELECT DISTINCT campus FROM labs WHERE campus <> ''";
            $params = [];
            if ($allowedLocs !== null) {
                $placeholders = [];
                foreach (array_values(array_unique(array_map('intval', $allowedLocs))) as $i => $lid) {
                    $placeholders[] = ':loc_' . $i;
                    $params[':loc_' . $i] = $lid;
                }
                $sql .= " AND location_id IN (" . implode(',', $placeholders) . ")";
            }
            $sql .= " ORDER BY campus ASC";
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return array_map(fn($r) => (string)$r->campus, $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getById(int $id)
    {
        $this->db->query("SELECT l.*, loc.name_ar AS location_name,
                                 (SELECT COALESCE(SUM(device_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS devices_total,
                                 (SELECT COALESCE(SUM(monitor_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS monitors_total
                          FROM labs l LEFT JOIN locations loc ON loc.id = l.location_id
                          WHERE l.id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        try {
            return $this->db->single();
        } catch (Throwable $e) {
            $this->db->query("SELECT l.*, NULL AS location_name,
                                     (SELECT COALESCE(SUM(device_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS devices_total,
                                     (SELECT COALESCE(SUM(monitor_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS monitors_total
                              FROM labs l WHERE l.id = :id LIMIT 1");
            $this->db->bind(':id', $id);
            return $this->db->single();
        }
    }

    /**
     * هوية اسم معمل: [المبنى الموحد، الاسم النظيف]. «G - F1-8»
     * و«مبنى G - F1-8» و«g - f1-8» كلها مبنى G + F1-8،
     * و«أ - معمل 101» مبنى أ + معمل 101.
     */
    public static function normalizeIdentity(string $name): array
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if ($name === '' || !class_exists('Location')) {
            return ['', $name];
        }
        return Location::parseBuildingPrefix($name);
    }

    /**
     * الاسم المحفوظ الموحد لمعمل، مع مبنى من عمود استيراد عند وجوده.
     * مبنى الحرف الواحد يبقى بصيغته الأصلية المختصرة داخل اسم المعمل
     * («G - F1-8» و«أ - معمل 101») بينما عرضه بالشجرة «مبنى G/أ»،
     * فلا تتكرر المعامل القائمة عند إعادة الاستيراد بصيغة «مبنى G».
     */
    public static function canonicalName(string $name, string $building = ''): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $building = trim(preg_replace('/\s+/u', ' ', $building) ?? $building);
        if ($name === '') {
            return '';
        }
        [$prefixBuilding, $cleanName] = self::normalizeIdentity($name);
        if ($building !== '') {
            $normalizedBuilding = class_exists('Location')
                ? Location::normalizeBuildingName($building)
                : $building;
            if ($prefixBuilding !== ''
                && class_exists('Location')
                && Location::buildingNamesMatch($prefixBuilding, $normalizedBuilding)) {
                return self::canonicalName($name);
            }
            // لا بادئة بالاسم، أو بادئة متعارضة مع عمود المبنى: نسبق
            // عمود المبنى مثل الصيغة القديمة بدل حذف أيٍّ منهما تخميناً.
            $displayBuilding = self::buildingDisplayPrefix($building, $normalizedBuilding);
            return $displayBuilding . ' - ' . $name;
        }
        if ($prefixBuilding !== ''
            && preg_match('/^مبن[يى]\s+([A-Za-z]|[\x{0621}-\x{063A}\x{0641}-\x{064A}])$/u', $prefixBuilding, $m)) {
            $letter = preg_match('/^[A-Za-z]$/', $m[1]) ? strtoupper($m[1]) : $m[1];
            return $letter . ' - ' . $cleanName;
        }
        return $name;
    }

    /** بادئة المبنى كما تُكتب داخل اسم المعمل المحفوظ */
    private static function buildingDisplayPrefix(string $rawBuilding, string $normalizedBuilding): string
    {
        if (preg_match('/^مبن[يى]\s+([A-Za-z]|[\x{0621}-\x{063A}\x{0641}-\x{064A}])$/u', $normalizedBuilding, $m)) {
            return preg_match('/^[A-Za-z]$/', $m[1]) ? strtoupper($m[1]) : $m[1];
        }
        if (preg_match('/^\d+(?:\.0+)?$/', trim($rawBuilding))) {
            return $normalizedBuilding;
        }
        return trim($rawBuilding);
    }

    /** مفتاح مطابقة هوية معمل بدون حساسية لصيغة المبنى أو حالة الأحرف */
    private static function identityKey(string $name): string
    {
        [$building, $cleanName] = self::normalizeIdentity($name);
        $buildingKey = ($building !== '' && class_exists('Location'))
            ? Location::buildingKey($building)
            : mb_strtolower(trim($building));
        $cleanKey = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $cleanName) ?? $cleanName));
        return $buildingKey . '|' . $cleanKey;
    }

    public function findByCampusName(string $campus, string $name)
    {
        $campus = trim($campus);
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        [, $cleanName] = self::normalizeIdentity($name);
        $suffix = class_exists('Database')
            ? Database::likeContains($cleanName)
            : '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $cleanName) . '%';
        $this->db->query("SELECT * FROM labs
                          WHERE campus = :c
                            AND (name = :n OR name LIKE :suffix ESCAPE '\\\\')
                          ORDER BY id ASC");
        $this->db->bind(':c', $campus);
        $this->db->bind(':n', $name);
        $this->db->bind(':suffix', $suffix);
        $targetKey = self::identityKey($name);
        $matches = [];
        foreach ($this->db->resultSet() ?: [] as $row) {
            if (self::identityKey((string)($row->name ?? '')) === $targetKey) {
                $matches[] = $row;
            }
        }
        if ($matches === []) {
            return null;
        }
        $canonical = self::canonicalName($name);
        usort($matches, function ($a, $b) use ($name, $canonical) {
            $score = function ($r) use ($name, $canonical) {
                $rowName = trim((string)($r->name ?? ''));
                return [
                    $rowName === $canonical ? 0 : ($rowName === $name ? 1 : 2),
                    (int)$r->id,
                ];
            };
            return $score($a) <=> $score($b);
        });
        return $matches[0];
    }

    /**
     * مطابقة معمل عند الاستيراد: الهوية الكاملة أولاً (مبنى + اسم)،
     * فإن لم توجد والهدف له مبنى، معمل قائم بنفس الاسم النظيف وبلا
     * مبنى بنفس المقر يُتبنّى ويُنقل لمبناه بدل إنشاء نسخة مكررة
     * وترك القديم تحت «دون مبنى» (حصر استُورد وعمود مبناه بعنوان
     * «ح» التسلسلي فتُجاهل). التبنّي لوحيد لا لبس فيه فقط: معملان
     * بنفس الاسم بلا مبنى لا يُخمَّن أيهما المقصود. معمل قائم بمبنى
     * مختلف لا يُسرق أبداً، فرقم المعمل نفسه بمبنيين معملان.
     */
    public function findForImport(string $campus, string $name)
    {
        $exact = $this->findByCampusName($campus, $name);
        if ($exact) {
            return $exact;
        }
        [$building, $cleanName] = self::normalizeIdentity($name);
        if ($building === '' || $cleanName === '') {
            return null;
        }
        $suffix = class_exists('Database')
            ? Database::likeContains($cleanName)
            : '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $cleanName) . '%';
        $this->db->query("SELECT * FROM labs
                          WHERE campus = :c AND name LIKE :suffix ESCAPE '\\\\'
                          ORDER BY id ASC");
        $this->db->bind(':c', trim($campus));
        $this->db->bind(':suffix', $suffix);
        $cleanKey = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $cleanName) ?? $cleanName));
        $candidates = [];
        foreach ($this->db->resultSet() ?: [] as $row) {
            [$rowBuilding, $rowClean] = self::normalizeIdentity((string)($row->name ?? ''));
            if ($rowBuilding === ''
                && mb_strtolower(trim(preg_replace('/\s+/u', ' ', $rowClean) ?? $rowClean)) === $cleanKey) {
                $candidates[] = $row;
            }
        }
        return count($candidates) === 1 ? $candidates[0] : null;
    }

    /** إعادة تسمية معمل عند تبنّيه بالاستيراد، بمعرفه ومجموعاته وروابطه */
    public function renameForImport(int $id, string $name): bool
    {
        $this->db->query("UPDATE labs SET name = :name WHERE id = :id");
        $this->db->bind(':name', trim($name));
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function create(array $data): int
    {
        $this->db->query("INSERT INTO labs (name, campus, location_id, notes)
                          VALUES (:name, :campus, :loc, :notes)");
        $this->db->bind(':name', trim((string)$data['name']));
        $this->db->bind(':campus', trim((string)($data['campus'] ?? '')));
        $loc = (int)($data['location_id'] ?? 0);
        $this->db->bind(':loc', $loc > 0 ? $loc : null);
        $notes = trim((string)($data['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $this->db->query("UPDATE labs SET name = :name, campus = :campus,
                                 location_id = :loc, notes = :notes
                          WHERE id = :id");
        $this->db->bind(':name', trim((string)$data['name']));
        $this->db->bind(':campus', trim((string)($data['campus'] ?? '')));
        $loc = (int)($data['location_id'] ?? 0);
        $this->db->bind(':loc', $loc > 0 ? $loc : null);
        $notes = trim((string)($data['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function delete(int $id): bool
    {
        // المجموعات تُحذف تلقائياً عبر ON DELETE CASCADE
        $this->db->query("DELETE FROM labs WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    // ---------- مزامنة المعامل مع صفحة المواقع ----------

    private function locationRow(int $id)
    {
        if ($id <= 0) return null;
        $this->db->query("SELECT * FROM locations WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }

    /** موقع المقر الرئيسي: يُوجد بالاسم أو يُنشأ بنوع College */
    private function ensureCampusLocation(string $campus): ?int
    {
        $campus = trim($campus);
        if ($campus === '') return null;
        $this->db->query("SELECT id FROM locations
                          WHERE TRIM(name_ar) = :n AND (parent_id IS NULL OR parent_id = 0)
                          ORDER BY id ASC LIMIT 1");
        $this->db->bind(':n', $campus);
        $row = $this->db->single();
        if ($row) return (int)$row->id;
        $this->db->query("INSERT INTO locations (name_ar, name_en, type, parent_id)
                          VALUES (:n, '', 'College', NULL)");
        $this->db->bind(':n', $campus);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    /**
     * مزامنة معمل واحد مع المواقع: مقر ← مبنى ← معمل.
     * المبنى يُستخرج من بادئة اسم المعمل («مبنى 3 - معمل 101»)
     * لأن جدول المعامل ما فيه حقل مبنى. عقدة المعمل تبقى
     * بمعرفها ومراجعها وتنتقل تحت مبناها باسم نظيف.
     * يعيد معرف الموقع المرتبط أو null عند تعذر المزامنة.
     */
    public function syncLocation(int $labId, bool $allowMergeDuplicateBuildings = false): ?int
    {
        try {
            $this->db->query("SELECT * FROM labs WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $labId);
            $lab = $this->db->single();
            if (!$lab) return null;
            $campusId = $this->ensureCampusLocation((string)($lab->campus ?? ''));
            $fullName = trim((string)$lab->name);
            $building = '';
            $name = $fullName;
            if (class_exists('Location')) {
                [$building, $name] = Location::parseBuildingPrefix($fullName);
            }
            $parentId = ($building !== '' && class_exists('Location'))
                ? (new Location())->ensureBuildingLocation($campusId, $building, $allowMergeDuplicateBuildings)
                : $campusId;

            $loc = $this->locationRow((int)($lab->location_id ?? 0));
            if (!$loc) {
                // مطابقة بديلة: الاسم النظيف تحت المبنى، أو الاسم
                // القديم الكامل تحت المقر (قبل شجرة المباني)، بشرط ألا
                // تكون العقدة مرتبطة بمعمل ثانٍ.
                foreach ([[$name, $parentId], [$fullName, $campusId], [$fullName, $parentId], [$name, $campusId]] as [$tryName, $tryParent]) {
                    $this->db->query("SELECT l.* FROM locations l
                                      WHERE TRIM(l.name_ar) = :n AND l.type = 'Lab'
                                        AND ((l.parent_id IS NULL AND :p1 IS NULL) OR l.parent_id = :p2)
                                        AND NOT EXISTS (
                                          SELECT 1 FROM labs other
                                          WHERE other.location_id = l.id AND other.id <> :lid
                                        )
                                      ORDER BY l.id ASC LIMIT 1");
                    $this->db->bind(':n', $tryName);
                    $this->db->bind(':p1', $tryParent);
                    $this->db->bind(':p2', $tryParent);
                    $this->db->bind(':lid', $labId);
                    $loc = $this->db->single() ?: null;
                    if ($loc) break;
                }
            }
            if ($loc) {
                $this->db->query("SELECT id FROM labs
                                  WHERE location_id = :loc AND id <> :lid
                                  ORDER BY id ASC LIMIT 1");
                $this->db->bind(':loc', (int)$loc->id);
                $this->db->bind(':lid', $labId);
                $otherOwner = $this->db->single();
                if ($otherOwner && (int)$otherOwner->id < $labId) {
                    $loc = null;
                }
            }
            if ($loc) {
                $locId = (int)$loc->id;
                if (trim((string)$loc->name_ar) !== $name
                    || (string)($loc->type ?? '') !== 'Lab'
                    || (int)($loc->parent_id ?? 0) !== (int)($parentId ?? 0)) {
                    $this->db->query("UPDATE locations SET name_ar = :n, type = 'Lab', parent_id = :p
                                      WHERE id = :id");
                    $this->db->bind(':n', $name);
                    $this->db->bind(':p', $parentId);
                    $this->db->bind(':id', $locId);
                    $this->db->execute();
                }
            } else {
                $this->db->query("INSERT INTO locations (name_ar, name_en, type, parent_id)
                                  VALUES (:n, '', 'Lab', :p)");
                $this->db->bind(':n', $name);
                $this->db->bind(':p', $parentId);
                $this->db->execute();
                $locId = (int)$this->db->lastInsertId();
            }
            if ((int)($lab->location_id ?? 0) !== $locId) {
                $this->db->query("UPDATE labs SET location_id = :loc WHERE id = :id");
                $this->db->bind(':loc', $locId);
                $this->db->bind(':id', $labId);
                $this->db->execute();
            }
            return $locId;
        } catch (Throwable $e) {
            error_log('[Lab::syncLocation] ' . $e->getMessage());
            return null;
        }
    }

    /** ربط/تحديث كل المعامل القائمة مرة واحدة بالطلب (idempotent) */
    public function syncAllLocations(): void
    {
        if (self::$locationsSynced) return;
        if (!class_exists('Location') || !Location::canMaintainBuildingTree()) return;
        self::$locationsSynced = true;
        try {
            $this->db->query("SELECT id FROM labs ORDER BY id ASC");
            foreach ($this->db->resultSet() ?: [] as $r) {
                $this->syncLocation((int)$r->id, true);
            }
        } catch (Throwable $e) {
            error_log('[Lab::syncAllLocations] ' . $e->getMessage());
        }
    }

    /** هل الموقع مرتبط بأصول/قطع/أبناء يمنعون حذفه؟ */
    public function locationInUse(int $locId): bool
    {
        if ($locId <= 0) return false;
        foreach ([
            "SELECT 1 FROM locations WHERE parent_id = :id LIMIT 1",
            "SELECT 1 FROM assets WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM spare_parts WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM parts WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM labs WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM stocktake_sessions WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM role_location_scopes WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM spare_movements WHERE location_id = :id LIMIT 1",
        ] as $sql) {
            try {
                $this->db->query($sql);
                $this->db->bind(':id', $locId);
                if ($this->db->single()) return true;
            } catch (Throwable $e) {
                // جدول غير موجود بهذه النسخة: تجاهل
            }
        }
        return false;
    }

    /** حذف موقع المعمل إن لم يكن مستخدماً، وإلا إبقاؤه منفك الربط */
    public function deleteSyncedLocation(?int $locId): bool
    {
        if (!$locId || $locId <= 0 || $this->locationInUse($locId)) return false;
        try {
            foreach (['locations_permissions', 'locations_audit'] as $tbl) {
                try {
                    $this->db->query("DELETE FROM {$tbl} WHERE location_id = :id");
                    $this->db->bind(':id', $locId);
                    $this->db->execute();
                } catch (Throwable $e) {}
            }
            $this->db->query("DELETE FROM locations WHERE id = :id AND type = 'Lab'");
            $this->db->bind(':id', $locId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[Lab::deleteSyncedLocation] ' . $e->getMessage());
            return false;
        }
    }

    /** خريطة موقع => [lab_id, devices] لعرضها بصفحة المواقع */
    public function labInfoByLocation(): array
    {
        $out = [];
        try {
            $this->db->query("SELECT l.id AS lab_id, l.location_id,
                                     COALESCE(SUM(g.device_count),0) AS devices,
                                     COALESCE(SUM(g.monitor_count),0) AS monitors
                              FROM labs l LEFT JOIN lab_device_groups g ON g.lab_id = l.id
                              WHERE l.location_id IS NOT NULL
                              GROUP BY l.id, l.location_id");
            foreach ($this->db->resultSet() ?: [] as $r) {
                $out[(int)$r->location_id] = [
                    'lab_id' => (int)$r->lab_id,
                    'devices' => (int)$r->devices,
                    'monitors' => (int)$r->monitors,
                ];
            }
        } catch (Throwable $e) {}
        return $out;
    }

    // ---------- مجموعات الأجهزة ----------

    public function getGroups(int $labId): array
    {
        $this->db->query("SELECT * FROM lab_device_groups WHERE lab_id = :id
                          ORDER BY device_count DESC, device_type ASC, id ASC");
        $this->db->bind(':id', $labId);
        return $this->db->resultSet() ?: [];
    }

    /**
     * مجموعات عدة معامل باستعلام واحد (لبطاقات التفاصيل القابلة للتوسيع
     * بقائمة المعامل، بدون N+1). ترجع خريطة lab_id => [مجموعات].
     */
    public function getGroupsForLabs(array $labIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $labIds), fn($v) => $v > 0)));
        if (!$ids) {
            return [];
        }
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $placeholders[] = ':lab' . $i;
        }
        try {
            $this->db->query("SELECT * FROM lab_device_groups
                              WHERE lab_id IN (" . implode(',', $placeholders) . ")
                              ORDER BY device_count DESC, device_type ASC, id ASC");
            foreach ($ids as $i => $id) {
                $this->db->bind(':lab' . $i, $id);
            }
            $out = [];
            foreach ($this->db->resultSet() ?: [] as $g) {
                $out[(int)$g->lab_id][] = $g;
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[Lab::getGroupsForLabs] ' . $e->getMessage());
            return [];
        }
    }

    public function getGroupById(int $id)
    {
        $this->db->query("SELECT * FROM lab_device_groups WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    private function bindGroup(array $g): void
    {
        $g = self::normalizeGroup($g);
        foreach (self::GROUP_FIELDS as $f) {
            if ($f === 'spec_id') {
                $sid = (int)($g[$f] ?? 0);
                $this->db->bind(':' . $f, $sid > 0 ? $sid : null);
            } elseif ($f === 'device_count' || $f === 'monitor_count') {
                $this->db->bind(':' . $f, max(0, (int)($g[$f] ?? 0)));
            } elseif ($f === 'software' || $f === 'notes') {
                $v = trim((string)($g[$f] ?? ''));
                $this->db->bind(':' . $f, $v !== '' ? $v : null);
            } else {
                $this->db->bind(':' . $f, mb_substr(trim((string)($g[$f] ?? '')), 0, 190));
            }
        }
        $this->db->bind(':spec_hash', self::specHash($g));
    }

    public function addGroup(int $labId, array $g): int
    {
        $cols = implode(', ', self::GROUP_FIELDS);
        $vals = ':' . implode(', :', self::GROUP_FIELDS);
        $this->db->query("INSERT INTO lab_device_groups (lab_id, {$cols}, spec_hash)
                          VALUES (:lab_id, {$vals}, :spec_hash)
                          ON DUPLICATE KEY UPDATE
                            device_count = VALUES(device_count),
                            monitor_count = VALUES(monitor_count),
                            upgrade_status = VALUES(upgrade_status),
                            windows = VALUES(windows),
                            software = VALUES(software),
                            notes = VALUES(notes),
                            spec_id = COALESCE(VALUES(spec_id), spec_id),
                            id = LAST_INSERT_ID(id)");
        $this->db->bind(':lab_id', $labId);
        $this->bindGroup($g);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    public function updateGroup(int $id, array $g): bool
    {
        $sets = implode(', ', array_map(fn($f) => "{$f} = :{$f}", self::GROUP_FIELDS));
        $this->db->query("UPDATE lab_device_groups SET {$sets}, spec_hash = :spec_hash WHERE id = :id");
        $this->bindGroup($g);
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function deleteGroup(int $id): bool
    {
        $this->db->query("DELETE FROM lab_device_groups WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    /** تعديل سريع لعدد الأجهزة (+1/-1) بدون النزول تحت الصفر */
    public function adjustGroupCount(int $id, int $delta): ?int
    {
        $this->db->query("UPDATE lab_device_groups
                          SET device_count = GREATEST(0, device_count + :d)
                          WHERE id = :id");
        $this->db->bind(':d', $delta);
        $this->db->bind(':id', $id);
        $this->db->execute();
        $g = $this->getGroupById($id);
        return $g ? (int)$g->device_count : null;
    }

    /** كل المجموعات مع بيانات معملها (للتصدير)، بنطاق مواقع اختياري */
    public function getAllGroupsWithLab(?array $allowedLocs = null): array
    {
        if ($allowedLocs !== null && $allowedLocs === []) {
            return [];
        }
        try {
            $where = '';
            $params = [];
            if ($allowedLocs !== null) {
                $placeholders = [];
                foreach (array_values(array_unique(array_map('intval', $allowedLocs))) as $i => $lid) {
                    $placeholders[] = ':loc_' . $i;
                    $params[':loc_' . $i] = $lid;
                }
                $where = " WHERE l.location_id IN (" . implode(',', $placeholders) . ")";
            }
            $this->db->query("SELECT l.campus, l.name AS lab_name, l.location_id AS lab_location_id, g.*
                              FROM labs l
                              LEFT JOIN lab_device_groups g ON g.lab_id = l.id"
                              . $where
                              . " ORDER BY l.campus ASC, l.name ASC, g.id ASC");
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    // ---------- نطاق مواقع المعامل (نفس منطق القاعات) ----------

    private function locationTree(): array
    {
        // كاش بطلب واحد: فحص وجهة كل قاعة/معمل بالاستيراد ما يعيد
        // قراءة الشجرة كل مرة. عقدة تنشأ أثناء الطلب ما تدخل الكاش،
        // وفحص النطاق عليها يبقى مقفلاً لا مفتوحاً.
        if ($this->locationTreeCache !== null) {
            return $this->locationTreeCache;
        }
        try {
            $this->db->query("SELECT id, parent_id, name_ar, type FROM locations");
            $this->locationTreeCache = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            $this->locationTreeCache = [];
        }
        return $this->locationTreeCache;
    }

    /** معرف موقع مقر موجود بالاسم (بدون إنشاء) — لفحص النطاق قبل الحفظ */
    public function campusLocationId(string $campus): ?int
    {
        $campus = trim($campus);
        if ($campus === '') return null;
        try {
            $this->db->query("SELECT id FROM locations
                              WHERE TRIM(name_ar) = :n AND (parent_id IS NULL OR parent_id = 0)
                              ORDER BY id ASC LIMIT 1");
            $this->db->bind(':n', $campus);
            $row = $this->db->single();
            return $row ? (int)$row->id : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** هل داخل هذا المقر أي موقع مصرح (المقر نفسه أو مبنى/معمل تحته)؟ */
    public function campusHasAllowedLocation(string $campus, array $allowedLocs): bool
    {
        $campusLocId = $this->campusLocationId($campus);
        if ($campusLocId === null || $allowedLocs === []) {
            return false;
        }
        $allowed = array_map('intval', $allowedLocs);
        if (in_array($campusLocId, $allowed, true)) {
            return true;
        }
        $children = [];
        foreach ($this->locationTree() as $loc) {
            $children[(int)($loc->parent_id ?? 0)][] = (int)$loc->id;
        }
        $queue = [$campusLocId];
        $seen = [];
        while ($queue) {
            $cur = (int)array_shift($queue);
            if (isset($seen[$cur])) continue;
            $seen[$cur] = true;
            if (in_array($cur, $allowed, true)) return true;
            foreach ($children[$cur] ?? [] as $child) $queue[] = $child;
        }
        return false;
    }

    /**
     * مواقع معامل تدخل بنطاق مبنى: موقع المعمل فرع مباشر للمقر،
     * فإذا كان جذر النطاق مبنى نطابق اسمه مع اسم المعمل المركّب
     * («مبنى X - معمل Y») داخل نفس المقر، مثل قاعات المبنى.
     */
    public function labLocationIdsForBuildingScope(array $rootIds): array
    {
        $rootIds = array_values(array_filter(array_map('intval', $rootIds), fn($id) => $id > 0));
        if ($rootIds === []) return [];
        $byId = [];
        foreach ($this->locationTree() as $loc) {
            $byId[(int)$loc->id] = $loc;
        }
        $buildingScopes = [];
        foreach ($rootIds as $rootId) {
            $node = $byId[$rootId] ?? null;
            if (!$node || (int)($node->parent_id ?? 0) <= 0
                || in_array((string)($node->type ?? ''), ['Lab', 'Classroom'], true)) {
                continue;
            }
            $cur = $node;
            $guard = 0;
            while ((int)($cur->parent_id ?? 0) > 0 && isset($byId[(int)$cur->parent_id]) && $guard++ < 20) {
                $cur = $byId[(int)$cur->parent_id];
            }
            $buildingScopes[] = [trim((string)$cur->name_ar), trim((string)$node->name_ar)];
        }
        if ($buildingScopes === []) return [];
        $out = [];
        try {
            $this->db->query("SELECT location_id, campus, name FROM labs WHERE location_id IS NOT NULL");
            foreach ($this->db->resultSet() ?: [] as $lab) {
                foreach ($buildingScopes as [$campusName, $buildingName]) {
                    $labBuilding = '';
                    if (class_exists('Location')) {
                        [$labBuilding] = Location::parseBuildingPrefix(trim((string)$lab->name));
                    }
                    if (trim((string)$lab->campus) === $campusName && $buildingName !== ''
                        && $labBuilding !== ''
                        && Location::buildingNamesMatch($labBuilding, $buildingName)) {
                        $out[] = (int)$lab->location_id;
                        break;
                    }
                }
            }
        } catch (Throwable $e) {}
        return array_values(array_unique($out));
    }

    /**
     * نطاق مواقع المعامل للمستخدم الحالي: null = الكل (كل المواقع،
     * ووضع «عهدتي فقط» own فلا يخفي المعامل مثل القاعات) |
     * [] = لا شيء | [ids] = مواقع محددة وفروعها + معامل مبنى مصرح.
     * فشل قراءة النطاق يغلق لا يفتح.
     */
    public function allowedLocationIdsForCurrentUser(): ?array
    {
        if ($this->allowedLocsCache !== false) {
            return $this->allowedLocsCache;
        }
        $result = $this->computeAllowedLocationIdsForCurrentUser();
        $this->allowedLocsCache = $result;
        return $result;
    }

    private function computeAllowedLocationIdsForCurrentUser(): ?array
    {
        if ((function_exists('isSuperAdmin') && isSuperAdmin()) || !class_exists('RolePermission')) {
            return null;
        }
        try {
            $role = function_exists('normalizedUserRole')
                ? normalizedUserRole()
                : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user'));
            $scope = (new RolePermission())->getRoleScope((string)$role);
        } catch (Throwable $e) {
            return [];
        }
        if (($scope['mode'] ?? 'all') !== 'locations') {
            return null;
        }
        $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowed === null) {
            return null;
        }
        if ($allowed === []) {
            return [];
        }
        $extra = $this->labLocationIdsForBuildingScope($scope['location_ids'] ?? []);
        return array_values(array_unique(array_merge(array_map('intval', $allowed), $extra)));
    }

    /** هل المعمل داخل نطاق مواقع المستخدم الحالي؟ */
    public function labInCurrentScope($lab): bool
    {
        $allowed = $this->allowedLocationIdsForCurrentUser();
        if ($allowed === null) return true;
        if ($allowed === [] || !$lab) return false;
        $allowed = array_map('intval', $allowed);
        $locId = (int)($lab->location_id ?? 0);
        if ($locId > 0 && in_array($locId, $allowed, true)) return true;
        // معمل لم يُزامن بعد: يكفي أن مقرّه نفسه مصرح به كاملاً
        $campusLocId = $this->campusLocationId((string)($lab->campus ?? ''));
        return $locId <= 0 && $campusLocId !== null && in_array($campusLocId, $allowed, true);
    }

    /**
     * وجهة كتابة معمل (إنشاء/نقل/استيراد) داخل النطاق بدقة المبنى:
     * المبنى من بادئة اسم المعمل. يكفي المقر كله مصرحاً، أو عقدة
     * نفس المبنى تحت نفس المقر مصرحة — نطاق مبنى 1 لا يفتح
     * مبنى 19 بنفس المقر. معمل قائم موقعه مصرح ويبقى بنفس مقره
     * ومبناه يمر حتى لو النطاق على معامله بعينه.
     */
    public function labWriteDestinationInScope(string $campus, string $labName, $existing = null): bool
    {
        $allowed = $this->allowedLocationIdsForCurrentUser();
        if ($allowed === null) {
            return true;
        }
        if ($allowed === []) {
            return false;
        }
        $allowed = array_map('intval', $allowed);
        $building = '';
        if (class_exists('Location')) {
            [$building] = Location::parseBuildingPrefix(trim($labName));
        }
        if ($existing) {
            $existingBuilding = '';
            if (class_exists('Location')) {
                [$existingBuilding] = Location::parseBuildingPrefix(trim((string)($existing->name ?? '')));
            }
            $existingLoc = (int)($existing->location_id ?? 0);
            if ($existingLoc > 0 && in_array($existingLoc, $allowed, true)
                && trim((string)($existing->campus ?? '')) === trim($campus)
                && (class_exists('Location')
                    ? Location::buildingNamesMatch($existingBuilding, $building)
                        || ($existingBuilding === '' && $building === '')
                    : $existingBuilding === $building)) {
                return true;
            }
        }
        $campusLocId = $this->campusLocationId($campus);
        if ($campusLocId === null) {
            return false;
        }
        if (in_array($campusLocId, $allowed, true)) {
            return true;
        }
        if ($building === '' || !class_exists('Location')) {
            return false;
        }
        $byId = [];
        $children = [];
        foreach ($this->locationTree() as $loc) {
            $byId[(int)$loc->id] = $loc;
            $children[(int)($loc->parent_id ?? 0)][] = (int)$loc->id;
        }
        $queue = $children[$campusLocId] ?? [];
        $seen = [];
        while ($queue) {
            $cur = (int)array_shift($queue);
            if (isset($seen[$cur])) continue;
            $seen[$cur] = true;
            foreach ($children[$cur] ?? [] as $child) $queue[] = $child;
            $node = $byId[$cur] ?? null;
            if (!$node || in_array((string)($node->type ?? ''), ['Classroom', 'Lab'], true)
                || !Location::buildingNamesMatch(trim((string)$node->name_ar), $building)) {
                continue;
            }
            $walk = $node;
            $guard = 0;
            while ($walk && $guard++ < 20) {
                if (in_array((int)$walk->id, $allowed, true)) {
                    return true;
                }
                if ((int)$walk->id === $campusLocId) break;
                $walk = $byId[(int)($walk->parent_id ?? 0)] ?? null;
            }
        }
        return false;
    }

    /** هل يقدر المستخدم ينشئ/ينقل/يستورد معملاً بهذا المقر ضمن نطاقه؟ */
    public function campusInCurrentScope(string $campus): bool
    {
        $allowed = $this->allowedLocationIdsForCurrentUser();
        if ($allowed === null) return true;
        if ($allowed === []) return false;
        return $this->campusHasAllowedLocation($campus, $allowed);
    }
}
