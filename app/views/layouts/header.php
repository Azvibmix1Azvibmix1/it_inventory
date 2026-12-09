<?php
// ===== Sidebar Badges (Global) =====
if (!isset($openTicketsCount)) {
  try {
    if (class_exists('Ticket') && method_exists('Ticket', 'countOpen')) {
      $openTicketsCount = Ticket::countOpen();
    } else {
      $openTicketsCount = 0;
    }
  } catch (Throwable $e) { $openTicketsCount = 0; }
}

if (!isset($assetsCount)) {
  try {
    if (class_exists('Asset') && method_exists('Asset', 'countAll')) {
      $assetsCount = Asset::countAll();
    } else {
      $assetsCount = 0;
    }
  } catch (Throwable $e) { $assetsCount = 0; }
}

if (!isset($lowStockSpareCount)) {
  try {
    if (class_exists('SparePart') && method_exists('SparePart', 'countLowStock')) {
      $lowStockSpareCount = SparePart::countLowStock();
    } else {
      $lowStockSpareCount = 0;
    }
  } catch (Throwable $e) { $lowStockSpareCount = 0; }
}

if (!isset($usersCount)) {
  try {
    if (class_exists('User')) {
      $u = new User();
      if (method_exists($u, 'getUserCount')) {
        $usersCount = (int)$u->getUserCount();
      } else {
        $usersCount = 0;
      }
    } else {
      $usersCount = 0;
    }
  } catch (Throwable $e) { $usersCount = 0; }
}



$canLocations = function_exists('canAccessLocationsModule') ? canAccessLocationsModule() : false;
$logged       = function_exists('isLoggedIn') ? isLoggedIn() : false;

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
    if (strpos($k, 'dashboard') === 0)  return 'لوحة المعلومات والملخص التنفيذي';
    if (strpos($k, 'assets') === 0)     return 'إدارة الأصول والأجهزة التقنية';
    if (strpos($k, 'spareparts') === 0 || strpos($k, 'spare_parts') === 0) return 'إدارة مخزون قطع الغيار';
    if (strpos($k, 'tickets') === 0)    return 'نظام التذاكر والدعم الفني';
    if (strpos($k, 'locations') === 0)  return 'الهيكل التنظيمي والمواقع';
    if (strpos($k, 'users') === 0)      return 'إدارة الموظفين والصلاحيات';
    if (strpos($k, 'reports') === 0)    return 'التقارير والإحصائيات';
    if (strpos($k, 'settings') === 0)   return 'إعدادات النظام';
    if (strpos($k, 'help') === 0)       return 'المساعدة والدعم';
    return 'بوابة موظفي جامعة جدة';
  }
}

$userName  = $_SESSION['user_name']  ?? ($_SESSION['user_email'] ?? 'حسابي');
$userEmail = $_SESSION['user_email'] ?? '';
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo defined('SITENAME') ? SITENAME : 'نظام إدارة العهد'; ?></title>

  <!-- Bootstrap CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Bootstrap Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <!-- خط عربي -->
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">

  <!-- منع وميض الوضع النهاري قبل تحميل الصفحة -->
  <script>
    (function () {
      try {
        if (localStorage.getItem('uj_theme_dark') === '1') {
          document.documentElement.setAttribute('data-theme', 'dark');
          document.documentElement.setAttribute('data-bs-theme', 'dark');
        }
      } catch (e) {}
    })();
  </script>

  <!-- ملف التصميم الموحّد -->
  <link rel="stylesheet" href="<?= defined('URLROOT') ? rtrim(URLROOT, '/') . '/css/app.css?v=4' : 'css/app.css?v=4' ?>">
</head>

<body>

  <div class="backdrop" id="sbBackdrop"></div>

  <div class="app-shell">

    <!-- Rail (أيقونات) -->
    <aside class="app-rail" aria-label="Sidebar rail">
      <div class="rail-logo" title="IT Inventory">UJ</div>

      <button class="rail-btn<?= activeClass('dashboard') ?>" title="لوحة التحكم" onclick="location.href='index.php?page=dashboard/index'">
        <i class="bi bi-grid"></i>
      </button>

      <button class="rail-btn<?= activeClass('assets') ?>" title="الأصول/الأجهزة" onclick="location.href='index.php?page=assets/index'">
        <i class="bi bi-pc-display"></i>
      </button>

      <button class="rail-btn<?= activeClass('spareparts') ?>" title="قطع الغيار" onclick="location.href='index.php?page=spareParts/index'">
        <i class="bi bi-tools"></i>
      </button>

      <button class="rail-btn<?= activeClass('tickets') ?>" title="التذاكر" onclick="location.href='index.php?page=tickets/index'">
        <i class="bi bi-ticket-perforated"></i>
      </button>
     <!-- Added Reports button -->
      <button class="rail-btn<?= activeClass('reports') ?>" title="التقارير"
              onclick="location.href='index.php?page=reports/index'">
        <i class="bi bi-bar-chart"></i>
      </button>

      <?php if ($logged && $canLocations): ?>
        <button class="rail-btn<?= activeClass('locations') ?>" title="المواقع" onclick="location.href='index.php?page=locations/index'">
          <i class="bi bi-geo-alt"></i>
        </button>
      <?php endif; ?>

      <?php if ($logged && function_exists('isSuperAdmin') && function_exists('isManager') && (isSuperAdmin() || isManager())): ?>
        <?php
          $curPage = (string)($_GET['page'] ?? '');
          $isUsersActive = in_array($curPage, ['users', 'users/index', 'users/add', 'users/edit'], true) ? ' active' : '';
        ?>
        <button class="rail-btn<?= $isUsersActive ?>" title="الموظفين" onclick="location.href='index.php?page=users/index'">
          <i class="bi bi-people"></i>
        </button>
      <?php endif; ?>

      <?php if ($logged && function_exists('isSuperAdmin') && isSuperAdmin()): ?>
        <?php
          $navPending = 0;
          try {
            if (class_exists('User')) {
              $navPending = (new User())->countPendingUsers();
            }
          } catch (Throwable $e) {}
          $isReqActive = (($_GET['page'] ?? '') === 'users/requests') ? ' active' : '';
        ?>
        <button class="rail-btn<?= $isReqActive ?> position-relative"
                title="طلبات التسجيل<?= $navPending > 0 ? ' (' . (int)$navPending . ')' : '' ?>"
                onclick="location.href='index.php?page=users/requests'">
          <i class="bi bi-person-check"></i>
          <?php if ($navPending > 0): ?>
            <span class="position-absolute top-0 start-0 translate-middle badge rounded-pill bg-warning text-dark"
                  style="font-size: 0.62rem; padding: 2px 5px;">
              <?= (int)$navPending ?>
            </span>
          <?php endif; ?>
        </button>
      <?php endif; ?>

      <div class="rail-spacer"></div>

      <?php if ($logged): ?>
        <button class="rail-btn" id="railThemeToggle" title="الوضع الليلي">
          <i class="bi bi-moon-stars"></i>
        </button>
        <button class="rail-btn" title="تسجيل خروج" onclick="location.href='index.php?page=users/logout'">
          <i class="bi bi-box-arrow-right"></i>
        </button>
      <?php else: ?>
        <button class="rail-btn" title="دخول" onclick="location.href='index.php?page=login'">
          <i class="bi bi-box-arrow-in-left"></i>
        </button>
      <?php endif; ?>

    </aside>

    <!-- Panel (القائمة) -->
    <aside class="app-panel" aria-label="Sidebar panel" id="sbPanel">
      <div class="panel-head">
        <div class="brand">
          <div class="dot"><i class="bi bi-snow"></i></div>
          <div class="txt">
            <div class="t1"><?php echo defined('SITENAME') ? SITENAME : 'نظام إدارة العهد'; ?></div>
            <div class="t2">جامعة جدة</div>
          </div>
        </div>

        <button class="panel-close" id="panelCloseBtn" type="button" title="إغلاق" style="border-radius:12px;">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <div class="panel-search">
        <i class="bi bi-search"></i>
        <input id="menuSearch" type="text" placeholder="بحث سريع..." autocomplete="off">
      </div>

      <div class="panel-sec-title">القائمة</div>
      <div class="menu" id="menuList">
        <a class="<?= activeClass('dashboard') ?>" href="index.php?page=dashboard/index" data-label="لوحة التحكم داشبورد">
          <div class="l"><i class="bi bi-grid"></i><span>لوحة التحكم</span></div>
        </a>

        <a class="<?= activeClass('assets') ?>" href="index.php?page=assets/index" data-label="الأصول الأجهزة">
  <div class="l">
    <i class="bi bi-pc-display"></i><span>الأصول / الأجهزة</span>
    <?php if (!empty($assetsCount)): ?>
      <span class="badge bg-primary ms-auto"><?= htmlspecialchars($assetsCount) ?></span>
    <?php endif; ?>
  </div>
</a>

<a class="<?= activeClass('spareparts') ?>" href="index.php?page=spareParts/index" data-label="قطع الغيار">
  <div class="l">
    <i class="bi bi-tools"></i><span>قطع الغيار</span>
    <?php if (!empty($lowStockSpareCount)): ?>
      <span class="badge bg-warning text-dark ms-auto"><?= htmlspecialchars($lowStockSpareCount) ?></span>
    <?php endif; ?>
  </div>
</a>

        <a class="<?= activeClass('tickets') ?>" href="index.php?page=tickets/index" data-label="التذاكر">
  <div class="l">
    <i class="bi bi-ticket-perforated"></i><span>التذاكر</span>
    <?php if (!empty($openTicketsCount)): ?>
      <span class="badge bg-danger ms-auto"><?= htmlspecialchars($openTicketsCount) ?></span>
    <?php endif; ?>
  </div>
</a>


        <!-- Added Reports link -->
<a class="<?= activeClass('reports') ?>" href="index.php?page=reports/index"
   data-label="التقارير">
  <div class="l"><i class="bi bi-bar-chart"></i><span>التقارير</span></div>
</a>


        <?php if ($logged && $canLocations): ?>
          <a class="<?= activeClass('locations') ?>" href="index.php?page=locations/index" data-label="المواقع">
            <div class="l"><i class="bi bi-geo-alt"></i><span>المواقع</span></div>
          </a>
        <?php endif; ?>

        <?php if ($logged && function_exists('isSuperAdmin') && function_exists('isManager') && (isSuperAdmin() || isManager())): ?>
  <a class="<?= activeClass('users') ?>" href="index.php?page=users/index" data-label="الموظفين المستخدمين">
    <div class="l">
      <i class="bi bi-people"></i><span>الموظفين</span>
      <?php if (!empty($usersCount)): ?>
        <span class="badge bg-success ms-auto"><?= htmlspecialchars($usersCount) ?></span>
      <?php endif; ?>
    </div>
  </a>
  </div>
<?php endif; ?>


      <div class="panel-sec-title">التفضيلات</div>
      <div class="menu">
        <a href="index.php?page=users/profile" data-label="الملف الشخصي">
          <div class="l"><i class="bi bi-person"></i><span>ملفي الشخصي</span></div>
        </a>
        <a href="index.php?page=settings/index" data-label="الإعدادات">
          <div class="l"><i class="bi bi-gear"></i><span>الإعدادات</span></div>
        </a>
        <a href="#" id="themeToggle" data-label="الوضع الليلي">
          <div class="l"><i class="bi bi-moon-stars"></i><span>الوضع الليلي</span></div>
        </a>
        <a class="<?= activeClass('help') ?>" href="index.php?page=help/index" data-label="المساعدة">
  <div class="l"><i class="bi bi-question-circle"></i><span>المساعدة</span></div>
</a>

      </div>

      <div class="panel-footer">
        <div class="user-card">
          <div class="user-mini">
            <div class="user-avatar"><?php echo htmlspecialchars(mb_substr(trim((string)$userName), 0, 1, 'UTF-8'), ENT_QUOTES, 'UTF-8'); ?></div>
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
                <a class="dropdown-item" href="index.php?page=users/profile">
                  <i class="bi bi-person me-2"></i> ملفي الشخصي
                </a>
              </li>
              <li><hr class="dropdown-divider"></li>
              <li>
                <a class="dropdown-item text-danger" href="index.php?page=users/logout">
                  <i class="bi bi-box-arrow-right me-2"></i> تسجيل خروج
                </a>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </aside>

    <!-- Content -->
    <div class="app-content">
      <div class="app-topbar">
        <div class="topbar-inner">
          <div class="topbar-left">
            <button class="toggle-panel" id="panelToggleBtn" type="button" title="القائمة">
              <i class="bi bi-list"></i>
            </button>

            <div class="topbar-title">
              <div class="h"><?php echo defined('SITENAME') ? SITENAME : 'نظام إدارة العهد'; ?></div>
              <div class="s"><?php echo htmlspecialchars(currentSectionTitle(), ENT_QUOTES, 'UTF-8'); ?></div>
            </div>
          </div>

          <div class="d-flex align-items-center gap-2">
            <?php if ($logged): ?>
              <a class="btn btn-light border" style="border-radius:14px;" href="index.php?page=dashboard/index" title="الرجوع للوحة التحكم">
                <i class="bi bi-house"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>



      <!-- المحتوى الرئيسي -->
      <main class="site-content container-fluid py-3">
