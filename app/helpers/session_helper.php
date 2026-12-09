<?php
// app/helpers/session_helper.php

// ✅ أهم سطر: لازم تفتح Session قبل أي استخدام لـ $_SESSION
if (session_status() === PHP_SESSION_NONE) {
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
  header('Location: ' . $location);
  exit;
}

/**
 * Auth helpers
 */



/**
 * Role helpers
 */






function currentRole(): string {
  return normalizeRole($_SESSION['user_role'] ?? 'user');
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
      }
    }
  } catch (Exception $e) {
    // لا نكسر الموقع
  }
}

/**
 * ✅ صلاحيات عامة
 */
function requirePermission($permissionOrRoles, $redirectTo = 'index.php?page=dashboard/index')
{
  requireLogin();
  syncSessionRole();
  $role = currentRole();

  // 1) Array roles
  if (is_array($permissionOrRoles)) {
    $allowed = array_map('normalizeRole', $permissionOrRoles);
    if (!in_array($role, $allowed, true)) {
      flash('access_denied', 'ليس لديك صلاحية للوصول لهذه الصفحة', 'alert alert-danger');
      redirect($redirectTo);
    }
    return;
  }

  // 2) Permission key
  $permission = (string)$permissionOrRoles;

  $map = [
    // Users
    'users.view'   => ['super_admin', 'manager'],
    'users.manage' => ['super_admin'],

    // Locations (عام)
    'locations.view'   => ['super_admin', 'manager', 'user'],
    'locations.add'    => ['super_admin', 'manager'],
    'locations.edit'   => ['super_admin', 'manager'],
    'locations.delete' => ['super_admin'],
    'locations.manage' => ['super_admin'],

    // Assets
    'assets.manage'    => ['super_admin', 'manager'],
    'assets.assign'    => ['super_admin', 'manager'],
    'assets.edit'      => ['super_admin', 'manager'],
    'assets.delete'    => ['super_admin'],

    // Spare parts
    'spareparts.manage'=> ['super_admin', 'manager'],

    // Tickets
    'tickets.add'      => ['super_admin', 'manager', 'user'],
    'tickets.assign'   => ['super_admin', 'manager'],
    'tickets.escalate' => ['super_admin', 'manager'],
    'tickets.manage'   => ['super_admin', 'manager'],
  ];

  $allowed = $map[$permission] ?? ['super_admin'];
  $allowed = array_map('normalizeRole', $allowed);

  if (!in_array($role, $allowed, true)) {
    flash('access_denied', 'ليس لديك صلاحية للوصول لهذه الصفحة', 'alert alert-danger');
    redirect($redirectTo);
  }
}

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
    flash('access_denied', 'ليس لديك صلاحية لإدارة هذا الموقع', 'alert alert-danger');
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
    flash('access_denied', 'ليس لديك صلاحية لعرض صفحة المواقع', 'alert alert-danger');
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
    flash('access_denied', 'غير مصرح لك بالوصول لهذه الصفحة', 'alert alert-danger');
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

function normalizeRole($role): string {
  $r = strtolower(trim((string)($role ?? 'user')));

  // وحّد كل الصيغ لقيم DB
  if ($r === 'superadmin') return 'super_admin';
  if ($r === 'super_admin') return 'super_admin';

  if ($r === 'admin') return 'manager'; // إذا عندك بقايا admin قديم
  if ($r === 'manager') return 'manager';

  return 'user';
}


function isManager(): bool {
  return currentRole() === 'manager';
}



function isSuperAdmin(): bool {
  return currentRole() === 'super_admin';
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
      session_start();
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
      session_start();
    }
    $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
    $postToken    = (string)($_POST['csrf_token'] ?? '');

    if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
      flash('access_denied', 'انتهت صلاحية الجلسة أو الطلب غير صالح (CSRF). أعد المحاولة.', 'alert alert-danger');
      redirect($redirectTo);
      exit;
    }
  }
}
