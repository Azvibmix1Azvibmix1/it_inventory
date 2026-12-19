<?php
// app/helpers/preference_cookie_helper.php
//
// كوكيز تفضيلات فقط (لا تتبع ولا معرّفات جلسة): اللغة، الوضع الليلي،
// طريقة عرض البطاقات/الجدول، وحالة مجموعة الإدارة. القيم كلها من
// قائمة مسموحة صريحة، والمسار يطابق مجلد الموقع بالروابط النظيفة
// (الجذر بالاستضافة، و/it_inventory مثلاً على XAMPP) حتى تبقى بعد
// تسجيل الخروج وإغلاق المتصفح بدون ما تتسرب لباقي تطبيقات النطاق.

if (!function_exists('isHttpsRequest') && is_file(__DIR__ . '/security_helper.php')) {
    require_once __DIR__ . '/security_helper.php';
}
if (!function_exists('siteBasePath') && is_file(__DIR__ . '/url_helper.php')) {
    require_once __DIR__ . '/url_helper.php';
}

if (!function_exists('preferenceCookieAllowedValues')) {
    /** القيم المسموحة لكل كوكي تفضيل، أو null لأي اسم غير معروف. */
    function preferenceCookieAllowedValues(string $name): ?array
    {
        $allowed = [
            'lang' => ['ar', 'en'],
            'uj_theme_dark' => ['0', '1'],
            'uj_admin_menu_open' => ['0', '1'],
        ];
        if (isset($allowed[$name])) {
            return $allowed[$name];
        }
        // عرض البطاقات/الجدول محفوظ لكل مستخدم مثل localStorage قبل،
        // فما يرث مستخدم ثاني على نفس المتصفح عرض غيره.
        if (preg_match('/^rafd_(?:tickets|spare)_view_\d+$/', $name)) {
            return ['cards', 'table'];
        }
        return null;
    }
}

if (!function_exists('preferenceCookiePath')) {
    function preferenceCookiePath(): string
    {
        $path = function_exists('siteBasePath') ? siteBasePath() : '';
        $path = '/' . trim(str_replace('\\', '/', $path), '/');
        if ($path === '/') {
            return '/';
        }
        // Path بالكوكي ما يقبل مسافات/فواصل/تحكم؛ أي مسار غريب يرجع للجذر
        // بدل ما يفشل setcookie أو يطلع ترويسة مكسورة.
        if (preg_match('/[\x00-\x20\x7F;,]/', $path)) {
            return '/';
        }
        return $path;
    }
}

if (!function_exists('preferenceCookieSecure')) {
    function preferenceCookieSecure(): bool
    {
        if (function_exists('isHttpsRequest') && isHttpsRequest()) {
            return true;
        }
        // بروكسي الاستضافة ممكن يوصل الطلب http داخلياً بدون ترويسات
        // forwarded؛ لو URLROOT نفسه https ونفس المضيف المطلوب، الكوكي
        // تنحط Secure مثل ما المتصفح شايف الموقع.
        if (defined('URLROOT')) {
            $root = trim((string)URLROOT);
            $scheme = strtolower((string)parse_url($root, PHP_URL_SCHEME));
            $rootHost = strtolower((string)parse_url($root, PHP_URL_HOST));
            $requestHost = strtolower(trim(explode(':', (string)($_SERVER['HTTP_HOST'] ?? ''))[0], '[]'));
            return $scheme === 'https' && $rootHost !== '' && $requestHost === $rootHost;
        }
        return false;
    }
}

if (!function_exists('preferenceCookieValue')) {
    /** قيمة الكوكي لو اسمها وقيمتها بالقائمة المسموحة، وإلا null. */
    function preferenceCookieValue(string $name): ?string
    {
        $allowed = preferenceCookieAllowedValues($name);
        $value = $_COOKIE[$name] ?? null;
        if ($allowed === null || !is_string($value) || !in_array($value, $allowed, true)) {
            return null;
        }
        return $value;
    }
}

if (!function_exists('setPreferenceCookie')) {
    /**
     * حفظ تفضيل 180 يوم. اللغة HttpOnly لأن الخادم بس يقرأها؛
     * الباقي يقرأه/يكتبه سكربت الواجهة فما يقدر يكون HttpOnly،
     * وقيمه عرضية فقط ولا تُستخدم بأي قرار صلاحية.
     */
    function setPreferenceCookie(string $name, string $value, bool $httpOnly = false): bool
    {
        $allowed = preferenceCookieAllowedValues($name);
        if ($allowed === null || !in_array($value, $allowed, true)) {
            return false;
        }
        $_COOKIE[$name] = $value;
        if (headers_sent()) {
            return false;
        }
        $path = preferenceCookiePath();
        $secure = preferenceCookieSecure();
        $ok = setcookie($name, $value, [
            'expires' => time() + 180 * 24 * 60 * 60,
            'path' => $path,
            'secure' => $secure,
            'httponly' => $httpOnly,
            'samesite' => 'Lax',
        ]);
        // كوكي اللغة القديمة كانت Path=/ و30 يوم. على XAMPP بمجلد فرعي
        // وجود نسختين بنفس الاسم يخلي قراءة PHP غير مضمونة، فنمسح
        // القديمة عند أول تبديل لغة بعد التحديث.
        if ($ok && $name === 'lang' && $path !== '/') {
            setcookie($name, '', [
                'expires' => time() - 42000,
                'path' => '/',
                'secure' => $secure,
                'httponly' => $httpOnly,
                'samesite' => 'Lax',
            ]);
        }
        return $ok;
    }
}

if (!function_exists('darkModePreference')) {
    function darkModePreference(): bool
    {
        return preferenceCookieValue('uj_theme_dark') === '1';
    }
}

if (!function_exists('adminMenuOpenPreference')) {
    function adminMenuOpenPreference(): bool
    {
        return preferenceCookieValue('uj_admin_menu_open') === '1';
    }
}

if (!function_exists('preferenceCookiesScript')) {
    /**
     * سكربت صغير بالترويسة قبل CSS: يعرّف RafdPrefs للثيم والعرض
     * وقائمة الإدارة، ويرحّل قيم localStorage القديمة مرة وحدة.
     * اللغة مو هنا عمداً: كوكيها HttpOnly والخادم يطبقها قبل العرض.
     */
    function preferenceCookiesScript(): string
    {
        $config = json_encode([
            'path' => preferenceCookiePath(),
            'maxAge' => 180 * 24 * 60 * 60,
        ], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if (!is_string($config)) {
            $config = '{"path":"/","maxAge":15552000}';
        }
        return '<script>(function(){'
            . 'var cfg=' . $config . ';'
            . 'var allowed={uj_theme_dark:["0","1"],uj_admin_menu_open:["0","1"]};'
            . 'function valid(name,value){'
            . 'if(Object.prototype.hasOwnProperty.call(allowed,name)){return allowed[name].indexOf(value)!==-1;}'
            . 'return /^rafd_(?:tickets|spare)_view_\\d+$/.test(name)&&(value==="cards"||value==="table");'
            . '}'
            . 'function get(name){'
            . 'var parts=document.cookie?document.cookie.split(";"):[];'
            . 'for(var i=0;i<parts.length;i++){var part=parts[i].trim();var eq=part.indexOf("=");'
            . 'if(eq<1||part.slice(0,eq)!==name){continue;}'
            . 'var value="";try{value=decodeURIComponent(part.slice(eq+1));}catch(e){return null;}'
            . 'return valid(name,value)?value:null;}'
            . 'return null;'
            . '}'
            . 'function set(name,value){'
            . 'if(!valid(name,value)){return false;}'
            . 'var cookie=name+"="+encodeURIComponent(value)+"; Max-Age="+cfg.maxAge+"; Path="+cfg.path+"; SameSite=Lax";'
            . 'if(window.location.protocol==="https:"){cookie+="; Secure";}'
            . 'document.cookie=cookie;return get(name)===value;'
            . '}'
            . 'function migrate(name){'
            . 'var current=get(name);'
            . 'if(current!==null){try{localStorage.removeItem(name);}catch(e){}return current;}'
            . 'var legacy=null;try{legacy=localStorage.getItem(name);}catch(e){}'
            . 'if(legacy!==null&&valid(name,legacy)&&set(name,legacy)){'
            . 'try{localStorage.removeItem(name);}catch(e){}return legacy;}'
            . 'return null;'
            . '}'
            . 'window.RafdPrefs={get:get,set:set,migrate:migrate};'
            . '})();</script>';
    }
}
