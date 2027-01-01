<?php
if (!function_exists('can') && defined('APPROOT') && is_file(APPROOT . '/helpers/rbac_helper.php')) {
  require_once APPROOT . '/helpers/rbac_helper.php';
}
if (!function_exists('preferenceCookiesScript') && defined('APPROOT') && is_file(APPROOT . '/helpers/preference_cookie_helper.php')) {
  require_once APPROOT . '/helpers/preference_cookie_helper.php';
}
if (!function_exists('t') && defined('APPROOT') && is_file(APPROOT . '/helpers/lang_helper.php')) {
  require_once APPROOT . '/helpers/lang_helper.php';
}
if (!function_exists('featureLicensesEnabled') && defined('APPROOT') && is_file(APPROOT . '/helpers/feature_flags_helper.php')) {
  require_once APPROOT . '/helpers/feature_flags_helper.php';
}
if (!function_exists('siteName') && defined('APPROOT') && is_file(APPROOT . '/helpers/site_helper.php')) {
  require_once APPROOT . '/helpers/site_helper.php';
}
if (!function_exists('announcementData') && defined('APPROOT') && is_file(APPROOT . '/helpers/settings_suite_helper.php')) {
  require_once APPROOT . '/helpers/settings_suite_helper.php';
}
// الهوية والصلاحيات محسوبة داخل try: أي خطأ بيانات/استضافة هنا
// ما يقتل الصفحة قبل ما يبدأ المحتوى (الفراغ الصامت بالاستضافة).
$siteNameText = 'رِفد';
$siteLogoUrl  = null;
$siteLogoIsDefault = false;
$orgNameText = null;
try {
  $siteNameText = function_exists('siteName') ? siteName() : 'رِفد';
  $siteLogoUrl  = function_exists('brandLogoUrl') ? brandLogoUrl() : (function_exists('siteLogoUrl') ? siteLogoUrl() : null);
  $siteLogoIsDefault = function_exists('brandLogoIsDefault') ? brandLogoIsDefault() : false;
  $orgNameText = (function_exists('hasCustomOrgName') && hasCustomOrgName() && function_exists('orgName'))
    ? orgName() : null;
} catch (Throwable $e) {
  error_log('[header identity] ' . $e->getMessage());
}

// ===== صلاحيات القائمة الجانبية (RBAC) =====
$logged = false;
try { $logged = function_exists('isLoggedIn') ? isLoggedIn() : false; }
catch (Throwable $e) { error_log('[header logged] ' . $e->getMessage()); }
// صفحات الدخول/التسجيل مستقلة: بدون شريط علوي أو قائمة جانبية أو بحث أو حساب
$authPageKey   = strtolower(trim((string)($_GET['page'] ?? '')));
$authStandalone = !empty($authStandalone) || in_array($authPageKey, [
  'login', 'auth/login', 'users/login',
  'register', 'auth/register', 'users/register',
], true);
$canAssets = $canTickets = $canSpareParts = $canLicenses = $canLabs = false;
$canClassrooms = $canPlaces = $canInspections = $canBookings = $canArchive = $canStocktake = $canImport = $canLocations = $canReports = false;
$canUsers = $canSettings = $canRoles = $canBeneficiaries = $canMyTeam = $canMyDay = $canScan = false;
try {
$canAssets     = $logged && (function_exists('can') ? can('assets.view') : true);
$canTickets    = $logged && (function_exists('can') ? can('tickets.view') : true);
$canSpareParts = $logged && (function_exists('can') ? can('spare_parts.view') : true);
$canLicenses   = $logged && function_exists('featureLicensesEnabled') && featureLicensesEnabled() && (function_exists('can') ? can('licenses.view') : false);
$canLabs       = $logged && (function_exists('can') ? can('labs.view') : false);
$canClassrooms = $logged && (function_exists('can') ? can('classrooms.view') : false);
$canPlaces     = $logged && (function_exists('can') ? can('warehouses_offices.view') : false);
$isLecturerNav = $logged && function_exists('isLecturer') && isLecturer();
$canInspections = !$isLecturerNav && ($canLabs || $canClassrooms || $canPlaces);
$canBookings = $canLabs || $canClassrooms; // الحجز للمعامل والقاعات فقط
$canMyDay = $logged && (function_exists('can') ? can('dashboard.my_day') : false);
$canScan = $canAssets && (function_exists('can') ? can('assets.scan') : false);
$canArchive = !$isLecturerNav && $logged && function_exists('featureArchiveEnabled') && featureArchiveEnabled() && function_exists('can') && (can('reports.view') || can('tickets.view') || $canLabs || $canClassrooms || $canPlaces || $canAssets || can('users.view'));
$canStocktake  = $logged && function_exists('featureStocktakeEnabled') && featureStocktakeEnabled() && (function_exists('can') ? can('stocktake.view') : false);
$canImport     = $logged && (function_exists('can') ? can('import.view') : false);
$canLocations  = $logged && (function_exists('can') ? can('locations.view') : (function_exists('canAccessLocationsModule') ? canAccessLocationsModule() : false));
$canReports    = $logged && (function_exists('can') ? can('reports.view') : false);
$canUsers      = $logged && (function_exists('can') ? can('users.view') : (function_exists('isSuperAdmin') && function_exists('isManager') && (isSuperAdmin() || isManager())));
$canSettings   = $logged && (function_exists('can') ? (can('settings.view') || can('tickets.templates')) : false);
$canRoles      = $logged && (function_exists('can') ? can('settings.roles') : (function_exists('isSuperAdmin') && isSuperAdmin()));
try {
  $canMyTeam = $logged && $canTickets && !$isLecturerNav
    && (function_exists('can') ? can('dashboard.team') : false)
    && class_exists('User')
    && (new User())->hasDirectReports((int)($_SESSION['user_id'] ?? 0));
} catch (Throwable $e) {
  $canMyTeam = false;
}
$canBeneficiaries = $logged && !$isLecturerNav && ((function_exists('isSuperAdmin') && isSuperAdmin()) || (function_exists('isManager') && isManager()) || (function_exists('can') && can('users.edit')) || (function_exists('departmentScopeSection') && in_array(departmentScopeSection(), ['classrooms', 'warehouses_offices'], true)) || in_array(mb_strtolower(trim((string)($_SESSION['user_role'] ?? ''))), ['classrooms_manager', 'warehouses_offices_manager'], true));
} catch (Throwable $e) {
  error_log('[header permissions] ' . $e->getMessage());
}

// ===== Sidebar Badges (Global) =====
if (!isset($openTicketsCount)) {
  $openTicketsCount = 0;
  if ($canTickets) {
    try {
      if (class_exists('Ticket') && method_exists('Ticket', 'countOpen')) {
        $openTicketsCount = Ticket::countOpen();
      }
    } catch (Throwable $e) { $openTicketsCount = 0; }
  }
}

if (!isset($assetsCount)) {
  $assetsCount = 0;
  if ($canAssets) {
    try {
      if (class_exists('Asset') && method_exists('Asset', 'countAll')) {
        $assetsCount = Asset::countAll();
      }
    } catch (Throwable $e) { $assetsCount = 0; }
  }
}

if (!isset($lowStockSpareCount)) {
  $lowStockSpareCount = 0;
  if ($canSpareParts) {
    try {
      if (class_exists('SparePart') && method_exists('SparePart', 'countLowStock')) {
        $lowStockSpareCount = SparePart::countLowStock();
      }
    } catch (Throwable $e) { $lowStockSpareCount = 0; }
  }
}

if (!isset($usersCount)) {
  $usersCount = 0;
  if ($canUsers) {
    try {
      if (class_exists('User')) {
        $u = new User();
        if (method_exists($u, 'getUserCount')) {
          $usersCount = (int)$u->getUserCount();
        }
      }
    } catch (Throwable $e) { $usersCount = 0; }
  }
}

if (!function_exists('pageKey')) {
  function pageKey(): string {
    $p = strtolower(trim((string)($_GET['page'] ?? 'dashboard/index')));
    return $p ?: 'dashboard/index';
  }
}
if (!function_exists('isActive')) {
  function isActive(string $prefix): bool {
    return strpos(pageKey(), strtolower($prefix)) === 0;
  }
}
if (!function_exists('activeClass')) {
  function activeClass(string $prefix): string {
    return isActive($prefix) ? ' active' : '';
  }
}

if (!function_exists('currentSectionTitle')) {
  function currentSectionTitle(): string {
    $k = pageKey();
    if (strpos($k, 'building-readiness') === 0) return t('section.building_readiness');
    if (strpos($k, 'dashboard') === 0)  return t('section.dashboard');
    if (strpos($k, 'assets') === 0)     return t('section.assets');
    if (strpos($k, 'spareparts') === 0 || strpos($k, 'spare_parts') === 0) return t('section.spare_parts');
    if (strpos($k, 'tickets') === 0)    return t('section.tickets');
    if (strpos($k, 'licenses') === 0)   return t('section.licenses');
    if (strpos($k, 'labs') === 0)       return t('section.labs');
    if (strpos($k, 'classrooms') === 0) return t('section.classrooms');
    if (strpos($k, 'places') === 0)     return t('section.places');
    if (strpos($k, 'inspections') === 0) return t('section.inspections');
    if (strpos($k, 'bookings') === 0) return t('section.bookings');
    if (strpos($k, 'archive') === 0) return t('section.archive');
    if (strpos($k, 'stocktake') === 0)  return t('section.stocktake');
    if (strpos($k, 'import') === 0)     return t('section.import');
    if (strpos($k, 'locations') === 0)  return t('section.locations');
    if (strpos($k, 'actions') === 0)    return t('section.actions');
    if (strpos($k, 'stats') === 0)      return t('section.stats');
    if (strpos($k, 'reports') === 0)    return t('section.reports');
    if (strpos($k, 'beneficiaries') === 0) return t('section.beneficiaries');
    if (strpos($k, 'users') === 0)      return t('section.users');
    if (strpos($k, 'roles') === 0)      return t('section.roles');
    if (strpos($k, 'settings') === 0)   return t('section.settings');
    if (strpos($k, 'help') === 0)       return t('section.help');
    return t('section.default');
  }
}

// ===== بيانات المستخدم والصورة الشخصية =====
$userName  = trim((string)($_SESSION['user_name'] ?? ''));
$userEmail = (string)($_SESSION['user_email'] ?? '');
$rawAvatar = trim((string)($_SESSION['user_avatar'] ?? ''));

if ($logged && ($userName === '' || $rawAvatar === '') && class_exists('User')) {
  try {
    $uRow = (new User())->getUserById((int)($_SESSION['user_id'] ?? 0));
    if ($uRow) {
      if (!empty($uRow->name)) {
        $userName = trim((string)$uRow->name);
        $_SESSION['user_name'] = $userName;
      } elseif ($userName === '' && !empty($uRow->username)) {
        $userName = trim((string)$uRow->username);
        $_SESSION['user_name'] = $userName;
      }
      if ($rawAvatar === '' && !empty($uRow->avatar)) {
        $rawAvatar = trim((string)$uRow->avatar);
        $_SESSION['user_avatar'] = $rawAvatar;
      }
    }
  } catch (Throwable $e) {}
}

if ($userName === '') {
  $userName = $userEmail ?: t('nav.my_account');
}

// رابط الصورة عبر avatarUrl()/assetUrl(): بناءه من URLROOT الخام
// كان يضاعف /public أو ينقص مجلد localhost فتطلع أيقونة مكسورة
// رغم وجود الملف. null = ما فيه صورة، نعرض الافتراضية/الحرف.
$topAvatarWeb = function_exists('avatarUrl') ? avatarUrl($rawAvatar) : null;
$hasAvatar    = $topAvatarWeb !== null;

$defaultAvatarSvg = 'data:image/svg+xml;utf8,' . rawurlencode(
  '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 80">'
  . '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
  . '<stop offset="0%" stop-color="#FF9A5A"/><stop offset="50%" stop-color="#FF4690"/><stop offset="100%" stop-color="#8A3FFC"/>'
  . '</linearGradient></defs>'
  . '<rect width="80" height="80" rx="40" fill="url(#g)"/>'
  . '<circle cx="40" cy="31" r="13" fill="#FFFFFF"/>'
  . '<path d="M18 68c3-14 13-21 22-21s19 7 22 21" fill="#FFFFFF"/>'
  . '</svg>'
);

$topAvatarSrc = $hasAvatar ? (string)$topAvatarWeb : $defaultAvatarSvg;

$canRequestsNav = false;
try {
  $canRequestsNav = $logged && (function_exists('can') ? can('users.requests') : (function_exists('isSuperAdmin') && isSuperAdmin()));
} catch (Throwable $e) { error_log('[header requests] ' . $e->getMessage()); }
$navPending = 0;
if ($canRequestsNav) {
  try {
    if (class_exists('User')) {
      $navPending = (new User())->countPendingUsers();
    }
  } catch (Throwable $e) {}
}

// ===== مجموعة الإدارة القابلة للطي في القائمة الجانبية =====
$canRequests   = $canRequestsNav;
$canActions = false;
try {
  $canActions = $logged && (function_exists('can') ? can('reports.actions') : $canReports);
} catch (Throwable $e) { error_log('[header actions] ' . $e->getMessage()); }
$showAdminMenu = $canUsers || $canRequests || $canRoles || $canActions || $canBeneficiaries;
$adminMenuActive = $showAdminMenu && (
  (isActive('users') && !isActive('users/profile'))
  || isActive('beneficiaries')
  || isActive('roles')
  || isActive('actions')
  || isActive('stats')
);
$adminMenuBadge = $canRequests ? (int)$navPending : 0;

// اتجاه الطباعة: القوائم الواسعة عرضي، والتفاصيل/الباقي طولي (app.css)
$printRouteKey = strtolower(trim(str_replace('\\', '/', (string)($_GET['page'] ?? 'dashboard/index')), '/'));
$printLandscapeRoutes = [
  'assets', 'assets/index', 'assets/my', 'assets/my_assets',
  'tickets', 'tickets/index',
  'spare_parts', 'spareparts', 'spare_parts/index', 'spareparts/index',
  'spare_parts/print', 'spareparts/print',
  'labs', 'labs/index', 'classrooms', 'classrooms/index', 'places', 'places/index',
  'users', 'users/index', 'users/requests',
  'locations', 'locations/index', 'actions', 'actions/index',
  'beneficiaries', 'beneficiaries/index',
  'bookings', 'bookings/index', 'bookings/print', 'bookings/analytics-print',
  'building-readiness', 'building-readiness/index', 'building-readiness/print',
  'inspections', 'inspections/index',
  'licenses', 'licenses/index', 'archive', 'archive/index',
  'reports', 'reports/index', 'reports/rasd', 'roles', 'roles/index',
  'stocktake', 'stocktake/index',
  'spare_parts/stocktake', 'spareparts/stocktake',
];
$printLandscape = in_array($printRouteKey, $printLandscapeRoutes, true);
// تفضيلات الكوكيز تنطبق من الخادم قبل أول رسم (ومنها صفحة الدخول)،
// والترحيل من localStorage بالسكربت تحت قبل CSS عشان ما يومض الثيم.
$prefDarkMode = function_exists('darkModePreference') ? darkModePreference() : false;
$prefAdminMenuOpen = function_exists('adminMenuOpenPreference') ? adminMenuOpenPreference() : false;
$bodyClasses = [];
if ($authStandalone) $bodyClasses[] = 'auth-page';
if ($printLandscape) $bodyClasses[] = 'print-landscape';
if ($prefDarkMode) $bodyClasses[] = 'theme-dark';
?>
<!doctype html>
<html lang="<?= currentLang() ?>" dir="<?= langDir() ?>"<?= $prefDarkMode ? ' data-theme="dark" data-bs-theme="dark"' : '' ?>>
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= htmlspecialchars($siteNameText, ENT_QUOTES, 'UTF-8') ?></title>
  <?php if ($siteLogoUrl) { ?><link rel="icon" href="<?= htmlspecialchars($siteLogoUrl, ENT_QUOTES, 'UTF-8') ?>"><?php } ?>
  <!-- تطبيق رِفد (PWA): تثبيت على الجوال وويندوز بأيقونة مستقلة -->
  <link rel="manifest" href="<?= htmlspecialchars(function_exists('assetUrl') ? assetUrl('manifest.webmanifest') : 'manifest.webmanifest', ENT_QUOTES, 'UTF-8') ?>">
  <meta name="theme-color" content="#00584f">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="<?= htmlspecialchars($siteNameText, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(function_exists('assetUrl') ? assetUrl('img/apple-touch-icon.png') : 'img/apple-touch-icon.png', ENT_QUOTES, 'UTF-8') ?>">

  <?php if (function_exists('preferenceCookiesScript')) { echo preferenceCookiesScript(); } ?>
  <script>
    (function () {
      try {
        var dark = window.RafdPrefs
          ? window.RafdPrefs.migrate('uj_theme_dark') === '1'
          : localStorage.getItem('uj_theme_dark') === '1';
        if (dark) {
          document.documentElement.setAttribute('data-theme', 'dark');
          document.documentElement.setAttribute('data-bs-theme', 'dark');
        } else {
          document.documentElement.removeAttribute('data-theme');
          document.documentElement.removeAttribute('data-bs-theme');
        }
      } catch (e) {}
    })();
  </script>

  <!-- Bootstrap CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/<?= currentLang() === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <!-- خط عربي -->
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">

  <!-- ملف التصميم الموحّد -->
  <link rel="stylesheet" href="<?= htmlspecialchars(function_exists('assetUrl') ? assetUrl('css/app.css?V=102') : 'css/app.css?V=102', ENT_QUOTES, 'UTF-8') ?>">

  <style>
    /* ضبط كبسولة الترحيب والصورة الشخصية في الشريط العلوي */
    .topbar-user-chip {
      display: inline-flex !important;
      align-items: center !important;
      gap: 10px !important;
      padding: 5px 14px 5px 6px !important;
      border-radius: 999px !important;
      background-color: var(--surface-sub, #f8fafc) !important;
      border: 1px solid var(--border, #e2e8f0) !important;
      color: var(--text, #0f172a) !important;
      text-decoration: none !important;
      font-size: 0.88rem !important;
      line-height: 1.2 !important;
    }

    .topbar-user-avatar {
      width: 34px !important;
      height: 34px !important;
      min-width: 34px !important;
      max-width: 34px !important;
      min-height: 34px !important;
      max-height: 34px !important;
      border-radius: 50% !important;
      object-fit: cover !important;
      border: 2px solid #8B7CFF !important;
      flex-shrink: 0 !important;
      display: block !important;
    }

    .topbar-user-greeting {
      color: var(--muted, #64748b) !important;
      white-space: nowrap !important;
      max-width: 190px !important;
      overflow: hidden !important;
      text-overflow: ellipsis !important;
    }

    .topbar-user-greeting strong {
      color: var(--text, #0f172a) !important;
      font-weight: 800 !important;
    }

    /* تثبيت شريط الأيقونات وبداية المحتوى تحت الهيدر مباشرة */
    @media screen and (min-width: 992px) {
      .app-shell > .app-rail {
        display: flex !important;
        flex: 0 0 68px !important;
        width: 68px !important;
        min-width: 68px !important;
      }
    }

    .app-shell > .app-content {
      flex: 1 1 auto !important;
      min-width: 0 !important;
      display: flex !important;
      flex-direction: column !important;
      justify-content: flex-start !important;
      align-items: stretch !important;
      min-height: 100vh !important;
    }

    .app-content > .app-topbar {
      flex: 0 0 auto !important;
      height: auto !important;
      margin-bottom: 0 !important;
    }

    .app-content > main.site-content {
      display: block !important;
      flex: 1 0 auto !important;
      margin-top: 0 !important;
      margin-bottom: 0 !important;
      padding-top: 1.25rem !important;
    }

    /* تفعيل السكرول الداخلي للقائمة الجانبية مهما زادت العناصر (شاشة فقط، لا طباعة) */
    @media screen {
    aside,
    .app-sidebar,
    .sidebar-panel {
      height: 100vh !important;
      max-height: 100vh !important;
      display: flex !important;
      flex-direction: column !important;
      overflow: hidden !important;
    }

    #menuList,
    .sidebar-menu,
    .panel-body {
      flex: 1 1 auto !important;
      min-height: 0 !important;
      overflow-y: auto !important;
      overflow-x: hidden !important;
      padding-bottom: 24px !important;
    }

    /* تخفيف المسافات الرأسية شوية عشان تكفي عناصر أكثر بدون زحمة */
    #menuList a {
      padding-top: 8px !important;
      padding-bottom: 8px !important;
    }

    /* شكل شريط تمرير (Scrollbar) نحيف وأنيق */
    #menuList::-webkit-scrollbar {
      width: 5px;
    }
    #menuList::-webkit-scrollbar-thumb {
      background: rgba(148, 163, 184, 0.35);
      border-radius: 10px;
    }
    #menuList::-webkit-scrollbar-thumb:hover {
      background: rgba(148, 163, 184, 0.6);
    }
    }
  </style>
</head>

<body<?= $bodyClasses !== [] ? ' class="' . htmlspecialchars(implode(' ', $bodyClasses), ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
<?php if ($authStandalone) { ?>
  <div class="auth-standalone-bar no-print">
    <a class="auth-standalone-btn" href="<?= htmlspecialchars(langSwitchUrl(), ENT_QUOTES, 'UTF-8') ?>">
      <i class="bi bi-translate"></i><span><?= t('nav.language') ?></span>
    </a>
    <button type="button" class="auth-standalone-btn" id="themeToggle" title="<?= t('nav.theme') ?>" aria-label="<?= t('nav.theme') ?>">
      <i class="bi bi-moon-stars"></i>
    </button>
  </div>
  <main class="auth-main">
<?php } else { ?>
<?php if (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator'])) { ?>
  <div class="preview-banner bg-warning text-dark py-2 px-3 border-bottom border-dark-subtle shadow-sm" style="position: sticky; top: 0; z-index: 1080;">
    <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div class="small fw-bold">
        <i class="bi bi-eye-fill ms-1"></i>
        <?= t('header_preview_active', [
          'name' => '<span class="badge bg-dark text-warning mx-1">' . htmlspecialchars((string)($_SESSION['user_name'] ?? ''), ENT_QUOTES, 'UTF-8') . '</span>',
          'role' => htmlspecialchars(roleDisplayName($_SESSION['user_role'] ?? 'user'), ENT_QUOTES, 'UTF-8'),
        ]) ?>
      </div>
      <form method="POST" action="<?= url('roles/stop_preview') ?>" class="m-0">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <button type="submit" class="btn btn-sm btn-dark fw-bold px-3" style="border-radius: 10px;">
          <i class="bi bi-box-arrow-right ms-1"></i> <?= t('header_end_preview', ['name' => htmlspecialchars((string)($_SESSION['impersonator']['user_name'] ?? t('header_admin')), ENT_QUOTES, 'UTF-8')]) ?>
        </button>
      </form>
    </div>
  </div>
<?php } ?>


<?php
  // شريط الإعلان العام + تنبيه خمول الجلسة
  $announcement = null;
  $idleMinutes  = 0;
  try {
    $announcement = ($logged && function_exists('announcementData')) ? announcementData() : null;
    $idleMinutes  = $logged && function_exists('suiteSetting') ? (int)suiteSetting('session_idle_minutes', '0') : 0;
  } catch (Throwable $e) {
    error_log('[header announcement] ' . $e->getMessage());
    $announcement = null;
    $idleMinutes  = 0;
  }
?>
<?php if ($announcement) { ?>
  <div id="announcementBar" class="bg-info text-white py-2 px-3 shadow-sm no-print" style="position: sticky; top: 0; z-index: 1079; display:none;">
    <div class="container-fluid d-flex justify-content-between align-items-center gap-2">
      <div class="small fw-bold">
        <i class="bi bi-megaphone-fill ms-1"></i>
        <?= htmlspecialchars($announcement['text'], ENT_QUOTES, 'UTF-8') ?>
      </div>
      <button type="button" id="announcementDismiss" class="btn btn-sm btn-light fw-bold px-2 py-0"
              style="border-radius: 8px;" title="<?= htmlspecialchars(t('announcement_dismiss'), ENT_QUOTES, 'UTF-8') ?>"
              aria-label="<?= htmlspecialchars(t('announcement_dismiss'), ENT_QUOTES, 'UTF-8') ?>">
        <i class="bi bi-x-lg"></i>
      </button>
    </div>
  </div>
  <script>
  (function () {
    var bar = document.getElementById('announcementBar');
    var key = 'uj_announcement_dismissed_<?= htmlspecialchars($announcement['key'], ENT_QUOTES, 'UTF-8') ?>';
    try {
      if (localStorage.getItem(key) !== '1') bar.style.display = '';
    } catch (e) { bar.style.display = ''; }
    document.getElementById('announcementDismiss').addEventListener('click', function () {
      bar.style.display = 'none';
      try { localStorage.setItem(key, '1'); } catch (e) {}
    });
  })();
  </script>
<?php } ?>

<?php if ($idleMinutes > 0) { ?>
  <div id="idleWarning" class="alert alert-warning shadow no-print" role="alert"
       style="position: fixed; bottom: 18px; inset-inline: 18px; z-index: 1090; display:none; max-width: 560px; margin-inline: auto;">
    <i class="bi bi-hourglass-split ms-1"></i> <?= htmlspecialchars(t('session_idle_warning'), ENT_QUOTES, 'UTF-8') ?>
  </div>
  <script>
  (function () {
    var idleMs = <?= (int)$idleMinutes ?> * 60 * 1000;
    var warnAtMs = Math.max(1000, idleMs - 60000);
    var lastActivity = Date.now();
    var lastPing = Date.now();
    var warned = false;
    var box = document.getElementById('idleWarning');

    function ping() {
      lastPing = Date.now();
      var body = new FormData();
      body.append('csrf_token', <?= json_encode(function_exists('csrf_token') ? csrf_token() : '') ?>);
      fetch(<?= json_encode(url('session/ping')) ?>, { method: 'POST', body: body, credentials: 'same-origin' })
        .then(function (r) { if (r.status === 401) window.location.href = <?= json_encode(url('login')) ?>; })
        .catch(function () {});
    }
    function onActivity() {
      var now = Date.now();
      var wasWarned = warned;
      lastActivity = now;
      if (warned) { warned = false; box.style.display = 'none'; }
      if (wasWarned || now - lastPing >= 30000) ping();
    }
    ['mousemove', 'mousedown', 'keydown', 'touchstart', 'scroll'].forEach(function (ev) {
      document.addEventListener(ev, onActivity, { passive: true });
    });
    setInterval(function () {
      var elapsed = Date.now() - lastActivity;
      if (elapsed >= idleMs) {
        window.location.href = <?= json_encode(url('dashboard/index')) ?>;
      } else if (elapsed >= warnAtMs && !warned) {
        warned = true;
        box.style.display = '';
      }
    }, 1000);
  })();
  </script>
<?php } ?>

  <div class="backdrop" id="sbBackdrop"></div>

  <div class="app-shell">

    <!-- Rail (أيقونات) -->
    <aside class="app-rail" aria-label="Sidebar rail">
      <div class="rail-logo<?= $siteLogoIsDefault ? ' rail-logo--default' : '' ?>" title="<?= htmlspecialchars($siteNameText, ENT_QUOTES, 'UTF-8') ?>"><?php if ($siteLogoUrl) { ?><img src="<?= htmlspecialchars($siteLogoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($siteNameText, ENT_QUOTES, 'UTF-8') ?>" class="brand-logo <?= $siteLogoIsDefault ? 'brand-logo--default brand-logo--rail' : 'brand-logo--custom-rail' ?>"><?php } else { ?>ر<?php } ?></div>

      <button class="rail-btn<?= in_array(pageKey(), ['dashboard/my-day', 'dashboard/team'], true) || isActive('building-readiness') ? '' : activeClass('dashboard') ?>" title="<?= t('nav.dashboard') ?>" onclick="location.href='<?= url('dashboard/index') ?>'">
        <i class="bi bi-grid"></i>
      </button>

      <?php if ($canMyDay): ?>
      <button class="rail-btn<?= activeClass('dashboard/my-day') ?>" title="<?= t('nav.my_day') ?>" onclick="location.href='<?= url('dashboard/my-day') ?>'">
        <i class="bi bi-list-check"></i>
      </button>
      <?php endif; ?>

      <?php if ($canMyTeam): ?>
        <button class="rail-btn<?= activeClass('dashboard/team') ?>" title="<?= t('nav.my_team') ?>" onclick="location.href='<?= url('dashboard/team') ?>'">
          <i class="bi bi-people"></i>
        </button>
      <?php endif; ?>



      <?php if ($canAssets): ?>
        <button class="rail-btn<?= activeClass('assets') ?>" title="<?= t('nav.assets_rail') ?>" onclick="location.href='<?= url('assets/index') ?>'">
          <i class="bi bi-pc-display"></i>
        </button>
      <?php endif; ?>

      <?php if ($canSpareParts): ?>
        <button class="rail-btn<?= activeClass('spareparts') . activeClass('spare_parts') ?>" title="<?= t('nav.spare_parts') ?>" onclick="location.href='<?= url('spareParts/index') ?>'">
          <i class="bi bi-tools"></i>
        </button>
      <?php endif; ?>

      <?php if ($canTickets): ?>
        <button class="rail-btn<?= activeClass('tickets') ?>" title="<?= t('nav.tickets') ?>" onclick="location.href='<?= url('tickets/index') ?>'">
          <i class="bi bi-ticket-perforated"></i>
        </button>
      <?php endif; ?>

      <?php if ($canLicenses): ?>
        <button class="rail-btn<?= activeClass('licenses') ?>" title="<?= t('nav.licenses') ?>" onclick="location.href='<?= url('licenses/index') ?>'">
          <i class="bi bi-patch-check"></i>
        </button>
      <?php endif; ?>

      <?php if ($canLabs): ?>
        <button class="rail-btn<?= activeClass('labs') ?>" title="<?= t('nav.labs') ?>" onclick="location.href='<?= url('labs/index') ?>'">
          <i class="bi bi-easel2"></i>
        </button>
      <?php endif; ?>

      <?php if ($canClassrooms): ?>
        <button class="rail-btn<?= activeClass('classrooms') ?>" title="<?= t('nav.classrooms') ?>" onclick="location.href='<?= url('classrooms/index') ?>'">
          <i class="bi bi-door-open"></i>
        </button>
      <?php endif; ?>

      <?php if ($canPlaces): ?>
        <button class="rail-btn<?= activeClass('places') ?>" title="<?= t('nav.places') ?>" onclick="location.href='<?= url('places/index') ?>'">
          <i class="bi bi-box-seam"></i>
        </button>
      <?php endif; ?>

      <?php if ($canInspections): ?>
        <button class="rail-btn<?= activeClass('inspections') ?>" title="<?= t('nav.inspections') ?>" onclick="location.href='<?= url('inspections/index') ?>'">
          <i class="bi bi-clipboard2-check"></i>
        </button>
      <?php endif; ?>

      <?php if ($canBookings): ?>
        <button class="rail-btn<?= activeClass('bookings') ?>" title="<?= t('nav.bookings') ?>" onclick="location.href='<?= url('bookings/index') ?>'">
          <i class="bi bi-calendar-week"></i>
        </button>
      <?php endif; ?>

      <?php if ($canArchive): ?>
        <button class="rail-btn<?= activeClass('archive') ?>" title="<?= t('nav.archive') ?>" onclick="location.href='<?= url('archive/index') ?>'">
          <i class="bi bi-archive"></i>
        </button>
      <?php endif; ?>

      <?php if ($canStocktake): ?>
        <button class="rail-btn<?= activeClass('stocktake') ?>" title="<?= t('nav.stocktake') ?>" onclick="location.href='<?= url('stocktake/index') ?>'">
          <i class="bi bi-qr-code-scan"></i>
        </button>
      <?php endif; ?>

      <?php if ($canImport): ?>
        <button class="rail-btn<?= activeClass('import') ?>" title="<?= t('nav.import') ?>" onclick="location.href='<?= url('import/assets') ?>'">
          <i class="bi bi-file-earmark-spreadsheet"></i>
        </button>
      <?php endif; ?>

      <?php if ($canLocations): ?>
        <button class="rail-btn<?= activeClass('locations') ?>" title="<?= t('nav.locations_rail') ?>" onclick="location.href='<?= url('locations/index') ?>'">
          <i class="bi bi-geo-alt"></i>
        </button>
      <?php endif; ?>

      <?php if ($canActions): ?>
        <button class="rail-btn<?= activeClass('actions') ?>" title="<?= t('nav.actions_rail') ?>" onclick="location.href='<?= url('actions/index') ?>'">
          <i class="bi bi-clock-history"></i>
        </button>
      <?php endif; ?>
      <?php if ($canReports): ?>
        <button class="rail-btn<?= activeClass('reports') ?>" title="<?= t('nav.reports') ?>" onclick="location.href='<?= url('reports/index') ?>'">
          <i class="bi bi-bar-chart-line"></i>
        </button>
      <?php endif; ?>

      <?php if ($canUsers): ?>
        <?php
          $curPage = (string)($_GET['page'] ?? '');
          $isUsersActive = in_array($curPage, ['users', 'users/index', 'users/add', 'users/edit'], true) ? ' active' : '';
        ?>
        <button class="rail-btn<?= $isUsersActive ?>" title="<?= t('nav.users_rail') ?>" onclick="location.href='<?= url('users/index') ?>'">
          <i class="bi bi-people"></i>
        </button>
      <?php endif; ?>

      <?php if ($canRequests): ?>
        <?php $isReqActive = (($_GET['page'] ?? '') === 'users/requests') ? ' active' : ''; ?>
        <button class="rail-btn<?= $isReqActive ?> position-relative"
                title="<?= t('nav.requests') ?><?= $navPending > 0 ? ' (' . (int)$navPending . ')' : '' ?>"
                onclick="location.href='<?= url('users/requests') ?>'">
          <i class="bi bi-person-check"></i>
          <?php if ($navPending > 0): ?>
            <span class="position-absolute top-0 start-0 translate-middle badge rounded-pill bg-warning text-dark"
                  style="font-size: 0.62rem; padding: 2px 5px;">
              <?= (int)$navPending ?>
            </span>
          <?php endif; ?>
        </button>
      <?php endif; ?>

      <?php if ($canRoles): ?>
        <button class="rail-btn<?= activeClass('roles') ?>" title="<?= t('nav.roles') ?>" onclick="location.href='<?= url('roles/index') ?>'">
          <i class="bi bi-shield-lock"></i>
        </button>
      <?php endif; ?>

      <?php if ($canSettings): ?>
        <button class="rail-btn<?= activeClass('settings') ?>" title="<?= t('nav.settings') ?>" onclick="location.href='<?= url('settings/index') ?>'">
          <i class="bi bi-gear"></i>
        </button>
      <?php endif; ?>

      <div class="rail-spacer"></div>

      <?php if ($logged): ?>
        <form method="POST" action="<?= url('users/logout') ?>" style="display:contents">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="rail-btn" title="<?= t('nav.logout') ?>">
            <i class="bi bi-box-arrow-right"></i>
          </button>
        </form>
      <?php else: ?>
        <button class="rail-btn" title="<?= t('nav.login') ?>" onclick="location.href='<?= url('login') ?>'">
          <i class="bi bi-box-arrow-in-left"></i>
        </button>
      <?php endif; ?>
    </aside>

    <!-- Panel (القائمة) -->
    <aside class="app-panel" aria-label="Sidebar panel" id="sbPanel">
      <div class="panel-head">
        <div class="brand">
          <?php if ($siteLogoUrl) { ?><img src="<?= htmlspecialchars($siteLogoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($siteNameText, ENT_QUOTES, 'UTF-8') ?>" class="brand-logo <?= $siteLogoIsDefault ? 'brand-logo--default brand-logo--panel' : 'brand-logo--custom-panel' ?>"><?php } else { ?><div class="dot"><i class="bi bi-snow"></i></div><?php } ?>
          <div class="txt">
            <div class="t1"><?= htmlspecialchars($siteNameText, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="t2"><?= htmlspecialchars($orgNameText ?? t('nav.university'), ENT_QUOTES, 'UTF-8') ?></div>
          </div>
        </div>

        <button class="panel-close" id="panelCloseBtn" type="button" title="<?= t('nav.close') ?>" style="border-radius:12px;">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <div class="panel-search">
        <i class="bi bi-search"></i>
        <input id="menuSearch" type="text" placeholder="<?= t('nav.menu_search') ?>" autocomplete="off">
      </div>

      <div class="panel-sec-title"><?= t('nav.menu') ?></div>
      <div class="menu" id="menuList">
        <a class="<?= in_array(pageKey(), ['dashboard/my-day', 'dashboard/team'], true) || isActive('building-readiness') ? '' : activeClass('dashboard') ?>" href="<?= url('dashboard/index') ?>" data-label="لوحة التحكم داشبورد">
          <div class="l"><i class="bi bi-grid"></i><span><?= t('nav.dashboard') ?></span></div>
        </a>

        <?php if ($canMyDay): ?>
        <a class="<?= activeClass('dashboard/my-day') ?>" href="<?= url('dashboard/my-day') ?>" data-label="مهام اليوم بلاغاتي طلبات الاستخدام الجولات my day tasks">
          <div class="l"><i class="bi bi-list-check"></i><span><?= t('nav.my_day') ?></span></div>
        </a>
        <?php endif; ?>

        <?php if ($canMyTeam): ?>
          <a class="<?= activeClass('dashboard/team') ?>" href="<?= url('dashboard/team') ?>" data-label="لوحة فريقي المدير المباشر مرؤوسون حمل تقييم my team direct reports">
            <div class="l"><i class="bi bi-people"></i><span><?= t('nav.my_team') ?></span></div>
          </a>
        <?php endif; ?>



        <?php if ($canAssets): ?>
          <a class="<?= isActive('assets/scan') ? '' : activeClass('assets') ?>" href="<?= url('assets/index') ?>" data-label="الأصول الأجهزة العهد">
            <div class="l">
              <i class="bi bi-pc-display"></i><span><?= t('nav.assets') ?></span>
              <?php if (!empty($assetsCount)): ?>
                <span class="badge bg-primary ms-auto"><?= htmlspecialchars((string)$assetsCount) ?></span>
              <?php endif; ?>
            </div>
          </a>
        <?php endif; ?>

        <?php if ($canScan): ?>
          <a class="<?= activeClass('assets/scan') ?>" href="<?= url('assets/scan') ?>" data-label="مسح باركود جهاز جوال كاميرا رقم عهدة تسلسلي scan barcode device">
            <div class="l"><i class="bi bi-upc-scan"></i><span><?= t('nav.device_scan') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canSpareParts): ?>
          <a class="<?= activeClass('spareparts') . activeClass('spare_parts') ?>" href="<?= url('spareParts/index') ?>" data-label="قطع الغيار">
            <div class="l">
              <i class="bi bi-tools"></i><span><?= t('nav.spare_parts') ?></span>
              <?php if (!empty($lowStockSpareCount)): ?>
                <span class="badge bg-warning text-dark ms-auto"><?= htmlspecialchars((string)$lowStockSpareCount) ?></span>
              <?php endif; ?>
            </div>
          </a>
        <?php endif; ?>

        <?php if ($canTickets): ?>
          <a class="<?= activeClass('tickets') ?>" href="<?= url('tickets/index') ?>" data-label="البلاغات التذاكر الدعم الفني">
            <div class="l">
              <i class="bi bi-ticket-perforated"></i><span><?= t('nav.tickets') ?></span>
              <?php if (!empty($openTicketsCount)): ?>
                <span class="badge bg-danger ms-auto"><?= htmlspecialchars((string)$openTicketsCount) ?></span>
              <?php endif; ?>
            </div>
          </a>
        <?php endif; ?>

        <?php if ($canLicenses): ?>
          <a class="<?= activeClass('licenses') ?>" href="<?= url('licenses/index') ?>" data-label="تراخيص البرامج">
            <div class="l"><i class="bi bi-patch-check"></i><span><?= t('nav.licenses') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canLabs): ?>
          <a class="<?= activeClass('labs') ?>" href="<?= url('labs/index') ?>" data-label="المعامل مجموعات الأجهزة">
            <div class="l"><i class="bi bi-easel2"></i><span><?= t('nav.labs') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canClassrooms): ?>
          <a class="<?= activeClass('classrooms') ?>" href="<?= url('classrooms/index') ?>" data-label="القاعات الدراسية تجهيزات بروجكتر سبورة كراسي classrooms">
            <div class="l"><i class="bi bi-door-open"></i><span><?= t('nav.classrooms') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canPlaces): ?>
          <a class="<?= activeClass('places') ?>" href="<?= url('places/index') ?>" data-label="المستودعات المكاتب مخزن لوبي تجهيزات warehouses offices places">
            <div class="l"><i class="bi bi-box-seam"></i><span><?= t('nav.places') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canInspections): ?>
          <a class="<?= activeClass('inspections') ?>" href="<?= url('inspections/index') ?>" data-tour="nav-inspections" data-label="الجولات الميدانية فحص دوري معامل قاعات مشرف inspections tours">
            <div class="l"><i class="bi bi-clipboard2-check"></i><span><?= t('nav.inspections') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canBookings): ?>
          <a class="<?= activeClass('bookings') ?>" href="<?= url('bookings/index') ?>" data-label="طلبات الاستخدام طلب استخدام معمل قاعة جدول مواعيد usage requests calendar">
            <div class="l"><i class="bi bi-calendar-week"></i><span><?= t('nav.bookings') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canArchive): ?>
          <a class="<?= activeClass('archive') ?>" href="<?= url('archive/index') ?>" data-label="الأرشيف ملفات مستندات صور مرفقات archive files documents">
            <div class="l"><i class="bi bi-archive"></i><span><?= t('nav.archive') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canStocktake): ?>
          <a class="<?= activeClass('stocktake') ?>" href="<?= url('stocktake/index') ?>" data-label="الجرد الميداني QR">
            <div class="l"><i class="bi bi-qr-code-scan"></i><span><?= t('nav.stocktake') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canImport): ?>
          <a class="<?= activeClass('import') ?>" href="<?= url('import/assets') ?>" data-label="الاستيراد الجماعي">
            <div class="l"><i class="bi bi-file-earmark-spreadsheet"></i><span><?= t('nav.import') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($canLocations): ?>
          <a class="<?= activeClass('locations') ?>" href="<?= url('locations/index') ?>" data-label="المواقع المعامل">
            <div class="l"><i class="bi bi-geo-alt"></i><span><?= t('nav.locations') ?></span></div>
          </a>
        <?php endif; ?>

        <?php if ($showAdminMenu): ?>
          <div class="menu-group<?= $adminMenuActive ? ' open has-active' : ($prefAdminMenuOpen ? ' open' : '') ?>" id="adminMenuGroup" data-admin-active="<?= $adminMenuActive ? '1' : '0' ?>">
            <button type="button" class="menu-group-toggle" id="adminMenuToggle"
                    aria-expanded="<?= ($adminMenuActive || $prefAdminMenuOpen) ? 'true' : 'false' ?>" aria-controls="adminMenuItems"
                    data-label="الإدارة المستخدمون المستفيدون طلبات التسجيل الصلاحيات سجل الإجراءات admin administration users beneficiaries requests roles permissions actions log">
              <div class="l">
                <i class="bi bi-shield-lock"></i><span><?= t('nav.admin') ?></span>
                <?php if ($adminMenuBadge > 0): ?>
                  <span class="badge bg-warning text-dark ms-auto menu-group-badge" title="<?= t('nav.requests') ?>"><?= $adminMenuBadge ?></span>
                <?php endif; ?>
              </div>
              <i class="bi bi-chevron-down menu-group-chevron" aria-hidden="true"></i>
            </button>
            <div class="menu-group-items" id="adminMenuItems">
              <div class="menu-group-inner">
                <?php if ($canUsers): ?>
                  <a class="<?= (isActive('users') && !isActive('users/requests') && !isActive('users/profile')) ? 'active' : '' ?>" href="<?= url('users/index') ?>" data-label="المستخدمون الموظفين">
                    <div class="l">
                      <i class="bi bi-people"></i><span><?= t('nav.users') ?></span>
                      <?php if (!empty($usersCount)): ?>
                        <span class="badge bg-success ms-auto"><?= htmlspecialchars((string)$usersCount) ?></span>
                      <?php endif; ?>
                    </div>
                  </a>
                <?php endif; ?>

                <?php if ($canBeneficiaries): ?>
                  <a class="<?= activeClass('beneficiaries') ?>" href="<?= url('beneficiaries/index') ?>" data-label="المستفيدون بلاغات الباركود beneficiaries">
                    <div class="l"><i class="bi bi-person-heart"></i><span><?= t('nav.beneficiaries') ?></span></div>
                  </a>
                <?php endif; ?>

                <?php if ($canRequests): ?>
                  <a class="<?= (($_GET['page'] ?? '') === 'users/requests') ? 'active' : '' ?>" href="<?= url('users/requests') ?>" data-label="طلبات التسجيل">
                    <div class="l">
                      <i class="bi bi-person-check"></i><span><?= t('nav.requests') ?></span>
                      <?php if (!empty($navPending)): ?>
                        <span class="badge bg-warning text-dark ms-auto"><?= (int)$navPending ?></span>
                      <?php endif; ?>
                    </div>
                  </a>
                <?php endif; ?>

                <?php if ($canRoles): ?>
                  <a class="<?= activeClass('roles') ?>" href="<?= url('roles/index') ?>" data-label="الصلاحيات والأدوار">
                    <div class="l"><i class="bi bi-shield-check"></i><span><?= t('nav.roles') ?></span></div>
                  </a>
                <?php endif; ?>

                <?php if ($canActions): ?>
                  <a class="<?= activeClass('actions') ?>" href="<?= url('actions/index') ?>" data-label="سجل الإجراءات الحركة">
                    <div class="l"><i class="bi bi-clock-history"></i><span><?= t('nav.actions') ?></span></div>
                  </a>
                  <a class="<?= activeClass('stats') ?>" href="<?= url('stats/index') ?>" data-label="إحصائيات الاستخدام الدخول الزيارات usage statistics">
                    <div class="l"><i class="bi bi-graph-up"></i><span><?= t('nav.stats') ?></span></div>
                  </a>
                <?php endif; ?>
              </div>
            </div>
          </div>
          <script>
            // تطبيق حالة الطي المحفوظة فورًا قبل رسم بقية الصفحة (بدون وميض)
            (function () {
              var g = document.getElementById('adminMenuGroup');
              if (!g) return;
              try {
                var saved = window.RafdPrefs
                  ? window.RafdPrefs.migrate('uj_admin_menu_open')
                  : localStorage.getItem('uj_admin_menu_open');
                if (g.dataset.adminActive !== '1' && saved === '1') {
                  g.classList.add('open');
                  var t = document.getElementById('adminMenuToggle');
                  if (t) t.setAttribute('aria-expanded', 'true');
                }
              } catch (e) {}
            })();
          </script>
        <?php endif; ?>

        <?php if ($canReports): ?>
          <a class="<?= isActive('reports/rasd') ? '' : activeClass('reports') ?>" href="<?= url('reports/index') ?>" data-label="التقارير">
            <div class="l"><i class="bi bi-bar-chart-line"></i><span><?= t('nav.reports') ?></span></div>
          </a>
        <?php endif; ?>
        <?php if ($canReports): ?>
          <a class="<?= activeClass('reports/rasd') ?>" href="<?= url('reports/rasd') ?>" data-label="رصد العهد العينية رقم الصنف الرصيد عهدة">
            <div class="l"><i class="bi bi-clipboard2-data"></i><span><?= t('nav.rasd') ?></span></div>
          </a>
        <?php endif; ?>
      </div>

      <div class="panel-sec-title"><?= t('nav.system') ?></div>
      <div class="menu" id="systemMenuList">
        <?php if ($canSettings): ?>
          <a class="<?= activeClass('settings') ?>" href="<?= url('settings/index') ?>" data-label="الإعدادات settings">
            <div class="l"><i class="bi bi-gear"></i><span><?= t('nav.settings') ?></span></div>
          </a>
        <?php endif; ?>
        <a class="<?= activeClass('help') ?>" href="<?= url('help/index') ?>" data-label="المساعدة help">
          <div class="l"><i class="bi bi-question-circle"></i><span><?= t('nav.help') ?></span></div>
        </a>
      </div>

      <div class="panel-footer">
        <div class="user-card">
          <div class="user-mini">
            <div class="user-avatar" style="overflow:hidden;">
              <?php if ($hasAvatar): ?>
                <img src="<?= htmlspecialchars($topAvatarSrc, ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
                     onerror="this.onerror=null;this.src='<?= htmlspecialchars($defaultAvatarSvg, ENT_QUOTES, 'UTF-8') ?>';"
                     style="width:100%;height:100%;object-fit:cover;display:block;">
              <?php else: ?>
                <?php echo htmlspecialchars(mb_substr(trim((string)$userName), 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?>
              <?php endif; ?>
            </div>
            <div class="user-info">
              <div class="n"><?php echo htmlspecialchars((string)$userName, ENT_QUOTES, 'UTF-8'); ?></div>
              <div class="e"><?php echo htmlspecialchars((string)$userEmail, ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
          </div>

          <div class="dropdown">
            <button class="btn btn-sm btn-light border" style="border-radius:12px;" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-chevron-down"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-start">
              <li>
                <a class="dropdown-item" href="<?= url('users/profile') ?>">
                  <i class="bi bi-person me-2"></i> <?= t('nav.profile') ?>
                </a>
              </li>
              <li><hr class="dropdown-divider"></li>
              <li>
                <form method="POST" action="<?= url('users/logout') ?>" class="m-0">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <button type="submit" class="dropdown-item text-danger">
                    <i class="bi bi-box-arrow-right me-2"></i> <?= t('nav.logout') ?>
                  </button>
                </form>
              </li>
            </ul>
          </div>
        </div>
        <?php if ($logged): ?>
          <!-- بالجوال: الملف الشخصي وتسجيل الخروج واضحين بأسفل القائمة بدون قائمة منسدلة -->
          <div class="panel-mobile-account">
            <a class="panel-mobile-profile" href="<?= url('users/profile') ?>" title="<?= t('nav.profile_title') ?>">
              <i class="bi bi-person"></i>
              <span><?php echo htmlspecialchars((string)$userName, ENT_QUOTES, 'UTF-8'); ?></span>
            </a>
            <form method="POST" action="<?= url('users/logout') ?>" style="display:contents">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <button type="submit" class="panel-mobile-logout">
                <i class="bi bi-box-arrow-right"></i>
                <span><?= t('nav.logout') ?></span>
              </button>
            </form>
          </div>
        <?php endif; ?>
      </div>
    </aside>

    <!-- Content -->
    <div class="app-content">
      <div class="app-topbar">
        <div class="topbar-inner">
          <div class="topbar-left">
            <button class="toggle-panel" id="panelToggleBtn" type="button" title="<?= t('nav.menu') ?>">
              <i class="bi bi-list"></i>
            </button>

            <div class="topbar-title">
              <div class="h"><?= htmlspecialchars($siteNameText, ENT_QUOTES, 'UTF-8') ?></div>
              <div class="s"><?php echo htmlspecialchars(currentSectionTitle(), ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
          </div>

          <div class="topbar-actions d-flex align-items-center gap-2">
            <?php if ($logged): ?>
              <!-- كبسولة اسم وصورة المستخدم -->
              <a class="topbar-user-chip<?= isActive('users/profile') ? ' active' : '' ?> no-print"
                 href="<?= url('users/profile') ?>"
                 title="<?= t('nav.profile_title') ?>">
                <img src="<?= htmlspecialchars($topAvatarSrc, ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
                     onerror="this.onerror=null;this.src='<?= htmlspecialchars($defaultAvatarSvg, ENT_QUOTES, 'UTF-8') ?>';"
                     class="topbar-user-avatar">
                <span class="topbar-user-greeting d-none d-sm-inline">
                  <?php
                    // الاسم الأول فقط في التحية (مع مراعاة الأسماء المركبة مثل عبد العزيز)
                    $nameParts = preg_split('/\s+/u', trim((string)$userName)) ?: [];
                    $firstName = $nameParts[0] ?? (string)$userName;
                    if (in_array($firstName, ['عبد', 'عبدال'], true) && isset($nameParts[1])) {
                        $firstName .= ' ' . $nameParts[1];
                    }
                  ?>
                  <?= t('nav.greeting', ['name' => '<strong>' . htmlspecialchars($firstName, ENT_QUOTES, 'UTF-8') . '</strong>']) ?>
                </span>
              </a>

              <!-- زر تثبيت رِفد كتطبيق (جوال وويندوز) -->
              <button type="button" id="pwaInstallBtn"
                      class="btn btn-light border d-flex align-items-center gap-2 no-print"
                      style="border-radius:14px;"
                      data-bs-toggle="modal" data-bs-target="#pwaInstallModal"
                      title="<?= t('pwa_install') ?>">
                <i class="bi bi-download"></i>
                <span class="d-none d-md-inline small text-muted"><?= t('pwa_install') ?></span>
              </button>

              <!-- زر البحث الشامل السريع (Ctrl + K) -->
              <button type="button"
                      class="btn btn-light border d-flex align-items-center gap-2 no-print"
                      style="border-radius:14px;"
                      data-bs-toggle="modal"
                      data-bs-target="#globalSearchModal"
                      title="<?= t('nav.quick_search_title') ?>">
                <i class="bi bi-search"></i>
                <span class="d-none d-md-inline small text-muted"><?= t('nav.quick_search') ?></span>
                <kbd class="d-none d-lg-inline bg-secondary-subtle text-body border px-1 rounded" style="font-size: 0.7rem;">Ctrl+K</kbd>
              </button>

              <!-- جرس مركز التنبيهات والإشعارات -->
              <?php
                $navAlerts   = [];
                $navUnread   = 0;
                $notifActive = false;
                $hasDanger   = false;
                try {
                  if (defined('APPROOT') && is_file(APPROOT . '/models/NotificationCenter.php')) {
                    require_once APPROOT . '/models/NotificationCenter.php';
                  }
                  if (class_exists('NotificationCenter') && class_exists('Setting')) {
                    $notifActive = (Setting::get('notifications_enabled', '1') === '1');
                    if ($notifActive) {
                      $navAlerts = (new NotificationCenter())->getActiveAlerts();
                      $navUnread = NotificationCenter::unreadCount($navAlerts);
                      foreach ($navAlerts as $na) {
                        if (($na['level'] ?? '') === 'danger' && empty($na['is_read'])) {
                          $hasDanger = true;
                          break;
                        }
                      }
                    }
                  }
                } catch (Throwable $e) {
                  // الجرس ما يقتل الصفحة أبداً: أي خطأ = بدون تنبيهات
                  error_log('[header bell] ' . $e->getMessage());
                  $notifActive = false;
                  $navAlerts   = [];
                  $navUnread   = 0;
                  $hasDanger   = false;
                }
              ?>

              <?php
                // ترجمة عنوان/رسالة التنبيه عند العرض فقط (بدون لمس الموديل أو مفاتيح القراءة)
                $alertText = function (array $al): array {
                  $title = (string)($al['title'] ?? '');
                  $msg   = (string)($al['message'] ?? '');
                  if (currentLang() === 'ar') return [$title, $msg];
                  $key = (string)($al['key'] ?? '');
                  $danger = (($al['level'] ?? '') === 'danger');
                  if (strpos($key, 'part_') === 0) {
                    $name = preg_replace('/^[^:]+:\s*/u', '', $title);
                    if (preg_match_all('/\d+/', $msg, $m) && count($m[0]) >= 2) {
                      return $danger
                        ? [t('notif_part_out_title', ['name' => $name]), t('notif_part_out_msg', ['min' => $m[0][1]])]
                        : [t('notif_part_low_title', ['name' => $name]), t('notif_part_low_msg', ['qty' => $m[0][0], 'min' => $m[0][1]])];
                    }
                  } elseif (strpos($key, 'ticket_') === 0) {
                    $id = substr($key, 7);
                    if (preg_match('/^(.*) — .*?(\d+).*?\((?:[^)]*?)(\d+)/u', $msg, $m)) {
                      return [
                        t($danger ? 'notif_ticket_over_title' : 'notif_ticket_near_title', ['id' => $id]),
                        t('notif_ticket_msg', ['subject' => $m[1], 'elapsed' => $m[2], 'sla' => $m[3]]),
                      ];
                    }
                  } elseif (strpos($key, 'asset_w_') === 0) {
                    $name = preg_replace('/^[^:]+:\s*/u', '', $title);
                    if ($danger && preg_match('/(\d{4}-\d{2}-\d{2})/', $msg, $m)) {
                      return [t('notif_warranty_expired_title', ['name' => $name]), t('notif_warranty_expired_msg', ['date' => $m[1]])];
                    }
                    if (!$danger && preg_match('/(\d+).*?(\d{4}-\d{2}-\d{2})/u', $msg, $m)) {
                      return [t('notif_warranty_soon_title', ['name' => $name]), t('notif_warranty_soon_msg', ['days' => $m[1], 'date' => $m[2]])];
                    }
                  }
                  return [$title, $msg];
                };
              ?>
              <?php if ($notifActive): ?>
                <div class="dropdown no-print">
                  <button class="btn btn-light border position-relative"
                          type="button"
                          data-bs-toggle="dropdown"
                          aria-expanded="false"
                          style="border-radius:14px;"
                          title="<?= t('nav.notifications') ?>">
                    <i class="bi bi-bell"></i>
                    <?php if ($navUnread > 0): ?>
                      <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill <?= $hasDanger ? 'bg-danger' : 'bg-warning text-dark' ?>"
                            style="font-size: 0.65rem;">
                        <?= $navUnread ?>
                      </span>
                    <?php endif; ?>
                  </button>

                  <div class="dropdown-menu dropdown-menu-end shadow-lg p-0"
                       style="width: min(350px, 90vw); max-height: 420px; overflow-y: auto; border-radius: 16px;">
                    <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                      <span class="fw-bold small">
                        <i class="bi bi-bell-fill text-primary ms-1"></i> <?= t('notif_center') ?>
                      </span>
                      <span class="d-flex align-items-center gap-2">
                        <span class="badge bg-primary rounded-pill"><?= $navUnread ?></span>
                        <?php if ($navUnread > 0): ?>
                          <form method="POST" action="<?= url('notifications/mark_all_read') ?>" class="m-0">
                            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                            <input type="hidden" name="back" value="<?= htmlspecialchars(url((string)($_GET['page'] ?? 'dashboard/index')), ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="btn btn-sm btn-outline-primary py-0 px-2" style="font-size: 0.72rem; border-radius: 8px;"><?= t('notif_mark_all') ?></button>
                          </form>
                        <?php endif; ?>
                      </span>
                    </div>

                    <?php if (empty($navAlerts)): ?>
                      <div class="p-4 text-center text-muted small">
                        <i class="bi bi-check-circle text-success fs-3 d-block mb-1"></i>
                        <?= t('notif_empty') ?>
                      </div>
                    <?php else: ?>
                      <div class="list-group list-group-flush">
                        <?php foreach ($navAlerts as $al): ?>
                          <form method="POST" action="<?= url('notifications/mark_read') ?>" class="m-0">
                            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                            <input type="hidden" name="alert_key" value="<?= htmlspecialchars((string)($al['read_key'] ?? $al['key']), ENT_QUOTES, 'UTF-8') ?>">
                            <input type="hidden" name="back" value="<?= htmlspecialchars($al['url'], ENT_QUOTES, 'UTF-8') ?>">
                            <button type="submit" class="list-group-item list-group-item-action py-2 px-3 w-100 text-start border-0 <?= !empty($al['is_read']) ? 'opacity-50' : '' ?>">
                              <span class="d-flex align-items-start gap-2">
                                <i class="bi <?= htmlspecialchars($al['icon'], ENT_QUOTES, 'UTF-8') ?> text-<?= htmlspecialchars((string)$al['level'], ENT_QUOTES, 'UTF-8') ?> mt-1"></i>
                                <span class="small">
                                  <span class="fw-bold d-block"><?php [$alTitle, $alMsg] = $alertText($al); ?><?= htmlspecialchars($alTitle, ENT_QUOTES, 'UTF-8') ?><?= empty($al['is_read']) ? ' <span class="badge bg-primary" style="font-size:0.6rem;">' . t('notif_new') . '</span>' : '' ?></span>
                                  <span class="text-muted d-block" style="font-size: 0.78rem;">
                                    <?= htmlspecialchars($alMsg, ENT_QUOTES, 'UTF-8') ?>
                                  </span>
                                </span>
                              </span>
                            </button>
                          </form>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>

                    <?php if ($canSettings): ?>
                      <div class="p-2 border-top text-center">
                        <a href="<?= url('settings/index') ?>" class="small text-decoration-none fw-bold">
                          <i class="bi bi-gear ms-1"></i> <?= t('notif_settings') ?>
                        </a>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <!-- زر الرجوع للوحة التحكم -->
              <a class="btn btn-light border no-print topbar-home-btn" style="border-radius:14px;" href="<?= url('dashboard/index') ?>" title="<?= t('nav.back_dashboard') ?>">
                <i class="bi bi-house"></i>
              </a>

<?php if (php_sapi_name() !== 'cli') { @flush(); } ?>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- المحتوى الرئيسي -->
      <main class="site-content container-fluid py-3">

<script>
// حارس فراغ المحتوى: لو وصلت الصفحة بدون محتوى (اقتطاع/خطأ بالاستضافة)
// يظهر تنبيه واضح وزر تحديث بدل صفحة فاضية صامتة.
document.addEventListener('DOMContentLoaded', function () {
  var main = document.querySelector('main.site-content');
  if (!main) return;
  var text = (main.textContent || '').replace(/\s+/g, ' ').trim();
  if (main.querySelector('.page-wrap') || text.length > 40) return;
  var box = document.createElement('div');
  box.setAttribute('role', 'alert');
  box.style.cssText = 'margin:20px;padding:16px;border:1px solid #f5c2c7;background:#f8d7da;color:#842029;border-radius:12px;font-family:sans-serif';
  box.innerHTML = '<strong>لم يصل المحتوى كاملًا</strong><br>يُرجى تحديث الصفحة، وإذا استمرت المشكلة فتواصل مع مسؤول النظام.'
    + '<br><button type="button" style="margin-top:10px;padding:6px 14px;border-radius:8px;border:1px solid #842029;background:#fff;color:#842029;cursor:pointer" onclick="location.reload()">تحديث الصفحة</button>';
  main.appendChild(box);
});
</script>
<?php } ?>

      <?php if ($logged && !$authStandalone) { ?>
<div class="modal fade" id="globalSearchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content shadow-lg" style="border-radius: 18px; overflow: hidden;">
      <div class="modal-header border-bottom py-3">
        <i class="bi bi-search text-primary fs-5 ms-2"></i>
        <input type="text"
               id="globalSearchInput"
               class="form-control border-0 shadow-none fs-6"
               placeholder="<?= t('search_placeholder') ?>"
               autocomplete="off">
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-0" id="globalSearchResults" style="max-height: 440px;">
        <div class="p-4 text-center text-muted small">
          <?= t('search_hint_initial') ?>
        </div>
      </div>

      <div class="modal-footer py-2 px-3 border-top d-flex justify-content-between small text-muted">
        <span><kbd>↑</kbd> <kbd>↓</kbd> <?= t('search_nav_hint') ?> &nbsp;|&nbsp; <kbd>Enter</kbd> <?= t('search_open_hint') ?></span>
        <span><kbd>Esc</kbd> <?= t('search_close_hint') ?></span>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const modalEl = document.getElementById('globalSearchModal');
  const inputEl = document.getElementById('globalSearchInput');
  const resEl   = document.getElementById('globalSearchResults');
  if (!modalEl || !inputEl || !resEl) return;

  if (modalEl.parentElement !== document.body) {
    document.body.appendChild(modalEl);
  }

  const L = {
    hintShort: <?= json_encode(t('search_hint_short'), JSON_UNESCAPED_UNICODE) ?>,
    searching: <?= json_encode(t('search_searching'), JSON_UNESCAPED_UNICODE) ?>,
    noResults: <?= json_encode(t('search_no_results'), JSON_UNESCAPED_UNICODE) ?>,
    error: <?= json_encode(t('search_error'), JSON_UNESCAPED_UNICODE) ?>,
    ticketPrefix: <?= json_encode(t('search_ticket_prefix'), JSON_UNESCAPED_UNICODE) ?>,
    groups: {
      'الأصول والأجهزة': <?= json_encode(t('search_group_assets'), JSON_UNESCAPED_UNICODE) ?>,
      'أنواع الأجهزة ومواصفاتها': <?= json_encode(t('search_group_device_types'), JSON_UNESCAPED_UNICODE) ?>,
      'قطع الغيار': <?= json_encode(t('search_group_parts'), JSON_UNESCAPED_UNICODE) ?>,
      'البلاغات': <?= json_encode(t('search_group_tickets'), JSON_UNESCAPED_UNICODE) ?>,
      'التراخيص والبرامج': <?= json_encode(t('search_group_licenses'), JSON_UNESCAPED_UNICODE) ?>,
      'المواقع والمعامل': <?= json_encode(t('search_group_locations'), JSON_UNESCAPED_UNICODE) ?>,
      'الموظفين': <?= json_encode(t('search_group_users'), JSON_UNESCAPED_UNICODE) ?>
    },
    badges: {
      'خلصت': <?= json_encode(t('search_badge_out'), JSON_UNESCAPED_UNICODE) ?>,
      'متوفر': <?= json_encode(t('search_badge_available'), JSON_UNESCAPED_UNICODE) ?>,
      'ترخيص': <?= json_encode(t('search_badge_license'), JSON_UNESCAPED_UNICODE) ?>,
      'موقع': <?= json_encode(t('search_badge_location'), JSON_UNESCAPED_UNICODE) ?>
    },
    subs: [
      ['المتوفر: ', <?= json_encode(t('search_sub_available'), JSON_UNESCAPED_UNICODE) ?>],
      ['الحالة: ', <?= json_encode(t('search_sub_status'), JSON_UNESCAPED_UNICODE) ?>],
      ['المقاعد: ', <?= json_encode(t('search_sub_seats'), JSON_UNESCAPED_UNICODE) ?>]
    ]
  };
  const trGroup = t => L.groups[t] || t;
  const trBadge = b => L.badges[b] || b;
  const trSub = s => { let r = String(s ?? ''); L.subs.forEach(([a, b]) => { r = r.replace(a, b); }); return r; };
  const trTitle = t => String(t ?? '').replace(/^(?:تذكرة|بلاغ) #/, L.ticketPrefix);

  let timer = null;
  let controller = null;
  let activeIdx = -1;

  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[m]));
  }

  // اختصار Ctrl+K أو Cmd+K من أي مكان
  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      if (window.bootstrap && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
      }
    }
  });

  modalEl.addEventListener('shown.bs.modal', function () {
    inputEl.focus();
    inputEl.select();
  });

  function updateActiveItem() {
    const links = resEl.querySelectorAll('.gs-item');
    links.forEach((el, i) => {
      el.classList.toggle('active', i === activeIdx);
      if (i === activeIdx) {
        el.scrollIntoView({ block: 'nearest' });
      }
    });
  }

  inputEl.addEventListener('keydown', function (e) {
    const links = resEl.querySelectorAll('.gs-item');
    if (!links.length) return;

    if (e.key === 'ArrowDown') {
      e.preventDefault();
      activeIdx = (activeIdx + 1) % links.length;
      updateActiveItem();
    } else if (e.key === 'ArrowUp') {
      e.preventDefault();
      activeIdx = (activeIdx - 1 + links.length) % links.length;
      updateActiveItem();
    } else if (e.key === 'Enter' && activeIdx >= 0 && links[activeIdx]) {
      e.preventDefault();
      window.location.href = links[activeIdx].getAttribute('href');
    }
  });

  inputEl.addEventListener('input', function () {
    const q = this.value.trim();
    clearTimeout(timer);
    activeIdx = -1;

    if (q.length < 1) {
      resEl.innerHTML = '<div class="p-4 text-center text-muted small">' + esc(L.hintShort) + '</div>';
      return;
    }

    timer = setTimeout(async function () {
      if (controller) controller.abort();
      controller = new AbortController();

      resEl.innerHTML = '<div class="p-4 text-center text-muted small">' + esc(L.searching) + '</div>';

      try {
        const res  = await fetch(<?= json_encode(url('search/global', ['q' => ''])) ?> + encodeURIComponent(q), {
          signal: controller.signal,
          credentials: 'same-origin'
        });
        const data = await res.json();

        if (!data || !data.ok || !data.groups || !data.groups.length) {
          resEl.innerHTML = '<div class="p-4 text-center text-muted small">' + esc(L.noResults.replace('{q}', q)) + '</div>';
          return;
        }

        let html = '';
        data.groups.forEach(function (g) {
          html += `<div class="px-3 py-2 bg-body-tertiary border-bottom small fw-bold text-primary">
                     <i class="bi ${esc(g.icon)} ms-1"></i> ${esc(trGroup(g.title))}
                   </div>
                   <div class="list-group list-group-flush">`;
          g.items.forEach(function (it) {
            html += `<a href="${esc(it.url)}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3 gs-item">
                       <div>
                         <div class="fw-bold small"><bdi>${esc(trTitle(it.title))}</bdi></div>
                         <div class="text-muted" style="font-size: 0.78rem;"><bdi>${esc(trSub(it.subtitle))}</bdi></div>
                       </div>
                       ${it.badge ? `<span class="badge bg-secondary-subtle text-body border">${esc(trBadge(it.badge))}</span>` : ''}
                     </a>`;
          });
          html += '</div>';
        });

        resEl.innerHTML = html;
      } catch (err) {
        if (err.name !== 'AbortError') {
          resEl.innerHTML = '<div class="p-4 text-center text-danger small">' + esc(L.error) + '</div>';
        }
      }
    }, 220);
  });
});
</script>
<?php } ?>

<?php if (php_sapi_name() !== 'cli') { @flush(); } ?>
