<?php

class Setting
{
    private $db;
    private static ?array $cache = null;

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTable();
    }

    /**
     * إنشاء جدول الإعدادات تلقائياً مع القيم الافتراضية
     */
    public function ensureTable(): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;
        // CREATE TABLE + COUNT بكل طلب ثقيل على الاستضافة المشتركة:
        // بعد نجاح الفحص مرة، تخطاه ساعة داخل الجلسة.
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_settings_table_checked'] ?? 0)) < 3600) {
            return;
        }
        try {
            $sql = "CREATE TABLE IF NOT EXISTS `system_settings` (
                `setting_key` VARCHAR(100) PRIMARY KEY,
                `setting_value` TEXT NULL,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            $this->db->query($sql);
            $this->db->execute();

            $this->db->query("SELECT COUNT(*) AS cnt FROM `system_settings` WHERE setting_key <> 'rbac_schema_version'");
            if ((int)($this->db->single()->cnt ?? 0) > 0) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['_settings_table_checked'] = time();
                }
                return;
            }
            $defaults = self::defaults();
            foreach ($defaults as $k => $v) {
                $this->db->query("INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES (:k, :v)");
                $this->db->bind(':k', $k);
                $this->db->bind(':v', (string)$v);
                $this->db->execute();
            }
        } catch (Throwable $e) {
            // تجاهل في حال عدم وجود صلاحية CREATE
        }
    }

    public static function defaults(): array
    {
        $defaults = [
            'notifications_enabled' => '1',   // التشغيل العام لمركز الإشعارات
            'notify_warranty'       => '1',   // تنبيه قرب انتهاء ضمان الأجهزة
            'warranty_days'         => '30',  // التنبيه قبل كم يوم من انتهاء الضمان
            'notify_low_stock'      => '1',   // تنبيه نزول قطع الغيار عن الحد الأدنى
            'notify_sla'            => '1',   // تنبيه قرب تجاوز التذكرة لوقت SLA
            'sla_hours'             => '24',  // مدة SLA بالساعات للتذاكر المفتوحة
            'notify_email_enabled'  => '0',   // إرسال ملخص التنبيهات بالبريد الإلكتروني
            'notify_email_to'       => '',    // البريد المستلم للتنبيهات
            'notify_email_last_sent'=> '',    // آخر تاريخ تم فيه إرسال ملخص تلقائي
            'backup_auto'          => '1',   // نسخة احتياطية تلقائية مرة كل يوم
            'backup_keep'          => '7',   // عدد النسخ الاحتياطية المحفوظة
            'backup_last_date'     => '',    // تاريخ آخر نسخة احتياطية (Y-m-d)
            'site_name_ar'         => 'رِفد', // اسم الموقع بالعربي (الأساسي: رِفد، والمحفوظ بالإعدادات يسبقه)
            'site_name_en'         => 'Rafd',  // اسم الموقع بالإنجليزي (الأساسي: Rafd)
            'org_name_ar'          => '',    // اسم الجهة/الإدارة بالعربي (فارغ = نص الترويسة الافتراضي)
            'org_name_en'          => '',    // اسم الجهة/الإدارة بالإنجليزي
            'site_logo'            => '',    // اسم ملف الشعار المرفوع في public/uploads/logo (فارغ = شعار رِفد الأساسي)
            'maintenance_enabled'  => '0',   // وضع الصيانة
            'maintenance_message_ar' => '',  // رسالة الصيانة بالعربي
            'maintenance_message_en' => '',  // رسالة الصيانة بالإنجليزي
            'session_idle_minutes' => '0',   // خروج تلقائي بعد خمول (0 = مطفأ)
            'lockout_max_attempts' => '5',   // محاولات دخول فاشلة قبل القفل (0 = مطفأ)
            'lockout_minutes'      => '15',  // مدة قفل الحساب بالدقائق
            'announcement_enabled' => '0',   // شريط الإعلان العام
            'announcement_text_ar' => '',    // نص الإعلان بالعربي
            'announcement_text_en' => '',    // نص الإعلان بالإنجليزي
            'announcement_until'   => '',    // تاريخ انتهاء الإعلان (Y-m-d)
            'sla_hours_critical'   => '4',   // SLA الأولوية العالية جداً
            'sla_hours_high'       => '24',  // SLA الأولوية العالية
            'sla_hours_medium'     => '72',  // SLA الأولوية المتوسطة
            'sla_hours_low'        => '168', // SLA الأولوية المنخفضة
            'import_mapping_templates' => '{}', // قوالب مطابقة أعمدة الاستيراد JSON
            'mgmt_link_enabled'    => '0',   // لوحة الإدارة بالرابط السري بدون دخول
            'mgmt_link_token_hash' => '',    // SHA-256 لرمز الرابط بس، الرمز نفسه ما ينحفظ
            'qr_verification_mode' => 'whatsapp_demo', // تحقق بلاغات الباركود: whatsapp_demo/email/whatsapp_official
            'qr_allowed_email_domains' => '', // نطاقات بريد بلاغات الباركود (فواصل، فاضي = أي بريد)
            'booking_approval_enabled' => '1', // موافقة مسؤول على حجوزات محددة
            'booking_approval_lecturer' => '1', // حجوزات المحاضرين تحتاج موافقة
            'booking_approval_weekend' => '1', // حجوزات الجمعة والسبت تحتاج موافقة
            'booking_approval_evening' => '1', // الحجوزات المسائية تحتاج موافقة
            'booking_approval_evening_hour' => '17', // بداية المساء بالساعة
            'booking_approval_place_types' => '', // أنواع أماكن تحتاج موافقة دائماً (CSV)
            'ticket_departments'   => '[{"code":"IT","ar":"فريق المعامل","en":"Labs Team"},{"code":"network","ar":"الشبكات","en":"Network"},{"code":"security","ar":"الأمن السيبراني","en":"Cybersecurity"},{"code":"electricity","ar":"الصيانة","en":"Maintenance"}]',
        ];
        // SLA اختياري لكل قسم×أولوية (فارغ = قيمة الأولوية العامة):
        // sla_hours_<dept>_<priority> للأقسام الخمسة × الأولويات الأربع
        foreach (['classrooms', 'computer_labs', 'copiers', 'science_labs', 'maintenance'] as $dept) {
            foreach (['critical', 'high', 'medium', 'low'] as $prio) {
                $defaults['sla_hours_' . $dept . '_' . $prio] = '';
            }
        }
        return $defaults;
    }

    public function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $settings = self::defaults();
        try {
            $this->db->query("SELECT setting_key, setting_value FROM system_settings");
            $rows = $this->db->resultSet() ?: [];
            foreach ($rows as $r) {
                $k = (string)($r->setting_key ?? '');
                if ($k !== '') {
                    $settings[$k] = (string)($r->setting_value ?? '');
                }
            }
        } catch (Throwable $e) {}

        // الاسم الأساسي صار «رِفد» بالكسرة (2026-12-25): القيمة القديمة
        // المحفوظة بالفتحة تظهر بالكسرة، وأي اسم مخصّص آخر يبقى كما هو.
        if (($settings['site_name_ar'] ?? '') === "\u{0631}\u{064E}\u{0641}\u{062F}") {
            $settings['site_name_ar'] = 'رِفد';
        }

        self::$cache = $settings;
        return $settings;
    }

    public static function get(string $key, string $default = ''): string
    {
        try {
            $inst = new self();
            $all  = $inst->all();
            return $all[$key] ?? $default;
        } catch (Throwable $e) {
            return $default;
        }
    }

    public function setMany(array $pairs): bool
    {
        try {
            foreach ($pairs as $k => $v) {
                $this->db->query("INSERT INTO system_settings (setting_key, setting_value)
                                  VALUES (:k, :v)
                                  ON DUPLICATE KEY UPDATE setting_value = :v2");
                $this->db->bind(':k', $k);
                $this->db->bind(':v', (string)$v);
                $this->db->bind(':v2', (string)$v);
                $this->db->execute();
            }
            self::$cache = null;
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }
}