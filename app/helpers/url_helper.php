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

if (!function_exists('qrEncodedUrlIsLocalOrPrivate')) {
    /**
     * هل الرابط اللي داخل QR على عنوان محلي/خاص/داخلي ما يوصل له
     * جوال برّا هالجهاز أو الشبكة؟ (localhost، 127.x، عناوين الشبكة
     * الداخلية مثل 192.168.x و10.x، نطاقات .local/.internal، اسم
     * جهاز بدون نطاق، أو رابط نسبي بدون عنوان أصلاً.)
     *
     * هذي للتحذير قبل الطباعة بس، ومو بديل عن securityIsLocalHost()
     * حق قرارات الأمان (HTTPS وغيره) — ما توسّعها ولا تغيّرها.
     */
    function qrEncodedUrlIsLocalOrPrivate(?string $encodedUrl): bool
    {
        $encodedUrl = trim((string) $encodedUrl);
        if ($encodedUrl === '') {
            return false; // ما فيه QR أصلاً
        }

        $host = parse_url($encodedUrl, PHP_URL_HOST);
        if (!is_string($host) || trim($host) === '') {
            // رابط نسبي داخل QR ما يفتح من كاميرا الجوال كرابط موقع
            return true;
        }
        $host = rtrim(strtolower(trim($host, '[]')), '.');
        if ($host === '') {
            return true;
        }

        // فحص عنوان IPv4 كرقم 32 بت (يشمل الصيغ المختصرة مثل 127.1)
        $isPrivateIpv4 = static function (int $ip): bool {
            $a = ($ip >> 24) & 0xff;
            $b = ($ip >> 16) & 0xff;
            return $a === 0                              // 0.0.0.0/8
                || $a === 10                             // 10.0.0.0/8
                || $a === 127                            // 127.0.0.0/8
                || ($a === 100 && $b >= 64 && $b <= 127) // 100.64.0.0/10
                || ($a === 169 && $b === 254)            // 169.254.0.0/16
                || ($a === 172 && $b >= 16 && $b <= 31)  // 172.16.0.0/12
                || ($a === 192 && $b === 168)            // 192.168.0.0/16
                || ($a === 198 && ($b === 18 || $b === 19)) // 198.18.0.0/15
                || $a >= 240;                            // محجوز/بث
        };

        // IPv6: ::1 و:: والعناوين المحلية/الخاصة، والمدمج فيه IPv4
        if (str_contains($host, ':')) {
            // AF_INET6 من إضافة sockets ومو مضمونة على XAMPP،
            // فبدونها نفحص الصيغة النصية بدل ما نطيح بخطأ
            $packed = defined('AF_INET6') ? @inet_pton(AF_INET6, $host) : false;
            if ($packed === false || strlen($packed) !== 16) {
                if (preg_match('/^[0-9a-f:.]+$/', $host) !== 1) {
                    return true; // عنوان مو مفهوم = مو عنوان استضافة عام
                }
                if (in_array($host, ['::', '::1'], true)
                    || preg_match('/^f[cd][0-9a-f]{0,2}:/', $host) === 1
                    || preg_match('/^fe[89ab][0-9a-f]:/', $host) === 1
                    || preg_match('/^2001:0?db8:/', $host) === 1) {
                    return true;
                }
                if (preg_match('/^::(?:ffff:)?(\d+)\.(\d+)\.(\d+)\.(\d+)$/', $host, $m) === 1) {
                    return $isPrivateIpv4(((int) $m[1] << 24) | ((int) $m[2] << 16)
                        | ((int) $m[3] << 8) | (int) $m[4]);
                }
                if (preg_match('/^::ffff:([0-9a-f]{1,4}):([0-9a-f]{1,4})$/', $host, $m) === 1) {
                    return $isPrivateIpv4(((int) hexdec($m[1]) << 16) | (int) hexdec($m[2]));
                }
                return false;
            }
            $bytes = array_values(unpack('C16', $packed) ?: []);
            $headZero = static fn(int $n): bool => array_slice($bytes, 0, $n) === array_fill(0, $n, 0);
            if ($headZero(15) && $bytes[15] <= 1) {
                return true; // :: و ::1
            }
            if (($bytes[0] & 0xfe) === 0xfc) {
                return true; // fc00::/7 عناوين خاصة
            }
            if ($bytes[0] === 0xfe && ($bytes[1] & 0xc0) === 0x80) {
                return true; // fe80::/10 رابط محلي
            }
            if ($bytes[0] === 0x20 && $bytes[1] === 0x01 && $bytes[2] === 0x0d && $bytes[3] === 0xb8) {
                return true; // 2001:db8::/32 توثيق/محجوز
            }
            if ($headZero(10) && $bytes[10] === 0xff && $bytes[11] === 0xff) {
                $v4 = ($bytes[12] << 24) | ($bytes[13] << 16) | ($bytes[14] << 8) | $bytes[15];
                return $isPrivateIpv4($v4); // ::ffff:192.168.x.x
            }
            if ($headZero(12)) {
                $v4 = ($bytes[12] << 24) | ($bytes[13] << 16) | ($bytes[14] << 8) | $bytes[15];
                return $isPrivateIpv4($v4); // ::192.168.x.x
            }
            return false;
        }

        // IPv4 بصيغه: 192.168.1.5 أو 127.1 أو رقم واحد أو hex
        if (preg_match('/^(?:0x[0-9a-f]+|\d+)(?:\.(?:0x[0-9a-f]+|\d+)){0,3}$/', $host) === 1) {
            $parts = array_map(
                static fn(string $p): int => str_starts_with($p, '0x')
                    ? (int) hexdec($p)
                    : (preg_match('/^0[0-7]+$/', $p) === 1 ? (int) octdec($p) : (int) $p),
                explode('.', $host)
            );
            $count = count($parts);
            $lastMax = [1 => 0xffffffff, 2 => 0xffffff, 3 => 0xffff, 4 => 0xff][$count];
            foreach ($parts as $i => $part) {
                if ($part > ($i === $count - 1 ? $lastMax : 0xff)) {
                    return true; // رقم مو عنوان عام صالح
                }
            }
            $ip = $parts[$count - 1];
            for ($i = 0; $i < $count - 1; $i++) {
                $ip |= $parts[$i] << (24 - 8 * $i);
            }
            return $isPrivateIpv4($ip);
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }
        foreach (['.local', '.localdomain', '.internal', '.intranet', '.lan',
                  '.home.arpa', '.home', '.corp', '.mail', '.test', '.example', '.invalid', '.arpa'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }
        // اسم جهاز/شبكة داخلية بدون نطاق عام: xampp-pc، intranet
        return !str_contains($host, '.');
    }
}

if (!function_exists('localQrWarningHtml')) {
    /**
     * تحذير شاشة بس (ما ينطبع أبداً) يظهر فقط لو رابط الـ QR الفعلي
     * محلي/خاص/داخلي، ويقول اطبع من الاستضافة. بدون رابط ($encodedUrl
     * = null) يفحص عنوان الموقع الأساسي، ورابط فاضي = ما فيه QR فلا
     * تحذير. على الاستضافة العامة يرجع نصاً فاضياً.
     */
    function localQrWarningHtml(?string $encodedUrl = null, string $extraClass = ''): string
    {
        $encodedUrl = $encodedUrl === null ? siteBaseUrl() : trim($encodedUrl);
        if ($encodedUrl === '' || !qrEncodedUrlIsLocalOrPrivate($encodedUrl)) {
            return '';
        }

        $host = parse_url($encodedUrl, PHP_URL_HOST);
        $host = is_string($host) && trim($host) !== '' ? trim($host, '[]') : $encodedUrl;

        $title = function_exists('t') ? t('qr_local_warning_title') : '';
        if ($title === '' || $title === 'qr_local_warning_title') {
            $title = 'تنبيه: رابط رمز QR هذا محلي';
        }
        $body = function_exists('t') ? t('qr_local_warning_body', ['host' => $host]) : '';
        if ($body === '' || $body === 'qr_local_warning_body') {
            $body = 'يشير الرابط الموجود داخل الباركود إلى عنوان محلي أو داخلي ({host})، '
                . 'فلن يفتح من هاتف خارج هذا الجهاز أو الشبكة. لا تطبع هذه النسخة أو تلصقها؛ '
                . 'افتح الموقع من الاستضافة واطبع رمز QR من هناك.';
            $body = str_replace('{host}', $host, $body);
        }

        $extraClass = trim((string) preg_replace('/[^A-Za-z0-9 _-]/', '', $extraClass));
        $class = 'local-qr-warning no-print d-print-none' . ($extraClass !== '' ? ' ' . $extraClass : '');

        return '<style>@media print{.local-qr-warning{display:none!important}}</style>'
            . '<div class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" role="alert"'
            . ' style="background:#fff3cd;border:1.5px solid #d9a400;color:#664d03;'
            . 'border-radius:10px;padding:10px 14px;margin:12px 0;line-height:1.7;'
            . 'font-size:14px;text-align:start">'
            . '<strong>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong> '
            . htmlspecialchars($body, ENT_QUOTES, 'UTF-8')
            . '</div>';
    }
}
