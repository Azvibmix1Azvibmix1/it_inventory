<?php

/**
 * إحصائيات استخدام داخلية خفيفة.
 *
 * عدّادات يومية مجمعة بس: صف واحد لكل يوم وقسم
 * (usage_daily_stats: التاريخ + القسم + العدد). ما ينحفظ اسم
 * ولا IP ولا رابط كامل ولا معرّف زائر مع أي زيارة، وما فيه
 * كوكيز تتبع ولا طرف ثالث. «آخر دخول» ينكتب بعمود
 * users.last_login عند نجاح تسجيل الدخول بس.
 *
 * كل الكتابة فشلها صامت: الإحصائية ما توقف صفحة أبداً.
 */
class UsageStat
{
    private $db;
    private static bool $schemaChecked = false;

    /** أقسام تنعدّ زياراتها: أول جزء من المسار => مفتاح القسم */
    private const SECTIONS = [
        'dashboard'     => 'dashboard',
        'tickets'       => 'tickets',
        'labs'          => 'labs',
        'classrooms'    => 'classrooms',
        'assets'        => 'assets',
        'spare_parts'   => 'spare_parts',
        'spareparts'    => 'spare_parts',
        'reports'       => 'reports',
        'bookings'      => 'bookings',
        'inspections'   => 'inspections',
        'users'         => 'users',
        'roles'         => 'roles',
        'settings'      => 'settings',
        'actions'       => 'actions',
        'locations'     => 'locations',
        'import'        => 'import',
        'beneficiaries' => 'beneficiaries',
        'help'          => 'help',
        'surveys'       => 'surveys',
        'licenses'      => 'licenses',
        'stocktake'     => 'stocktake',
        'archive'       => 'archive',
    ];

    /** مسارات فرعية ما تنعدّ: طباعة/تصدير/ملفات/معاينات JSON */
    private const SKIP_PARTS = [
        'print', 'export', 'labels', 'stickers', 'attachment',
        'photo', 'file', 'download', 'template', 'preview',
        'duplicates', 'movements',
    ];

    public function __construct()
    {
        $this->db = new Database();
    }

    private static function riyadhNow(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh'));
    }

    public static function today(): string
    {
        return self::riyadhNow()->format('Y-m-d');
    }

    /**
     * إنشاء الجدول وعمود آخر دخول عند الحاجة (ترحيل آمن، يشتغل
     * على الاستضافة بدون SQL يدوي). الفحص مختوم بالجلسة ساعة
     * عشان ما يكلّف كل صفحة، والفشل ما ينحفظ نجاحاً.
     */
    public function ensureSchema(): bool
    {
        if (self::$schemaChecked) {
            return true;
        }
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_usage_stats_schema_checked'] ?? 0)) < 3600) {
            self::$schemaChecked = true;
            return true;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `usage_daily_stats` (
                `stat_date` DATE NOT NULL,
                `section` VARCHAR(40) NOT NULL,
                `hits` INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY (`stat_date`, `section`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->ensureLastLoginColumn();

            // تنظيف قديم: عدّادات أقدم من 400 يوم ما لها لزوم
            $cutoff = self::riyadhNow()->modify('-400 days')->format('Y-m-d');
            $this->db->query("DELETE FROM `usage_daily_stats` WHERE `stat_date` < :cutoff");
            $this->db->bind(':cutoff', $cutoff);
            $this->db->execute();

            self::$schemaChecked = true;
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_usage_stats_schema_checked'] = time();
            }
            return true;
        } catch (Throwable $e) {
            error_log('[UsageStat::ensureSchema] ' . $e->getMessage());
            return false;
        }
    }

    /** عمود users.last_login إن ما كان موجوداً (سباق إنشاء مزدوج يُبتلع) */
    public function ensureLastLoginColumn(): bool
    {
        try {
            $this->db->query("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE()
                                AND TABLE_NAME = 'users' AND COLUMN_NAME = 'last_login'");
            if ((int)($this->db->single()->cnt ?? 0) > 0) {
                return true;
            }
            $this->db->query("ALTER TABLE `users` ADD COLUMN `last_login` DATETIME NULL");
            $this->db->execute();
            return true;
        } catch (Throwable $e) {
            error_log('[UsageStat::ensureLastLoginColumn] ' . $e->getMessage());
            return false;
        }
    }

    /** زيادة عدّاد اليوم لقسم واحد: استعلام upsert واحد رخيص */
    private function bump(string $section): void
    {
        if (!$this->ensureSchema()) {
            return;
        }
        $this->db->query("INSERT INTO `usage_daily_stats` (`stat_date`, `section`, `hits`)
                          VALUES (:d, :s, 1)
                          ON DUPLICATE KEY UPDATE `hits` = `hits` + 1");
        $this->db->bind(':d', self::today());
        $this->db->bind(':s', $section);
        $this->db->execute();
    }

    /**
     * نجاح تسجيل دخول: آخر دخول للموظف + عدّاد دخول اليوم.
     * ما تنادى وقت المعاينة «الدخول كـ» لأنها ما تمر من هنا أصلاً.
     */
    public static function recordLogin(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }
        try {
            $stat = new self();
            if ($stat->ensureSchema()) {
                $stat->db->query("UPDATE `users` SET `last_login` = :now WHERE `id` = :id");
                $stat->db->bind(':now', self::riyadhNow()->format('Y-m-d H:i:s'));
                $stat->db->bind(':id', $userId);
                $stat->db->execute();
            }
            $stat->bump('login');
        } catch (Throwable $e) {
            error_log('[UsageStat::recordLogin] ' . $e->getMessage());
        }
    }

    /**
     * فتح صفحة قسم من موظف مسجل. ما تنعدّ: صفحة الإحصائيات نفسها
     * (عشان ما تضخم نفسها)، لوحة الإدارة العامة وبلاغات الباركود
     * (مو موظفين)، المعاينة «الدخول كـ»، وطلبات JSON/الملفات.
     */
    public static function recordVisit(string $routeKey, string $method): void
    {
        try {
            if (strtoupper($method) !== 'GET') {
                return;
            }
            if (empty($_SESSION['user_id']) || !empty($_SESSION['impersonator'])
                || !empty($_SESSION['qr_reporter'])) {
                return;
            }
            $parts = explode('/', strtolower(trim($routeKey, '/')));
            $section = self::SECTIONS[$parts[0] ?? ''] ?? null;
            if ($section === null) {
                return;
            }
            foreach (array_slice($parts, 1) as $part) {
                foreach (self::SKIP_PARTS as $skip) {
                    if (str_contains($part, $skip)) {
                        return;
                    }
                }
            }
            (new self())->bump($section);
        } catch (Throwable $e) {
            error_log('[UsageStat::recordVisit] ' . $e->getMessage());
        }
    }

    /**
     * ملخص فترة (1/7/30 يوماً تنتهي اليوم بتوقيت الرياض):
     * مرات الدخول، مرات فتح الصفحات، الأقسام مرتبة بالأكثر،
     * وسلسلة يومية للرسم. أي فشل يرجع أصفاراً، ما يكسر الصفحة.
     */
    public function summary(int $days): array
    {
        $days = in_array($days, [1, 7, 30], true) ? $days : 7;
        $today = self::riyadhNow();
        $from = $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $out = [
            'days'     => $days,
            'from'     => $from,
            'to'       => $today->format('Y-m-d'),
            'logins'   => 0,
            'visits'   => 0,
            'sections' => [],
            'daily'    => [],
        ];
        // سلسلة يومية كاملة حتى لو ما فيه بيانات ليوم معين
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = $today->modify('-' . $i . ' days')->format('Y-m-d');
            $out['daily'][$d] = ['date' => $d, 'logins' => 0, 'visits' => 0];
        }
        try {
            if (!$this->ensureSchema()) {
                return $out;
            }
            $this->db->query("SELECT `stat_date`, `section`, `hits`
                              FROM `usage_daily_stats`
                              WHERE `stat_date` BETWEEN :from AND :to");
            $this->db->bind(':from', $from);
            $this->db->bind(':to', $out['to']);
            foreach (($this->db->resultSet() ?: []) as $row) {
                $date = (string)$row->stat_date;
                $section = (string)$row->section;
                $hits = (int)$row->hits;
                if ($section === 'login') {
                    $out['logins'] += $hits;
                    if (isset($out['daily'][$date])) {
                        $out['daily'][$date]['logins'] += $hits;
                    }
                } else {
                    $out['visits'] += $hits;
                    $out['sections'][$section] = ($out['sections'][$section] ?? 0) + $hits;
                    if (isset($out['daily'][$date])) {
                        $out['daily'][$date]['visits'] += $hits;
                    }
                }
            }
            arsort($out['sections']);
            $out['daily'] = array_values($out['daily']);
        } catch (Throwable $e) {
            error_log('[UsageStat::summary] ' . $e->getMessage());
        }
        return $out;
    }

    /** كم موظفاً آخر دخوله اليوم (من عمود last_login، بدون أسماء) */
    public function loggedInTodayCount(): int
    {
        try {
            if (!$this->ensureSchema()) {
                return 0;
            }
            $this->db->query("SELECT COUNT(*) AS cnt FROM `users`
                              WHERE `last_login` >= :from");
            $this->db->bind(':from', self::today() . ' 00:00:00');
            return (int)($this->db->single()->cnt ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }
}
