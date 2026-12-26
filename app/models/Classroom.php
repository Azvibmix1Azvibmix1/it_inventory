<?php

class Classroom
{
    private $db;
    private ?array $locationTreeCache = null;
    private static bool $schemaChecked = false;
    private static bool $locationsSynced = false;

    /** حالات عنصر القاعة */
    public const STATUSES = ['working', 'needs_maintenance', 'missing', 'damaged'];

    /**
     * أنواع الأماكن بنفس الجدول: قاعة دراسية / مستودع / مكتب.
     * الافتراضي بكل استعلام بلا تحديد صريح هو القاعات بس، حتى لا
     * تتسرب المستودعات والمكاتب لصفحات القاعات والتقارير القديمة.
     */
    public const PLACE_TYPES = ['classroom', 'warehouse', 'office'];
    public const PLACE_TYPE_CLASSROOM = 'classroom';
    public const PLACE_TYPE_WAREHOUSE = 'warehouse';
    public const PLACE_TYPE_OFFICE = 'office';
    /** أنواع صفحة المستودعات والمكاتب */
    public const WAREHOUSE_OFFICE_TYPES = ['warehouse', 'office'];

    /**
     * عناصر القاعة الدراسية الجاهزة: مفتاح ثابت يُحفظ بقاعدة
     * البيانات، والتسمية من ملفات اللغة (classrooms_item_<key>).
     * النوع المخصص يُحفظ بنصه كما كُتب.
     */
    public const CLASSROOM_ITEM_TYPES = [
        'teacher_computer', 'board', 'projection_screen', 'projector', 'podium',
        'student_chairs', 'teacher_chair', 'teacher_desk', 'speakers',
        'microphone', 'display_screen', 'cleanliness', 'air_conditioning',
        'lighting',
    ];

    /** عناصر المستودع الجاهزة */
    public const WAREHOUSE_ITEM_TYPES = [
        'shelves', 'storage_cabinets', 'boxes', 'computer', 'printer',
        'display_screen', 'cleanliness', 'air_conditioning', 'lighting',
    ];

    /** عناصر المكتب الجاهزة */
    public const OFFICE_ITEM_TYPES = [
        'office_desk', 'office_chair', 'meeting_table', 'meeting_chairs',
        'computer', 'printer', 'telephone', 'display_screen', 'speakers',
        'cleanliness', 'air_conditioning', 'lighting',
    ];

    /** كل مفاتيح العناصر الجاهزة بكل أنواع الأماكن (للتسمية والجولات) */
    public const ITEM_TYPES = [
        'teacher_computer', 'board', 'projection_screen', 'projector', 'podium',
        'student_chairs', 'teacher_chair', 'teacher_desk', 'speakers',
        'microphone', 'display_screen', 'cleanliness', 'air_conditioning',
        'lighting', 'shelves', 'storage_cabinets', 'boxes', 'computer',
        'printer', 'office_desk', 'office_chair', 'meeting_table',
        'meeting_chairs', 'telephone',
    ];

    /**
     * بنود جولة فقط (نظافة/تكييف/إضاءة): تنفحص وتنحفظ كعناصر،
     * لكنها مو تجهيزات فما تدخل نسبة الجاهزية. كذا أول جولة
     * ما تغيّر النسبة بس لأنها أضافت هذي البنود للقاعة.
     */
    public const TOUR_ONLY_ITEMS = ['cleanliness', 'air_conditioning', 'lighting'];

    /** قالب التجهيز القياسي: [نوع العنصر, العدد الافتراضي] */
    public const TEMPLATE = [
        ['teacher_computer', 1],
        ['board', 1],
        ['projection_screen', 1],
        ['projector', 1],
        ['student_chairs', 30],
        ['teacher_chair', 1],
        ['teacher_desk', 1],
        ['speakers', 2],
        ['microphone', 1],
    ];

    /** قالب تجهيز المستودع القياسي */
    public const WAREHOUSE_TEMPLATE = [
        ['shelves', 4],
        ['storage_cabinets', 2],
        ['boxes', 10],
        ['computer', 1],
        ['printer', 1],
    ];

    /** قالب تجهيز المكتب القياسي */
    public const OFFICE_TEMPLATE = [
        ['office_desk', 1],
        ['office_chair', 1],
        ['meeting_table', 1],
        ['meeting_chairs', 4],
        ['computer', 1],
        ['printer', 1],
        ['telephone', 1],
    ];

    /** توحيد نوع المكان؛ قيمة غير معروفة ترجع للاحتياطي (قاعة افتراضياً) */
    public static function normalizePlaceType(?string $type, string $fallback = 'classroom'): string
    {
        $type = mb_strtolower(trim((string)$type));
        if (in_array($type, self::PLACE_TYPES, true)) {
            return $type;
        }
        $fallback = mb_strtolower(trim($fallback));
        return in_array($fallback, self::PLACE_TYPES, true) ? $fallback : 'classroom';
    }

    public static function isPlaceType(?string $type): bool
    {
        return in_array(mb_strtolower(trim((string)$type)), self::PLACE_TYPES, true);
    }

    /** تسمية نوع المكان باللغة الحالية */
    public static function placeTypeLabel(?string $type): string
    {
        $type = self::normalizePlaceType($type);
        return function_exists('t') ? t('places_type_' . $type) : $type;
    }

    /** أيقونة نوع المكان (Bootstrap Icons) */
    public static function placeTypeIcon(?string $type): string
    {
        return [
            'classroom' => 'bi-door-open',
            'warehouse' => 'bi-box-seam',
            'office'    => 'bi-briefcase',
        ][self::normalizePlaceType($type)];
    }

    /** أنواع العناصر الجاهزة لنوع مكان معين */
    public static function itemTypesFor(?string $placeType): array
    {
        return match (self::normalizePlaceType($placeType)) {
            'warehouse' => self::WAREHOUSE_ITEM_TYPES,
            'office'    => self::OFFICE_ITEM_TYPES,
            default     => self::CLASSROOM_ITEM_TYPES,
        };
    }

    /** قالب التجهيز القياسي لنوع مكان معين */
    public static function templateFor(?string $placeType): array
    {
        return match (self::normalizePlaceType($placeType)) {
            'warehouse' => self::WAREHOUSE_TEMPLATE,
            'office'    => self::OFFICE_TEMPLATE,
            default     => self::TEMPLATE,
        };
    }

    /**
     * توحيد قائمة أنواع أماكن لاستعلام: null = قاعات بس (الافتراضي
     * الآمن لكل المستدعين القدامى)، وقائمة صريحة تُصفّى للمعروف،
     * وقائمة فارغة/كلها غير معروفة = لا شيء (إغلاق لا فتح).
     */
    public static function normalizePlaceTypes(?array $placeTypes): array
    {
        if ($placeTypes === null) {
            return ['classroom'];
        }
        $out = [];
        foreach ($placeTypes as $type) {
            $type = mb_strtolower(trim((string)$type));
            if (in_array($type, self::PLACE_TYPES, true) && !in_array($type, $out, true)) {
                $out[] = $type;
            }
        }
        return $out;
    }

    /** شرط SQL لأنواع الأماكن + معاملاته؛ يرجع [الشرط, المعاملات] */
    private function placeTypeCondition(?array $placeTypes, string $alias = 'c'): array
    {
        $types = self::normalizePlaceTypes($placeTypes);
        $placeholders = [];
        $params = [];
        foreach ($types as $i => $type) {
            $placeholders[] = ':place_type_' . $i;
            $params[':place_type_' . $i] = $type;
        }
        $column = $alias !== '' ? $alias . '.place_type' : 'place_type';
        return [$column . ' IN (' . implode(',', $placeholders) . ')', $params];
    }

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
        // مفتاح الكاش تغيّر مع عمود place_type (v2): جلسة قديمة فحصت
        // المخطط قبل العمود لازم تعيد الفحص ولا تتخطى الترحيل ساعة
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_classroom_schema_checked_v2'] ?? 0)) < 3600) {
            return;
        }
        $schemaOk = true;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `classrooms` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(190) NOT NULL,
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `building` VARCHAR(190) NOT NULL DEFAULT '',
                `capacity` INT NOT NULL DEFAULT 0,
                `place_type` VARCHAR(32) NOT NULL DEFAULT 'classroom',
                `location_id` INT NULL,
                `notes` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_classroom_campus_building_name_type` (`campus`, `building`, `name`, `place_type`),
                KEY `idx_classroom_place_type` (`place_type`),
                KEY `idx_classroom_location` (`location_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `classroom_items` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `classroom_id` INT UNSIGNED NOT NULL,
                `item_type` VARCHAR(190) NOT NULL DEFAULT '',
                `quantity` INT NOT NULL DEFAULT 0,
                `status` VARCHAR(32) NOT NULL DEFAULT 'working',
                `brand_model` VARCHAR(190) NOT NULL DEFAULT '',
                `spec_id` INT UNSIGNED NULL,
                `spec_unlinked` TINYINT(1) NOT NULL DEFAULT 0,
                `serial` VARCHAR(190) NOT NULL DEFAULT '',
                `notes` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_item_classroom` (`classroom_id`),
                UNIQUE KEY `uq_item_room_type_serial` (`classroom_id`, `item_type`, `serial`),
                CONSTRAINT `fk_classroom_item_room` FOREIGN KEY (`classroom_id`)
                    REFERENCES `classrooms` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            // ربط عنصر القاعة بنوع الجهاز (لعناصر قديمة قبل العمود)،
            // وعلَم فك الربط الصريح حتى لا تعيد المطابقة التلقائية الربط
            foreach ([
                'spec_id' => 'INT UNSIGNED NULL',
                'spec_unlinked' => 'TINYINT(1) NOT NULL DEFAULT 0',
            ] as $col => $definition) {
                try {
                    $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'classroom_items'
                                        AND COLUMN_NAME = :col LIMIT 1");
                    $this->db->bind(':col', $col);
                    if (!$this->db->single()) {
                        $this->db->query("ALTER TABLE `classroom_items` ADD COLUMN `{$col}` {$definition}");
                        $this->db->execute();
                        if ($col === 'spec_id') {
                            $this->db->query("ALTER TABLE `classroom_items` ADD KEY `idx_item_spec` (`spec_id`)");
                            $this->db->execute();
                        }
                    }
                } catch (Throwable $e) {
                    $schemaOk = false;
                    error_log('[Classroom::ensureTables ' . $col . '] ' . $e->getMessage());
                }
            }
            // ترحيل place_type لجدول قائم: عمود بقيمة قاعة افتراضياً،
            // وفهرس نوع، وفريد جديد يشمل النوع (نفس الاسم والمبنى
            // يقدر يكون قاعة ومستودعاً بنفس الوقت). ترتيب الخطوات:
            // العمود أولاً (الصفوف كلها classroom فالفريد القديم سليم)،
            // بعدها إسقاط الفريد القديم وإضافة الجديد.
            try {
                $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'classrooms'
                                    AND COLUMN_NAME = 'place_type' LIMIT 1");
                if (!$this->db->single()) {
                    $this->db->query("ALTER TABLE `classrooms`
                                      ADD COLUMN `place_type` VARCHAR(32) NOT NULL DEFAULT 'classroom'");
                    $this->db->execute();
                }
                // قيم شاذة من أي تعديل يدوي ترجع قاعة، فلا تختفي من كل الصفحات
                $this->db->query("UPDATE `classrooms` SET `place_type` = 'classroom'
                                  WHERE `place_type` NOT IN ('classroom', 'warehouse', 'office')");
                $this->db->execute();
                $this->db->query("SELECT DISTINCT INDEX_NAME FROM INFORMATION_SCHEMA.STATISTICS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'classrooms'");
                $indexes = [];
                foreach ($this->db->resultSet() ?: [] as $idxRow) {
                    $indexes[] = (string)($idxRow->INDEX_NAME ?? '');
                }
                if (!in_array('idx_classroom_place_type', $indexes, true)) {
                    $this->db->query("ALTER TABLE `classrooms` ADD KEY `idx_classroom_place_type` (`place_type`)");
                    $this->db->execute();
                }
                if (in_array('uq_classroom_campus_building_name', $indexes, true)) {
                    $this->db->query("ALTER TABLE `classrooms` DROP INDEX `uq_classroom_campus_building_name`");
                    $this->db->execute();
                }
                if (!in_array('uq_classroom_campus_building_name_type', $indexes, true)) {
                    $this->db->query("ALTER TABLE `classrooms`
                                      ADD UNIQUE KEY `uq_classroom_campus_building_name_type`
                                      (`campus`, `building`, `name`, `place_type`)");
                    $this->db->execute();
                }
            } catch (Throwable $e) {
                $schemaOk = false;
                error_log('[Classroom::ensureTables place_type] ' . $e->getMessage());
            }
            if ($schemaOk) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['_classroom_schema_checked_v2'] = time();
                }
            }
        } catch (Throwable $e) {
            error_log('[Classroom::ensureTables] ' . $e->getMessage());
        }
    }

    public static function normalizeStatus(string $status): string
    {
        $status = mb_strtolower(trim($status));
        return in_array($status, self::STATUSES, true) ? $status : 'working';
    }

    /** تسمية نوع العنصر باللغة الحالية؛ النوع المخصص يظهر بنصه */
    public static function itemTypeLabel(string $type): string
    {
        if (in_array($type, self::ITEM_TYPES, true) && function_exists('t')) {
            return t('classrooms_item_' . $type);
        }
        // أسماء قديمة مخزنة كنص: تُعرض بالاسم الحالي دون تغيير البيانات
        if (in_array(trim($type), ['حاسوب المعلم', 'حاسوب معلم', 'كمبيوتر المعلم', 'كمبيوتر معلم'], true)
            && function_exists('t')) {
            return t('classrooms_item_teacher_computer');
        }
        if (in_array(trim($type), ['حاسوب', 'الحاسوب', 'حاسوب محمول', 'كمبيوتر', 'الكمبيوتر'], true)
            && function_exists('t')) {
            return trim($type) === 'حاسوب محمول' ? t('assets_type_laptop') : t('classrooms_item_computer');
        }
        return $type;
    }

    public static function statusLabel(string $status): string
    {
        $status = self::normalizeStatus($status);
        return function_exists('t') ? t('classrooms_status_' . $status) : $status;
    }

    /**
     * نسبة الجاهزية بالعناصر لا بالعدد: كل صف عنصر له نفس الوزن،
     * فكراسي الطلاب (30) لا تغطي على بروجكتر أو كمبيوتر ناقص.
     * قاعة بلا عناصر = 0 (غير مجهزة بعد).
     */
    public static function readiness(int $workingItems, int $totalItems): int
    {
        if ($totalItems <= 0) {
            return 0;
        }
        return (int)round(max(0, min($workingItems, $totalItems)) * 100 / $totalItems);
    }

    /** هل هذا العنصر بند جولة فقط ما يدخل نسبة الجاهزية؟ */
    public static function isTourOnlyItem(string $itemType): bool
    {
        return in_array(trim($itemType), self::TOUR_ONLY_ITEMS, true);
    }

    /**
     * جاهزية قاعة من صفها: الأساس عناصر التجهيز بس
     * (readiness_total/readiness_working)، وبنود الجولة برا الحساب.
     * صفوف قديمة بدون هذي الحقول ترجع لمجموع العناصر.
     */
    public static function roomReadiness($room): int
    {
        $total = isset($room->readiness_total)
            ? (int)$room->readiness_total : (int)($room->items_total ?? 0);
        $working = isset($room->readiness_working)
            ? (int)$room->readiness_working : (int)($room->working_items ?? 0);
        return self::readiness($working, $total);
    }

    /** عدد عناصر التجهيز اللي تنحسب عليها الجاهزية */
    public static function roomReadinessTotal($room): int
    {
        return isset($room->readiness_total)
            ? (int)$room->readiness_total : (int)($room->items_total ?? 0);
    }

    /**
     * كل القاعات مع مجاميع عناصرها، مقيدة بنطاق المواقع:
     * $allowedLocs = null كل المواقع (يشمل وضع «عهدتي فقط» مثل المعامل،
     * فهو نطاق عهدة/تذاكر لا يخفي القاعات) | [] لا شيء (مواقع محددة
     * بدون اختيار) | [ids] مواقع محددة وفروعها.
     */
    public function getAll(string $q = '', string $campus = '', ?array $allowedLocs = null, ?array $placeTypes = null): array
    {
        if ($allowedLocs !== null && $allowedLocs === []) {
            return [];
        }
        // بلا أنواع صريحة: قاعات بس، فلا تتسرب المستودعات والمكاتب
        // لأي مستدعٍ قديم (لوحة/حجوزات/بحث/تقارير)
        if (self::normalizePlaceTypes($placeTypes) === []) {
            return [];
        }
        [$typeCondition, $params] = $this->placeTypeCondition($placeTypes);
        $where = [$typeCondition];
        if ($q !== '') {
            $search = "(c.name LIKE :q OR c.campus LIKE :q OR c.building LIKE :q OR EXISTS (
                SELECT 1 FROM classroom_items i2 WHERE i2.classroom_id = c.id
                AND (i2.item_type LIKE :q OR i2.brand_model LIKE :q OR i2.serial LIKE :q)))";
            $params[':q'] = Database::likeContains($q);
            // بحث «مبنى G» يلقى حقل G واسماً قديماً «G - قاعة 1» والعكس
            if (class_exists('Location')) {
                foreach (Location::buildingSearchPrefixes($q) as $i => $prefix) {
                    $exactKey = ':building_exact_' . $i;
                    $prefixKey = ':building_q_' . $i;
                    $search .= " OR c.building = {$exactKey}"
                        . " OR c.name LIKE {$prefixKey} ESCAPE '\\\\'";
                    $params[$exactKey] = $prefix;
                    $params[$prefixKey] = Database::likeStartsWith($prefix . ' - ');
                }
            }
            $where[] = '(' . $search . ')';
        }
        if ($campus !== '') {
            $where[] = "c.campus = :campus";
            $params[':campus'] = $campus;
        }
        if ($allowedLocs !== null) {
            $placeholders = [];
            foreach (array_values(array_unique(array_map('intval', $allowedLocs))) as $i => $lid) {
                $placeholders[] = ':loc_' . $i;
                $params[':loc_' . $i] = $lid;
            }
            $where[] = "c.location_id IN (" . implode(',', $placeholders) . ")";
        }
        $sql = "SELECT c.*,
                       COUNT(i.id) AS items_count,
                       COUNT(i.id) AS items_total,
                       COALESCE(SUM(i.quantity), 0) AS quantity_total,
                       COALESCE(SUM(CASE WHEN i.status = 'working' THEN 1 ELSE 0 END), 0) AS working_items,
                       COALESCE(SUM(CASE WHEN i.id IS NOT NULL AND i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END), 0) AS readiness_total,
                       COALESCE(SUM(CASE WHEN i.status = 'working' AND i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END), 0) AS readiness_working,
                       COALESCE(SUM(CASE WHEN i.status = 'needs_maintenance' THEN 1 ELSE 0 END), 0) AS maintenance_items,
                       COALESCE(SUM(CASE WHEN i.status = 'missing' THEN 1 ELSE 0 END), 0) AS missing_items,
                       COALESCE(SUM(CASE WHEN i.status = 'damaged' THEN 1 ELSE 0 END), 0) AS damaged_items
                FROM classrooms c
                LEFT JOIN classroom_items i ON i.classroom_id = c.id"
            . ($where ? " WHERE " . implode(' AND ', $where) : "")
            . " GROUP BY c.id ORDER BY c.campus ASC, c.building ASC, c.name ASC";
        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Classroom::getAll] ' . $e->getMessage());
            return [];
        }
    }

    public function getCampuses(?array $allowedLocs = null, ?array $placeTypes = null): array
    {
        if ($allowedLocs !== null && $allowedLocs === []) {
            return [];
        }
        if (self::normalizePlaceTypes($placeTypes) === []) {
            return [];
        }
        try {
            [$typeCondition, $params] = $this->placeTypeCondition($placeTypes, '');
            $sql = "SELECT DISTINCT campus FROM classrooms WHERE campus <> '' AND " . $typeCondition;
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
        $this->db->query("SELECT c.*,
                                 COUNT(i.id) AS items_count,
                                 COUNT(i.id) AS items_total,
                                 COALESCE(SUM(i.quantity), 0) AS quantity_total,
                                 COALESCE(SUM(CASE WHEN i.status = 'working' THEN 1 ELSE 0 END), 0) AS working_items,
                                 COALESCE(SUM(CASE WHEN i.id IS NOT NULL AND i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END), 0) AS readiness_total,
                                 COALESCE(SUM(CASE WHEN i.status = 'working' AND i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END), 0) AS readiness_working
                          FROM classrooms c
                          LEFT JOIN classroom_items i ON i.classroom_id = c.id
                          WHERE c.id = :id GROUP BY c.id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    /**
     * هوية قاعة موحدة: المبنى بصيغة واحدة، وبادئة المبنى داخل اسم
     * القاعة تنفصل عنه («BLD-19 - قاعة 1» = مبنى 19 + قاعة 1).
     * ترجع [المبنى الموحد، اسم القاعة النظيف].
     */
    public static function normalizeIdentity(string $building, string $name): array
    {
        $building = trim($building);
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        if (!class_exists('Location')) {
            return [$building, $name];
        }
        $building = Location::normalizeBuildingName($building);
        [$prefixBuilding, $cleanName] = Location::parseBuildingPrefix($name);
        if ($prefixBuilding !== ''
            && ($building === '' || Location::buildingNamesMatch($prefixBuilding, $building))) {
            $building = $prefixBuilding;
            $name = $cleanName;
        }
        return [$building, $name];
    }

    /**
     * بحث بهوية المقر+المبنى+الاسم. $placeTypes null = قاعات بس
     * (سلوك المستدعين القدامى)، وقائمة صريحة تبحث بأنواعها —
     * الاستيراد يمرر الأنواع الثلاثة ليلقى مكاناً يعيد تصنيفه.
     */
    public function findByCampusBuildingName(string $campus, string $building, string $name, ?array $placeTypes = null)
    {
        $wantedTypes = self::normalizePlaceTypes($placeTypes);
        if ($wantedTypes === []) {
            return null;
        }
        // هوية المبنى موحدة قبل المطابقة: BLD-19 و«مبنى 19» و19
        // نفس المبنى، فلا ينشئ الاستيراد قاعة ثانية بصيغة مختلفة.
        // نجلب مرشحي نفس المقر والقاعة ونقارن مفتاح المبنى كاملاً،
        // ونفضّل الصيغة الموحدة المحفوظة ثم الأقدم عند وجود مكررات قديمة.
        [$normalizedBuilding, $normalizedName] = self::normalizeIdentity($building, $name);
        // مرشحون بأي فاصل بادئة، ثم هوية الاسم والمبنى الدقيقة تحت
        $suffix = class_exists('Database')
            ? Database::likeContains($normalizedName)
            : '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $normalizedName) . '%';
        $this->db->query("SELECT * FROM classrooms
                          WHERE campus = :c
                            AND (name = :n OR name LIKE :suffix ESCAPE '\\\\')
                          ORDER BY id ASC");
        $this->db->bind(':c', trim($campus));
        $this->db->bind(':n', $normalizedName);
        $this->db->bind(':suffix', $suffix);
        $matches = [];
        foreach ($this->db->resultSet() ?: [] as $row) {
            [$rowBuilding, $rowName] = self::normalizeIdentity(
                (string)($row->building ?? ''), (string)($row->name ?? '')
            );
            if ($rowName !== $normalizedName) {
                continue;
            }
            $same = class_exists('Location')
                ? Location::buildingNamesMatch($rowBuilding, $normalizedBuilding)
                : $rowBuilding === $normalizedBuilding;
            if ($normalizedBuilding === '' && $rowBuilding === '') {
                $same = true;
            }
            if ($same && in_array(self::normalizePlaceType((string)($row->place_type ?? 'classroom')), $wantedTypes, true)) {
                $matches[] = $row;
            }
        }
        if ($matches === []) {
            return null;
        }
        usort($matches, function ($a, $b) use ($normalizedBuilding) {
            $score = function ($r) use ($normalizedBuilding, $normalizedName) {
                [$rowBuilding, $rowName] = self::normalizeIdentity(
                    (string)($r->building ?? ''), (string)($r->name ?? '')
                );
                return [
                    $rowBuilding === $normalizedBuilding && $rowName === trim((string)($r->name ?? '')) ? 0 : 1,
                    (int)$r->id,
                ];
            };
            return $score($a) <=> $score($b);
        });
        return $matches[0];
    }

    /**
     * كل الأماكن القائمة بأعمدة الهوية بس، لمعاينة الاستيراد:
     * استعلام واحد بدل findByCampusBuildingName لكل صف (87 قاعة
     * كانت تعني مئات الاستعلامات وتعليق المعاينة).
     */
    public function getAllPlacesForImport(): array
    {
        try {
            $this->db->query("SELECT id, name, campus, building, place_type, location_id
                              FROM classrooms ORDER BY id ASC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Classroom::getAllPlacesForImport] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * معاملة حفظ استيراد كاملة: الاتصال مشترك بين كل النماذج
     * بالطلب، فبدء المعاملة هنا يشمل القاعات وعناصرها والمعامل
     * والمواقع وربط الاستيراد. أي DDL (ensureTables) لازم يسبق
     * البدء، لأن MySQL يثبّت المعاملة ضمنياً عند أي DDL.
     */
    public function beginImportTransaction(): bool
    {
        if ($this->db->getConnection()->inTransaction()) {
            return false;
        }
        return (bool)$this->db->beginTransaction();
    }

    public function importTransactionActive(): bool
    {
        return $this->db->getConnection()->inTransaction();
    }

    public function commitImportTransaction(): void
    {
        if (!$this->importTransactionActive()) {
            throw new RuntimeException('Import transaction lost before commit');
        }
        $this->db->commit();
    }

    public function rollBackImportTransaction(): void
    {
        if ($this->importTransactionActive()) {
            $this->db->rollBack();
        }
    }

    public function create(array $data): int
    {
        $this->db->query("INSERT INTO classrooms (name, campus, building, capacity, place_type, location_id, notes)
                          VALUES (:name, :campus, :building, :capacity, :place_type, :loc, :notes)");
        $this->bindClassroom($data);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        // place_type يتحدّث بس إذا مرّ صراحة، فتحديث قديم بلا نوع
        // ما يرجّع مستودعاً أو مكتباً لقاعة بالغلط.
        // تغيير النوع (مكتب ← مستودع مثلاً) عملية روابط كاملة بمعاملة
        // وحدة وقفل صف المكان: الحجز المستقبلي المؤكد يمنع التبديل
        // (المستودع ما ينحجز، وتبديل النوع كان يخفي الحجز عن فحص
        // الحذف فينحذف المكان وحجزه قائم)، وبقية الروابط تنتقل
        // للنوع الجديد بدل ما تصير يتيمة بنوع قديم.
        $hasType = array_key_exists('place_type', $data);
        $newType = $hasType
            ? self::normalizePlaceType((string)($data['place_type'] ?? 'classroom')) : null;
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) $this->db->beginTransaction();
            $oldType = null;
            if ($hasType) {
                $this->db->query("SELECT place_type FROM classrooms WHERE id = :id LIMIT 1 FOR UPDATE");
                $this->db->bind(':id', $id);
                $row = $this->db->single();
                if (!$row) {
                    if ($ownTx) $this->db->rollBack();
                    return false;
                }
                $oldType = self::normalizePlaceType((string)($row->place_type ?? 'classroom'));
                if ($oldType !== $newType) {
                    $this->assertNoFutureBookingsForTypeChange($id, $oldType);
                }
            }
            $typeSet = $hasType ? ', place_type = :place_type' : '';
            $this->db->query("UPDATE classrooms SET name = :name, campus = :campus,
                                     building = :building, capacity = :capacity{$typeSet},
                                     location_id = :loc, notes = :notes
                              WHERE id = :id");
            $this->bindClassroom($data, $hasType);
            $this->db->bind(':id', $id);
            $ok = (bool)$this->db->execute();
            if ($ok && $hasType && $oldType !== null && $oldType !== $newType) {
                $this->migratePlaceTypeLinks($id, $oldType, (string)$newType);
            }
            if ($ownTx) $this->db->commit();
            return $ok;
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            throw $e;
        }
    }

    /** تبديل النوع مع حجز مستقبلي مؤكد ممنوع حتى يُلغى الحجز */
    private function assertNoFutureBookingsForTypeChange(int $id, string $oldType): void
    {
        if (!$this->deleteTableExists('bookings')) return;
        $this->db->query("SELECT COUNT(*) AS cnt FROM bookings
                          WHERE place_type = :type AND place_id = :id
                            AND status IN ('pending', 'confirmed')
                            AND (booking_date > CURDATE()
                                 OR (booking_date = CURDATE() AND end_time > CURTIME()))");
        $this->db->bind(':type', $oldType);
        $this->db->bind(':id', $id);
        $future = (int)($this->db->single()->cnt ?? 0);
        if ($future > 0) {
            throw new DomainException('future_bookings:' . $future);
        }
    }

    /** نقل روابط المكان من نوعه القديم للجديد داخل معاملة update */
    private function migratePlaceTypeLinks(int $id, string $oldType, string $newType): void
    {
        $binds = [':old' => $oldType, ':new' => $newType, ':id' => $id];
        // حجوزات ماضية/ملغاة بس (المستقبلية المؤكدة منعت التبديل):
        // تنتقل حتى ما تبقى يتيمة، ولقطة الاسم/المقر فيها محفوظة
        if ($this->deleteTableExists('bookings')) {
            $this->deleteExec(
                "UPDATE bookings SET place_type = :new WHERE place_type = :old AND place_id = :id",
                $binds);
        }
        foreach (['ticket_places', 'inspection_items'] as $table) {
            if (!$this->deleteTableExists($table)) continue;
            // UPDATE IGNORE + حذف الباقي: رابط بنفس النوع الجديد
            // موجود أصلاً لنفس البلاغ/الجولة ما يوقف التبديل بمفتاح مكرر
            $this->deleteExec(
                "UPDATE IGNORE {$table} SET place_type = :new WHERE place_type = :old AND place_id = :id",
                $binds);
            $this->deleteExec(
                "DELETE FROM {$table} WHERE place_type = :old AND place_id = :id",
                [':old' => $oldType, ':id' => $id]);
        }
        if ($this->deleteTableExists('archive_items')) {
            $this->deleteExec(
                "UPDATE archive_items SET entity_type = :new WHERE entity_type = :old AND entity_id = :id",
                $binds);
        }
        if ($this->deleteTableExists('system_actions')) {
            $oldModule = $oldType === 'classroom' ? 'classrooms' : 'places';
            $newModule = $newType === 'classroom' ? 'classrooms' : 'places';
            if ($oldModule !== $newModule) {
                $this->deleteExec(
                    "UPDATE system_actions SET module = :new WHERE module = :old AND item_id = :id",
                    [':old' => $oldModule, ':new' => $newModule, ':id' => $id]);
            }
        }
        if ($newType !== 'classroom') {
            // مؤشرات حالية لا تاريخ: عمود القاعة القديم للبلاغات
            // المفتوحة، وآخر قاعة للمستفيد، وأكواد QR القاعة
            if ($this->deleteColumnExists('tickets', 'classroom_id')) {
                $this->deleteExec(
                    "UPDATE tickets SET classroom_id = NULL WHERE classroom_id = :id"
                    . $this->openTicketSqlSuffix(),
                    [':id' => $id]);
            }
            if ($this->deleteColumnExists('beneficiaries', 'last_classroom_id')) {
                $this->deleteExec(
                    "UPDATE beneficiaries SET last_classroom_id = NULL WHERE last_classroom_id = :id",
                    [':id' => $id]);
            }
            if ($this->deleteColumnExists('qr_verification_codes', 'classroom_id')) {
                $this->deleteExec(
                    "UPDATE qr_verification_codes SET classroom_id = 0 WHERE classroom_id = :id",
                    [':id' => $id]);
            }
        }
        $this->migrateOfficialSnapshotType($id, $oldType, $newType);
    }

    /** لقطات التقارير الرسمية تتبع النوع الجديد حتى ما تنفصل عن المكان */
    private function migrateOfficialSnapshotType(int $id, string $oldType, string $newType): void
    {
        if (!$this->deleteTableExists('official_reports')) return;
        $oldField = $oldType === 'classroom' ? 'selected_classrooms' : 'selected_warehouses_offices';
        $newField = $newType === 'classroom' ? 'selected_classrooms' : 'selected_warehouses_offices';
        if ($this->deleteColumnExists('official_reports', $oldField)
            && $this->deleteColumnExists('official_reports', $newField)) {
            $this->db->query("SELECT id, {$oldField} AS old_sel, {$newField} AS new_sel
                              FROM official_reports WHERE {$oldField} LIKE :needle");
            $this->db->bind(':needle', '%' . $id . '%');
            foreach ($this->db->resultSet() ?: [] as $report) {
                $oldSel = json_decode((string)($report->old_sel ?? ''), true);
                if (!is_array($oldSel)) continue;
                $moved = [];
                $kept = [];
                foreach ($oldSel as $entry) {
                    $entryId = is_array($entry)
                        ? (int)($entry['id'] ?? $entry['place_id'] ?? 0) : (int)$entry;
                    $entryType = is_array($entry)
                        ? (string)($entry['type'] ?? $entry['place_type'] ?? '') : '';
                    if ($entryId === $id && ($entryType === '' || $entryType === $oldType)) {
                        if (is_array($entry)) {
                            if (isset($entry['place_type'])) $entry['place_type'] = $newType;
                            if (isset($entry['type'])) $entry['type'] = $newType;
                            if ($newField === 'selected_warehouses_offices'
                                && !isset($entry['place_type']) && !isset($entry['type'])) {
                                $entry['place_type'] = $newType;
                            }
                        }
                        $moved[] = $entry;
                    } else {
                        $kept[] = $entry;
                    }
                }
                if ($moved === []) continue;
                if ($oldField === $newField) {
                    $next = array_merge($kept, $moved);
                    $this->deleteExec(
                        "UPDATE official_reports SET {$newField} = :sel WHERE id = :rid",
                        [':sel' => json_encode($next, JSON_UNESCAPED_UNICODE) ?: '[]',
                         ':rid' => (int)$report->id]);
                } else {
                    $newSel = json_decode((string)($report->new_sel ?? ''), true);
                    $newSel = is_array($newSel) ? $newSel : [];
                    $seen = [];
                    foreach ($newSel as $entry) {
                        $seen[is_array($entry) ? (int)($entry['id'] ?? 0) : (int)$entry] = true;
                    }
                    foreach ($moved as $entry) {
                        $entryId = is_array($entry) ? (int)($entry['id'] ?? 0) : (int)$entry;
                        if (!isset($seen[$entryId])) $newSel[] = $entry;
                    }
                    $this->deleteExec(
                        "UPDATE official_reports SET {$oldField} = :old_sel, {$newField} = :new_sel
                         WHERE id = :rid",
                        [':old_sel' => json_encode($kept, JSON_UNESCAPED_UNICODE) ?: '[]',
                         ':new_sel' => json_encode($newSel, JSON_UNESCAPED_UNICODE) ?: '[]',
                         ':rid' => (int)$report->id]);
                }
            }
        }
        if ($this->deleteColumnExists('official_reports', 'selected_tickets')) {
            $this->db->query("SELECT id, selected_tickets FROM official_reports
                              WHERE selected_tickets LIKE :needle");
            $this->db->bind(':needle', '%' . $id . '%');
            foreach ($this->db->resultSet() ?: [] as $report) {
                $decoded = json_decode((string)($report->selected_tickets ?? ''), true);
                if (!is_array($decoded)) continue;
                $changed = false;
                foreach ($decoded as &$ticket) {
                    if (!is_array($ticket) || !is_array($ticket['places'] ?? null)) continue;
                    foreach ($ticket['places'] as &$place) {
                        if (is_array($place) && (string)($place['type'] ?? '') === $oldType
                            && (int)($place['id'] ?? 0) === $id) {
                            $place['type'] = $newType;
                            $changed = true;
                        }
                    }
                    unset($place);
                }
                unset($ticket);
                if ($changed) {
                    $this->deleteExec(
                        "UPDATE official_reports SET selected_tickets = :sel WHERE id = :rid",
                        [':sel' => json_encode($decoded, JSON_UNESCAPED_UNICODE) ?: '[]',
                         ':rid' => (int)$report->id]);
                }
            }
        }
    }

    /** شرط SQL: البلاغ مو مقفل/محلول بأي صيغة مخزنة (للحفاظ على التاريخ) */
    private function openTicketSqlSuffix(string $alias = ''): string
    {
        if (!$this->deleteColumnExists('tickets', 'status')) return '';
        $col = ($alias !== '' ? $alias . '.' : '') . 'status';
        $closed = ['resolved', 'closed', 'تم الحل', 'انحل', 'انحلّت', 'انحلت',
                   'محلول', 'محلولة', 'انحل (resolved)', 'مغلق', 'مغلقة',
                   'مقفل', 'مقفلة', 'مقفل (closed)'];
        $list = implode(',', array_map(
            fn($v) => "'" . str_replace("'", "''", $v) . "'", $closed));
        return " AND LOWER(TRIM(COALESCE({$col}, ''))) NOT IN ({$list})";
    }

    private function bindClassroom(array $data, bool $bindPlaceType = true): void
    {
        [$building, $name] = self::normalizeIdentity(
            (string)($data['building'] ?? ''), (string)($data['name'] ?? '')
        );
        $this->db->bind(':name', mb_substr($name, 0, 190));
        $this->db->bind(':campus', mb_substr(trim((string)($data['campus'] ?? '')), 0, 190));
        $this->db->bind(':building', mb_substr($building, 0, 190));
        $this->db->bind(':capacity', max(0, (int)($data['capacity'] ?? 0)));
        if ($bindPlaceType) {
            $this->db->bind(':place_type', self::normalizePlaceType((string)($data['place_type'] ?? 'classroom')));
        }
        $loc = (int)($data['location_id'] ?? 0);
        $this->db->bind(':loc', $loc > 0 ? $loc : null);
        $notes = trim((string)($data['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
    }

    public function delete(int $id): bool
    {
        $result = $this->deleteWithLinks($id);
        return !empty($result['ok']);
    }

    private function deleteTableExists(string $table): bool
    {
        try {
            $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl LIMIT 1");
            $this->db->bind(':tbl', $table);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function deleteColumnExists(string $table, string $column): bool
    {
        try {
            $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl
                                AND COLUMN_NAME = :col LIMIT 1");
            $this->db->bind(':tbl', $table);
            $this->db->bind(':col', $column);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function deleteExec(string $sql, array $binds = []): int
    {
        $this->db->query($sql);
        foreach ($binds as $key => $value) $this->db->bind($key, $value);
        $this->db->execute();
        return max(0, (int)$this->db->rowCount());
    }

    /**
     * حذف قاعة/مستودع/مكتب بمعاملة واحدة مع روابطه.
     * العناصر تنحذف، وروابط البلاغات المفتوحة بس تنفك، أما تاريخ
     * البلاغات المقفلة/المنجزة ولقطات التقارير الرسمية والأرشيف
     * فيبقى مثل ما هو (لقطة، ما تنمسح بأثر رجعي). الحجز المستقبلي
     * المؤكد يمنع الحذف حتى يُلغى، بدل حذفه بصمت.
     * $expectedTypes يمنع حذف نوع من مسار نوع ثانٍ.
     */
    public function deleteWithLinks(int $id, ?array $expectedTypes = null): array
    {
        if ($id <= 0) return ['ok' => false, 'reason' => 'not_found'];
        $types = $expectedTypes === null ? self::PLACE_TYPES : self::normalizePlaceTypes($expectedTypes);
        if ($types === []) return ['ok' => false, 'reason' => 'not_found'];

        $started = false;
        try {
            $this->db->beginTransaction();
            $started = true;
            $this->db->query("SELECT * FROM classrooms WHERE id = :id LIMIT 1 FOR UPDATE");
            $this->db->bind(':id', $id);
            $room = $this->db->single();
            if (!$room) {
                $this->db->rollBack();
                return ['ok' => false, 'reason' => 'not_found'];
            }
            $type = self::normalizePlaceType((string)($room->place_type ?? 'classroom'));
            if (!in_array($type, $types, true)) {
                $this->db->rollBack();
                return ['ok' => false, 'reason' => 'not_found', 'room' => $room];
            }
            $locId = (int)($room->location_id ?? 0);
            $counts = [];

            if ($this->deleteTableExists('bookings')) {
                $this->db->query("SELECT COUNT(*) AS cnt FROM bookings
                                  WHERE place_type = :type AND place_id = :id
                                    AND status IN ('pending', 'confirmed')
                                    AND (booking_date > CURDATE()
                                         OR (booking_date = CURDATE() AND end_time > CURTIME()))");
                $this->db->bind(':type', $type);
                $this->db->bind(':id', $id);
                $future = (int)($this->db->single()->cnt ?? 0);
                if ($future > 0) {
                    $this->db->rollBack();
                    return ['ok' => false, 'reason' => 'future_bookings',
                            'count' => $future, 'room' => $room];
                }
            }

            if ($this->deleteTableExists('ticket_places')) {
                // تاريخ البلاغ يبقى: رابط «خلص» أو بلاغ مقفل/محلول
                // ما ينحذف، ينفك بس رابط لسه معلّق على بلاغ مفتوح
                if ($this->deleteTableExists('tickets')) {
                    $counts['ticket_places'] = $this->deleteExec(
                        "DELETE tp FROM ticket_places tp
                         JOIN tickets t ON t.id = tp.ticket_id
                         WHERE tp.place_type = :type AND tp.place_id = :id
                           AND tp.status <> 'done'"
                        . $this->openTicketSqlSuffix('t'),
                        [':type' => $type, ':id' => $id]);
                } else {
                    $counts['ticket_places'] = $this->deleteExec(
                        "DELETE FROM ticket_places
                         WHERE place_type = :type AND place_id = :id AND status <> 'done'",
                        [':type' => $type, ':id' => $id]);
                }
            }
            if ($type === 'classroom' && $this->deleteColumnExists('tickets', 'classroom_id')) {
                $counts['tickets'] = $this->deleteExec(
                    "UPDATE tickets SET classroom_id = NULL WHERE classroom_id = :id"
                    . $this->openTicketSqlSuffix(),
                    [':id' => $id]);
            }
            if ($this->deleteTableExists('inspection_items')) {
                // بنود جولة ما انفحصت بعد تنشال؛ المفحوصة تبقى تاريخاً بلقطة الاسم
                $counts['inspection_items'] = $this->deleteExec(
                    "DELETE FROM inspection_items
                     WHERE place_type = :type AND place_id = :id AND status = 'pending'",
                    [':type' => $type, ':id' => $id]);
            }
            // archive_items ولقطات official_reports تاريخ بلقطة اسم:
            // تبقى مثل ما هي، ما تنفك ولا تنشال منها اختيارات بأثر رجعي
            if ($this->deleteColumnExists('beneficiaries', 'last_classroom_id')) {
                $counts['beneficiaries'] = $this->deleteExec(
                    "UPDATE beneficiaries SET last_classroom_id = NULL WHERE last_classroom_id = :id",
                    [':id' => $id]);
            }
            if ($this->deleteColumnExists('qr_verification_codes', 'classroom_id')) {
                $counts['qr_codes'] = $this->deleteExec(
                    "UPDATE qr_verification_codes SET classroom_id = 0 WHERE classroom_id = :id",
                    [':id' => $id]);
            }
            $counts['items'] = $this->deleteExec(
                "DELETE FROM classroom_items WHERE classroom_id = :id", [':id' => $id]);
            $deleted = $this->deleteExec(
                "DELETE FROM classrooms WHERE id = :id AND place_type = :type",
                [':id' => $id, ':type' => $type]);
            if ($deleted < 1) {
                $this->db->rollBack();
                return ['ok' => false, 'reason' => 'not_found', 'room' => $room];
            }
            // عقدة الموقع تنحذف بنفس المعاملة إن ما عاد مربوطة بشيء؛
            // كذا ما ترجع بالمزامنة لأن سجل المكان نفسه انحذف
            $locDeleted = $locId > 0 ? $this->deleteSyncedLocation($locId) : false;
            $this->db->commit();
            return ['ok' => true, 'room' => $room, 'location_id' => $locId,
                    'location_deleted' => $locDeleted, 'counts' => $counts];
        } catch (Throwable $e) {
            if ($started) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            error_log('[Classroom::deleteWithLinks] ' . $e->getMessage());
            return ['ok' => false, 'reason' => 'error'];
        }
    }

    /** سجل مستودع/مكتب مربوط بعقدة موقع (لحذفه من صفحة المواقع) */
    public function placeByLocationId(int $locId)
    {
        if ($locId <= 0) return null;
        try {
            [$condition, $params] = $this->placeTypeCondition(self::WAREHOUSE_OFFICE_TYPES, 'c');
            $this->db->query("SELECT c.* FROM classrooms c
                              WHERE c.location_id = :loc AND {$condition}
                              ORDER BY c.id ASC LIMIT 1");
            $this->db->bind(':loc', $locId);
            foreach ($params as $key => $value) $this->db->bind($key, $value);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    // ---------- مزامنة القاعات مع صفحة المواقع ----------

    private function locationRow(int $id)
    {
        if ($id <= 0) return null;
        $this->db->query("SELECT * FROM locations WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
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


    /**
     * مقر موجود اسمه يحتوي كلمة معينة (حصر عسفان): التطابق التام
     * يغلب، وبعده «المقر الرئيسي …»، ثم الأقصر. كذا الاستيراد
     * يروح للمقر المدموج بدل ما ينشئ «عسفان» من جديد كل مرة.
     */
    public function resolveCampusContaining(string $term, string $fallback): string
    {
        $term = trim($term);
        if ($term === '') return $fallback;
        $candidates = [];
        $add = function (string $name, int $id = PHP_INT_MAX) use (&$candidates, $term): void {
            $name = trim($name);
            if ($name === '' || mb_stripos($name, $term) === false) return;
            if (!isset($candidates[$name]) || $id < $candidates[$name]) {
                $candidates[$name] = $id;
            }
        };
        try {
            $this->db->query("SELECT id, name_ar FROM locations
                              WHERE (parent_id IS NULL OR parent_id = 0)
                                AND name_ar LIKE :term ORDER BY id ASC");
            $this->db->bind(':term', Database::likeContains($term));
            foreach ($this->db->resultSet() ?: [] as $row) {
                $add((string)$row->name_ar, (int)$row->id);
            }
        } catch (Throwable $e) {}
        foreach (['classrooms', 'labs'] as $table) {
            try {
                $this->db->query("SELECT DISTINCT campus FROM {$table} WHERE campus LIKE :term");
                $this->db->bind(':term', Database::likeContains($term));
                foreach ($this->db->resultSet() ?: [] as $row) {
                    $add((string)$row->campus);
                }
            } catch (Throwable $e) {}
        }
        if ($candidates === []) return $fallback;
        $names = array_keys($candidates);
        usort($names, function ($a, $b) use ($term, $candidates) {
            $score = function (string $name) use ($term): array {
                return [
                    $name === $term ? 0 : 1,
                    mb_stripos($name, 'الرئيسي') !== false ? 0 : 1,
                    mb_strlen($name),
                    $candidates[$name],
                ];
            };
            return $score($a) <=> $score($b);
        });
        return $names[0];
    }

    /** موقع المقر الرئيسي: يُوجد بالاسم أو يُنشأ بنوع College (مثل المعامل) */
    private function ensureCampusLocation(string $campus): ?int
    {
        $existing = $this->campusLocationId($campus);
        if ($existing) return $existing;
        if (trim($campus) === '') return null;
        $this->db->query("INSERT INTO locations (name_ar, name_en, type, parent_id)
                          VALUES (:n, '', 'College', NULL)");
        $this->db->bind(':n', trim($campus));
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    /**
     * مزامنة قاعة واحدة مع المواقع: مقر ← مبنى ← قاعة.
     * عقدة القاعة نفسها تبقى بمعرفها ومراجعها، بس تنتقل تحت
     * مبناها ويصير اسمها نظيفاً بدون بادئة المبنى.
     */
    public function syncLocation(int $classroomId, bool $allowMergeDuplicateBuildings = false): ?int
    {
        try {
            $this->db->query("SELECT * FROM classrooms WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $classroomId);
            $room = $this->db->single();
            if (!$room) return null;
            $campusId = $this->ensureCampusLocation((string)($room->campus ?? ''));
            $building = class_exists('Location')
                ? Location::normalizeBuildingName((string)($room->building ?? ''))
                : trim((string)($room->building ?? ''));
            $name = trim((string)$room->name);
            if ($building === '' && class_exists('Location')) {
                [$parsedBuilding, $parsedName] = Location::parseBuildingPrefix($name);
                if ($parsedBuilding !== '') {
                    $building = $parsedBuilding;
                    $name = $parsedName;
                }
            } elseif ($building !== '' && class_exists('Location')) {
                // اسم قاعة يحمل بادئة مبناها أصلاً: نظّفه حتى ما يتكرر
                [$parsedBuilding, $parsedName] = Location::parseBuildingPrefix($name);
                if ($parsedBuilding !== ''
                    && Location::buildingKey($parsedBuilding) === Location::buildingKey($building)) {
                    $name = $parsedName;
                }
            }
            $parentId = ($building !== '' && class_exists('Location'))
                ? (new Location())->ensureBuildingLocation($campusId, $building, $allowMergeDuplicateBuildings)
                : $campusId;
            // نوع عقدة الموقع من نوع المكان: قاعة/مستودع/مكتب
            $locType = [
                'classroom' => 'Classroom',
                'warehouse' => 'Warehouse',
                'office'    => 'Office',
            ][self::normalizePlaceType((string)($room->place_type ?? 'classroom'))];
            $locName = $name;
            $legacyName = $building !== '' ? $building . ' - ' . $name : $name;

            $loc = $this->locationRow((int)($room->location_id ?? 0));
            if (!$loc) {
                foreach ([[$locName, $parentId], [$legacyName, $campusId], [$legacyName, $parentId], [$locName, $campusId]] as [$tryName, $tryParent]) {
                    // لا نعيد استخدام عقدة مرتبطة بقاعة ثانية، حتى لو
                    // تشابه الاسم والمبنى؛ لكل قاعة عقدة موقع مستقلة.
                    $this->db->query("SELECT l.* FROM locations l
                                      WHERE TRIM(l.name_ar) = :n AND l.type = :loc_type
                                        AND ((l.parent_id IS NULL AND :p1 IS NULL) OR l.parent_id = :p2)
                                        AND NOT EXISTS (
                                          SELECT 1 FROM classrooms other
                                          WHERE other.location_id = l.id AND other.id <> :cid
                                        )
                                      ORDER BY l.id ASC LIMIT 1");
                    $this->db->bind(':n', $tryName);
                    $this->db->bind(':loc_type', $locType);
                    $this->db->bind(':p1', $tryParent);
                    $this->db->bind(':p2', $tryParent);
                    $this->db->bind(':cid', $classroomId);
                    $loc = $this->db->single() ?: null;
                    if ($loc) break;
                }
            }
            if ($loc && !in_array((string)($loc->type ?? ''), ['Classroom', 'Warehouse', 'Office'], true)) {
                // عقدة هيكلية (مقر/مبنى/قسم) مربوطة بالغلط: ما نخطفها
                // ونحوّل نوعها، ننشئ عقدة مكان مستقلة بدلها
                $loc = null;
            }
            if ($loc) {
                // عقدة قديمة مشتركة بين قاعتين: نتركها لصاحبتها
                // الأولى وننشئ عقدة مستقلة لهذه القاعة بدل الاستمرار
                // في ربط القاعتين بنفس الموقع.
                $this->db->query("SELECT id FROM classrooms
                                  WHERE location_id = :loc AND id <> :cid
                                  ORDER BY id ASC LIMIT 1");
                $this->db->bind(':loc', (int)$loc->id);
                $this->db->bind(':cid', $classroomId);
                $otherOwner = $this->db->single();
                if ($otherOwner && (int)$otherOwner->id < $classroomId) {
                    $loc = null;
                }
            }
            if ($loc) {
                $locId = (int)$loc->id;
                if (trim((string)$loc->name_ar) !== $locName
                    || (string)($loc->type ?? '') !== $locType
                    || (int)($loc->parent_id ?? 0) !== (int)($parentId ?? 0)) {
                    $this->db->query("UPDATE locations SET name_ar = :n, type = :loc_type, parent_id = :p
                                      WHERE id = :id");
                    $this->db->bind(':n', $locName);
                    $this->db->bind(':loc_type', $locType);
                    $this->db->bind(':p', $parentId);
                    $this->db->bind(':id', $locId);
                    $this->db->execute();
                }
            } else {
                $this->db->query("INSERT INTO locations (name_ar, name_en, type, parent_id)
                                  VALUES (:n, '', :loc_type, :p)");
                $this->db->bind(':n', $locName);
                $this->db->bind(':loc_type', $locType);
                $this->db->bind(':p', $parentId);
                $this->db->execute();
                $locId = (int)$this->db->lastInsertId();
            }
            if ((int)($room->location_id ?? 0) !== $locId) {
                $this->db->query("UPDATE classrooms SET location_id = :loc WHERE id = :id");
                $this->db->bind(':loc', $locId);
                $this->db->bind(':id', $classroomId);
                $this->db->execute();
            }
            return $locId;
        } catch (Throwable $e) {
            error_log('[Classroom::syncLocation] ' . $e->getMessage());
            return null;
        }
    }

    /** ربط/تحديث كل القاعات القائمة مرة واحدة بالطلب (idempotent) */
    public function syncAllLocations(): void
    {
        if (self::$locationsSynced) return;
        // مزامنة كل المقرات عند فتح صفحة ليست عملاً لصلاحية إنشاء
        // قاعة أو لنطاق محدود؛ يلزم إذن صيانة شجرة المباني كاملاً.
        if (!class_exists('Location') || !Location::canMaintainBuildingTree()) return;
        self::$locationsSynced = true;
        try {
            $this->db->query("SELECT id FROM classrooms ORDER BY id ASC");
            foreach ($this->db->resultSet() ?: [] as $r) {
                $this->syncLocation((int)$r->id, true);
            }
        } catch (Throwable $e) {
            error_log('[Classroom::syncAllLocations] ' . $e->getMessage());
        }
    }

    /** هل الموقع مرتبط بعناصر تمنع حذفه؟ */
    public function locationInUse(int $locId): bool
    {
        if ($locId <= 0) return false;
        foreach ([
            "SELECT 1 FROM locations WHERE parent_id = :id LIMIT 1",
            "SELECT 1 FROM assets WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM spare_parts WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM parts WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM labs WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM classrooms WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM stocktake_sessions WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM role_location_scopes WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM spare_movements WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM spare_stocktake_sessions WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM spare_stocktake_items WHERE location_id = :id LIMIT 1",
            "SELECT 1 FROM tickets WHERE location_id = :id LIMIT 1",
        ] as $sql) {
            try {
                $this->db->query($sql);
                $this->db->bind(':id', $locId);
                if ($this->db->single()) return true;
            } catch (Throwable $e) {
                // جدول غير موجود بهذه النسخة: تجاهل
            }
        }
        // نطاق جرد قطع الغيار محفوظ JSON بلا عمود location_id وحده
        if ($this->deleteColumnExists('spare_stocktake_sessions', 'scope_json')) {
            try {
                $this->db->query("SELECT scope_json FROM spare_stocktake_sessions
                                  WHERE scope_json IS NOT NULL AND scope_json <> ''");
                foreach ($this->db->resultSet() ?: [] as $row) {
                    $decoded = json_decode((string)$row->scope_json, true);
                    if (is_array($decoded)
                        && in_array($locId, array_map('intval', $decoded), true)) {
                        return true;
                    }
                }
            } catch (Throwable $e) {}
        }
        return false;
    }

    /** حذف موقع القاعة إن لم يكن مستخدماً، وإلا إبقاؤه منفك الربط */
    public function deleteSyncedLocation(?int $locId): bool
    {
        if (!$locId || $locId <= 0 || $this->locationInUse($locId)) return false;
        try {
            // عقدة هيكلية ما تنحذف هنا، وصلاحياتها ما تنمسح معها بالغلط
            $node = $this->locationRow($locId);
            if (!$node || !in_array(trim((string)($node->type ?? '')),
                    ['Classroom', 'Warehouse', 'Office'], true)) {
                return false;
            }
            foreach (['locations_permissions', 'locations_audit'] as $tbl) {
                try {
                    $this->db->query("DELETE FROM {$tbl} WHERE location_id = :id");
                    $this->db->bind(':id', $locId);
                    $this->db->execute();
                } catch (Throwable $e) {}
            }
            $this->db->query("DELETE FROM locations WHERE id = :id AND type IN ('Classroom', 'Warehouse', 'Office')");
            $this->db->bind(':id', $locId);
            $this->db->execute();
            // execute تنجح حتى لو ما انحذف صف: النجاح بعدد الصفوف بس
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[Classroom::deleteSyncedLocation] ' . $e->getMessage());
            return false;
        }
    }

    /** خريطة موقع => [classroom_id, readiness] لعرضها بصفحة المواقع */
    public function classroomInfoByLocation(?array $placeTypes = null): array
    {
        $out = [];
        if (self::normalizePlaceTypes($placeTypes) === []) {
            return $out;
        }
        try {
            [$typeCondition, $typeParams] = $this->placeTypeCondition($placeTypes);
            $this->db->query("SELECT c.id AS classroom_id, c.location_id, c.place_type,
                                     COUNT(i.id) AS items_total,
                                     COALESCE(SUM(CASE WHEN i.status = 'working' THEN 1 ELSE 0 END),0) AS working_items,
                                     COALESCE(SUM(CASE WHEN i.id IS NOT NULL AND i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END),0) AS readiness_total,
                                     COALESCE(SUM(CASE WHEN i.status = 'working' AND i.item_type NOT IN ('cleanliness','air_conditioning','lighting') THEN 1 ELSE 0 END),0) AS readiness_working
                              FROM classrooms c LEFT JOIN classroom_items i ON i.classroom_id = c.id
                              WHERE c.location_id IS NOT NULL AND " . $typeCondition . "
                              GROUP BY c.id, c.location_id, c.place_type");
            foreach ($typeParams as $k => $v) {
                $this->db->bind($k, $v);
            }
            foreach ($this->db->resultSet() ?: [] as $r) {
                $out[(int)$r->location_id] = [
                    'classroom_id' => (int)$r->classroom_id,
                    'place_type' => self::normalizePlaceType((string)($r->place_type ?? 'classroom')),
                    'readiness' => self::roomReadiness($r),
                    'items_total' => (int)$r->items_total,
                ];
            }
        } catch (Throwable $e) {}
        return $out;
    }


    // ---------- نطاق المواقع على مستوى المبنى/القاعة ----------

    /** كل المواقع (id, parent_id, name_ar, type) لبناء الشجرة */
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

    /** معرفات شجرة موقع (هو وفروعه) */
    public function locationSubtreeIds(int $rootId): array
    {
        if ($rootId <= 0) return [];
        $children = [];
        foreach ($this->locationTree() as $loc) {
            $children[(int)($loc->parent_id ?? 0)][] = (int)$loc->id;
        }
        $out = [];
        $queue = [$rootId];
        while ($queue) {
            $cur = array_shift($queue);
            if (isset($out[$cur])) continue;
            $out[$cur] = true;
            foreach ($children[$cur] ?? [] as $child) {
                $queue[] = $child;
            }
        }
        return array_keys($out);
    }

    /**
     * هل داخل هذا المقر أي موقع مصرح (المقر نفسه أو مبنى/قاعة تحته)؟
     * نطاق على مستوى مبنى أو قاعة لا يمنع الإنشاء/التعديل/الاستيراد
     * بمقره لمجرد أن جذر المقر نفسه ليس داخل النطاق.
     */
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
        return array_intersect($this->locationSubtreeIds($campusLocId), $allowed) !== [];
    }

    /**
     * وجهة كتابة قاعة (إنشاء/نقل/استيراد) داخل النطاق بدقة المبنى:
     * يكفي المقر كله مصرحاً، أو عقدة نفس المبنى تحت نفس المقر
     * مصرحة (نطاق مبنى 1 لا يفتح مبنى 19 بنفس المقر لمجرد أن
     * بالمقر موقعاً مصرحاً). قاعة قائمة موقعها مصرح وتبقى بنفس
     * مقرها ومبناها تمر حتى لو النطاق على قاعتها بعينها.
     * $allowedLocs: null = الكل | [] = لا شيء | [ids] الموسعة.
     */
    public function writeDestinationInScope(string $campus, string $building, ?array $allowedLocs, $existing = null): bool
    {
        if ($allowedLocs === null) {
            return true;
        }
        if ($allowedLocs === []) {
            return false;
        }
        $allowed = array_map('intval', $allowedLocs);
        [$building] = self::normalizeIdentity($building, '');
        if ($existing) {
            [$existingBuilding] = self::normalizeIdentity(
                (string)($existing->building ?? ''), (string)($existing->name ?? ''));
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
            if (!$node || in_array((string)($node->type ?? ''), ['Classroom', 'Warehouse', 'Office', 'Lab'], true)
                || !Location::buildingNamesMatch(trim((string)$node->name_ar), $building)) {
                continue;
            }
            // عقدة المبنى أو أي أب لها حتى المقر داخل النطاق الموسع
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

    /**
     * مواقع قاعات تدخل بنطاق مبنى: نطاق جذره مبنى (موقع وسيط تحت مقر)
     * لا يشمل موقع القاعة لأنه فرع مباشر للمقر، فنطابق اسم المبنى
     * مع حقل مبنى القاعة داخل نفس المقر.
     */
    public function classroomLocationIdsForBuildingScope(array $rootIds, ?array $placeTypes = null): array
    {
        if (self::normalizePlaceTypes($placeTypes) === []) {
            return [];
        }
        $rootIds = array_values(array_filter(array_map('intval', $rootIds), fn($id) => $id > 0));
        if ($rootIds === []) return [];
        $tree = $this->locationTree();
        $byId = [];
        foreach ($tree as $loc) {
            $byId[(int)$loc->id] = $loc;
        }
        $buildingScopes = []; // [campusName, buildingName]
        foreach ($rootIds as $rootId) {
            $node = $byId[$rootId] ?? null;
            if (!$node || (int)($node->parent_id ?? 0) <= 0
                || in_array((string)($node->type ?? ''), ['Classroom', 'Warehouse', 'Office'], true)) {
                continue; // جذر مقر أو قاعة بعينها: التوسيع العادي يكفي
            }
            // الصعود لجذر المقر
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
            [$typeCondition, $typeParams] = $this->placeTypeCondition($placeTypes, '');
            $this->db->query("SELECT location_id, campus, building, name FROM classrooms
                              WHERE location_id IS NOT NULL AND " . $typeCondition);
            foreach ($typeParams as $k => $v) {
                $this->db->bind($k, $v);
            }
            foreach ($this->db->resultSet() ?: [] as $room) {
                foreach ($buildingScopes as [$campusName, $buildingName]) {
                    // قاعة قديمة اسمها «G - قاعة 1» وحقل مبناها فارغ
                    [$roomBuilding] = self::normalizeIdentity(
                        (string)($room->building ?? ''),
                        (string)($room->name ?? '')
                    );
                    if (trim((string)$room->campus) === $campusName && $roomBuilding !== ''
                        && class_exists('Location')
                        && Location::buildingNamesMatch($roomBuilding, $buildingName)) {
                        $out[] = (int)$room->location_id;
                        break;
                    }
                }
            }
        } catch (Throwable $e) {}
        return array_values(array_unique($out));
    }

    /** عنصر مكرر بنفس القاعة + النوع + الرقم التسلسلي (لمنع الدهس الصامت) */
    public function findDuplicateItem(int $classroomId, string $itemType, string $serial, int $excludeId = 0)
    {
        $this->db->query("SELECT * FROM classroom_items
                          WHERE classroom_id = :cid AND item_type = :type AND serial = :serial
                            AND id <> :exclude LIMIT 1");
        $this->db->bind(':cid', $classroomId);
        $this->db->bind(':type', mb_substr(trim($itemType), 0, 190));
        $this->db->bind(':serial', mb_substr(trim($serial), 0, 190));
        $this->db->bind(':exclude', $excludeId);
        return $this->db->single() ?: null;
    }

    // ---------- عناصر القاعة ----------

    public function getItems(int $classroomId): array
    {
        $this->db->query("SELECT * FROM classroom_items WHERE classroom_id = :id
                          ORDER BY FIELD(status, 'needs_maintenance', 'missing', 'damaged', 'working'),
                                   item_type ASC, id ASC");
        $this->db->bind(':id', $classroomId);
        return $this->db->resultSet() ?: [];
    }

    /**
     * عناصر عدة قاعات باستعلام واحد (لبطاقات التفاصيل القابلة للتوسيع
     * بقائمة القاعات، بدون N+1). ترجع خريطة classroom_id => [عناصر]،
     * والمشاكل أولاً مثل getItems.
     */
    public function getItemsForClassrooms(array $classroomIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $classroomIds), fn($v) => $v > 0)));
        if (!$ids) {
            return [];
        }
        $placeholders = [];
        foreach ($ids as $i => $id) {
            $placeholders[] = ':room' . $i;
        }
        try {
            $this->db->query("SELECT * FROM classroom_items
                              WHERE classroom_id IN (" . implode(',', $placeholders) . ")
                              ORDER BY FIELD(status, 'needs_maintenance', 'missing', 'damaged', 'working'),
                                       item_type ASC, id ASC");
            foreach ($ids as $i => $id) {
                $this->db->bind(':room' . $i, $id);
            }
            $out = [];
            foreach ($this->db->resultSet() ?: [] as $item) {
                $out[(int)$item->classroom_id][] = $item;
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[Classroom::getItemsForClassrooms] ' . $e->getMessage());
            return [];
        }
    }

    public function getItemById(int $id)
    {
        $this->db->query("SELECT * FROM classroom_items WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    /** أنواع الأجهزة للمنتقي (id + الاسم) إن وجد الكتالوج */
    public function getDeviceSpecs(): array
    {
        try {
            $this->db->query("SELECT id, name FROM device_specs ORDER BY name ASC, id ASC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * حسم ربط العنصر بنوع الجهاز:
     * - اختيار صريح موجود بالكتالوج: ربط به وإلغاء علَم الفك.
     * - فك ربط صريح (spec_unlinked): بلا نوع، والعلَم يثبت فلا
     *   تعيد المطابقة التلقائية الربط عند أي حفظ لاحق.
     * - غير ذلك (عنصر جديد/استيراد بلا اختيار): مطابقة تامة فريدة
     *   لاسم الموديل فقط، حتى لا يُنسب العنصر لنوع بالغلط.
     * @return array{spec_id:?int,spec_unlinked:int}
     */
    private function resolveSpecLink(array $d): array
    {
        $specId = (int)($d['spec_id'] ?? 0);
        try {
            if ($specId > 0) {
                $this->db->query("SELECT id FROM device_specs WHERE id = :id LIMIT 1");
                $this->db->bind(':id', $specId);
                return ['spec_id' => $this->db->single() ? $specId : null, 'spec_unlinked' => 0];
            }
            if (!empty($d['spec_unlinked'])) {
                return ['spec_id' => null, 'spec_unlinked' => 1];
            }
            // اسم نوع صريح من عمود التصدير: مطابقة تامة فريدة بالاسم،
            // فالربط يرجع حتى لو الماركة/الموديل مختلف عن اسم النوع.
            // اسم غير موجود أو مكرر بالكتالوج: بلا ربط جديد (والموجود
            // على العنصر يبقى عند التحديث)، ولا نخمن.
            $specName = trim((string)($d['spec_name'] ?? ''));
            if ($specName !== '') {
                $normName = static function ($v): string {
                    $v = mb_strtolower(trim((string)$v));
                    $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
                    return trim($v, " \t\n\r\0\x0B-_/.,;|");
                };
                $key = $normName($specName);
                if ($key !== '') {
                    $this->db->query("SELECT id, name FROM device_specs");
                    $matches = [];
                    foreach ($this->db->resultSet() ?: [] as $sp) {
                        if ($normName($sp->name ?? '') === $key) $matches[] = (int)$sp->id;
                    }
                    return ['spec_id' => count($matches) === 1 ? $matches[0] : null,
                            'spec_unlinked' => 0];
                }
            }
            $brand = trim((string)($d['brand_model'] ?? ''));
            if ($brand === '') return ['spec_id' => null, 'spec_unlinked' => 0];
            $norm = static function ($v): string {
                $v = mb_strtolower(trim((string)$v));
                $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
                return trim($v, " \t\n\r\0\x0B-_/.,;|");
            };
            $key = $norm($brand);
            if ($key === '') return ['spec_id' => null, 'spec_unlinked' => 0];
            $this->db->query("SELECT id, name FROM device_specs");
            $matches = [];
            foreach ($this->db->resultSet() ?: [] as $sp) {
                if ($norm($sp->name ?? '') === $key) $matches[] = (int)$sp->id;
            }
            return ['spec_id' => count($matches) === 1 ? $matches[0] : null, 'spec_unlinked' => 0];
        } catch (Throwable $e) {
            // عند فشل الحسم لا نربط ولا نعلّم فكاً لم يطلبه المستخدم
            return ['spec_id' => null, 'spec_unlinked' => !empty($d['spec_unlinked']) ? 1 : 0];
        }
    }

    private function bindItem(array $d): void
    {
        // يُحسم قبل تجهيز جملة الإدخال/التحديث حتى لا يفسد الاستعلام
        $this->db->bind(':spec_id', $d['_spec_id_resolved'] ?? null);
        $this->db->bind(':spec_unlinked', (int)($d['_spec_unlinked_resolved'] ?? 0));
        $this->db->bind(':item_type', mb_substr(trim((string)($d['item_type'] ?? '')), 0, 190));
        $this->db->bind(':quantity', max(0, (int)($d['quantity'] ?? 0)));
        $this->db->bind(':status', self::normalizeStatus((string)($d['status'] ?? 'working')));
        $this->db->bind(':brand_model', mb_substr(trim((string)($d['brand_model'] ?? '')), 0, 190));
        $this->db->bind(':serial', mb_substr(trim((string)($d['serial'] ?? '')), 0, 190));
        $notes = trim((string)($d['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
    }

    /**
     * إضافة عنصر أو تحديثه عند تطابق (القاعة + النوع + الرقم التسلسلي):
     * إعادة استيراد نفس الملف تحدّث العدد والحالة بدل التكرار،
     * والماركة/الملاحظات الفارغة بالملف لا تمسح الموجود.
     * الإضافة اليدوية المكررة تُمنع بالكنترولر قبل الوصول هنا.
     */
    public function addItem(int $classroomId, array $d): int
    {
        $link = $this->resolveSpecLink($d);
        $d['_spec_id_resolved'] = $link['spec_id'];
        $d['_spec_unlinked_resolved'] = $link['spec_unlinked'];
        $this->db->query("INSERT INTO classroom_items
                            (classroom_id, item_type, quantity, status, brand_model, spec_id, spec_unlinked, serial, notes)
                          VALUES (:cid, :item_type, :quantity, :status, :brand_model, :spec_id, :spec_unlinked, :serial, :notes)
                          ON DUPLICATE KEY UPDATE
                            quantity = IF(:quantity_blank = 1, quantity, VALUES(quantity)),
                            status = IF(:status_blank = 1, status, VALUES(status)),
                            brand_model = IF(VALUES(brand_model) = '', brand_model, VALUES(brand_model)),
                            spec_id = IF(spec_unlinked = 1 OR VALUES(spec_unlinked) = 1, NULL,
                                         IF(VALUES(spec_id) IS NULL, spec_id, VALUES(spec_id))),
                            spec_unlinked = GREATEST(spec_unlinked, VALUES(spec_unlinked)),
                            notes = IF(VALUES(notes) IS NULL OR VALUES(notes) = '', notes, VALUES(notes)),
                            id = LAST_INSERT_ID(id)");
        $this->db->bind(':cid', $classroomId);
        $this->bindItem($d);
        // كمية/حالة فارغة بالملف (quantity_blank/status_blank) ما
        // تدهس قيمة مسجلة عند إعادة الرفع؛ الصريحة بس تحدّث.
        $this->db->bind(':quantity_blank', !empty($d['quantity_blank']) ? 1 : 0);
        $this->db->bind(':status_blank', !empty($d['status_blank']) ? 1 : 0);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    public function updateItem(int $id, array $d): bool
    {
        $link = $this->resolveSpecLink($d);
        $d['_spec_id_resolved'] = $link['spec_id'];
        $d['_spec_unlinked_resolved'] = $link['spec_unlinked'];
        $this->db->query("UPDATE classroom_items SET item_type = :item_type,
                                 quantity = :quantity, status = :status,
                                 brand_model = :brand_model, spec_id = :spec_id,
                                 spec_unlinked = :spec_unlinked, serial = :serial,
                                 notes = :notes
                          WHERE id = :id");
        $this->bindItem($d);
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function deleteItem(int $id): bool
    {
        $this->db->query("DELETE FROM classroom_items WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    /** تعديل سريع للعدد من أزرار + / − بدون النزول تحت الصفر */
    public function adjustItemQuantity(int $id, int $delta): ?int
    {
        $this->db->query("UPDATE classroom_items
                          SET quantity = GREATEST(0, quantity + :d)
                          WHERE id = :id");
        $this->db->bind(':d', $delta);
        $this->db->bind(':id', $id);
        $this->db->execute();
        $item = $this->getItemById($id);
        return $item ? (int)$item->quantity : null;
    }

    public function setItemStatus(int $id, string $status): bool
    {
        $this->db->query("UPDATE classroom_items SET status = :s WHERE id = :id");
        $this->db->bind(':s', self::normalizeStatus($status));
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    /**
     * إضافة قالب التجهيز القياسي لقاعة: العناصر الموجودة أصلاً
     * (نفس النوع بدون رقم تسلسلي) لا تُمس ولا تتكرر.
     * يعيد عدد العناصر المضافة.
     */
    public function addTemplateItems(int $classroomId, ?int $capacity = null, ?string $placeType = null): int
    {
        if ($placeType === null) {
            $room = $this->getById($classroomId);
            $placeType = (string)($room->place_type ?? 'classroom');
        }
        $existing = [];
        foreach ($this->getItems($classroomId) as $item) {
            if (trim((string)($item->serial ?? '')) === '') {
                $existing[(string)$item->item_type] = true;
            }
        }
        $added = 0;
        foreach (self::templateFor($placeType) as [$type, $qty]) {
            if (isset($existing[$type])) {
                continue;
            }
            if ($type === 'student_chairs' && $capacity !== null && $capacity > 0) {
                $qty = $capacity;
            }
            $this->addItem($classroomId, [
                'item_type' => $type,
                'quantity' => $qty,
                'status' => 'working',
            ]);
            $added++;
        }
        return $added;
    }

    /**
     * تطبيق حالة بند من جولة ميدانية على عنصر القاعة:
     * - العنصر الموجود (بدون رقم تسلسلي، أو الوحيد من نوعه) تتحدث
     *   حالته وملاحظاته بس؛ العدد والماركة والرقم التسلسلي وربط
     *   نوع الجهاز ما تنمسح، لأن الجولة تفحص الحالة ولا تعدّ.
     * - العنصر غير الموجود ينشأ بعدد افتراضي: كراسي الطلاب بعدد
     *   سعة القاعة (أو 1)، وبقية البنود 1.
     * - ملاحظة الجولة تنضاف بتاريخها مرة واحدة، فحفظ الجولة أكثر
     *   من مرة ما يكرر نفس السطر.
     */
    public function applyInspectionStatus(
        int $classroomId,
        string $itemKey,
        string $status,
        string $note = '',
        string $tourDate = ''
    ): bool {
        $itemKey = trim($itemKey);
        if ($classroomId <= 0 || !in_array($itemKey, self::ITEM_TYPES, true)) {
            return false;
        }
        // حالات الجولة الوصفية تتحول هنا أيضاً إلى حالات العنصر
        // الأساسية، حتى لا تتحول حالة غير معروفة إلى «يعمل».
        $status = match (mb_strtolower(trim($status))) {
            'needs_cleaning', 'weak', 'partially_not_working', 'slow', 'some_damaged', 'some_missing', 'shortage', 'needs_repair' => 'needs_maintenance',
            'very_dirty', 'not_working', 'broken', 'torn' => 'damaged',
            'good' => 'working',
            default => self::normalizeStatus($status),
        };
        $note = trim($note);
        $segment = 'جولة ميدانية' . (trim($tourDate) !== '' ? ' ' . trim($tourDate) : '')
            . ($note !== '' ? ': ' . $note : '');
        try {
            $sameType = [];
            $noSerial = null;
            foreach ($this->getItems($classroomId) as $item) {
                if ((string)$item->item_type !== $itemKey) {
                    continue;
                }
                $sameType[] = $item;
                if (trim((string)($item->serial ?? '')) === '' && $noSerial === null) {
                    $noSerial = $item;
                }
            }
            $existing = $noSerial ?? (count($sameType) === 1 ? $sameType[0] : null);
            if ($existing) {
                $existingNotes = trim((string)($existing->notes ?? ''));
                $mergedNotes = $existingNotes;
                if (!str_contains($existingNotes, $segment)) {
                    $mergedNotes = $existingNotes !== ''
                        ? $existingNotes . "\n" . $segment
                        : $segment;
                }
                // تحديث مباشر للحالة والملاحظات فقط، حتى لا يمس الحفظ
                // العدد/الماركة/التسلسلي/ربط النوع الموجودة
                $this->db->query("UPDATE classroom_items SET status = :status, notes = :notes
                                  WHERE id = :id");
                $this->db->bind(':status', $status);
                $this->db->bind(':notes', $mergedNotes !== '' ? $mergedNotes : null);
                $this->db->bind(':id', (int)$existing->id);
                return (bool)$this->db->execute();
            }
            $quantity = 1;
            if ($itemKey === 'student_chairs') {
                $room = $this->getById($classroomId);
                $capacity = (int)($room->capacity ?? 0);
                $quantity = $capacity > 0 ? $capacity : 1;
            }
            $this->addItem($classroomId, [
                'item_type' => $itemKey,
                'quantity' => $quantity,
                'status' => $status,
                'notes' => $segment,
            ]);
            return true;
        } catch (Throwable $e) {
            error_log('[Classroom::applyInspectionStatus] ' . $e->getMessage());
            return false;
        }
    }

    /** كل العناصر مع بيانات قاعتها (للتصدير والطباعة)، مقيدة بالنطاق */
    public function getAllItemsWithClassroom(?array $allowedLocs = null, ?array $placeTypes = null): array
    {
        if ($allowedLocs !== null && $allowedLocs === []) {
            return [];
        }
        if (self::normalizePlaceTypes($placeTypes) === []) {
            return [];
        }
        try {
            // ملاحظات القاعة نفسها (c.notes) واسم النوع المرتبط: بدونهما
            // التصدير يفقد ملاحظات القاعة وربط العنصر بنوعه عند إعادة الاستيراد
            [$typeCondition, $params] = $this->placeTypeCondition($placeTypes);
            $sql = "SELECT c.id AS classroom_id, c.campus, c.building, c.name AS classroom_name,
                           c.capacity, c.place_type, c.location_id, c.notes AS classroom_notes,
                           ds.name AS spec_name, i.*
                    FROM classrooms c
                    LEFT JOIN classroom_items i ON i.classroom_id = c.id
                    LEFT JOIN device_specs ds ON ds.id = i.spec_id
                    WHERE " . $typeCondition;
            if ($allowedLocs !== null) {
                $placeholders = [];
                foreach (array_values(array_unique(array_map('intval', $allowedLocs))) as $i => $lid) {
                    $placeholders[] = ':loc_' . $i;
                    $params[':loc_' . $i] = $lid;
                }
                $sql .= " AND c.location_id IN (" . implode(',', $placeholders) . ")";
            }
            $sql .= " ORDER BY c.campus ASC, c.building ASC, c.name ASC, i.id ASC";
            try {
                $this->db->query($sql);
                foreach ($params as $k => $v) {
                    $this->db->bind($k, $v);
                }
                return $this->db->resultSet() ?: [];
            } catch (Throwable $e) {
                // كتالوج الأنواع غير موجود بهذه النسخة: نفس الصفوف بدون اسم النوع
                $fallback = str_replace(
                    ['ds.name AS spec_name, ', "LEFT JOIN device_specs ds ON ds.id = i.spec_id"],
                    ['NULL AS spec_name, ', ''],
                    $sql
                );
                $this->db->query($fallback);
                foreach ($params as $k => $v) {
                    $this->db->bind($k, $v);
                }
                return $this->db->resultSet() ?: [];
            }
        } catch (Throwable $e) {
            error_log('[Classroom::getAllItemsWithClassroom] ' . $e->getMessage());
            return [];
        }
    }
}
