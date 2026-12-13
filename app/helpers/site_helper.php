<?php
// app/helpers/site_helper.php
// هوية الموقع: الاسم واسم الجهة والشعار من جدول الإعدادات،
// مع رجوع آمن للسلوك الحالي (SITENAME / النصوص الافتراضية) عند الفراغ أو أي خطأ.

if (!function_exists('siteIdentitySettings')) {
    /** كل إعدادات الهوية دفعة واحدة مع كاش ثابت لكل طلب */
    function siteIdentitySettings(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $cache = [
            'site_name_ar' => '',
            'site_name_en' => '',
            'org_name_ar'  => '',
            'org_name_en'  => '',
            'site_logo'    => '',
        ];
        try {
            if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
                if (!class_exists('Database') && is_file(APPROOT . '/libraries/Database.php')) {
                    require_once APPROOT . '/libraries/Database.php';
                }
                require_once APPROOT . '/models/Setting.php';
            }
            if (class_exists('Setting')) {
                $all = (new Setting())->all();
                foreach (array_keys($cache) as $key) {
                    $cache[$key] = trim((string)($all[$key] ?? ''));
                }
            }
        } catch (Throwable $e) {
            // قاعدة البيانات غير متاحة: تبقى القيم الافتراضية
        }
        return $cache;
    }
}

if (!function_exists('siteIdentityValue')) {
    /** قيمة الهوية بلغة الواجهة الحالية، وإلا باللغة الأخرى، وإلا فارغة */
    function siteIdentityValue(string $arKey, string $enKey): string
    {
        $s = siteIdentitySettings();
        $lang = function_exists('currentLang') ? currentLang() : 'ar';
        $primary  = $lang === 'en' ? ($s[$enKey] ?? '') : ($s[$arKey] ?? '');
        $fallback = $lang === 'en' ? ($s[$arKey] ?? '') : ($s[$enKey] ?? '');
        return $primary !== '' ? $primary : $fallback;
    }
}

if (!function_exists('siteName')) {
    function siteName(): string
    {
        $name = siteIdentityValue('site_name_ar', 'site_name_en');
        if ($name !== '') {
            return $name;
        }
        return defined('SITENAME') && trim((string)SITENAME) !== ''
            ? (string)SITENAME
            : 'نظام إدارة العهد';
    }
}

if (!function_exists('orgName')) {
    /** اسم الجهة/الإدارة، ويرجع لنص الترويسة الافتراضي عند الفراغ */
    function orgName(): string
    {
        $org = siteIdentityValue('org_name_ar', 'org_name_en');
        if ($org !== '') {
            return $org;
        }
        return function_exists('t') ? t('reports_department') : 'إدارة العهد والأصول التقنية — قسم الدعم الفني';
    }
}

if (!function_exists('hasCustomOrgName')) {
    function hasCustomOrgName(): bool
    {
        return siteIdentityValue('org_name_ar', 'org_name_en') !== '';
    }
}

if (!function_exists('siteLogoDir')) {
    /** مجلد الشعار داخل public/uploads/logo */
    function siteLogoDir(): string
    {
        $publicDir = defined('PUBLICROOT')
            ? rtrim(PUBLICROOT, '/\\')
            : (defined('APPROOT') ? dirname(APPROOT) . '/public' : dirname(__DIR__, 2) . '/public');
        return $publicDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'logo' . DIRECTORY_SEPARATOR;
    }
}

if (!function_exists('siteLogoFile')) {
    /** اسم ملف الشعار المحفوظ بعد التحقق من صيغته، أو فارغ */
    function siteLogoFile(): string
    {
        $file = basename(siteIdentitySettings()['site_logo'] ?? '');
        return preg_match('/^logo_[a-f0-9]+\.(png|jpg|webp)$/', $file) ? $file : '';
    }
}

if (!function_exists('siteLogoUrl')) {
    /** رابط الشعار مع كسر الكاش، أو null لو ما فيه شعار أو الملف مفقود */
    function siteLogoUrl(): ?string
    {
        $file = siteLogoFile();
        if ($file === '') {
            return null;
        }
        $path = siteLogoDir() . $file;
        if (!is_file($path)) {
            return null;
        }
        $urlRoot = defined('URLROOT') ? rtrim(URLROOT, '/') : '';
        return ($urlRoot !== '' ? $urlRoot . '/' : '') . 'uploads/logo/' . rawurlencode($file)
            . '?t=' . filemtime($path);
    }
}
