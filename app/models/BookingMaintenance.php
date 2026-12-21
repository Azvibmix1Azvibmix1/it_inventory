<?php

/**
 * تنبيه صيانة الحجوزات: إذا انفتح بلاغ على مكان محجوز (قاعة/معمل/مكتب)
 * وحجزه جاي أو شغال الحين، صاحب الحجز يوصله تنبيه بالجرس (محسوب من
 * الحالة مثل بقية تنبيهات الجرس) وبريد إذا SMTP مهيأ، وزر واتساب
 * للطاقم من صفحة الحجوزات. الإيميل ما يتكرر لنفس البلاغ والحجز:
 * مفتاح فريد dedupe_key بجدول booking_maintenance_alerts.
 * ما نرسل عنوان البلاغ ولا وصفه ولا تعليقاته الداخلية بأي تنبيه —
 * بس المكان ووقت الحجز ورقم البلاغ ورابط الحجوزات.
 */
class BookingMaintenance
{
    private $db;
    private static bool $schemaChecked = false;
    private static ?array $ticketSchema = null;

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
        if (!$force && session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_booking_maint_schema_checked'] ?? 0)) < 3600) {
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
                `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                `email_sent_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_bm_dedupe` (`dedupe_key`),
                KEY `idx_bm_owner` (`owner_user_id`, `status`),
                KEY `idx_bm_booking` (`booking_id`, `status`),
                KEY `idx_bm_ticket` (`ticket_id`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_booking_maint_schema_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::ensureTables] ' . $e->getMessage());
        }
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

    /** إشعارات إلغاء/نقل وصلتني من غيري (آخر ٣٠ يوم) للجرس */
    public function noticesForUser(int $userId, int $limit = 10, bool $retry = true): array
    {
        if ($userId <= 0) {
            return [];
        }
        try {
            $this->db->query("SELECT a.id AS alert_id, a.kind, a.created_at AS alert_at, b.*
                              FROM booking_maintenance_alerts a
                              JOIN bookings b ON b.id = a.booking_id
                              WHERE a.owner_user_id = :uid AND a.status = 'active'
                                AND a.kind IN ('cancelled', 'moved')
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
     * أصحاب الحجوزات المتأثرة (بريد مرة وحدة لكل بلاغ وحجز)،
     * وانقفل البلاغ أو خلص مكان يسكّر تنبيهاته. ما يوقف إنشاء
     * البلاغ أبداً لو فشل التنبيه.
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
            $fresh = [];
            foreach ($bookings as $booking) {
                foreach ($this->recipients($booking) as $recipient) {
                    $key = 'maint:' . $ticketId . ':' . (int)$booking->id . ':'
                        . ($recipient['user_id'] > 0 ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id']);
                    if ($this->claimAlert($key, 'maintenance', $ticketId, $booking, $recipient)) {
                        $fresh[] = ['booking' => $booking, 'recipient' => $recipient, 'key' => $key];
                    }
                }
            }
            if ($fresh !== []) {
                $this->emailFresh($fresh, 'maintenance', $ticketId);
            }
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::syncTicket] ' . $e->getMessage());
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

    /**
     * حجز صف تنبيه جديد أو إعادة تفعيل مسكّر. يرجع true بس لو هذا
     * أول تنبيه نشط لهالمفتاح (فالإيميل ما يتكرر)، وfalse لو موجود.
     */
    private function claimAlert(string $key, string $kind, int $ticketId, $booking, array $recipient, bool $retry = true): bool
    {
        try {
            $this->db->query('SELECT id, status FROM booking_maintenance_alerts
                              WHERE dedupe_key = :k LIMIT 1');
            $this->db->bind(':k', $key);
            $existing = $this->db->single();
            if ($existing) {
                if ((string)$existing->status === 'active') {
                    return false;
                }
                $this->db->query("UPDATE booking_maintenance_alerts
                                  SET status = 'active', email_sent_at = NULL,
                                      place_type = :pt, place_id = :pid
                                  WHERE id = :id AND status <> 'active'");
                $this->db->bind(':pt', (string)$booking->place_type);
                $this->db->bind(':pid', (int)$booking->place_id);
                $this->db->bind(':id', (int)$existing->id);
                $this->db->execute();
                return $this->db->rowCount() > 0;
            }
            $this->db->query("INSERT IGNORE INTO booking_maintenance_alerts
                (dedupe_key, kind, ticket_id, booking_id, place_type, place_id,
                 owner_user_id, beneficiary_id, status)
                VALUES (:k, :kind, :tid, :bid, :pt, :pid, :uid, :ben, 'active')");
            $this->db->bind(':k', $key);
            $this->db->bind(':kind', $kind);
            $this->db->bind(':tid', $ticketId);
            $this->db->bind(':bid', (int)$booking->id);
            $this->db->bind(':pt', (string)$booking->place_type);
            $this->db->bind(':pid', (int)$booking->place_id);
            $this->db->bind(':uid', $recipient['user_id'] > 0 ? $recipient['user_id'] : null);
            $this->db->bind(':ben', $recipient['beneficiary_id'] > 0 ? $recipient['beneficiary_id'] : null);
            $this->db->execute();
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            if ($retry) {
                $this->ensureTables(true);
                return $this->claimAlert($key, $kind, $ticketId, $booking, $recipient, false);
            }
            error_log('[BookingMaintenance::claimAlert] ' . $e->getMessage());
            return false;
        }
    }

    public function resolveTicketAlerts(int $ticketId): void
    {
        try {
            $this->db->query("UPDATE booking_maintenance_alerts SET status = 'resolved'
                              WHERE ticket_id = :tid AND kind = 'maintenance' AND status = 'active'");
            $this->db->bind(':tid', $ticketId);
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    private function resolveStaleTicketAlerts(int $ticketId, array $places): void
    {
        try {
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
            $this->db->query("UPDATE booking_maintenance_alerts SET status = 'resolved'
                              WHERE ticket_id = :tid AND kind = 'maintenance' AND status = 'active'
                                AND NOT (" . implode(' OR ', $conds) . ')');
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    /** تسكير تنبيهات صيانة حجز اننقل أو انلغى */
    public function resolveBookingAlerts(int $bookingId): void
    {
        try {
            $this->db->query("UPDATE booking_maintenance_alerts SET status = 'resolved'
                              WHERE booking_id = :bid AND kind = 'maintenance' AND status = 'active'");
            $this->db->bind(':bid', $bookingId);
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    /**
     * إشعار صاحب الحجز إن غيره لغاه أو نقله: جرس + بريد، مرة وحدة
     * لكل حدث. الفاعل نفسه ما يوصله إشعار عن شغله.
     */
    public function notifyBookingChange($booking, string $kind, int $actorUserId): void
    {
        if (!in_array($kind, ['cancelled', 'moved'], true) || !$booking) {
            return;
        }
        try {
            $eventKey = $kind === 'cancelled'
                ? 'cancelled'
                : 'moved:' . (string)$booking->place_type . ':' . (int)$booking->place_id
                    . ':' . (string)$booking->booking_date
                    . ':' . substr((string)$booking->start_time, 0, 5);
            $fresh = [];
            foreach ($this->recipients($booking) as $recipient) {
                if ($recipient['user_id'] > 0 && $recipient['user_id'] === $actorUserId) {
                    continue;
                }
                $key = $eventKey . ':' . (int)$booking->id . ':'
                    . ($recipient['user_id'] > 0 ? 'u' . $recipient['user_id'] : 'b' . $recipient['beneficiary_id']);
                if ($this->claimAlert($key, $kind, 0, $booking, $recipient)) {
                    $fresh[] = ['booking' => $booking, 'recipient' => $recipient, 'key' => $key];
                }
            }
            if ($fresh !== []) {
                $this->emailFresh($fresh, $kind, 0);
            }
        } catch (Throwable $e) {
            error_log('[BookingMaintenance::notifyBookingChange] ' . $e->getMessage());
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

    /**
     * بريد واحد لكل مستلم يجمع حجوزاته المتأثرة، وينعلم email_sent_at
     * بس بعد نجاح الإرسال. فشل البريد ما يلغي تنبيه الجرس.
     */
    private function emailFresh(array $fresh, string $kind, int $ticketId): void
    {
        if (!$this->smtpConfigured()) {
            return;
        }
        $byRecipient = [];
        foreach ($fresh as $item) {
            $r = $item['recipient'];
            $id = $r['user_id'] > 0 ? 'u' . $r['user_id'] : 'b' . $r['beneficiary_id'];
            $byRecipient[$id]['recipient'] = $r;
            $byRecipient[$id]['items'][] = $item;
        }
        $link = function_exists('absoluteUrl')
            ? absoluteUrl('bookings/index', ['mine' => 1])
            : (function_exists('url') ? url('bookings/index', ['mine' => 1]) : '');
        foreach ($byRecipient as $group) {
            $contact = $this->recipientContact($group['recipient']);
            if ($contact['email'] === '' || !filter_var($contact['email'], FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $lines = '';
            foreach ($group['items'] as $item) {
                $b = $item['booking'];
                $place = trim(implode(' - ', array_filter([
                    trim((string)($b->campus ?? '')),
                    trim((string)($b->building ?? '')),
                    trim((string)($b->place_name ?? '')),
                ], fn($v) => $v !== '')));
                $lines .= '<li><strong>' . htmlspecialchars((string)$b->title, ENT_QUOTES, 'UTF-8')
                    . '</strong> — ' . htmlspecialchars($place, ENT_QUOTES, 'UTF-8')
                    . ' — <span dir="ltr">' . htmlspecialchars((string)$b->booking_date, ENT_QUOTES, 'UTF-8')
                    . ' ' . htmlspecialchars(substr((string)$b->start_time, 0, 5), ENT_QUOTES, 'UTF-8')
                    . '–' . htmlspecialchars(substr((string)$b->end_time, 0, 5), ENT_QUOTES, 'UTF-8')
                    . '</span></li>';
            }
            $intro = match ($kind) {
                'cancelled' => 'انلغى حجزك اللي تحت، فالمكان صار متاح لغيرك بنفس الوقت.',
                'moved' => 'اننقل حجزك لمكان/وقت ثاني، وهذي تفاصيله الجديدة:',
                default => 'انفتح بلاغ صيانة' . ($ticketId > 0 ? ' رقم #' . $ticketId : '')
                    . ' على مكان حجزك، فممكن ما يكون جاهز بوقت حجزك. '
                    . 'افتح حجوزاتك وبتلقى بدائل بنفس الوقت تقدر تنقل حجزك لها بضغطة وحدة، أو تلغي الحجز.',
            };
            $subject = match ($kind) {
                'cancelled' => 'انلغى حجزك — رَفد',
                'moved' => 'اننقل حجزك — رَفد',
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
            if (!$ok) {
                continue;
            }
            foreach ($group['items'] as $item) {
                try {
                    $this->db->query('UPDATE booking_maintenance_alerts
                                      SET email_sent_at = NOW() WHERE dedupe_key = :k');
                    $this->db->bind(':k', $item['key']);
                    $this->db->execute();
                } catch (Throwable $e) {
                }
            }
        }
    }
}
