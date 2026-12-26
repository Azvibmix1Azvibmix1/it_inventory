<?php

/**
 * تنبيه صيانة الحجوزات: إذا انفتح بلاغ على مكان محجوز (قاعة/معمل/مكتب)
 * وحجزه جاي أو شغال الحين، صاحب الحجز يوصله تنبيه بالجرس (محسوب من
 * الحالة مثل بقية تنبيهات الجرس) وبريد إذا SMTP مهيأ، وزر واتساب
 * للطاقم من صفحة الحجوزات.
 *
 * البريد له حالة محفوظة بكل صف تنبيه (email_status):
 * pending/sending/sent/suppressed/failed مع عدد المحاولات وموعد
 * إعادة المحاولة وقفل مؤقت (lease) ولقطة JSON لتفاصيل الحجز وقت
 * الحدث. فشل الإرسال أو غياب SMTP ما يضيّع التنبيه: إعادة المحاولة
 * تتم انتهازياً مع الجرس وصفحة الحجوزات ومزامنة البلاغات وأحداث
 * التغيير، بتأخير متزايد، وتنبيه الصيانة يتحقق قبل الإرسال إنه لسه
 * ساري (الحجز مؤكد وجاي والبلاغ مفتوح على نفس المكان).
 * تنبيه الصيانة واحد لكل بلاغ وحجز ومستلم (dedupe_key) فتعديل الحجز
 * بدون تغيير مكانه/وقته ما يعيد الإيميل، أما إلغاء/نقل/تعديل الحجز
 * فكل حدث فعلي له صف ومفتاح فريد خاص فيه، فتكرار نفس النقل أو
 * الإلغاء لاحقاً (بعد إعادة تأكيد مثلاً) يبلّغ من جديد.
 * ما نرسل عنوان البلاغ ولا وصفه ولا تعليقاته الداخلية بأي تنبيه —
 * بس المكان ووقت الحجز ورقم البلاغ ورابط الحجوزات.
 *
 * التذكير قبل الموعد يستخدم الجدول نفسه بنوعي reminder_day
 * (قبل ٢٤ ساعة حتى قبل ساعة) وreminder_hour (قبل ساعة حتى البدء)،
 * لكل وقوع حجز ولكل مستلم، بمفتاح مرتبط ببصمة المكان والموعد.
 * لا توجد مهمة مجدولة مضمونة، لذا تُعالج التذكيرات المستحقة
 * انتهازياً وبحدود صغيرة عند تحميل الجرس أو الحجوزات أو لوحة
 * المتابعة، إضافة إلى إنشاء الحجز وتعديله ونقله. الإلغاء أو تغيير
 * المكان/الموعد/المستلم يُبطل التذكير القديم ويكتم بريده غير المرسل.
 */
class BookingMaintenance
{
    private $db;
    private static bool $schemaChecked = false;
    private static ?array $ticketSchema = null;
    private static bool $dueProcessed = false;
    private static bool $remindersProcessed = false;
    private static ?array $equivalentPlaces = null;
    private static ?array $placeIdentities = null;
    private static ?array $locationRows = null;

    /** أقصى محاولات بريد قبل ما يصير الفشل نهائياً */
    private const EMAIL_MAX_ATTEMPTS = 8;
    /** تأخير إعادة المحاولة بالدقائق حسب رقم المحاولة الفاشلة */
    private const EMAIL_BACKOFF_MINUTES = [5, 15, 60, 240, 720, 1440, 1440, 1440];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTables();
    }

    public function ensureTables(bool $force = false): void
    {
        if (self::$schemaChecked && !$force) {
            return;
        }
        self::$schemaChecked = true;
        // مفتاح جلسة مرقّم بالإصدار: جلسة قديمة تقول «الجدول جاهز»
        // ما تمنع ترحيل الأعمدة الجديدة بعد التحديث
        if (!$force && session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_booking_maint_schema_v2_checked'] ?? 0)) < 3600) {
            return;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `booking_maintenance_alerts` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `dedupe_key` VARCHAR(160) NOT NULL,
                `kind` VARCHAR(20) NOT NULL DEFAULT 'maintenance',
                `ticket_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `booking_id` INT UNSIGNED NOT NULL,
                `place_type` VARCHAR(20) NOT NULL DEFAULT '',
                `place_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `owner_user_id` INT UNSIGNED NULL,
                `beneficiary_id` INT UNSIGNED NULL,
                `actor_user_id` INT UNSIGNED NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                `email_status` VARCHAR(20) NOT NULL DEFAULT 'pending',
                `email_attempts` INT UNSIGNED NOT NULL DEFAULT 0,
                `email_next_retry_at` DATETIME NULL,
                `email_last_attempt_at` DATETIME NULL,
                `email_lease_until` DATETIME NULL,
                `email_lease_token` VARCHAR(32) NOT NULL DEFAULT '',
                `email_snapshot` MEDIUMTEXT NULL,
                `email_error` VARCHAR(255) NOT NULL DEFAULT '',
                `email_sent_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_bm_dedupe` (`dedupe_key`),
                KEY `idx_bm_owner` (`owner_user_id`, `status`),
                KEY `idx_bm_booking` (`booking_id`, `status`),
                KEY `idx_bm_ticket` (`ticket_id`, `status`),
                KEY `idx_bm_email_due` (`email_status`, `email_next_retry_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            $this->migrateEmailColumns();
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_booking_maint_schema_v2_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::ensureTables] ' . $e->getMessage());
        }
    }

    /**
     * ترحيل جدول موجود من قبل أعمدة حالة البريد: إضافة الناقص بس،
     * وتعبئة الحالة من email_sent_at والوضع الحالي مرة وحدة وقت
     * الإضافة — المرسل يبقى مرسلاً، والمسكّر بلا بريد يُكتم،
     * والنشط بلا بريد يصير pending عشان يتحاول إرساله (أحداث
     * الإلغاء/النقل القديمة فوق ٣٠ يوم تُكتم بدل إيميل متأخر جداً).
     */
    private function migrateEmailColumns(): void
    {
        $columns = [
            'actor_user_id' => 'INT UNSIGNED NULL',
            'email_status' => "VARCHAR(20) NOT NULL DEFAULT 'pending'",
            'email_attempts' => 'INT UNSIGNED NOT NULL DEFAULT 0',
            'email_next_retry_at' => 'DATETIME NULL',
            'email_last_attempt_at' => 'DATETIME NULL',
            'email_lease_until' => 'DATETIME NULL',
            'email_lease_token' => "VARCHAR(32) NOT NULL DEFAULT ''",
            'email_snapshot' => 'MEDIUMTEXT NULL',
            'email_error' => "VARCHAR(255) NOT NULL DEFAULT ''",
        ];
        $this->db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE()
                            AND TABLE_NAME = 'booking_maintenance_alerts'");
        $existing = [];
        foreach ($this->db->resultSet() ?: [] as $row) {
            $existing[(string)$row->COLUMN_NAME] = true;
        }
        $addedEmailStatus = false;
        foreach ($columns as $name => $definition) {
            if (isset($existing[$name])) {
                continue;
            }
            try {
                $this->db->query("ALTER TABLE `booking_maintenance_alerts`
                                  ADD COLUMN `{$name}` {$definition}");
                $this->db->execute();
                if ($name === 'email_status') {
                    $addedEmailStatus = true;
                }
            } catch (Throwable $e) {
                // عمود انضاف بطلب متزامن: مو خطأ
                error_log('[BookingMaintenance::migrateEmailColumns] ' . $e->getMessage());
            }
        }
        try {
            $this->db->query("ALTER TABLE `booking_maintenance_alerts`
                              ADD KEY `idx_bm_email_due` (`email_status`, `email_next_retry_at`)");
            $this->db->execute();
        } catch (Throwable $e) {
            // الفهرس موجود أصلاً غالباً
        }
        if (!$addedEmailStatus) {
            return;
        }
        $this->db->query("UPDATE booking_maintenance_alerts
                          SET email_status = 'sent', email_attempts = 1
                          WHERE email_sent_at IS NOT NULL");
        $this->db->execute();
        $this->db->query("UPDATE booking_maintenance_alerts
                          SET email_status = 'suppressed'
                          WHERE email_sent_at IS NULL
                            AND (status <> 'active'
                                 OR (kind <> 'maintenance'
                                     AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)))");
        $this->db->execute();
        $this->db->query("UPDATE booking_maintenance_alerts
                          SET email_status = 'pending', email_next_retry_at = NOW()
                          WHERE email_sent_at IS NULL AND status = 'active'
                            AND email_status = 'pending'");
        $this->db->execute();
    }

    /** مخطط البلاغات المتاح: جدول الأماكن وعمودا التوافق */
    private function ticketSchema(): array
    {
        if (self::$ticketSchema !== null) {
            return self::$ticketSchema;
        }
        $schema = ['places' => false, 'lab_id' => false, 'classroom_id' => false,
            'classrooms' => false, 'location_id' => false, 'place_status' => false,
            'classroom_place_type' => false, 'text_columns' => []];
        try {
            $this->db->query("SHOW TABLES LIKE 'ticket_places'");
            $schema['places'] = (bool)$this->db->single();
            $this->db->query("SHOW TABLES LIKE 'classrooms'");
            $schema['classrooms'] = (bool)$this->db->single();
            $this->db->query("SELECT TABLE_NAME, COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE()
                                AND ((TABLE_NAME = 'tickets'
                                      AND COLUMN_NAME IN ('lab_id', 'classroom_id', 'location_id',
                                          'subject', 'title', 'description', 'location_name',
                                          'place_name', 'campus', 'building'))
                                     OR (TABLE_NAME = 'ticket_places' AND COLUMN_NAME = 'status')
                                     OR (TABLE_NAME = 'classrooms' AND COLUMN_NAME = 'place_type'))");
            foreach ($this->db->resultSet() ?: [] as $row) {
                if ((string)$row->TABLE_NAME === 'tickets') {
                    if (in_array((string)$row->COLUMN_NAME,
                        ['subject', 'title', 'description', 'location_name',
                         'place_name', 'campus', 'building'], true)) {
                        $schema['text_columns'][] = (string)$row->COLUMN_NAME;
                    } else {
                        $schema[(string)$row->COLUMN_NAME] = true;
                    }
                } elseif ((string)$row->TABLE_NAME === 'ticket_places') {
                    $schema['place_status'] = true;
                } elseif ((string)$row->TABLE_NAME === 'classrooms') {
                    $schema['classroom_place_type'] = true;
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::ticketSchema] ' . $e->getMessage());
        }
        return self::$ticketSchema = $schema;
    }

    private function openSql(string $alias = 't'): string
    {
        if (!class_exists('Ticket') && defined('APPROOT')
            && is_file(APPROOT . '/models/Ticket.php')) {
            require_once APPROOT . '/models/Ticket.php';
        }
        return class_exists('Ticket')
            ? Ticket::openStatusSql($alias . '.status')
            : "LOWER(TRIM(COALESCE({$alias}.status, ''))) NOT IN ('closed', 'resolved')";
    }

    /**
     * أماكن البلاغات المفتوحة اللي لسه ما خلصت كنص SQL فرعي:
     * (place_type, place_id, ticket_id). ما نرمي أي مصدر ربط قديم:
     * صف الربط ولو نوعه الفعلي مستودع/warehouses_offices/general،
     * وعمودا lab_id/classroom_id ولو فيه صفوف ربط لأماكن ثانية،
     * وlocation_id القديم. المطابقة بعدها بالهوية/اللقطة، فالمستودع
     * الحقيقي (STORE بلا رقم) ما يلتصق بمعمل، أما نسخة «قاعة 1»
     * المعاد تصنيفها فتأثر حجز «مبنى 8 - معمل 1».
     */
    private function openPlacesSql(): ?string
    {
        $schema = $this->ticketSchema();
        $open = $this->openSql('t');
        $parts = [];
        if ($schema['places']) {
            $hasActualType = $schema['classrooms'] && $schema['classroom_place_type'];
            $familyType = $hasActualType
                ? "CASE WHEN LOWER(TRIM(tp.place_type)) IN ('lab', 'labs') THEN 'lab'"
                  . " ELSE COALESCE(NULLIF(LOWER(TRIM(c.place_type)), ''),"
                  . " LOWER(TRIM(tp.place_type))) END"
                : "CASE WHEN LOWER(TRIM(tp.place_type)) IN ('lab', 'labs') THEN 'lab'"
                  . " ELSE LOWER(TRIM(tp.place_type)) END";
            $join = $hasActualType
                ? "LEFT JOIN classrooms c ON LOWER(TRIM(tp.place_type)) NOT IN ('lab', 'labs')"
                  . " AND c.id = tp.place_id"
                : '';
            // البلاغ نفسه مفتوح = المكان تحت الصيانة للشارة والتنبيه،
            // حتى لو صف ربط المكان معلّم done (قد يكون تعليماً جزئياً
            // أو قديماً والبلاغ لم يُغلق). الإغلاق وحده يزيل الشارة.
            $parts[] = "SELECT {$familyType} AS place_type, tp.place_id AS place_id, t.id AS ticket_id
                        FROM tickets t
                        JOIN ticket_places tp ON tp.ticket_id = t.id
                        {$join}
                        WHERE {$open}";
        }
        if ($schema['lab_id']) {
            $notJunction = $schema['places']
                ? " AND NOT EXISTS (SELECT 1 FROM ticket_places tp0 WHERE tp0.ticket_id = t.id"
                  . " AND LOWER(TRIM(tp0.place_type)) IN ('lab', 'labs') AND tp0.place_id = t.lab_id)"
                : '';
            $parts[] = "SELECT 'lab' AS place_type, t.lab_id AS place_id, t.id AS ticket_id
                        FROM tickets t
                        WHERE {$open} AND COALESCE(t.lab_id, 0) > 0{$notJunction}";
        }
        if ($schema['classroom_id']) {
            $hasActualType = $schema['classrooms'] && $schema['classroom_place_type'];
            $typeExpr = $hasActualType
                ? "COALESCE(NULLIF(LOWER(TRIM(c.place_type)), ''), 'classroom')"
                : "'classroom'";
            $join = $hasActualType
                ? 'LEFT JOIN classrooms c ON c.id = t.classroom_id' : '';
            $notJunction = $schema['places']
                ? " AND NOT EXISTS (SELECT 1 FROM ticket_places tp0 WHERE tp0.ticket_id = t.id"
                  . " AND LOWER(TRIM(tp0.place_type)) NOT IN ('lab', 'labs')"
                  . " AND tp0.place_id = t.classroom_id)"
                : '';
            $parts[] = "SELECT {$typeExpr} AS place_type, t.classroom_id AS place_id, t.id AS ticket_id
                        FROM tickets t {$join}
                        WHERE {$open} AND COALESCE(t.classroom_id, 0) > 0{$notJunction}";
        }
        if ($schema['location_id']) {
            $parts[] = "SELECT 'location' AS place_type, t.location_id AS place_id, t.id AS ticket_id
                        FROM tickets t
                        WHERE {$open} AND COALESCE(t.location_id, 0) > 0";
        }
        if ($parts === []) {
            return null;
        }
        return '(' . implode(' UNION ALL ', $parts) . ')';
    }

    /**
     * مكافئات المكان الواحد بسجلات مختلفة: نفس عقدة الموقع، أو نفس
     * الهوية (مقر متوافق + مبنى موحد + رقم صريح) لمعمل/قاعة مكررة
     * أو نسختين من نفس النوع بصيغة مقر/اسم مختلفة. هذا نفس تعريف
     * تنظيف الأماكن المكررة، فبلاغ على «قاعة 1» بمبنى 8 يأثر حجز
     * «مبنى 8 - معمل 1» ولو اختلف place_type وplace_id.
     * ترجع [key => [key,...]] وتشمل المكان نفسه دائماً.
     */
    private function equivalentPlaces(): array
    {
        if (self::$equivalentPlaces !== null) {
            return self::$equivalentPlaces;
        }
        $identities = $this->placeIdentities();
        $parent = [];
        foreach (array_keys($identities) as $key) {
            $parent[$key] = $key;
        }
        $find = function (string $key) use (&$parent, &$find): string {
            if (($parent[$key] ?? $key) === $key) {
                return $key;
            }
            return $parent[$key] = $find($parent[$key]);
        };
        $union = function (string $a, string $b) use (&$parent, $find): void {
            $ra = $find($a);
            $rb = $find($b);
            if ($ra !== $rb) {
                $parent[$rb] = $ra;
            }
        };
        $byLocation = [];
        $bySignature = [];
        foreach ($identities as $key => $identity) {
            if ((int)$identity['location_id'] > 0
                && !in_array((string)($identity['location_type'] ?? ''), ['Campus', 'Building'], true)) {
                // عقدة مكان واحدة قد تشير لها نسختان، لكن عقدة مبنى/
                // مقر مشتركة لا تجمع كل أماكنها: نقيّدها برقم المكان
                // أو اسمه النظيف حتى لا تلتصق أماكن مختلفة.
                $locFamily = in_array((string)$identity['type'],
                    ['lab', 'classroom', 'warehouse'], true) ? 'room' : (string)$identity['type'];
                $locDiscriminator = $identity['number'] !== null
                    ? $locFamily . '|n' . (int)$identity['number']
                    : 'name' . (class_exists('Location')
                        ? Location::normalizeMergeName((string)$identity['clean_name'])
                        : mb_strtolower(trim((string)$identity['clean_name'])));
                $byLocation[(int)$identity['location_id'] . '|' . $locFamily . '|' . $locDiscriminator][] = $key;
            }
            foreach ((array)$identity['signatures'] as $signature) {
                $bySignature[$signature][] = $key;
            }
        }
        foreach (array_merge(array_values($byLocation), array_values($bySignature)) as $keys) {
            for ($i = 1; $i < count($keys); $i++) {
                $union($keys[0], $keys[$i]);
            }
        }
        $groups = [];
        foreach (array_keys($identities) as $key) {
            $groups[$find($key)][] = $key;
        }
        $out = [];
        foreach ($groups as $keys) {
            sort($keys);
            foreach ($keys as $key) {
                $out[$key] = $keys;
            }
        }
        return self::$equivalentPlaces = $out;
    }

    /** شجرة المواقع كما هي، بأي أعمدة متاحة بالنسخة الحالية */
    private function locationRows(): array
    {
        if (self::$locationRows !== null) {
            return self::$locationRows;
        }
        $locations = [];
        try {
            $this->db->query('SELECT * FROM locations ORDER BY id ASC');
            foreach ($this->db->resultSet() ?: [] as $row) {
                if ((int)($row->id ?? 0) > 0) {
                    $locations[(int)$row->id] = $row;
                }
            }
        } catch (Throwable $e) {
            $locations = [];
        }
        return self::$locationRows = $locations;
    }

    /**
     * هويات الأماكن من المعامل وصفوف classrooms كلها (قاعة/مكتب/
     * مستودع) وشجرة المواقع. SELECT * عمداً: عمود ناقص بنسخة قديمة
     * (campus/location_id/place_type) ما يطيّح الهويات كلها ويخفي
     * الشارة، والحقول الغائبة تنقرأ كفارغة وتكملها الشجرة/الاسم.
     */
    private function placeIdentities(): array
    {
        if (self::$placeIdentities !== null) {
            return self::$placeIdentities;
        }
        if (!class_exists('Location') && defined('APPROOT')
            && is_file(APPROOT . '/models/Location.php')) {
            require_once APPROOT . '/models/Location.php';
        }
        $locations = $this->locationRows();
        $identities = [];
        try {
            $this->db->query('SELECT * FROM labs ORDER BY id ASC');
            foreach ($this->db->resultSet() ?: [] as $row) {
                if ((int)($row->id ?? 0) > 0) {
                    $identities['lab:' . (int)$row->id] =
                        $this->placeIdentity('lab', $row, $locations);
                }
            }
        } catch (Throwable $e) {
        }
        try {
            $this->db->query('SELECT * FROM classrooms ORDER BY id ASC');
            foreach ($this->db->resultSet() ?: [] as $row) {
                if ((int)($row->id ?? 0) <= 0) {
                    continue;
                }
                $type = $this->normalizeSourceType((string)($row->place_type ?? 'classroom'));
                if (!in_array($type, ['classroom', 'office', 'warehouse'], true)) {
                    $type = 'classroom';
                }
                $identities[$type . ':' . (int)$row->id] =
                    $this->placeIdentity($type, $row, $locations);
            }
        } catch (Throwable $e) {
        }
        return self::$placeIdentities = $identities;
    }

    /**
     * تفكيك اسم مكان بأي ترتيب عربي: «المقر الرئيسي عسفان - مبنى 8 -
     * معمل 1» و«معمل 1 - مبنى 8» و«مبنى 8 - قاعة رقم ١» كلها تعطي
     * نفس المقر والمبنى والرقم. المقر/المبنى الممرران يغلبان،
     * والمستخرج من الاسم يكمّل الناقص بس.
     */
    private function parsedPlaceParts(string $name, string $campus = '', string $building = ''): array
    {
        $text = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
        $text = strtr($text, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
            '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        if (trim($building) === '') {
            if (class_exists('Location')) {
                [$prefixBuilding] = Location::parseBuildingPrefix($text);
                $building = $prefixBuilding;
            }
            if ($building === ''
                && (preg_match('/(?:مبان[يى]|مبن[يى])\s*[-]?\s*([A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)/u', $text, $m)
                    || preg_match('/\b(?:bld|building|bldg)[\s\-_]*([A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)/iu', $text, $m))) {
                $building = 'مبنى ' . $m[1];
            }
        }
        if (trim($campus) === '') {
            $key = class_exists('Location') ? Location::normalizeMergeName($text)
                : mb_strtolower($text);
            if (str_contains(' ' . $key . ' ', ' عسفان ') || str_contains($key, 'asfan')) {
                $campus = 'المقر الرئيسي عسفان';
            } elseif (str_contains(' ' . $key . ' ', ' طالبات ')
                || str_contains(' ' . $key . ' ', ' فيصليه ')) {
                $campus = 'المقر الرئيسي طالبات';
            }
        }
        $number = null;
        if (preg_match('/(?:قاعة|قاعه|معمل|مختبر|مكتب|classroom|room|lab|laboratory|office)\s*(?:رقم|no\.?|#)?\s*0*(\d+)/iu', $text, $m)) {
            $number = (int)$m[1] > 0 ? (int)$m[1] : null;
        } elseif (class_exists('Location')) {
            $number = Location::placeRoomNumber($text);
        }
        // اسم نظيف للمقارنة: بلا مقر ومبنى وفواصل، وبصيغة موحدة للرقم
        $clean = $text;
        $clean = preg_replace('/(?:مبان[يى]|مبن[يى])\s*[-]?\s*[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*/u', ' ', $clean) ?? $clean;
        $clean = preg_replace('/\b(?:bld|building|bldg)[\s\-_]*[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*/iu', ' ', $clean) ?? $clean;
        $clean = preg_replace('/المقر\s+الرئيسي\s+(?:عسفان|طالبات)/u', ' ', $clean) ?? $clean;
        $clean = trim(preg_replace('/[\s\-–—:،,|]+/u', ' ', $clean) ?? $clean);
        if ($number !== null
            && preg_match('/^(?:قاعة|قاعه|معمل|مختبر|مكتب|classroom|room|lab|laboratory|office)\s*(?:رقم|no\.?|#)?\s*0*\d+$/iu', $clean)) {
            $clean = 'room ' . $number;
        }
        return [
            'campus' => trim($campus),
            'building' => trim($building),
            'number' => $number,
            'clean_name' => $clean !== '' ? $clean : $text,
        ];
    }

    private function placeIdentity(string $type, $row, array $locations): array
    {
        $name = trim((string)($row->name ?? ''));
        $campus = trim((string)($row->campus ?? ''));
        $building = trim((string)($row->building ?? ''));
        $locationId = (int)($row->location_id ?? 0);
        $locationType = $locationId > 0 && isset($locations[$locationId])
            ? (string)($locations[$locationId]->type ?? '') : '';
        $ancestorIds = [];
        $current = $locationId;
        $guard = 0;
        while ($current > 0 && isset($locations[$current]) && $guard++ < 100) {
            $node = $locations[$current];
            $ancestorIds[] = $current;
            $nodeName = trim((string)($node->name_ar ?? $node->name ?? ''));
            $nodeParts = $this->parsedPlaceParts($nodeName);
            if ($building === '' && ((string)($node->type ?? '') === 'Building'
                || $nodeParts['building'] !== '')) {
                $building = $nodeParts['building'] !== '' ? $nodeParts['building'] : $nodeName;
            }
            if ($campus === '' && $nodeParts['campus'] !== '') {
                $campus = $nodeParts['campus'];
            }
            if ((int)($node->parent_id ?? 0) === 0) {
                if ($campus === '') {
                    $campus = $nodeName;
                }
                break;
            }
            $current = (int)$node->parent_id;
        }
        $parts = $this->parsedPlaceParts($name, $campus, $building);
        $campus = $parts['campus'];
        $building = $parts['building'];
        $number = $parts['number'];
        if ($number === null && $locationId > 0 && isset($locations[$locationId])) {
            $nodeName = trim((string)($locations[$locationId]->name_ar
                ?? $locations[$locationId]->name ?? ''));
            $number = $this->parsedPlaceParts($nodeName)['number'];
        }
        $campusKey = $this->campusKey($campus);
        $buildingKey = class_exists('Location') && $building !== ''
            ? Location::buildingKey($building)
            : mb_strtolower(trim($building));
        $signatures = [];
        if ($campusKey !== '' && $buildingKey !== '' && $number !== null) {
            // معمل/قاعة/نسخة مستودع معاد تصنيفها بنفس الرقم والمبنى
            // والمقر: مكان فيزيائي واحد. المكتب ما يدخل بهالتوقيع
            // حتى ما يلتصق بقاعة/معمل بنفس الرقم صدفة.
            if (in_array($type, ['lab', 'classroom', 'warehouse'], true)) {
                $signatures[] = 'room|' . $campusKey . '|' . $buildingKey . '|' . $number;
            }
            $signatures[] = $type . '|' . $campusKey . '|' . $buildingKey . '|' . $number;
        }
        $cleanKey = class_exists('Location')
            ? Location::normalizeMergeName((string)$parts['clean_name'])
            : mb_strtolower(trim((string)$parts['clean_name']));
        if ($campusKey !== '' && $buildingKey !== '' && $cleanKey !== '') {
            $signatures[] = $type . '-name|' . $campusKey . '|' . $buildingKey . '|' . $cleanKey;
            if (in_array($type, ['lab', 'classroom', 'warehouse'], true)) {
                $signatures[] = 'room-name|' . $campusKey . '|' . $buildingKey . '|' . $cleanKey;
            }
        }
        return [
            'type' => $type,
            'id' => (int)$row->id,
            'name' => $name,
            'clean_name' => (string)$parts['clean_name'],
            'campus' => $campus,
            'campus_key' => $campusKey,
            'building' => $building,
            'building_key' => $buildingKey,
            'number' => $number,
            'location_id' => $locationId,
            'location_type' => $locationType,
            'ancestor_ids' => $ancestorIds,
            'signatures' => array_values(array_unique($signatures)),
        ];
    }

    /** مفتاح مقر يوحد الصيغ المعروفة: عسفان، والفيصلية/طالبات */
    private function campusKey(string $campus): string
    {
        $key = class_exists('Location')
            ? Location::normalizeMergeName($campus)
            : mb_strtolower(trim($campus));
        if ($key === '') {
            return '';
        }
        $padded = ' ' . $key . ' ';
        foreach (['عسفان', 'asfan'] as $alias) {
            $aliasKey = class_exists('Location') ? Location::normalizeMergeName($alias) : $alias;
            if (str_contains($padded, ' ' . $aliasKey . ' ')) {
                return 'alias:asfan';
            }
        }
        foreach (['فيصليه', 'فيصلية', 'طالبات', 'faysalyah', 'faisaliyah'] as $alias) {
            $aliasKey = class_exists('Location') ? Location::normalizeMergeName($alias) : $alias;
            if (str_contains($padded, ' ' . $aliasKey . ' ')) {
                return 'alias:faysalyah';
            }
        }
        return $key;
    }

    /** توسيع أماكن لمكافئاتها مع بقاء الأصل أولاً وبدون تكرار */
    private function expandPlaces(array $places): array
    {
        $equivalents = $this->equivalentPlaces();
        $out = [];
        foreach ($places as $place) {
            $type = $this->normalizeSourceType((string)($place['type'] ?? ''));
            $id = (int)($place['id'] ?? 0);
            if ($type === null || $id <= 0) {
                continue;
            }
            if ($type === 'location') {
                $out['location:' . $id] = ['type' => 'location', 'id' => $id];
                continue;
            }
            if ($type === 'warehouses_offices' || $type === 'general') {
                // عائلة بلا نوع محدد: الهوية الموجودة بنفس المعرف تحددها
                $resolved = $this->sourcePlaceKeys((object)[
                    'place_type' => $type, 'place_id' => $id]);
                foreach ($resolved as $key) {
                    [$rType, $rId] = explode(':', $key, 2);
                    $out[$key] = ['type' => $rType, 'id' => (int)$rId];
                    foreach ((array)($equivalents[$key] ?? []) as $equivalent) {
                        [$eqType, $eqId] = explode(':', $equivalent, 2);
                        $out[$equivalent] = ['type' => $eqType, 'id' => (int)$eqId];
                    }
                }
                continue;
            }
            $key = $type . ':' . $id;
            $out[$key] = ['type' => $type, 'id' => $id];
            foreach ((array)($equivalents[$key] ?? []) as $equivalent) {
                [$eqType, $eqId] = explode(':', $equivalent, 2);
                $out[$equivalent] = ['type' => $eqType, 'id' => (int)$eqId];
            }
        }
        return array_values($out);
    }

    private function normalizeBookableType(string $type): ?string
    {
        $type = mb_strtolower(trim($type));
        $map = [
            'lab' => 'lab', 'labs' => 'lab',
            'classroom' => 'classroom', 'classrooms' => 'classroom', 'room' => 'classroom',
            'office' => 'office', 'offices' => 'office',
            'معمل' => 'lab', 'مختبر' => 'lab',
            'قاعة' => 'classroom', 'قاعه' => 'classroom',
            'مكتب' => 'office',
        ];
        return $map[$type] ?? null;
    }

    /** نوع مصدر بلاغ، ويشمل صيغاً قديمة ما تنحجز بنفسها */
    private function normalizeSourceType(string $type): ?string
    {
        $type = mb_strtolower(trim($type));
        $map = [
            'lab' => 'lab', 'labs' => 'lab',
            'classroom' => 'classroom', 'classrooms' => 'classroom', 'room' => 'classroom',
            'office' => 'office', 'offices' => 'office',
            'warehouse' => 'warehouse', 'warehouses' => 'warehouse',
            'warehouses_offices' => 'warehouses_offices',
            'warehouse_office' => 'warehouses_offices',
            'general' => 'general', 'location' => 'location',
            'معمل' => 'lab', 'مختبر' => 'lab',
            'قاعة' => 'classroom', 'قاعه' => 'classroom',
            'مكتب' => 'office', 'مستودع' => 'warehouse', 'عام' => 'general',
        ];
        return $map[$type] ?? null;
    }

    /**
     * مفاتيح هوية صف بلاغ: النوع المخزن/الفعلي أولاً، ولو كان
     * warehouses_offices/general أو الهوية غائبة بهالنوع جرّب بقية
     * أنواع نفس المعرف (صفوف classrooms فضاء معرفات واحد).
     */
    private function sourcePlaceKeys($row): array
    {
        $type = $this->normalizeSourceType((string)($row->place_type ?? ''));
        $id = (int)($row->place_id ?? 0);
        if ($type === null || $type === 'location' || $id <= 0) {
            return [];
        }
        $identities = $this->placeIdentities();
        if (isset($identities[$type . ':' . $id])) {
            return [$type . ':' . $id];
        }
        $candidates = $type === 'general'
            ? ['classroom', 'office', 'warehouse', 'lab']
            : ($type === 'lab' ? ['lab', 'classroom', 'office', 'warehouse']
                : ['classroom', 'office', 'warehouse', 'lab']);
        $keys = [];
        foreach ($candidates as $candidate) {
            if (isset($identities[$candidate . ':' . $id])) {
                $keys[] = $candidate . ':' . $id;
            }
        }
        if ($keys !== []) {
            return $keys;
        }
        return in_array($type, ['lab', 'classroom', 'office', 'warehouse'], true)
            ? [$type . ':' . $id] : [];
    }

    /** صفوف أماكن البلاغات المفتوحة: place_type/place_id/ticket_id */
    private function openPlaceRows(): array
    {
        $rows = [];
        $sub = $this->openPlacesSql();
        if ($sub !== null) {
            try {
                $this->db->query("SELECT place_type, place_id, ticket_id
                                  FROM {$sub} x
                                  WHERE place_id > 0");
                $rows = $this->db->resultSet() ?: [];
            } catch (Throwable $e) {
                error_log('[BookingMaintenance::openPlaceRows] ' . $e->getMessage());
            }
        }
        // نص العنوان/الموقع الصريح مصدر مستقل دائماً، حتى لو وُجد
        // صف ربط أو lab_id/classroom_id/location_id أو كان صف الربط
        // done أو يشير لنسخة مكررة/محذوفة. هذه كانت بوابة إخفاء
        // الشارة: بلاغ عنوانه «... مبنى 8 - معمل 1» وله ربط مكان
        // لم يكن يصل أبداً لمطابقة النص الصارمة.
        foreach ($this->openTextTicketRows() as $row) {
            $rows[] = $row;
        }
        return $rows;
    }

    /** كل بلاغ مفتوح عنوانه/موقعه يذكر مبنى ورقم مكان صراحة */
    private function openTextTicketRows(): array
    {
        $schema = $this->ticketSchema();
        $cols = array_values(array_intersect(
            ['subject', 'title', 'location_name', 'place_name', 'campus', 'building'],
            (array)($schema['text_columns'] ?? [])));
        if ($cols === []) {
            return [];
        }
        $select = implode(', ', array_map(fn($c) => 't.' . $c, $cols));
        try {
            // بلا بوابات ربط/done وبلا حد يخفي بلاغاً قديماً مفتوحاً؛
            // لا يخرج إلا نص فيه مبنى + رقم، والمطابقة بعدها صارمة
            // بالمبنى والرقم والمقر المتوافق وعائلة النوع.
            $this->db->query("SELECT t.id AS ticket_id, {$select}
                              FROM tickets t WHERE " . $this->openSql('t') . "
                              ORDER BY t.id DESC");
            $out = [];
            foreach ($this->db->resultSet() ?: [] as $row) {
                $text = $this->ticketPlaceText($row);
                if ($text !== '') {
                    $out[] = (object)[
                        'place_type' => 'text',
                        'place_id' => (int)$row->ticket_id,
                        'ticket_id' => (int)$row->ticket_id,
                        'place_text' => $text,
                    ];
                }
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::openTextTicketRows] ' . $e->getMessage());
            return [];
        }
    }

    /** نص المكان الصريح من العنوان/الموقع فقط، لا من الوصف */
    private function ticketPlaceText($ticket): string
    {
        $head = trim(implode(' - ', array_filter([
            renamedTicketSubject(trim((string)($ticket->subject ?? ''))),
            trim((string)($ticket->title ?? '')),
            trim((string)($ticket->location_name ?? '')),
            trim((string)($ticket->place_name ?? '')),
            trim((string)($ticket->campus ?? '')),
            trim((string)($ticket->building ?? '')),
        ], fn($v) => $v !== '')));
        $parts = $this->parsedPlaceParts($head);
        return $parts['building'] !== '' && $parts['number'] !== null
            ? $head : '';
    }

    /**
     * مطابقة نص بلاغ (عنوانه) بحجز: لازم مبنى ورقم مكان صريحين
     * بالنص ويطابقون لقطة الحجز/هويته، والمقر متوافق لو معروف
     * بالطرفين، ونوع المكان المذكور من نفس العائلة. مثال:
     * «بلاغ فريق المعامل — المقر الرئيسي عسفان - مبنى 8 -
     * معمل 1» يطابق حجز «مبنى 8 - معمل 1» بالمقر الرئيسي عسفان،
     * وما يطابق معمل 2 ولا مبنى ثاني.
     */
    private function ticketTextMatchesBooking(string $text, $booking): bool
    {
        $type = $this->normalizeBookableType((string)($booking->place_type ?? ''));
        if ($type === null || trim($text) === '') {
            return false;
        }
        $identity = $this->placeIdentities()[$type . ':' . (int)($booking->place_id ?? 0)] ?? null;
        $probe = (object)[
            'place_type' => $type,
            'place_name' => trim((string)($booking->place_name ?? '')) !== ''
                ? (string)$booking->place_name : (string)($identity['name'] ?? ''),
            'campus' => trim((string)($booking->campus ?? '')) !== ''
                ? (string)$booking->campus : (string)($identity['campus'] ?? ''),
            'building' => trim((string)($booking->building ?? '')) !== ''
                ? (string)$booking->building : (string)($identity['building'] ?? ''),
        ];
        return $this->ticketTextMatchesParts($text, $probe);
    }

    private function ticketTextMatchesIdentity(string $text, array $identity): bool
    {
        $type = (string)($identity['type'] ?? '');
        if ($type === 'warehouse') {
            $type = 'lab';
        }
        if (!in_array($type, ['lab', 'classroom', 'office'], true)) {
            return false;
        }
        return $this->ticketTextMatchesParts($text, (object)[
            'place_type' => $type,
            'place_name' => (string)($identity['name'] ?? ''),
            'campus' => (string)($identity['campus'] ?? ''),
            'building' => (string)($identity['building'] ?? ''),
        ]);
    }

    private function ticketTextMatchesParts(string $text, $probe): bool
    {
        $ticketParts = $this->parsedPlaceParts($text);
        if ($ticketParts['building'] === '' || $ticketParts['number'] === null) {
            return false;
        }
        $bookingParts = $this->parsedPlaceParts(
            (string)($probe->place_name ?? ''),
            (string)($probe->campus ?? ''),
            (string)($probe->building ?? ''));
        if ($bookingParts['building'] === '' || $bookingParts['number'] === null
            || (int)$bookingParts['number'] !== (int)$ticketParts['number']) {
            return false;
        }
        $buildingKey = fn(string $b): string => class_exists('Location')
            ? Location::buildingKey($b) : mb_strtolower(trim($b));
        if ($buildingKey((string)$ticketParts['building'])
            !== $buildingKey((string)$bookingParts['building'])) {
            return false;
        }
        $ticketCampusKey = $this->campusKey((string)$ticketParts['campus']);
        $bookingCampusKey = $this->campusKey((string)$bookingParts['campus']);
        if ($ticketCampusKey !== '' && $bookingCampusKey !== ''
            && $ticketCampusKey !== $bookingCampusKey) {
            return false;
        }
        if ($ticketCampusKey === '' && $bookingCampusKey !== ''
            && trim((string)$bookingParts['campus']) !== '') {
            // مقر غير معروف الصيغة: لو النص يذكر مقراً ثانياً صراحة
            // (فيه كلمة مقر/جامعة/كلية) وما يذكر مقر الحجز، ارفض
            $norm = fn(string $v): string => class_exists('Location')
                ? Location::normalizeMergeName($v) : mb_strtolower(trim($v));
            $textNorm = $norm($text);
            $campusNorm = $norm((string)$bookingParts['campus']);
            if ($campusNorm !== '' && !str_contains($textNorm, $campusNorm)
                && preg_match('/مقر|جامعه|جامعة|كليه|كلية/u', $textNorm)) {
                return false;
            }
        }
        // نوع المكان المذكور بالنص لازم من عائلة الحجز
        $mentioned = null;
        if (preg_match('/معمل|مختبر|\blab\b|laboratory/iu', $text)) {
            $mentioned = 'lab';
        } elseif (preg_match('/قاعة|قاعه|classroom|\broom\b/iu', $text)) {
            $mentioned = 'classroom';
        } elseif (preg_match('/مكتب|\boffice\b/iu', $text)) {
            $mentioned = 'office';
        }
        $bookingType = (string)($probe->place_type ?? '');
        if ($mentioned !== null && $mentioned !== $bookingType
            && !(in_array($mentioned, ['lab', 'classroom'], true)
                && in_array($bookingType, ['lab', 'classroom'], true))) {
            return false;
        }
        return true;
    }

    /** خريطة مكان مكافئ => أرقام بلاغات مفتوحة تأثره */
    private function openTicketsByEquivalentPlace(): array
    {
        $map = [];
        $identityIndex = [];
        foreach ($this->placeIdentities() as $key => $identity) {
            if ((string)($identity['building_key'] ?? '') !== ''
                && ($identity['number'] ?? null) !== null) {
                $identityIndex[(string)$identity['building_key'] . '|'
                    . (int)$identity['number']][$key] = $identity;
            }
        }
        foreach ($this->openPlaceRows() as $row) {
            if ((string)($row->place_type ?? '') === 'text') {
                $parts = $this->parsedPlaceParts((string)($row->place_text ?? ''));
                $buildingKey = class_exists('Location') && $parts['building'] !== ''
                    ? Location::buildingKey((string)$parts['building'])
                    : mb_strtolower(trim((string)$parts['building']));
                $candidates = $parts['number'] === null ? []
                    : (array)($identityIndex[$buildingKey . '|' . (int)$parts['number']] ?? []);
                foreach ($candidates as $key => $identity) {
                    if ($this->ticketTextMatchesIdentity(
                        (string)($row->place_text ?? ''), $identity)) {
                        $map[$key][(int)$row->ticket_id] = true;
                    }
                }
                continue;
            }
            foreach ($this->sourcePlaceKeys($row) as $key) {
                [$type, $id] = explode(':', $key, 2);
                foreach ($this->expandPlaces([['type' => $type, 'id' => (int)$id]]) as $place) {
                    $map[$place['type'] . ':' . $place['id']][(int)$row->ticket_id] = true;
                }
            }
        }
        return $map;
    }

    /**
     * مطابقة لقطة حجز بهوية مكان بلاغ لو تغيّر المعرف أو اندمج.
     * المقر والمبنى: لو الاثنين موجودين بالطرفين لازم يطابقون،
     * ولو واحد ناقص من طرف يكفي الثاني مع نفس الرقم — هوية قديمة
     * بلا مقر ما تخفي الشارة. الرقم أو الاسم النظيف لازم يطابق.
     */
    private function bookingSnapshotMatchesPlace($booking, array $identity): bool
    {
        $bookingType = $this->normalizeBookableType((string)($booking->place_type ?? ''));
        if ($bookingType === null) {
            return false;
        }
        $identityType = (string)($identity['type'] ?? '');
        $sameFamily = $bookingType === $identityType
            || (in_array($bookingType, ['lab', 'classroom'], true)
                && in_array($identityType, ['lab', 'classroom', 'warehouse'], true))
            || ($bookingType === 'office' && $identityType === 'warehouse');
        if (!$sameFamily) {
            return false;
        }
        $parts = $this->parsedPlaceParts(
            (string)($booking->place_name ?? ''),
            (string)($booking->campus ?? ''),
            (string)($booking->building ?? ''));
        $campusKey = $this->campusKey((string)$parts['campus']);
        $identityCampusKey = (string)($identity['campus_key'] ?? '');
        $buildingKey = class_exists('Location') && $parts['building'] !== ''
            ? Location::buildingKey((string)$parts['building'])
            : mb_strtolower(trim((string)$parts['building']));
        $identityBuildingKey = (string)($identity['building_key'] ?? '');
        $campusMatch = $campusKey !== '' && $campusKey === $identityCampusKey;
        $buildingMatch = $buildingKey !== '' && $buildingKey === $identityBuildingKey;
        if (($campusKey !== '' && $identityCampusKey !== '' && !$campusMatch)
            || ($buildingKey !== '' && $identityBuildingKey !== '' && !$buildingMatch)
            || (!$campusMatch && !$buildingMatch)) {
            return false;
        }
        if ($parts['number'] !== null && ($identity['number'] ?? null) !== null) {
            return (int)$parts['number'] === (int)$identity['number'];
        }
        $cleanKey = class_exists('Location')
            ? Location::normalizeMergeName((string)$parts['clean_name'])
            : mb_strtolower(trim((string)$parts['clean_name']));
        $identityCleanKey = class_exists('Location')
            ? Location::normalizeMergeName((string)($identity['clean_name'] ?? ''))
            : mb_strtolower(trim((string)($identity['clean_name'] ?? '')));
        return $cleanKey !== '' && $cleanKey === $identityCleanKey;
    }

    /** هوية عقدة موقع ومسارها: مقر/مبنى/رقم/اسم نظيف/أسلاف */
    private function locationIdentity(int $locationId): ?array
    {
        $locations = $this->locationRows();
        if ($locationId <= 0 || !isset($locations[$locationId])) {
            return null;
        }
        $campus = '';
        $building = '';
        $ancestorIds = [];
        $current = $locationId;
        $guard = 0;
        while ($current > 0 && isset($locations[$current]) && $guard++ < 100) {
            $node = $locations[$current];
            $ancestorIds[] = $current;
            $nodeName = trim((string)($node->name_ar ?? $node->name ?? ''));
            $nodeParts = $this->parsedPlaceParts($nodeName);
            if ($building === '' && ((string)($node->type ?? '') === 'Building'
                || $nodeParts['building'] !== '')) {
                $building = $nodeParts['building'] !== '' ? $nodeParts['building'] : $nodeName;
            }
            if ($campus === '' && $nodeParts['campus'] !== '') {
                $campus = $nodeParts['campus'];
            }
            if ((int)($node->parent_id ?? 0) === 0) {
                if ($campus === '') {
                    $campus = $nodeName;
                }
                break;
            }
            $current = (int)$node->parent_id;
        }
        $node = $locations[$locationId];
        $nodeName = trim((string)($node->name_ar ?? $node->name ?? ''));
        $parts = $this->parsedPlaceParts($nodeName, $campus, $building);
        return [
            'type' => 'location',
            'id' => $locationId,
            'name' => $nodeName,
            'clean_name' => (string)$parts['clean_name'],
            'campus_key' => $this->campusKey((string)$parts['campus']),
            'building_key' => class_exists('Location') && $parts['building'] !== ''
                ? Location::buildingKey((string)$parts['building'])
                : mb_strtolower(trim((string)$parts['building'])),
            'number' => $parts['number'],
            'ancestor_ids' => $ancestorIds,
        ];
    }

    /** حجز يطابق بلاغاً مربوطاً بعقدة موقع بس */
    private function bookingMatchesLocation($booking, int $locationId): bool
    {
        $identity = $this->locationIdentity($locationId);
        if ($identity === null) {
            return false;
        }
        $type = $this->normalizeBookableType((string)($booking->place_type ?? ''));
        $bookingParts = $this->parsedPlaceParts(
            (string)($booking->place_name ?? ''),
            (string)($booking->campus ?? ''),
            (string)($booking->building ?? ''));
        if ($bookingParts['number'] !== null && $identity['number'] !== null
            && (int)$bookingParts['number'] !== (int)$identity['number']) {
            return false;
        }
        $bookingIdentity = $type !== null
            ? ($this->placeIdentities()[$type . ':' . (int)($booking->place_id ?? 0)] ?? null)
            : null;
        if ($bookingIdentity !== null) {
            $bookingAncestors = array_map('intval', (array)($bookingIdentity['ancestor_ids'] ?? []));
            if (in_array($locationId, $bookingAncestors, true)
                && ($identity['number'] !== null
                    || (int)($bookingIdentity['location_id'] ?? 0) === $locationId)) {
                return true;
            }
            if ((int)($bookingIdentity['location_id'] ?? 0) > 0
                && in_array((int)$bookingIdentity['location_id'],
                    array_map('intval', (array)$identity['ancestor_ids']), true)) {
                return true;
            }
        }
        // لقطة الحجز ضد مسار العقدة، بنفس قواعد نقص المقر/المبنى.
        // عقدة مبنى بلا رقم ما تطابق كل أماكن المبنى: الرقم/الاسم لازم.
        if ($identity['number'] === null
            && in_array($identity['clean_name'], ['', 'room'], true)) {
            return false;
        }
        $probe = $identity;
        $probe['type'] = $type ?? 'lab';
        return $this->bookingSnapshotMatchesPlace($booking, $probe);
    }

    /** أرقام بلاغات مفتوحة تأثر حجزاً بمعرّفه أو مكافئاته أو لقطته أو موقعه */
    private function ticketIdsForBooking($booking, array $byPlace, array $openRows): array
    {
        $type = $this->normalizeBookableType((string)($booking->place_type ?? ''));
        $ticketIds = [];
        if ($type !== null) {
            foreach (array_keys((array)($byPlace[$type . ':' . (int)$booking->place_id] ?? [])) as $ticketId) {
                $ticketIds[(int)$ticketId] = true;
            }
        }
        $identities = $this->placeIdentities();
        foreach ($openRows as $row) {
            $rowType = $this->normalizeSourceType((string)($row->place_type ?? ''));
            if ((string)($row->place_type ?? '') === 'text') {
                if ($this->ticketTextMatchesBooking(
                    (string)($row->place_text ?? ''), $booking)) {
                    $ticketIds[(int)$row->ticket_id] = true;
                }
                continue;
            }
            if ($rowType === 'location') {
                if ($this->bookingMatchesLocation($booking, (int)$row->place_id)) {
                    $ticketIds[(int)$row->ticket_id] = true;
                }
                continue;
            }
            foreach ($this->sourcePlaceKeys($row) as $key) {
                $identity = $identities[$key] ?? null;
                if ($identity !== null && $this->bookingSnapshotMatchesPlace($booking, $identity)) {
                    $ticketIds[(int)$row->ticket_id] = true;
                    break;
                }
            }
        }
        $out = array_map('intval', array_keys($ticketIds));
        sort($out);
        return $out;
    }

    /** عدد البلاغات المفتوحة لكل مكان: ['lab:1' => 2, ...] */
    public function openTicketCounts(): array
    {
        $out = [];
        foreach ($this->openTicketsByEquivalentPlace() as $key => $ticketIds) {
            $out[$key] = count($ticketIds);
        }
        return $out;
    }

    /** تاريخ الحجز بصيغة Y-m-d أو '' لو غير صالح */
    private function bookingDate($booking): string
    {
        $rawDate = trim((string)($booking->booking_date ?? ''));
        $date = substr($rawDate, 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $ts = strtotime($rawDate);
            $date = $ts === false ? '' : date('Y-m-d', $ts);
        }
        return $date;
    }

    /**
     * حجز ساري: مو ملغي (بأي صيغة قديمة/عربية) وتاريخه صالح.
     * ما نعتمد status='confirmed' حرفياً: اختلاف صيغة كان يخفي
     * الشارة عن حجز ظاهر مؤكد بالواجهة.
     */
    private function isActiveBooking($booking): bool
    {
        $status = mb_strtolower(trim((string)($booking->status ?? '')));
        if (in_array($status, ['cancelled', 'canceled', 'rejected',
            'ملغي', 'ملغى', 'ملغية', 'مرفوض'], true)) {
            return false;
        }
        return $this->bookingDate($booking) !== '';
    }

    /** مؤكد فعلياً (التذكيرات لا تُرسل لحجز ما زال بانتظار الموافقة) */
    private function isConfirmedBooking($booking): bool
    {
        $status = mb_strtolower(trim((string)($booking->status ?? '')));
        return $status === 'confirmed' && $this->bookingDate($booking) !== '';
    }

    /**
     * حجز ساري وجاي للتنبيهات: تاريخه اليوم أو بعده بتوقيت PHP.
     * ما نعتمد NOW() بقاعدة البيانات. الشارة وحدها ما تستخدم هالشرط
     * (شوف affectedForBookings): حجز أمس المؤكد على مكان لسه تحت
     * الصيانة لازم تبقى شارته ظاهرة، أما الجرس والبريد وقسم
     * الانتباه فبس للجاي.
     */
    private function isActiveFutureBooking($booking): bool
    {
        return $this->isActiveBooking($booking)
            && $this->bookingDate($booking) >= date('Y-m-d');
    }

    /**
     * الحجوزات المتأثرة بصيانة من قائمة معرّفات:
     * [booking_id => ['tickets' => [ids], 'count' => n]]
     * مؤكد ومكانه (أو مكافئه المكرر) عليه بلاغ مفتوح ما خلص.
     * افتراضياً بس الجاي (للجرس والبريد والمزامنة)، وبـ$includePast
     * يشمل اللي مرّ يومه بعد — للشارة بصفحة الحجوزات بس، عشان ما
     * تختفي عن حجز مؤكد لمجرد إن اليوم اللي بعده جاء والبلاغ لسه
     * مفتوح. الملغي مستبعد بالحالتين.
     */
    public function affectedForBookings(array $bookingIds, bool $includePast = false): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $bookingIds), fn($v) => $v > 0)));
        if ($ids === []) {
            return [];
        }
        $holders = [];
        foreach ($ids as $i => $id) {
            $holders[] = ':bid' . $i;
        }
        try {
            $this->db->query("SELECT * FROM bookings
                              WHERE id IN (" . implode(',', $holders) . ")
                              ORDER BY booking_date ASC, start_time ASC");
            foreach ($ids as $i => $id) {
                $this->db->bind(':bid' . $i, $id);
            }
            $bookings = array_values(array_filter(
                $this->db->resultSet() ?: [],
                fn($b) => $includePast
                    ? $this->isActiveBooking($b)
                    : $this->isActiveFutureBooking($b)));
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::affectedForBookings] ' . $e->getMessage());
            return [];
        }
        if ($bookings === []) {
            return [];
        }
        $openRows = $this->openPlaceRows();
        if ($openRows === []) {
            return [];
        }
        $byPlace = [];
        foreach ($openRows as $row) {
            foreach ($this->sourcePlaceKeys($row) as $key) {
                [$type, $id] = explode(':', $key, 2);
                foreach ($this->expandPlaces([['type' => $type, 'id' => (int)$id]]) as $place) {
                    $byPlace[$place['type'] . ':' . $place['id']][(int)$row->ticket_id] = true;
                }
            }
        }
        $out = [];
        foreach ($bookings as $booking) {
            $ticketIds = $this->ticketIdsForBooking($booking, $byPlace, $openRows);
            if ($ticketIds !== []) {
                $out[(int)$booking->id] = ['tickets' => $ticketIds, 'count' => count($ticketIds)];
            }
        }
        return $out;
    }

    /** حجوزاتي المتأثرة (للجرس): صف لكل حجز مع عدد البلاغات */
    public function affectedForUser(int $userId, int $limit = 10): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $this->db->query("SELECT * FROM bookings
                              WHERE (booked_by_user_id = :uid OR created_by = :uid2)
                              ORDER BY booking_date ASC, start_time ASC
                              LIMIT 200");
            $this->db->bind(':uid', $userId);
            $this->db->bind(':uid2', $userId);
            $bookings = array_values(array_filter(
                $this->db->resultSet() ?: [],
                fn($b) => $this->isActiveFutureBooking($b)));
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::affectedForUser] ' . $e->getMessage());
            return [];
        }
        if ($bookings === []) {
            return [];
        }
        $affected = $this->affectedForBookings(
            array_map(fn($b) => (int)$b->id, $bookings));
        $out = [];
        foreach ($bookings as $booking) {
            $tickets = (array)($affected[(int)$booking->id]['tickets'] ?? []);
            if ($tickets === []) {
                continue;
            }
            $booking->ticket_count = count($tickets);
            $booking->first_ticket_id = (int)$tickets[0];
            $out[] = $booking;
            if (count($out) >= max(1, min(25, $limit))) {
                break;
            }
        }
        return $out;
    }

    /** إشعارات إلغاء/نقل/تعديل وصلتني من غيري (آخر ٣٠ يوم) للجرس */
    public function noticesForUser(int $userId, int $limit = 10, bool $retry = true): array
    {
        if ($userId <= 0) {
            return [];
        }
        // الجرس يمر بكل صفحة: فرصة لإنشاء التذكيرات المستحقة
        // وإعادة محاولة بريد مستحق (مرة وحدة بالطلب وبحد صغير،
        // والمفاتيح والقفل يمنعان التكرار)
        $this->processDueReminders(20);
        $this->processWaitlistOffers();
        $this->processDueEmails(5);
        try {
            $this->db->query("SELECT a.id AS alert_id, a.kind, a.created_at AS alert_at,
                                     a.email_snapshot AS alert_snapshot, b.*
                              FROM booking_maintenance_alerts a
                              LEFT JOIN bookings b ON b.id = a.booking_id
                              WHERE a.owner_user_id = :uid AND a.status = 'active'
                                AND a.kind IN ('cancelled', 'moved', 'updated', 'reminder_day', 'reminder_hour', 'waitlist_available', 'approval_requested', 'approved', 'rejected', 'direct_approved')
                                AND a.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                              ORDER BY a.created_at DESC
                              LIMIT 25");
            $this->db->bind(':uid', $userId);
            $rows = $this->db->resultSet() ?: [];
            // التذكير يختفي من الجرس فور بدء الحجز أو إلغائه، حتى لو
            // لم تُعالج عملية الإبطال بعد في هذا الطلب.
            $rows = array_values(array_filter($rows, function ($row) {
                if (!in_array((string)($row->kind ?? ''), ['reminder_day', 'reminder_hour'], true)) {
                    return true;
                }
                $start = $this->bookingStartTimestamp($row);
                return $this->isConfirmedBooking($row) && $start !== null && $start > time();
            }));
            $rows = array_values(array_filter($rows, function ($row) {
                if ((string)($row->kind ?? '') === 'approval_requested') {
                    if ((string)($row->status ?? '') !== 'pending') {
                        return false;
                    }
                    $snapshot = json_decode((string)($row->alert_snapshot ?? ''), true);
                    $snapshotStage = is_array($snapshot)
                        ? (string)($snapshot['approval_stage'] ?? '') : '';
                    $currentStage = (string)($row->approval_stage ?? '') === 'direct_manager'
                        ? 'direct_manager' : 'section';
                    return $snapshotStage === '' || $snapshotStage === $currentStage;
                }
                return true;
            }));
            $rows = array_values(array_filter($rows, function ($row) {
                if ((string)($row->kind ?? '') !== 'waitlist_available') {
                    return true;
                }
                $snapshot = json_decode((string)($row->alert_snapshot ?? ''), true);
                $expires = is_array($snapshot)
                    ? strtotime((string)($snapshot['offer_expires_at'] ?? '')) : false;
                return $expires !== false && $expires > time();
            }));
            return array_slice($rows, 0, max(1, min(25, $limit)));
        } catch (Throwable $e) {
            // الجدول اختياري: لو انحذف/اتصفّرت القاعدة وكاش الجلسة
            // يقول إنه موجود، أنشئه وحاول مرة وحدة بدل الصمت ساعة
            if ($retry) {
                $this->ensureTables(true);
                return $this->noticesForUser($userId, $limit, false);
            }
            return [];
        }
    }

    /**
     * مزامنة تنبيهات بلاغ: انفتح/رجع انفتح/مكان رجع pending يبلّغ
     * أصحاب الحجوزات المتأثرة (بريد مرة وحدة لكل بلاغ وحجز ومستلم
     * بكل فترة تأثر)، وانقفل البلاغ أو خلص مكان يسكّر تنبيهاته
     * ويكتم بريدها اللي ما انرسل. الفاعل هنا ما يُكتم: فتح البلاغ
     * نفسه حدث جديد على أصحاب الحجوزات ولو كان واحد منهم.
     * ما يوقف إنشاء البلاغ أبداً لو فشل التنبيه.
     */
    public function syncTicket(int $ticketId): void
    {
        if ($ticketId <= 0) {
            return;
        }
        try {
            $schema = $this->ticketSchema();
            $cols = 'id, status'
                . ($schema['lab_id'] ? ', lab_id' : ', NULL AS lab_id')
                . ($schema['classroom_id'] ? ', classroom_id' : ', NULL AS classroom_id')
                . ($schema['location_id'] ? ', location_id' : ', NULL AS location_id');
            foreach (['subject', 'title', 'location_name', 'place_name',
                      'campus', 'building', 'description'] as $textCol) {
                $cols .= in_array($textCol, (array)($schema['text_columns'] ?? []), true)
                    ? ', ' . $textCol : ', NULL AS ' . $textCol;
            }
            $this->db->query("SELECT {$cols} FROM tickets WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $ticketId);
            $ticket = $this->db->single();
            if (!$ticket) {
                return;
            }
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            $isClosed = class_exists('Ticket')
                ? Ticket::isClosedStatus($ticket->status ?? '')
                : in_array(mb_strtolower(trim((string)($ticket->status ?? ''))), ['closed', 'resolved'], true);
            if ($isClosed) {
                $this->resolveTicketAlerts($ticketId);
                return;
            }

            $places = $this->pendingPlaces($ticket);
            $bookings = $places !== [] ? $this->affectedBookingsForPlaces($places) : [];
            // العنوان/الموقع الصريح يكمل أي ربط ناقص أو مكرر أو done؛
            // لا بوابة «لا يوجد مكان فعلي» بعد الآن.
            $seen = [];
            foreach ($bookings as $b) {
                $seen[(int)$b->id] = true;
            }
            foreach ($this->affectedBookingsForTicketText(
                $this->ticketPlaceText($ticket)) as $b) {
                if (!isset($seen[(int)$b->id])) {
                    $bookings[] = $b;
                }
            }
            if ($places === [] && $bookings === []) {
                $this->resolveTicketAlerts($ticketId);
                return;
            }
            // مكان خلص/انشال: تنبيهاته تسكّر، بس حجز لسه متأثر
            // بلقطته/موقعه ما ينسكّر ويرجع يتنشط ويعيد البريد كل مزامنة
            $this->resolveStaleTicketAlerts($ticketId, $places,
                array_map(fn($b) => (int)$b->id, $bookings));
            $freshIds = [];
            foreach ($bookings as $booking) {
                foreach ($this->recipients($booking) as $recipient) {
                    $key = 'maint:' . $ticketId . ':' . (int)$booking->id . ':'
                        . ($recipient['user_id'] > 0 ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id']);
                    $alertId = $this->claimMaintenanceAlert($key, $ticketId, $booking, $recipient, 0, false);
                    if ($alertId > 0) {
                        $freshIds[] = $alertId;
                    }
                }
            }
            // الجديد يُرسل الحين، والمستحق من قبل يتحاول معه
            $this->processDueEmails(20, $freshIds);
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::syncTicket] ' . $e->getMessage());
        }
    }

    /**
     * مزامنة تنبيهات صيانة حجوزات بعينها بعد إنشائها أو تعديلها أو
     * نقلها: تنبيه بلاغ ما عاد يأثر (انقفل/المكان تغيّر/الحجز انلغى
     * أو خلص وقته) يسكّر، وبلاغ يأثر الحين ينحجز له تنبيه لو ما فيه
     * نشط. التنبيه النشط المرسل ما ينعاد إرساله مهما تعدّل الحجز،
     * واللي بريده فشل قبل يتحاول من جديد لو استحق.
     * كتم الفاعل محصور بهالسياق وبس لهالحجوزات: اللي أنشأ/نقل حجزاً
     * لمكان عليه صيانة شاف التحذير بنفسه فما يوصله بريد عن نفسه،
     * وبقية أصحاب الحجز (المحجوز له/المستفيد) يبلَّغون عادي.
     */
    public function syncBookings(array $bookingIds, int $actorUserId = 0): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $bookingIds), fn($v) => $v > 0)));
        if ($ids === []) {
            return;
        }
        try {
            $holders = [];
            foreach ($ids as $i => $id) {
                $holders[] = ':bid' . $i;
            }
            $this->db->query('SELECT * FROM bookings WHERE id IN ('
                . implode(',', $holders) . ')');
            foreach ($ids as $i => $id) {
                $this->db->bind(':bid' . $i, $id);
            }
            $bookings = $this->db->resultSet() ?: [];
            $affected = $this->affectedForBookings($ids);
            $freshIds = [];
            foreach ($bookings as $booking) {
                $ticketIds = array_map('intval', (array)($affected[(int)$booking->id]['tickets'] ?? []));
                $this->resolveStaleBookingAlerts($booking, $ticketIds);
                foreach ($ticketIds as $ticketId) {
                    foreach ($this->recipients($booking) as $recipient) {
                        $key = 'maint:' . $ticketId . ':' . (int)$booking->id . ':'
                            . ($recipient['user_id'] > 0 ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id']);
                        $suppressActor = $actorUserId > 0
                            && $recipient['user_id'] === $actorUserId;
                        $alertId = $this->claimMaintenanceAlert(
                            $key, $ticketId, $booking, $recipient, $actorUserId, $suppressActor);
                        if ($alertId > 0) {
                            $freshIds[] = $alertId;
                        }
                    }
                }
            }
            foreach ($bookings as $booking) {
                $this->invalidateStaleReminders($booking);
            }
            $this->processDueReminders(50, $ids);
            $this->processDueEmails(20, $freshIds);
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::syncBookings] ' . $e->getMessage());
        }
    }

    /** أماكن بلاغ مفتوح بكل مصادر الربط، وdone لا يحجب ما دام البلاغ مفتوحاً */
    private function pendingPlaces($ticket): array
    {
        $schema = $this->ticketSchema();
        $places = [];
        if ($schema['places']) {
            try {
                $statusCol = $schema['place_status'] ? 'status' : "'pending' AS status";
                $this->db->query("SELECT place_type, place_id, {$statusCol} FROM ticket_places
                                  WHERE ticket_id = :tid");
                $this->db->bind(':tid', (int)$ticket->id);
                $rows = $this->db->resultSet() ?: [];
                foreach ($rows as $row) {
                    $type = $this->actualPlaceType((string)$row->place_type, (int)$row->place_id);
                    if ($type !== null) {
                        $places[$type . ':' . (int)$row->place_id] =
                            ['type' => $type, 'id' => (int)$row->place_id];
                    }
                }
            } catch (Throwable $e) {
            }
        }
        if ((int)($ticket->lab_id ?? 0) > 0) {
            $places['lab:' . (int)$ticket->lab_id] =
                ['type' => 'lab', 'id' => (int)$ticket->lab_id];
        }
        if ((int)($ticket->classroom_id ?? 0) > 0) {
            $type = $this->actualPlaceType('classroom', (int)$ticket->classroom_id);
            if ($type !== null) {
                $places[$type . ':' . (int)$ticket->classroom_id] =
                    ['type' => $type, 'id' => (int)$ticket->classroom_id];
            }
        }
        if ((int)($ticket->location_id ?? 0) > 0) {
            $places['location:' . (int)$ticket->location_id] =
                ['type' => 'location', 'id' => (int)$ticket->location_id];
        }
        return $this->expandPlaces(array_values($places));
    }

    /**
     * النوع الفعلي لمصدر البلاغ. المستودع يرجع warehouse كمصدر
     * مطابقة (نسخة معاد تصنيفها قد تكون المعمل نفسه)، وgeneral/
     * warehouses_offices تنحل من هوية نفس المعرف.
     */
    private function actualPlaceType(string $type, int $placeId): ?string
    {
        $type = $this->normalizeSourceType($type);
        if ($type === 'lab') {
            return 'lab';
        }
        if ($type === null || $type === 'location') {
            return null;
        }
        $schema = $this->ticketSchema();
        if ($schema['classrooms'] && $schema['classroom_place_type']) {
            try {
                $this->db->query('SELECT place_type FROM classrooms WHERE id = :id LIMIT 1');
                $this->db->bind(':id', $placeId);
                $row = $this->db->single();
                $actual = $this->normalizeSourceType((string)($row->place_type ?? ''));
                if (in_array($actual, ['classroom', 'office', 'warehouse'], true)) {
                    return $actual;
                }
            } catch (Throwable $e) {
            }
        }
        if (in_array($type, ['classroom', 'office', 'warehouse'], true)) {
            return $type;
        }
        $keys = $this->sourcePlaceKeys((object)[
            'place_type' => $type, 'place_id' => $placeId]);
        return $keys !== [] ? explode(':', $keys[0], 2)[0] : null;
    }

    /** حجوزات سارية يطابقها نص عنوان/موقع بلاغ مفتوح */
    private function affectedBookingsForTicketText(string $text): array
    {
        if (trim($text) === '') {
            return [];
        }
        try {
            $this->db->query("SELECT * FROM bookings
                              ORDER BY booking_date ASC, start_time ASC
                              LIMIT 2000");
            $bookings = array_values(array_filter(
                $this->db->resultSet() ?: [],
                fn($b) => $this->isActiveFutureBooking($b)));
        } catch (Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($bookings as $booking) {
            if ($this->ticketTextMatchesBooking($text, $booking)) {
                $out[] = $booking;
                if (count($out) >= 200) {
                    break;
                }
            }
        }
        return $out;
    }

    private function affectedBookingsForPlaces(array $places): array
    {
        $places = $this->expandPlaces($places);
        if ($places === []) {
            return [];
        }
        $placeKeys = [];
        foreach ($places as $place) {
            $placeKeys[$place['type'] . ':' . $place['id']] = true;
        }
        try {
            // كل الحجوزات الجاية المؤكدة: المطابقة بالمعرّف المكافئ
            // أو بلقطة الاسم/المقر/المبنى لو تغيّر معرّف المكان بعد
            // الحجز. الحد واسع والحجوزات الجاية محدودة بطبيعتها.
            $this->db->query("SELECT * FROM bookings
                              ORDER BY booking_date ASC, start_time ASC
                              LIMIT 2000");
            $bookings = array_values(array_filter(
                $this->db->resultSet() ?: [],
                fn($b) => $this->isActiveFutureBooking($b)));
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::affectedBookings] ' . $e->getMessage());
            return [];
        }
        $identities = $this->placeIdentities();
        $out = [];
        foreach ($bookings as $booking) {
            $type = $this->normalizeBookableType((string)($booking->place_type ?? ''));
            if ($type !== null && isset($placeKeys[$type . ':' . (int)$booking->place_id])) {
                $out[] = $booking;
                continue;
            }
            foreach ($places as $place) {
                if (($place['type'] ?? '') === 'location') {
                    if ($this->bookingMatchesLocation($booking, (int)$place['id'])) {
                        $out[] = $booking;
                        break;
                    }
                    continue;
                }
                $identity = $identities[$place['type'] . ':' . $place['id']] ?? null;
                if ($identity !== null && $this->bookingSnapshotMatchesPlace($booking, $identity)) {
                    $out[] = $booking;
                    break;
                }
            }
            if (count($out) >= 200) {
                break;
            }
        }
        return $out;
    }

    /** أصحاب الحجز: المحجوز له ومنشئه والمستفيد، بدون تكرار */
    private function recipients($booking): array
    {
        $out = [];
        foreach ([(int)($booking->booked_by_user_id ?? 0), (int)($booking->created_by ?? 0)] as $uid) {
            if ($uid > 0) {
                $out['u' . $uid] = ['user_id' => $uid, 'beneficiary_id' => 0];
            }
        }
        $beneficiaryId = (int)($booking->beneficiary_id ?? 0);
        if ($beneficiaryId > 0) {
            $out['b' . $beneficiaryId] = ['user_id' => 0, 'beneficiary_id' => $beneficiaryId];
        }
        return array_values($out);
    }

    /** مستلم التذكير: المحجوز له أو المستفيد، والمنشئ عند غيابهما فقط */
    private function reminderRecipients($booking): array
    {
        $bookedBy = (int)($booking->booked_by_user_id ?? 0);
        $beneficiaryId = (int)($booking->beneficiary_id ?? 0);
        if ($bookedBy > 0 || $beneficiaryId > 0) {
            $out = [];
            if ($bookedBy > 0) {
                $out[] = ['user_id' => $bookedBy, 'beneficiary_id' => 0];
            }
            if ($beneficiaryId > 0) {
                $out[] = ['user_id' => 0, 'beneficiary_id' => $beneficiaryId];
            }
            return $out;
        }
        $creator = (int)($booking->created_by ?? 0);
        return $creator > 0
            ? [['user_id' => $creator, 'beneficiary_id' => 0]] : [];
    }

    /** لقطة تفاصيل الحجز وقت الحدث، عشان البريد وإعادته ما يعتمدون على حالته بعدين */
    private function bookingSnapshot($booking, string $kind, int $ticketId): string
    {
        $snapshot = [
            'kind' => $kind,
            'ticket_id' => $ticketId,
            'booking_id' => (int)($booking->id ?? 0),
            'title' => (string)($booking->title ?? ''),
            'place_type' => (string)($booking->place_type ?? ''),
            'place_id' => (int)($booking->place_id ?? 0),
            'place_name' => (string)($booking->place_name ?? ''),
            'campus' => (string)($booking->campus ?? ''),
            'building' => (string)($booking->building ?? ''),
            'booking_date' => (string)($booking->booking_date ?? ''),
            'start_time' => (string)($booking->start_time ?? ''),
            'end_time' => (string)($booking->end_time ?? ''),
            'status' => (string)($booking->status ?? ''),
            'approval_reason' => (string)($booking->approval_reason ?? ''),
            'approval_by_name' => (string)($booking->approval_by_name ?? ''),
            'approval_stage' => (string)($booking->status ?? '') === 'pending'
                ? ((string)($booking->approval_stage ?? '') === 'direct_manager'
                    ? 'direct_manager' : 'section') : '',
            'direct_manager_id' => (int)($booking->direct_manager_id ?? 0),
            'direct_manager_name' => (string)($booking->direct_manager_name ?? ''),
            'direct_approval_by_name' => (string)($booking->direct_approval_by_name ?? ''),
            'direct_approval_reason' => (string)($booking->direct_approval_reason ?? ''),
            'event_at' => date('Y-m-d H:i:s'),
        ];
        return (string)json_encode($snapshot, JSON_UNESCAPED_UNICODE);
    }

    /**
     * حجز تنبيه صيانة: جديد أو إعادة تفعيل مسكّر (فترة تأثر جديدة:
     * بلاغ رجع انفتح أو حجز رجع لمكان متأثر) ترجع برقم الصف وبريد
     * جديد، ونشط موجود يرجع 0 — بريده المرسل ما ينعاد، والفاشل
     * يبقى بموعد إعادته، وتتحدث لقطته لو تغيّرت تفاصيل الحجز.
     */
    private function claimMaintenanceAlert(string $key, int $ticketId, $booking, array $recipient,
                                           int $actorUserId, bool $suppressEmail, bool $retry = true): int
    {
        $snapshot = $this->bookingSnapshot($booking, 'maintenance', $ticketId);
        try {
            $this->db->query('SELECT id, status, email_status FROM booking_maintenance_alerts
                              WHERE dedupe_key = :k LIMIT 1');
            $this->db->bind(':k', $key);
            $existing = $this->db->single();
            if ($existing) {
                if ((string)$existing->status === 'active') {
                    if (in_array((string)$existing->email_status, ['pending', 'failed'], true)) {
                        $this->db->query('UPDATE booking_maintenance_alerts
                                          SET email_snapshot = :snap, place_type = :pt, place_id = :pid
                                          WHERE id = :id AND status = \'active\'');
                        $this->db->bind(':snap', $snapshot);
                        $this->db->bind(':pt', (string)$booking->place_type);
                        $this->db->bind(':pid', (int)$booking->place_id);
                        $this->db->bind(':id', (int)$existing->id);
                        $this->db->execute();
                    }
                    return 0;
                }
                $this->db->query("UPDATE booking_maintenance_alerts
                                  SET status = 'active', kind = 'maintenance',
                                      ticket_id = :tid, place_type = :pt, place_id = :pid,
                                      actor_user_id = :actor,
                                      email_status = :email_status, email_attempts = 0,
                                      email_next_retry_at = NOW(), email_last_attempt_at = NULL,
                                      email_lease_until = NULL, email_lease_token = '',
                                      email_snapshot = :snap, email_error = '',
                                      email_sent_at = NULL, created_at = NOW()
                                  WHERE id = :id AND status <> 'active'");
                $this->db->bind(':tid', $ticketId);
                $this->db->bind(':pt', (string)$booking->place_type);
                $this->db->bind(':pid', (int)$booking->place_id);
                $this->db->bind(':actor', $actorUserId > 0 ? $actorUserId : null);
                $this->db->bind(':email_status', $suppressEmail ? 'suppressed' : 'pending');
                $this->db->bind(':snap', $snapshot);
                $this->db->bind(':id', (int)$existing->id);
                $this->db->execute();
                return $this->db->rowCount() > 0 ? (int)$existing->id : 0;
            }
            $this->db->query("INSERT IGNORE INTO booking_maintenance_alerts
                (dedupe_key, kind, ticket_id, booking_id, place_type, place_id,
                 owner_user_id, beneficiary_id, actor_user_id, status,
                 email_status, email_next_retry_at, email_snapshot)
                VALUES (:k, 'maintenance', :tid, :bid, :pt, :pid, :uid, :ben, :actor,
                        'active', :email_status, NOW(), :snap)");
            $this->db->bind(':k', $key);
            $this->db->bind(':tid', $ticketId);
            $this->db->bind(':bid', (int)$booking->id);
            $this->db->bind(':pt', (string)$booking->place_type);
            $this->db->bind(':pid', (int)$booking->place_id);
            $this->db->bind(':uid', $recipient['user_id'] > 0 ? $recipient['user_id'] : null);
            $this->db->bind(':ben', $recipient['beneficiary_id'] > 0 ? $recipient['beneficiary_id'] : null);
            $this->db->bind(':actor', $actorUserId > 0 ? $actorUserId : null);
            $this->db->bind(':email_status', $suppressEmail ? 'suppressed' : 'pending');
            $this->db->bind(':snap', $snapshot);
            $this->db->execute();
            return $this->db->rowCount() > 0 ? (int)$this->db->lastInsertId() : 0;
        } catch (Throwable $e) {
            if ($retry) {
                $this->ensureTables(true);
                return $this->claimMaintenanceAlert($key, $ticketId, $booking, $recipient,
                    $actorUserId, $suppressEmail, false);
            }
            error_log('[BookingMaintenance::claimMaintenanceAlert] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * تسكير تنبيهات مطابقة وكتم بريدها اللي ما انرسل بعد، عشان
     * إعادة محاولة متأخرة ما ترسل تنبيه صار بلا معنى.
     */
    private function resolveWhere(string $where, array $binds): void
    {
        try {
            $this->db->query("UPDATE booking_maintenance_alerts
                              SET status = 'resolved',
                                  email_status = IF(email_status IN ('sent', 'suppressed'),
                                                    email_status, 'suppressed'),
                                  email_next_retry_at = NULL,
                                  email_lease_until = NULL, email_lease_token = ''
                              WHERE status = 'active' AND ({$where})");
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    public function resolveTicketAlerts(int $ticketId): void
    {
        $this->resolveWhere("ticket_id = :tid AND kind = 'maintenance'", [':tid' => $ticketId]);
    }

    private function resolveStaleTicketAlerts(int $ticketId, array $places, array $affectedBookingIds = []): void
    {
        if ($places === []) {
            $this->resolveTicketAlerts($ticketId);
            return;
        }
        $conds = [];
        $binds = [':tid' => $ticketId];
        foreach ($places as $i => $place) {
            $conds[] = "(place_type = :pt{$i} AND place_id = :pid{$i})";
            $binds[':pt' . $i] = $place['type'];
            $binds[':pid' . $i] = $place['id'];
        }
        foreach (array_values(array_unique(array_map('intval', $affectedBookingIds))) as $i => $bid) {
            if ($bid > 0) {
                $conds[] = "booking_id = :keep_bid{$i}";
                $binds[':keep_bid' . $i] = $bid;
            }
        }
        $this->resolveWhere(
            "ticket_id = :tid AND kind = 'maintenance' AND NOT (" . implode(' OR ', $conds) . ')',
            $binds);
    }

    /** تسكير تنبيهات صيانة حجز ما عادت بلاغاتها تأثر عليه أو تغيّر مكانه */
    private function resolveStaleBookingAlerts($booking, array $currentTicketIds): void
    {
        $binds = [
            ':bid' => (int)$booking->id,
            ':pt' => (string)$booking->place_type,
            ':pid' => (int)$booking->place_id,
        ];
        $ticketCond = '';
        if ($currentTicketIds !== []) {
            $holders = [];
            foreach ($currentTicketIds as $i => $ticketId) {
                $holders[] = ':tid' . $i;
                $binds[':tid' . $i] = $ticketId;
            }
            $ticketCond = ' OR ticket_id NOT IN (' . implode(',', $holders) . ')';
        }
        $this->resolveWhere(
            "booking_id = :bid AND kind = 'maintenance'"
            . " AND (place_type <> :pt OR place_id <> :pid{$ticketCond})",
            $binds);
        if ($currentTicketIds === []) {
            // ما فيه بلاغ يأثر الحين: كل تنبيهات صيانته تسكّر
            $this->resolveWhere("booking_id = :bid AND kind = 'maintenance'",
                [':bid' => (int)$booking->id]);
        }
    }

    /** تسكير تنبيهات صيانة وتذكيرات حجز انلغى أو انشال */
    public function resolveBookingAlerts(int $bookingId): void
    {
        $this->resolveWhere(
            "booking_id = :bid AND kind IN ('maintenance', 'reminder_day', 'reminder_hour', 'approval_requested')",
            [':bid' => $bookingId]);
    }

    /** وقت بدء الحجز كطابع زمني بتوقيت PHP، أو null عند تعذر قراءته */
    private function bookingStartTimestamp($booking): ?int
    {
        $date = $this->bookingDate($booking);
        $time = substr(trim((string)($booking->start_time ?? '')), 0, 5);
        if ($date === '' || preg_match('/^\d{2}:\d{2}$/', $time) !== 1) {
            return null;
        }
        $ts = strtotime($date . ' ' . $time . ':00');
        return $ts === false ? null : $ts;
    }

    /** بصمة ما يحدد صلاحية التذكير: المكان والموعد فقط */
    private function reminderFingerprint($booking): string
    {
        return hash('sha256', implode('|', [
            (string)($booking->place_type ?? ''),
            (string)(int)($booking->place_id ?? 0),
            $this->bookingDate($booking),
            substr((string)($booking->start_time ?? ''), 0, 5),
            substr((string)($booking->end_time ?? ''), 0, 5),
        ]));
    }

    /** نوع التذكير المستحق الآن، أو '' إن لم يحن أو بدأ الحجز */
    private function dueReminderKind($booking, ?int $now = null): string
    {
        if (!$this->isConfirmedBooking($booking)) {
            return '';
        }
        $start = $this->bookingStartTimestamp($booking);
        if ($start === null) {
            return '';
        }
        $remaining = $start - ($now ?? time());
        if ($remaining <= 0) {
            return '';
        }
        if ($remaining <= 3600) {
            return 'reminder_hour';
        }
        return $remaining <= 86400 ? 'reminder_day' : '';
    }

    /**
     * إبطال تذكيرات حجز لم تعد مطابقة لحالته الحالية. يبقى التذكير
     * المطابق كما هو، فتعديل العنوان أو الغرض وحده لا يعيد إرساله؛
     * وتُحدّث لقطته فقط ليعكس البريد المؤجل أحدث التفاصيل.
     */
    private function invalidateStaleReminders($booking): void
    {
        try {
            $this->db->query("SELECT * FROM booking_maintenance_alerts
                              WHERE booking_id = :bid AND status = 'active'
                                AND kind IN ('reminder_day', 'reminder_hour')");
            $this->db->bind(':bid', (int)$booking->id);
            $alerts = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return;
        }
        $recipients = [];
        foreach ($this->reminderRecipients($booking) as $recipient) {
            $recipients[$recipient['user_id'] > 0
                ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id']] = true;
        }
        $fingerprint = $this->reminderFingerprint($booking);
        $start = $this->bookingStartTimestamp($booking);
        foreach ($alerts as $alert) {
            $recipientKey = (int)($alert->owner_user_id ?? 0) > 0
                ? 'u' . (int)$alert->owner_user_id
                : 'b' . (int)($alert->beneficiary_id ?? 0);
            $snapshot = json_decode((string)($alert->email_snapshot ?? ''), true);
            $snapshotFingerprint = is_array($snapshot)
                ? (string)($snapshot['reminder_fingerprint'] ?? '') : '';
            $valid = $this->isConfirmedBooking($booking)
                && $start !== null && $start > time()
                && isset($recipients[$recipientKey])
                && hash_equals($fingerprint, $snapshotFingerprint);
            if (!$valid) {
                $this->resolveWhere('id = :id', [':id' => (int)$alert->id]);
                continue;
            }
            if (in_array((string)($alert->email_status ?? ''), ['pending', 'failed'], true)) {
                try {
                    $fresh = json_decode(
                        $this->bookingSnapshot($booking, (string)$alert->kind, 0), true);
                    $fresh['reminder_fingerprint'] = $fingerprint;
                    $this->db->query('UPDATE booking_maintenance_alerts
                                      SET email_snapshot = :snap
                                      WHERE id = :id AND status = \'active\'');
                    $this->db->bind(':snap', (string)json_encode($fresh, JSON_UNESCAPED_UNICODE));
                    $this->db->bind(':id', (int)$alert->id);
                    $this->db->execute();
                } catch (Throwable $e) {
                }
            }
        }
    }

    /** إنشاء تذكير واحد أو إعادة تفعيله بعد إلغاء ثم إعادة تأكيد */
    private function claimReminderAlert(string $kind, $booking, array $recipient): int
    {
        $fingerprint = $this->reminderFingerprint($booking);
        $recipientKey = $recipient['user_id'] > 0
            ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id'];
        $key = $kind . ':' . (int)$booking->id . ':' . $recipientKey . ':'
            . substr($fingerprint, 0, 32);
        $snapshot = json_decode($this->bookingSnapshot($booking, $kind, 0), true);
        $snapshot['reminder_fingerprint'] = $fingerprint;
        $snapshotJson = (string)json_encode($snapshot, JSON_UNESCAPED_UNICODE);
        try {
            $this->db->query('SELECT id, status FROM booking_maintenance_alerts
                              WHERE dedupe_key = :k LIMIT 1');
            $this->db->bind(':k', $key);
            $existing = $this->db->single();
            if ($existing) {
                if ((string)$existing->status === 'active') {
                    return 0;
                }
                $this->db->query("UPDATE booking_maintenance_alerts
                                  SET status = 'active', kind = :kind,
                                      place_type = :pt, place_id = :pid,
                                      actor_user_id = NULL,
                                      email_status = 'pending', email_attempts = 0,
                                      email_next_retry_at = NOW(),
                                      email_last_attempt_at = NULL,
                                      email_lease_until = NULL, email_lease_token = '',
                                      email_snapshot = :snap, email_error = '',
                                      email_sent_at = NULL, created_at = NOW()
                                  WHERE id = :id AND status <> 'active'");
                $this->db->bind(':kind', $kind);
                $this->db->bind(':pt', (string)$booking->place_type);
                $this->db->bind(':pid', (int)$booking->place_id);
                $this->db->bind(':snap', $snapshotJson);
                $this->db->bind(':id', (int)$existing->id);
                $this->db->execute();
                return $this->db->rowCount() > 0 ? (int)$existing->id : 0;
            }
            $this->db->query("INSERT IGNORE INTO booking_maintenance_alerts
                (dedupe_key, kind, ticket_id, booking_id, place_type, place_id,
                 owner_user_id, beneficiary_id, actor_user_id, status,
                 email_status, email_next_retry_at, email_snapshot)
                VALUES (:k, :kind, 0, :bid, :pt, :pid, :uid, :ben, NULL,
                        'active', 'pending', NOW(), :snap)");
            $this->db->bind(':k', $key);
            $this->db->bind(':kind', $kind);
            $this->db->bind(':bid', (int)$booking->id);
            $this->db->bind(':pt', (string)$booking->place_type);
            $this->db->bind(':pid', (int)$booking->place_id);
            $this->db->bind(':uid', $recipient['user_id'] > 0 ? $recipient['user_id'] : null);
            $this->db->bind(':ben', $recipient['beneficiary_id'] > 0 ? $recipient['beneficiary_id'] : null);
            $this->db->bind(':snap', $snapshotJson);
            $this->db->execute();
            return $this->db->rowCount() > 0 ? (int)$this->db->lastInsertId() : 0;
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::claimReminderAlert] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * معالجة التذكيرات المستحقة انتهازياً دون مهمة مجدولة: مسح
     * محدود لحجوزات اليوم وغداً، وكل وقوع في سلسلة متكررة له
     * تذكيره المستقل. عند تمرير معرّفات تُعالج تلك الحجوزات فقط.
     * الإنشاء ذري بمفتاح فريد، والبريد يمر بقفل الإرسال الحالي.
     */
    public function processDueReminders(int $limit = 50, array $bookingIds = []): void
    {
        $bookingIds = array_values(array_unique(array_filter(
            array_map('intval', $bookingIds), fn($v) => $v > 0)));
        if ($bookingIds === [] && self::$remindersProcessed) {
            return;
        }
        self::$remindersProcessed = true;
        $limit = max(1, min(100, $limit));
        try {
            // تنظيف محدود لتذكيرات بدأت أو أُلغيت ولم تمر بمزامنة،
            // حتى لا تبقى في الجرس أو يُعاد بريدها لاحقاً.
            try {
                $this->db->query("SELECT a.id AS alert_id, b.*
                                  FROM booking_maintenance_alerts a
                                  JOIN bookings b ON b.id = a.booking_id
                                  WHERE a.status = 'active'
                                    AND a.kind IN ('reminder_day', 'reminder_hour')
                                    AND b.booking_date <= :today
                                  ORDER BY b.booking_date ASC, b.start_time ASC
                                  LIMIT 100");
                $this->db->bind(':today', date('Y-m-d'));
                foreach ($this->db->resultSet() ?: [] as $row) {
                    $start = $this->bookingStartTimestamp($row);
                    if (!$this->isConfirmedBooking($row) || $start === null || $start <= time()) {
                        $this->resolveWhere('id = :id', [':id' => (int)$row->alert_id]);
                    }
                }
            } catch (Throwable $ignored) {
            }
            if ($bookingIds !== []) {
                $holders = [];
                foreach ($bookingIds as $i => $id) {
                    $holders[] = ':bid' . $i;
                }
                $this->db->query('SELECT * FROM bookings WHERE id IN ('
                    . implode(',', $holders) . ')
                    ORDER BY booking_date ASC, start_time ASC LIMIT 200');
                foreach ($bookingIds as $i => $id) {
                    $this->db->bind(':bid' . $i, $id);
                }
            } else {
                $this->db->query("SELECT * FROM bookings
                                  WHERE (booking_date = :today AND start_time > :now_time)
                                     OR booking_date = :tomorrow
                                  ORDER BY booking_date ASC, start_time ASC
                                  LIMIT 200");
                $this->db->bind(':today', date('Y-m-d'));
                $this->db->bind(':now_time', date('H:i:s'));
                $this->db->bind(':tomorrow', date('Y-m-d', strtotime('+1 day')));
            }
            $bookings = $this->db->resultSet() ?: [];
            $freshIds = [];
            foreach ($bookings as $booking) {
                $this->invalidateStaleReminders($booking);
                $kind = $this->dueReminderKind($booking);
                if ($kind === '') {
                    continue;
                }
                foreach ($this->reminderRecipients($booking) as $recipient) {
                    if (count($freshIds) >= $limit) {
                        break 2;
                    }
                    $alertId = $this->claimReminderAlert($kind, $booking, $recipient);
                    if ($alertId > 0) {
                        $freshIds[] = $alertId;
                    }
                }
            }
            if ($freshIds !== []) {
                $this->processDueEmails(20, $freshIds);
            }
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::processDueReminders] ' . $e->getMessage());
            try {
                $this->ensureTables(true);
            } catch (Throwable $ignored) {
            }
        }
    }

    /**
     * إشعار أصحاب الحجز إن غيرهم لغاه أو نقله أو عدّله: جرس + بريد.
     * كل حدث فعلي صف مستقل بمفتاح فريد، فإلغاء بعد إعادة تأكيد أو
     * نقل لنفس المكان والوقت مرة ثانية لاحقاً يبلّغ من جديد، بينما
     * منع التكرار بنفس الطلب مسؤولية الانتقال نفسه (إلغاء ذري،
     * ومقارنة قبل/بعد بالتعديل). المستلمون أصحاب الحجز قبل التغيير
     * وبعده (لو تغيّر المحجوز له) ما عدا الفاعل نفسه.
     * يرجع عدد المستلمين اللي انحجز لهم إشعار.
     */
    public function notifyBookingChange($booking, string $kind, int $actorUserId,
                                        $beforeBooking = null): int
    {
        if (!in_array($kind, ['cancelled', 'moved', 'updated', 'approved', 'rejected', 'direct_approved'], true) || !$booking) {
            return 0;
        }
        try {
            // الإلغاء/النقل يبطل التذكير القديم. التعديل يبطل فقط
            // ما لم يعد مطابقاً للمكان أو الموعد أو المستلم، ثم ينشئ
            // تذكير الموعد الجديد فوراً إن كان مستحقاً.
            if (in_array($kind, ['cancelled', 'rejected'], true)) {
                $this->resolveWhere(
                    "booking_id = :bid AND kind IN ('reminder_day', 'reminder_hour', 'approval_requested')",
                    [':bid' => (int)$booking->id]);
            } elseif ($kind === 'approved') {
                $this->resolveWhere(
                    "booking_id = :bid AND kind = 'approval_requested'",
                    [':bid' => (int)$booking->id]);
                $this->invalidateStaleReminders($booking);
                $this->processDueReminders(20, [(int)$booking->id]);
            } elseif ($kind === 'direct_approved') {
                // طلب مرحلة المدير المباشر انتهى؛ طلب مرحلة القسم
                // الجديد أنشأه الكنترولر قبل هذا الإشعار فلا يُغلق هنا
                $this->invalidateStaleReminders($booking);
            } else {
                $this->invalidateStaleReminders($booking);
                $this->processDueReminders(20, [(int)$booking->id]);
            }
            $recipients = [];
            foreach ([$beforeBooking, $booking] as $source) {
                if (!$source) {
                    continue;
                }
                foreach ($this->recipients($source) as $recipient) {
                    $id = $recipient['user_id'] > 0
                        ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id'];
                    $recipients[$id] = $recipient;
                }
            }
            $snapshot = $this->bookingSnapshot($booking, $kind, 0);
            $freshIds = [];
            foreach ($recipients as $recipient) {
                if ($recipient['user_id'] > 0 && $recipient['user_id'] === $actorUserId) {
                    continue;
                }
                $key = $kind . ':' . (int)$booking->id . ':'
                    . ($recipient['user_id'] > 0 ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id'])
                    . ':' . bin2hex(random_bytes(8));
                for ($attempt = 0; $attempt < 2; $attempt++) {
                try {
                    $this->db->query("INSERT INTO booking_maintenance_alerts
                        (dedupe_key, kind, ticket_id, booking_id, place_type, place_id,
                         owner_user_id, beneficiary_id, actor_user_id, status,
                         email_status, email_next_retry_at, email_snapshot)
                        VALUES (:k, :kind, 0, :bid, :pt, :pid, :uid, :ben, :actor,
                                'active', 'pending', NOW(), :snap)");
                    $this->db->bind(':k', $key);
                    $this->db->bind(':kind', $kind);
                    $this->db->bind(':bid', (int)$booking->id);
                    $this->db->bind(':pt', (string)$booking->place_type);
                    $this->db->bind(':pid', (int)$booking->place_id);
                    $this->db->bind(':uid', $recipient['user_id'] > 0 ? $recipient['user_id'] : null);
                    $this->db->bind(':ben', $recipient['beneficiary_id'] > 0 ? $recipient['beneficiary_id'] : null);
                    $this->db->bind(':actor', $actorUserId > 0 ? $actorUserId : null);
                    $this->db->bind(':snap', $snapshot);
                    $this->db->execute();
                    $freshIds[] = (int)$this->db->lastInsertId();
                    break;
                } catch (Throwable $e) {
                    error_log('[BookingMaintenance::notifyBookingChange insert] ' . $e->getMessage());
                    if ($attempt === 0) {
                        // أعمدة ناقصة بجدول قديم: رحّل وحاول مرة ثانية
                        $this->ensureTables(true);
                        continue;
                    }
                }
                }
            }
            if ($freshIds !== []) {
                $this->processDueEmails(20, $freshIds);
            }
            return count($freshIds);
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::notifyBookingChange] ' . $e->getMessage());
            return 0;
        }
    }


    /** إغلاق طلبات موافقة حجز بعد قراره أو إلغائه أو تعديله الجوهري */
    public function resolveApprovalRequests(int $bookingId): void
    {
        $this->resolveWhere(
            "booking_id = :bid AND kind = 'approval_requested'",
            [':bid' => $bookingId]);
    }

    /**
     * إشعار المسؤولين المؤهلين بحجز معلّق: جرس + بريد، مرة واحدة
     * لكل حجز ومستلم ما دام الطلب نشطاً. المتصل يمرر فقط من يحق
     * لهم القرار ويرون مكان الحجز ضمن نطاقهم.
     */
    public function notifyApprovalRequested($booking, array $recipientUserIds,
                                            int $actorUserId = 0): int
    {
        if (!$booking || (string)($booking->status ?? '') !== 'pending') {
            return 0;
        }
        $freshIds = [];
        $snapshot = $this->bookingSnapshot($booking, 'approval_requested', 0);
        foreach (array_values(array_unique(array_filter(
            array_map('intval', $recipientUserIds), fn($v) => $v > 0))) as $uid) {
            $key = 'approval_requested:' . (int)$booking->id . ':u' . $uid;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                try {
                    $this->db->query('SELECT id, status FROM booking_maintenance_alerts
                                      WHERE dedupe_key = :k LIMIT 1');
                    $this->db->bind(':k', $key);
                    $existing = $this->db->single();
                    if ($existing && (string)$existing->status === 'active') {
                        // تحديث اللقطة فقط؛ لا بريد مكرر لطلب ما زال قائماً
                        $this->db->query("UPDATE booking_maintenance_alerts
                                          SET email_snapshot = :snap, place_type = :pt,
                                              place_id = :pid, actor_user_id = :actor
                                          WHERE id = :id AND status = 'active'");
                        $this->db->bind(':snap', $snapshot);
                        $this->db->bind(':pt', (string)$booking->place_type);
                        $this->db->bind(':pid', (int)$booking->place_id);
                        $this->db->bind(':actor',
                            $actorUserId > 0 ? $actorUserId : null);
                        $this->db->bind(':id', (int)$existing->id);
                        $this->db->execute();
                        break;
                    }
                    if ($existing) {
                        $this->db->query("UPDATE booking_maintenance_alerts
                                          SET status = 'active', kind = 'approval_requested',
                                              ticket_id = 0, booking_id = :bid,
                                              place_type = :pt, place_id = :pid,
                                              owner_user_id = :uid, beneficiary_id = NULL,
                                              actor_user_id = :actor,
                                              email_status = 'pending', email_attempts = 0,
                                              email_next_retry_at = NOW(),
                                              email_last_attempt_at = NULL,
                                              email_lease_until = NULL, email_lease_token = '',
                                              email_snapshot = :snap, email_error = '',
                                              email_sent_at = NULL, created_at = NOW()
                                          WHERE id = :id AND status <> 'active'");
                        $this->db->bind(':bid', (int)$booking->id);
                        $this->db->bind(':pt', (string)$booking->place_type);
                        $this->db->bind(':pid', (int)$booking->place_id);
                        $this->db->bind(':uid', $uid);
                        $this->db->bind(':actor',
                            $actorUserId > 0 ? $actorUserId : null);
                        $this->db->bind(':snap', $snapshot);
                        $this->db->bind(':id', (int)$existing->id);
                        $this->db->execute();
                        if ($this->db->rowCount() > 0) {
                            $freshIds[] = (int)$existing->id;
                        }
                        break;
                    }
                    $this->db->query("INSERT IGNORE INTO booking_maintenance_alerts
                        (dedupe_key, kind, ticket_id, booking_id, place_type, place_id,
                         owner_user_id, beneficiary_id, actor_user_id, status,
                         email_status, email_next_retry_at, email_snapshot)
                        VALUES (:k, 'approval_requested', 0, :bid, :pt, :pid,
                                :uid, NULL, :actor, 'active', 'pending', NOW(), :snap)");
                    $this->db->bind(':k', $key);
                    $this->db->bind(':bid', (int)$booking->id);
                    $this->db->bind(':pt', (string)$booking->place_type);
                    $this->db->bind(':pid', (int)$booking->place_id);
                    $this->db->bind(':uid', $uid);
                    $this->db->bind(':actor',
                        $actorUserId > 0 ? $actorUserId : null);
                    $this->db->bind(':snap', $snapshot);
                    $this->db->execute();
                    if ($this->db->rowCount() > 0) {
                        $freshIds[] = (int)$this->db->lastInsertId();
                    }
                    break;
                } catch (Throwable $e) {
                    error_log('[BookingMaintenance::notifyApprovalRequested] '
                        . $e->getMessage());
                    if ($attempt === 0) {
                        $this->ensureTables(true);
                        continue;
                    }
                }
            }
        }
        if ($freshIds !== []) {
            $this->processDueEmails(20, $freshIds);
        }
        return count($freshIds);
    }

    /**
     * معالجة قائمة الانتظار انتهازياً: إنهاء العروض المنتهية،
     * وترقية المنتظرين بالترتيب، وإشعار من عُرض عليه الوقت
     * بالجرس والبريد. تُستدعى عند تحرير وقت وعند فتح الجرس
     * أو صفحة الحجوزات، فلا تعتمد على مهمة مجدولة.
     */
    public function processWaitlistOffers(array $freedSlots = []): array
    {
        try {
            if (!class_exists('Booking') && defined('APPROOT')
                && is_file(APPROOT . '/models/Booking.php')) {
                require_once APPROOT . '/models/Booking.php';
            }
            if (!class_exists('Booking')) {
                return [];
            }
            $offered = (new Booking())->processWaitlistOffers($freedSlots);
            if ($offered !== []) {
                $this->notifyWaitlistOffers($offered);
            }
            return $offered;
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::processWaitlistOffers] ' . $e->getMessage());
            return [];
        }
    }

    private function waitlistSnapshot($entry): string
    {
        return (string)json_encode([
            'kind' => 'waitlist_available',
            'waitlist_id' => (int)($entry->id ?? 0),
            'offer_cycle' => (int)($entry->offer_cycle ?? 0),
            'offer_expires_at' => (string)($entry->offer_expires_at ?? ''),
            'booking_id' => 0,
            'title' => (string)($entry->title ?? ''),
            'place_type' => (string)($entry->place_type ?? ''),
            'place_id' => (int)($entry->place_id ?? 0),
            'place_name' => (string)($entry->place_name ?? ''),
            'campus' => (string)($entry->campus ?? ''),
            'building' => (string)($entry->building ?? ''),
            'booking_date' => substr((string)($entry->booking_date ?? ''), 0, 10),
            'start_time' => (string)($entry->start_time ?? ''),
            'end_time' => (string)($entry->end_time ?? ''),
            'status' => 'offered',
            'event_at' => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE);
    }

    /** إشعار واحد لكل عرض ومهلة، بمفتاح يمنع تكرار الجرس والبريد. */
    public function notifyWaitlistOffers(array $entries): int
    {
        $freshIds = [];
        foreach ($entries as $entry) {
            $userId = (int)($entry->user_id ?? 0);
            if ($userId <= 0 || (string)($entry->status ?? '') !== 'offered') {
                continue;
            }
            $key = 'waitlist:' . (int)$entry->id . ':' . (int)$entry->offer_cycle;
            for ($attempt = 0; $attempt < 2; $attempt++) {
                try {
                    $this->db->query("INSERT INTO booking_maintenance_alerts
                        (dedupe_key, kind, ticket_id, booking_id, place_type, place_id,
                         owner_user_id, beneficiary_id, actor_user_id, status,
                         email_status, email_next_retry_at, email_snapshot)
                        VALUES (:k, 'waitlist_available', 0, 0, :pt, :pid,
                                :uid, NULL, NULL, 'active', 'pending', NOW(), :snap)
                        ON DUPLICATE KEY UPDATE
                            status = 'active',
                            email_snapshot = VALUES(email_snapshot),
                            updated_at = NOW()");
                    $this->db->bind(':k', $key);
                    $this->db->bind(':pt', (string)$entry->place_type);
                    $this->db->bind(':pid', (int)$entry->place_id);
                    $this->db->bind(':uid', $userId);
                    $this->db->bind(':snap', $this->waitlistSnapshot($entry));
                    $this->db->execute();
                    // rowCount=1 إدخال جديد، و2 تحديث صف قائم؛
                    // البريد الفاشل يبقى بموعد إعادته ولا يُعاد من الصفر
                    if ($this->db->rowCount() === 1) {
                        $freshIds[] = (int)$this->db->lastInsertId();
                    }
                    break;
                } catch (Throwable $e) {
                    error_log('[BookingMaintenance::notifyWaitlistOffers] ' . $e->getMessage());
                    if ($attempt === 0) {
                        $this->ensureTables(true);
                        continue;
                    }
                }
            }
        }
        if ($freshIds !== []) {
            $this->processDueEmails(20, $freshIds);
        }
        return count($freshIds);
    }

    /**
     * إرسال بريد التنبيهات المستحقة وإعادة محاولة الفاشل منها.
     * كل صف يُقفل ذرياً بقفل مؤقت (lease) قبل الإرسال فطلبان
     * متزامنان ما يرسلون نفس البريد مرتين، وقفل منتهي (طلب مات
     * منتصف الإرسال) يرجع قابلاً للمحاولة. غياب SMTP ما يحرق
     * محاولة: الصف يبقى pending لين تتهيأ الإعدادات.
     * $forceIds صفوف حدث توه صار تُرسل فوراً ولو مرّت إعادة
     * المحاولة الانتهازية بهالطلب أصلاً.
     */
    public function processDueEmails(int $limit = 10, array $forceIds = [], bool $retry = true): void
    {
        $forceIds = array_values(array_unique(array_filter(array_map('intval', $forceIds), fn($v) => $v > 0)));
        if ($forceIds === [] && self::$dueProcessed) {
            return;
        }
        self::$dueProcessed = true;
        try {
            if (!$this->smtpConfigured()) {
                return;
            }
            $limit = max(1, min(50, $limit));
            $binds = [':max_attempts' => self::EMAIL_MAX_ATTEMPTS];
            $forceCond = '';
            if ($forceIds !== []) {
                $holders = [];
                foreach ($forceIds as $i => $id) {
                    $holders[] = ':fid' . $i;
                    $binds[':fid' . $i] = $id;
                }
                $forceCond = ' OR id IN (' . implode(',', $holders) . ')';
            }
            $this->db->query("SELECT * FROM booking_maintenance_alerts
                              WHERE status = 'active'
                                AND email_sent_at IS NULL
                                AND email_attempts < :max_attempts
                                AND (
                                    (email_status IN ('pending', 'failed')
                                     AND (email_next_retry_at IS NULL OR email_next_retry_at <= NOW()))
                                    OR (email_status = 'sending'
                                        AND (email_lease_until IS NULL OR email_lease_until < NOW()))
                                    {$forceCond}
                                )
                                AND email_status IN ('pending', 'failed', 'sending')
                              ORDER BY COALESCE(email_next_retry_at, created_at) ASC, id ASC
                              LIMIT {$limit}");
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $candidates = $this->db->resultSet() ?: [];
            $claimed = [];
            foreach ($candidates as $alert) {
                $token = bin2hex(random_bytes(8));
                $this->db->query("UPDATE booking_maintenance_alerts
                                  SET email_status = 'sending', email_lease_token = :token,
                                      email_lease_until = DATE_ADD(NOW(), INTERVAL 5 MINUTE),
                                      email_attempts = email_attempts + 1,
                                      email_last_attempt_at = NOW()
                                  WHERE id = :id AND status = 'active'
                                    AND email_sent_at IS NULL
                                    AND email_attempts < :max_attempts
                                    AND (email_status IN ('pending', 'failed')
                                         OR (email_status = 'sending'
                                             AND (email_lease_until IS NULL OR email_lease_until < NOW())))");
                $this->db->bind(':token', $token);
                $this->db->bind(':id', (int)$alert->id);
                $this->db->bind(':max_attempts', self::EMAIL_MAX_ATTEMPTS);
                $this->db->execute();
                if ($this->db->rowCount() > 0) {
                    $alert->email_lease_token = $token;
                    $alert->email_attempts = (int)$alert->email_attempts + 1;
                    $claimed[] = $alert;
                }
            }
            if ($claimed !== []) {
                $this->sendClaimedEmails($claimed);
            }
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::processDueEmails] ' . $e->getMessage());
            if ($retry) {
                // أعمدة ناقصة بجدول قديم وكاش الجلسة منع الترحيل:
                // رحّل وحاول مرة وحدة (الصفوف المقفولة بقفل ساري
                // ما تنعاد مطالبتها)
                $this->ensureTables(true);
                self::$dueProcessed = false;
                $this->processDueEmails($limit, $forceIds, false);
            }
        }
    }

    /** إنهاء محاولة صف مقفول: نجاح/فشل بتأخير/كتم، بشرط رمز القفل */
    private function finishEmailAttempt($alert, string $outcome, string $error = ''): void
    {
        try {
            if ($outcome === 'sent') {
                $this->db->query("UPDATE booking_maintenance_alerts
                                  SET email_status = 'sent', email_sent_at = NOW(),
                                      email_next_retry_at = NULL, email_lease_until = NULL,
                                      email_lease_token = '', email_error = ''
                                  WHERE id = :id AND email_status = 'sending'
                                    AND email_lease_token = :token");
            } elseif ($outcome === 'suppressed') {
                $this->db->query("UPDATE booking_maintenance_alerts
                                  SET email_status = 'suppressed',
                                      email_next_retry_at = NULL, email_lease_until = NULL,
                                      email_lease_token = '', email_error = :error
                                  WHERE id = :id AND email_status = 'sending'
                                    AND email_lease_token = :token");
                $this->db->bind(':error', mb_substr($error, 0, 255));
            } else {
                $attempts = (int)$alert->email_attempts;
                $exhausted = $attempts >= self::EMAIL_MAX_ATTEMPTS;
                $backoff = self::EMAIL_BACKOFF_MINUTES[
                    min($attempts - 1, count(self::EMAIL_BACKOFF_MINUTES) - 1)] ?? 1440;
                $this->db->query("UPDATE booking_maintenance_alerts
                                  SET email_status = 'failed',
                                      email_next_retry_at = " . ($exhausted
                                          ? 'NULL'
                                          : "DATE_ADD(NOW(), INTERVAL {$backoff} MINUTE)") . ",
                                      email_lease_until = NULL, email_lease_token = '',
                                      email_error = :error
                                  WHERE id = :id AND email_status = 'sending'
                                    AND email_lease_token = :token");
                $this->db->bind(':error', mb_substr($error !== '' ? $error : 'SMTP send failed', 0, 255));
            }
            $this->db->bind(':id', (int)$alert->id);
            $this->db->bind(':token', (string)$alert->email_lease_token);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::finishEmailAttempt] ' . $e->getMessage());
        }
    }

    /**
     * تجهيز صف مقفول للإرسال أو كتمه لو صار بلا معنى:
     * صيانة لازم الحجز لسه مؤكد وجاي وبنفس المكان والبلاغ لسه
     * مفتوح عليه (والمحتوى من الحجز الحالي)، وأحداث الإلغاء/النقل/
     * التعديل وقائع تاريخية تنرسل من لقطتها ولو تغيّر الحجز بعدها.
     * يرجع ['kind','ticket_id','booking'=>array,'recipient'=>array] أو null.
     */
    private function prepareEmailItem($alert): ?array
    {
        $kind = (string)$alert->kind;
        $recipient = [
            'user_id' => (int)($alert->owner_user_id ?? 0),
            'beneficiary_id' => (int)($alert->beneficiary_id ?? 0),
        ];
        $snapshot = json_decode((string)($alert->email_snapshot ?? ''), true);
        if (!is_array($snapshot)) {
            $snapshot = null;
        }
        if ($kind === 'maintenance') {
            // تحقق مباشر من الحجز والبلاغ: خطأ قاعدة عابر يرمي
            // استثناء فيتجدول الصف لإعادة محاولة، بدل ما ينسكّر
            // تنبيه ساري بالغلط
            $this->db->query('SELECT * FROM bookings WHERE id = :id LIMIT 1');
            $this->db->bind(':id', (int)$alert->booking_id);
            $booking = $this->db->single();
            $schema = $this->ticketSchema();
            $cols = 'id, status'
                . ($schema['lab_id'] ? ', lab_id' : ', NULL AS lab_id')
                . ($schema['classroom_id'] ? ', classroom_id' : ', NULL AS classroom_id');
            $this->db->query("SELECT {$cols} FROM tickets WHERE id = :id LIMIT 1");
            $this->db->bind(':id', (int)$alert->ticket_id);
            $ticket = $this->db->single();
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            $ticketClosed = !$ticket || (class_exists('Ticket')
                ? Ticket::isClosedStatus($ticket->status ?? '')
                : in_array(mb_strtolower(trim((string)($ticket->status ?? ''))),
                    ['closed', 'resolved'], true));
            $placeStillPending = false;
            if (!$ticketClosed) {
                foreach ($this->pendingPlaces($ticket) as $place) {
                    if ($place['type'] === (string)$alert->place_type
                        && $place['id'] === (int)$alert->place_id) {
                        $placeStillPending = true;
                        break;
                    }
                }
            }
            if (!$booking || $ticketClosed || !$placeStillPending
                || !$this->isActiveBooking($booking)
                || (string)$booking->place_type !== (string)$alert->place_type
                || (int)$booking->place_id !== (int)$alert->place_id
                || strtotime((string)$booking->booking_date . ' ' . (string)$booking->end_time) <= time()) {
                // البلاغ انقفل/خلص مكانه أو الحجز انلغى/اننقل/خلص وقته
                $this->resolveWhere('id = :id', [':id' => (int)$alert->id]);
                return null;
            }
            $snapshot = json_decode($this->bookingSnapshot($booking, $kind, (int)$alert->ticket_id), true);
        } elseif ($kind === 'waitlist_available') {
            $waitlistId = is_array($snapshot) ? (int)($snapshot['waitlist_id'] ?? 0) : 0;
            $this->db->query('SELECT * FROM booking_waitlist WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $waitlistId);
            $entry = $this->db->single();
            $expires = $entry && !empty($entry->offer_expires_at)
                ? strtotime((string)$entry->offer_expires_at) : false;
            if (!$entry || (string)$entry->status !== 'offered'
                || (int)$entry->user_id !== $recipient['user_id']
                || (int)$entry->offer_cycle !== (int)($snapshot['offer_cycle'] ?? 0)
                || $expires === false || $expires <= time()) {
                $this->resolveWhere('id = :id', [':id' => (int)$alert->id]);
                return null;
            }
            $snapshot = json_decode($this->waitlistSnapshot($entry), true);
        } elseif (in_array($kind, ['reminder_day', 'reminder_hour'], true)) {
            $this->db->query('SELECT * FROM bookings WHERE id = :id LIMIT 1');
            $this->db->bind(':id', (int)$alert->booking_id);
            $booking = $this->db->single();
            $start = $booking ? $this->bookingStartTimestamp($booking) : null;
            $recipientStillOwner = false;
            if ($booking) {
                foreach ($this->reminderRecipients($booking) as $currentRecipient) {
                    if ($currentRecipient['user_id'] === $recipient['user_id']
                        && $currentRecipient['beneficiary_id'] === $recipient['beneficiary_id']) {
                        $recipientStillOwner = true;
                        break;
                    }
                }
            }
            $snapshotFingerprint = is_array($snapshot)
                ? (string)($snapshot['reminder_fingerprint'] ?? '') : '';
            if (!$booking || !$this->isConfirmedBooking($booking)
                || $start === null || $start <= time() || !$recipientStillOwner
                || !hash_equals($this->reminderFingerprint($booking), $snapshotFingerprint)) {
                $this->resolveWhere('id = :id', [':id' => (int)$alert->id]);
                return null;
            }
            $snapshot = json_decode($this->bookingSnapshot($booking, $kind, 0), true);
            $snapshot['reminder_fingerprint'] = $snapshotFingerprint;
        } elseif ($kind === 'approval_requested') {
            $this->db->query('SELECT * FROM bookings WHERE id = :id LIMIT 1');
            $this->db->bind(':id', (int)$alert->booking_id);
            $booking = $this->db->single();
            $currentStage = $booking
                && (string)($booking->approval_stage ?? '') === 'direct_manager'
                ? 'direct_manager' : 'section';
            $snapshotStage = is_array($snapshot)
                ? (string)($snapshot['approval_stage'] ?? '') : '';
            if (!$booking || (string)$booking->status !== 'pending'
                || ($snapshotStage !== '' && $snapshotStage !== $currentStage)
                || ($currentStage === 'direct_manager'
                    && (int)($booking->direct_manager_id ?? 0) !== $recipient['user_id'])) {
                $this->resolveWhere('id = :id', [':id' => (int)$alert->id]);
                return null;
            }
            $snapshot = json_decode($this->bookingSnapshot($booking, $kind, 0), true);
        } elseif ($snapshot === null) {
            // صف قديم قبل اللقطات: التفاصيل الحالية أقرب المتاح
            $this->db->query('SELECT * FROM bookings WHERE id = :id LIMIT 1');
            $this->db->bind(':id', (int)$alert->booking_id);
            $booking = $this->db->single();
            if (!$booking) {
                $this->finishEmailAttempt($alert, 'suppressed', 'booking gone, no snapshot');
                return null;
            }
            $snapshot = json_decode($this->bookingSnapshot($booking, $kind, 0), true);
        }
        $contact = $this->recipientContact($recipient);
        if ($contact['email'] === '' || !filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) {
            $this->finishEmailAttempt($alert, 'suppressed', 'no valid recipient email');
            return null;
        }
        return [
            'alert' => $alert,
            'kind' => $kind,
            'ticket_id' => (int)$alert->ticket_id,
            'booking' => $snapshot,
            'recipient' => $recipient,
            'contact' => $contact,
        ];
    }

    /**
     * بريد واحد لكل مستلم يجمع حجوزاته المتأثرة بنفس البلاغ،
     * وأحداث الإلغاء/النقل/التعديل كل حدث بريده الخاص. فشل البريد
     * ما يلغي تنبيه الجرس، ويتجدول لإعادة محاولة بتأخير متزايد.
     */
    private function sendClaimedEmails(array $claimed): void
    {
        $groups = [];
        foreach ($claimed as $alert) {
            try {
                $item = $this->prepareEmailItem($alert);
            } catch (Throwable $e) {
                error_log('[BookingMaintenance::prepareEmailItem] ' . $e->getMessage());
                $this->finishEmailAttempt($alert, 'failed', 'prepare failed');
                continue;
            }
            if ($item === null) {
                continue;
            }
            $r = $item['recipient'];
            $recipientKey = $r['user_id'] > 0 ? 'u' . $r['user_id'] : 'b' . $r['beneficiary_id'];
            $groupKey = $item['kind'] === 'maintenance'
                ? $recipientKey . '|maintenance|' . $item['ticket_id']
                : (in_array($item['kind'], ['reminder_day', 'reminder_hour'], true)
                    ? $recipientKey . '|' . $item['kind']
                    : $recipientKey . '|' . $item['kind'] . '|' . (int)$alert->id);
            $groups[$groupKey]['kind'] = $item['kind'];
            $groups[$groupKey]['ticket_id'] = $item['ticket_id'];
            $groups[$groupKey]['contact'] = $item['contact'];
            $groups[$groupKey]['items'][] = $item;
        }
        $link = function_exists('absoluteUrl')
            ? absoluteUrl('bookings/index', ['mine' => 1])
            : (function_exists('url') ? url('bookings/index', ['mine' => 1]) : '');
        // طلب الموافقة لمسؤول القرار لا لصاحب الحجز: رابطه مثل
        // الجرس (quick=pending فقط) حتى لا تقوده mine=1 لقائمة فارغة
        $approvalLink = function_exists('absoluteUrl')
            ? absoluteUrl('bookings/index', ['quick' => 'pending'])
            : (function_exists('url')
                ? url('bookings/index', ['quick' => 'pending']) : '');
        foreach ($groups as $group) {
            $kind = $group['kind'];
            $contact = $group['contact'];
            $lines = '';
            foreach ($group['items'] as $item) {
                $b = $item['booking'];
                $place = trim(implode(' - ', array_filter([
                    trim((string)($b['campus'] ?? '')),
                    trim((string)($b['building'] ?? '')),
                    trim((string)($b['place_name'] ?? '')),
                ], fn($v) => $v !== '')));
                $lines .= '<li><strong>' . htmlspecialchars((string)($b['title'] ?? ''), ENT_QUOTES, 'UTF-8')
                    . '</strong> — ' . htmlspecialchars($place, ENT_QUOTES, 'UTF-8')
                    . ' — <span dir="ltr">' . htmlspecialchars((string)($b['booking_date'] ?? ''), ENT_QUOTES, 'UTF-8')
                    . ' ' . htmlspecialchars(substr((string)($b['start_time'] ?? ''), 0, 5), ENT_QUOTES, 'UTF-8')
                    . '–' . htmlspecialchars(substr((string)($b['end_time'] ?? ''), 0, 5), ENT_QUOTES, 'UTF-8')
                    . '</span></li>';
                if ($kind === 'direct_approved' && trim((string)($b['direct_approval_reason'] ?? '')) !== '') {
                    $lines .= '<li>ملاحظة المدير المباشر: '
                        . htmlspecialchars((string)$b['direct_approval_reason'], ENT_QUOTES, 'UTF-8')
                        . '</li>';
                }
                if ($kind === 'rejected' && trim((string)($b['approval_reason'] ?? '')) !== '') {
                    $lines .= '<li>سبب الرفض: '
                        . htmlspecialchars((string)$b['approval_reason'], ENT_QUOTES, 'UTF-8')
                        . '</li>';
                }
            }
            $intro = match ($kind) {
                'cancelled' => 'تم إلغاء طلبك الموضح أدناه، وأصبح المكان متاحاً لغيرك في الوقت نفسه.',
                'moved' => 'تم نقل طلبك إلى مكان/وقت آخر، وفيما يلي تفاصيله الجديدة:',
                'updated' => 'تم تعديل طلبك الموضح أدناه، وفيما يلي تفاصيله بعد التعديل:',
                'reminder_day' => 'تذكير: لديك طلب استخدام غداً أو خلال أقل من أربع وعشرين ساعة، وفيما يلي تفاصيله:',
                'reminder_hour' => 'تذكير: يبدأ وقت طلبك خلال ساعة، وفيما يلي تفاصيله:',
                'waitlist_available' => 'أصبح الوقت الذي تنتظره متاحاً، وهو مخصص لك مؤقتاً حتى انتهاء المهلة الموضحة في صفحة طلبات الاستخدام. يُرجى تأكيد الطلب قبل انتهاء المهلة:',
                'approval_requested' => 'يوجد طلب استخدام بانتظار موافقتك، ووقته مخصص مؤقتاً حتى صدور القرار. فيما يلي تفاصيله:',
                'approved' => 'تم اعتماد طلبك الموضح أدناه:',
                'direct_approved' => 'وافق المدير المباشر على طلبك الموضح أدناه، وهو الآن بانتظار موافقة مسؤول القسم:',
                'rejected' => 'تم رفض طلبك الموضح أدناه وتحرير وقته. سبب الرفض موضح في صفحة طلبات الاستخدام:',
                default => 'تم فتح بلاغ صيانة' . ($group['ticket_id'] > 0 ? ' رقم #' . $group['ticket_id'] : '')
                    . ' على المكان المطلوب في طلبك، فقد لا يكون جاهزاً في الوقت المطلوب. '
                    . 'يمكنك فتح طلباتك لعرض بدائل في الوقت نفسه ونقل طلبك إليها بنقرة واحدة، أو إلغاء الطلب.',
            };
            $subject = match ($kind) {
                'cancelled' => 'تم إلغاء طلبك — رِفد',
                'moved' => 'تم نقل طلبك — رِفد',
                'updated' => 'تعديل على طلبك — رِفد',
                'reminder_day' => 'تذكير بطلبك غداً — رِفد',
                'reminder_hour' => 'تذكير: وقت طلبك خلال ساعة — رِفد',
                'waitlist_available' => 'أصبح الوقت المطلوب متاحاً — رِفد',
                'approval_requested' => 'طلب استخدام بانتظار الموافقة — رِفد',
                'approved' => 'تم اعتماد طلبك — رِفد',
                'direct_approved' => 'وافق المدير المباشر على طلبك — رِفد',
                'rejected' => 'تم رفض طلبك — رِفد',
                default => 'تنبيه صيانة على المكان المطلوب — رِفد',
            };
            $name = $contact['name'] !== ''
                ? 'مرحباً بك ' . htmlspecialchars($contact['name'], ENT_QUOTES, 'UTF-8') . '،' : 'مرحباً بك،';
            $html = "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;line-height:1.8;'>"
                . '<p>' . $name . '</p><p>' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<ul>' . $lines . '</ul>'
                . (($kind === 'approval_requested' ? $approvalLink : $link) !== ''
                    ? "<p><a href='" . htmlspecialchars(
                        $kind === 'approval_requested'
                            ? $approvalLink
                            : $link . ($kind === 'waitlist_available' ? '#booking-waitlist' : ''),
                        ENT_QUOTES, 'UTF-8')
                    . "'>" . ($kind === 'waitlist_available'
                        ? 'تأكيد الطلب من قائمة الانتظار'
                        : ($kind === 'approval_requested'
                            ? 'فتح طلبات الاستخدام للمراجعة'
                            : 'عرض طلبات الاستخدام والبدائل المتاحة')) . "</a></p>" : '')
                . '</div>';
            try {
                $result = send_html_email($contact['email'], $subject, $html);
                $ok = is_array($result) ? !empty($result['ok']) : (bool)$result;
            } catch (Throwable $e) {
                $ok = false;
            }
            foreach ($group['items'] as $item) {
                $this->finishEmailAttempt($item['alert'], $ok ? 'sent' : 'failed',
                    $ok ? '' : 'SMTP send failed');
            }
        }
    }

    /** SMTP مهيأ فعلاً؟ (مفعّل وفيه خادم وحساب) بدون كشف أي قيمة */
    private function smtpConfigured(): bool
    {
        $mailFile = defined('APPROOT') ? APPROOT . '/helpers/mail_helper.php' : '';
        if ($mailFile !== '' && is_file($mailFile) && !function_exists('mail_config')) {
            require_once $mailFile;
        }
        if (!function_exists('mail_config') || !function_exists('send_html_email')) {
            return false;
        }
        try {
            $cfg = mail_config();
        } catch (Throwable $e) {
            return false;
        }
        return !empty($cfg['enabled'])
            && trim((string)($cfg['host'] ?? '')) !== ''
            && trim((string)($cfg['username'] ?? '')) !== ''
            && trim((string)($cfg['password'] ?? '')) !== '';
    }

    private function recipientContact(array $recipient): array
    {
        try {
            if ($recipient['user_id'] > 0) {
                $this->db->query('SELECT name, email FROM users WHERE id = :id LIMIT 1');
                $this->db->bind(':id', $recipient['user_id']);
                $row = $this->db->single();
                return ['name' => trim((string)($row->name ?? '')),
                        'email' => trim((string)($row->email ?? ''))];
            }
            if ($recipient['beneficiary_id'] > 0) {
                $this->db->query('SELECT name, email FROM beneficiaries WHERE id = :id LIMIT 1');
                $this->db->bind(':id', $recipient['beneficiary_id']);
                $row = $this->db->single();
                return ['name' => trim((string)($row->name ?? '')),
                        'email' => trim((string)($row->email ?? ''))];
            }
        } catch (Throwable $e) {
        }
        return ['name' => '', 'email' => ''];
    }
}
