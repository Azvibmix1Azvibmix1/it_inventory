<?php
// app/helpers/diagnostic_trap_helper.php
//
// فخوخ تشخيصية مؤقتة لمعرفة نقطة موت الصفحة الفارغة على الاستضافة.
// - العلامات (trap-*) لا تظهر إلا للمشرف العام مع ?debug=1
//   أو داخل صفحة debug/traps نفسها.
// - صفحة debug/traps للمشرف العام فقط، ولا تعرض أي أسرار:
//   أسماء ثوابت الإعدادات فقط (حاضر/غائب) بدون قيمها، وأي رسالة
//   خطأ تُنقّح منها قيم DB_*/URLROOT لو ظهرت فيها.
// - كل فخ يُسجَّل أيضاً في storage/debug.log لو المجلد قابل للكتابة،
//   فآخر سطر بالسجل = آخر نقطة وصلها التنفيذ حتى لو انقطعت الصفحة.
// تُحذف هذي الأداة بعد ما تنحل مشكلة الفراغ.

if (!function_exists('trapNormalizeRoleValue')) {
    /**
     * توحيد قيمة الدور مهما كانت صيغتها المخزنة: super_admin /
     * superadmin / super-admin / Super Admin / admin القديمة / عربي.
     * normalizeRole() العامة ترجع 'user' لأي قيمة عربية أو بشرطة،
     * فكانت جلسة مشرف فعلي تنرفض هنا رغم أن الموقع يشتغل معه.
     */
    function trapNormalizeRoleValue($raw): string
    {
        $r = mb_strtolower(trim((string)$raw));
        $arabicSuper = ['مشرف عام', 'المشرف العام', 'مدير النظام', 'مسؤول النظام', 'سوبر أدمن', 'سوبر ادمن'];
        if (in_array($r, $arabicSuper, true)) {
            return 'super_admin';
        }
        $r = preg_replace('/[\s\-]+/u', '_', $r) ?? $r;
        $r = preg_replace('/[^a-z0-9_]/', '', $r) ?? '';
        if ($r === 'superadmin') {
            return 'super_admin';
        }
        return $r;
    }
}

if (!function_exists('trapRoleIsSuper')) {
    function trapRoleIsSuper($raw): bool
    {
        // admin: مسمى قديم للمشرف الكامل ببعض قواعد البيانات
        return in_array(trapNormalizeRoleValue($raw), ['super_admin', 'admin'], true);
    }
}

if (!function_exists('trapDbRoleIsSuper')) {
    /**
     * فحص الدور من قاعدة البيانات مباشرة (القيمة الخام قبل أي توحيد
     * يضيّعها). null = تعذّر الفحص. النتيجة تنحفظ بالطلب الواحد.
     */
    function trapDbRoleIsSuper(int $userId): ?bool
    {
        static $cache = [];
        if ($userId <= 0) {
            return false;
        }
        if (array_key_exists($userId, $cache)) {
            return $cache[$userId];
        }
        $result = null;
        try {
            if (!class_exists('Database', false) && defined('APPROOT')
                && is_file(APPROOT . '/libraries/Database.php')) {
                require_once APPROOT . '/libraries/Database.php';
            }
            if (class_exists('Database', false)) {
                $db = new Database();
                $db->query('SELECT role FROM users WHERE id = :id LIMIT 1');
                $db->bind(':id', $userId);
                $row = $db->single();
                if ($row) {
                    $raw = (string)($row->role ?? '');
                    if (is_numeric(trim($raw))) {
                        // الدور مخزّن كرقم: جيب الـ slug من جدول الأدوار
                        try {
                            $db->query('SELECT slug FROM roles WHERE id = :id LIMIT 1');
                            $db->bind(':id', (int)$raw);
                            $roleRow = $db->single();
                            $raw = $roleRow ? (string)($roleRow->slug ?? '') : $raw;
                        } catch (Throwable $e) {
                            // جدول أدوار بصيغة مختلفة: نكمل بالقيمة الخام
                        }
                    }
                    $result = trapRoleIsSuper($raw);
                } else {
                    $result = false;
                }
            }
        } catch (Throwable $e) {
            $result = null;
        }
        $cache[$userId] = $result;
        return $result;
    }
}

if (!function_exists('trapAccess')) {
    /**
     * قرار الدخول لصفحة الفخوخ مع سبب واضح عند الرفض.
     * طبقات: معاينة مشرف أصلي ← دور الجلسة بأي صيغة ← currentRole/
     * isSuperAdmin/isSuperAdminSession ← دور قاعدة البيانات الخام ←
     * صلاحية roles.manage. النتيجة تنحفظ بالطلب الواحد فلا تتكرر
     * استعلامات بكل فخ.
     *
     * @return array{ok: bool, reason: string, role: string}
     */
    function trapAccess(): array
    {
        static $decision = null;
        if ($decision !== null) {
            return $decision;
        }
        $uid = (int)($_SESSION['user_id'] ?? $_SESSION['id'] ?? 0);
        $sessionRole = trapNormalizeRoleValue($_SESSION['user_role'] ?? '');

        // مشرف يعاين حساب موظف: الجلسة الحالية للموظف، والأصل مشرف
        if (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator'])) {
            $origUid = (int)($_SESSION['impersonator']['user_id'] ?? 0);
            if (trapRoleIsSuper($_SESSION['impersonator']['user_role'] ?? '')
                || trapDbRoleIsSuper($origUid) === true) {
                return $decision = ['ok' => true, 'reason' => 'impersonator_super_admin', 'role' => $sessionRole];
            }
        }

        if ($uid <= 0) {
            return $decision = ['ok' => false, 'reason' => 'not_logged_in', 'role' => $sessionRole];
        }
        if (trapRoleIsSuper($_SESSION['user_role'] ?? '')) {
            return $decision = ['ok' => true, 'reason' => 'session_role', 'role' => $sessionRole];
        }
        try {
            if (function_exists('currentRole') && trapRoleIsSuper(currentRole())) {
                return $decision = ['ok' => true, 'reason' => 'current_role', 'role' => $sessionRole];
            }
            if (function_exists('isSuperAdmin') && isSuperAdmin()) {
                return $decision = ['ok' => true, 'reason' => 'is_super_admin', 'role' => $sessionRole];
            }
            if (function_exists('isSuperAdminSession') && isSuperAdminSession()) {
                return $decision = ['ok' => true, 'reason' => 'is_super_admin_session', 'role' => $sessionRole];
            }
        } catch (Throwable $e) {
            // نكمل لفحص قاعدة البيانات
        }
        if (trapDbRoleIsSuper($uid) === true) {
            // صلّح دور الجلسة عشان بقية الطلبات تشوفه صح
            $_SESSION['user_role'] = 'super_admin';
            return $decision = ['ok' => true, 'reason' => 'db_role', 'role' => 'super_admin'];
        }
        try {
            if (function_exists('can') && can('roles.manage')) {
                return $decision = ['ok' => true, 'reason' => 'roles_manage', 'role' => $sessionRole];
            }
        } catch (Throwable $e) {
            // الرفض تحت مع السبب
        }
        return $decision = ['ok' => false, 'reason' => 'role_not_super_admin', 'role' => $sessionRole];
    }
}

if (!function_exists('trapIsSuperAdmin')) {
    /** مشرف عام فعلي (أو معاينة مشرف، أو عنده roles.manage). */
    function trapIsSuperAdmin(): bool
    {
        return trapAccess()['ok'];
    }
}

if (!function_exists('trapEnabled')) {
    function trapEnabled(): bool
    {
        // طلب التشخيص أولاً: الصفحات العادية ما تدفع كلفة فحص
        // قاعدة البيانات/الصلاحيات بكل فخ
        $isDebugRequest = (string)($_GET['debug'] ?? '') === '1';
        if (!$isDebugRequest) {
            $page = strtolower(trim(str_replace('\\', '/', (string)($_GET['page'] ?? '')), '/'));
            $isDebugRequest = in_array($page, ['debug', 'debug/traps'], true);
        }
        if (!$isDebugRequest) {
            // احتياط لو إعادة الكتابة ما مرّرت page: المسار نفسه
            $uriPath = strtolower((string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?? ''));
            $isDebugRequest = (bool)preg_match('#/debug(/traps)?/?$#', $uriPath);
        }
        return $isDebugRequest && trapIsSuperAdmin();
    }
}

if (!function_exists('trapRedact')) {
    /** تنقيح أي قيمة إعداد حساسة لو تسرّبت داخل رسالة خطأ. */
    function trapRedact(string $text): string
    {
        foreach (['DB_PASS', 'DB_USER', 'DB_HOST', 'DB_NAME', 'URLROOT'] as $name) {
            if (defined($name)) {
                $value = (string)constant($name);
                if ($value !== '' && strlen($value) >= 3) {
                    $text = str_replace($value, '[redacted]', $text);
                }
            }
        }
        return $text;
    }
}

if (!function_exists('trapLog')) {
    function trapLog(string $line): void
    {
        try {
            $root = defined('APPROOT') ? dirname(rtrim(APPROOT, '/\\')) : dirname(__DIR__, 2);
            $dir = $root . DIRECTORY_SEPARATOR . 'storage';
            if (!is_dir($dir) || !is_writable($dir)) {
                return;
            }
            $file = $dir . DIRECTORY_SEPARATOR . 'debug.log';
            // لا نخلّي السجل يكبر بلا حد على الاستضافة
            if (is_file($file) && (int)@filesize($file) > 1048576) {
                @file_put_contents($file, '');
            }
            $route = preg_replace('/[^a-zA-Z0-9_\/.-]/', '', (string)($_GET['page'] ?? ''));
            @file_put_contents(
                $file,
                date('Y-m-d H:i:s') . ' [' . $route . '] ' . $line . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        } catch (Throwable $e) {
            // التشخيص ما يكسر الصفحة أبداً
        }
    }
}

if (!function_exists('trap')) {
    /**
     * فخ: علامة HTML + سطر بالسجل + flush فوري، عشان آخر علامة
     * وصلت للمتصفح/السجل تحدد وين مات التنفيذ بالضبط.
     */
    function trap(string $id, string $label = ''): void
    {
        if (!trapEnabled()) {
            return;
        }
        static $start = null;
        if ($start === null) {
            $start = (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        }
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '-', $id) ?? $id;
        $label = preg_replace('/[^a-zA-Z0-9 _.:\/-]/', '', $label) ?? '';
        $mem = round(memory_get_usage(true) / 1048576, 1);
        $peak = round(memory_get_peak_usage(true) / 1048576, 1);
        $elapsed = round((microtime(true) - $start) * 1000);
        $line = 'trap-' . $id . ($label !== '' ? ' ' . trim($label) : '')
            . ' mem=' . $mem . 'MB peak=' . $peak . 'MB t=' . $elapsed . 'ms';
        trapLog($line);
        echo "\n<!-- " . $line . " -->\n";
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        if (php_sapi_name() !== 'cli') {
            @flush();
        }
    }
}

if (!function_exists('trapStep')) {
    /**
     * خطوة بصفحة التشخيص: علامة قبل التنفيذ (لو ماتت العملية هنا
     * آخر سطر ظاهر هو هذي الخطوة بدون ✓) وملخص بعدها مع الذاكرة والوقت.
     * أي استثناء يُعرض منقّحاً ونكمّل للخطوة اللي بعدها.
     */
    function trapStep(string $id, string $label, ?callable $fn = null)
    {
        trap($id . '-start', $label);
        // سطر ظاهر قبل التنفيذ: لو ماتت العملية هنا يبقى اسم الخطوة
        // آخر شي على الشاشة بدون ✓
        echo '▶ ' . htmlspecialchars($id . ' ' . $label, ENT_QUOTES, 'UTF-8') . " ...\n";
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        if (php_sapi_name() !== 'cli') {
            @flush();
        }
        $memBefore = memory_get_usage(true);
        $t0 = microtime(true);
        $result = null;
        $summary = '';
        try {
            if ($fn !== null) {
                $result = $fn();
            }
            if (is_array($result)) {
                $summary = 'array(' . count($result) . ') keys: '
                    . implode(',', array_slice(array_map('strval', array_keys($result)), 0, 12));
            } elseif (is_object($result)) {
                $summary = 'object ' . get_class($result);
            } elseif (is_bool($result)) {
                $summary = $result ? 'true' : 'false';
            } elseif ($result !== null) {
                $summary = trapRedact((string)$result);
            }
        } catch (Throwable $e) {
            $summary = 'FAIL ' . get_class($e) . ': '
                . trapRedact($e->getMessage())
                . ' @ ' . basename($e->getFile()) . ':' . $e->getLine();
        }
        $ms = round((microtime(true) - $t0) * 1000);
        $memDelta = round((memory_get_usage(true) - $memBefore) / 1048576, 1);
        $mem = round(memory_get_usage(true) / 1048576, 1);
        $peak = round(memory_get_peak_usage(true) / 1048576, 1);
        echo '✓ ' . htmlspecialchars($id . ' ' . $label, ENT_QUOTES, 'UTF-8')
            . ' — ' . $ms . 'ms, mem ' . $mem . 'MB (Δ' . $memDelta
            . ', peak ' . $peak . 'MB)'
            . ($summary !== '' ? ' — ' . htmlspecialchars($summary, ENT_QUOTES, 'UTF-8') : '')
            . "\n";
        trapLog('step-done ' . $id . ' ' . $label . ' ' . $ms . 'ms mem=' . $mem . 'MB ' . $summary);
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        if (php_sapi_name() !== 'cli') {
            @flush();
        }
        return $result;
    }
}

if (!function_exists('runDiagnosticTraps')) {
    /** صفحة debug/traps: خطوات واحدة واحدة مع flush بعد كل خطوة. */
    function runDiagnosticTraps(): void
    {
        $access = trapAccess();
        if (!$access['ok']) {
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            $reasonText = $access['reason'] === 'not_logged_in'
                ? 'مو مسجل دخول بهذا المتصفح (أو انتهت الجلسة). سجّل دخول كمشرف عام بنفس المتصفح ثم افتح الرابط من جديد.'
                : 'مسجل دخول لكن دور حسابك مو مشرف عام. ادخل بحساب المشرف العام، ولو كنت تعاين حساب موظف خلّص المعاينة أول.';
            echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
                . '<title>Forbidden</title></head><body style="font-family:sans-serif;padding:40px">'
                . '<h2>Forbidden — صفحة التشخيص للمشرف العام بس</h2>'
                . '<p>' . htmlspecialchars($reasonText, ENT_QUOTES, 'UTF-8') . '</p>'
                . '<p dir="ltr" style="text-align:left">reason: '
                . htmlspecialchars($access['reason'], ENT_QUOTES, 'UTF-8')
                . ' | session role: '
                . htmlspecialchars($access['role'] !== '' ? $access['role'] : '(empty)', ENT_QUOTES, 'UTF-8')
                . '</p></body></html>';
            return;
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        trapLog('=== diagnostic traps start ===');
        echo '<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8">'
            . '<title>فخوخ التشخيص</title></head><body>'
            . '<h2>فخوخ التشخيص — كل خطوة تظهر أول ما تخلص</h2>'
            . '<p>لو وقفت الصفحة عند خطوة بدون ✓، فالموت داخلها. '
            . 'آخر علامة trap-* بمصدر الصفحة وآخر سطر بـ storage/debug.log يأكدان النقطة.</p><pre dir="ltr" style="text-align:left">';
        if (php_sapi_name() !== 'cli') {
            @flush();
        }

        trapStep('env', 'PHP version / limits', static function (): string {
            $ext = [];
            foreach (['pdo_mysql', 'mbstring', 'json', 'zip', 'gd', 'openssl'] as $name) {
                $ext[] = $name . '=' . (extension_loaded($name) ? 'yes' : 'NO');
            }
            return 'PHP ' . PHP_VERSION . ' sapi=' . php_sapi_name()
                . ' memory_limit=' . (string)ini_get('memory_limit')
                . ' max_execution_time=' . (string)ini_get('max_execution_time')
                . ' display_errors=' . (string)ini_get('display_errors')
                . ' ' . implode(' ', $ext);
        });

        trapStep('config', 'config constants present (names only)', static function (): string {
            $names = ['APPROOT', 'PUBLICROOT', 'URLROOT', 'SITENAME', 'APP_ENV',
                'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET',
                'PRETTY_URLS', 'FORCE_HTTPS'];
            $parts = [];
            foreach ($names as $name) {
                $parts[] = $name . '=' . (defined($name) ? 'present' : 'missing');
            }
            return implode(' ', $parts);
        });

        trapStep('session', 'session user', static function (): string {
            return 'user_id=' . (int)($_SESSION['user_id'] ?? 0)
                . ' session_role_raw=' . (string)($_SESSION['user_role'] ?? '')
                . ' currentRole=' . (function_exists('currentRole') ? currentRole() : '(n/a)')
                . ' trap_access=' . trapAccess()['reason'];
        });

        trapStep('db', 'DB connect + SELECT 1', static function (): string {
            $db = new Database();
            $db->query('SELECT 1 AS ok');
            $row = $db->single();
            return 'ok=' . (int)($row->ok ?? 0);
        });

        // بناء كل موديل لحاله: بناة الموديلات تسوي فحوص مخطط/DDL،
        // وأي واحد يعلّق أو يموت بيبان باسمه.
        $modelFiles = glob(rtrim(APPROOT, '/\\') . '/models/*.php') ?: [];
        sort($modelFiles);
        foreach ($modelFiles as $file) {
            $class = basename($file, '.php');
            trapStep('model-' . $class, 'construct ' . $class, static function () use ($file, $class): string {
                require_once $file;
                if (!class_exists($class, false)) {
                    return 'class not found after require';
                }
                $ref = new ReflectionClass($class);
                if (!$ref->isInstantiable()) {
                    return 'not instantiable';
                }
                $ctor = $ref->getConstructor();
                if ($ctor !== null && $ctor->getNumberOfRequiredParameters() > 0) {
                    return 'skipped: constructor needs args';
                }
                $obj = $ref->newInstance();
                return 'constructed ' . get_class($obj);
            });
        }

        trapStep('alerts', 'NotificationCenter getActiveAlerts', static function (): string {
            $alerts = (new NotificationCenter())->getActiveAlerts();
            $unread = NotificationCenter::unreadCount($alerts);
            return 'alerts=' . count($alerts) . ' unread=' . $unread;
        });

        // بيانات لوحة المتابعة بنفس دوال الكنترولر الخاصة، وحدة وحدة
        $controller = trapStep('dashboard-construct', 'DashboardController construct',
            static function () {
                return new DashboardController();
            });
        if ($controller instanceof DashboardController) {
            $methods = [
                'profile' => [],
                'ticketStats' => [],
                'classroomStats' => [],
                'labStats' => [],
                'assetStats' => [],
                'partStats' => [],
                'tourStats' => [false],
                'usersCount' => [],
                'recentActivity' => [],
            ];
            foreach ($methods as $method => $args) {
                trapStep('dashboard-' . $method, 'DashboardController::' . $method,
                    static function () use ($controller, $method, $args) {
                        $ref = new ReflectionMethod($controller, $method);
                        $ref->setAccessible(true);
                        return $ref->invokeArgs($controller, $args);
                    });
            }
        }

        echo "</pre>\n";
        echo '<h3>الحين عرض لوحة المتابعة كاملة (هيدر + محتوى + فوتر)</h3>'
            . '<p>علامات trap-10..trap-51 داخلها تحدد نقطة الانقطاع بمصدر الصفحة.</p>';
        trap('render-start', 'dashboard full render');
        if ($controller instanceof DashboardController) {
            // الهيدر يقرأ page للرابط النشط؛ خلّيه داشبورد مثل الطلب الحقيقي
            // مع إبقاء debug=1 عشان فخاخ الهيدر/العرض تظهر بالمصدر
            $_GET['page'] = 'dashboard/index';
            $_GET['debug'] = '1';
            $controller->index();
        }
        trap('render-done', 'dashboard full render done');
        echo '<pre dir="ltr" style="text-align:left">✓ ALL TRAPS DONE — الصفحة كملت للنهاية</pre>';
        trapLog('=== diagnostic traps done ===');
    }
}
