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
 */
class BookingMaintenance
{
    private $db;
    private static bool $schemaChecked = false;
    private static ?array $ticketSchema = null;
    private static bool $dueProcessed = false;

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
        $schema = ['places' => false, 'lab_id' => false, 'classroom_id' => false, 'classrooms' => false];
        try {
            $this->db->query("SHOW TABLES LIKE 'ticket_places'");
            $schema['places'] = (bool)$this->db->single();
            $this->db->query("SHOW TABLES LIKE 'classrooms'");
            $schema['classrooms'] = (bool)$this->db->single();
            $this->db->query("SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tickets'
                                AND COLUMN_NAME IN ('lab_id', 'classroom_id')");
            foreach ($this->db->resultSet() ?: [] as $row) {
                $schema[(string)$row->COLUMN_NAME] = true;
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
     * أماكن البلاغات المفتوحة اللي لسه ما خلصت (pending) كنص SQL فرعي:
     * (place_type, place_id, ticket_id). نوع القاعة/المكتب الفعلي من
     * صف المكان نفسه، والمستودع يطلع برا (ما ينحجز). البلاغ القديم
     * بلا صفوف ربط يمشي بعمودي lab_id/classroom_id.
     */
    private function openPlacesSql(): ?string
    {
        $schema = $this->ticketSchema();
        $open = $this->openSql('t');
        $parts = [];
        if ($schema['places']) {
            $familyType = $schema['classrooms']
                ? "CASE WHEN LOWER(TRIM(tp.place_type)) IN ('lab', 'labs') THEN 'lab'"
                  . " ELSE COALESCE(NULLIF(LOWER(TRIM(c.place_type)), ''),"
                  . " LOWER(TRIM(tp.place_type))) END"
                : "CASE WHEN LOWER(TRIM(tp.place_type)) IN ('lab', 'labs') THEN 'lab'"
                  . " ELSE LOWER(TRIM(tp.place_type)) END";
            $join = $schema['classrooms']
                ? "LEFT JOIN classrooms c ON LOWER(TRIM(tp.place_type)) NOT IN ('lab', 'labs')"
                  . " AND c.id = tp.place_id"
                : '';
            $parts[] = "SELECT {$familyType} AS place_type, tp.place_id AS place_id, t.id AS ticket_id
                        FROM tickets t
                        JOIN ticket_places tp ON tp.ticket_id = t.id
                          AND LOWER(TRIM(COALESCE(tp.status, 'pending'))) <> 'done'
                        {$join}
                        WHERE {$open}";
        }
        $noPlaces = $schema['places']
            ? " AND NOT EXISTS (SELECT 1 FROM ticket_places tp0 WHERE tp0.ticket_id = t.id)"
            : '';
        if ($schema['lab_id']) {
            $parts[] = "SELECT 'lab' AS place_type, t.lab_id AS place_id, t.id AS ticket_id
                        FROM tickets t
                        WHERE {$open} AND COALESCE(t.lab_id, 0) > 0{$noPlaces}";
        }
        if ($schema['classroom_id']) {
            $typeExpr = $schema['classrooms']
                ? "COALESCE(NULLIF(LOWER(TRIM(c.place_type)), ''), 'classroom')"
                : "'classroom'";
            $join = $schema['classrooms']
                ? 'LEFT JOIN classrooms c ON c.id = t.classroom_id' : '';
            $parts[] = "SELECT {$typeExpr} AS place_type, t.classroom_id AS place_id, t.id AS ticket_id
                        FROM tickets t {$join}
                        WHERE {$open} AND COALESCE(t.classroom_id, 0) > 0{$noPlaces}";
        }
        if ($parts === []) {
            return null;
        }
        return '(' . implode(' UNION ALL ', $parts) . ')';
    }

    /** عدد البلاغات المفتوحة لكل مكان: ['lab:1' => 2, ...] */
    public function openTicketCounts(): array
    {
        $sub = $this->openPlacesSql();
        if ($sub === null) {
            return [];
        }
        try {
            $this->db->query("SELECT place_type, place_id, COUNT(DISTINCT ticket_id) AS cnt
                              FROM {$sub} x
                              WHERE place_type IN ('lab', 'classroom', 'office') AND place_id > 0
                              GROUP BY place_type, place_id");
            $out = [];
            foreach ($this->db->resultSet() ?: [] as $row) {
                $out[(string)$row->place_type . ':' . (int)$row->place_id] = (int)$row->cnt;
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::openTicketCounts] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * الحجوزات المتأثرة بصيانة من قائمة معرّفات:
     * [booking_id => ['tickets' => [ids], 'count' => n]]
     * مؤكد ولسه ما خلص وقته، ومكانه عليه بلاغ مفتوح ما خلص.
     */
    public function affectedForBookings(array $bookingIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $bookingIds), fn($v) => $v > 0)));
        $sub = $this->openPlacesSql();
        if ($ids === [] || $sub === null) {
            return [];
        }
        $holders = [];
        foreach ($ids as $i => $id) {
            $holders[] = ':bid' . $i;
        }
        try {
            $this->db->query("SELECT b.id AS booking_id, x.ticket_id
                              FROM bookings b
                              JOIN {$sub} x ON x.place_type = b.place_type AND x.place_id = b.place_id
                              WHERE b.id IN (" . implode(',', $holders) . ")
                                AND b.status = 'confirmed'
                                AND CONCAT(b.booking_date, ' ', b.end_time) > NOW()
                              GROUP BY b.id, x.ticket_id
                              ORDER BY b.booking_date ASC, b.start_time ASC");
            foreach ($ids as $i => $id) {
                $this->db->bind(':bid' . $i, $id);
            }
            $out = [];
            foreach ($this->db->resultSet() ?: [] as $row) {
                $bid = (int)$row->booking_id;
                $out[$bid]['tickets'][] = (int)$row->ticket_id;
                $out[$bid]['count'] = count($out[$bid]['tickets']);
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::affectedForBookings] ' . $e->getMessage());
            return [];
        }
    }

    /** حجوزاتي المتأثرة (للجرس): صف لكل حجز مع عدد البلاغات */
    public function affectedForUser(int $userId, int $limit = 10): array
    {
        $sub = $this->openPlacesSql();
        if ($userId <= 0 || $sub === null) {
            return [];
        }
        try {
            $this->db->query("SELECT b.*, COUNT(DISTINCT x.ticket_id) AS ticket_count,
                                     MIN(x.ticket_id) AS first_ticket_id
                              FROM bookings b
                              JOIN {$sub} x ON x.place_type = b.place_type AND x.place_id = b.place_id
                              WHERE b.status = 'confirmed'
                                AND CONCAT(b.booking_date, ' ', b.end_time) > NOW()
                                AND (b.booked_by_user_id = :uid OR b.created_by = :uid2)
                              GROUP BY b.id
                              ORDER BY b.booking_date ASC, b.start_time ASC
                              LIMIT " . max(1, min(25, $limit)));
            $this->db->bind(':uid', $userId);
            $this->db->bind(':uid2', $userId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::affectedForUser] ' . $e->getMessage());
            return [];
        }
    }

    /** إشعارات إلغاء/نقل/تعديل وصلتني من غيري (آخر ٣٠ يوم) للجرس */
    public function noticesForUser(int $userId, int $limit = 10, bool $retry = true): array
    {
        if ($userId <= 0) {
            return [];
        }
        // الجرس يمر بكل صفحة: فرصة لإعادة محاولة بريد مستحق
        // (مرة وحدة بالطلب وبحد صغير، والقفل يمنع التكرار)
        $this->processDueEmails(5);
        try {
            $this->db->query("SELECT a.id AS alert_id, a.kind, a.created_at AS alert_at, b.*
                              FROM booking_maintenance_alerts a
                              JOIN bookings b ON b.id = a.booking_id
                              WHERE a.owner_user_id = :uid AND a.status = 'active'
                                AND a.kind IN ('cancelled', 'moved', 'updated')
                                AND a.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                              ORDER BY a.created_at DESC
                              LIMIT " . max(1, min(25, $limit)));
            $this->db->bind(':uid', $userId);
            return $this->db->resultSet() ?: [];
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
                . ($schema['classroom_id'] ? ', classroom_id' : ', NULL AS classroom_id');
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
            // مكان خلص (done) أو انشال: تنبيهاته تسكّر
            $this->resolveStaleTicketAlerts($ticketId, $places);
            if ($places === []) {
                return;
            }
            $bookings = $this->affectedBookingsForPlaces($places);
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
            $this->processDueEmails(20, $freshIds);
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::syncBookings] ' . $e->getMessage());
        }
    }

    /** أماكن البلاغ اللي لسه تحت الصيانة، بأنواعها القابلة للحجز بس */
    private function pendingPlaces($ticket): array
    {
        $schema = $this->ticketSchema();
        $places = [];
        if ($schema['places']) {
            try {
                $this->db->query("SELECT place_type, place_id, status FROM ticket_places
                                  WHERE ticket_id = :tid");
                $this->db->bind(':tid', (int)$ticket->id);
                $rows = $this->db->resultSet() ?: [];
                foreach ($rows as $row) {
                    if (mb_strtolower(trim((string)($row->status ?? 'pending'))) === 'done') {
                        continue;
                    }
                    $type = $this->actualPlaceType((string)$row->place_type, (int)$row->place_id);
                    if ($type !== null) {
                        $places[$type . ':' . (int)$row->place_id] = ['type' => $type, 'id' => (int)$row->place_id];
                    }
                }
                if ($rows !== []) {
                    return array_values($places);
                }
            } catch (Throwable $e) {
            }
        }
        if ((int)($ticket->lab_id ?? 0) > 0) {
            $places['lab:' . (int)$ticket->lab_id] = ['type' => 'lab', 'id' => (int)$ticket->lab_id];
        }
        if ((int)($ticket->classroom_id ?? 0) > 0) {
            $type = $this->actualPlaceType('classroom', (int)$ticket->classroom_id);
            if ($type !== null) {
                $places[$type . ':' . (int)$ticket->classroom_id] = ['type' => $type, 'id' => (int)$ticket->classroom_id];
            }
        }
        return array_values($places);
    }

    /** النوع الفعلي القابل للحجز، أو null للمستودع/المجهول */
    private function actualPlaceType(string $type, int $placeId): ?string
    {
        $type = mb_strtolower(trim($type));
        if (in_array($type, ['lab', 'labs'], true)) {
            return 'lab';
        }
        if (!in_array($type, ['classroom', 'classrooms', 'room', 'office', 'offices',
            'warehouse', 'warehouses', 'warehouses_offices', 'warehouse_office'], true)) {
            return null;
        }
        if ($this->ticketSchema()['classrooms']) {
            try {
                $this->db->query('SELECT place_type FROM classrooms WHERE id = :id LIMIT 1');
                $this->db->bind(':id', $placeId);
                $row = $this->db->single();
                $actual = mb_strtolower(trim((string)($row->place_type ?? '')));
                if (in_array($actual, ['classroom', 'office'], true)) {
                    return $actual;
                }
                if ($actual === 'warehouse') {
                    return null;
                }
            } catch (Throwable $e) {
            }
        }
        return $type === 'office' || $type === 'offices' ? 'office' : 'classroom';
    }

    private function affectedBookingsForPlaces(array $places): array
    {
        $conds = [];
        $binds = [];
        foreach ($places as $i => $place) {
            $conds[] = "(place_type = :pt{$i} AND place_id = :pid{$i})";
            $binds[':pt' . $i] = $place['type'];
            $binds[':pid' . $i] = $place['id'];
        }
        try {
            $this->db->query("SELECT * FROM bookings
                              WHERE status = 'confirmed'
                                AND CONCAT(booking_date, ' ', end_time) > NOW()
                                AND (" . implode(' OR ', $conds) . ")
                              ORDER BY booking_date ASC, start_time ASC
                              LIMIT 200");
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::affectedBookings] ' . $e->getMessage());
            return [];
        }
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

    private function resolveStaleTicketAlerts(int $ticketId, array $places): void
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

    /** تسكير تنبيهات صيانة حجز انلغى أو انشال */
    public function resolveBookingAlerts(int $bookingId): void
    {
        $this->resolveWhere("booking_id = :bid AND kind = 'maintenance'",
            [':bid' => $bookingId]);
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
        if (!in_array($kind, ['cancelled', 'moved', 'updated'], true) || !$booking) {
            return 0;
        }
        try {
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
                || (string)$booking->status !== 'confirmed'
                || (string)$booking->place_type !== (string)$alert->place_type
                || (int)$booking->place_id !== (int)$alert->place_id
                || strtotime((string)$booking->booking_date . ' ' . (string)$booking->end_time) <= time()) {
                // البلاغ انقفل/خلص مكانه أو الحجز انلغى/اننقل/خلص وقته
                $this->resolveWhere('id = :id', [':id' => (int)$alert->id]);
                return null;
            }
            $snapshot = json_decode($this->bookingSnapshot($booking, $kind, (int)$alert->ticket_id), true);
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
                : $recipientKey . '|' . $item['kind'] . '|' . (int)$alert->id;
            $groups[$groupKey]['kind'] = $item['kind'];
            $groups[$groupKey]['ticket_id'] = $item['ticket_id'];
            $groups[$groupKey]['contact'] = $item['contact'];
            $groups[$groupKey]['items'][] = $item;
        }
        $link = function_exists('absoluteUrl')
            ? absoluteUrl('bookings/index', ['mine' => 1])
            : (function_exists('url') ? url('bookings/index', ['mine' => 1]) : '');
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
            }
            $intro = match ($kind) {
                'cancelled' => 'انلغى حجزك اللي تحت، فالمكان صار متاح لغيرك بنفس الوقت.',
                'moved' => 'اننقل حجزك لمكان/وقت ثاني، وهذي تفاصيله الجديدة:',
                'updated' => 'انعدّل حجزك اللي تحت، وهذي تفاصيله بعد التعديل:',
                default => 'انفتح بلاغ صيانة' . ($group['ticket_id'] > 0 ? ' رقم #' . $group['ticket_id'] : '')
                    . ' على مكان حجزك، فممكن ما يكون جاهز بوقت حجزك. '
                    . 'افتح حجوزاتك وبتلقى بدائل بنفس الوقت تقدر تنقل حجزك لها بضغطة وحدة، أو تلغي الحجز.',
            };
            $subject = match ($kind) {
                'cancelled' => 'انلغى حجزك — رَفد',
                'moved' => 'اننقل حجزك — رَفد',
                'updated' => 'تعديل على حجزك — رَفد',
                default => 'تنبيه صيانة على مكان حجزك — رَفد',
            };
            $name = $contact['name'] !== ''
                ? 'حياك ' . htmlspecialchars($contact['name'], ENT_QUOTES, 'UTF-8') . '،' : 'حياك،';
            $html = "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;line-height:1.8;'>"
                . '<p>' . $name . '</p><p>' . htmlspecialchars($intro, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<ul>' . $lines . '</ul>'
                . ($link !== '' ? "<p><a href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8')
                    . "'>افتح حجوزاتي وشوف البدائل</a></p>" : '')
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
