<?php

// public/index.php

declare(strict_types=1);

/**
 * Front Controller + Simple Router
 * - Reads config
 * - Loads helpers
 * - Autoloads Controllers/Models/Libraries
 * - Dispatches based on ?page=controller/method
 */

// -------------------------
// Basic bootstrap
// -------------------------
if (!defined('PUBLICROOT')) {
  define('PUBLICROOT', __DIR__);
}

// Try load config first (defines APPROOT/URLROOT/DB_*)
$cfg = dirname(__DIR__) . '/app/config/config.php';
if (file_exists($cfg)) {
  require_once $cfg;
}

// Fallback APPROOT if not defined in config
if (!defined('APPROOT')) {
  define('APPROOT', dirname(__DIR__) . '/app');
}

// Safe error reporting (you can toggle via config if you have ENV/DEBUG)
if (defined('APP_ENV') && constant('APP_ENV') === 'production') {
  ini_set('display_errors', '0');
  error_reporting(E_ALL);
} else {
  ini_set('display_errors', '1');
  error_reporting(E_ALL);
}


// خطأ قاتل بعد إخراج الترويسة كان يترك الصفحة فارغة بصمت بالإنتاج:
// نسجّله ونعرض رسالة واضحة داخل الصفحة بدل الفراغ (HTML بس،
// مو JSON ولا تنزيلات).
register_shutdown_function(static function (): void {
  $err = error_get_last();
  if (!$err || !in_array((int)$err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
    return;
  }
  error_log('[fatal] ' . (string)$err['message'] . ' in ' . (string)$err['file'] . ':' . (int)$err['line']);
  foreach (headers_list() as $header) {
    if (stripos($header, 'Content-Type:') === 0
        && stripos($header, 'text/html') === false) {
      return;
    }
    if (stripos($header, 'Content-Disposition:') === 0) {
      return;
    }
  }
  if (!headers_sent()) {
    http_response_code(500);
  }
  // فرّغ أي تخزين إخراج باقي عشان الترويسة/المحتوى المرسل ما يضيع
  while (ob_get_level() > 0) {
    if (!@ob_end_flush()) break;
  }
  $detail = '';
  if (!defined('APP_ENV') || constant('APP_ENV') !== 'production') {
    $detail = '<br><small dir="ltr">' . htmlspecialchars((string)$err['message']
      . ' in ' . (string)$err['file'] . ':' . (int)$err['line'], ENT_QUOTES, 'UTF-8') . '</small>';
  }
  echo '<div style="margin:20px;padding:16px;border:1px solid #f5c2c7;background:#f8d7da;color:#842029;border-radius:12px;font-family:sans-serif">'
    . '<strong>حدث خطأ غير متوقع</strong><br>يرجى المحاولة مرة أخرى أو التواصل مع مسؤول النظام.' . $detail
    . '</div>';
  @flush();
});

// أي استثناء غير ممسوك (TypeError/PDOException من بيانات حقيقية أو جدول
// ناقص) يظهر كرسالة واضحة وينسجّل، بدل اقتطاع الصفحة بعد الترويسة.
set_exception_handler(static function (Throwable $e): void {
  error_log('[uncaught] ' . get_class($e) . ': ' . $e->getMessage()
    . ' in ' . $e->getFile() . ':' . $e->getLine());
  foreach (headers_list() as $header) {
    if (stripos($header, 'Content-Type:') === 0
        && stripos($header, 'text/html') === false) {
      echo json_encode(['ok' => false, 'message' => 'حدث خطأ غير متوقع'], JSON_UNESCAPED_UNICODE);
      return;
    }
    if (stripos($header, 'Content-Disposition:') === 0) {
      return;
    }
  }
  if (!headers_sent()) {
    http_response_code(500);
  }
  while (ob_get_level() > 0) {
    if (!@ob_end_flush()) break;
  }
  $detail = '';
  if (!defined('APP_ENV') || constant('APP_ENV') !== 'production') {
    $detail = '<br><small dir="ltr">' . htmlspecialchars(get_class($e) . ': ' . $e->getMessage()
      . ' in ' . $e->getFile() . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8') . '</small>';
  }
  echo '<div style="margin:20px;padding:16px;border:1px solid #f5c2c7;background:#f8d7da;color:#842029;border-radius:12px;font-family:sans-serif">'
    . '<strong>حدث خطأ غير متوقع</strong><br>يرجى المحاولة مرة أخرى أو التواصل مع مسؤول النظام.' . $detail
    . '</div>';
  @flush();
});

// -------------------------
// Helpers (load only if exist)
// -------------------------
$helpers = [
  APPROOT . '/helpers/security_helper.php',
  APPROOT . '/helpers/session_helper.php',
  APPROOT . '/helpers/url_helper.php',
  APPROOT . '/helpers/preference_cookie_helper.php',
  APPROOT . '/helpers/lang_helper.php',
  APPROOT . '/helpers/rate_limit_helper.php',
  APPROOT . '/helpers/site_helper.php',
  APPROOT . '/helpers/settings_suite_helper.php',
  APPROOT . '/helpers/flash_helper.php',
  APPROOT . '/helpers/rbac_helper.php',
  APPROOT . '/helpers/department_scope_helper.php',
  APPROOT . '/helpers/activity_timeline_helper.php',
  APPROOT . '/helpers/feature_flags_helper.php',
  APPROOT . '/helpers/guided_tour_helper.php',
  APPROOT . '/helpers/help_helper.php',
  APPROOT . '/helpers/print_template_helper.php',
  APPROOT . '/helpers/signature_helper.php',
];

foreach ($helpers as $h) {
  if (file_exists($h)) require_once $h;
}

// If redirect() not defined, define a minimal one
if (!function_exists('redirect')) {
  function redirect(string $path): void {
    header('Location: ' . $path);
    exit;
  }
}

// If flash() not defined, no-op fallback
if (!function_exists('flash')) {
  function flash(string $name, string $message = '', string $class = 'alert alert-success'): void {
    // no-op fallback (project may already define flash in helper)
  }
}

// -------------------------
// روابط نظيفة: تحويل الرابط القديم و/public للصيغة النظيفة (GET فقط،
// عشان نماذج POST القديمة تشتغل مثل ما هي بدون فقدان البيانات)
// -------------------------
if (function_exists('prettyUrlsEnabled') && prettyUrlsEnabled()
    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
  $reqPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
  $basePath = siteBasePath();
  $relPath = $reqPath;
  if ($basePath !== '' && ($relPath === $basePath || str_starts_with($relPath, $basePath . '/'))) {
    $relPath = substr($relPath, strlen($basePath));
  }
  $relPath = '/' . ltrim($relPath, '/');

  $canonical = null;
  if ($relPath === '/index.php' || $relPath === '/public/index.php' || $relPath === '/public' || $relPath === '/public/') {
    $params = $_GET;
    $route = trim(str_replace('\\', '/', (string)($params['page'] ?? 'dashboard/index')), '/');
    unset($params['page']);
    $canonical = url($route !== '' ? $route : 'dashboard/index', $params);
  } elseif (str_starts_with($relPath, '/public/')) {
    $params = $_GET;
    unset($params['page']);
    $canonical = url(substr($relPath, strlen('/public/')), $params);
  }

  if ($canonical !== null) {
    header('Location: ' . $canonical, true, 301);
    exit;
  }
}

// طلب POST قديم على /public/... يوصل هنا بمسار يبدأ بـ public/، نشيلها
if (isset($_GET['page']) && is_string($_GET['page'])) {
  $pageParam = trim(str_replace('\\', '/', $_GET['page']), '/');
  if (str_starts_with($pageParam, 'public/')) {
    $_GET['page'] = substr($pageParam, strlen('public/'));
  }
}

// ملاحظة: لا تخزين إخراج (output buffering) لتحويل الروابط القديمة.
// الروابط داخل الموقع صارت نظيفة أصلاً (url()/absoluteUrl())، والرابط
// القديم GET يتحوّل 301 فوق. تخزين الصفحة كاملة في الذاكرة كان يعرّض
// الاستضافة المشتركة لفراغ/اقتطاع المحتوى بعد الترويسة عند أي خطأ أو
// حد ذاكرة/وقت، ويمنع العرض التدريجي. rewriteLegacyUrlsInOutput باقية
// في url_helper لأي استخدام صريح، لكن ما عادت تلف كل صفحة.

// -------------------------
// Read-Only Guard during Impersonation (حارس القراءة فقط أثناء المعاينة)
// -------------------------
if (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator'])) {
  $previewRoute = strtolower(trim(str_replace('\\', '/', urldecode((string)($_GET['page'] ?? ''))), "/ \t\n\r\0\x0B"));
  $allowedDuringPreview = ['roles/stop_preview', 'roles/stoppreview', 'logout', 'auth/logout', 'users/logout'];

  $reqMethod        = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
  $isMutationMethod = !in_array($reqMethod, ['GET', 'HEAD'], true);
  $isDestructiveGet = (bool)preg_match('#/(delete|approve|reject|assign|unassign|complete|commit|clear|rollback)$#', $previewRoute);

  if (($isMutationMethod || $isDestructiveGet) && !in_array($previewRoute, $allowedDuringPreview, true)) {
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
              || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

    if ($isAjax) {
      header('Content-Type: application/json; charset=utf-8', true, 403);
      echo json_encode([
        'ok'      => false,
        'message' => 'وضع المعاينة للقراءة فقط: لا يمكن تنفيذ تعديلات أثناء معاينة حساب موظف.',
      ], JSON_UNESCAPED_UNICODE);
      exit;
    }

    flash('app_msg', 'وضع المعاينة للقراءة فقط: لا يمكن إضافة بيانات أو تعديلها أو حذفها أثناء معاينة حساب موظف. يرجى إنهاء المعاينة أولاً.', 'alert alert-warning');
    $back = !empty($_SERVER['HTTP_REFERER']) ? (string)$_SERVER['HTTP_REFERER'] : url('dashboard/index');
    redirect($back);
    exit;
  }
}

// -------------------------
// جلسة مبلّغ الباركود: صفحة التذاكر فقط، بدون بقية الموقع
// -------------------------
if ((!empty($_SESSION['qr_reporter']) && is_array($_SESSION['qr_reporter']))
    || !empty($_SESSION['qr_pending'])) {
  $qrRoute = strtolower(trim(str_replace('\\', '/', urldecode((string)($_GET['page'] ?? ''))), "/ \t\n\r\0\x0B"));
  $qrRoute = preg_replace('#/+#', '/', $qrRoute) ?? $qrRoute;
  $isQrRoute = str_starts_with($qrRoute, 'qr/') || $qrRoute === 'qr'
    || str_starts_with($qrRoute, 'mgmt/') || $qrRoute === 'mgmt';
  if (!empty($_SESSION['qr_reporter'])
      && (int)($_SESSION['qr_reporter']['expires_at'] ?? 0) < time()) {
    unset($_SESSION['qr_reporter'], $_SESSION['qr_pending']);
  } elseif (!empty($_SESSION['user_id']) && !$isQrRoute) {
    // موظف جرّب مسح باركود وهو مسجل دخوله: أول ما يطلع من صفحات
    // الباركود تنتهي جلسة المبلّغ، فما تلتصق بجلسته وتوقف عدّ
    // زياراته أو تلوّث بقية تصفحه لين يسجل خروج كامل.
    unset($_SESSION['qr_reporter'], $_SESSION['qr_pending']);
  } elseif (empty($_SESSION['user_id']) && !empty($_SESSION['qr_reporter']) && !$isQrRoute) {
    redirect(url('qr/tickets'));
    exit;
  }
}

// -------------------------
// Autoloader
// -------------------------
spl_autoload_register(function (string $class): void {
  $candidates = [
    APPROOT . '/controllers/' . $class . '.php',
    APPROOT . '/models/' . $class . '.php',
    APPROOT . '/libraries/' . $class . '.php',
  ];

  foreach ($candidates as $file) {
    if (file_exists($file)) {
      require_once $file;
      return;
    }
  }
});

// -------------------------
// Operations & security guard (الصيانة + خمول الجلسة)
// يعمل بعد تحميل المساعدات والأوتولودر وقبل التوجيه، وأي خطأ لا يكسر الموقع.
// -------------------------
try {
  // جلسة حساب توقّف/تغيّر دوره ما تتجاوز الصيانة بدور قديم مخزّن
  if (!empty($_SESSION['user_id']) && function_exists('syncSessionRole')) {
    syncSessionRole();
  }
  $suiteRoute = strtolower(trim(str_replace('\\', '/', urldecode((string)($_GET['page'] ?? ''))), "/ \t\n\r\0\x0B"));
  if ($suiteRoute === '') {
    // احتياط: استنتج المسار من الرابط نفسه لو إعادة الكتابة ما مرّرت page
    // (عشان /login تبقى متاحة وقت الصيانة مهما كانت إعدادات الخادم)
    $uriPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/');
    $basePath = function_exists('siteBasePath') ? siteBasePath() : '';
    if ($basePath !== '' && ($uriPath === $basePath || str_starts_with($uriPath, $basePath . '/'))) {
      $uriPath = substr($uriPath, strlen($basePath));
    }
    $uriPath = '/' . ltrim(str_replace('\\', '/', urldecode($uriPath)), '/');
    if (str_starts_with($uriPath, '/public/')) $uriPath = substr($uriPath, strlen('/public'));
    if ($uriPath === '/index.php' || $uriPath === '/public/index.php') $uriPath = '/dashboard/index';
    $suiteRoute = trim($uriPath, '/');
  }
  $suiteRoute = preg_replace('#/+#', '/', $suiteRoute) ?? $suiteRoute;
  if ($suiteRoute === '') $suiteRoute = 'dashboard/index';

  // 5) خروج تلقائي بعد الخمول
  if (!empty($_SESSION['user_id']) && $suiteRoute !== 'session/ping'
      && !in_array($suiteRoute, ['login', 'auth/login', 'users/login', 'logout', 'auth/logout', 'users/logout'], true)) {
    $idleMinutes = (int)(function_exists('suiteSetting') ? suiteSetting('session_idle_minutes', '0') : 0);
    if ($idleMinutes > 0) {
      $now = time();
      $lastActivity = (int)($_SESSION['last_activity'] ?? 0);
      if ($lastActivity > 0 && ($now - $lastActivity) > $idleMinutes * 60) {
        $_SESSION = [];
        if (function_exists('expireSessionCookie')) {
          expireSessionCookie();
        }
        session_destroy();
        if (function_exists('secureSessionStart')) {
          secureSessionStart();
        } else {
          session_start();
        }
        flash('auth_error', function_exists('t') ? t('msg_session_idle_logout') : 'تم تسجيل خروجك تلقائياً بسبب الخمول.', 'alert alert-warning');
        redirect(url('login'));
        exit;
      }
      $_SESSION['last_activity'] = $now;
    }
  }

  // 4) وضع الصيانة: الجميع ما عدا المشرف العام، وصفحة الدخول/الخروج متاحة دائماً
  if (function_exists('suiteSetting') && suiteSetting('maintenance_enabled', '0') === '1'
      && !str_starts_with($suiteRoute, 'qr/')
      && !str_starts_with($suiteRoute, 'mgmt/') && $suiteRoute !== 'mgmt'
      && !in_array($suiteRoute, ['login', 'auth/login', 'users/login', 'logout', 'auth/logout', 'users/logout'], true)
      // إنهاء المعاينة يبقى متاحاً وقت الصيانة حتى لو المشرف الأصلي
      // مو مشرفاً عاماً، وإلا علقت جلسته بصفحة الصيانة بدون مخرج
      && !(in_array($suiteRoute, ['roles/stop_preview', 'roles/stoppreview'], true)
           && !empty($_SESSION['impersonator']))
      && !(function_exists('isSuperAdminSession') && isSuperAdminSession())) {
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
              || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
              || preg_match('#^(api|search|notifications|session)/#', $suiteRoute);
    if ($isAjax) {
      header('Content-Type: application/json; charset=utf-8', true, 503);
      header('Retry-After: 3600');
      echo json_encode([
        'ok'      => false,
        'message' => function_exists('maintenanceMessage') ? maintenanceMessage() : 'الموقع تحت الصيانة.',
      ], JSON_UNESCAPED_UNICODE);
      exit;
    }
    http_response_code(503);
    header('Retry-After: 3600');
    $maintenanceView = APPROOT . '/views/maintenance.php';
    if (is_file($maintenanceView)) {
      require $maintenanceView;
    } else {
      echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>'
        . htmlspecialchars(function_exists('t') ? t('maintenance_title') : 'الموقع تحت الصيانة', ENT_QUOTES, 'UTF-8')
        . '</title><body style="font-family:sans-serif;text-align:center;padding:60px 20px;"><h1>'
        . htmlspecialchars(function_exists('t') ? t('maintenance_title') : 'الموقع تحت الصيانة', ENT_QUOTES, 'UTF-8')
        . '</h1><p>' . htmlspecialchars(function_exists('maintenanceMessage') ? maintenanceMessage() : '', ENT_QUOTES, 'UTF-8')
        . '</p><p><a href="' . htmlspecialchars(function_exists('url') ? url('login') : '/login', ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars(function_exists('t') ? t('maintenance_login_link') : 'تسجيل دخول المشرف', ENT_QUOTES, 'UTF-8')
        . '</a></p></body></html>';
    }
    exit;
  }
} catch (Throwable $e) {
  error_log('[settings suite guard] ' . $e->getMessage());
}

// -------------------------
// Automatic daily DB backup (نسخة احتياطية يومية تلقائية)
// أول تحميل صفحة (GET) لمستخدم مسجل في اليوم؛ الفحص مخزّن في الجلسة
// فلا يكلّف شيئاً في بقية الطلبات، وأي خطأ لا يكسر الصفحة.
// -------------------------
if (
  strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET'
  && !empty($_SESSION['user_id'])
  && empty($_SESSION['impersonator'])
  && php_sapi_name() !== 'cli'
) {
  $backupHookRoute = strtolower(trim(str_replace('\\', '/', urldecode((string)($_GET['page'] ?? ''))), "/ \t\n\r\0\x0B"));
  if (!preg_match('#^(api|search|notifications)/#', $backupHookRoute)
      && $backupHookRoute !== 'settings/backup_download') {
    try {
      if (class_exists('Backup')) {
        Backup::maybeAutoBackup();
      }
    } catch (Throwable $e) {
      error_log('[backup hook] ' . $e->getMessage());
    }
  }
}

// -------------------------
// Routing utilities
// -------------------------
function normalize_route(string $route): string {
  $route = urldecode($route);
  $route = str_replace('\\', '/', $route);
  $route = trim($route);
  $route = trim($route, "/ \t\n\r\0\x0B");

  // Collapse multiple slashes
  $route = preg_replace('#/+#', '/', $route) ?? $route;

  // Block traversal: مسار فيه .. مو مسار معروف، يطلع 404 تحت
  // (مو لوحة المتابعة، عشان ما يختفي الرابط الغلط بصمت)
  if (str_contains($route, '..')) {
    return '';
  }

  return $route === '' ? 'dashboard/index' : $route;
}

function safe_call(object $controller, string $method, string $fallbackRoute, string $missingMessage): void {
  if (method_exists($controller, $method)) {
    $controller->$method();
    return;
  }

  flash('app_msg', $missingMessage, 'alert alert-warning');
  redirect(url($fallbackRoute));
}

/**
 * مسار مو معروف: 404 حقيقي بدل فتح لوحة المتابعة بصمت.
 * طلبات JSON/API تاخذ JSON، والباقي صفحة مستقلة بسيطة.
 * التحويلات القديمة (301) والوحدات المعطّلة وQR تُعالج قبل هنا.
 */
function render_not_found(string $routeKey): void {
  $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])
      && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json')
    || preg_match('#^(api|search|notifications|session)/#', $routeKey);
  $title = function_exists('t') ? t('error_404_title') : 'error_404_title';
  if ($title === 'error_404_title') {
    $title = 'الصفحة غير موجودة';
  }
  if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8', true, 404);
    echo json_encode(['ok' => false, 'message' => $title], JSON_UNESCAPED_UNICODE);
    return;
  }
  http_response_code(404);
  header('X-Robots-Tag: noindex');
  $view = APPROOT . '/views/errors/404.php';
  if (is_file($view)) {
    require $view;
    return;
  }
  echo '<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><title>404 — '
    . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
    . '</title><body style="font-family:sans-serif;text-align:center;padding:60px 20px;">'
    . '<h1>404</h1><p>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</p>'
    . '<p><a href="' . htmlspecialchars(function_exists('url') ? url('dashboard/index') : '/', ENT_QUOTES, 'UTF-8') . '">'
    . htmlspecialchars(function_exists('t') ? t('nav.back_dashboard') : 'العودة إلى لوحة المتابعة', ENT_QUOTES, 'UTF-8')
    . '</a></p></body></html>';
}

// -------------------------
// Define routes
// -------------------------
if (file_exists(APPROOT . '/controllers/ApiController.php')) {
  require_once APPROOT . '/controllers/ApiController.php';
}

$routes = [
  // Auth
  'login'          => [AuthController::class, 'login'],
  'auth/login'     => [AuthController::class, 'login'],
  'users/login'    => [AuthController::class, 'login'],

  'logout'         => [AuthController::class, 'logout'],
  'auth/logout'    => [AuthController::class, 'logout'],
  'users/logout'   => [AuthController::class, 'logout'],

  'register'       => [AuthController::class, 'register'],
  'auth/register'  => [AuthController::class, 'register'],
  'users/register' => [AuthController::class, 'register'],

  // Dashboard
  'dashboard'          => [DashboardController::class, 'index'],
  'dashboard/index'    => [DashboardController::class, 'index'],
  'dashboard/announce' => [DashboardController::class, 'add_announcement'],
  'dashboard/my-day'   => [DashboardController::class, 'myDay'],
  'dashboard/team'     => [DashboardController::class, 'team'],


  // خريطة جاهزية المباني
  'building-readiness'        => [BuildingReadinessController::class, 'index'],
  'building-readiness/index'  => [BuildingReadinessController::class, 'index'],
  'building-readiness/print'  => [BuildingReadinessController::class, 'printMap'],
  'building-readiness/export' => [BuildingReadinessController::class, 'export'],

  // Assets (الأجهزة)
  'assets'           => [AssetsController::class, 'index'],
  'assets/index'     => [AssetsController::class, 'index'],
  'assets/add'       => [AssetsController::class, 'add'],
  'assets/edit'      => [AssetsController::class, 'edit'],
  'assets/show'      => [AssetsController::class, 'show'],
  'assets/scan'      => [AssetsController::class, 'scan'],
  'assets/scan_lookup' => [AssetsController::class, 'scanLookup'],
  'assets/delete'    => [AssetsController::class, 'delete'],
  'assets/exportcsv' => [AssetsController::class, 'exportCsv'],
  'assets/generate_tag' => [AssetsController::class, 'generate_tag'],
  'assets/my'        => [AssetsController::class, 'my_assets'],
  'assets/my_assets' => [AssetsController::class, 'my_assets'],
  'assets/assign'    => [AssetsController::class, 'assign'],
  'assets/unassign'  => [AssetsController::class, 'unassign'],
  'assets/custody_decide' => [AssetsController::class, 'custody_decide'],
  'assets/custody_cancel' => [AssetsController::class, 'custody_cancel'],
  'assets/spec_save'   => [AssetsController::class, 'specSave'],
  'assets/spec_delete' => [AssetsController::class, 'specDelete'],
  'assets/spec_print'  => [AssetsController::class, 'specPrint'],
  'assets/spec_export' => [AssetsController::class, 'specExport'],
  'assets/spec_merge'  => [AssetsController::class, 'specMerge'],
  'assets/spec_preset' => [AssetsController::class, 'specPreset'],
  'assets/spec_distribution' => [AssetsController::class, 'specDistribution'],
  'assets/distribution_map' => [AssetsController::class, 'distributionMap'],
  'assets/spec_distribution_print' => [AssetsController::class, 'specDistributionPrint'],
  'assets/spec_distribution_export' => [AssetsController::class, 'specDistributionExport'],
  // رصد العهد العينية (تقرير رسمي من كتالوج أنواع الأجهزة)
  'reports/rasd'        => [AssetsController::class, 'rasd'],
  'reports/rasd_print'  => [AssetsController::class, 'rasdPrint'],
  'reports/rasd_export' => [AssetsController::class, 'rasdExport'],
  'reports/rasd_item_save'     => [AssetsController::class, 'rasdItemSave'],
  'reports/rasd_item_delete'   => [AssetsController::class, 'rasdItemDelete'],
  'reports/rasd_link'          => [AssetsController::class, 'rasdLink'],
  'reports/rasd_item_from_spec' => [AssetsController::class, 'rasdItemFromSpec'],
  'reports/rasd_import'        => [AssetsController::class, 'rasdImport'],
  'reports/rasd_import_confirm' => [AssetsController::class, 'rasdImportConfirm'],
  'reports/rasd_bulk_link'     => [AssetsController::class, 'rasdBulkLink'],

  // Locations
  'locations'        => [LocationsController::class, 'index'],
  'locations/index'  => [LocationsController::class, 'index'],
  'locations/add'    => [LocationsController::class, 'add'],
  'locations/edit'   => [LocationsController::class, 'edit'],
  'locations/delete' => [LocationsController::class, 'delete'],
  'locations/merge_preview' => [LocationsController::class, 'mergePreview'],
  'locations/merge_confirm' => [LocationsController::class, 'mergeConfirm'],
  'locations/cleanup_duplicates' => [LocationsController::class, 'cleanupDuplicates'],

  // Users
  'users'          => [UsersController::class, 'index'],
  'users/index'    => [UsersController::class, 'index'],
  'users/add'      => [UsersController::class, 'add'],
  'users/edit'     => [UsersController::class, 'edit'],
  'users/delete'   => [UsersController::class, 'delete'],
  'users/reset_password' => [UsersController::class, 'resetPassword'],
  'users/change_role'    => [UsersController::class, 'changeRole'],
  'users/profile'  => [UsersController::class, 'profile'],
  'users/show'     => [UsersController::class, 'show'],
  'users/requests' => [UsersController::class, 'requests'],
  'users/approve'  => [UsersController::class, 'approve'],
  'users/reject'   => [UsersController::class, 'reject'],

  // Tickets (الدعم الفني)
  'tickets'               => [TicketsController::class, 'index'],
  'tickets/index'         => [TicketsController::class, 'index'],
  'tickets/add'           => [TicketsController::class, 'add'],
  'tickets/show'          => [TicketsController::class, 'show'],
  'tickets/preview'       => [TicketsController::class, 'preview'],
  'tickets/print'         => [TicketsController::class, 'printTicket'],
  'tickets/print_list'    => [TicketsController::class, 'printList'],
  'tickets/export_list'   => [TicketsController::class, 'exportList'],
  'tickets/update_status' => [TicketsController::class, 'update_status'],
  'tickets/closure_decision' => [TicketsController::class, 'closure_decision'],
  'tickets/comment'       => [TicketsController::class, 'comment'],
  'tickets/escalate'      => [TicketsController::class, 'escalate'],
  'tickets/upload'        => [TicketsController::class, 'upload'],
  'tickets/toggle_place'  => [TicketsController::class, 'toggle_place'],
  'tickets/edit_details'  => [TicketsController::class, 'edit_details'],
  'tickets/duplicates'    => [TicketsController::class, 'duplicates'],
  'tickets/attachment'    => [TicketsController::class, 'attachment'],

  // SpareParts (المفاتيح كلها بحروف صغيرة: $routeKey مخفّض،
  // فأي مفتاح بحرف كبير ما يوصل له أبداً وكان مكرراً ميتاً)
  'spareparts/adjust'    => ['SparePartsController', 'adjust'],
  'spare_parts/show'     => ['SparePartsController', 'show'],
  'spareparts/show'      => ['SparePartsController', 'show'],
  'spareparts/compat_add'    => ['SparePartsController', 'compatAdd'],
  'spare_parts/compat_add'   => ['SparePartsController', 'compatAdd'],
  'spareparts/compat_remove' => ['SparePartsController', 'compatRemove'],
  'spare_parts/compat_remove' => ['SparePartsController', 'compatRemove'],
  'spareparts/transfer'  => ['SparePartsController', 'transfer'],
  'spare_parts/transfer' => ['SparePartsController', 'transfer'],

  // SpareParts Stocktake (جرد مخزون قطع الغيار)
  'spareparts/stocktake'         => ['SparePartsController', 'stocktake'],
  'spare_parts/stocktake'        => ['SparePartsController', 'stocktake'],
  'spareparts/stocktake_start'   => ['SparePartsController', 'stocktakeStart'],
  'spare_parts/stocktake_start'  => ['SparePartsController', 'stocktakeStart'],
  'spareparts/stocktake_save'    => ['SparePartsController', 'stocktakeSave'],
  'spare_parts/stocktake_save'   => ['SparePartsController', 'stocktakeSave'],
  'spareparts/stocktake_finish'  => ['SparePartsController', 'stocktakeFinish'],
  'spare_parts/stocktake_finish' => ['SparePartsController', 'stocktakeFinish'],
  'spareparts/stocktake_cancel'  => ['SparePartsController', 'stocktakeCancel'],
  'spare_parts/stocktake_cancel' => ['SparePartsController', 'stocktakeCancel'],

  // SpareParts Movements (JSON)
  'spareparts/movements'  => ['SparePartsController', 'movements'],
  'spare_parts/movements' => ['SparePartsController', 'movements'],

  // API (JSON)
  'api/locations'     => ['ApiController', 'locations'],
  'api/location_path' => ['ApiController', 'location_path'],

  // Reports
  'reports'                    => [ReportsController::class, 'index'],
  'reports/index'              => [ReportsController::class, 'index'],
  'reports/repeat_faults'      => [ReportsController::class, 'repeatFaults'],
  'reports/weekly'             => [ReportsController::class, 'weekly'],
  'reports/weekly_print'       => [ReportsController::class, 'weeklyPrint'],
  'reports/weekly_export'      => [ReportsController::class, 'weeklyExport'],
  'reports/export'             => [ReportsController::class, 'export'],
  'reports/print'              => [ReportsController::class, 'printReport'],
  'reports/official_from_tickets' => [ReportsController::class, 'officialFromTickets'],
  'reports/official'           => [ReportsController::class, 'officialIndex'],
  'reports/official_form'      => [ReportsController::class, 'officialForm'],
  'reports/official_save'      => [ReportsController::class, 'officialSave'],
  'reports/official_approval_decision' => [ReportsController::class, 'officialApprovalDecision'],
  'reports/official_delete'    => [ReportsController::class, 'officialDelete'],
  'reports/official_duplicate' => [ReportsController::class, 'officialDuplicate'],
  'reports/official_print'     => [ReportsController::class, 'officialPrint'],
  'reports/official_photo'     => [ReportsController::class, 'officialPhoto'],

  // Actions (صفحة الإجراءات)
  'actions'       => [ActionsController::class, 'index'],
  'actions/index' => [ActionsController::class, 'index'],

  // إحصائيات الاستخدام الداخلية (عدّادات مجمعة، نفس صلاحية سجل الحركات)
  'stats'       => [StatsController::class, 'index'],
  'stats/index' => [StatsController::class, 'index'],

  // Help
  'help'       => [HelpController::class, 'index'],
  'help/index' => [HelpController::class, 'index'],

  // Settings & Scheduled Reports
  'settings'                     => [SettingsController::class, 'index'],
  'settings/index'               => [SettingsController::class, 'index'],
  'settings/save'                => [SettingsController::class, 'save'],
  'settings/test_email'          => [SettingsController::class, 'testEmail'],
  'settings/backup_create'       => [SettingsController::class, 'backupCreate'],
  'settings/backup_download'     => [SettingsController::class, 'backupDownload'],
  'settings/backup_delete'       => [SettingsController::class, 'backupDelete'],
  'settings/backup_save'         => [SettingsController::class, 'backupSaveSettings'],
  'settings/identity_save'       => [SettingsController::class, 'identitySave'],
  'settings/identity_delete_logo'=> [SettingsController::class, 'identityDeleteLogo'],
  'settings/suite_save'          => [SettingsController::class, 'suiteSave'],
  'settings/departments_save'    => [SettingsController::class, 'departmentsSave'],
  'settings/mgmt_link'           => [SettingsController::class, 'mgmtLink'],
  'settings/booking_approval_save' => [SettingsController::class, 'bookingApprovalSave'],
  'settings/ticket_template_save' => [SettingsController::class, 'ticketTemplateSave'],
  'settings/ticket_template_toggle' => [SettingsController::class, 'ticketTemplateToggle'],

  // لوحة إدارة برابط سري بدون دخول (الرمز بالمسار mgmt/<token> أو ?k=)
  'mgmt'                         => [MgmtController::class, 'index'],
  'session/ping'                 => [AuthController::class, 'ping'],

  // Global Search
  'search/global' => [SearchController::class, 'global'],

  // Stocktake (الجرد بالـ QR)
  'stocktake'              => [StocktakeController::class, 'index'],
  'stocktake/index'        => [StocktakeController::class, 'index'],
  'stocktake/create'       => [StocktakeController::class, 'create'],
  'stocktake/scan'         => [StocktakeController::class, 'scan'],
  'stocktake/process_scan' => [StocktakeController::class, 'processScan'],
  'stocktake/complete'     => [StocktakeController::class, 'complete'],

  // Bulk Excel Import
  'import/assets'   => [ImportController::class, 'assets'],
  'import/template' => [ImportController::class, 'template'],
  'import/preview'  => [ImportController::class, 'preview'],
  'import/sheet'    => [ImportController::class, 'sheet'],
  'import/commit'   => [ImportController::class, 'commit'],
  'import/clear'    => [ImportController::class, 'clear'],
  'import/mapping'  => [ImportController::class, 'mapping'],
  'import/mapping_delete' => [ImportController::class, 'deleteMappingTemplate'],
  'import/default_location' => [ImportController::class, 'applyDefaultLocation'],

  // Labs (المعامل ومجموعات الأجهزة)
  'labs'               => [LabsController::class, 'index'],
  'labs/index'         => [LabsController::class, 'index'],
  'labs/show'          => [LabsController::class, 'show'],
  'labs/save'          => [LabsController::class, 'save'],
  'labs/delete'        => [LabsController::class, 'delete'],
  'labs/group_save'    => [LabsController::class, 'groupSave'],
  'labs/group_delete'  => [LabsController::class, 'groupDelete'],
  'labs/group_adjust'  => [LabsController::class, 'groupAdjust'],
  'labs/print'         => [LabsController::class, 'printList'],
  'labs/export_csv'    => [LabsController::class, 'exportCsv'],
  'labs/export_excel'  => [LabsController::class, 'exportExcel'],
  'labs/import_preview'=> [LabsController::class, 'importPreview'],
  'labs/import_commit' => [LabsController::class, 'importCommit'],
  'labs/import_clear'  => [LabsController::class, 'importClear'],

  // Classrooms (القاعات الدراسية وعناصر تجهيزها)
  'classrooms'               => [ClassroomsController::class, 'index'],
  'classrooms/index'         => [ClassroomsController::class, 'index'],
  'classrooms/show'          => [ClassroomsController::class, 'show'],
  'classrooms/save'          => [ClassroomsController::class, 'save'],
  'classrooms/delete'        => [ClassroomsController::class, 'delete'],
  'classrooms/item_save'     => [ClassroomsController::class, 'itemSave'],
  'classrooms/item_delete'   => [ClassroomsController::class, 'itemDelete'],
  'classrooms/item_adjust'   => [ClassroomsController::class, 'itemAdjust'],
  'classrooms/item_status'   => [ClassroomsController::class, 'itemStatus'],
  'classrooms/item_template' => [ClassroomsController::class, 'itemTemplate'],
  'classrooms/ticket'        => [ClassroomsController::class, 'ticket'],
  'classrooms/print'         => [ClassroomsController::class, 'printList'],
  'classrooms/export_csv'    => [ClassroomsController::class, 'exportCsv'],
  'classrooms/export_excel'  => [ClassroomsController::class, 'exportExcel'],
  'classrooms/import_preview'=> [ClassroomsController::class, 'importPreview'],
  'classrooms/import_preview_status'=> [ClassroomsController::class, 'importPreviewStatus'],
  'classrooms/import_commit' => [ClassroomsController::class, 'importCommit'],
  'classrooms/import_clear'  => [ClassroomsController::class, 'importClear'],

  // Warehouses & Offices (المستودعات والمكاتب، نفس كنترولر القاعات بوضع places)
  'places'               => [ClassroomsController::class, 'index'],
  'places/index'         => [ClassroomsController::class, 'index'],
  'places/show'          => [ClassroomsController::class, 'show'],
  'places/save'          => [ClassroomsController::class, 'save'],
  'places/delete'        => [ClassroomsController::class, 'delete'],
  'places/item_save'     => [ClassroomsController::class, 'itemSave'],
  'places/item_delete'   => [ClassroomsController::class, 'itemDelete'],
  'places/item_adjust'   => [ClassroomsController::class, 'itemAdjust'],
  'places/item_status'   => [ClassroomsController::class, 'itemStatus'],
  'places/item_template' => [ClassroomsController::class, 'itemTemplate'],
  'places/ticket'        => [ClassroomsController::class, 'ticket'],
  'places/print'         => [ClassroomsController::class, 'printList'],
  'places/export_csv'    => [ClassroomsController::class, 'exportCsv'],
  'places/export_excel'  => [ClassroomsController::class, 'exportExcel'],
  'places/import_preview'=> [ClassroomsController::class, 'importPreview'],
  'places/import_preview_status'=> [ClassroomsController::class, 'importPreviewStatus'],
  'places/import_commit' => [ClassroomsController::class, 'importCommit'],
  'places/import_clear'  => [ClassroomsController::class, 'importClear'],
  'places/qr_stickers'   => [ClassroomsController::class, 'qrStickers'],

  // الجولات الميدانية الدورية (معامل وقاعات، أي موظف مخوّل)
  'inspections'              => [InspectionsController::class, 'index'],
  'inspections/index'        => [InspectionsController::class, 'index'],
  'inspections/show'         => [InspectionsController::class, 'show'],
  'inspections/create'       => [InspectionsController::class, 'create'],
  'inspections/save'         => [InspectionsController::class, 'save'],
  'inspections/finish'       => [InspectionsController::class, 'finish'],
  'inspections/reopen'       => [InspectionsController::class, 'reopen'],
  'inspections/delete'       => [InspectionsController::class, 'delete'],
  'inspections/print'        => [InspectionsController::class, 'printTour'],
  'inspections/export_excel' => [InspectionsController::class, 'exportExcel'],

  // حجز المعامل والقاعات بالساعة
  'bookings'        => [BookingsController::class, 'index'],
  'bookings/index'  => [BookingsController::class, 'index'],
  'bookings/create' => [BookingsController::class, 'create'],
  'bookings/update' => [BookingsController::class, 'update'],
  'bookings/cancel' => [BookingsController::class, 'cancel'],
  'bookings/move'   => [BookingsController::class, 'move'],
  'bookings/availability' => [BookingsController::class, 'availability'],
  'bookings/history' => [BookingsController::class, 'history'],
  'bookings/waitlist-join' => [BookingsController::class, 'waitlistJoin'],
  'bookings/waitlist-leave' => [BookingsController::class, 'waitlistLeave'],
  'bookings/waitlist-claim' => [BookingsController::class, 'waitlistClaim'],
  'bookings/approve' => [BookingsController::class, 'approve'],
  'bookings/reject' => [BookingsController::class, 'reject'],
  'bookings/analytics' => [BookingsController::class, 'analytics'],
  'bookings/analytics-print' => [BookingsController::class, 'analyticsPrint'],
  'bookings/analytics-export' => [BookingsController::class, 'analyticsExport'],
  'bookings/copy'   => [BookingsController::class, 'copy'],
  'bookings/ics'    => [BookingsController::class, 'ics'],
  'bookings/export' => [BookingsController::class, 'export'],
  'bookings/print'  => [BookingsController::class, 'printSchedule'],

  // الأرشيف الموحّد: كل ملفات النظام بمكان واحد
  'archive'        => [ArchiveController::class, 'index'],
  'archive/index'  => [ArchiveController::class, 'index'],
  'archive/upload' => [ArchiveController::class, 'upload'],
  'archive/update' => [ArchiveController::class, 'update'],
  'archive/delete' => [ArchiveController::class, 'delete'],
  'archive/file'   => [ArchiveController::class, 'file'],

  // بلاغ قاعة بالباركود (بريد جامعي + رمز، تذاكر فقط)
  'qr'              => [QrReportController::class, 'classroom'],
  'qr/classroom'    => [QrReportController::class, 'classroom'],
  'qr/place'        => [QrReportController::class, 'classroom'],
  'qr/send_code'    => [QrReportController::class, 'sendCode'],
  'qr/verify'       => [QrReportController::class, 'verify'],
  'qr/tickets'      => [QrReportController::class, 'tickets'],
  'qr/create'       => [QrReportController::class, 'create'],
  'qr/logout'       => [QrReportController::class, 'logout'],

  // المستفيدون (بلاغات الباركود، بدون حساب أو صلاحية)
  'beneficiaries'              => [BeneficiariesController::class, 'index'],
  'beneficiaries/index'        => [BeneficiariesController::class, 'index'],
  'beneficiaries/show'         => [BeneficiariesController::class, 'show'],
  'beneficiaries/update'       => [BeneficiariesController::class, 'update'],
  'beneficiaries/toggle_block' => [BeneficiariesController::class, 'toggleBlock'],
  'beneficiaries/delete'       => [BeneficiariesController::class, 'delete'],
  'classrooms/qr_stickers' => [ClassroomsController::class, 'qrStickers'],

  // Software Licenses (تراخيص البرامج)
  'licenses'          => [LicensesController::class, 'index'],
  'licenses/index'    => [LicensesController::class, 'index'],
  'licenses/add'      => [LicensesController::class, 'add'],
  'licenses/edit'     => [LicensesController::class, 'edit'],
  'licenses/show'     => [LicensesController::class, 'show'],
  'licenses/assign'   => [LicensesController::class, 'assign'],
  'licenses/unassign' => [LicensesController::class, 'unassign'],
  'licenses/delete'   => [LicensesController::class, 'delete'],

  // Satisfaction Surveys (استبيان الرضا)
  'surveys'        => [SurveysController::class, 'index'],
  'surveys/index'  => [SurveysController::class, 'index'],
  'surveys/rate'   => [SurveysController::class, 'rate'],
  'surveys/submit' => [SurveysController::class, 'submit'],
  'surveys/submit_ticket' => [SurveysController::class, 'submitTicket'],
  'qr/rate'        => [QrReportController::class, 'rate'],

  // Roles & Permissions (الصلاحيات والأدوار)
  'roles'             => [RolesController::class, 'index'],
  'roles/index'       => [RolesController::class, 'index'],
  'roles/save_matrix' => [RolesController::class, 'saveMatrix'],
  'roles/restore_defaults' => [RolesController::class, 'restoreDefaults'],
  'roles/save_scope'  => [RolesController::class, 'saveScope'],
  'roles/create_role' => [RolesController::class, 'createRole'],
  'roles/delete_role' => [RolesController::class, 'deleteRole'],
  'roles/rollback'    => [RolesController::class, 'rollback'],
  'roles/save_override'   => [RolesController::class, 'saveOverride'],
'roles/revoke_override' => [RolesController::class, 'revokeOverride'],
'roles/start_preview'   => [RolesController::class, 'startPreview'],
'roles/stop_preview'    => [RolesController::class, 'stopPreview'],
  'notifications/mark_read'     => [NotificationsController::class, 'markRead'],
  'notifications/mark_all_read' => [NotificationsController::class, 'markAllRead'],
  'notifications/push_key'         => [NotificationsController::class, 'pushKey'],
  'notifications/push_subscribe'   => [NotificationsController::class, 'pushSubscribe'],
  'notifications/push_unsubscribe' => [NotificationsController::class, 'pushUnsubscribe'],
];

// -------------------------
// Dispatch
// -------------------------
$route = normalize_route((string)($_GET['page'] ?? 'dashboard/index'));
$routeKey = strtolower($route);

// وحدات معطّلة مؤقتاً (التراخيص والجرد بالـ QR والأرشيف): الكود والبيانات باقية،
// لكن المسارات لا تُفتح حتى يُعاد تفعيل العلم في feature_flags_helper.
$disabledFeatureModule = null;
if (($routeKey === 'licenses' || str_starts_with($routeKey, 'licenses/'))
    && !(function_exists('featureLicensesEnabled') && featureLicensesEnabled())) {
  $disabledFeatureModule = 'licenses';
} elseif (($routeKey === 'stocktake' || str_starts_with($routeKey, 'stocktake/'))
    && !(function_exists('featureStocktakeEnabled') && featureStocktakeEnabled())) {
  $disabledFeatureModule = 'stocktake';
} elseif (($routeKey === 'archive' || str_starts_with($routeKey, 'archive/'))
    && !(function_exists('featureArchiveEnabled') && featureArchiveEnabled())) {
  $disabledFeatureModule = 'archive';
}
if ($disabledFeatureModule !== null) {
  flash('access_denied', function_exists('t') ? t('msg_feature_disabled') : 'هذه الميزة موقوفة حالياً.', 'alert alert-warning');
  redirect(url('dashboard/index'));
  exit;
}

// -------------------------
// حدّ معدّل للنهايات الثقيلة/الحساسة (بحث، تصدير، طباعة، نسخ احتياطي)
// الحدود سخية للاستخدام الطبيعي وتوقف الحلقات الآلية بس، والعدّ على
// المستخدم المسجل (أو العنوان بدون جلسة). صور التقارير والمرفقات
// مستثناة: صفحة طباعة واحدة تطلب صوراً كثيرة بشكل طبيعي.
// -------------------------
if (function_exists('rateLimitHit')) {
  $rateRule = null; // [bucket, limit, windowSeconds]
  if ($routeKey === 'search/global') {
    $rateRule = ['search_global', 240, 60];
  } elseif (in_array($routeKey, ['settings/backup_download', 'settings/backup_create'], true)) {
    $rateRule = ['backup', 10, 3600];
  } elseif ($routeKey === 'settings/test_email') {
    $rateRule = ['test_email', 10, 3600];
  } elseif (str_contains($routeKey, 'export') || str_ends_with($routeKey, '/template')
      || str_ends_with($routeKey, 'item_template')) {
    $rateRule = ['export', 30, 3600];
  } elseif (str_contains($routeKey, 'print') || $routeKey === 'assets/labels'
      || str_ends_with($routeKey, 'qr_stickers')) {
    $rateRule = ['print', 60, 3600];
  }

  if ($rateRule !== null) {
    $rateResult = rateLimitHit($rateRule[0], rateLimitActorKey(), $rateRule[1], $rateRule[2]);
    if (!$rateResult['allowed']) {
      $retryAfter = max(1, (int)$rateResult['retry_after']);
      $rateMessage = function_exists('t')
        ? t('msg_rate_limited', ['minutes' => rateLimitRetryMinutes($retryAfter)])
        : 'طلبات كثيرة في وقت قصير، يرجى المحاولة بعد قليل.';
      header('Retry-After: ' . $retryAfter);
      if ($routeKey === 'search/global') {
        header('Content-Type: application/json; charset=utf-8', true, 429);
        echo json_encode([
          'ok' => false,
          'groups' => [],
          'message' => $rateMessage,
          'retry_after' => $retryAfter,
        ], JSON_UNESCAPED_UNICODE);
        exit;
      }
      http_response_code(429);
      flash('app_msg', $rateMessage, 'alert alert-warning');
      $back = url('dashboard/index');
      $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
      $refererHost = $referer !== '' ? (string)parse_url($referer, PHP_URL_HOST) : '';
      $requestHost = function_exists('securityRequestHost') ? securityRequestHost() : '';
      if ($referer !== '' && $refererHost !== '' && $requestHost !== ''
          && strtolower($refererHost) === strtolower(trim($requestHost, '[]'))) {
        $back = $referer;
      } elseif (str_starts_with($routeKey, 'settings/')) {
        $back = url('settings/index');
      }
      redirect($back);
      exit;
    }
  }
}

// عدّاد زيارات الأقسام (إحصائيات داخلية مجمعة): ينعدّ بعد ما
// تخلص الصفحة بنجاح، مو قبل فحص الصلاحية، فالرفض (تحويل/403)
// والـ404 والصيانة ما تضخم قسماً ما انفتح فعلياً. المسارات الخاصة
// بقطع الغيار (add/edit/delete/print/export) مو بجدول المسارات،
// فتنذكر هنا صراحة حتى ما تنقص زيارات صفحاتها من العدّ.
$usageKnownRoute = isset($routes[$routeKey]) || in_array($routeKey, [
  'spare_parts', 'spareparts', 'spare_parts/index', 'spareparts/index',
  'spare_parts/add', 'spareparts/add', 'spare_parts/edit', 'spareparts/edit',
  'spare_parts/delete', 'spareparts/delete',
  'spare_parts/print', 'spareparts/print',
  'spare_parts/export', 'spareparts/export',
  'assets/print', 'assets/labels',
], true);
if ($usageKnownRoute && class_exists('UsageStat')) {
  $usageRouteKey = $routeKey;
  $usageMethod = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
  register_shutdown_function(static function () use ($usageRouteKey, $usageMethod): void {
    $status = http_response_code();
    if ($status !== false && ($status < 200 || $status >= 300)) {
      return;
    }
    $err = error_get_last();
    if ($err && in_array((int)$err['type'],
        [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
      return;
    }
    foreach (headers_list() as $header) {
      $lower = strtolower($header);
      if (str_starts_with($lower, 'location:')
          || str_starts_with($lower, 'content-disposition:')) {
        return;
      }
      if (str_starts_with($lower, 'content-type:')
          && !str_contains($lower, 'text/html')) {
        return;
      }
    }
    UsageStat::recordVisit($usageRouteKey, $usageMethod);
  });
}

try {
  // لوحة الإدارة: الرمز جزء من المسار وحساس لحالة الأحرف،
  // فناخذه من $route الأصلي مو من $routeKey المخفّض
  if (str_starts_with($routeKey, 'mgmt/')) {
    (new MgmtController())->index(substr($route, strlen('mgmt/')));
    exit;
  }

  // Special routes that need method_exists protection (print/labels)
  if ($routeKey === 'assets/print') {
    $c = new AssetsController();
    safe_call(
      $c,
      'print_list',
      'assets/index',
      'ميزة الطباعة غير موجودة في AssetsController (print_list).'
    );
    exit;
  }

  if ($routeKey === 'assets/labels') {
    $c = new AssetsController();
    safe_call(
      $c,
      'print_labels',
      'assets/index',
      'ميزة الملصقات غير موجودة في AssetsController (print_labels).'
    );
    exit;
  }

  // مسارات قطع الغيار اللي مو بالجدول فوق (index/print/export/add/edit/delete):
  // show/movements/adjust/transfer بالجدول، فما تتكرر هنا.
  if (in_array($routeKey, ['spare_parts', 'spareparts', 'spare_parts/index', 'spareparts/index'], true)) {
    if (class_exists('SparePartsController')) {
      (new SparePartsController())->index();
    } else {
      (new DashboardController())->index();
    }
    exit;
  }

  // SpareParts Print
  if (in_array($routeKey, ['spareparts/print', 'spare_parts/print'], true)) {
    if (class_exists('SparePartsController')) {
      (new SparePartsController())->printList();
    } else {
      (new DashboardController())->index();
    }
    exit;
  }

  // SpareParts Export Excel (XLSX, CSV fallback)
  if (in_array($routeKey, ['spareparts/export', 'spare_parts/export'], true)) {
    if (class_exists('SparePartsController')) {
      (new SparePartsController())->exportExcel();
    } else {
      (new DashboardController())->index();
    }
    exit;
  }

  if (in_array($routeKey, ['spare_parts/add', 'spareparts/add'], true)) {
    if (class_exists('SparePartsController')) {
      (new SparePartsController())->add();
    } else {
      (new DashboardController())->index();
    }
    exit;
  }

  if (in_array($routeKey, ['spare_parts/edit', 'spareparts/edit'], true)) {
    if (class_exists('SparePartsController')) {
      (new SparePartsController())->edit();
    } else {
      (new DashboardController())->index();
    }
    exit;
  }

  if (in_array($routeKey, ['spare_parts/delete', 'spareparts/delete'], true)) {
    if (class_exists('SparePartsController')) {
      (new SparePartsController())->delete();
    } else {
      (new DashboardController())->index();
    }
    exit;
  }

  // Normal routes
  if (isset($routes[$routeKey])) {
    [$class, $method] = $routes[$routeKey];

    if (!class_exists($class)) {
      throw new RuntimeException("Controller not found: {$class}");
    }

    $controller = new $class();
    if (!method_exists($controller, $method)) {
      throw new RuntimeException("Method not found: {$class}::{$method}()");
    }

    $controller->$method();
  } else {
    // مسار مو معروف (يشمل ..): 404، مو لوحة متابعة بصمت
    render_not_found($routeKey);
  }
} catch (Throwable $e) {
  error_log('[dispatch] ' . get_class($e) . ': ' . $e->getMessage()
    . ' in ' . $e->getFile() . ':' . $e->getLine());
  // Friendly error message (and keep debug info if in dev)
  if (defined('APP_ENV') && constant('APP_ENV') === 'production') {
    echo "<h3>حدث خطأ غير متوقع</h3>";
    echo "<p>يرجى المحاولة مرة أخرى أو التواصل مع مسؤول النظام.</p>";
  } else {
    echo "<h3>Router Error</h3>";
    echo "<pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
    echo "<pre>" . htmlspecialchars($e->getTraceAsString()) . "</pre>";
  }
}