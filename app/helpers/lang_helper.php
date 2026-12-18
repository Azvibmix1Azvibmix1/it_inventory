<?php
// app/helpers/lang_helper.php
// أساس تعدد اللغات: عربي (افتراضي) / إنجليزي

if (!function_exists('currentLang')) {
    function currentLang(): string
    {
        $lang = $_SESSION['lang'] ?? ($_COOKIE['lang'] ?? 'ar');
        return in_array($lang, ['ar', 'en'], true) ? $lang : 'ar';
    }
}

if (!function_exists('langDir')) {
    function langDir(): string
    {
        return currentLang() === 'ar' ? 'rtl' : 'ltr';
    }
}

if (!function_exists('otherLang')) {
    function otherLang(): string
    {
        return currentLang() === 'ar' ? 'en' : 'ar';
    }
}

if (!function_exists('langStrings')) {
    function langStrings(string $lang): array
    {
        static $cache = [];
        if (!isset($cache[$lang])) {
            $file = (defined('APPROOT') ? APPROOT : dirname(__DIR__)) . '/lang/' . $lang . '.php';
            $data = is_file($file) ? require $file : [];
            $cache[$lang] = is_array($data) ? $data : [];
        }
        return $cache[$lang];
    }
}

if (!function_exists('t')) {
    function t(string $key, array $params = []): string
    {
        $strings = langStrings(currentLang());
        $text = $strings[$key] ?? (langStrings('ar')[$key] ?? $key);
        foreach ($params as $name => $value) {
            $text = str_replace('{' . $name . '}', (string)$value, $text);
        }
        return $text;
    }
}

if (!function_exists('langSwitchUrl')) {
    /** رابط الصفحة الحالية مع تبديل اللغة، مع الحفاظ على باقي باراميترات GET */
    function langSwitchUrl(): string
    {
        $params = $_GET;
        $route = (string)($params['page'] ?? 'dashboard/index');
        unset($params['page']);
        $params['lang'] = otherLang();
        return function_exists('url') ? url($route, $params) : 'index.php?' . http_build_query(['page' => $route] + $params);
    }
}

// تبديل اللغة عبر ?lang=ar|en — ينحفظ بالجلسة وكوكي 30 يوم
if (isset($_GET['lang']) && in_array($_GET['lang'], ['ar', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
    if (!headers_sent()) {
        setcookie('lang', $_GET['lang'], [
            'expires'  => time() + 30 * 24 * 60 * 60,
            'path'     => '/',
            // Secure على https بس عشان ما تنكسر على XAMPP المحلي،
            // وHttpOnly لأن ما فيه سكربت يقرأ هذي الكوكي
            'secure'   => function_exists('isHttpsRequest') && isHttpsRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE['lang'] = $_GET['lang'];
}
