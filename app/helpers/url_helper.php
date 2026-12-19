<?php
// app/helpers/url_helper.php
//
// روابط نظيفة (Pretty URLs):
//   https://itinventory.freehosting.dev/login
//   http://localhost/it_inventory/login
// بدل:
//   https://itinventory.freehosting.dev/public/index.php?page=login
//
// URLROOT في config.php صار عنوان الموقع نفسه بدون /public:
//   InfinityFree: https://itinventory.freehosting.dev
//   XAMPP:        http://localhost/it_inventory
// ولو URLROOT القديم لسه آخره /public يتنظّف تلقائياً هنا.
//
// الرابط القديم index.php?page=... يبقى شغالاً: طلبات GET تتحوّل 301
// للرابط النظيف، وطلبات POST تُنفّذ مثل ما هي بدون تحويل.
//
// لو الاستضافة ما تدعم mod_rewrite: خلّي PRETTY_URLS = false في
// config.php وارجع بـ URLROOT لصيغة .../public القديمة.

if (!function_exists('prettyUrlsEnabled')) {
    function prettyUrlsEnabled(): bool
    {
        return !defined('PRETTY_URLS') || (bool) PRETTY_URLS;
    }
}

if (!function_exists('siteBaseUrl')) {
    /**
     * عنوان الموقع الأساسي بدون /public وبدون /index.php.
     * مثال: https://itinventory.freehosting.dev
     *       http://localhost/it_inventory
     */
    function siteBaseUrl(): string
    {
        $base = defined('URLROOT') ? trim((string) URLROOT) : '';
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
            $base = $scheme . '://' . $host . siteBasePath();
        }
        $base = rtrim($base, '/');
        // تنظيف الصيغة القديمة: .../public/index.php أو .../public
        $base = preg_replace('#/index\.php$#i', '', $base) ?? $base;
        $base = preg_replace('#/public$#i', '', $base) ?? $base;
        return rtrim($base, '/');
    }
}

if (!function_exists('siteBasePath')) {
    /**
     * مسار الموقع داخل النطاق، من الطلب الحالي نفسه:
     *   استضافة على الجذر: ''            (الرابط /login)
     *   XAMPP بمجلد:       '/it_inventory' (الرابط /it_inventory/login)
     * يشتغل مهما كان اسم المجلد، بدون كتابته يدوياً بأي مكان.
     */
    function siteBasePath(): string
    {
        // مسار URLROOT هو المرجع (بعد شيل /public القديمة)،
        // وSCRIPT_NAME احتياط لو URLROOT غير معرّف
        if (defined('URLROOT') && trim((string) URLROOT) !== '') {
            $path = (string) (parse_url(trim((string) URLROOT), PHP_URL_PATH) ?? '');
            $path = preg_replace('#/index\.php$#i', '', rtrim($path, '/')) ?? $path;
            $path = preg_replace('#/public$#i', '', $path) ?? $path;
            $path = '/' . trim($path, '/');
            return $path === '/' ? '' : $path;
        }
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        // SCRIPT_NAME بعد إعادة الكتابة يكون .../public/index.php غالباً
        $dir = preg_replace('#/(?:public/)?[^/]+\.php$#i', '', $script) ?? '';
        $dir = '/' . trim($dir, '/');
        return $dir === '/' ? '' : $dir;
    }
}

if (!function_exists('url')) {
    /**
     * رابط صفحة داخل الموقع.
     * url('login')                      => /login  أو  /it_inventory/login
     * url('qr/classroom', ['id' => 5])  => /qr/classroom?id=5
     */
    function url(string $route = '', array $params = []): string
    {
        // شبكة أمان: مسار قديم فيه باراميترات ملزوقة مثل
        // 'tickets/index&followup=1' أو 'tickets/show?id=5' ينفصل هنا
        // ويمر كباراميترات، عشان يشتغل بالروابط النظيفة وبالاحتياطية.
        // الباراميترات الصريحة بـ $params لها الأولوية عند التعارض.
        if (str_contains($route, '&') || str_contains($route, '?')) {
            $parts = preg_split('/[?&]/', $route, 2) ?: [$route];
            $route = (string) $parts[0];
            $inline = [];
            parse_str(str_replace('&amp;', '&', (string) ($parts[1] ?? '')), $inline);
            $params = array_merge($inline, $params);
        }
        $route = trim(str_replace('\\', '/', $route), '/');
        $query = $params !== [] ? http_build_query($params) : '';

        if (!prettyUrlsEnabled()) {
            $root = defined('URLROOT') ? rtrim((string) URLROOT, '/') : siteBasePath();
            $link = $root . '/index.php?page=' . $route;
            return $query !== '' ? $link . '&' . $query : $link;
        }

        $link = siteBasePath() . '/' . $route;
        return $query !== '' ? $link . '?' . $query : $link;
    }
}

if (!function_exists('absoluteUrl')) {
    /** رابط كامل للنطاقات الخارجية: باركود القاعة، روابط البريد. */
    function absoluteUrl(string $route = '', array $params = []): string
    {
        // نفس فصل الباراميترات الملزوقة بالمسار مثل url() فوق
        if (str_contains($route, '&') || str_contains($route, '?')) {
            $parts = preg_split('/[?&]/', $route, 2) ?: [$route];
            $route = (string) $parts[0];
            $inline = [];
            parse_str(str_replace('&amp;', '&', (string) ($parts[1] ?? '')), $inline);
            $params = array_merge($inline, $params);
        }
        $route = trim(str_replace('\\', '/', $route), '/');
        $query = $params !== [] ? http_build_query($params) : '';

        if (!prettyUrlsEnabled()) {
            $link = siteBaseUrl() . '/public/index.php?page=' . $route;
            return $query !== '' ? $link . '&' . $query : $link;
        }

        $link = siteBaseUrl() . '/' . $route;
        return $query !== '' ? $link . '?' . $query : $link;
    }
}

if (!function_exists('assetUrl')) {
    /**
     * ملف ثابت داخل public: css/js/img/uploads.
     * assetUrl('css/app.css?V=25') => /css/app.css?V=25
     * (قاعدة .htaccess بالجذر توصّله لـ public/css/app.css)
     */
    function assetUrl(string $path): string
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if (!prettyUrlsEnabled()) {
            $root = defined('URLROOT') ? rtrim((string) URLROOT, '/') : siteBasePath() . '/public';
            return $root . '/' . $path;
        }
        return siteBasePath() . '/' . $path;
    }
}

if (!function_exists('avatarUrl')) {
    /**
     * رابط الصورة الشخصية أو null لو ما فيه صورة فعلية على القرص،
     * عشان العرض يرجع للحرف الأول/الافتراضية بدل أيقونة مكسورة.
     * القيمة المخزنة ممكن تكون اسم ملف بس أو مساراً قديماً مثل
     * uploads/avatars/x.jpg أو public/uploads/avatars/x.jpg؛
     * ناخذ اسم الملف ونبني الرابط بـ assetUrl() دائماً، لأن بناءه
     * من URLROOT الخام يضاعف /public لو الرابط القديم آخره /public
     * (قاعدة الجذر تعيد الكتابة لـ public/ فيصير public/public/...)
     * وينقص مجلد الموقع على localhost لو URLROOT بدون المجلد.
     */
    function avatarUrl(?string $raw): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        if (preg_match('#^(?:https?:)?//#i', $raw) || str_starts_with($raw, 'data:')) {
            return $raw;
        }
        $pathOnly = (string) (parse_url(str_replace('\\', '/', $raw), PHP_URL_PATH) ?? $raw);
        $file = basename($pathOnly);
        if ($file === '' || $file === 'default.png') {
            return null;
        }
        $publicDir = defined('PUBLICROOT')
            ? rtrim((string) PUBLICROOT, '/\\')
            : (defined('APPROOT') ? dirname(APPROOT) . '/public' : '');
        if ($publicDir === '') {
            return null;
        }
        $fullPath = $publicDir . '/uploads/avatars/' . $file;
        if (!is_file($fullPath)) {
            return null;
        }
        return assetUrl('uploads/avatars/' . rawurlencode($file)) . '?t=' . filemtime($fullPath);
    }
}

if (!function_exists('cleanLegacyUrl')) {
    /**
     * يحوّل رابطاً قديماً لصيغته النظيفة، ويترك أي رابط ثاني مثل ما هو:
     *   index.php?page=tickets/show&id=5        => /tickets/show?id=5
     *   /it_inventory/public/index.php?page=login => /it_inventory/login
     *   https://host/public/css/app.css          => https://host/css/app.css
     * الروابط الخارجية لنطاقات ثانية ما تنلمس.
     */
    function cleanLegacyUrl(string $link): string
    {
        if (!prettyUrlsEnabled() || $link === '') {
            return $link;
        }

        $trimmed = trim($link);
        // روابط خاصة ما تنلمس
        if (preg_match('#^(?:mailto:|tel:|javascript:|data:|\#)#i', $trimmed)) {
            return $link;
        }

        $basePath = siteBasePath();
        $baseUrl = siteBaseUrl();
        $baseHost = strtolower((string) (parse_url($baseUrl, PHP_URL_HOST) ?? ''));

        // فصل الجزء بعد # عشان يبقى مثل ما هو
        $fragment = '';
        $hashPos = strpos($trimmed, '#');
        if ($hashPos !== false) {
            $fragment = substr($trimmed, $hashPos);
            $trimmed = substr($trimmed, 0, $hashPos);
        }

        // رابط مطلق: نقبله بس لو نطاقه نطاق موقعنا
        $isAbsolute = (bool) preg_match('#^[a-z][a-z0-9+.-]*://#i', $trimmed);
        if ($isAbsolute) {
            $host = strtolower((string) (parse_url($trimmed, PHP_URL_HOST) ?? ''));
            if ($baseHost === '' || $host !== $baseHost) {
                return $link;
            }
            $path = (string) (parse_url($trimmed, PHP_URL_PATH) ?? '/');
            $query = parse_url($trimmed, PHP_URL_QUERY);
            $trimmed = $path . ($query !== null && $query !== '' ? '?' . $query : '');
        }

        // فصل الاستعلام عن المسار
        $query = '';
        $qPos = strpos($trimmed, '?');
        if ($qPos !== false) {
            $query = substr($trimmed, $qPos + 1);
            $trimmed = substr($trimmed, 0, $qPos);
        }
        $path = str_replace('\\/', '/', $trimmed);

        // شيل بادئة مجلد الموقع و/public من المسار إن وجدت
        $rel = $path;
        if ($basePath !== '' && ($rel === $basePath || str_starts_with($rel, $basePath . '/'))) {
            $rel = substr($rel, strlen($basePath));
        }
        $rel = '/' . ltrim($rel, '/');
        if ($rel === '/public' || str_starts_with($rel, '/public/')) {
            $rel = substr($rel, strlen('/public'));
            $rel = $rel === '' ? '/' : $rel;
        }

        // صيغة قديمة: index.php?page=route&باقي
        // الباقي يبقى حرفياً مثل ما هو، عشان روابط الجافاسكربت
        // اللي فيها ${...} أو تجميع نصوص ما تنكسر بإعادة الترميز
        if (preg_match('#(?:^|/)index\.php$#i', $rel)) {
            $route = '';
            $rest = '';
            if (preg_match('/^page=([^&]+)(?:&(?:amp;)?(.*))?$/s', $query, $m)) {
                $route = trim(str_replace('\\/', '/', urldecode($m[1])), '/');
                $rest = (string) ($m[2] ?? '');
            } elseif ($query !== '' && !str_contains($query, '${')) {
                $params = [];
                parse_str(str_replace('&amp;', '&', $query), $params);
                $route = trim(str_replace('\\', '/', (string) ($params['page'] ?? '')), '/');
                unset($params['page']);
                $rest = $params !== [] ? http_build_query($params) : '';
            }
            $clean = $basePath . '/' . $route;
            if ($rest !== '') {
                $clean .= '?' . $rest;
            }
            return ($isAbsolute ? $baseUrl . substr($clean, strlen($basePath)) : $clean) . $fragment;
        }

        // مسار نظيف أصلاً أو ملف ثابت: يكفي شيل /public وبادئة المجلد المكررة
        if ($isAbsolute) {
            $clean = $baseUrl . $rel;
        } elseif (str_starts_with($path, '/')) {
            $clean = $basePath . $rel;
        } else {
            // نسبي مثل css/app.css أو uploads/...: يصير من جذر الموقع
            // عشان يشتغل من أي صفحة مهما كان عمق رابطها
            $clean = $basePath . $rel;
        }
        if ($query !== '') {
            $clean .= '?' . $query;
        }
        return $clean . $fragment;
    }
}

if (!function_exists('isInternalUrl')) {
    /** هل الرابط داخلي وآمن للتوجيه إليه؟ يقبل النظيف والقديم. */
    function isInternalUrl(string $link): bool
    {
        $link = trim($link);
        if ($link === '' || str_starts_with($link, '//')) {
            return false;
        }
        if (str_starts_with($link, 'index.php')) {
            return true;
        }
        $basePath = siteBasePath();
        if ($basePath !== '') {
            return $link === $basePath || str_starts_with($link, $basePath . '/');
        }
        // على جذر النطاق: مسار يبدأ بـ / واحد وبدون نطاق
        return (bool) preg_match('#^/[A-Za-z0-9_]#', $link);
    }
}

if (!function_exists('rewriteLegacyUrlsInOutput')) {
    /**
     * شبكة أمان مركزية: الصفحات القديمة تولّد روابط index.php?page=...
     * بمئات الأماكن. بدل تعديل كل ملف، نحوّلها هنا وقت الإخراج فقط،
     * في HTML وJSON وسكربتات الصفحة (fetch وlocation.href).
     * ملفات التصدير والتنزيل ما تنلمس (نوع المحتوى يفحص أولاً).
     */
    function rewriteLegacyUrlsInOutput(string $html): string
    {
        if (!prettyUrlsEnabled() || $html === '') {
            return $html;
        }
        if (strpos($html, 'index.php?page=') === false && strpos($html, '/public/') === false) {
            return $html;
        }

        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Type:') === 0) {
                $type = strtolower(trim(substr($header, strlen('Content-Type:'))));
                if (!str_contains($type, 'text/html') && !str_contains($type, 'application/json')
                    && !str_contains($type, 'text/plain')) {
                    return $html;
                }
            }
            if (stripos($header, 'Content-Disposition:') === 0) {
                return $html;
            }
        }

        // روابط مقتبسة بصيغة قديمة: href/action/src/fetch/location/data-*
        $html = preg_replace_callback(
            '~(?P<q>["\'`])(?P<link>(?:[a-z][a-z0-9+.-]*://[^"\'`\s<>]*?|/[^"\'`\s<>]*?|)(?:public/)?index\.php\?page=[^"\'`\s<>]*?)(?P=q)~i',
            static function (array $m): string {
                return $m['q'] . cleanLegacyUrl($m['link']) . $m['q'];
            },
            $html
        ) ?? $html;

        // ملفات ثابتة برابط فيه /public/ زايدة (URLROOT القديم)
        $basePath = siteBasePath();
        $pairs = [];
        $oldAbsolute = siteBaseUrl() . '/public/';
        $pairs[$oldAbsolute] = siteBaseUrl() . '/';
        if ($basePath !== '') {
            $pairs[$basePath . '/public/'] = $basePath . '/';
        }
        $pairs['"/public/'] = '"/';
        $pairs["'/public/"] = "'/";
        foreach ($pairs as $from => $to) {
            // بس مسارات الملفات الثابتة المعروفة، مو أي نص بالصفحة
            $html = preg_replace(
                '~' . preg_quote($from, '~') . '(?=(?:css|js|img|uploads)/)~',
                $to,
                $html
            ) ?? $html;
        }

        return $html;
    }
}
