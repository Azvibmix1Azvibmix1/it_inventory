<?php
// app/helpers/security_helper.php
//
// ترويسات أمان + كوكي جلسة آمن + تحويل HTTPS مشروط + تجديد معرّف الجلسة.
// يُحمّل قبل session_helper (وهو نفسه يستدعيه) عشان تنضبط الكوكي
// والترويسات قبل بدء الجلسة وقبل أي إخراج.
//
// التوافق المقصود:
// - XAMPP على http://localhost يبقى شغال: لا تحويل HTTPS ولا Secure
//   ولا HSTS إلا إذا الطلب https فعلياً أو الإعدادات تقول إن الموقع https.
// - InfinityFree على https: كوكي Secure + HSTS + تحويل http إلى https
//   لنفس النطاق المعرّف في URLROOT.
// - CSP تسمح بالسكربتات والتنسيقات الداخلية الموجودة فعلياً بالموقع
//   (inline scripts/styles و onclick) وبالـ CDN المستخدمة، وتمنع
//   التأطير والكائنات وأي مصدر خارجي ثاني.

if (!function_exists('isHttpsRequest')) {
    /**
     * هل الطلب الحالي https؟ يشمل حالة بروكسي/استضافة تنهي TLS
     * وتمرر الطلب داخلياً http مع X-Forwarded-Proto: https
     * (بدونها يصير تحويل HTTPS حلقة لا نهائية على بعض الاستضافات).
     */
    function isHttpsRequest(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') {
            return true;
        }
        $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        if ($forwardedProto === 'https') {
            return true;
        }
        if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
            return true;
        }
        return false;
    }
}

if (!function_exists('securityRequestHost')) {
    /** اسم المضيف من الطلب بدون المنفذ، أو '' لو شكله مو صالح. */
    function securityRequestHost(): string
    {
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return '';
        }
        if (str_starts_with($host, '[')) {
            // IPv6 مثل [::1]:8080
            $end = strpos($host, ']');
            return $end === false ? '' : substr($host, 0, $end + 1);
        }
        $host = explode(':', $host)[0];
        return preg_match('/^[a-z0-9.-]+$/i', $host) ? strtolower($host) : '';
    }
}

if (!function_exists('securityIsLocalHost')) {
    function securityIsLocalHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));
        return $host === 'localhost'
            || $host === '::1'
            || str_starts_with($host, '127.')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.test');
    }
}

if (!function_exists('forceHttpsEnabled')) {
    /**
     * تحويل http إلى https يشتغل فقط لو:
     * - FORCE_HTTPS معرّفة صراحة في config.php (true تشغّل، false تطفي)، أو
     * - URLROOT نفسه https على نطاق حقيقي (إعداد الاستضافة)،
     * فنسخة XAMPP المحلية (URLROOT http://localhost/...) ما تتأثر أبداً.
     */
    function forceHttpsEnabled(): bool
    {
        if (defined('FORCE_HTTPS')) {
            return (bool)FORCE_HTTPS;
        }
        if (defined('URLROOT')) {
            $urlRoot = trim((string)URLROOT);
            if (strtolower((string)parse_url($urlRoot, PHP_URL_SCHEME)) === 'https') {
                $urlHost = strtolower((string)parse_url($urlRoot, PHP_URL_HOST));
                return $urlHost !== '' && !securityIsLocalHost($urlHost);
            }
        }
        return false;
    }
}

if (!function_exists('maybeRedirectToHttps')) {
    function maybeRedirectToHttps(): void
    {
        if (php_sapi_name() === 'cli' || headers_sent() || isHttpsRequest() || !forceHttpsEnabled()) {
            return;
        }

        $host = securityRequestHost();
        if ($host === '') {
            return;
        }

        $explicitForce = defined('FORCE_HTTPS') && (bool)FORCE_HTTPS;

        // نسخة محلية شغالة بإعدادات الاستضافة المنسوخة: لا نسرق الطلب
        // ونحوّله لنطاق الاستضافة ولا لـ https://localhost بدون شهادة.
        if (!$explicitForce && securityIsLocalHost($host)) {
            return;
        }
        if (!$explicitForce && defined('URLROOT')) {
            $urlHost = strtolower((string)parse_url(trim((string)URLROOT), PHP_URL_HOST));
            if ($urlHost !== '' && $host !== $urlHost) {
                return;
            }
        }

        // المنفذ: نشيل 80، ونبقي أي منفذ مخصص مثل ما هو
        $port = '';
        $rawHost = trim((string)($_SERVER['HTTP_HOST'] ?? ''));
        if (preg_match('/:(\d+)$/', $rawHost, $m) && $m[1] !== '80' && $m[1] !== '443') {
            $port = ':' . $m[1];
        }

        $uri = (string)($_SERVER['REQUEST_URI'] ?? '/');
        if ($uri === '' || $uri[0] !== '/' || str_starts_with($uri, '//')) {
            $uri = '/';
        }

        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        // 307 يحافظ على طريقة الطلب وبيانات POST، و301 للروابط العادية
        header('Location: https://' . $host . $port . $uri, true, in_array($method, ['GET', 'HEAD'], true) ? 301 : 307);
        exit;
    }
}

if (!function_exists('sendSecurityHeaders')) {
    function sendSecurityHeaders(): void
    {
        static $sent = false;
        if ($sent || php_sapi_name() === 'cli' || headers_sent()) {
            return;
        }
        $sent = true;

        $https = isHttpsRequest();

        // CSP مبنية على ما يستخدمه الموقع فعلياً:
        // - Bootstrap/Flatpickr/Chart.js من jsdelivr، Font Awesome و
        //   qrcodejs من cdnjs، قارئ QR (html5-qrcode) من unpkg،
        //   خط Cairo من Google Fonts، صور QR من api.qrserver.com،
        //   وصورة placeholder في الهيدر القديم.
        // - 'unsafe-inline' للسكربت والتنسيق ضرورية حالياً: عشرات
        //   الصفحات فيها <script>/<style> داخلية ومعالجات onclick،
        //   وبدونها تنكسر الواجهة والطباعة. تشديدها لاحقاً يحتاج
        //   نقل السكربتات الداخلية لملفات أو nonce لكل وسم.
        // - data:/blob: للصور: صورة أفاتار SVG الافتراضية ومعاينة
        //   الصور المرفوعة قبل الحفظ (URL.createObjectURL).
        $csp = [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://unpkg.com",
            "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com",
            "font-src 'self' data: https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.gstatic.com",
            "img-src 'self' data: blob: https://api.qrserver.com https://via.placeholder.com",
            "connect-src 'self'",
            "media-src 'self' blob:",
            "worker-src 'self' blob:",
            "manifest-src 'self'",
            "object-src 'none'",
            "frame-src 'none'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];
        if ($https) {
            // على https فقط: على http المحلي كانت بترقّي ملفات
            // XAMPP المحلية إلى https فتنكسر.
            $csp[] = 'upgrade-insecure-requests';
        }

        header('Content-Security-Policy: ' . implode('; ', $csp));
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        // الكاميرا مسموحة لنفس الموقع (مسح QR بالجرد)، والباقي مقفل
        header('Permissions-Policy: camera=(self), microphone=(), geolocation=(), payment=(), usb=(), serial=(), bluetooth=(), magnetometer=(), gyroscope=(), accelerometer=(), midi=(), display-capture=()');
        header('Cross-Origin-Opener-Policy: same-origin-allow-popups');
        header('X-Permitted-Cross-Domain-Policies: none');

        if ($https) {
            // HSTS على ردود https فقط، وبدون preload (قرار لا رجعة فيه تقريباً)
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

if (!function_exists('secureSessionStart')) {
    /**
     * بدء الجلسة بكوكي HttpOnly + SameSite=Lax، وSecure فقط على https
     * (لو فعّلناها على http المحلي المتصفح يرفض الكوكي وينكسر الدخول).
     * Lax وليس Strict عشان روابط الموقع من البريد ومسح باركود القاعة
     * توصل والجلسة معها، وLax يمنع إرسال الكوكي مع POST من موقع ثاني.
     */
    function secureSessionStart(): void
    {
        maybeRedirectToHttps();
        sendSecurityHeaders();

        if (session_status() !== PHP_SESSION_NONE) {
            return;
        }

        $secure = isHttpsRequest();

        ini_set('session.use_only_cookies', '1');
        // رفض معرّفات جلسة مختلقة من العميل (ضد تثبيت الجلسة)
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.cookie_secure', $secure ? '1' : '0');

        session_set_cookie_params([
            'lifetime' => (int)ini_get('session.cookie_lifetime'),
            'path'     => (string)(ini_get('session.cookie_path') ?: '/'),
            'domain'   => (string)(ini_get('session.cookie_domain') ?: ''),
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
    }
}

if (!function_exists('regenerateSessionId')) {
    /**
     * تجديد معرّف الجلسة عند تغيّر مستوى الثقة: دخول، معاينة بصلاحيات
     * موظف ونهايتها، تغيير دور، تغيير كلمة مرور.
     * $rotateCsrf فقط بالأماكن اللي بعدها تحويل/إعادة عرض، عشان ما
     * ينكسر نموذج POST الحالي لو التجديد صار بنص الطلب.
     */
    function regenerateSessionId(bool $rotateCsrf = false): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }
        session_regenerate_id(true);
        if ($rotateCsrf && !empty($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
    }
}

if (!function_exists('expireSessionCookie')) {
    /** مسح كوكي الجلسة بنفس خصائصها (عند الخروج/الخمول). */
    function expireSessionCookie(): void
    {
        if (!ini_get('session.use_cookies') || headers_sent()) {
            return;
        }
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 42000,
            'path'     => (string)($params['path'] ?? '/'),
            'domain'   => (string)($params['domain'] ?? ''),
            'secure'   => !empty($params['secure']) || isHttpsRequest(),
            'httponly' => true,
            'samesite' => (string)($params['samesite'] ?? 'Lax'),
        ]);
    }
}
