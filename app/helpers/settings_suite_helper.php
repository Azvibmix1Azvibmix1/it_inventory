<?php
// app/helpers/settings_suite_helper.php
// إعدادات التشغيل والأمان: الصيانة، خمول الجلسة، الإعلان، أقسام التذاكر، SLA.

if (!function_exists('suiteSettings')) {
    /** كل إعدادات النظام مع كاش ثابت لكل طلب (Setting نفسه يكاش أيضاً) */
    function suiteSettings(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [];
        try {
            if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
                if (!class_exists('Database') && is_file(APPROOT . '/libraries/Database.php')) {
                    require_once APPROOT . '/libraries/Database.php';
                }
                require_once APPROOT . '/models/Setting.php';
            }
            if (class_exists('Setting')) {
                $cache = (new Setting())->all();
            }
        } catch (Throwable $e) {
            $cache = [];
        }
        return $cache;
    }
}

if (!function_exists('suiteSetting')) {
    function suiteSetting(string $key, string $default = ''): string
    {
        $s = suiteSettings();
        return array_key_exists($key, $s) ? (string)$s[$key] : $default;
    }
}

if (!function_exists('isSuperAdminSession')) {
    /**
     * هل الجلسة الحالية لمشرف عام؟
     * يشمل المشرف أثناء معاينة حساب موظف حتى لا يُحبس بوضع الصيانة.
     */
    function isSuperAdminSession(): bool
    {
        if (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator'])) {
            $origRole = (string)($_SESSION['impersonator']['user_role'] ?? 'super_admin');
            $orig = function_exists('normalizeRole') ? normalizeRole($origRole) : mb_strtolower(trim($origRole));
            if (in_array($orig, ['super_admin', 'superadmin'], true)) {
                return true;
            }
        }
        if (empty($_SESSION['user_id'])) {
            return false;
        }
        $role = function_exists('currentRole')
            ? currentRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        return in_array($role, ['super_admin', 'superadmin'], true);
    }
}

if (!function_exists('maintenanceMessage')) {
    function maintenanceMessage(): string
    {
        $lang = function_exists('currentLang') ? currentLang() : 'ar';
        $primary  = trim(suiteSetting($lang === 'en' ? 'maintenance_message_en' : 'maintenance_message_ar'));
        $fallback = trim(suiteSetting($lang === 'en' ? 'maintenance_message_ar' : 'maintenance_message_en'));
        if ($primary !== '') return $primary;
        if ($fallback !== '') return $fallback;
        return function_exists('t') ? t('maintenance_default_message') : 'الموقع متوقف مؤقتاً للصيانة.';
    }
}

if (!function_exists('announcementData')) {
    /** بيانات شريط الإعلان إن كان مفعّلاً وغير منتهٍ، وإلا null */
    function announcementData(): ?array
    {
        if (suiteSetting('announcement_enabled', '0') !== '1') {
            return null;
        }
        $until = trim(suiteSetting('announcement_until'));
        if ($until !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $until) && $until < date('Y-m-d')) {
            return null;
        }
        $lang = function_exists('currentLang') ? currentLang() : 'ar';
        $primary  = trim(suiteSetting($lang === 'en' ? 'announcement_text_en' : 'announcement_text_ar'));
        $fallback = trim(suiteSetting($lang === 'en' ? 'announcement_text_ar' : 'announcement_text_en'));
        $text = $primary !== '' ? $primary : $fallback;
        if ($text === '') {
            return null;
        }
        return [
            'text'  => $text,
            'until' => $until,
            // بصمة للإغلاق: يتغير الإعلان أو تاريخه = يظهر من جديد
            'key'   => substr(hash('sha256', suiteSetting('announcement_text_ar') . '|' . suiteSetting('announcement_text_en') . '|' . $until), 0, 16),
        ];
    }
}

if (!function_exists('defaultTicketDepartments')) {
    /** أقسام الصيانة الخمسة فقط (قرار 2026-12-30، والصيانة قسم مستقل) */
    function defaultTicketDepartments(): array
    {
        return [
            ['code' => 'classrooms',    'ar' => 'الفصول الدراسية',    'en' => 'Classrooms'],
            ['code' => 'computer_labs', 'ar' => 'معامل الحاسب الآلي', 'en' => 'Computer Labs'],
            ['code' => 'copiers',       'ar' => 'آلات التصوير',       'en' => 'Copiers & Printers'],
            ['code' => 'science_labs',  'ar' => 'المعامل والمختبرات', 'en' => 'Labs & Laboratories'],
            ['code' => 'maintenance',   'ar' => 'الصيانة',            'en' => 'Maintenance'],
        ];
    }
}

if (!function_exists('mapTicketDepartmentCode')) {
    /**
     * خريطة ترحيل الأقسام القديمة إلى الخمسة، للعرض والفلترة والتوجيه
     * بدون مسح القيمة المخزنة:
     * - فريق القاعات/القاعات ← الفصول الدراسية.
     * - فريق المعامل/الدعم الميداني/الشبكات/الأمن السيبراني ← معامل الحاسب الآلي
     *   (شبكة أو أمن داخل قاعة يبقى عزله بالمكان، والقسم معامل الحاسب).
     * - الطابعات/الناسخات (بالاسم أو الموضوع) ← آلات التصوير.
     * - المعامل والمختبرات الصريحة ← المعامل والمختبرات، و«المعامل» القديمة
     *   وحدها ← معامل الحاسب الآلي لأن معامل النظام المحصاة معامل حاسب.
     * - الصيانة/الكهرباء (تكييف/إضاءة) ← الصيانة قسماً مستقلاً يخدم
     *   كل الأماكن، فعزله بالمكان لا بالقسم.
     * - المستودعات والمكاتب وأي كود مخصص مجهول ← حسب الموضوع/المكان،
     *   وبدون دليل معامل الحاسب الآلي حتى لا يضيع البلاغ.
     * $placeSection: classrooms|labs|warehouses_offices أو null.
     */
    function mapTicketDepartmentCode(string $code, ?string $placeSection = null, string $hint = ''): string
    {
        $raw = trim($code);
        $key = str_replace([' ', '-'], '_', mb_strtolower($raw));
        $hintAll = $raw . ' ' . $hint;
        if (preg_match('/(طابع|ناسخ|آلات التصوير|الات التصوير|copier|printer|photocop)/iu', $hintAll)) {
            return 'copiers';
        }
        if (in_array($key, ['classrooms', 'classroom', 'classrooms_team'], true)
            || str_contains($raw, 'الفصول') || str_contains($raw, 'قاعات') || str_contains($raw, 'قاعة')) {
            return 'classrooms';
        }
        if ($key === 'science_labs' || str_contains($raw, 'مختبرات') || str_contains($raw, 'مختبر')) {
            return 'science_labs';
        }
        if (in_array($key, ['computer_labs', 'it', 'network', 'security', 'cybersecurity',
            'cyber_security', 'labs', 'lab', 'labs_team', 'field_it', 'it_field',
            'field_support', 'it_support', 'support', 'software', 'hardware'], true)
            || str_contains($raw, 'معامل الحاسب') || str_contains($raw, 'فريق المعامل')
            || str_contains($raw, 'الدعم الميداني') || str_contains($raw, 'الشبكات')
            || str_contains($raw, 'الأمن')) {
            return 'computer_labs';
        }
        if ($key === 'copiers' || $key === 'copier' || $key === 'printers') {
            return 'copiers';
        }
        if (in_array($key, ['electricity', 'maintenance', 'electricity_maintenance'], true)
            || str_contains($raw, 'الصيانة') || str_contains($raw, 'الكهرباء')) {
            return 'maintenance';
        }
        // مستودعات/مكاتب أو كود مخصص: المكان أولاً ثم الافتراضي الآمن
        return match ($placeSection) {
            'classrooms' => 'classrooms',
            default => 'computer_labs',
        };
    }
}

if (!function_exists('ticketDepartmentLegacyCodes')) {
    /** الأكواد القديمة التي تُعرض تحت قسم جديد، للفلترة بدون فقد بلاغات. */
    function ticketDepartmentLegacyCodes(string $code): array
    {
        return match (mapTicketDepartmentCode($code)) {
            'classrooms' => ['classrooms', 'classroom', 'classrooms_team',
                'الفصول الدراسية', 'فريق القاعات', 'قسم القاعات', 'القاعات'],
            'maintenance' => ['maintenance', 'electricity', 'electricity_maintenance',
                'الصيانة', 'قسم الكهرباء', 'الكهرباء'],
            'copiers' => ['copiers', 'copier', 'printers', 'printer',
                'آلات التصوير', 'الات التصوير', 'الطابعات'],
            'science_labs' => ['science_labs', 'المعامل والمختبرات', 'المختبرات'],
            default => ['computer_labs', 'it', 'network', 'security', 'cybersecurity',
                'cyber_security', 'labs', 'lab', 'labs_team', 'field_it', 'it_field',
                'field_support', 'it_support', 'support', 'software', 'hardware',
                'warehouses_offices', 'warehouse', 'office', 'warehouses', 'offices',
                'معامل الحاسب الآلي', 'فريق المعامل', 'الدعم الميداني', 'الشبكات',
                'الأمن السيبراني'],
        };
    }
}

if (!function_exists('ticketDepartments')) {
    /**
     * أقسام البلاغات: الخمسة فقط دائماً. إعداد قديم بأقسام أكثر لا يوسّع
     * القائمة؛ أسماء الخمسة ثابتة كما قررها المستخدم.
     */
    function ticketDepartments(): array
    {
        return defaultTicketDepartments();
    }
}

if (!function_exists('renamedTicketDepartmentLabel')) {
    /**
     * إعادة تسمية للعرض بس: «قسم القاعات» صارت «فريق القاعات» و«قسم
     * المعامل» و«الدعم الميداني (IT)» صارتا «فريق المعامل» و«الكهرباء»
     * صارت «الصيانة». الأكواد (IT/electricity/labs) والقيمة المخزنة
     * (team) والعزل ما يتغيرون،
     * والإعداد المخصص ما يُعاد كتابته: التبديل يصير بس لو الاسم هو
     * الافتراضي القديم حرفياً، فأي اسم مخصص ثاني يبقى مثل ما كتبه
     * المستخدم.
     */
    function renamedTicketDepartmentLabel(string $code, string $label, string $lang = 'ar'): string
    {
        $renames = $lang === 'en'
            ? [
                'it'          => [['Field Support (IT)', 'Field Support'], 'Labs Team'],
                'electricity' => [['Electricity'], 'Maintenance'],
            ]
            : [
                'it'          => [['الدعم الميداني (IT)', 'الدعم الميداني', 'قسم الدعم الميداني'], 'فريق المعامل'],
                'classrooms'  => [['قسم القاعات'], 'فريق القاعات'],
                'labs'        => [['قسم المعامل'], 'فريق المعامل'],
                'electricity' => [['الكهرباء', 'قسم الكهرباء'], 'الصيانة'],
            ];
        $rename = $renames[mb_strtolower(trim($code))] ?? null;
        if ($rename !== null && in_array(trim($label), $rename[0], true)) {
            return $rename[1];
        }
        return $label;
    }
}

if (!function_exists('renamedTicketSubject')) {
    /**
     * عنوان بلاغ مولّد قبل إعادة التسمية: «بلاغ الدعم الميداني (IT) — …»
     * يظهر «بلاغ فريق المعامل — …» للعرض بس، والقيمة المخزنة ما تتغير.
     * التبديل على صيغة العنوان التلقائي فقط، فعنوان كتبه المستخدم وفيه
     * «الدعم الميداني» بسياق ثاني يبقى مثل ما هو.
     */
    function renamedTicketSubject(string $subject): string
    {
        $subject = (string)preg_replace(
            '/بلاغ\s+(?:(?:قسم\s+)?الدعم\s+الميداني(?:\s*\(IT\))?|فريق\s+المعامل)(?=\s*(?:—|–|-|:|$))/u',
            'بلاغ معامل الحاسب الآلي',
            $subject
        );
        $subject = (string)preg_replace(
            '/بلاغ\s+فريق\s+القاعات(?=\s*(?:—|–|-|:|$))/u',
            'بلاغ الفصول الدراسية',
            $subject
        );
        // عنوان مولّد من قالب/QR قبل إعادة التسمية: «الحاسوب لا يعمل»
        $subject = (string)preg_replace(
            '/^الحاسوب\s+لا\s+يعمل(?=\s*(?:—|–|-|:|$))/u',
            'الحاسب لا يعمل',
            trim($subject)
        );
        return (string)preg_replace(
            '/\bField Support(?:\s*\(IT\))?\s+report(?=\s*(?:—|–|-|:|$))/i',
            'Computer Labs report',
            $subject
        );
    }
}

if (!function_exists('renamedDepartmentNamesInText')) {
    /** ملاحظات وإشعارات تاريخية فيها اسم القسم القديم: تسميته للعرض بس */
    function renamedDepartmentNamesInText(string $text): string
    {
        $text = renamedTicketSubject($text);
        return str_replace(
            ['قسم الدعم الميداني (IT)', 'الدعم الميداني (IT)', 'قسم الدعم الميداني', 'الدعم الميداني',
             'فريق المعامل', 'فريق القاعات', 'Field Support (IT)', 'Field Support', 'Labs Team'],
            ['معامل الحاسب الآلي', 'معامل الحاسب الآلي', 'معامل الحاسب الآلي', 'معامل الحاسب الآلي',
             'معامل الحاسب الآلي', 'الفصول الدراسية', 'Computer Labs', 'Computer Labs', 'Computer Labs'],
            $text
        );
    }
}

if (!function_exists('ticketSubjectSearchVariants')) {
    /**
     * صيغ بحث بديلة لعنوان البلاغ: البحث بـ«فريق المعامل» يلقى العناوين
     * القديمة المخزنة بـ«الدعم الميداني» والعكس.
     */
    function ticketSubjectSearchVariants(string $q): array
    {
        $pairs = [
            ['الحاسب', 'الحاسوب'],
            ['الحاسوب', 'الحاسب'],
            ['حاسب', 'حاسوب'],
            ['حاسوب', 'حاسب'],
            ['معامل الحاسب الآلي', 'الدعم الميداني'],
            ['معامل الحاسب الآلي', 'فريق المعامل'],
            ['الدعم الميداني', 'معامل الحاسب الآلي'],
            ['الفصول الدراسية', 'فريق القاعات'],
            ['Computer Labs', 'Field Support'],
            ['Field Support', 'Computer Labs'],
        ];
        $variants = [];
        foreach ($pairs as [$from, $to]) {
            if (mb_stripos($q, $from) !== false) {
                $variant = str_ireplace($from, $to, $q);
                if ($variant !== $q && !in_array($variant, $variants, true)) {
                    $variants[] = $variant;
                }
            }
        }
        return $variants;
    }
}

if (!function_exists('ticketDepartmentLabel')) {
    /** اسم القسم بلغة الواجهة، مع تسميات الأكواد القديمة كاحتياط */
    function ticketDepartmentLabel(string $code): string
    {
        $code = trim($code);
        if ($code === '') {
            return '—';
        }
        $lang = function_exists('currentLang') ? currentLang() : 'ar';
        $code = mapTicketDepartmentCode($code);
        foreach (ticketDepartments() as $dept) {
            if (mb_strtolower($dept['code']) === mb_strtolower($code)) {
                return renamedTicketDepartmentLabel(
                    $code, $lang === 'en' ? $dept['en'] : $dept['ar'], $lang
                );
            }
        }
        // أكواد قديمة غير موجودة بالقائمة الحالية (تذاكر سابقة)،
        // بصيغها المختلفة (مسافات/شرطات/حروف كبيرة)
        $arabicLegacy = [
            'قسم القاعات' => 'tickets_team_classrooms',
            'قسم المعامل' => 'tickets_team_labs',
            'قسم المستودعات والمكاتب' => 'tickets_team_warehouses_offices',
            'الكهرباء' => 'tickets_team_electricity',
            'قسم الكهرباء' => 'tickets_team_electricity',
            'الكهرباء والصيانة' => 'tickets_team_electricity',
            'الدعم الميداني (IT)' => 'tickets_team_it_field',
            'الدعم الميداني' => 'tickets_team_it_field',
            'قسم الدعم الميداني' => 'tickets_team_it_field',
            'Field Support (IT)' => 'tickets_team_it_field',
            'Field Support' => 'tickets_team_it_field',
        ];
        if (isset($arabicLegacy[$code]) && function_exists('t')) {
            return t($arabicLegacy[$code]);
        }
        $legacyCode = str_replace([' ', '-'], '_', mb_strtolower($code));
        $legacy = [
            'field_it'    => 'tickets_team_field_it',
            'maintenance' => 'tickets_team_maintenance',
            'software'    => 'tickets_team_software',
            'hardware'    => 'tickets_team_hardware',
            'support'     => 'tickets_team_support',
            'it'          => 'tickets_team_it',
            'network'     => 'tickets_team_network',
            'security'    => 'tickets_team_security',
            'electricity' => 'tickets_team_electricity',
            'classrooms'  => 'tickets_team_classrooms',
            'labs'        => 'tickets_team_labs',
            'warehouses_offices' => 'tickets_team_warehouses_offices',
            'cybersecurity' => 'tickets_team_cybersecurity',
            'cyber_security' => 'tickets_team_cybersecurity',
            'it_field' => 'tickets_team_it_field',
            'field_support' => 'tickets_team_field_it',
            'it_support' => 'tickets_team_it_support',
            'electricity_maintenance' => 'tickets_team_electricity_maintenance',
            'classrooms_team' => 'tickets_team_classrooms',
            'labs_team' => 'tickets_team_labs',
            'warehouse_office' => 'tickets_team_warehouses_offices',
            'warehouses' => 'tickets_team_warehouses_offices',
            'offices' => 'tickets_team_warehouses_offices',
            'classroom' => 'tickets_team_classrooms',
            'lab' => 'tickets_team_labs',
            'warehouse' => 'tickets_team_warehouses_offices',
            'office' => 'tickets_team_warehouses_offices',
        ];
        $key = $legacy[$legacyCode] ?? null;
        if ($key !== null && function_exists('t')) {
            return renamedTicketDepartmentLabel($code, t($key), $lang);
        }
        return $code;
    }
}

if (!function_exists('normalizeTicketDepartmentCodesInText')) {
    /** ملاحظات تاريخية كتبت كود القسم خاماً أو اسمه القديم: تسميته للعرض بس */
    function normalizeTicketDepartmentCodesInText(string $text): string
    {
        $text = renamedDepartmentNamesInText($text);
        return (string)preg_replace_callback(
            '/(القسم:\s*|لقسم\s*\(|إلى:\s*)([A-Za-z][A-Za-z0-9_-]*)/u',
            function ($m) {
                $label = ticketDepartmentLabel($m[2]);
                return $m[1] . ($label !== $m[2] ? $label : $m[2]);
            },
            $text
        );
    }
}

if (!function_exists('ticketDepartmentOptions')) {
    /** خيارات القائمة المنسدلة: code => label بلغة الواجهة */
    function ticketDepartmentOptions(): array
    {
        $lang = function_exists('currentLang') ? currentLang() : 'ar';
        $options = [];
        foreach (ticketDepartments() as $dept) {
            $options[$dept['code']] = renamedTicketDepartmentLabel(
                (string)$dept['code'], $lang === 'en' ? $dept['en'] : $dept['ar'], $lang
            );
        }
        return $options;
    }
}

if (!function_exists('slaPriorityKey')) {
    /** مفتاح الأولوية الرسمي (critical/high/medium/low) من أي صيغة عربية/إنجليزية، أو null */
    function slaPriorityKey(?string $priority): ?string
    {
        $p = mb_strtolower(trim((string)$priority));
        $map = [
            'critical' => 'critical', 'حرجة' => 'critical', 'عالية جداً' => 'critical', 'عالية جدا' => 'critical', 'very high' => 'critical', 'عاجلة' => 'critical', 'urgent' => 'critical',
            'high'     => 'high',     'عالية' => 'high',
            'medium'   => 'medium',   'متوسطة' => 'medium', 'normal' => 'medium',
            'low'      => 'low',      'منخفضة' => 'low', 'منخفض' => 'low',
        ];
        return $map[$p] ?? null;
    }
}

if (!function_exists('slaHoursForPriority')) {
    /** ساعات SLA حسب أولوية التذكرة (عربي/إنجليزي) مع رجوع للإعداد العام */
    function slaHoursForPriority(?string $priority, ?array $settings = null): int
    {
        $s = $settings ?? suiteSettings();
        $fallback = max(1, min(2160, (int)($s['sla_hours'] ?? 24) ?: 24));
        $prioKey = slaPriorityKey($priority);
        if ($prioKey === null) {
            return $fallback;
        }
        $key = 'sla_hours_' . $prioKey;
        $defaults = ['sla_hours_critical' => 4, 'sla_hours_high' => 24, 'sla_hours_medium' => 72, 'sla_hours_low' => 168];
        $val = (int)($s[$key] ?? 0);
        return $val > 0 ? max(1, min(2160, $val)) : $defaults[$key];
    }
}

if (!function_exists('slaDepartmentCodes')) {
    /** أكواد أقسام البلاغات الخمسة التي لها إعداد SLA خاص اختياري */
    function slaDepartmentCodes(): array
    {
        return array_map(
            fn($dept) => (string)$dept['code'],
            defaultTicketDepartments()
        );
    }
}

if (!function_exists('slaSettingKey')) {
    /** مفتاح إعداد SLA لقسم×أولوية: sla_hours_<dept>_<priority> */
    function slaSettingKey(string $department, string $priorityKey): string
    {
        return 'sla_hours_' . $department . '_' . $priorityKey;
    }
}

if (!function_exists('slaHoursForTicket')) {
    /**
     * ساعات SLA لبلاغ بعينه: إعداد القسم×الأولوية الاختياري
     * (sla_hours_<dept>_<priority>، فارغ = غير مضبوط) يسبق قيمة
     * الأولوية العامة. القسم القديم يُرحَّل لقسمه الجديد بنفس
     * خريطة العرض (mapTicketDepartmentCode)، فبلاغ «الدعم
     * الميداني» يأخذ إعداد معامل الحاسب الآلي.
     */
    function slaHoursForTicket(?string $department, ?string $priority, ?array $settings = null): int
    {
        $s = $settings ?? suiteSettings();
        $prioKey = slaPriorityKey($priority);
        $dept = trim((string)$department);
        if ($prioKey !== null && $dept !== '') {
            $code = mapTicketDepartmentCode($dept);
            if (in_array($code, slaDepartmentCodes(), true)) {
                $raw = trim((string)($s[slaSettingKey($code, $prioKey)] ?? ''));
                if ($raw !== '' && is_numeric($raw) && (int)$raw > 0) {
                    return max(1, min(2160, (int)$raw));
                }
            }
        }
        return slaHoursForPriority($priority, $s);
    }
}

if (!function_exists('followupAlertDays')) {
    /**
     * بعد كم يوم بدون تحديث يصير البلاغ المفتوح «يحتاج متابعة»؟
     * إعداد followup_days (افتراضي 3، والمسموح 1..90 يوماً).
     */
    function followupAlertDays(?array $settings = null): int
    {
        $s = $settings ?? suiteSettings();
        $val = (int)($s['followup_days'] ?? 0);
        return $val > 0 ? max(1, min(90, $val)) : 3;
    }
}

if (!function_exists('ticketFollowupEnabled')) {
    /** مفتاح تنبيه المتابعة (الجرس ولوحة التحكم)؛ الشارة والفلتر يبقيان دائماً */
    function ticketFollowupEnabled(?array $settings = null): bool
    {
        $s = $settings ?? suiteSettings();
        return ($s['notify_followup'] ?? '1') === '1';
    }
}

if (!function_exists('ticketFollowupIsOpen')) {
    /**
     * البلاغ «مفتوح» لتنبيه المتابعة = مو مغلق ولا محلول.
     * يشمل Open / In Progress / Escalated وغيرها، ويستبعد Closed / Resolved
     * ومرادفاتها العربية. نفس تعريف SQL في Ticket::followupStaleSql.
     */
    function ticketFollowupIsOpen(?string $status): bool
    {
        // التعريف الموحّد من نموذج البلاغات (يشمل المصعّد وكل صيغ
        // المحلول/المقفل)، عشان يطابق SQL المتابعة والشارة واللوحة
        if (class_exists('Ticket')) {
            return Ticket::isOpenStatus($status);
        }
        $st = mb_strtolower(trim((string)$status));
        return !in_array($st, ['closed', 'resolved', 'مغلقة', 'مغلق', 'مقفل', 'مقفلة', 'تم الحل', 'انحل', 'انحلّت', 'انحلت', 'محلولة', 'محلول'], true);
    }
}

if (!function_exists('ticketFollowupField')) {
    function ticketFollowupField($ticket, string $key)
    {
        if (is_array($ticket)) {
            return $ticket[$key] ?? null;
        }
        if (is_object($ticket)) {
            return $ticket->$key ?? null;
        }
        return null;
    }
}

if (!function_exists('ticketLastActivityAt')) {
    /**
     * آخر نشاط على البلاغ: الأحدث من updated_at وcreated_at.
     * updated_at هو الحقل الموجود الأفضل: يرتفع مع التعليق/تغيير الحالة/
     * الإسناد/تغيير القسم/المرفق/تعليم مكان كمنجز (Ticket model)،
     * وcreated_at بديل للصفوف القديمة اللي ما عندها updated_at.
     * يرجع timestamp أو null إن ما فيه تاريخ صالح.
     */
    function ticketLastActivityAt($ticket): ?int
    {
        $best = null;
        foreach (['updated_at', 'created_at'] as $key) {
            $raw = trim((string)(ticketFollowupField($ticket, $key) ?? ''));
            if ($raw === '' || str_starts_with($raw, '0000-00-00')) {
                continue;
            }
            $ts = strtotime($raw);
            if ($ts !== false && ($best === null || $ts > $best)) {
                $best = $ts;
            }
        }
        return $best;
    }
}

if (!function_exists('ticketFollowupDaysStale')) {
    /** كم يوم كامل مضى من آخر تحديث (0 إن ما فيه تاريخ صالح) */
    function ticketFollowupDaysStale($ticket, ?int $now = null): int
    {
        $last = ticketLastActivityAt($ticket);
        if ($last === null) {
            return 0;
        }
        return max(0, (int)floor((($now ?? time()) - $last) / 86400));
    }
}

if (!function_exists('ticketNeedsFollowup')) {
    /**
     * هل البلاغ يحتاج متابعة؟ مفتوح + آخر تحديث من N يوم أو أكثر.
     * الحد شامل: بلاغ تحدّث قبل N يوم بالضبط يحتاج متابعة.
     */
    function ticketNeedsFollowup($ticket, ?int $days = null, ?int $now = null): bool
    {
        $status = (string)(ticketFollowupField($ticket, 'status') ?? '');
        if (!ticketFollowupIsOpen($status)) {
            return false;
        }
        // المعلّق متوقف عمداً: لا متابعة ولا إحالة أثناء تعليقه
        if (class_exists('Ticket') && Ticket::normalizeStatus($status) === 'On Hold') {
            return false;
        }
        $last = ticketLastActivityAt($ticket);
        if ($last === null) {
            return false;
        }
        $threshold = max(1, min(90, $days ?? followupAlertDays()));
        return (($now ?? time()) - $last) >= $threshold * 86400;
    }
}

if (!function_exists('ticketFollowupRelevantToMe')) {
    /**
     * هل تنبيه متابعة هذا البلاغ يخص المستخدم الحالي؟
     * - مسؤول القاعات/المعامل: كل بلاغات قسمه (العزل يقيّد القائمة أصلاً)،
     *   بما فيها غير المسندة وبلاغات باركود القاعات لمسؤول القاعات.
     * - المدير/المشرف العام: الكل (ضمن نطاق مواقعه).
     * - غيرهم (فني/موظف): البلاغات المسندة له هو فقط.
     * نفس قاعدة SQL في Ticket::followupRelevanceSql.
     */
    function ticketFollowupRelevantToMe($ticket): bool
    {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return false;
        }
        if (function_exists('departmentScopeSection') && departmentScopeSection() !== null) {
            return true;
        }
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        if (in_array($role, ['manager', 'super_admin', 'superadmin'], true)
            || (function_exists('isManager') && isManager())) {
            return true;
        }
        return (int)(ticketFollowupField($ticket, 'assigned_to') ?? 0) === $uid;
    }
}
