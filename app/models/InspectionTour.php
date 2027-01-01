<?php

/**
 * الجولات الميدانية الدورية للمعامل والقاعات الدراسية.
 * أي موظف عنده صلاحية تعديل المعامل/القاعات يقدر يبدأ جولة،
 * واسم المشرف ينحفظ تلقائياً من حسابه (مو اسم ثابت).
 * الجداول تنشأ تلقائياً مثل بقية الوحدات.
 */
class InspectionTour
{
    private $db;
    private static bool $schemaChecked = false;

    /** بنود فحص القاعة بالترتيب (نفس بنود ملف الجولة + ستارة العرض وحاسب المعلم) */
    public const CLASSROOM_ITEMS = [
        'cleanliness', 'air_conditioning', 'lighting', 'student_chairs',
        'projector', 'board', 'projection_screen', 'teacher_computer',
    ];

    /** بنود فحص المعمل بالترتيب */
    public const LAB_ITEMS = [
        'devices', 'monitors', 'network', 'projector',
        'cleanliness', 'air_conditioning', 'lighting',
    ];

    public const STATUSES = [
        'pending', 'working', 'needs_maintenance', 'missing', 'damaged',
        'needs_cleaning', 'very_dirty', 'weak', 'not_working',
        'partially_not_working', 'slow', 'good', 'some_damaged',
        'some_missing', 'shortage', 'needs_repair', 'broken', 'torn',
    ];

    /** حالات تستاهل بلاغ صيانة */
    public const BAD_STATUSES = [
        'needs_maintenance', 'missing', 'damaged', 'needs_cleaning',
        'very_dirty', 'weak', 'not_working', 'partially_not_working', 'slow',
        'some_damaged', 'some_missing', 'shortage', 'needs_repair',
        'broken', 'torn',
    ];

    /** حالات شديدة ترفع أولوية بلاغ الجولة */
    public const SEVERE_STATUSES = ['missing', 'damaged', 'very_dirty', 'not_working', 'broken', 'torn'];

    /** بنود فحص المستودع بالترتيب */
    public const WAREHOUSE_ITEMS = [
        'shelves', 'storage_cabinets', 'boxes', 'computer', 'printer',
        'cleanliness', 'air_conditioning', 'lighting',
    ];

    /** بنود فحص المكتب بالترتيب */
    public const OFFICE_ITEMS = [
        'office_desk', 'office_chair', 'meeting_table', 'meeting_chairs',
        'computer', 'printer', 'telephone', 'display_screen',
        'cleanliness', 'air_conditioning', 'lighting',
    ];

    /** أنواع الجولة: both = قاعات+معامل (قديم)، وwarehouses_offices مستودعات ومكاتب */
    public const PLACE_TYPES = ['classroom', 'lab', 'both', 'warehouses_offices'];

    /** أنواع أماكن البنود */
    public const ITEM_PLACE_TYPES = ['classroom', 'lab', 'warehouse', 'office'];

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
            && (time() - (int)($_SESSION['_inspection_schema_checked'] ?? 0)) < 3600) {
            return;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `inspection_tours` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `place_type` VARCHAR(20) NOT NULL DEFAULT 'classroom',
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `building` VARCHAR(190) NOT NULL DEFAULT '',
                `supervisor_id` INT UNSIGNED NULL,
                `supervisor_name` VARCHAR(190) NOT NULL DEFAULT '',
                `coordinator_name` VARCHAR(190) NOT NULL DEFAULT '',
                `coordinator_approved` TINYINT(1) NOT NULL DEFAULT 0,
                `status` VARCHAR(20) NOT NULL DEFAULT 'in_progress',
                `tour_date` DATE NOT NULL,
                `notes` TEXT NULL,
                `finished_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_tour_supervisor` (`supervisor_id`),
                KEY `idx_tour_date` (`tour_date`),
                KEY `idx_tour_status` (`status`),
                KEY `idx_tour_campus` (`campus`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `inspection_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `tour_id` INT UNSIGNED NOT NULL,
                `place_type` VARCHAR(20) NOT NULL,
                `place_id` INT UNSIGNED NOT NULL,
                `place_name` VARCHAR(190) NOT NULL DEFAULT '',
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `building` VARCHAR(190) NOT NULL DEFAULT '',
                `item_key` VARCHAR(60) NOT NULL,
                `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
                `notes` TEXT NULL,
                `ticket_id` INT UNSIGNED NULL,
                `checked_by` INT UNSIGNED NULL,
                `checked_by_name` VARCHAR(190) NOT NULL DEFAULT '',
                `checked_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_inspection_item` (`tour_id`, `place_type`, `place_id`, `item_key`),
                KEY `idx_inspection_place` (`place_type`, `place_id`),
                KEY `idx_inspection_ticket` (`ticket_id`),
                CONSTRAINT `fk_inspection_item_tour` FOREIGN KEY (`tour_id`)
                    REFERENCES `inspection_tours` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_inspection_schema_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[InspectionTour::ensureTables] ' . $e->getMessage());
        }
    }

    public static function normalizePlaceType(string $type): string
    {
        $type = mb_strtolower(trim($type));
        return in_array($type, self::PLACE_TYPES, true) ? $type : 'classroom';
    }

    public static function normalizeStatus(string $status): string
    {
        $status = mb_strtolower(trim($status));
        return in_array($status, self::STATUSES, true) ? $status : 'pending';
    }

    /** بنود الفحص لنوع مكان واحد (classroom|lab|warehouse|office) */
    public static function checklistFor(string $placeType): array
    {
        return match ($placeType) {
            'lab' => self::LAB_ITEMS,
            'warehouse' => self::WAREHOUSE_ITEMS,
            'office' => self::OFFICE_ITEMS,
            default => self::CLASSROOM_ITEMS,
        };
    }

    public static function itemLabel(string $itemKey): string
    {
        // أسماء قديمة مخزنة كنص: تُعرض بالاسم الحالي دون تغيير البيانات
        if (in_array(trim($itemKey), ['حاسوب المعلم', 'حاسوب معلم', 'كمبيوتر المعلم', 'كمبيوتر معلم'], true)) {
            return function_exists('t') ? t('inspections_item_teacher_computer') : 'حاسب المعلم';
        }
        if (in_array(trim($itemKey), ['حاسوب', 'الحاسوب', 'كمبيوتر', 'الكمبيوتر'], true)) {
            return function_exists('t') ? t('inspections_item_computer') : 'الحاسب';
        }
        return function_exists('t') ? t('inspections_item_' . $itemKey) : $itemKey;
    }

    /**
     * خيارات الحالة المناسبة لكل بند. القيمة الحالية القديمة تُضاف
     * إن لم تكن ضمن خيارات البند الجديدة، حتى لا تختفي نتيجة سابقة
     * أو تتغير عند الحفظ دون اختيار صريح من الموظف.
     */
    public static function optionsFor(string $itemKey, string $currentStatus = ''): array
    {
        $options = match (trim($itemKey)) {
            'cleanliness' => ['pending', 'working', 'needs_cleaning', 'very_dirty'],
            'air_conditioning' => ['pending', 'working', 'weak', 'not_working', 'needs_maintenance'],
            // الإضاءة منظومة لا وحدات تُعدّ: لا «بعضها ناقص» ولا «غير موجود»
            'lighting' => ['pending', 'working', 'partially_not_working', 'weak', 'not_working'],
            // الأجهزة والشاشات والسماعات وحدات معدودة، فيصح نقص بعضها
            'devices', 'monitors', 'speakers' => ['pending', 'working', 'partially_not_working', 'not_working', 'some_missing'],
            'network' => ['pending', 'working', 'slow', 'not_working'],
            // أجهزة مفردة: تعمل أو تحتاج صيانة أو لا تعمل أو غير موجودة
            'projector', 'teacher_computer', 'computer', 'printer',
            'telephone', 'microphone', 'display_screen' =>
                ['pending', 'working', 'needs_maintenance', 'not_working', 'missing'],
            // أثاث جماعي: سلامة وتلف جزئي ونقص عدد، لا «يعمل/تالف» مفرداً
            'student_chairs', 'meeting_chairs', 'shelves',
            'storage_cabinets', 'boxes' =>
                ['pending', 'good', 'some_damaged', 'shortage', 'needs_repair'],
            // أثاث مفرد
            'podium', 'teacher_chair', 'teacher_desk', 'office_desk',
            'office_chair', 'meeting_table' =>
                ['pending', 'good', 'needs_repair', 'broken', 'missing'],
            'board' => ['pending', 'good', 'needs_cleaning', 'needs_repair', 'broken', 'missing'],
            'projection_screen' => ['pending', 'good', 'not_working', 'torn', 'missing'],
            default => ['pending', 'working', 'needs_maintenance', 'missing', 'damaged'],
        };
        $currentStatus = self::displayStatus($itemKey, $currentStatus);
        if ($currentStatus !== 'pending' && !in_array($currentStatus, $options, true)) {
            $options[] = $currentStatus;
        }
        return $options;
    }

    /**
     * الحالة كما تُعرض وتُختار في الواجهة. قيم الإضاءة القديمة
     * «بعضها ناقص/غير موجود» لا معنى لها لمنظومة إضاءة، فتظهر
     * «لا تعمل» دون زر إضافي، وتبقى القيمة المخزنة كما هي.
     */
    public static function displayStatus(string $itemKey, string $status): string
    {
        $status = self::normalizeStatus($status);
        if (trim($itemKey) === 'lighting' && in_array($status, ['some_missing', 'missing'], true)) {
            return 'not_working';
        }
        return $status;
    }

    public static function isBadStatus(string $status): bool
    {
        return in_array(self::normalizeStatus($status), self::BAD_STATUSES, true);
    }

    public static function isSevereStatus(string $status): bool
    {
        return in_array(self::normalizeStatus($status), self::SEVERE_STATUSES, true);
    }

    /**
     * تحويل حالة الجولة الوصفية إلى حالة عنصر المكان الأساسية،
     * حتى تبقى الجاهزية والتقارير على القيم المعروفة سابقاً.
     */
    public static function canonicalStatus(string $status): string
    {
        return match (self::normalizeStatus($status)) {
            'working', 'good' => 'working',
            'missing' => 'missing',
            'damaged', 'very_dirty', 'not_working', 'broken', 'torn' => 'damaged',
            'pending' => 'pending',
            default => 'needs_maintenance',
        };
    }

    public static function statusLabel(string $status, string $itemKey = ''): string
    {
        $itemKey = trim($itemKey);
        $status = self::displayStatus($itemKey, $status);
        $key = $status;
        $feminine = ['board', 'projection_screen', 'meeting_table', 'office_chair', 'teacher_chair', 'printer', 'display_screen'];
        if ($status === 'working' && $itemKey === 'cleanliness') {
            $key = 'clean';
        } elseif ($status === 'working' && in_array($itemKey, ['lighting', 'network', 'devices', 'monitors', 'speakers', 'printer', 'display_screen'], true)) {
            $key = 'working_f';
        } elseif ($status === 'not_working' && in_array($itemKey, ['lighting', 'network', 'devices', 'monitors', 'speakers', 'projection_screen', 'printer', 'display_screen'], true)) {
            $key = 'not_working_f';
        } elseif ($status === 'good' && in_array($itemKey, [...$feminine, 'student_chairs', 'meeting_chairs', 'shelves', 'storage_cabinets', 'boxes'], true)) {
            $key = 'good_f';
        } elseif ($status === 'needs_repair' && in_array($itemKey, [...$feminine, 'student_chairs', 'meeting_chairs', 'shelves', 'storage_cabinets', 'boxes'], true)) {
            $key = 'needs_repair_f';
        } elseif ($status === 'broken' && in_array($itemKey, $feminine, true)) {
            $key = 'broken_f';
        } elseif ($status === 'weak' && $itemKey === 'lighting') {
            $key = 'weak_f';
        } elseif ($status === 'missing' && $itemKey !== '') {
            $key = in_array($itemKey, $feminine, true) ? 'not_present_f' : 'not_present';
        }
        return function_exists('t') ? t('inspections_status_' . $key) : $status;
    }

    /**
     * إنشاء جولة مع بنود فحص كل مكان فيها دفعة واحدة.
     * $places: [['place_type'=>'classroom'|'lab'|'warehouse'|'office','place_id'=>int,
     *            'place_name'=>string,'campus'=>string,'building'=>string], ...]
     * يعيد رقم الجولة أو 0 عند الفشل (بدون جولة نصف جاهزة).
     */

    /**
     * وزن حالة بند الجولة في الجاهزية: تعمل/سليمة كاملة،
     * بعضها لا يعمل وما يشبهها نصف، لا تعمل/غير موجودة صفر.
     * لم يُفحص لا يدخل الحساب أصلاً (null).
     */
    public static function readinessWeight(string $status): ?float
    {
        return match (self::normalizeStatus($status)) {
            'pending' => null,
            'working', 'good' => 1.0,
            'partially_not_working', 'weak', 'slow', 'some_damaged',
            'some_missing', 'shortage', 'needs_maintenance',
            'needs_repair', 'needs_cleaning' => 0.5,
            default => 0.0,
        };
    }

    /**
     * جاهزية مكان من بنود جولة واحدة: بنود النظافة والتكييف
     * والإضاءة خارج الحساب مثل جاهزية القاعات الحالية، والباقي
     * المفحوص بأوزانه. لا بنود مفحوصة محسوبة = null.
     */
    public static function readinessFromItems(array $items): ?array
    {
        $score = 0.0;
        $checked = 0;
        $bad = 0;
        foreach ($items as $item) {
            $key = is_array($item) ? (string)($item['item_key'] ?? '')
                : (string)($item->item_key ?? '');
            $status = is_array($item) ? (string)($item['status'] ?? '')
                : (string)($item->status ?? '');
            if (in_array($key, ['cleanliness', 'air_conditioning', 'lighting'], true)) {
                continue;
            }
            $weight = self::readinessWeight($status);
            if ($weight === null) {
                continue;
            }
            $checked++;
            $score += $weight;
            if ($weight < 1.0) {
                $bad++;
            }
        }
        if ($checked === 0) {
            return null;
        }
        return [
            'readiness' => (int)round($score / $checked * 100),
            'checked' => $checked,
            'bad' => $bad,
        ];
    }

    /**
     * آخر جولة مفحوصة لكل مكان من النوع: [place_id => معلومة
     * الجاهزية + tour_id/tour_date]. مكان بلا جولة مفحوصة لا
     * يظهر بالخريطة، فيبقى حسابه المسجل كما هو مع وسمه بلا فحص.
     */
    public function latestTourReadiness(string $placeType, array $placeIds): array
    {
        $placeIds = array_values(array_unique(array_filter(
            array_map('intval', $placeIds), fn($v) => $v > 0)));
        if ($placeIds === []) {
            return [];
        }
        $out = [];
        try {
            $placeholders = [];
            foreach ($placeIds as $i => $id) {
                $placeholders[] = ':pid' . $i;
            }
            // جولة بتاريخ مستقبلي لا تتقدم على جولة اليوم، وجلب
            // البنود محصور بآخر جولات لكل مكان بدل تاريخ الجولات كله
            try {
                $today = (new DateTimeImmutable('now',
                    new DateTimeZone('Asia/Riyadh')))->format('Y-m-d');
            } catch (Throwable $e) {
                $today = date('Y-m-d');
            }
            $this->db->query("SELECT DISTINCT i.place_id, i.tour_id, t.tour_date
                FROM inspection_items i
                JOIN inspection_tours t ON t.id = i.tour_id
                WHERE i.place_type = :pt
                  AND i.place_id IN (" . implode(',', $placeholders) . ")
                  AND i.status <> 'pending'
                  AND t.tour_date <= :today
                ORDER BY i.place_id ASC, t.tour_date DESC, t.id DESC");
            $this->db->bind(':pt', $placeType);
            $this->db->bind(':today', $today);
            foreach ($placeIds as $i => $id) {
                $this->db->bind(':pid' . $i, $id);
            }
            $toursByPlace = [];
            foreach ($this->db->resultSet() ?: [] as $row) {
                $pid = (int)$row->place_id;
                // أحدث 12 جولة مفحوصة لكل مكان تكفي للرجوع عن جولة
                // نظافة فقط، ولا تنمو مع عمر النظام
                if (count($toursByPlace[$pid] ?? []) < 12) {
                    $toursByPlace[$pid][] = (int)$row->tour_id;
                }
            }
            if ($toursByPlace === []) {
                return [];
            }
            $tourIds = [];
            foreach ($toursByPlace as $ids) {
                foreach ($ids as $tid) {
                    $tourIds[$tid] = true;
                }
            }
            $tourPlaceholders = [];
            foreach (array_keys($tourIds) as $i => $tid) {
                $tourPlaceholders[] = ':tid' . $i;
            }
            $this->db->query("SELECT i.place_id, i.tour_id, i.item_key,
                    i.status, t.tour_date
                FROM inspection_items i
                JOIN inspection_tours t ON t.id = i.tour_id
                WHERE i.place_type = :pt
                  AND i.place_id IN (" . implode(',', $placeholders) . ")
                  AND t.id IN (" . implode(',', $tourPlaceholders) . ")
                  AND i.status <> 'pending'
                  AND t.tour_date <= :today
                ORDER BY i.place_id ASC, t.tour_date DESC, t.id DESC");
            $this->db->bind(':pt', $placeType);
            $this->db->bind(':today', $today);
            foreach ($placeIds as $i => $id) {
                $this->db->bind(':pid' . $i, $id);
            }
            foreach (array_keys($tourIds) as $i => $tid) {
                $this->db->bind(':tid' . $i, $tid);
            }
            $byPlaceTour = [];
            foreach ($this->db->resultSet() ?: [] as $row) {
                // بنود جولة خارج أحدث 12 لهذا المكان لا تدخل حسابه
                // ولو شاركته جولة مكان آخر بنفس المعرف
                if (!in_array((int)$row->tour_id,
                        $toursByPlace[(int)$row->place_id] ?? [], true)) {
                    continue;
                }
                $byPlaceTour[(int)$row->place_id][(int)$row->tour_id][] = $row;
            }
            foreach ($byPlaceTour as $placeId => $tours) {
                // الاستعلام مرتب الأحدث أولاً، وأول جولة فيها بنود
                // محسوبة هي المعتمدة (جولة نظافة فقط لا تخفي أقدمها)
                foreach ($tours as $tourId => $items) {
                    $info = self::readinessFromItems($items);
                    if ($info === null) {
                        continue;
                    }
                    $info['tour_id'] = (int)$tourId;
                    $info['tour_date'] = (string)($items[0]->tour_date ?? '');
                    $out[$placeId] = $info;
                    break;
                }
            }
        } catch (Throwable $e) {
            // جدول الجولات غير موجود: لا جاهزية جولة لأي مكان
            return [];
        }
        return $out;
    }

    public function createTour(array $data, array $places): int
    {
        if ($places === []) {
            return 0;
        }
        try {
            $this->db->beginTransaction();
            $this->db->query("INSERT INTO inspection_tours
                                (place_type, campus, building, supervisor_id, supervisor_name,
                                 coordinator_name, coordinator_approved, status, tour_date, notes)
                              VALUES (:place_type, :campus, :building, :supervisor_id, :supervisor_name,
                                      :coordinator_name, 0, 'in_progress', :tour_date, :notes)");
            $this->db->bind(':place_type', self::normalizePlaceType((string)($data['place_type'] ?? 'classroom')));
            $this->db->bind(':campus', mb_substr(trim((string)($data['campus'] ?? '')), 0, 190));
            $this->db->bind(':building', mb_substr(trim((string)($data['building'] ?? '')), 0, 190));
            $supId = (int)($data['supervisor_id'] ?? 0);
            $this->db->bind(':supervisor_id', $supId > 0 ? $supId : null);
            $this->db->bind(':supervisor_name', mb_substr(trim((string)($data['supervisor_name'] ?? '')), 0, 190));
            $this->db->bind(':coordinator_name', mb_substr(trim((string)($data['coordinator_name'] ?? '')), 0, 190));
            $this->db->bind(':tour_date', (string)$data['tour_date']);
            $notes = trim((string)($data['notes'] ?? ''));
            $this->db->bind(':notes', $notes !== '' ? $notes : null);
            $this->db->execute();
            $tourId = (int)$this->db->lastInsertId();
            if ($tourId <= 0) {
                $this->db->rollBack();
                return 0;
            }

            $seen = [];
            foreach ($places as $place) {
                $placeType = (string)($place['place_type'] ?? '');
                $placeId = (int)($place['place_id'] ?? 0);
                if (!in_array($placeType, self::ITEM_PLACE_TYPES, true) || $placeId <= 0) {
                    continue;
                }
                $placeKey = $placeType . ':' . $placeId;
                if (isset($seen[$placeKey])) {
                    continue;
                }
                $seen[$placeKey] = true;
                foreach (self::checklistFor($placeType) as $itemKey) {
                    $this->db->query("INSERT IGNORE INTO inspection_items
                                        (tour_id, place_type, place_id, place_name, campus, building, item_key, status)
                                      VALUES (:tour_id, :place_type, :place_id, :place_name, :campus, :building, :item_key, 'pending')");
                    $this->db->bind(':tour_id', $tourId);
                    $this->db->bind(':place_type', $placeType);
                    $this->db->bind(':place_id', $placeId);
                    $this->db->bind(':place_name', mb_substr(trim((string)($place['place_name'] ?? '')), 0, 190));
                    $this->db->bind(':campus', mb_substr(trim((string)($place['campus'] ?? '')), 0, 190));
                    $this->db->bind(':building', mb_substr(trim((string)($place['building'] ?? '')), 0, 190));
                    $this->db->bind(':item_key', $itemKey);
                    $this->db->execute();
                }
            }
            if ($seen === []) {
                $this->db->rollBack();
                return 0;
            }
            $this->db->commit();
            return $tourId;
        } catch (Throwable $e) {
            try {
                $this->db->rollBack();
            } catch (Throwable $e2) {
            }
            error_log('[InspectionTour::createTour] ' . $e->getMessage());
            return 0;
        }
    }

    /** أعمدة مجاميع الجولة (أماكن/بنود/مفحوص/معلّق/يحتاج متابعة/تذاكر) */
    private function tourSelectSql(): string
    {
        return "SELECT t.*,
                       COUNT(DISTINCT CONCAT(i.place_type, ':', i.place_id)) AS places_count,
                       COUNT(i.id) AS items_total,
                       COALESCE(SUM(CASE WHEN i.status <> 'pending' THEN 1 ELSE 0 END), 0) AS items_checked,
                       COALESCE(SUM(CASE WHEN i.status = 'pending' THEN 1 ELSE 0 END), 0) AS items_pending,
                       COALESCE(SUM(CASE WHEN i.status IN ('needs_maintenance','missing','damaged','needs_cleaning','very_dirty','weak','not_working','partially_not_working','slow','some_damaged','some_missing','shortage','needs_repair','broken','torn') THEN 1 ELSE 0 END), 0) AS items_bad,
                       COUNT(DISTINCT i.ticket_id) AS tickets_count
                FROM inspection_tours t
                LEFT JOIN inspection_items i ON i.tour_id = t.id";
    }

    public function getTour(int $id)
    {
        try {
            $this->db->query($this->tourSelectSql() . " WHERE t.id = :id GROUP BY t.id LIMIT 1");
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[InspectionTour::getTour] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * سجل الجولات مع الفلاتر: supervisor_id, date_from, date_to,
     * campus, status, place_type. الأحدث أولاً.
     */
    public function listTours(array $filters = [], int $limit = 500): array
    {
        $where = [];
        $params = [];
        $supervisorId = (int)($filters['supervisor_id'] ?? 0);
        if ($supervisorId > 0) {
            $where[] = 't.supervisor_id = :supervisor_id';
            $params[':supervisor_id'] = $supervisorId;
        }
        $supervisorIds = array_values(array_unique(array_filter(
            array_map('intval', (array)($filters['supervisor_ids'] ?? [])),
            fn($id) => $id > 0)));
        if ($supervisorIds !== []) {
            $holders = [];
            foreach ($supervisorIds as $i => $id) {
                $holders[] = ':supervisor_ids_' . $i;
                $params[':supervisor_ids_' . $i] = $id;
            }
            $where[] = 't.supervisor_id IN (' . implode(',', $holders) . ')';
        }
        foreach (['date_from' => 't.tour_date >= :date_from', 'date_to' => 't.tour_date <= :date_to'] as $key => $cond) {
            $value = trim((string)($filters[$key] ?? ''));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $where[] = $cond;
                $params[':' . $key] = $value;
            }
        }
        $campus = trim((string)($filters['campus'] ?? ''));
        if ($campus !== '') {
            $where[] = 't.campus = :campus';
            $params[':campus'] = $campus;
        }
        $status = trim((string)($filters['status'] ?? ''));
        if (in_array($status, ['in_progress', 'completed'], true)) {
            $where[] = 't.status = :status';
            $params[':status'] = $status;
        }
        $placeType = trim((string)($filters['place_type'] ?? ''));
        if (in_array($placeType, self::PLACE_TYPES, true)) {
            $where[] = 't.place_type = :place_type';
            $params[':place_type'] = $placeType;
        }
        $sql = $this->tourSelectSql()
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' GROUP BY t.id ORDER BY t.tour_date DESC, t.id DESC LIMIT :limit';
        $params[':limit'] = max(1, min(1000, $limit));
        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[InspectionTour::listTours] ' . $e->getMessage());
            return [];
        }
    }

    /** الموظفون اللي سوّوا جولات قبل (لفلتر الموظف) */
    public function distinctSupervisors(): array
    {
        try {
            $this->db->query("SELECT supervisor_id, MAX(supervisor_name) AS supervisor_name,
                                     COUNT(*) AS tours_count
                              FROM inspection_tours
                              WHERE supervisor_id IS NOT NULL AND supervisor_id > 0
                              GROUP BY supervisor_id
                              ORDER BY supervisor_name ASC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** مقرات الجولات السابقة (لفلتر المقر) */
    public function distinctCampuses(): array
    {
        try {
            $this->db->query("SELECT DISTINCT campus FROM inspection_tours
                              WHERE campus <> '' ORDER BY campus ASC");
            return array_map(fn($r) => (string)$r->campus, $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }

    /** بنود جولة مرتبة بالمكان ثم ترتيب قائمة الفحص، مع رقم التذكرة إن وجدت */
    public function getItems(int $tourId): array
    {
        try {
            $this->db->query("SELECT i.*, tk.ticket_no, tk.status AS ticket_status
                              FROM inspection_items i
                              LEFT JOIN tickets tk ON tk.id = i.ticket_id
                              WHERE i.tour_id = :tour_id
                              ORDER BY i.place_type ASC, i.building ASC, i.place_name ASC, i.id ASC");
            $this->db->bind(':tour_id', $tourId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            // جدول التذاكر غير موجود بهذه النسخة: البنود بدون رقم تذكرة
            try {
                $this->db->query("SELECT i.*, NULL AS ticket_no, NULL AS ticket_status
                                  FROM inspection_items i
                                  WHERE i.tour_id = :tour_id
                                  ORDER BY i.place_type ASC, i.building ASC, i.place_name ASC, i.id ASC");
                $this->db->bind(':tour_id', $tourId);
                return $this->db->resultSet() ?: [];
            } catch (Throwable $e2) {
                error_log('[InspectionTour::getItems] ' . $e2->getMessage());
                return [];
            }
        }
    }

    /**
     * حفظ جماعي لحالات/ملاحظات بنود: $updates = [item_id => ['status'=>, 'notes'=>]]
     * يحدّث المتغيّر فقط، ويسجّل مين فحص ومتى.
     * يعيد ['changed'=>كل المتغير, 'status_changed'=>اللي تغيرت حالته فعلاً]
     * عشان تطبيق حالات القاعات يصير على المتغير بهذا الحفظ بس،
     * وما يدهس إصلاحاً يدوياً صار بعد حفظ سابق.
     */
    public function updateItems(int $tourId, array $updates, int $checkedBy, string $checkedByName): array
    {
        if ($updates === []) {
            return ['changed' => [], 'status_changed' => []];
        }
        $current = [];
        foreach ($this->getItems($tourId) as $item) {
            $current[(int)$item->id] = $item;
        }
        $changed = [];
        $statusChanged = [];
        foreach ($updates as $itemId => $update) {
            $itemId = (int)$itemId;
            if (!isset($current[$itemId])) {
                continue;
            }
            $old = $current[$itemId];
            $status = self::normalizeStatus((string)($update['status'] ?? 'pending'));
            // لا نقبل حالة لا تناسب البند؛ نبقي الحالة السابقة بدل
            // تحويلها صامتاً إلى «لم يُفحص» أو حالة غير منطقية.
            if (!in_array($status, self::optionsFor((string)$old->item_key, (string)$old->status), true)) {
                $status = self::normalizeStatus((string)$old->status);
            }
            // إضاءة قديمة «بعضها ناقص/غير موجود» تظهر «لا تعمل»؛
            // إرسالها كما هي معروضة لا يحوّل القيمة المخزنة صامتاً
            if ($status === self::displayStatus((string)$old->item_key, (string)$old->status)
                && $status !== self::normalizeStatus((string)$old->status)) {
                $status = self::normalizeStatus((string)$old->status);
            }
            $notes = trim((string)($update['notes'] ?? ''));
            if ((string)$old->status === $status && trim((string)($old->notes ?? '')) === $notes) {
                continue;
            }
            try {
                if ($status === 'pending') {
                    $this->db->query("UPDATE inspection_items
                                      SET status = 'pending', notes = :notes,
                                          checked_by = NULL, checked_by_name = '', checked_at = NULL
                                      WHERE id = :id AND tour_id = :tour_id");
                } else {
                    $this->db->query("UPDATE inspection_items
                                      SET status = :status, notes = :notes,
                                          checked_by = :checked_by, checked_by_name = :checked_by_name,
                                          checked_at = NOW()
                                      WHERE id = :id AND tour_id = :tour_id");
                    $this->db->bind(':status', $status);
                    $this->db->bind(':checked_by', $checkedBy > 0 ? $checkedBy : null);
                    $this->db->bind(':checked_by_name', mb_substr(trim($checkedByName), 0, 190));
                }
                $this->db->bind(':notes', $notes !== '' ? $notes : null);
                $this->db->bind(':id', $itemId);
                $this->db->bind(':tour_id', $tourId);
                $this->db->execute();
                $changed[] = $itemId;
                if ((string)$old->status !== $status) {
                    $statusChanged[] = $itemId;
                }
            } catch (Throwable $e) {
                error_log('[InspectionTour::updateItems] ' . $e->getMessage());
            }
        }
        return ['changed' => $changed, 'status_changed' => $statusChanged];
    }

    /** حفظ اسم المنسق واعتماده وملاحظات الجولة */
    public function updateMeta(int $tourId, string $coordinatorName, bool $coordinatorApproved, string $notes): bool
    {
        try {
            $this->db->query("UPDATE inspection_tours
                              SET coordinator_name = :coordinator_name,
                                  coordinator_approved = :coordinator_approved,
                                  notes = :notes
                              WHERE id = :id");
            $this->db->bind(':coordinator_name', mb_substr(trim($coordinatorName), 0, 190));
            $this->db->bind(':coordinator_approved', $coordinatorApproved ? 1 : 0);
            $notes = trim($notes);
            $this->db->bind(':notes', $notes !== '' ? $notes : null);
            $this->db->bind(':id', $tourId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[InspectionTour::updateMeta] ' . $e->getMessage());
            return false;
        }
    }

    public function finish(int $tourId): bool
    {
        try {
            $this->db->query("UPDATE inspection_tours
                              SET status = 'completed', finished_at = NOW()
                              WHERE id = :id");
            $this->db->bind(':id', $tourId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    public function reopen(int $tourId): bool
    {
        try {
            $this->db->query("UPDATE inspection_tours
                              SET status = 'in_progress', finished_at = NULL
                              WHERE id = :id");
            $this->db->bind(':id', $tourId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    public function delete(int $tourId): bool
    {
        // البنود تُحذف تلقائياً عبر ON DELETE CASCADE
        try {
            $this->db->query("DELETE FROM inspection_tours WHERE id = :id");
            $this->db->bind(':id', $tourId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** ربط بنود بتذكرة (بعد إنشاء بلاغ أو ربطه ببلاغ مفتوح موجود) */
    public function setItemsTicket(array $itemIds, int $ticketId): void
    {
        $itemIds = array_values(array_filter(array_map('intval', $itemIds), fn($id) => $id > 0));
        if ($itemIds === [] || $ticketId <= 0) {
            return;
        }
        try {
            $placeholders = [];
            foreach ($itemIds as $i => $itemId) {
                $placeholders[] = ':item_' . $i;
            }
            $this->db->query("UPDATE inspection_items SET ticket_id = :ticket_id WHERE id IN (" . implode(',', $placeholders) . ")");
            $this->db->bind(':ticket_id', $ticketId);
            foreach ($itemIds as $i => $itemId) {
                $this->db->bind(':item_' . $i, $itemId);
            }
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[InspectionTour::setItemsTicket] ' . $e->getMessage());
        }
    }

    /**
     * تذكرة مفتوحة لنفس المكان ونفس القسم ونفس العنوان بالضبط،
     * عشان ما نكرر البلاغ عند الحفظ أكثر من مرة. يعيد رقمها أو 0.
     */
    public function findOpenTicket(string $placeType, int $placeId, string $team, string $subject): int
    {
        if ($placeId <= 0 || trim($subject) === '') {
            return 0;
        }
        if (!class_exists('Ticket') && defined('APPROOT')
            && is_file(APPROOT . '/models/Ticket.php')) {
            require_once APPROOT . '/models/Ticket.php';
        }
        $openSql = class_exists('Ticket')
            ? Ticket::openStatusSql()
            : "LOWER(COALESCE(t.status, '')) NOT IN ('closed', 'resolved')";
        $openSqlLegacy = class_exists('Ticket')
            ? Ticket::openStatusSql('status')
            : "LOWER(COALESCE(status, '')) NOT IN ('closed', 'resolved')";
        // بلاغ قديم بكود قسم مرحّل يُطابَق ولا يتكرر
        $teamCodes = function_exists('ticketDepartmentLegacyCodes')
            ? ticketDepartmentLegacyCodes(trim($team)) : [trim($team)];
        $teamHolders = [];
        foreach ($teamCodes as $i => $teamCode) {
            $teamHolders[] = ':team' . $i;
        }
        $teamIn = "LOWER(COALESCE(%s, '')) IN (" . implode(',', $teamHolders) . ')';
        $bindTeam = function () use ($teamCodes) {
            foreach ($teamCodes as $i => $teamCode) {
                $this->db->bind(':team' . $i, $teamCode);
            }
        };
        try {
            $this->db->query("SELECT t.id FROM tickets t
                              INNER JOIN ticket_places tp
                                ON tp.ticket_id = t.id AND tp.place_type = :place_type AND tp.place_id = :place_id
                              WHERE {$openSql}
                                AND " . sprintf($teamIn, 't.team') . " AND t.subject = :subject
                              ORDER BY t.id DESC LIMIT 1");
            $this->db->bind(':place_type', $placeType);
            $this->db->bind(':place_id', $placeId);
            $bindTeam();
            $this->db->bind(':subject', trim($subject));
            $row = $this->db->single();
            if ($row) {
                return (int)$row->id;
            }
        } catch (Throwable $e) {
            // جدول ربط الأماكن غير موجود: نجرّب عمود المكان القديم تحت
        }
        // المستودع/المكتب بلا عمود قديم، فلا بديل legacy لهما
        if (!in_array($placeType, ['lab', 'classroom'], true)) {
            return 0;
        }
        $legacyCol = $placeType === 'lab' ? 'lab_id' : 'classroom_id';
        try {
            $this->db->query("SELECT id FROM tickets
                              WHERE {$openSqlLegacy}
                                AND {$legacyCol} = :place_id
                                AND " . sprintf($teamIn, 'team') . " AND subject = :subject
                              ORDER BY id DESC LIMIT 1");
            $this->db->bind(':place_id', $placeId);
            $bindTeam();
            $this->db->bind(':subject', trim($subject));
            $row = $this->db->single();
            return $row ? (int)$row->id : 0;
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * إضافة ملخص الجولة لملاحظات المعمل مرة واحدة بس:
     * علامة «جولة ميدانية #رقم» تمنع التكرار عند إعادة الإنهاء.
     */
    public function appendLabNote(int $labId, int $tourId, string $summary): bool
    {
        if ($labId <= 0 || trim($summary) === '') {
            return false;
        }
        $marker = 'جولة ميدانية #' . $tourId;
        try {
            $this->db->query("SELECT notes FROM labs WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $labId);
            $lab = $this->db->single();
            if (!$lab) {
                return false;
            }
            $existing = trim((string)($lab->notes ?? ''));
            if (str_contains($existing, $marker . ':')) {
                return false;
            }
            $line = $marker . ': ' . trim($summary);
            $merged = $existing !== '' ? $existing . "\n" . $line : $line;
            $this->db->query("UPDATE labs SET notes = :notes WHERE id = :id");
            $this->db->bind(':notes', $merged);
            $this->db->bind(':id', $labId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[InspectionTour::appendLabNote] ' . $e->getMessage());
            return false;
        }
    }
}
