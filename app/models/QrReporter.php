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
    public function storeCode(string $email, string $code, int $classroomId, string $ip): int
    {
        try {
            $this->db->query("UPDATE qr_verification_codes SET used_at = NOW()
                              WHERE email = :email AND used_at IS NULL");
            $this->db->bind(':email', $email);
            $this->db->execute();

            $this->db->query("INSERT INTO qr_verification_codes
                                (email, code_hash, classroom_id, ip, expires_at)
                              VALUES (:email, :hash, :cid, :ip, DATE_ADD(NOW(), INTERVAL 10 MINUTE))");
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
    public function upsertReporter(string $email, string $phone = '')
    {
        try {
            $this->db->query("INSERT INTO qr_reporters (email, phone, last_verified_at)
                              VALUES (:email, :phone, NOW())
                              ON DUPLICATE KEY UPDATE
                                phone = IF(:phone2 <> '', :phone3, phone),
                                last_verified_at = NOW()");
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

    /** تذاكر مفتوحة لنفس القاعة (تحذير التكرار قبل البلاغ) */
    public function openTicketsForClassroom(int $classroomId, int $limit = 10): array
    {
        try {
            $this->db->query("SELECT t.id, t.ticket_no, t.subject, t.status, t.created_at
                              FROM tickets t
                              WHERE t.status NOT IN ('Closed', 'Resolved')
                                AND (EXISTS (SELECT 1 FROM ticket_places tp
                                             WHERE tp.ticket_id = t.id
                                               AND tp.place_type = 'classroom'
                                               AND tp.place_id = :cid)
                                     OR t.classroom_id = :cid2)
                              ORDER BY t.created_at DESC LIMIT " . max(1, min(50, $limit)));
            $this->db->bind(':cid', $classroomId);
            $this->db->bind(':cid2', $classroomId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[QrReporter::openTicketsForClassroom] ' . $e->getMessage());
            return [];
        }
    }

    /** تذاكر هذا المبلّغ فقط (ببريده) مع اسم القاعة */
    public function ticketsForReporter(string $email, int $limit = 50): array
    {
        try {
            $this->db->query("SELECT t.id, t.ticket_no, t.subject, t.status, t.priority,
                                     t.created_at, t.updated_at,
                                     cr.name AS classroom_name, cr.building, cr.campus
                              FROM tickets t
                              LEFT JOIN classrooms cr ON cr.id = t.classroom_id
                              WHERE t.reporter_email = :email
                              ORDER BY t.created_at DESC LIMIT " . max(1, min(100, $limit)));
            $this->db->bind(':email', $email);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[QrReporter::ticketsForReporter] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * كود قسم القاعات: يبحث عن قسم موجود اسمه فيه «قاعات»،
     * وإن ما وجد يضيف «قسم القاعات» لأقسام التذاكر بالإعدادات.
     */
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
