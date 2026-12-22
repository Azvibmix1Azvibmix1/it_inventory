<?php
// app/helpers/session_helper.php

// ✅ أهم سطر: لازم تفتح Session قبل أي استخدام لـ $_SESSION
// عبر secureSessionStart عشان تنضبط كوكي الجلسة (HttpOnly/SameSite/
// Secure عند https) وترويسات الأمان قبل بدء الجلسة، مهما كانت
// نقطة الدخول (index أو ajax).
if (is_file(__DIR__ . '/security_helper.php')) {
  require_once __DIR__ . '/security_helper.php';
}
if (function_exists('secureSessionStart')) {
  secureSessionStart();
} elseif (session_status() === PHP_SESSION_NONE) {
  session_start();
}

/**
 * Flash message helper
 */
function flash($name = '', $message = '', $class = 'alert alert-success')
{
  if ($name === '') return;

  if ($message !== '') {
    $_SESSION[$name] = $message;
    $_SESSION[$name . '_class'] = $class;
    return;
  }

  if (!empty($_SESSION[$name])) {
    $msg = (string)$_SESSION[$name];
    $cls = trim((string)($_SESSION[$name . '_class'] ?? $class));
    if ($cls === '') $cls = 'alert alert-success';

    // اختيار الأيقونة تلقائياً حسب نوع التنبيه
    $icon = 'bi-info-circle-fill';
    if (strpos($cls, 'alert-success') !== false) {
      $icon = 'bi-check-circle-fill';
    } elseif (strpos($cls, 'alert-danger') !== false) {
      $icon = 'bi-exclamation-octagon-fill';
    } elseif (strpos($cls, 'alert-warning') !== false) {
      $icon = 'bi-exclamation-triangle-fill';
    }

    // إضافة كلاسات الثيم الموحّد وقابلية الإغلاق
    foreach (['alert', 'alert-dismissible', 'fade', 'show', 'flash-banner', 'no-print'] as $extra) {
      if (strpos($cls, $extra) === false) {
        $cls .= ' ' . $extra;
      }
    }

    echo '<div class="' . htmlspecialchars($cls, ENT_QUOTES, 'UTF-8') . '" role="alert">'
      . '<i class="bi ' . $icon . ' flash-ico" aria-hidden="true"></i>'
      . '<div class="flex-grow-1">' . htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') . '</div>'
      . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>'
      . '</div>';

    unset($_SESSION[$name], $_SESSION[$name . '_class']);
  }
}

/**
 * Redirect helper
 */
function redirect($location)
{
  // الروابط القديمة index.php?page=... تتحوّل للنظيفة تلقائياً
  if (function_exists('cleanLegacyUrl')) {
    $location = cleanLegacyUrl((string) $location);
  }
  // معاينة استيراد القاعات تُطلب بـ fetch: أي تحويل مبكر من
  // الصلاحيات/الدخول/CSRF لازم يرجع JSON صريح، وإلا fetch يتبع
  // Location ويحمّل صفحة HTML كاملة بصمت ثم يبقى المودال معلّقاً
  // على نفس الصفحة (تغيير # بس ما يعيد التحميل).
  if (($_SERVER['HTTP_X_IMPORT_PREVIEW'] ?? '') === 'fetch') {
    $body = json_encode([
      'ok' => true,
      'redirect' => (string) $location,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($body === false) {
      $body = '{"ok":true,"redirect":"/"}';
    }
    while (ob_get_level() > 0) {
      if (!@ob_end_clean()) break;
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
      session_write_close();
    }
    if (!headers_sent()) {
      header('Content-Type: application/json; charset=UTF-8');
      header('Cache-Control: no-store, no-cache, must-revalidate');
      header('Content-Length: ' . strlen($body));
      header('Connection: close');
    }
    echo $body;
    @flush();
    exit;
  }
  header('Location: ' . $location);
  exit;
}

/**
 * Auth helpers
 */



/**
 * Role helpers
 */






if (!function_exists('currentRole')) {
    function currentRole(): string
    {
        return normalizeRole($_SESSION['user_role'] ?? 'user');
    }
}


/**
 * جلب حساب من قاعدة البيانات لفحص الجلسة: null = تعذّر الفحص
 * (خطأ/جدول قديم) فلا نكسر الموقع، و['found'=>false] = انحذف.
 */
function sessionAccountRow(int $userId): ?array
{
  if ($userId <= 0 || !class_exists('Database')) return null;
  try {
    $db = new Database();
    try {
      $db->query("SELECT role, COALESCE(is_active, 1) AS is_active FROM users WHERE id = :id LIMIT 1");
      $db->bind(':id', $userId);
      $row = $db->single();
    } catch (Throwable $e) {
      // نسخة قديمة بدون عمود is_active: الدور بس، والحالة مفعّلة
      $db->query("SELECT role, 1 AS is_active FROM users WHERE id = :id LIMIT 1");
      $db->bind(':id', $userId);
      $row = $db->single();
    }
    if (!$row) return ['found' => false, 'role' => 'user', 'is_active' => 0];
    return [
      'found' => true,
      'role' => normalizeRole($row->role ?? 'user'),
      'is_active' => (int)($row->is_active ?? 1),
    ];
  } catch (Throwable $e) {
    return null;
  }
}

/** إنهاء جلسة حساب انحذف/توقّف/لسا بانتظار الموافقة والرجوع للدخول */
function endInactiveSession(bool $json = false): void
{
  $message = function_exists('t') ? t('msg_auth_inactive') : 'حسابك موقوف حالياً. يرجى التواصل مع مسؤول النظام.';
  $_SESSION = [];
  if (function_exists('expireSessionCookie')) {
    expireSessionCookie();
  }
  if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
  }
  if ($json) {
    header('Content-Type: application/json; charset=utf-8', true, 401);
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
  }
  if (function_exists('secureSessionStart')) {
    secureSessionStart();
  } elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
  }
  flash('auth_error', $message, 'alert alert-warning');
  redirect(url('login'));
  exit;
}

/**
 * ✅ مزامنة الجلسة مع قاعدة البيانات بكل طلب محمي:
 * - الدور تغيّر من الإدارة: ينعكس فوراً (ما يبقى الدور القديم بالجلسة).
 * - الحساب توقّف (0) أو لسا بانتظار الموافقة (2) أو انحذف: تنتهي جلسته.
 * - وقت المعاينة: يُفحص حساب المشرف الأصلي وحساب المعاينة معاً؛
 *   توقّف المعايَن يرجّع المشرف لحسابه، وتوقّف المشرف ينهي الجلسة.
 * تعذّر الفحص (خطأ قاعدة) لا يكسر الموقع ولا يطرد أحداً.
 */
function syncSessionRole(bool $json = false)
{
  if (!isLoggedIn()) return;
  static $checkedKey = '';
  $impersonator = (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator']))
    ? $_SESSION['impersonator'] : null;
  $key = (int)$_SESSION['user_id'] . ':' . (int)($impersonator['user_id'] ?? 0);
  if ($checkedKey === $key) return;
  $checkedKey = $key;

  if ($impersonator !== null) {
    $orig = sessionAccountRow((int)($impersonator['user_id'] ?? 0));
    if ($orig !== null && (!$orig['found'] || $orig['is_active'] !== 1)) {
      endInactiveSession($json);
    }
    if ($orig !== null && normalizeRole($impersonator['user_role'] ?? null) !== $orig['role']) {
      $_SESSION['impersonator']['user_role'] = $orig['role'];
    }
    $target = sessionAccountRow((int)$_SESSION['user_id']);
    if ($target !== null && (!$target['found'] || $target['is_active'] !== 1)) {
      // المعايَن توقّف/انحذف أثناء المعاينة: ارجع لحساب المشرف الأصلي
      $_SESSION['user_id'] = (int)$impersonator['user_id'];
      $_SESSION['user_name'] = (string)($impersonator['user_name'] ?? '');
      $_SESSION['name'] = (string)($impersonator['user_name'] ?? '');
      $_SESSION['user_email'] = (string)($impersonator['user_email'] ?? '');
      $_SESSION['user_role'] = $orig !== null ? $orig['role'] : (string)($impersonator['user_role'] ?? 'user');
      unset($_SESSION['impersonator']);
      if (function_exists('regenerateSessionId')) {
        regenerateSessionId(true);
      }
      if ($json) {
        header('Content-Type: application/json; charset=utf-8', true, 403);
        echo json_encode(['ok' => false, 'message' => function_exists('t') ? t('msg_auth_inactive') : 'الحساب موقوف.'], JSON_UNESCAPED_UNICODE);
        exit;
      }
      flash('app_msg', function_exists('t') ? t('msg_auth_inactive') : 'الحساب موقوف حالياً.', 'alert alert-warning');
      redirect(url('dashboard/index'));
      exit;
    }
    if ($target !== null && normalizeRole($_SESSION['user_role'] ?? null) !== $target['role']) {
      $_SESSION['user_role'] = $target['role'];
    }
    return;
  }

  $account = sessionAccountRow((int)$_SESSION['user_id']);
  if ($account === null) return;
  if (!$account['found'] || $account['is_active'] !== 1) {
    endInactiveSession($json);
  }
  if (normalizeRole($_SESSION['user_role'] ?? null) !== $account['role']) {
    $_SESSION['user_role'] = $account['role'];
    // الدور تغيّر من الإدارة أثناء الجلسة: معرّف جديد لمستوى
    // الصلاحية الجديد (بدون تدوير CSRF عشان طلب POST الحالي ما ينكسر)
    if (function_exists('regenerateSessionId')) {
      regenerateSessionId();
    }
  }
}

/**
 * ✅ صلاحيات عامة
 */

function requireManageUsers($redirectTo = null): void {
    requirePermission('users.manage', $redirectTo ?? url('dashboard'));
  }

function requireUsersView($redirectTo = null) {
  requirePermission('users.view', $redirectTo ?? url('dashboard'));
}

function requireUsersManage($redirectTo = null) {
  requirePermission('users.manage', $redirectTo ?? url('dashboard'));
}


/**
 * ===========================
 * ✅ صلاحيات على مستوى "الموقع"
 * ===========================
 * تعتمد على جدول locations_permissions
 */
function canManageLocation($locationId, $action = 'manage')
{
  if (!isLoggedIn()) return false;
  $role = currentRole();

  // سوبر أدمن دائمًا
  if (in_array($role, ['super_admin', 'superadmin'], true)) return true;


  $locationId = (int)$locationId;
  if ($locationId <= 0) return false;

  // إذا Database غير محمّل: admin/manager فقط
  if (!class_exists('Database')) {
    return ($role === 'admin' || $role === 'manager');
  }

  try {
    $db = new Database();

    // 1) صلاحية مباشرة للمستخدم
    $db->query("SELECT can_manage, can_add_children, can_edit, can_delete
               FROM locations_permissions
               WHERE location_id = :loc AND user_id = :uid
               LIMIT 1");
    $db->bind(':loc', $locationId);
    $db->bind(':uid', (int)$_SESSION['user_id']);
    $u = $db->single();

    if ($u) {
      switch ($action) {
        case 'add':    return (bool)$u->can_add_children;
        case 'edit':   return (bool)$u->can_edit;
        case 'delete': return (bool)$u->can_delete;
        case 'manage':
        default:       return (bool)$u->can_manage;
      }
    }

    // 2) صلاحية حسب الدور
    $db->query("SELECT can_manage, can_add_children, can_edit, can_delete
               FROM locations_permissions
               WHERE location_id = :loc AND role = :role
               LIMIT 1");
    $db->bind(':loc', $locationId);
    $db->bind(':role', $role);
    $r = $db->single();

    if ($r) {
      switch ($action) {
        case 'add':    return (bool)$r->can_add_children;
        case 'edit':   return (bool)$r->can_edit;
        case 'delete': return (bool)$r->can_delete;
        case 'manage':
        default:       return (bool)$r->can_manage;
      }
    }

    // افتراضي
    return ($role === 'admin' || $role === 'manager');
  } catch (Exception $e) {
    return ($role === 'admin' || $role === 'manager');
  }
}

function requireLocationPermission($locationId, $action = 'manage', $redirectTo = null)
{
  requireLogin();
  if (!canManageLocation($locationId, $action)) {
    flash('access_denied', 'ليست لديك صلاحية لإدارة هذا الموقع', 'alert alert-danger');
    redirect($redirectTo ?? url('locations/index'));
  }
}

function canAccessLocationsModule()
{
  if (!isLoggedIn()) return false;
  $role = currentRole();

  if (in_array($role, ['super_admin', 'superadmin', 'manager'], true)) return true;
  if (!class_exists('Database')) return false;

  try {
    $db = new Database();
    $db->query("
      SELECT 1
      FROM locations_permissions
      WHERE user_id = :uid
        AND (can_manage=1 OR can_add_children=1 OR can_edit=1 OR can_delete=1)
      LIMIT 1
    ");
    $db->bind(':uid', (int)$_SESSION['user_id']);
    return (bool)$db->single();
  } catch (Exception $e) {
    return false;
  }
}

function requireLocationsAccess($redirectTo = null) {
  requireLogin();

  if (!canAccessLocationsModule()) {
    flash('access_denied', 'ليست لديك صلاحية لعرض صفحة المواقع', 'alert alert-danger');
    redirect($redirectTo ?? url('dashboard/index'));
  }
}



function isLoggedIn(): bool {
  return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function currentUserId(): ?int {
  return isLoggedIn() ? (int)$_SESSION['user_id'] : null;
}

function currentUserRole(): string {
  return (string)($_SESSION['user_role'] ?? '');
}



function isAdminOrManager(): bool {
  $r = currentUserRole();
  return in_array($r, ['admin','manager','super_admin'], true);
}



function requireRole(array $roles): void {
  requireLogin();
  syncSessionRole();
  $role = currentRole();
  $allowed = array_map('normalizeRole', $roles);

  if (!in_array($role, $allowed, true)) {
    flash('access_denied', 'غير مصرح لك بدخول هذه الصفحة', 'alert alert-danger');
    redirect(url('dashboard/index'));
  }
}

/**
 * للحماية الخاصة بإدارة المستخدمين
 */

function requireLogin() {
  if (!isLoggedIn()) {
    redirect(url('users/login'));
  }
  // كل صفحة محمية تمر من هنا: دور/حالة الحساب من قاعدة البيانات،
  // فالمعطّل أو المخفّض دوره ما يكمل بجلسته القديمة.
  syncSessionRole();
}

function normalizeRole(?string $role): string
{
  $r = mb_strtolower(trim((string)$role));
  if ($r === '' || $r === 'employee') {
    return 'user';
  }
  if ($r === 'superadmin' || $r === 'super_admin') {
    return 'super_admin';
  }
  // الحفاظ على الأدوار الجاهزة والمخصصة (technician, storekeeper, stock_auditor, auditor, role_xxx)
  if (preg_match('/^[a-z0-9_]{2,60}$/', $r)) {
    return $r;
  }
  return 'user';
}

function requirePermission($permissionOrRoles, $redirectTo = '')
{
  requireLogin();
  if (function_exists('syncSessionRole')) {
    syncSessionRole();
  }

  if (!function_exists('can') && defined('APPROOT') && is_file(APPROOT . '/helpers/rbac_helper.php')) {
    require_once APPROOT . '/helpers/rbac_helper.php';
  }

  $targetUrl = trim((string)$redirectTo);
  if ($targetUrl === '') {
    $targetUrl = url('dashboard/index');
  } elseif (!str_starts_with($targetUrl, 'index.php') && !str_starts_with($targetUrl, 'http') && !str_starts_with($targetUrl, '/')) {
    $targetUrl = url(ltrim($targetUrl, '/'));
  }

  $role = currentRole();

  // 1) Array roles (توافق مع الاستدعاءات التي تمرر مصفوفة أدوار)
  if (is_array($permissionOrRoles)) {
    if (function_exists('isSuperAdmin') && isSuperAdmin()) {
      return;
    }

    $allowed = array_map(function ($r) {
      $nr = normalizeRole((string)$r);
      return ($nr === 'superadmin') ? 'super_admin' : $nr;
    }, $permissionOrRoles);

    $cur = ($role === 'superadmin') ? 'super_admin' : $role;
    if (!in_array($cur, $allowed, true)) {
      flash('access_denied', 'ليست لديك صلاحية لدخول هذه الصفحة', 'alert alert-danger');
      redirect($targetUrl);
      exit;
    }
    return;
  }

  // 2) ترجمة المفاتيح القديمة إلى مفاتيح مصفوفة الصلاحيات في قاعدة البيانات
  $permission = trim((string)$permissionOrRoles);

  $legacyMap = [
    // Users
    'users.view'         => 'users.view',
    'users.add'          => 'users.create',
    'users.edit'         => 'users.edit',
    'users.delete'       => 'users.delete',
    'users.manage'       => 'users.edit',

    // Locations
    'locations.view'     => 'locations.view',
    'locations.add'      => 'locations.create',
    'locations.edit'     => 'locations.edit',
    'locations.delete'   => 'locations.delete',
    'locations.manage'   => 'locations.edit',

    // Assets
    'assets.view'        => 'assets.view',
    'assets.add'         => 'assets.create',
    'assets.edit'        => 'assets.edit',
    'assets.delete'      => 'assets.delete',
    'assets.assign'      => 'assets.assign',
    'assets.manage'      => 'assets.edit',

    // Spare parts (توحيد spareparts.* مع spare_parts.*)
    'spareparts.view'    => 'spare_parts.view',
    'spareparts.add'     => 'spare_parts.create',
    'spareparts.edit'    => 'spare_parts.edit',
    'spareparts.delete'  => 'spare_parts.delete',
    'spareparts.adjust'  => 'spare_parts.adjust',
    'spareparts.manage'  => 'spare_parts.edit',
    'spare_parts.manage' => 'spare_parts.edit',

    // Tickets
    'tickets.view'       => 'tickets.view',
    'tickets.add'        => 'tickets.create',
    'tickets.edit'       => 'tickets.edit',
    'tickets.delete'     => 'tickets.delete',
    'tickets.assign'     => 'tickets.assign',
    'tickets.escalate'   => 'tickets.assign',
    'tickets.manage'     => 'tickets.edit',
  ];

  $permKey = $legacyMap[$permission] ?? $permission;
  $allowed = function_exists('can') ? can($permKey) : isSuperAdmin();

  if (!$allowed) {
    flash('access_denied', 'ليست لديك صلاحية لدخول هذه الصفحة (' . $permKey . ')', 'alert alert-danger');
    redirect($targetUrl);
    exit;
  }
}


if (!function_exists('isManager')) {
    function isManager(): bool
    {
        return in_array(currentRole(), ['manager', 'super_admin', 'superadmin'], true);
    }
}



if (!function_exists('isSuperAdmin')) {
    function isSuperAdmin(): bool
    {
        return in_array(currentRole(), ['super_admin', 'superadmin'], true);
    }
}

// ===== XSS Escape Helper =====
if (!function_exists('e')) {
  function e($value): string
  {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
  }
}

// ===== CSRF Protection =====
if (!function_exists('csrf_token')) {
  function csrf_token(): string
  {
    if (session_status() === PHP_SESSION_NONE) {
      secureSessionStart();
    }
    if (empty($_SESSION['_csrf_token'])) {
      $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
  }
}

if (!function_exists('csrf_field')) {
  function csrf_field(): string
  {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
  }
}

if (!function_exists('verify_csrf')) {
  function verify_csrf(string $redirectTo = ''): void
  {
    if ($redirectTo === '') {
      $redirectTo = url('dashboard/index');
    }
    if (session_status() === PHP_SESSION_NONE) {
      secureSessionStart();
    }
    $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
    // النماذج ترسل الحقل، وطلبات AJAX تقدر ترسل نفس التوكن بهيدر X-CSRF-Token
    $postToken    = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

    if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
      flash('access_denied', 'انتهت صلاحية الجلسة أو الطلب غير صالح (CSRF). يرجى المحاولة مرة أخرى.', 'alert alert-danger');
      redirect($redirectTo);
      exit;
    }
  }
}

// ===== CSV Formula Injection Guard =====
// خلية تبدأ بـ = أو + أو - أو @ ممكن تتنفذ كصيغة إذا فتحها Excel؛
// نسبقها بفاصلة عليا فتظهر كنص مثل ما هي.
if (!function_exists('csv_safe_row')) {
  function csv_safe_row(array $row): array
  {
    return array_map(function ($v) {
      if (is_string($v) && $v !== '' && str_contains("=+-@\t\r", $v[0])) {
        return "'" . $v;
      }
      return $v;
    }, $row);
  }
}
