<?php

/**
 * حجوزات المعامل والقاعات الدراسية بالساعة (المستودعات والمكاتب ما تنحجز).
 * حجوزات مكاتب قديمة قد تبقى في البيانات للعرض والإلغاء والسجل فقط.
 * الجدول ينشأ تلقائياً مثل بقية الوحدات، ومنع التعارض هنا بالخادم:
 * حجز مؤكد واحد بس لنفس المكان بنفس الوقت المتداخل.
 */
class Booking
{
    private $db;
    private static bool $schemaChecked = false;

    /** كل الأنواع التي قد توجد في حجوزات قديمة، ومنها مكتب لم يعد قابلاً للحجز. */
    public const PLACE_TYPES = ['lab', 'classroom', 'office'];
    /** الأنواع القابلة للحجز حالياً فقط. */
    public const BOOKABLE_TYPES = ['lab', 'classroom'];
    public const STATUSES = ['pending', 'confirmed', 'rejected', 'cancelled'];
    /** الحالات التي تحجز الوقت وتمنع تعارضاً آخر (المعلّق يحجز مؤقتاً). */
    public const HOLDING_STATUSES = ['pending', 'confirmed'];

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
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_booking_schema_v5_checked'] ?? 0)) < 3600) {
            return;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `bookings` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `place_type` VARCHAR(20) NOT NULL,
                `place_id` INT UNSIGNED NOT NULL,
                `place_name` VARCHAR(190) NOT NULL DEFAULT '',
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `building` VARCHAR(190) NOT NULL DEFAULT '',
                `title` VARCHAR(190) NOT NULL DEFAULT '',
                `purpose` VARCHAR(255) NOT NULL DEFAULT '',
                `booked_by_user_id` INT UNSIGNED NULL,
                `beneficiary_id` INT UNSIGNED NULL,
                `booked_by_name` VARCHAR(190) NOT NULL DEFAULT '',
                `created_by` INT UNSIGNED NULL,
                `booking_date` DATE NOT NULL,
                `start_time` TIME NOT NULL,
                `end_time` TIME NOT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'confirmed',
                `approval_reason` VARCHAR(500) NOT NULL DEFAULT '',
                `approval_by` INT UNSIGNED NULL,
                `approval_by_name` VARCHAR(190) NOT NULL DEFAULT '',
                `approval_at` DATETIME NULL,
                `approval_requested_at` DATETIME NULL,
                `approval_stage` VARCHAR(30) NOT NULL DEFAULT '',
                `direct_manager_id` INT UNSIGNED NULL,
                `direct_manager_name` VARCHAR(190) NOT NULL DEFAULT '',
                `direct_approval_by` INT UNSIGNED NULL,
                `direct_approval_by_name` VARCHAR(190) NOT NULL DEFAULT '',
                `direct_approval_at` DATETIME NULL,
                `direct_approval_reason` VARCHAR(500) NOT NULL DEFAULT '',
                `section_approval_required` TINYINT(1) NOT NULL DEFAULT 0,
                `recurrence_group` VARCHAR(64) NOT NULL DEFAULT '',
                `notes` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_booking_place_date` (`place_type`, `place_id`, `booking_date`, `status`),
                KEY `idx_booking_date` (`booking_date`, `status`),
                KEY `idx_booking_campus` (`campus`),
                KEY `idx_booking_created_by` (`created_by`),
                KEY `idx_booking_booked_by` (`booked_by_user_id`),
                KEY `idx_booking_group` (`recurrence_group`),
                KEY `idx_booking_direct_approval` (`approval_stage`, `direct_manager_id`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            $this->db->query("CREATE TABLE IF NOT EXISTS `booking_waitlist` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `dedupe_key` CHAR(64) NOT NULL,
                `user_id` INT UNSIGNED NOT NULL,
                `place_type` VARCHAR(20) NOT NULL,
                `place_id` INT UNSIGNED NOT NULL,
                `place_name` VARCHAR(190) NOT NULL DEFAULT '',
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `building` VARCHAR(190) NOT NULL DEFAULT '',
                `title` VARCHAR(190) NOT NULL DEFAULT '',
                `purpose` VARCHAR(255) NOT NULL DEFAULT '',
                `booked_by_user_id` INT UNSIGNED NULL,
                `beneficiary_id` INT UNSIGNED NULL,
                `booked_by_name` VARCHAR(190) NOT NULL DEFAULT '',
                `notes` TEXT NULL,
                `booking_date` DATE NOT NULL,
                `start_time` TIME NOT NULL,
                `end_time` TIME NOT NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'waiting',
                `offer_cycle` INT UNSIGNED NOT NULL DEFAULT 0,
                `offered_at` DATETIME NULL,
                `offer_expires_at` DATETIME NULL,
                `claimed_booking_id` INT UNSIGNED NULL,
                `queue_at` DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_waitlist_dedupe` (`dedupe_key`),
                KEY `idx_waitlist_queue` (`place_type`, `place_id`, `booking_date`, `status`, `queue_at`, `id`),
                KEY `idx_waitlist_user` (`user_id`, `status`, `booking_date`),
                KEY `idx_waitlist_offer_expiry` (`status`, `offer_expires_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            // أعمدة الاعتماد للحجوزات القائمة قبل نظام الموافقات
            foreach ([
                'approval_reason' => "VARCHAR(500) NOT NULL DEFAULT ''",
                'approval_by' => 'INT UNSIGNED NULL',
                'approval_by_name' => "VARCHAR(190) NOT NULL DEFAULT ''",
                'approval_at' => 'DATETIME NULL',
                'approval_requested_at' => 'DATETIME NULL',
                'approval_stage' => "VARCHAR(30) NOT NULL DEFAULT ''",
                'direct_manager_id' => 'INT UNSIGNED NULL',
                'direct_manager_name' => "VARCHAR(190) NOT NULL DEFAULT ''",
                'direct_approval_by' => 'INT UNSIGNED NULL',
                'direct_approval_by_name' => "VARCHAR(190) NOT NULL DEFAULT ''",
                'direct_approval_at' => 'DATETIME NULL',
                'direct_approval_reason' => "VARCHAR(500) NOT NULL DEFAULT ''",
                'section_approval_required' => 'TINYINT(1) NOT NULL DEFAULT 0',
            ] as $col => $definition) {
                try {
                    $this->db->query("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings'
                          AND COLUMN_NAME = :col");
                    $this->db->bind(':col', $col);
                    if ((int)($this->db->single()->cnt ?? 0) === 0) {
                        $this->db->query("ALTER TABLE `bookings` ADD COLUMN `{$col}` {$definition}");
                        $this->db->execute();
                    }
                } catch (Throwable $ignored) {
                }
            }
            // سجل تعديلات كل حجز: من فعل ماذا ومتى، مع لقطة قبل/بعد
            // للحقول الظاهرة فقط (الملاحظات والغرض لا يُحفظان هنا أبداً).
            // source_action_id يربط الأحداث المستوردة من سجل الإجراءات
            // العام ويمنع تكرار استيرادها (فريد، ويقبل NULL للأحداث الأصلية).
            $this->db->query("CREATE TABLE IF NOT EXISTS `booking_history` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `booking_id` INT UNSIGNED NOT NULL,
                `event_type` VARCHAR(30) NOT NULL,
                `actor_user_id` INT UNSIGNED NULL,
                `actor_name` VARCHAR(190) NOT NULL DEFAULT '',
                `before_data` LONGTEXT NULL,
                `after_data` LONGTEXT NULL,
                `legacy_note` TEXT NULL,
                `source_action_id` INT UNSIGNED NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_booking_history_source` (`source_action_id`),
                KEY `idx_booking_history_booking` (`booking_id`, `created_at`, `id`),
                KEY `idx_booking_history_actor` (`actor_user_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_booking_schema_v5_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[Booking::ensureTables] ' . $e->getMessage());
        }
    }

    public static function normalizePlaceType(string $type): string
    {
        $type = mb_strtolower(trim($type));
        return in_array($type, self::PLACE_TYPES, true) ? $type : 'classroom';
    }

    public static function isBookableType(string $type): bool
    {
        return in_array(mb_strtolower(trim($type)), self::BOOKABLE_TYPES, true);
    }

    public static function normalizeStatus(string $status): string
    {
        $status = mb_strtolower(trim($status));
        return in_array($status, self::STATUSES, true) ? $status : 'confirmed';
    }

    /** مرحلة موافقة معلّقة: direct_manager ثم section، والقديم بلا مرحلة = section. */
    public static function normalizeApprovalStage($stage, string $status = 'pending'): string
    {
        if (self::normalizeStatus($status) !== 'pending') {
            return '';
        }
        $stage = mb_strtolower(trim((string)$stage));
        return $stage === 'direct_manager' ? 'direct_manager' : 'section';
    }

    /** هل لدى الموظف طلب معلّق بانتظار قراره كمدير مباشر؟ لدخول الصفحة فقط. */
    public function hasPendingDirectApprovalForUser(int $userId): bool
    {
        if ($userId <= 0) return false;
        try {
            $this->db->query("SELECT id FROM bookings
                              WHERE status = 'pending'
                                AND approval_stage = 'direct_manager'
                                AND direct_manager_id = :uid
                              LIMIT 1");
            $this->db->bind(':uid', $userId);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * قائمة الحجوزات بفلاتر بسيطة. صلاحية النوع ونطاق المواقع
     * يطبقها الكنترولر بعدها، لأنها تعتمد على أماكن المستخدم.
     */
    public function listBookings(array $filters = [], int $limit = 1000): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['date_from'])) {
            $where[] = 'booking_date >= :date_from';
            $params[':date_from'] = (string)$filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = 'booking_date <= :date_to';
            $params[':date_to'] = (string)$filters['date_to'];
        }
        if (!empty($filters['campus'])) {
            $where[] = 'campus = :campus';
            $params[':campus'] = (string)$filters['campus'];
        }
        if (!empty($filters['building'])) {
            $where[] = 'building = :building';
            $params[':building'] = (string)$filters['building'];
        }
        if (!empty($filters['employee_user_id'])) {
            $where[] = '(created_by = :employee OR booked_by_user_id = :employee)';
            $params[':employee'] = (int)$filters['employee_user_id'];
        }
        if (!empty($filters['place_type'])) {
            $where[] = 'place_type = :place_type';
            $params[':place_type'] = self::normalizePlaceType((string)$filters['place_type']);
        }
        if (!empty($filters['place_id'])) {
            $where[] = 'place_id = :place_id';
            $params[':place_id'] = (int)$filters['place_id'];
        }
        if (!empty($filters['status'])) {
            $where[] = 'status = :status';
            $params[':status'] = self::normalizeStatus((string)$filters['status']);
        }
        if (!empty($filters['mine_user_id'])) {
            $where[] = '(created_by = :mine OR booked_by_user_id = :mine)';
            $params[':mine'] = (int)$filters['mine_user_id'];
        }
        // الحد الأعلى يخدم تصدير الحجوزات (10000 + صف كشف التجاوز)
        $limit = max(1, min(10001, $limit));
        $sql = 'SELECT * FROM bookings'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY booking_date ASC, start_time ASC, place_name ASC LIMIT ' . $limit;
        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Booking::listBookings] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * صفوف خفيفة لتحليلات الاستخدام فقط: لا عناوين ولا أسماء ولا
     * ملاحظات. نطاق الأماكن والعزل يطبقهما الكنترولر على الأماكن
     * الظاهرة للمستخدم، والمحاضر يُصفّى هنا إلى حجوزاته فقط حتى
     * لا تُجلب حجوزات غيره أصلاً.
     */
    public function listBookingsForAnalytics(array $filters = [], int $limit = 50000): array
    {
        $where = ['booking_date >= :date_from', 'booking_date <= :date_to'];
        $params = [
            ':date_from' => (string)($filters['date_from'] ?? date('Y-m-d')),
            ':date_to' => (string)($filters['date_to'] ?? date('Y-m-d')),
        ];
        // التحليلات للمعامل والقاعات فقط، حتى لو طُلب نوع قديم صراحة
        $where[] = "place_type IN ('lab', 'classroom')";
        if (!empty($filters['place_type'])
            && self::isBookableType((string)$filters['place_type'])) {
            $where[] = 'place_type = :place_type';
            $params[':place_type'] = mb_strtolower(trim((string)$filters['place_type']));
        }
        if (!empty($filters['mine_user_id'])) {
            $where[] = '(created_by = :mine OR booked_by_user_id = :mine)';
            $params[':mine'] = (int)$filters['mine_user_id'];
        }
        $limit = max(1, min(50000, $limit));
        try {
            $this->db->query(
                'SELECT id, place_type, place_id, booking_date, start_time, end_time, status, created_by, booked_by_user_id'
                . ' FROM bookings WHERE ' . implode(' AND ', $where)
                . ' ORDER BY booking_date ASC, start_time ASC, id ASC LIMIT ' . $limit
            );
            foreach ($params as $key => $value) {
                $this->db->bind($key, $value);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Booking::listBookingsForAnalytics] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * أماكن حجزها هذا المستخدم نفسه (منشئاً أو محجوزاً له):
     * ['lab:5' => ['count' => n, 'last_date' => 'Y-m-d']] مرتبة
     * بالأكثر تكراراً ثم الأحدث، لمنتقي المكان. لا تشمل حجوزات
     * أي شخص آخر.
     */
    public function placeUsageForUser(int $userId, int $limit = 12): array
    {
        if ($userId <= 0) {
            return [];
        }
        $limit = max(1, min(50, $limit));
        try {
            $this->db->query(
                'SELECT place_type, place_id, COUNT(*) AS usage_count,'
                . ' MAX(booking_date) AS last_date FROM bookings'
                . ' WHERE (created_by = :uid OR booked_by_user_id = :uid)'
                . ' AND status IN (\'pending\', \'confirmed\')'
                . ' AND place_type IN (\'lab\', \'classroom\')'
                . ' GROUP BY place_type, place_id'
                . ' ORDER BY usage_count DESC, last_date DESC LIMIT ' . $limit
            );
            $this->db->bind(':uid', $userId);
            $usage = [];
            foreach ($this->db->resultSet() ?: [] as $row) {
                $usage[(string)$row->place_type . ':' . (int)$row->place_id] = [
                    'count' => (int)$row->usage_count,
                    'last_date' => (string)$row->last_date,
                ];
            }
            return $usage;
        } catch (Throwable $e) {
            error_log('[Booking::placeUsageForUser] ' . $e->getMessage());
            return [];
        }
    }

    public function getById(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $this->db->query('SELECT * FROM bookings WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[Booking::getById] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * هل لهذا المستخدم طلب مكتب قديم (منشئاً أو محجوزاً له)؟
     * بوابة دخول صفحة الطلبات لصاحبه حتى لو ما عنده عرض
     * معامل/قاعات/مكاتب أصلاً (دور موظف مثلاً حُجز له مكتب
     * قبل إزالة المكاتب)، فلا تصل تنبيهاته وتذكيراته لفراغ.
     */
    public function hasLegacyOfficeBookingForUser(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }
        try {
            $this->db->query("SELECT id FROM bookings
                              WHERE place_type = 'office'
                                AND (created_by = :uid
                                     OR booked_by_user_id = :uid)
                              LIMIT 1");
            $this->db->bind(':uid', $userId);
            $row = $this->db->single();
            return $row !== null && $row !== false;
        } catch (Throwable $e) {
            error_log('[Booking::hasLegacyOfficeBookingForUser] '
                . $e->getMessage());
            return false;
        }
    }

    /** تطبيع معرّف مستثنى واحد أو مجموعة معرّفات مستثناة من فحص التعارض. */
    private static function normalizeExcludeIds($excludeId): array
    {
        $ids = [];
        foreach ((array)$excludeId as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        return array_values($ids);
    }

    /**
     * حجوزات السلسلة من تاريخ محدد فصاعداً (هذا التاريخ وما بعده)،
     * مرتبة بالتاريخ ثم الوقت. مجموعة فارغة تعني أنه لا توجد سلسلة.
     */
    public function getSeries(string $group, string $fromDate): array
    {
        $group = trim($group);
        if ($group === '') {
            return [];
        }
        $fromDate = substr(trim($fromDate), 0, 10);
        try {
            $sql = 'SELECT * FROM bookings WHERE recurrence_group = :group';
            if ($fromDate !== '') {
                $sql .= ' AND booking_date >= :from_date';
            }
            $sql .= ' ORDER BY booking_date ASC, start_time ASC, id ASC LIMIT 500';
            $this->db->query($sql);
            $this->db->bind(':group', $group);
            if ($fromDate !== '') {
                $this->db->bind(':from_date', $fromDate);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Booking::getSeries] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * أول حجز مؤكد يتعارض مع الوقت المطلوب لنفس المكان، أو null.
     * التداخل: بداية الموجود قبل نهاية المطلوب ونهايته بعد بدايته،
     * فحجز ينتهي 10:00 وحجز يبدأ 10:00 ما يتعارضون.
     * الاستثناء يقبل معرّفاً واحداً أو مصفوفة معرّفات (سلسلة كاملة).
     */
    public function findConflict(
        string $placeType,
        int $placeId,
        string $date,
        string $startTime,
        string $endTime,
        $excludeId = 0
    ) {
        $excludeIds = self::normalizeExcludeIds($excludeId);
        $excludeSql = '';
        if ($excludeIds !== []) {
            $holders = [];
            foreach ($excludeIds as $i => $id) {
                $holders[] = ':exclude_id_' . $i;
            }
            $excludeSql = ' AND id NOT IN (' . implode(',', $holders) . ')';
        }
        try {
            $this->db->query("SELECT * FROM bookings
                WHERE place_type = :pt AND place_id = :pid
                  AND booking_date = :d AND status IN ('pending', 'confirmed')
                  AND start_time < :end_time AND end_time > :start_time"
                . $excludeSql . "
                ORDER BY start_time ASC LIMIT 1");
            $this->db->bind(':pt', self::normalizePlaceType($placeType));
            $this->db->bind(':pid', $placeId);
            $this->db->bind(':d', $date);
            $this->db->bind(':end_time', $endTime);
            $this->db->bind(':start_time', $startTime);
            foreach ($excludeIds as $i => $id) {
                $this->db->bind(':exclude_id_' . $i, $id);
            }
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[Booking::findConflict] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * قفل صف المكان داخل المعاملة مع إعادة التحقق بعد القفل:
     * حجزين بنفس اللحظة ما يتجاوزون الفحص، وحذف/تبديل نوع المكان
     * بنفس اللحظة (يحمل نفس قفل الصف) ما يترك حجزاً لمكان انحذف
     * أو صار نوعه ثانياً — القفل ينتظر، وبعده الصف إما موجود
     * بنفس النوع أو الحجز يوقف.
     */
    private function lockPlace(string $placeType, int $placeId): bool
    {
        $type = self::normalizePlaceType($placeType);
        $table = $type === 'lab' ? 'labs' : 'classrooms';
        try {
            $cols = $table === 'classrooms' ? 'id, place_type' : 'id';
            $this->db->query("SELECT {$cols} FROM `{$table}` WHERE id = :id LIMIT 1 FOR UPDATE");
            $this->db->bind(':id', $placeId);
            $row = $this->db->single();
            if (!$row) return false;
            if ($table === 'classrooms' && isset($row->place_type)) {
                $actual = mb_strtolower(trim((string)$row->place_type));
                if (!in_array($actual, ['classroom', 'warehouse', 'office'], true)) {
                    $actual = 'classroom';
                }
                if ($actual !== $type) return false;
            }
            return true;
        } catch (Throwable $e) {
            // جدول/عمود مكان غير موجود بنسخة قديمة: لا نوقف الحجز
            error_log('[Booking::lockPlace] ' . $e->getMessage());
            return true;
        }
    }

    private function bindBooking(array $data, bool $withCreateFields = true): void
    {
        $this->db->bind(':place_type', self::normalizePlaceType((string)$data['place_type']));
        $this->db->bind(':place_id', (int)$data['place_id']);
        $this->db->bind(':place_name', mb_substr(trim((string)($data['place_name'] ?? '')), 0, 190));
        $this->db->bind(':campus', mb_substr(trim((string)($data['campus'] ?? '')), 0, 190));
        $this->db->bind(':building', mb_substr(trim((string)($data['building'] ?? '')), 0, 190));
        $this->db->bind(':title', mb_substr(trim((string)($data['title'] ?? '')), 0, 190));
        $this->db->bind(':purpose', mb_substr(trim((string)($data['purpose'] ?? '')), 0, 255));
        $bookedBy = (int)($data['booked_by_user_id'] ?? 0);
        $this->db->bind(':booked_by_user_id', $bookedBy > 0 ? $bookedBy : null);
        $beneficiary = (int)($data['beneficiary_id'] ?? 0);
        $this->db->bind(':beneficiary_id', $beneficiary > 0 ? $beneficiary : null);
        $this->db->bind(':booked_by_name', mb_substr(trim((string)($data['booked_by_name'] ?? '')), 0, 190));
        if ($withCreateFields) {
            $createdBy = (int)($data['created_by'] ?? 0);
            $this->db->bind(':created_by', $createdBy > 0 ? $createdBy : null);
        }
        $this->db->bind(':booking_date', (string)$data['booking_date']);
        $this->db->bind(':start_time', (string)$data['start_time']);
        $this->db->bind(':end_time', (string)$data['end_time']);
        $this->db->bind(':status', self::normalizeStatus((string)($data['status'] ?? 'confirmed')));
        $this->db->bind(':approval_reason', mb_substr(trim((string)($data['approval_reason'] ?? '')), 0, 500));
        $approvalBy = (int)($data['approval_by'] ?? 0);
        $this->db->bind(':approval_by', $approvalBy > 0 ? $approvalBy : null);
        $this->db->bind(':approval_by_name', mb_substr(trim((string)($data['approval_by_name'] ?? '')), 0, 190));
        $approvalAt = trim((string)($data['approval_at'] ?? ''));
        $this->db->bind(':approval_at', $approvalAt !== '' && strtotime($approvalAt) !== false
            ? date('Y-m-d H:i:s', strtotime($approvalAt)) : null);
        $requestedAt = trim((string)($data['approval_requested_at'] ?? ''));
        $this->db->bind(':approval_requested_at', $requestedAt !== '' && strtotime($requestedAt) !== false
            ? date('Y-m-d H:i:s', strtotime($requestedAt)) : null);
        $this->db->bind(':approval_stage', self::normalizeApprovalStage(
            $data['approval_stage'] ?? '', (string)($data['status'] ?? 'confirmed')));
        $directManagerId = (int)($data['direct_manager_id'] ?? 0);
        $this->db->bind(':direct_manager_id', $directManagerId > 0 ? $directManagerId : null);
        $this->db->bind(':direct_manager_name', mb_substr(trim((string)($data['direct_manager_name'] ?? '')), 0, 190));
        $directApprovalBy = (int)($data['direct_approval_by'] ?? 0);
        $this->db->bind(':direct_approval_by', $directApprovalBy > 0 ? $directApprovalBy : null);
        $this->db->bind(':direct_approval_by_name', mb_substr(trim((string)($data['direct_approval_by_name'] ?? '')), 0, 190));
        $directApprovalAt = trim((string)($data['direct_approval_at'] ?? ''));
        $this->db->bind(':direct_approval_at', $directApprovalAt !== '' && strtotime($directApprovalAt) !== false
            ? date('Y-m-d H:i:s', strtotime($directApprovalAt)) : null);
        $this->db->bind(':direct_approval_reason', mb_substr(trim((string)($data['direct_approval_reason'] ?? '')), 0, 500));
        $this->db->bind(':section_approval_required', !empty($data['section_approval_required']) ? 1 : 0);
        if ($withCreateFields) {
            $this->db->bind(':recurrence_group', mb_substr(trim((string)($data['recurrence_group'] ?? '')), 0, 64));
        }
        $notes = trim((string)($data['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
    }

    private function insertOne(array $data): int
    {
        $this->db->query("INSERT INTO bookings
            (place_type, place_id, place_name, campus, building, title, purpose,
             booked_by_user_id, beneficiary_id, booked_by_name, created_by,
             booking_date, start_time, end_time, status, approval_reason,
             approval_by, approval_by_name, approval_at, approval_requested_at,
             approval_stage, direct_manager_id, direct_manager_name,
             direct_approval_by, direct_approval_by_name, direct_approval_at,
             direct_approval_reason, section_approval_required,
             recurrence_group, notes)
            VALUES (:place_type, :place_id, :place_name, :campus, :building, :title, :purpose,
             :booked_by_user_id, :beneficiary_id, :booked_by_name, :created_by,
             :booking_date, :start_time, :end_time, :status, :approval_reason,
             :approval_by, :approval_by_name, :approval_at, :approval_requested_at,
             :approval_stage, :direct_manager_id, :direct_manager_name,
             :direct_approval_by, :direct_approval_by_name, :direct_approval_at,
             :direct_approval_reason, :section_approval_required,
             :recurrence_group, :notes)");
        $this->bindBooking($data);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    /**
     * إنشاء حجز واحد أو سلسلة دفعة واحدة (الكل أو لا شيء).
     * يفحص التعارض لكل تاريخ داخل نفس المعاملة ويجمع كل التعارضات،
     * ولو تعارض أي تاريخ ما ينحفظ شيء. النتيجة تحمل conflicts كاملة
     * ([['date'=>..., 'conflict'=>row], ...]) إضافة إلى conflict/date
     * لأول تعارض حفاظاً على التوافق مع الاستدعاءات السابقة.
     */
    public function createSeries(array $data, array $dates, array $statusesByDate = [], array $approvalByDate = []): array
    {
        $dates = array_values(array_unique(array_filter(array_map('strval', $dates))));
        sort($dates);
        if ($dates === [] || !self::isBookableType((string)($data['place_type'] ?? ''))) {
            return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                    'date' => '', 'ids' => [], 'error' => true,
                    'not_bookable' => !self::isBookableType((string)($data['place_type'] ?? ''))];
        }
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            if (!$this->lockPlace((string)$data['place_type'], (int)$data['place_id'])) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                        'date' => '', 'ids' => [], 'error' => true,
                        'place_gone' => true];
            }
            $conflicts = [];
            foreach ($dates as $date) {
                $conflict = $this->findConflict(
                    (string)$data['place_type'],
                    (int)$data['place_id'],
                    $date,
                    (string)$data['start_time'],
                    (string)$data['end_time']
                );
                if (!$conflict && $this->offeredWaitlistConflict(
                    (string)$data['place_type'], (int)$data['place_id'], $date,
                    (string)$data['start_time'], (string)$data['end_time'])) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $this->db->rollBack();
                    }
                    return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                            'date' => $date, 'ids' => [],
                            'waitlist_reserved' => true];
                }
                if ($conflict) {
                    $conflicts[] = ['date' => $date, 'conflict' => $conflict];
                }
            }
            if ($conflicts !== []) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false,
                        'conflict' => $conflicts[0]['conflict'],
                        'conflicts' => $conflicts,
                        'date' => $conflicts[0]['date'], 'ids' => []];
            }
            $ids = [];
            foreach ($dates as $date) {
                $row = $data;
                $row['booking_date'] = $date;
                if (isset($approvalByDate[$date]) && is_array($approvalByDate[$date])) {
                    foreach (['status', 'approval_reason', 'approval_by',
                              'approval_by_name', 'approval_at', 'approval_requested_at',
                              'approval_stage', 'direct_manager_id', 'direct_manager_name',
                              'direct_approval_by', 'direct_approval_by_name',
                              'direct_approval_at', 'direct_approval_reason',
                              'section_approval_required'] as $approvalField) {
                        if (array_key_exists($approvalField, $approvalByDate[$date])) {
                            $row[$approvalField] = $approvalByDate[$date][$approvalField];
                        }
                    }
                }
                if (isset($statusesByDate[$date])) {
                    $row['status'] = self::normalizeStatus((string)$statusesByDate[$date]);
                    if ($row['status'] === 'pending') {
                        if (trim((string)($row['approval_requested_at'] ?? '')) === '') {
                            $row['approval_requested_at'] = date('Y-m-d H:i:s');
                        }
                    } elseif (!isset($approvalByDate[$date])) {
                        $row['approval_requested_at'] = '';
                        $row['approval_reason'] = '';
                        $row['approval_by'] = 0;
                        $row['approval_by_name'] = '';
                        $row['approval_at'] = '';
                        $row['approval_stage'] = '';
                    }
                }
                $ids[] = $this->insertOne($row);
            }
            if ($ownTx) {
                $this->db->commit();
            }
            return ['ok' => true, 'conflict' => null, 'conflicts' => [],
                    'date' => '', 'ids' => $ids];
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try {
                    $this->db->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('[Booking::createSeries] ' . $e->getMessage());
            return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                    'date' => '', 'ids' => [], 'error' => true];
        }
    }

    /** تعديل حجز واحد (مو السلسلة كلها) مع فحص تعارض لو صار مؤكداً */
    public function update(int $id, array $data): array
    {
        if (!self::isBookableType((string)($data['place_type'] ?? ''))) {
            return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                    'error' => true, 'not_bookable' => true];
        }
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        if ($ownTx) {
            $this->db->beginTransaction();
        }
        if (!$this->lockPlace((string)$data['place_type'], (int)$data['place_id'])) {
            if ($ownTx && $pdo->inTransaction()) {
                $this->db->rollBack();
            }
            return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                    'error' => true, 'place_gone' => true];
        }
        if (in_array(self::normalizeStatus((string)($data['status'] ?? 'confirmed')), self::HOLDING_STATUSES, true)) {
            $conflict = $this->findConflict(
                (string)$data['place_type'],
                (int)$data['place_id'],
                (string)$data['booking_date'],
                (string)$data['start_time'],
                (string)$data['end_time'],
                $id
            );
            if ($conflict) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false, 'conflict' => $conflict,
                        'conflicts' => [['date' => (string)$data['booking_date'],
                                          'conflict' => $conflict]],
                        'date' => (string)$data['booking_date']];
            }
            if ($this->offeredWaitlistConflict(
                (string)$data['place_type'], (int)$data['place_id'],
                (string)$data['booking_date'], (string)$data['start_time'],
                (string)$data['end_time'])) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                        'date' => (string)$data['booking_date'],
                        'waitlist_reserved' => true];
            }
        }
        try {
            $this->db->query("UPDATE bookings SET
                place_type = :place_type, place_id = :place_id, place_name = :place_name,
                campus = :campus, building = :building, title = :title, purpose = :purpose,
                booked_by_user_id = :booked_by_user_id, beneficiary_id = :beneficiary_id,
                booked_by_name = :booked_by_name, booking_date = :booking_date,
                start_time = :start_time, end_time = :end_time, status = :status,
                approval_reason = :approval_reason, approval_by = :approval_by,
                approval_by_name = :approval_by_name, approval_at = :approval_at,
                approval_requested_at = :approval_requested_at,
                approval_stage = :approval_stage, direct_manager_id = :direct_manager_id,
                direct_manager_name = :direct_manager_name,
                direct_approval_by = :direct_approval_by,
                direct_approval_by_name = :direct_approval_by_name,
                direct_approval_at = :direct_approval_at,
                direct_approval_reason = :direct_approval_reason,
                section_approval_required = :section_approval_required, notes = :notes
                WHERE id = :id");
            // created_by وrecurrence_group ما يتغيرون بالتعديل
            $this->bindBooking($data, false);
            $this->db->bind(':id', $id);
            $this->db->execute();
            if ($ownTx) {
                $this->db->commit();
            }
            return ['ok' => true, 'conflict' => null, 'conflicts' => []];
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try {
                    $this->db->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('[Booking::update] ' . $e->getMessage());
            return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                    'error' => true];
        }
    }

    /**
     * تعديل سلسلة كاملة دفعة واحدة (الكل أو لا شيء).
     * $rowsById: [booking_id => data] بنفس صيغة بيانات update()،
     * وتاريخ كل صف هو تاريخه بعد الإزاحة. فحص التعارض يستثني كل
     * معرّفات السلسلة نفسها ويجمع كل التعارضات الخارجية، إضافة إلى
     * أي تعارض داخلي لو انتهى حجزان من السلسلة لنفس المكان والوقت.
     * created_by وrecurrence_group لا يتغيران.
     */
    public function updateSeries(array $rowsById): array
    {
        $rows = [];
        foreach ($rowsById as $id => $data) {
            $id = (int)$id;
            if ($id > 0 && is_array($data)) {
                $rows[$id] = $data;
            }
        }
        if ($rows === []) {
            return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                    'date' => '', 'ids' => [], 'error' => true];
        }
        foreach ($rows as $rowData) {
            if (!self::isBookableType((string)($rowData['place_type'] ?? ''))) {
                return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                        'date' => '', 'ids' => array_keys($rows),
                        'error' => true, 'not_bookable' => true];
            }
        }
        $ids = array_keys($rows);
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            // قفل أماكن الوجهة بترتيب ثابت قبل فحص التعارض والتحديث
            $places = [];
            foreach ($rows as $data) {
                $type = self::normalizePlaceType((string)($data['place_type'] ?? ''));
                $places[$type . ':' . (int)($data['place_id'] ?? 0)] =
                    [$type, (int)($data['place_id'] ?? 0)];
            }
            ksort($places);
            foreach ($places as [$placeType, $placeId]) {
                if (!$this->lockPlace($placeType, $placeId)) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $this->db->rollBack();
                    }
                    return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                            'date' => '', 'ids' => $ids, 'error' => true,
                            'place_gone' => true];
                }
            }
            // ترتيب الفحص بالتاريخ لتكون رسائل التعارض متسلسلة
            $checkOrder = $ids;
            usort($checkOrder, fn($a, $b) =>
                [(string)($rows[$a]['booking_date'] ?? ''), $a]
                <=> [(string)($rows[$b]['booking_date'] ?? ''), $b]);
            $conflicts = [];
            $confirmed = [];
            foreach ($checkOrder as $id) {
                $data = $rows[$id];
                if (!in_array(self::normalizeStatus((string)($data['status'] ?? 'confirmed')),
                    self::HOLDING_STATUSES, true)) {
                    continue;
                }
                $confirmed[$id] = $data;
                $conflict = $this->findConflict(
                    (string)$data['place_type'],
                    (int)$data['place_id'],
                    (string)$data['booking_date'],
                    (string)$data['start_time'],
                    (string)$data['end_time'],
                    $ids
                );
                if ($conflict) {
                    $conflicts[] = ['date' => (string)$data['booking_date'],
                                    'conflict' => $conflict];
                } elseif ($this->offeredWaitlistConflict(
                    (string)$data['place_type'], (int)$data['place_id'],
                    (string)$data['booking_date'], (string)$data['start_time'],
                    (string)$data['end_time'])) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $this->db->rollBack();
                    }
                    return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                            'date' => (string)$data['booking_date'], 'ids' => $ids,
                            'waitlist_reserved' => true];
                }
            }
            // تعارض داخلي: حجزان مؤكدان من السلسلة نفسها بالمكان والوقت نفسيهما
            $confirmedIds = array_keys($confirmed);
            foreach ($confirmedIds as $i => $id) {
                $data = $confirmed[$id];
                for ($j = $i + 1; $j < count($confirmedIds); $j++) {
                    $other = $confirmed[$confirmedIds[$j]];
                    if (self::normalizePlaceType((string)$data['place_type'])
                            !== self::normalizePlaceType((string)$other['place_type'])
                        || (int)$data['place_id'] !== (int)$other['place_id']
                        || (string)$data['booking_date'] !== (string)$other['booking_date']
                        || (string)$data['start_time'] >= (string)$other['end_time']
                        || (string)$data['end_time'] <= (string)$other['start_time']) {
                        continue;
                    }
                    $conflicts[] = [
                        'date' => (string)$data['booking_date'],
                        'conflict' => (object)[
                            'id' => $confirmedIds[$j],
                            'place_type' => (string)$other['place_type'],
                            'place_id' => (int)$other['place_id'],
                            'place_name' => (string)($other['place_name'] ?? ''),
                            'campus' => (string)($other['campus'] ?? ''),
                            'building' => (string)($other['building'] ?? ''),
                            'title' => (string)($other['title'] ?? ''),
                            'booked_by_name' => (string)($other['booked_by_name'] ?? ''),
                            'booking_date' => (string)$other['booking_date'],
                            'start_time' => (string)$other['start_time'],
                            'end_time' => (string)$other['end_time'],
                            'status' => (string)($other['status'] ?? 'confirmed'),
                        ],
                    ];
                    break;
                }
            }
            if ($conflicts !== []) {
                usort($conflicts, fn($a, $b) => $a['date'] <=> $b['date']);
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false,
                        'conflict' => $conflicts[0]['conflict'],
                        'conflicts' => $conflicts,
                        'date' => $conflicts[0]['date'], 'ids' => $ids];
            }
            $updateOrder = $ids;
            sort($updateOrder);
            foreach ($updateOrder as $id) {
                $this->db->query("UPDATE bookings SET
                    place_type = :place_type, place_id = :place_id, place_name = :place_name,
                    campus = :campus, building = :building, title = :title, purpose = :purpose,
                    booked_by_user_id = :booked_by_user_id, beneficiary_id = :beneficiary_id,
                    booked_by_name = :booked_by_name, booking_date = :booking_date,
                    start_time = :start_time, end_time = :end_time, status = :status,
                    approval_reason = :approval_reason, approval_by = :approval_by,
                    approval_by_name = :approval_by_name, approval_at = :approval_at,
                    approval_requested_at = :approval_requested_at,
                approval_stage = :approval_stage, direct_manager_id = :direct_manager_id,
                direct_manager_name = :direct_manager_name,
                direct_approval_by = :direct_approval_by,
                direct_approval_by_name = :direct_approval_by_name,
                direct_approval_at = :direct_approval_at,
                direct_approval_reason = :direct_approval_reason,
                section_approval_required = :section_approval_required, notes = :notes
                    WHERE id = :id");
                $this->bindBooking($rows[$id], false);
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
            if ($ownTx) {
                $this->db->commit();
            }
            return ['ok' => true, 'conflict' => null, 'conflicts' => [],
                    'date' => '', 'ids' => $ids];
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try {
                    $this->db->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('[Booking::updateSeries] ' . $e->getMessage());
            return ['ok' => false, 'conflict' => null, 'conflicts' => [],
                    'date' => '', 'ids' => $ids, 'error' => true];
        }
    }

    /**
     * إلغاء ذري: يرجع true بس لو هالطلب هو اللي نقل الحجز فعلياً
     * لملغي، فإشعار الإلغاء ما يتكرر بضغطة مكررة أو طلب متزامن،
     * وإلغاء لاحق بعد إعادة تأكيد يرجع true من جديد.
     */
    public function cancel(int $id): bool
    {
        try {
            $this->db->query("UPDATE bookings SET status = 'cancelled', approval_stage = ''
                              WHERE id = :id
                                AND status IN ('pending', 'confirmed')");
            $this->db->bind(':id', $id);
            $this->db->execute();
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[Booking::cancel] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * إلغاء سلسلة دفعة واحدة بمعاملة واحدة. يرجع معرّفات الحجوزات
     * التي انتقلت فعلياً إلى ملغي في هذا الطلب فقط، حتى لا تتكرر
     * إشعارات حجوزات كانت ملغية أصلاً أو ألغاها طلب متزامن.
     */
    public function cancelSeries(array $ids): array
    {
        $ids = self::normalizeExcludeIds($ids);
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            $changed = [];
            foreach ($ids as $id) {
                $this->db->query("UPDATE bookings SET status = 'cancelled', approval_stage = ''
                                  WHERE id = :id
                                    AND status IN ('pending', 'confirmed')");
                $this->db->bind(':id', $id);
                $this->db->execute();
                if ($this->db->rowCount() > 0) {
                    $changed[] = $id;
                }
            }
            if ($ownTx) {
                $this->db->commit();
            }
            return $changed;
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try {
                    $this->db->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('[Booking::cancelSeries] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * قرار اعتماد ذري لحجز واحد أو سلسلة: المعلّق فقط ينتقل إلى
     * مؤكد أو مرفوض، فقراران متزامنان لا يكرران الإشعار ولا
     * يقلبان قراراً سبقهما. يرجع معرّفات ما تغيّر فعلياً.
     */
    public function decideApproval(
        array $ids,
        bool $approve,
        int $actorUserId,
        string $actorName,
        string $reason = ''
    ): array {
        $ids = self::normalizeExcludeIds($ids);
        sort($ids);
        if ($ids === []) {
            return [];
        }
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            $changed = [];
            foreach ($ids as $id) {
                // اقفل الصف واقرأ مرحلته الحالية داخل المعاملة؛
                // قرار متزامن أو تعديل جوهري سبقنا يغيّر المرحلة
                // فيُرفض القرار القديم بدل تطبيقه على مرحلة جديدة.
                $this->db->query('SELECT * FROM bookings WHERE id = :id LIMIT 1 FOR UPDATE');
                $this->db->bind(':id', $id);
                $current = $this->db->single();
                if (!$current || (string)$current->status !== 'pending') {
                    continue;
                }
                $stage = self::normalizeApprovalStage(
                    $current->approval_stage ?? '', (string)$current->status);
                $reasonText = mb_substr(trim($reason), 0, 500);
                $actorNameText = mb_substr(trim($actorName), 0, 190);
                if ($stage === 'direct_manager') {
                    // لا قرار إلا من المدير المباشر المسجل، ما عدا
                    // المشرف العام الذي يتحقق منه الكنترولر قبل النداء
                    // ويمرر معرّفه؛ لذلك نقبل actor مختلفاً فقط إن
                    // كان الصف ما زال بمرحلة المدير المباشر نفسها.
                    if ($approve && !empty($current->section_approval_required)) {
                        $this->db->query("UPDATE bookings SET
                                status = 'pending', approval_stage = 'section',
                                direct_approval_by = :actor,
                                direct_approval_by_name = :actor_name,
                                direct_approval_at = NOW(),
                                direct_approval_reason = :reason,
                                approval_requested_at = NOW(),
                                approval_reason = '', approval_by = NULL,
                                approval_by_name = '', approval_at = NULL
                            WHERE id = :id AND status = 'pending'
                              AND approval_stage = 'direct_manager'");
                    } elseif ($approve) {
                        $this->db->query("UPDATE bookings SET
                                status = 'confirmed', approval_stage = '',
                                direct_approval_by = :actor,
                                direct_approval_by_name = :actor_name,
                                direct_approval_at = NOW(),
                                direct_approval_reason = :reason,
                                approval_reason = :reason2,
                                approval_by = :actor2,
                                approval_by_name = :actor_name2,
                                approval_at = NOW()
                            WHERE id = :id AND status = 'pending'
                              AND approval_stage = 'direct_manager'");
                        $this->db->bind(':reason2', $reasonText);
                        $this->db->bind(':actor2', $actorUserId > 0 ? $actorUserId : null);
                        $this->db->bind(':actor_name2', $actorNameText);
                    } else {
                        $this->db->query("UPDATE bookings SET
                                status = 'rejected', approval_stage = '',
                                direct_approval_by = :actor,
                                direct_approval_by_name = :actor_name,
                                direct_approval_at = NOW(),
                                direct_approval_reason = :reason,
                                approval_reason = :reason2,
                                approval_by = :actor2,
                                approval_by_name = :actor_name2,
                                approval_at = NOW()
                            WHERE id = :id AND status = 'pending'
                              AND approval_stage = 'direct_manager'");
                        $this->db->bind(':reason2', $reasonText);
                        $this->db->bind(':actor2', $actorUserId > 0 ? $actorUserId : null);
                        $this->db->bind(':actor_name2', $actorNameText);
                    }
                } else {
                    $this->db->query("UPDATE bookings SET
                            status = :status, approval_stage = '',
                            approval_reason = :reason,
                            approval_by = :actor, approval_by_name = :actor_name,
                            approval_at = NOW()
                        WHERE id = :id AND status = 'pending'
                          AND COALESCE(approval_stage, '') <> 'direct_manager'");
                    $this->db->bind(':status', $approve ? 'confirmed' : 'rejected');
                }
                $this->db->bind(':reason', $reasonText);
                $this->db->bind(':actor', $actorUserId > 0 ? $actorUserId : null);
                $this->db->bind(':actor_name', $actorNameText);
                $this->db->bind(':id', $id);
                $this->db->execute();
                if ($this->db->rowCount() > 0) {
                    $changed[] = $id;
                }
            }
            if ($ownTx) {
                $this->db->commit();
            }
            return $changed;
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try {
                    $this->db->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('[Booking::decideApproval] ' . $e->getMessage());
            return [];
        }
    }

    // ---------- سجل تعديلات الحجز ----------

    public const HISTORY_EVENTS = ['created', 'edited', 'moved',
        'cancelled', 'reconfirmed', 'waitlist_claimed',
        'approval_requested', 'approved', 'rejected',
        'direct_approved', 'direct_rejected'];

    /**
     * لقطة الحقول الظاهرة فقط من صف حجز أو مصفوفة بيانات:
     * العنوان والمكان والمقر والمبنى والتاريخ والوقت والحالة والحاجز.
     * الملاحظات والغرض مستبعدان عمداً حتى لا يتسربا عبر السجل
     * لمن يرى الحجز دون أن يرى ملاحظاته الخاصة.
     */
    public static function historySnapshot($row): array
    {
        $get = fn(string $key): string => is_array($row)
            ? trim((string)($row[$key] ?? ''))
            : trim((string)($row->$key ?? ''));
        return [
            'title' => $get('title'),
            'place_type' => self::normalizePlaceType($get('place_type')),
            'place_name' => $get('place_name'),
            'campus' => $get('campus'),
            'building' => $get('building'),
            'booking_date' => substr($get('booking_date'), 0, 10),
            'start_time' => substr($get('start_time'), 0, 5),
            'end_time' => substr($get('end_time'), 0, 5),
            'status' => self::normalizeStatus($get('status')),
            'approval_stage' => self::normalizeApprovalStage(
                $get('approval_stage'), $get('status')),
            'booked_by_name' => $get('booked_by_name'),
        ];
    }

    /** تنقية لقطة واردة إلى الحقول المسموحة فقط قبل حفظها. */
    private static function cleanHistorySnapshot($data): ?array
    {
        if ($data === null) {
            return null;
        }
        if (is_object($data)) {
            $data = get_object_vars($data);
        }
        if (!is_array($data)) {
            return null;
        }
        return self::historySnapshot($data);
    }

    /**
     * تسجيل حدث واحد في سجل الحجز. لا يوقف العملية الأصلية أبداً:
     * أي فشل يُسجَّل في سجل الأخطاء ويرجع false.
     * source_action_id للأحداث المستوردة من سجل الإجراءات فقط،
     * وتكراره يُتجاهل بصمت حتى لا يتكرر الاستيراد.
     */
    public function recordHistory(
        int $bookingId,
        string $eventType,
        int $actorUserId,
        string $actorName,
        $before = null,
        $after = null,
        ?int $sourceActionId = null,
        ?string $createdAt = null,
        ?string $legacyNote = null
    ): bool {
        if ($bookingId <= 0
            || !in_array($eventType, self::HISTORY_EVENTS, true)) {
            return false;
        }
        $beforeSnap = self::cleanHistorySnapshot($before);
        $afterSnap = self::cleanHistorySnapshot($after);
        $encode = fn(?array $snap): ?string => $snap === null ? null
            : json_encode($snap, JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $created = null;
        if ($createdAt !== null && trim($createdAt) !== ''
            && strtotime($createdAt) !== false) {
            $created = date('Y-m-d H:i:s', strtotime($createdAt));
        }
        $note = $legacyNote !== null ? trim($legacyNote) : '';
        try {
            $this->db->query("INSERT IGNORE INTO booking_history
                (booking_id, event_type, actor_user_id, actor_name,
                 before_data, after_data, legacy_note, source_action_id,
                 created_at)
                VALUES (:booking_id, :event_type, :actor_user_id,
                 :actor_name, :before_data, :after_data, :legacy_note,
                 :source_action_id, COALESCE(:created_at, NOW()))");
            $this->db->bind(':booking_id', $bookingId);
            $this->db->bind(':event_type', $eventType);
            $this->db->bind(':actor_user_id',
                $actorUserId > 0 ? $actorUserId : null);
            $this->db->bind(':actor_name',
                mb_substr(trim($actorName), 0, 190));
            $this->db->bind(':before_data', $encode($beforeSnap));
            $this->db->bind(':after_data', $encode($afterSnap));
            $this->db->bind(':legacy_note',
                $note !== '' ? mb_substr($note, 0, 1000) : null);
            $this->db->bind(':source_action_id',
                $sourceActionId !== null && $sourceActionId > 0
                    ? $sourceActionId : null);
            $this->db->bind(':created_at', $created);
            $this->db->execute();
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[Booking::recordHistory] ' . $e->getMessage());
            return false;
        }
    }

    /** أحدث أحداث الحجز مرتبة زمنياً من الأقدم إلى الأحدث. */
    public function historyForBooking(int $bookingId, int $limit = 300): array
    {
        if ($bookingId <= 0) {
            return [];
        }
        try {
            $this->db->query('SELECT * FROM booking_history
                WHERE booking_id = :id
                ORDER BY created_at DESC, id DESC LIMIT '
                . max(1, min(500, $limit)));
            $this->db->bind(':id', $bookingId);
            return array_reverse($this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            error_log('[Booking::historyForBooking] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * استيراد أحداث الحجز القديمة من سجل الإجراءات العام
     * (system_actions، وحدة bookings) عند أول طلب لسجله، ثم ضمان
     * وجود حدث إنشاء. ملاحظات السجل العام لا تحمل قبل/بعد، فتُحفظ
     * كنص قديم يُعرض كما هو، وهي لا تحتوي الملاحظات أو الغرض.
     *
     * الأحداث الجديدة تُسجَّل هنا مباشرة وتُكتب أيضاً في السجل العام،
     * فلا يُستورد من السجل العام إلا ما سبق أول حدث أصلي لهذا الحجز
     * حتى لا تتكرر الأحداث. وطلبات الانضمام إلى قائمة الانتظار
     * ومغادرتها تحمل معرّف طلب الانتظار لا معرّف الحجز، فتُستبعد
     * حتى لا تلتصق بحجز صادف أن رقمه يطابق رقم الطلب.
     */
    public function backfillHistory($booking, string $creatorName = ''): void
    {
        $bookingId = (int)($booking->id ?? 0);
        if ($bookingId <= 0) {
            return;
        }
        try {
            $this->db->query('SELECT MIN(created_at) AS first_native
                FROM booking_history
                WHERE booking_id = :id AND source_action_id IS NULL');
            $this->db->bind(':id', $bookingId);
            $row = $this->db->single();
            $firstNative = trim((string)($row->first_native ?? ''));

            $sql = "SELECT id, action_type, user_id, user_name, note, created_at
                FROM system_actions
                WHERE module = 'bookings' AND item_id = :id";
            if ($firstNative !== '') {
                $sql .= ' AND created_at < :first_native';
            }
            $sql .= ' ORDER BY id ASC LIMIT 500';
            $this->db->query($sql);
            $this->db->bind(':id', $bookingId);
            if ($firstNative !== '') {
                $this->db->bind(':first_native', $firstNative);
            }
            $actions = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            // جدول سجل الإجراءات غير موجود أو جدول السجل لم يُنشأ بعد
            error_log('[Booking::backfillHistory] ' . $e->getMessage());
            $actions = [];
        }
        foreach ($actions as $action) {
            $note = trim((string)($action->note ?? ''));
            $event = self::legacyHistoryEvent(
                (string)($action->action_type ?? ''), $note);
            if ($event === '') {
                continue;
            }
            $this->recordHistory(
                $bookingId,
                $event,
                (int)($action->user_id ?? 0),
                (string)($action->user_name ?? ''),
                null,
                null,
                (int)$action->id,
                (string)($action->created_at ?? ''),
                $note !== '' ? $note : null
            );
        }

        // حدث إنشاء احتياطي من بيانات الحجز نفسه إذا لم يوجد حدث
        // إنشاء أو تأكيد من قائمة الانتظار (حجز قديم بلا سجل عام،
        // أو سلسلة لم يُسجَّل في السجل العام إلا أول حجوزاتها).
        // الإدخال مشروط بعدم الوجود حتى لا يتكرر بطلبين متزامنين.
        try {
            $this->db->query("SELECT COUNT(*) AS total FROM booking_history
                WHERE booking_id = :id");
            $this->db->bind(':id', $bookingId);
            $countRow = $this->db->single();
            $hasAny = (int)($countRow->total ?? 0) > 0;
            $createdAt = trim((string)($booking->created_at ?? ''));
            if ($createdAt === '' || strtotime($createdAt) === false) {
                $createdAt = date('Y-m-d H:i:s');
            }
            $this->db->query("INSERT INTO booking_history
                (booking_id, event_type, actor_user_id, actor_name,
                 before_data, after_data, legacy_note, source_action_id,
                 created_at)
                SELECT :booking_id, 'created', :actor_user_id, :actor_name,
                    NULL, :after_data, NULL, NULL, :created_at
                WHERE NOT EXISTS (
                    SELECT 1 FROM booking_history
                    WHERE booking_id = :booking_id_check
                      AND event_type IN ('created', 'waitlist_claimed')
                )");
            $this->db->bind(':booking_id', $bookingId);
            $creatorId = (int)($booking->created_by ?? 0);
            $this->db->bind(':actor_user_id',
                $creatorId > 0 ? $creatorId : null);
            $this->db->bind(':actor_name',
                mb_substr(trim($creatorName), 0, 190));
            // اللقطة الحالية تُعرض كتفاصيل إنشاء فقط إذا لم توجد
            // أحداث أخرى، وإلا فقد تكون تغيّرت بعد الإنشاء
            $this->db->bind(':after_data', $hasAny ? null : json_encode(
                self::historySnapshot($booking),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    | JSON_INVALID_UTF8_SUBSTITUTE));
            $this->db->bind(':created_at',
                date('Y-m-d H:i:s', strtotime($createdAt)));
            $this->db->bind(':booking_id_check', $bookingId);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[Booking::backfillHistory created] '
                . $e->getMessage());
        }
    }

    /**
     * نوع حدث السجل من إجراء قديم في سجل الإجراءات، أو سلسلة فارغة
     * لما لا يخص الحجز نفسه (انضمام/مغادرة قائمة الانتظار).
     * النقل وتأكيد قائمة الانتظار يُعرفان من نص الملاحظة بالعربية
     * أو الإنجليزية بحسب لغة من نفّذ الإجراء وقتها.
     */
    private static function legacyHistoryEvent(
        string $actionType,
        string $note
    ): string {
        $isWaitlistJoinLeave = (mb_strpos($note, 'قائمة الانتظار') !== false
                && (mb_strpos($note, 'انضمام') !== false
                    || mb_strpos($note, 'مغادرة') !== false))
            || stripos($note, 'Joined the waitlist') !== false
            || stripos($note, 'Left the waitlist') !== false;
        if ($isWaitlistJoinLeave) {
            return '';
        }
        if (mb_strpos($note, 'تأكيد حجز من قائمة الانتظار') !== false
            || mb_strpos($note, 'تأكيد طلب من قائمة الانتظار') !== false
            || stripos($note, 'Confirmed a booking from the waitlist')
                !== false
            || stripos($note, 'Confirmed a request from the waitlist')
                !== false) {
            return 'waitlist_claimed';
        }
        if (mb_strpos($note, 'نُقل من') === 0
            || stripos($note, 'Moved from') === 0) {
            return 'moved';
        }
        return match (mb_strtolower(trim($actionType))) {
            'create' => 'created',
            'delete' => 'cancelled',
            'update' => 'edited',
            default => '',
        };
    }

    // ---------- قائمة انتظار الحجوزات ----------

    private function waitlistDedupeKey(int $userId, array $data, string $date): string
    {
        return hash('sha256', implode('|', [
            $userId,
            self::normalizePlaceType((string)($data['place_type'] ?? '')),
            (int)($data['place_id'] ?? 0),
            $date,
            substr((string)($data['start_time'] ?? ''), 0, 5),
            substr((string)($data['end_time'] ?? ''), 0, 5),
        ]));
    }

    private function waitlistStartTimestamp($row): ?int
    {
        $ts = strtotime(substr((string)($row->booking_date ?? ''), 0, 10)
            . ' ' . substr((string)($row->start_time ?? ''), 0, 5));
        return $ts === false ? null : $ts;
    }

    private function waitlistOverlaps($a, $b): bool
    {
        return (string)($a->place_type ?? '') === (string)($b->place_type ?? '')
            && (int)($a->place_id ?? 0) === (int)($b->place_id ?? 0)
            && substr((string)($a->booking_date ?? ''), 0, 10)
                === substr((string)($b->booking_date ?? ''), 0, 10)
            && substr((string)($a->start_time ?? ''), 0, 5)
                < substr((string)($b->end_time ?? ''), 0, 5)
            && substr((string)($a->end_time ?? ''), 0, 5)
                > substr((string)($b->start_time ?? ''), 0, 5);
    }

    private function bindWaitlist(array $data, string $date, int $userId): void
    {
        $this->db->bind(':dedupe_key', $this->waitlistDedupeKey($userId, $data, $date));
        $this->db->bind(':user_id', $userId);
        $this->db->bind(':place_type', self::normalizePlaceType((string)$data['place_type']));
        $this->db->bind(':place_id', (int)$data['place_id']);
        $this->db->bind(':place_name', mb_substr(trim((string)($data['place_name'] ?? '')), 0, 190));
        $this->db->bind(':campus', mb_substr(trim((string)($data['campus'] ?? '')), 0, 190));
        $this->db->bind(':building', mb_substr(trim((string)($data['building'] ?? '')), 0, 190));
        $this->db->bind(':title', mb_substr(trim((string)($data['title'] ?? '')), 0, 190));
        $this->db->bind(':purpose', mb_substr(trim((string)($data['purpose'] ?? '')), 0, 255));
        $bookedBy = (int)($data['booked_by_user_id'] ?? 0);
        $this->db->bind(':booked_by_user_id', $bookedBy > 0 ? $bookedBy : null);
        $beneficiary = (int)($data['beneficiary_id'] ?? 0);
        $this->db->bind(':beneficiary_id', $beneficiary > 0 ? $beneficiary : null);
        $this->db->bind(':booked_by_name', mb_substr(trim((string)($data['booked_by_name'] ?? '')), 0, 190));
        $notes = trim((string)($data['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
        $this->db->bind(':booking_date', $date);
        $this->db->bind(':start_time', (string)$data['start_time']);
        $this->db->bind(':end_time', (string)$data['end_time']);
    }

    public function waitlistPosition($row): int
    {
        if ((string)($row->status ?? '') === 'offered') {
            return 1;
        }
        try {
            $this->db->query("SELECT COUNT(*) AS total FROM booking_waitlist
                WHERE place_type = :pt AND place_id = :pid
                  AND booking_date = :d
                  AND status IN ('waiting', 'offered')
                  AND start_time < :end_time AND end_time > :start_time
                  AND (queue_at < :queue_at
                       OR (queue_at = :queue_at AND id < :id))");
            $this->db->bind(':pt', (string)$row->place_type);
            $this->db->bind(':pid', (int)$row->place_id);
            $this->db->bind(':d', substr((string)$row->booking_date, 0, 10));
            $this->db->bind(':end_time', (string)$row->end_time);
            $this->db->bind(':start_time', (string)$row->start_time);
            $this->db->bind(':queue_at', (string)$row->queue_at);
            $this->db->bind(':id', (int)$row->id);
            $count = $this->db->single();
            return (int)($count->total ?? 0) + 1;
        } catch (Throwable $e) {
            error_log('[Booking::waitlistPosition] ' . $e->getMessage());
            return 1;
        }
    }

    /**
     * الانضمام لقائمة الانتظار للتواريخ المتعارضة فقط. التكرار
     * للمستخدم والمكان والموعد نفسه لا ينشئ صفاً ثانياً ولا يغيّر
     * ترتيبه، والانضمام بعد المغادرة أو الانتهاء يعيده لآخر الطابور.
     */
    public function joinWaitlist(array $data, array $dates, int $userId): array
    {
        $dates = array_values(array_unique(array_filter(array_map('strval', $dates))));
        sort($dates);
        $result = ['ok' => false, 'entries' => [], 'available' => [],
                   'own' => [], 'past' => [], 'error' => false];
        if ($userId <= 0 || $dates === []
            || !self::isBookableType((string)($data['place_type'] ?? ''))) {
            $result['error'] = true;
            $result['not_bookable'] = !self::isBookableType((string)($data['place_type'] ?? ''));
            return $result;
        }
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            if (!$this->lockPlace((string)$data['place_type'], (int)$data['place_id'])) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                $result['error'] = true;
                $result['place_gone'] = true;
                return $result;
            }
            foreach ($dates as $date) {
                $startTs = strtotime($date . ' ' . substr((string)$data['start_time'], 0, 5));
                if ($startTs === false || $startTs <= time()) {
                    $result['past'][] = $date;
                    continue;
                }
                $conflict = $this->findConflict(
                    (string)$data['place_type'], (int)$data['place_id'], $date,
                    (string)$data['start_time'], (string)$data['end_time']);
                $offered = $this->offeredWaitlistConflict(
                    (string)$data['place_type'], (int)$data['place_id'], $date,
                    (string)$data['start_time'], (string)$data['end_time']);
                if (!$conflict && !$offered) {
                    $result['available'][] = $date;
                    continue;
                }
                if ($conflict && ((int)($conflict->created_by ?? 0) === $userId
                    || (int)($conflict->booked_by_user_id ?? 0) === $userId)) {
                    $result['own'][] = $date;
                    continue;
                }
                $key = $this->waitlistDedupeKey($userId, $data, $date);
                $this->db->query('SELECT * FROM booking_waitlist WHERE dedupe_key = :k LIMIT 1 FOR UPDATE');
                $this->db->bind(':k', $key);
                $existing = $this->db->single();
                if ($existing && in_array((string)$existing->status, ['waiting', 'offered'], true)) {
                    $this->db->query("UPDATE booking_waitlist SET
                        place_name = :place_name, campus = :campus, building = :building,
                        title = :title, purpose = :purpose,
                        booked_by_user_id = :booked_by_user_id,
                        beneficiary_id = :beneficiary_id,
                        booked_by_name = :booked_by_name, notes = :notes
                        WHERE id = :id");
                    // إعادة استخدام ربط الحقول المشتركة مع تجاهل مفاتيح الإدخال
                    $this->db->bind(':place_name', mb_substr(trim((string)($data['place_name'] ?? '')), 0, 190));
                    $this->db->bind(':campus', mb_substr(trim((string)($data['campus'] ?? '')), 0, 190));
                    $this->db->bind(':building', mb_substr(trim((string)($data['building'] ?? '')), 0, 190));
                    $this->db->bind(':title', mb_substr(trim((string)($data['title'] ?? '')), 0, 190));
                    $this->db->bind(':purpose', mb_substr(trim((string)($data['purpose'] ?? '')), 0, 255));
                    $bookedBy = (int)($data['booked_by_user_id'] ?? 0);
                    $this->db->bind(':booked_by_user_id', $bookedBy > 0 ? $bookedBy : null);
                    $beneficiary = (int)($data['beneficiary_id'] ?? 0);
                    $this->db->bind(':beneficiary_id', $beneficiary > 0 ? $beneficiary : null);
                    $this->db->bind(':booked_by_name', mb_substr(trim((string)($data['booked_by_name'] ?? '')), 0, 190));
                    $notes = trim((string)($data['notes'] ?? ''));
                    $this->db->bind(':notes', $notes !== '' ? $notes : null);
                    $this->db->bind(':id', (int)$existing->id);
                    $this->db->execute();
                    $entryId = (int)$existing->id;
                } elseif ($existing) {
                    $this->db->query("UPDATE booking_waitlist SET
                        place_name = :place_name, campus = :campus, building = :building,
                        title = :title, purpose = :purpose,
                        booked_by_user_id = :booked_by_user_id,
                        beneficiary_id = :beneficiary_id,
                        booked_by_name = :booked_by_name, notes = :notes,
                        status = 'waiting', offered_at = NULL,
                        offer_expires_at = NULL, claimed_booking_id = NULL,
                        queue_at = NOW(6)
                        WHERE id = :id");
                    $this->db->bind(':place_name', mb_substr(trim((string)($data['place_name'] ?? '')), 0, 190));
                    $this->db->bind(':campus', mb_substr(trim((string)($data['campus'] ?? '')), 0, 190));
                    $this->db->bind(':building', mb_substr(trim((string)($data['building'] ?? '')), 0, 190));
                    $this->db->bind(':title', mb_substr(trim((string)($data['title'] ?? '')), 0, 190));
                    $this->db->bind(':purpose', mb_substr(trim((string)($data['purpose'] ?? '')), 0, 255));
                    $bookedBy = (int)($data['booked_by_user_id'] ?? 0);
                    $this->db->bind(':booked_by_user_id', $bookedBy > 0 ? $bookedBy : null);
                    $beneficiary = (int)($data['beneficiary_id'] ?? 0);
                    $this->db->bind(':beneficiary_id', $beneficiary > 0 ? $beneficiary : null);
                    $this->db->bind(':booked_by_name', mb_substr(trim((string)($data['booked_by_name'] ?? '')), 0, 190));
                    $notes = trim((string)($data['notes'] ?? ''));
                    $this->db->bind(':notes', $notes !== '' ? $notes : null);
                    $this->db->bind(':id', (int)$existing->id);
                    $this->db->execute();
                    $entryId = (int)$existing->id;
                } else {
                    $this->db->query("INSERT INTO booking_waitlist
                        (dedupe_key, user_id, place_type, place_id, place_name, campus,
                         building, title, purpose, booked_by_user_id, beneficiary_id,
                         booked_by_name, notes, booking_date, start_time, end_time,
                         status, queue_at)
                        VALUES (:dedupe_key, :user_id, :place_type, :place_id, :place_name,
                         :campus, :building, :title, :purpose, :booked_by_user_id,
                         :beneficiary_id, :booked_by_name, :notes, :booking_date,
                         :start_time, :end_time, 'waiting', NOW(6))");
                    $this->bindWaitlist($data, $date, $userId);
                    $this->db->execute();
                    $entryId = (int)$this->db->lastInsertId();
                }
                $this->db->query('SELECT * FROM booking_waitlist WHERE id = :id LIMIT 1');
                $this->db->bind(':id', $entryId);
                $entry = $this->db->single();
                if ($entry) {
                    $entry->position = $this->waitlistPosition($entry);
                    $result['entries'][] = $entry;
                }
            }
            if ($ownTx) {
                $this->db->commit();
            }
            $result['ok'] = $result['entries'] !== [];
            return $result;
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            error_log('[Booking::joinWaitlist] ' . $e->getMessage());
            $result['error'] = true;
            return $result;
        }
    }

    public function getWaitlist(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $this->db->query('SELECT * FROM booking_waitlist WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[Booking::getWaitlist] ' . $e->getMessage());
            return null;
        }
    }

    public function waitlistForUser(int $userId, int $limit = 50): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $this->db->query("SELECT * FROM booking_waitlist
                WHERE user_id = :uid AND status IN ('waiting', 'offered')
                  AND booking_date >= :today
                ORDER BY booking_date ASC, start_time ASC, queue_at ASC, id ASC
                LIMIT " . max(1, min(112, $limit)));
            $this->db->bind(':uid', $userId);
            $this->db->bind(':today', date('Y-m-d'));
            $rows = $this->db->resultSet() ?: [];
            foreach ($rows as $row) {
                $row->position = $this->waitlistPosition($row);
            }
            return $rows;
        } catch (Throwable $e) {
            error_log('[Booking::waitlistForUser] ' . $e->getMessage());
            return [];
        }
    }

    /** مغادرة الطابور ذرياً؛ يرجع الصف السابق عند نجاح المغادرة فقط. */
    public function leaveWaitlist(int $id, int $userId)
    {
        $row = $this->getWaitlist($id);
        if (!$row || (int)$row->user_id !== $userId
            || !in_array((string)$row->status, ['waiting', 'offered'], true)) {
            return null;
        }
        try {
            $this->db->query("UPDATE booking_waitlist
                SET status = 'left', offered_at = NULL, offer_expires_at = NULL
                WHERE id = :id AND user_id = :uid
                  AND status IN ('waiting', 'offered')");
            $this->db->bind(':id', $id);
            $this->db->bind(':uid', $userId);
            $this->db->execute();
            return $this->db->rowCount() > 0 ? $row : null;
        } catch (Throwable $e) {
            error_log('[Booking::leaveWaitlist] ' . $e->getMessage());
            return null;
        }
    }

    /** عرض نشط محجوز لصاحبه حتى انتهاء مهلته، فلا يتجاوزه حجز مباشر. */
    public function offeredWaitlistConflict(
        string $placeType,
        int $placeId,
        string $date,
        string $startTime,
        string $endTime,
        int $excludeWaitlistId = 0
    ) {
        try {
            $this->db->query("SELECT * FROM booking_waitlist
                WHERE place_type = :pt AND place_id = :pid
                  AND booking_date = :d AND status = 'offered'
                  AND offer_expires_at > :now
                  AND start_time < :end_time AND end_time > :start_time
                  AND id <> :exclude_id
                ORDER BY queue_at ASC, id ASC LIMIT 1");
            $this->db->bind(':pt', self::normalizePlaceType($placeType));
            $this->db->bind(':pid', $placeId);
            $this->db->bind(':d', $date);
            $this->db->bind(':now', date('Y-m-d H:i:s'));
            $this->db->bind(':end_time', $endTime);
            $this->db->bind(':start_time', $startTime);
            $this->db->bind(':exclude_id', $excludeWaitlistId);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[Booking::offeredWaitlistConflict] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * إنهاء العروض المنتهية وترقية المنتظرين بالترتيب. المنتظر
     * الأسبق الذي لا يزال وقته غير متاح كاملاً يحجب من يتداخل معه
     * من تجاوزه، بينما يمكن عرض وقت لاحق لا يتداخل معه.
     * $freedSlots عناصر place_type/place_id/booking_date/start_time/end_time.
     * يرجع الصفوف التي عُرض عليها الوقت الآن لإشعار أصحابها.
     */
    public function processWaitlistOffers(array $freedSlots = [], int $limit = 100): array
    {
        $now = date('Y-m-d H:i:s');
        try {
            $this->db->query("UPDATE booking_waitlist SET status = 'expired',
                    offered_at = NULL, offer_expires_at = NULL
                WHERE status IN ('waiting', 'offered')
                  AND CONCAT(booking_date, ' ', start_time) <= :now");
            $this->db->bind(':now', $now);
            $this->db->execute();
            $this->db->query("UPDATE booking_waitlist SET status = 'expired',
                    offered_at = NULL, offer_expires_at = NULL
                WHERE status = 'offered'
                  AND (offer_expires_at IS NULL OR offer_expires_at <= :now)");
            $this->db->bind(':now', $now);
            $this->db->execute();

            $this->db->query("SELECT * FROM booking_waitlist
                WHERE status = 'waiting'
                  AND place_type IN ('lab', 'classroom')
                  AND CONCAT(booking_date, ' ', start_time) > :now
                ORDER BY queue_at ASC, id ASC LIMIT " . max(1, min(500, $limit)));
            $this->db->bind(':now', $now);
            $candidates = $this->db->resultSet() ?: [];
            if ($freedSlots !== []) {
                $slots = [];
                foreach ($freedSlots as $slot) {
                    $slots[] = (object)[
                        'place_type' => self::normalizePlaceType((string)($slot['place_type'] ?? '')),
                        'place_id' => (int)($slot['place_id'] ?? 0),
                        'booking_date' => substr((string)($slot['booking_date'] ?? ''), 0, 10),
                        'start_time' => (string)($slot['start_time'] ?? ''),
                        'end_time' => (string)($slot['end_time'] ?? ''),
                    ];
                }
                $candidates = array_values(array_filter($candidates, function ($row) use ($slots) {
                    foreach ($slots as $slot) {
                        if ($this->waitlistOverlaps($row, $slot)) {
                            return true;
                        }
                    }
                    return false;
                }));
            }

            $this->db->query("SELECT * FROM booking_waitlist
                WHERE status = 'offered' AND offer_expires_at > :now
                ORDER BY queue_at ASC, id ASC LIMIT 500");
            $this->db->bind(':now', $now);
            $blocked = $this->db->resultSet() ?: [];
            $offered = [];
            foreach ($candidates as $candidate) {
                $overlapsBlocked = false;
                foreach ($blocked as $block) {
                    if ((int)$block->id !== (int)$candidate->id
                        && $this->waitlistOverlaps($candidate, $block)) {
                        $overlapsBlocked = true;
                        break;
                    }
                }
                if ($overlapsBlocked) {
                    $blocked[] = $candidate;
                    continue;
                }
                $row = $this->offerWaitlistEntry((int)$candidate->id);
                if ($row) {
                    $offered[] = $row;
                    $blocked[] = $row;
                } else {
                    $blocked[] = $candidate;
                }
            }
            return $offered;
        } catch (Throwable $e) {
            error_log('[Booking::processWaitlistOffers] ' . $e->getMessage());
            return [];
        }
    }

    private function offerWaitlistEntry(int $id)
    {
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            $candidate = $this->getWaitlist($id);
            if (!$candidate || (string)$candidate->status !== 'waiting'
                || !self::isBookableType((string)$candidate->place_type)) {
                return null;
            }
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            if (!$this->lockPlace((string)$candidate->place_type, (int)$candidate->place_id)) {
                $this->db->query("UPDATE booking_waitlist SET status = 'expired'
                    WHERE id = :id AND status = 'waiting'");
                $this->db->bind(':id', $id);
                $this->db->execute();
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->commit();
                }
                return null;
            }
            $this->db->query('SELECT * FROM booking_waitlist WHERE id = :id LIMIT 1 FOR UPDATE');
            $this->db->bind(':id', $id);
            $row = $this->db->single();
            $startTs = $row ? $this->waitlistStartTimestamp($row) : null;
            if (!$row || (string)$row->status !== 'waiting'
                || $startTs === null || $startTs <= time()
                || $this->findConflict((string)$row->place_type, (int)$row->place_id,
                    substr((string)$row->booking_date, 0, 10),
                    (string)$row->start_time, (string)$row->end_time)
                || $this->offeredWaitlistConflict((string)$row->place_type,
                    (int)$row->place_id, substr((string)$row->booking_date, 0, 10),
                    (string)$row->start_time, (string)$row->end_time, $id)) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return null;
            }
            $expiresTs = min(time() + 2 * 3600, $startTs);
            $this->db->query("UPDATE booking_waitlist SET
                    status = 'offered', offer_cycle = offer_cycle + 1,
                    offered_at = :now, offer_expires_at = :expires
                WHERE id = :id AND status = 'waiting'");
            $this->db->bind(':now', date('Y-m-d H:i:s'));
            $this->db->bind(':expires', date('Y-m-d H:i:s', $expiresTs));
            $this->db->bind(':id', $id);
            $this->db->execute();
            if ($this->db->rowCount() <= 0) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return null;
            }
            $this->db->query('SELECT * FROM booking_waitlist WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            $offered = $this->db->single();
            if ($ownTx) {
                $this->db->commit();
            }
            if ($offered) {
                $offered->position = 1;
            }
            return $offered ?: null;
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            error_log('[Booking::offerWaitlistEntry] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * تأكيد الوقت المعروض بنقرة واحدة داخل معاملة تقفل المكان
     * وصف الانتظار وتعيد فحص التعارض والعرض والمهلة.
     */
    public function claimWaitlist(int $id, int $userId, $bookingStatus = 'confirmed'): array
    {
        $result = ['ok' => false, 'booking_id' => 0, 'entry' => null,
                   'conflict' => null, 'error' => ''];
        $candidate = $this->getWaitlist($id);
        if (!$candidate || (int)$candidate->user_id !== $userId) {
            $result['error'] = 'not_found';
            return $result;
        }
        if (!self::isBookableType((string)$candidate->place_type)) {
            $result['error'] = 'not_bookable';
            $result['entry'] = $candidate;
            return $result;
        }
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            if (!$this->lockPlace((string)$candidate->place_type, (int)$candidate->place_id)) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                $result['error'] = 'place_gone';
                return $result;
            }
            $this->db->query('SELECT * FROM booking_waitlist WHERE id = :id LIMIT 1 FOR UPDATE');
            $this->db->bind(':id', $id);
            $row = $this->db->single();
            $result['entry'] = $row ?: $candidate;
            $startTs = $row ? $this->waitlistStartTimestamp($row) : null;
            $expiresTs = $row && !empty($row->offer_expires_at)
                ? strtotime((string)$row->offer_expires_at) : false;
            if (!$row || (int)$row->user_id !== $userId
                || (string)$row->status !== 'offered'
                || $startTs === null || $startTs <= time()
                || $expiresTs === false || $expiresTs <= time()) {
                if ($row && (string)$row->status === 'offered'
                    && ($startTs === null || $startTs <= time()
                        || $expiresTs === false || $expiresTs <= time())) {
                    $this->db->query("UPDATE booking_waitlist SET status = 'expired',
                            offered_at = NULL, offer_expires_at = NULL
                        WHERE id = :id AND status = 'offered'");
                    $this->db->bind(':id', $id);
                    $this->db->execute();
                    if ($ownTx && $pdo->inTransaction()) {
                        $this->db->commit();
                    }
                } elseif ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                $result['error'] = 'expired';
                return $result;
            }
            $conflict = $this->findConflict((string)$row->place_type, (int)$row->place_id,
                substr((string)$row->booking_date, 0, 10),
                (string)$row->start_time, (string)$row->end_time);
            if ($conflict) {
                // حجز مباشر قديم أو متزامن أخذ الوقت: يعود الطلب
                // للانتظار بترتيبه الأصلي بدل فقدانه
                $this->db->query("UPDATE booking_waitlist SET status = 'waiting',
                        offered_at = NULL, offer_expires_at = NULL
                    WHERE id = :id AND status = 'offered'");
                $this->db->bind(':id', $id);
                $this->db->execute();
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->commit();
                }
                $result['conflict'] = $conflict;
                $result['error'] = 'conflict';
                return $result;
            }
            $bookingId = $this->insertOne([
                'place_type' => (string)$row->place_type,
                'place_id' => (int)$row->place_id,
                'place_name' => (string)$row->place_name,
                'campus' => (string)$row->campus,
                'building' => (string)$row->building,
                'title' => (string)$row->title,
                'purpose' => (string)$row->purpose,
                'booked_by_user_id' => (int)($row->booked_by_user_id ?? 0),
                'beneficiary_id' => (int)($row->beneficiary_id ?? 0),
                'booked_by_name' => (string)$row->booked_by_name,
                'created_by' => $userId,
                'booking_date' => substr((string)$row->booking_date, 0, 10),
                'start_time' => (string)$row->start_time,
                'end_time' => (string)$row->end_time,
                'status' => self::normalizeStatus(is_array($bookingStatus)
                    ? (string)($bookingStatus['status'] ?? 'confirmed')
                    : (string)$bookingStatus),
                'approval_reason' => is_array($bookingStatus) ? (string)($bookingStatus['approval_reason'] ?? '') : '',
                'approval_by' => is_array($bookingStatus) ? (int)($bookingStatus['approval_by'] ?? 0) : 0,
                'approval_by_name' => is_array($bookingStatus) ? (string)($bookingStatus['approval_by_name'] ?? '') : '',
                'approval_at' => is_array($bookingStatus) ? (string)($bookingStatus['approval_at'] ?? '') : '',
                'approval_requested_at' => is_array($bookingStatus)
                    ? (string)($bookingStatus['approval_requested_at'] ?? '')
                    : (self::normalizeStatus((string)$bookingStatus) === 'pending'
                        ? date('Y-m-d H:i:s') : ''),
                'approval_stage' => is_array($bookingStatus) ? (string)($bookingStatus['approval_stage'] ?? '') : '',
                'direct_manager_id' => is_array($bookingStatus) ? (int)($bookingStatus['direct_manager_id'] ?? 0) : 0,
                'direct_manager_name' => is_array($bookingStatus) ? (string)($bookingStatus['direct_manager_name'] ?? '') : '',
                'direct_approval_by' => is_array($bookingStatus) ? (int)($bookingStatus['direct_approval_by'] ?? 0) : 0,
                'direct_approval_by_name' => is_array($bookingStatus) ? (string)($bookingStatus['direct_approval_by_name'] ?? '') : '',
                'direct_approval_at' => is_array($bookingStatus) ? (string)($bookingStatus['direct_approval_at'] ?? '') : '',
                'direct_approval_reason' => is_array($bookingStatus) ? (string)($bookingStatus['direct_approval_reason'] ?? '') : '',
                'section_approval_required' => is_array($bookingStatus) ? (int)($bookingStatus['section_approval_required'] ?? 0) : 0,
                'recurrence_group' => '',
                'notes' => (string)($row->notes ?? ''),
            ]);
            $this->db->query("UPDATE booking_waitlist SET status = 'claimed',
                    claimed_booking_id = :booking_id
                WHERE id = :id AND status = 'offered'");
            $this->db->bind(':booking_id', $bookingId);
            $this->db->bind(':id', $id);
            $this->db->execute();
            if ($this->db->rowCount() <= 0) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                $result['error'] = 'expired';
                return $result;
            }
            if ($ownTx) {
                $this->db->commit();
            }
            $result['ok'] = true;
            $result['booking_id'] = $bookingId;
            $result['entry'] = $this->getWaitlist($id) ?: $row;
            return $result;
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            error_log('[Booking::claimWaitlist] ' . $e->getMessage());
            $result['error'] = 'save';
            return $result;
        }
    }

    /**
     * فترات الحجز المؤكدة لمكان واحد في تواريخ محددة، للتوفر فقط.
     * لا تُرجع أسماء الحاجزين أو عناوين الحجوزات؛ فالمحاضر مثلاً
     * يحتاج معرفة أن الوقت مشغول دون رؤية حجوزات غيره.
     */
    public function confirmedTimesForPlaceDates(
        string $placeType,
        int $placeId,
        array $dates,
        $excludeId = 0
    ): array {
        $dates = array_values(array_unique(array_filter(array_map('strval', $dates))));
        sort($dates);
        if ($placeId <= 0 || $dates === []) {
            return [];
        }
        // أقصى سلسلة 112 حجزاً (16 أسبوعاً × 7 أيام)
        $dates = array_slice($dates, 0, 112);
        $holders = [];
        foreach ($dates as $i => $date) {
            $holders[] = ':d' . $i;
        }
        $excludeIds = self::normalizeExcludeIds($excludeId);
        $excludeSql = '';
        if ($excludeIds !== []) {
            $excludeHolders = [];
            foreach ($excludeIds as $i => $id) {
                $excludeHolders[] = ':exclude_id_' . $i;
            }
            $excludeSql = ' AND id NOT IN (' . implode(',', $excludeHolders) . ')';
        }
        try {
            $waitlistHolders = [];
            foreach ($dates as $i => $date) {
                $waitlistHolders[] = ':wd' . $i;
            }
            // الوقت المعروض على أول منتظر محجوز له حتى انتهاء مهلته،
            // فيظهر مشغولاً في التوفر دون كشف صاحب العرض
            $this->db->query("SELECT booking_date, start_time, end_time FROM (
                    SELECT booking_date, start_time, end_time
                    FROM bookings
                    WHERE place_type = :pt AND place_id = :pid
                      AND status IN ('pending', 'confirmed')" . $excludeSql . "
                      AND booking_date IN (" . implode(',', $holders) . ")
                    UNION ALL
                    SELECT booking_date, start_time, end_time
                    FROM booking_waitlist
                    WHERE place_type = :wpt AND place_id = :wpid
                      AND status = 'offered' AND offer_expires_at > :now
                      AND booking_date IN (" . implode(',', $waitlistHolders) . ")
                ) busy
                ORDER BY booking_date ASC, start_time ASC, end_time ASC LIMIT 5000");
            $this->db->bind(':pt', self::normalizePlaceType($placeType));
            $this->db->bind(':pid', $placeId);
            $this->db->bind(':wpt', self::normalizePlaceType($placeType));
            $this->db->bind(':wpid', $placeId);
            $this->db->bind(':now', date('Y-m-d H:i:s'));
            foreach ($excludeIds as $i => $id) {
                $this->db->bind(':exclude_id_' . $i, $id);
            }
            foreach ($dates as $i => $date) {
                $this->db->bind(':d' . $i, $date);
                $this->db->bind(':wd' . $i, $date);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Booking::confirmedTimesForPlaceDates] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * أماكن محجوزة بوقت معين دفعة وحدة (للبدائل بدون استعلام لكل مكان):
     * ['lab:1' => true, ...] للحجوزات المؤكدة المتداخلة.
     */
    public function busyPlaceKeys(string $date, string $startTime, string $endTime, int $excludeId = 0): array
    {
        try {
            $this->db->query("SELECT DISTINCT place_type, place_id FROM bookings
                WHERE booking_date = :d AND status IN ('pending', 'confirmed')
                  AND start_time < :end_time AND end_time > :start_time
                  AND id <> :exclude_id");
            $this->db->bind(':d', $date);
            $this->db->bind(':end_time', $endTime);
            $this->db->bind(':start_time', $startTime);
            $this->db->bind(':exclude_id', $excludeId);
            $out = [];
            foreach ($this->db->resultSet() ?: [] as $row) {
                $out[(string)$row->place_type . ':' . (int)$row->place_id] = true;
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[Booking::busyPlaceKeys] ' . $e->getMessage());
            return [];
        }
    }

    /** حجوزات مؤكدة لأماكن بيومين (لحساب أقرب وقت فاضي للبدائل) */
    public function confirmedOnDates(array $dates): array
    {
        $dates = array_values(array_unique(array_filter(array_map('strval', $dates))));
        if ($dates === []) {
            return [];
        }
        $holders = [];
        foreach ($dates as $i => $date) {
            $holders[] = ':d' . $i;
        }
        try {
            $this->db->query("SELECT place_type, place_id, booking_date, start_time, end_time
                FROM bookings
                WHERE status IN ('pending', 'confirmed') AND booking_date IN (" . implode(',', $holders) . ")
                ORDER BY booking_date ASC, start_time ASC LIMIT 2000");
            foreach ($dates as $i => $date) {
                $this->db->bind(':d' . $i, $date);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Booking::confirmedOnDates] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * نقل حجز لمكان/وقت ثاني بضغطة وحدة، بأمان من التعارض:
     * قفل صف الحجز نفسه ثم صف المكان الجديد، والتحقق إن الحجز لسه
     * مؤكد وبنفس مكانه ووقته اللي انعرضت البدائل على أساسه
     * ($expected)، وبعدها فحص التعارض والتحديث — كلها بمعاملة وحدة.
     * نقلين بنفس اللحظة: الثاني ينتظر القفل ثم يلقى الحجز تغيّر فيوقف.
     */
    public function moveBooking(int $id, array $data, array $expected): array
    {
        if (!self::isBookableType((string)($data['place_type'] ?? ''))) {
            return ['ok' => false, 'conflict' => null, 'error' => true,
                    'not_bookable' => true];
        }
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            if ($ownTx) {
                $this->db->beginTransaction();
            }
            // قفل المكان أول مثل create/update، بعدها صف الحجز:
            // ترتيب ثابت يمنع deadlock مع تعديل بنفس اللحظة
            if (!$this->lockPlace((string)$data['place_type'], (int)$data['place_id'])) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false, 'conflict' => null, 'error' => true, 'place_gone' => true];
            }
            $this->db->query('SELECT * FROM bookings WHERE id = :id LIMIT 1 FOR UPDATE');
            $this->db->bind(':id', $id);
            $current = $this->db->single();
            $stale = !$current
                || !in_array((string)$current->status, self::HOLDING_STATUSES, true)
                || (string)$current->place_type !== (string)($expected['place_type'] ?? '')
                || (int)$current->place_id !== (int)($expected['place_id'] ?? 0)
                || (string)$current->booking_date !== (string)($expected['booking_date'] ?? '')
                || substr((string)$current->start_time, 0, 5) !== substr((string)($expected['start_time'] ?? ''), 0, 5)
                || substr((string)$current->end_time, 0, 5) !== substr((string)($expected['end_time'] ?? ''), 0, 5);
            if ($stale) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false, 'conflict' => null, 'stale' => true];
            }
            $conflict = $this->findConflict(
                (string)$data['place_type'],
                (int)$data['place_id'],
                (string)$data['booking_date'],
                (string)$data['start_time'],
                (string)$data['end_time'],
                $id
            );
            if ($conflict) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false, 'conflict' => $conflict];
            }
            if ($this->offeredWaitlistConflict(
                (string)$data['place_type'], (int)$data['place_id'],
                (string)$data['booking_date'], (string)$data['start_time'],
                (string)$data['end_time'])) {
                if ($ownTx && $pdo->inTransaction()) {
                    $this->db->rollBack();
                }
                return ['ok' => false, 'conflict' => null,
                        'waitlist_reserved' => true];
            }
            $this->db->query("UPDATE bookings SET
                place_type = :place_type, place_id = :place_id, place_name = :place_name,
                campus = :campus, building = :building,
                booking_date = :booking_date, start_time = :start_time, end_time = :end_time,
                status = :status, approval_reason = :approval_reason,
                approval_by = :approval_by, approval_by_name = :approval_by_name,
                approval_at = :approval_at,
                approval_requested_at = :approval_requested_at,
                approval_stage = :approval_stage,
                direct_manager_id = :direct_manager_id,
                direct_manager_name = :direct_manager_name,
                direct_approval_by = :direct_approval_by,
                direct_approval_by_name = :direct_approval_by_name,
                direct_approval_at = :direct_approval_at,
                direct_approval_reason = :direct_approval_reason,
                section_approval_required = :section_approval_required
                WHERE id = :id AND status IN ('pending', 'confirmed')");
            $this->db->bind(':place_type', self::normalizePlaceType((string)$data['place_type']));
            $this->db->bind(':place_id', (int)$data['place_id']);
            $this->db->bind(':place_name', mb_substr(trim((string)($data['place_name'] ?? '')), 0, 190));
            $this->db->bind(':campus', mb_substr(trim((string)($data['campus'] ?? '')), 0, 190));
            $this->db->bind(':building', mb_substr(trim((string)($data['building'] ?? '')), 0, 190));
            $this->db->bind(':booking_date', (string)$data['booking_date']);
            $this->db->bind(':start_time', (string)$data['start_time']);
            $this->db->bind(':end_time', (string)$data['end_time']);
            $moveStatus = self::normalizeStatus((string)($data['status'] ?? $current->status));
            if (!in_array($moveStatus, self::HOLDING_STATUSES, true)) {
                $moveStatus = (string)$current->status;
            }
            $this->db->bind(':status', $moveStatus);
            $this->db->bind(':approval_reason',
                mb_substr(trim((string)($data['approval_reason'] ?? $current->approval_reason ?? '')), 0, 500));
            $approvalBy = (int)($data['approval_by'] ?? $current->approval_by ?? 0);
            $this->db->bind(':approval_by', $approvalBy > 0 ? $approvalBy : null);
            $this->db->bind(':approval_by_name',
                mb_substr(trim((string)($data['approval_by_name'] ?? $current->approval_by_name ?? '')), 0, 190));
            $approvalAt = trim((string)($data['approval_at'] ?? $current->approval_at ?? ''));
            $this->db->bind(':approval_at',
                $approvalAt !== '' && strtotime($approvalAt) !== false
                    ? date('Y-m-d H:i:s', strtotime($approvalAt)) : null);
            $requestedAt = trim((string)($data['approval_requested_at'] ?? $current->approval_requested_at ?? ''));
            $this->db->bind(':approval_requested_at',
                $requestedAt !== '' && strtotime($requestedAt) !== false
                    ? date('Y-m-d H:i:s', strtotime($requestedAt)) : null);
            $this->db->bind(':approval_stage', self::normalizeApprovalStage(
                $data['approval_stage'] ?? $current->approval_stage ?? '', $moveStatus));
            $directManagerId = (int)($data['direct_manager_id'] ?? $current->direct_manager_id ?? 0);
            $this->db->bind(':direct_manager_id', $directManagerId > 0 ? $directManagerId : null);
            $this->db->bind(':direct_manager_name', mb_substr(trim((string)($data['direct_manager_name'] ?? $current->direct_manager_name ?? '')), 0, 190));
            $directApprovalBy = (int)($data['direct_approval_by'] ?? $current->direct_approval_by ?? 0);
            $this->db->bind(':direct_approval_by', $directApprovalBy > 0 ? $directApprovalBy : null);
            $this->db->bind(':direct_approval_by_name', mb_substr(trim((string)($data['direct_approval_by_name'] ?? $current->direct_approval_by_name ?? '')), 0, 190));
            $directApprovalAt = trim((string)($data['direct_approval_at'] ?? $current->direct_approval_at ?? ''));
            $this->db->bind(':direct_approval_at', $directApprovalAt !== '' && strtotime($directApprovalAt) !== false
                ? date('Y-m-d H:i:s', strtotime($directApprovalAt)) : null);
            $this->db->bind(':direct_approval_reason', mb_substr(trim((string)($data['direct_approval_reason'] ?? $current->direct_approval_reason ?? '')), 0, 500));
            $this->db->bind(':section_approval_required', !empty($data['section_approval_required'] ?? $current->section_approval_required) ? 1 : 0);
            $this->db->bind(':id', $id);
            $this->db->execute();
            $moved = $this->db->rowCount() > 0;
            if ($ownTx) {
                if ($moved) {
                    $this->db->commit();
                } else {
                    $this->db->rollBack();
                }
            }
            return $moved
                ? ['ok' => true, 'conflict' => null]
                : ['ok' => false, 'conflict' => null, 'stale' => true];
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try {
                    $this->db->rollBack();
                } catch (Throwable $ignored) {
                }
            }
            error_log('[Booking::moveBooking] ' . $e->getMessage());
            return ['ok' => false, 'conflict' => null, 'error' => true];
        }
    }
}
