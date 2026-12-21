<?php

/**
 * بلاغات القاعات بالباركود: منسوب جامعة يتحقق ببريده الجامعي
 * (رمز 6 أرقام) ثم يرفع تذاكر فقط، بدون حساب كامل بالموقع.
 */
class QrReporter
{
    private $db;
    private static bool $schemaChecked = false;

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
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `qr_reporters` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `email` VARCHAR(190) NOT NULL,
                `phone` VARCHAR(50) NOT NULL DEFAULT '',
                `last_verified_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_qr_reporter_email` (`email`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `qr_verification_codes` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `email` VARCHAR(190) NOT NULL,
                `code_hash` VARCHAR(255) NOT NULL,
                `classroom_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `ip` VARCHAR(64) NOT NULL DEFAULT '',
                `attempts` INT NOT NULL DEFAULT 0,
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY `idx_qr_code_email` (`email`, `created_at`),
                KEY `idx_qr_code_ip` (`ip`, `created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
            // قناة التحقق (واتساب تجربة/بريد) — تنضاف للجداول الموجودة بدون كسرها
            $this->db->query("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qr_reporters' AND COLUMN_NAME = 'name'");
            if ((int)($this->db->single()->cnt ?? 0) === 0) {
                $this->db->query("ALTER TABLE `qr_reporters` ADD COLUMN `name` VARCHAR(120) NOT NULL DEFAULT ''");
                $this->db->execute();
            }
            foreach (['qr_reporters', 'qr_verification_codes'] as $table) {
                $this->db->query("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = 'channel'");
                $this->db->bind(':t', $table);
                if ((int)($this->db->single()->cnt ?? 0) === 0) {
                    $this->db->query("ALTER TABLE `$table` ADD COLUMN `channel` VARCHAR(30) NOT NULL DEFAULT 'email'");
                    $this->db->execute();
                }
            }
        } catch (Throwable $e) {
            error_log('[QrReporter::ensureTables] ' . $e->getMessage());
        }
    }

    /**
     * النطاقات المسموحة من الإعدادات (قائمة مفصولة بفواصل).
     * فاضي أو * يعني أي بريد صحيح، وإذا انكتبت نطاقات ينحصر القبول فيها.
     */
    public static function allowedDomains(): array
    {
        $raw = function_exists('suiteSetting')
            ? trim(suiteSetting('qr_allowed_email_domains', ''))
            : '';
        if ($raw === '' || $raw === '*') {
            return [];
        }
        $domains = [];
        foreach (preg_split('/[\s,;]+/', mb_strtolower($raw)) ?: [] as $d) {
            $d = trim($d, " \t\n\r\0\x0B@.");
            if ($d === '*') {
                return [];
            }
            if ($d !== '' && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $d)) {
                $domains[] = $d;
            }
        }
        return array_values(array_unique($domains));
    }

    /** بريد صحيح ومسموح؟ بدون نطاقات محددة يقبل أي بريد، ومعها النطاق أو فرعي منه */
    public static function emailAllowed(string $email): bool
    {
        $email = mb_strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }
        $allowedDomains = self::allowedDomains();
        if ($allowedDomains === []) {
            return true;
        }
        $domain = substr(strrchr($email, '@') ?: '', 1);
        foreach ($allowedDomains as $allowed) {
            if ($domain === $allowed || str_ends_with($domain, '.' . $allowed)) {
                return true;
            }
        }
        return false;
    }

    /** وضع التحقق من الإعدادات: whatsapp_demo (الافتراضي للعرض) / email / whatsapp_official */
    public static function verificationMode(): string
    {
        $mode = function_exists('suiteSetting')
            ? trim(suiteSetting('qr_verification_mode', 'whatsapp_demo'))
            : 'whatsapp_demo';
        return in_array($mode, ['whatsapp_demo', 'email', 'whatsapp_official'], true) ? $mode : 'whatsapp_demo';
    }

    /**
     * تطبيع رقم واتساب: يقبل 05xxxxxxxx و9665xxxxxxxx و+9665xxxxxxxx
     * وأي رقم دولي بصيغة + و8-15 رقم. يرجع +<أرقام> أو '' لو غلط.
     */
    public static function normalizeWhatsapp(string $raw): string
    {
        $raw = trim($raw);
        // أرقام عربية مشرقية -> لاتينية
        $raw = strtr($raw, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $hasPlus = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        if (!$hasPlus && str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $hasPlus = true;
        }
        if (!$hasPlus) {
            if (preg_match('/^05\d{8}$/', $digits)) {
                $digits = '966' . substr($digits, 1);
            } elseif (preg_match('/^5\d{8}$/', $digits)) {
                $digits = '966' . $digits;
            } elseif (preg_match('/^9665\d{8}$/', $digits)) {
                // سعودي بدون + ولا صفر: يبقى مثل ما هو
            } else {
                return '';
            }
        }
        if (!preg_match('/^[1-9]\d{7,14}$/', $digits)) {
            return '';
        }
        return '+' . $digits;
    }

    public static function clientIp(): string
    {
        // REMOTE_ADDR فقط: ترويسات البروكسي قابلة للتزوير بدون بروكسي موثوق
        return mb_substr(trim((string)($_SERVER['REMOTE_ADDR'] ?? '')), 0, 64);
    }

    /**
     * حد الإرسال: رمز كل دقيقة للبريد، 3 رموز للبريد في 15 دقيقة،
     * و10 رموز من نفس الجهاز (IP) في الساعة.
     * يرجع '' إن مسموح، أو مفتاح رسالة اللغة عند التجاوز.
     */
    public function sendLimitError(string $email, string $ip): string
    {
        try {
            $this->db->query("SELECT COUNT(*) AS cnt FROM qr_verification_codes
                              WHERE email = :email AND created_at > DATE_SUB(NOW(), INTERVAL 60 SECOND)");
            $this->db->bind(':email', $email);
            if ((int)($this->db->single()->cnt ?? 0) > 0) {
                return 'qr_msg_wait_minute';
            }
            $this->db->query("SELECT COUNT(*) AS cnt FROM qr_verification_codes
                              WHERE email = :email AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
            $this->db->bind(':email', $email);
            if ((int)($this->db->single()->cnt ?? 0) >= 3) {
                return 'qr_msg_too_many_codes';
            }
            if ($ip !== '') {
                $this->db->query("SELECT COUNT(*) AS cnt FROM qr_verification_codes
                                  WHERE ip = :ip AND created_at > DATE_SUB(NOW(), INTERVAL 60 MINUTE)");
                $this->db->bind(':ip', $ip);
                if ((int)($this->db->single()->cnt ?? 0) >= 10) {
                    return 'qr_msg_too_many_codes';
                }
            }
        } catch (Throwable $e) {
            error_log('[QrReporter::sendLimitError] ' . $e->getMessage());
            return 'qr_msg_send_failed';
        }
        return '';
    }

    /** حفظ رمز جديد (مهشّم) وإلغاء الرموز السابقة لنفس البريد. يرجع id أو 0 */
    public function storeCode(string $email, string $code, int $classroomId, string $ip, string $channel = 'email'): int
    {
        try {
            $this->db->query("UPDATE qr_verification_codes SET used_at = NOW()
                              WHERE email = :email AND used_at IS NULL");
            $this->db->bind(':email', $email);
            $this->db->execute();

            $this->db->query("INSERT INTO qr_verification_codes
                                (email, channel, code_hash, classroom_id, ip, expires_at)
                              VALUES (:email, :channel, :hash, :cid, :ip, DATE_ADD(NOW(), INTERVAL 10 MINUTE))");
            $this->db->bind(':channel', $channel);
            $this->db->bind(':email', $email);
            $this->db->bind(':hash', password_hash($code, PASSWORD_DEFAULT));
            $this->db->bind(':cid', $classroomId);
            $this->db->bind(':ip', $ip);
            if (!$this->db->execute()) {
                return 0;
            }
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[QrReporter::storeCode] ' . $e->getMessage());
            return 0;
        }
    }

    public function deleteCode(int $id): void
    {
        try {
            $this->db->query("DELETE FROM qr_verification_codes WHERE id = :id");
            $this->db->bind(':id', $id);
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    /**
     * التحقق من الرمز: آخر رمز غير مستخدم وغير منتهٍ لهذا البريد.
     * 5 محاولات خطأ تلغي الرمز. يرجع '' عند النجاح أو مفتاح رسالة.
     */
    public function verifyCode(string $email, string $code): string
    {
        try {
            $this->db->query("SELECT * FROM qr_verification_codes
                              WHERE email = :email AND used_at IS NULL
                                AND expires_at > NOW()
                              ORDER BY id DESC LIMIT 1");
            $this->db->bind(':email', $email);
            $row = $this->db->single();
            if (!$row) {
                return 'qr_msg_code_expired';
            }
            if ((int)$row->attempts >= 5) {
                $this->invalidateCode((int)$row->id);
                return 'qr_msg_code_locked';
            }
            if (!password_verify($code, (string)$row->code_hash)) {
                $this->db->query("UPDATE qr_verification_codes
                                  SET attempts = attempts + 1 WHERE id = :id");
                $this->db->bind(':id', (int)$row->id);
                $this->db->execute();
                if ((int)$row->attempts + 1 >= 5) {
                    $this->invalidateCode((int)$row->id);
                    return 'qr_msg_code_locked';
                }
                return 'qr_msg_code_wrong';
            }
            $this->invalidateCode((int)$row->id);
            return '';
        } catch (Throwable $e) {
            error_log('[QrReporter::verifyCode] ' . $e->getMessage());
            return 'qr_msg_code_wrong';
        }
    }

    private function invalidateCode(int $id): void
    {
        $this->db->query("UPDATE qr_verification_codes SET used_at = NOW() WHERE id = :id");
        $this->db->bind(':id', $id);
        $this->db->execute();
    }

    /** إنشاء/تحديث المبلّغ بعد نجاح التحقق، ويرجع سجله */
    public function upsertReporter(string $email, string $phone = '', string $channel = 'email', string $name = '')
    {
        try {
            $this->db->query("INSERT INTO qr_reporters (email, channel, name, phone, last_verified_at)
                              VALUES (:email, :channel, :name, :phone, NOW())
                              ON DUPLICATE KEY UPDATE
                                channel = :channel2,
                                name = IF(:name2 <> '', :name3, name),
                                phone = IF(:phone2 <> '', :phone3, phone),
                                last_verified_at = NOW()");
            $this->db->bind(':name', $name);
            $this->db->bind(':name2', $name);
            $this->db->bind(':name3', $name);
            $this->db->bind(':channel', $channel);
            $this->db->bind(':channel2', $channel);
            $this->db->bind(':email', $email);
            $this->db->bind(':phone', $phone);
            $this->db->bind(':phone2', $phone);
            $this->db->bind(':phone3', $phone);
            $this->db->execute();

            $this->db->query("SELECT * FROM qr_reporters WHERE email = :email LIMIT 1");
            $this->db->bind(':email', $email);
            return $this->db->single();
        } catch (Throwable $e) {
            error_log('[QrReporter::upsertReporter] ' . $e->getMessage());
            return null;
        }
    }

    public function savePhone(string $email, string $phone): void
    {
        if ($phone === '') {
            return;
        }
        try {
            $this->db->query("UPDATE qr_reporters SET phone = :phone WHERE email = :email");
            $this->db->bind(':phone', $phone);
            $this->db->bind(':email', $email);
            $this->db->execute();
        } catch (Throwable $e) {
        }
    }

    /**
     * مستخدم نظام معطّل تُسند له بلاغات الباركود كمنشئ، لأن tickets.created_by
     * مربوط بمفتاح خارجي لجدول users. بريد المبلّغ الحقيقي محفوظ بالتذكرة نفسها.
     */
    public function systemUserId(): int
    {
        try {
            $this->db->query("SELECT id FROM users WHERE email = 'qr-reporter@system.local' LIMIT 1");
            $row = $this->db->single();
            if ($row) {
                return (int)$row->id;
            }
            $this->db->query("INSERT INTO users (username, name, email, password, role, is_active)
                              VALUES ('qr_reporter_system', 'بلاغات الباركود',
                                      'qr-reporter@system.local', :password, 'user', 0)");
            $this->db->bind(':password', password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT));
            if (!$this->db->execute()) {
                return 0;
            }
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            error_log('[QrReporter::systemUserId] ' . $e->getMessage());
            return 0;
        }
    }

    public function openTicketsForClassroom(int $classroomId, int $limit = 10): array
    {
        return $this->openTicketsForPlace($classroomId, 'classroom', $limit);
    }

    /** تذاكر مفتوحة لنفس المكان بنوعه الفعلي (تحذير التكرار قبل البلاغ) */
    public function openTicketsForPlace(int $placeId, string $placeType = 'classroom', int $limit = 10): array
    {
        $placeType = in_array($placeType, ['classroom', 'warehouse', 'office'], true) ? $placeType : 'classroom';
        $classroomId = $placeId;
        try {
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            $openSql = class_exists('Ticket')
                ? Ticket::openStatusSql()
                : "LOWER(COALESCE(t.status, '')) NOT IN ('closed', 'resolved')";
            $this->db->query("SELECT t.id, t.ticket_no, t.subject, t.status, t.created_at
                              FROM tickets t
                              WHERE {$openSql}
                                AND (EXISTS (SELECT 1 FROM ticket_places tp
                                             WHERE tp.ticket_id = t.id
                                               AND tp.place_type = :ptype
                                               AND tp.place_id = :cid)
                                     OR (:ptype2 = 'classroom' AND t.classroom_id = :cid2))
                              ORDER BY t.created_at DESC LIMIT :limit");
            $this->db->bind(':ptype', $placeType);
            $this->db->bind(':ptype2', $placeType);
            $this->db->bind(':cid', $classroomId);
            $this->db->bind(':cid2', $classroomId);
            $this->db->bind(':limit', max(1, min(50, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[QrReporter::openTicketsForClassroom] ' . $e->getMessage());
            return [];
        }
    }

    /** تذاكر هذا المبلّغ فقط (ببريده أو رقم واتسابه) مع اسم القاعة */
    public function ticketsForReporter(string $email, int $limit = 50): array
    {
        try {
            $this->db->query("SELECT t.id, t.ticket_no, t.subject, t.status, t.priority,
                                     t.created_at, t.updated_at,
                                     COALESCE(pr.name, cr.name) AS classroom_name,
                                     COALESCE(pr.building, cr.building) AS building,
                                     COALESCE(pr.campus, cr.campus) AS campus,
                                     tp.place_type AS place_type
                              FROM tickets t
                              LEFT JOIN classrooms cr ON cr.id = t.classroom_id
                              LEFT JOIN ticket_places tp ON tp.ticket_id = t.id
                                   AND tp.id = (SELECT MIN(tp2.id) FROM ticket_places tp2 WHERE tp2.ticket_id = t.id)
                              LEFT JOIN classrooms pr ON pr.id = tp.place_id
                                   AND tp.place_type IN ('classroom', 'warehouse', 'office')
                              WHERE t.reporter_email = :email OR t.reporter_phone = :email2
                              ORDER BY t.created_at DESC LIMIT :limit");
            $this->db->bind(':email', $email);
            $this->db->bind(':email2', $email);
            $this->db->bind(':limit', max(1, min(100, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[QrReporter::ticketsForReporter] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * كود قسم القاعات: يبحث عن قسم موجود اسمه فيه «قاعات»،
     * وإن ما وجد يضيف «قسم القاعات» (ينعرض فريق القاعات) لأقسام التذاكر بالإعدادات.
     */
    /** كود قسم المستودعات والمكاتب، بنفس منطق قسم القاعات. */
    public static function warehousesOfficesDepartmentCode(): string
    {
        $departments = function_exists('ticketDepartments') ? ticketDepartments() : [];
        foreach ($departments as $dept) {
            $code = trim((string)($dept['code'] ?? ''));
            $ar = (string)($dept['ar'] ?? '');
            $en = mb_strtolower((string)($dept['en'] ?? ''));
            if ($code !== '' && (mb_stripos($ar, 'مستودع') !== false
                || mb_stripos($ar, 'مكاتب') !== false
                || str_contains($en, 'warehouse') || str_contains($en, 'office')
                || mb_strtolower($code) === 'warehouses_offices')) {
                return $code;
            }
        }
        $departments[] = ['code' => 'warehouses_offices', 'ar' => 'قسم المستودعات والمكاتب', 'en' => 'Warehouses & Offices'];
        try {
            if (class_exists('Setting')) {
                (new Setting())->setMany([
                    'ticket_departments' => json_encode($departments, JSON_UNESCAPED_UNICODE),
                ]);
            }
        } catch (Throwable $e) {
            error_log('[QrReporter::warehousesOfficesDepartmentCode] ' . $e->getMessage());
        }
        return 'warehouses_offices';
    }

    public static function classroomsDepartmentCode(): string
    {
        $departments = function_exists('ticketDepartments') ? ticketDepartments() : [];
        foreach ($departments as $dept) {
            $code = trim((string)($dept['code'] ?? ''));
            $ar = (string)($dept['ar'] ?? '');
            $en = mb_strtolower((string)($dept['en'] ?? ''));
            if ($code !== '' && (mb_stripos($ar, 'قاعات') !== false
                || str_contains($en, 'classroom') || mb_strtolower($code) === 'classrooms')) {
                return $code;
            }
        }
        $departments[] = ['code' => 'classrooms', 'ar' => 'قسم القاعات', 'en' => 'Classrooms'];
        try {
            if (class_exists('Setting')) {
                (new Setting())->setMany([
                    'ticket_departments' => json_encode($departments, JSON_UNESCAPED_UNICODE),
                ]);
            }
        } catch (Throwable $e) {
            error_log('[QrReporter::classroomsDepartmentCode] ' . $e->getMessage());
        }
        return 'classrooms';
    }
}
