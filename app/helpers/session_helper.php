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
      . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="سكّر"></button>'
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
 * ✅ تحديث role من DB إذا تغير
 */
function syncSessionRole()
{
  if (!isLoggedIn()) return;
  if (!class_exists('Database')) return;

  try {
    $db = new Database();
    $db->query("SELECT role FROM users WHERE id = :id LIMIT 1");
    $db->bind(':id', (int)$_SESSION['user_id']);
    $row = $db->single();

    if ($row && isset($row->role)) {
      $newRole = normalizeRole($row->role);
      if (normalizeRole($_SESSION['user_role'] ?? null) !== $newRole) {
        $_SESSION['user_role'] = $newRole;
        // الدور تغيّر من الإدارة أثناء الجلسة: معرّف جديد لمستوى
        // الصلاحية الجديد (بدون تدوير CSRF عشان طلب POST الحالي ما ينكسر)
        if (function_exists('regenerateSessionId')) {
          regenerateSessionId();
        }
      }
    }
  } catch (Exception $e) {
    // لا نكسر الموقع
  }
}

/**
 * ✅ صلاحيات عامة
 */

function requireManageUsers($redirectTo = 'index.php?page=dashboard'): void {
    requirePermission('users.manage', $redirectTo);
  }

function requireUsersView($redirectTo = 'index.php?page=dashboard') {
  requirePermission('users.view', $redirectTo);
}

function requireUsersManage($redirectTo = 'index.php?page=dashboard') {
  requirePermission('users.manage', $redirectTo);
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

function requireLocationPermission($locationId, $action = 'manage', $redirectTo = 'index.php?page=locations/index')
{
  requireLogin();
  if (!canManageLocation($locationId, $action)) {
    flash('access_denied', 'ما عندك صلاحية تدير هالموقع', 'alert alert-danger');
    redirect($redirectTo);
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

function requireLocationsAccess($redirectTo = 'index.php?page=dashboard/index') {
  requireLogin();

  if (!canAccessLocationsModule()) {
    flash('access_denied', 'ما عندك صلاحية تشوف صفحة المواقع', 'alert alert-danger');
    redirect($redirectTo);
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
    flash('access_denied', 'مو مصرح لك تدخل هالصفحة', 'alert alert-danger');
    redirect('index.php?page=dashboard/index');
  }
}

/**
 * للحماية الخاصة بإدارة المستخدمين
 */

function requireLogin() {
  if (!isLoggedIn()) {
    redirect('index.php?page=users/login');

  }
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

function requirePermission($permissionOrRoles, $redirectTo = 'index.php?page=dashboard/index')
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
    $targetUrl = 'index.php?page=dashboard/index';
  } elseif (!str_starts_with($targetUrl, 'index.php') && !str_starts_with($targetUrl, 'http') && !str_starts_with($targetUrl, '/')) {
    $targetUrl = 'index.php?page=' . ltrim($targetUrl, '/');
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
      flash('access_denied', 'ما عندك صلاحية تدخل هالصفحة', 'alert alert-danger');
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
    flash('access_denied', 'ما عندك صلاحية تدخل هالصفحة (' . $permKey . ')', 'alert alert-danger');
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
  function verify_csrf(string $redirectTo = 'index.php?page=dashboard/index'): void
  {
    if (session_status() === PHP_SESSION_NONE) {
      secureSessionStart();
    }
    $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
    // النماذج ترسل الحقل، وطلبات AJAX تقدر ترسل نفس التوكن بهيدر X-CSRF-Token
    $postToken    = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));

    if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
      flash('access_denied', 'انتهت صلاحية الجلسة أو الطلب مو صالح (CSRF). حاول مرة ثانية.', 'alert alert-danger');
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
