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

// ===== بيانات المستخدم والصورة الشخصية =====
$userName       = trim((string)($_SESSION['user_name'] ?? ''));
$userEmail      = (string)($_SESSION['user_email'] ?? '');
$rawAvatar      = trim((string)($_SESSION['user_avatar'] ?? ''));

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
  $userName = $userEmail ?: 'حسابي';
}

$publicDir = defined('PUBLICROOT')
  ? rtrim(PUBLICROOT, '/\\')
  : (defined('APPROOT') ? dirname(APPROOT) . '/public' : __DIR__ . '/../../../public');
$urlRoot = defined('URLROOT') ? rtrim(URLROOT, '/') : '';

$hasAvatar     = false;
$topAvatarWeb  = '';

if ($rawAvatar !== '' && basename($rawAvatar) !== 'default.png') {
  $cleanRel = ltrim(str_replace('\\', '/', $rawAvatar), '/');
  if (strpos($cleanRel, '/') !== false) {
    $fullPath = $publicDir . '/' . $cleanRel;
    $webPath  = ($urlRoot !== '' ? $urlRoot . '/' : '') . $cleanRel;
  } else {
    $fullPath = $publicDir . '/uploads/avatars/' . $cleanRel;
    $webPath  = ($urlRoot !== '' ? $urlRoot . '/' : '') . 'uploads/avatars/' . rawurlencode($cleanRel);
  }

  if (is_file($fullPath)) {
    $hasAvatar    = true;
    $topAvatarWeb = $webPath . '?t=' . filemtime($fullPath);
  }
}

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

$topAvatarSrc = $hasAvatar ? $topAvatarWeb : $defaultAvatarSvg;

$navPending = 0;
if ($logged && function_exists('isSuperAdmin') && isSuperAdmin()) {
  try {
    if (class_exists('User')) {
      $navPending = (new User())->countPendingUsers();
    }
  } catch (Throwable $e) {}
}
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
  <link rel="stylesheet" href="<?= defined('URLROOT') ? rtrim(URLROOT, '/') . '/css/app.css?V=8' : 'css/app.css?V=8' ?>">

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
    @media (min-width: 992px) {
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
/* تفعيل السكرول الداخلي للقائمة الجانبية مهما زادت العناصر */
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
  </style>

</head>

<body>
<?php if (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator'])) { ?>
  <div class="bg-warning text-dark py-2 px-3 border-bottom border-dark-subtle shadow-sm" style="position: sticky; top: 0; z-index: 1080;">
    <div class="container-fluid d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div class="small fw-bold">
        <i class="bi bi-eye-fill ms-1"></i>
        وضع المعاينة النشط: أنت تتصفح النظام الآن بصلاحيات ونطاق رؤية
        <span class="badge bg-dark text-warning mx-1"><?= htmlspecialchars((string)($_SESSION['user_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
        (<?= htmlspecialchars((string)($_SESSION['user_role'] ?? ''), ENT_QUOTES, 'UTF-8') ?>)
      </div>
      <form method="POST" action="index.php?page=roles/stop_preview" class="m-0">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <button type="submit" class="btn btn-sm btn-dark fw-bold px-3" style="border-radius: 10px;">
          <i class="bi bi-box-arrow-right ms-1"></i> إنهاء المعاينة والعودة لحساب (<?= htmlspecialchars((string)($_SESSION['impersonator']['user_name'] ?? 'المشرف'), ENT_QUOTES, 'UTF-8') ?>)
        </button>
      </form>
    </div>
  </div>
<?php } ?>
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

        <?php if ($logged && $canLocations): ?>
        <button class="rail-btn<?= activeClass('locations') ?>" title="المواقع" onclick="location.href='index.php?page=locations/index'">
          <i class="bi bi-geo-alt"></i>
        </button>
      <?php endif; ?>

      <button class="rail-btn<?= activeClass('actions') ?>" title="الإجراءات" onclick="location.href='index.php?page=actions/index'">
  <i class="bi bi-clock-history"></i>
</button>
      <!-- Added Reports button -->
      <button class="rail-btn<?= activeClass('reports') ?>" title="التقارير"
              onclick="location.href='index.php?page=reports/index'">
        <i class="bi bi-bar-chart"></i>
      </button>

    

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
        <?php $isReqActive = (($_GET['page'] ?? '') === 'users/requests') ? ' active' : ''; ?>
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

        <a class="<?= activeClass('actions') ?>" href="index.php?page=actions/index" data-label="الإجراءات سجل الحركة">
  <div class="l"><i class="bi bi-clock-history"></i><span>الإجراءات</span></div>
</a>

        <!-- قسم التقارير والتقارير المحفوظة -->
        <a class="<?= activeClass('reports') ?>" href="index.php?page=reports/index" data-label="التقارير">
          <div class="l"><i class="bi bi-bar-chart"></i><span>التقارير</span></div>
        </a>

        <a class="<?= activeClass('settings') ?>" href="index.php?page=settings/index" data-label="الإعدادات التنبيهات">
  <div class="l"><i class="bi bi-gear"></i><span>الإعدادات</span></div>
</a>

<a class="<?= activeClass('stocktake') ?>" href="index.php?page=stocktake/index" data-label="الجرد الميداني QR">
  <div class="l"><i class="bi bi-qr-code-scan"></i><span>الجرد بالـ QR</span></div>
</a>

<!-- قسم التراخيص 
<a class="<?= activeClass('licenses') ?>" href="index.php?page=licenses/index" data-label="تراخيص البرامج Windows Office">
  <div class="l"><i class="bi bi-patch-check"></i><span>تراخيص البرامج</span></div>
</a> 
            -->
<!-- 
<a class="<?= activeClass('surveys') ?>" href="index.php?page=surveys/index" data-label="استبيان رضا المستفيدين التقييم">
  <div class="l"><i class="bi bi-star-half"></i><span>رضا المستفيدين</span></div>
</a>
-->
<?php
  if (!function_exists('can') && defined('APPROOT') && is_file(APPROOT . '/helpers/rbac_helper.php')) {
    require_once APPROOT . '/helpers/rbac_helper.php';
  }
?>

<?php if (can('assets.view')) { ?>
  <a class="<?= activeClass('assets') ?>" href="index.php?page=assets/index" data-label="الأصول والعهد">
    <div class="l"><i class="bi bi-pc-display"></i><span>الأصول والعُهد</span></div>
  </a>
<?php } ?>

<?php if (can('tickets.view')) { ?>
  <a class="<?= activeClass('tickets') ?>" href="index.php?page=tickets/index" data-label="التذاكر">
    <div class="l"><i class="bi bi-ticket-perforated"></i><span>التذاكر</span></div>
  </a>
<?php } ?>

<?php if (can('spare_parts.view')) { ?>
  <a class="<?= activeClass('spare_parts') ?>" href="index.php?page=spare_parts/index" data-label="قطع الغيار">
    <div class="l"><i class="bi bi-tools"></i><span>قطع الغيار</span></div>
  </a>
<?php } ?>

<?php if (can('licenses.view')) { ?>
  <a class="<?= activeClass('licenses') ?>" href="index.php?page=licenses/index" data-label="التراخيص">
    <div class="l"><i class="bi bi-patch-check"></i><span>التراخيص</span></div>
  </a>
<?php } ?>

<?php if (can('stocktake.view')) { ?>
  <a class="<?= activeClass('stocktake') ?>" href="index.php?page=stocktake/index" data-label="الجرد">
    <div class="l"><i class="bi bi-qr-code-scan"></i><span>الجرد بالمسح</span></div>
  </a>
<?php } ?>

<?php if (can('import.view')) { ?>
  <a class="<?= activeClass('import') ?>" href="index.php?page=import/assets" data-label="الاستيراد الجماعي">
    <div class="l"><i class="bi bi-file-earmark-spreadsheet"></i><span>الاستيراد الجماعي</span></div>
  </a>
<?php } ?>

<?php if (can('reports.view')) { ?>
  <a class="<?= activeClass('reports') ?>" href="index.php?page=reports/index" data-label="التقارير">
    <div class="l"><i class="bi bi-bar-chart-line"></i><span>التقارير</span></div>
  </a>
  <a class="<?= activeClass('actions') ?>" href="index.php?page=actions/index" data-label="سجل الإجراءات">
    <div class="l"><i class="bi bi-journal-text"></i><span>سجل الإجراءات</span></div>
  </a>
<?php } ?>

<?php if (can('locations.view')) { ?>
  <a class="<?= activeClass('locations') ?>" href="index.php?page=locations/index" data-label="المواقع">
    <div class="l"><i class="bi bi-geo-alt"></i><span>المواقع والمعامل</span></div>
  </a>
<?php } ?>

<?php if (can('users.view')) { ?>
  <a class="<?= activeClass('users') ?>" href="index.php?page=users/index" data-label="المستخدمون">
    <div class="l"><i class="bi bi-people"></i><span>المستخدمون</span></div>
  </a>
<?php } ?>

<?php if (can('settings.view')) { ?>
  <a class="<?= activeClass('settings') ?>" href="index.php?page=settings/index" data-label="الإعدادات">
    <div class="l"><i class="bi bi-gear"></i><span>الإعدادات</span></div>
  </a>
<?php } ?>

<?php if (can('settings.roles')) { ?>
  <a class="<?= activeClass('roles') ?>" href="index.php?page=roles/index" data-label="الصلاحيات والأدوار">
    <div class="l"><i class="bi bi-shield-lock"></i><span>الصلاحيات والأدوار</span></div>
  </a>
<?php } ?>


        <?php
          $curRepType = (string)($_GET['type'] ?? 'assets');
          $isRepPage  = isActive('reports');
          $menuSavedReports = [];
          if ($logged && class_exists('Report')) {
            try {
              $menuSavedReports = (new Report())->getSavedReports((int)($_SESSION['user_id'] ?? 0));
            } catch (Throwable $e) {}
          }
        ?>
        <div class="ps-3 pe-2 mb-1" style="border-right: 2px solid rgba(139,124,255,0.35); margin-right: 18px;">
          <a class="<?= ($isRepPage && $curRepType === 'assets') ? 'active' : '' ?>" href="index.php?page=reports/index&type=assets" data-label="تقرير جرد الأصول" style="font-size:0.84rem; padding:6px 10px;">
            <div class="l"><i class="bi bi-pc-display"></i><span>جرد الأصول</span></div>
          </a>
          <a class="<?= ($isRepPage && $curRepType === 'spareparts') ? 'active' : '' ?>" href="index.php?page=reports/index&type=spareparts" data-label="تقرير قطع الغيار" style="font-size:0.84rem; padding:6px 10px;">
            <div class="l"><i class="bi bi-tools"></i><span>مخزون القطع</span></div>
          </a>
          <a class="<?= ($isRepPage && $curRepType === 'tickets') ? 'active' : '' ?>" href="index.php?page=reports/index&type=tickets" data-label="تقرير التذاكر" style="font-size:0.84rem; padding:6px 10px;">
            <div class="l"><i class="bi bi-ticket-perforated"></i><span>تقرير التذاكر</span></div>
          </a>
          <a class="<?= ($isRepPage && $curRepType === 'custody') ? 'active' : '' ?>" href="index.php?page=reports/index&type=custody" data-label="تقرير عهد الموظفين" style="font-size:0.84rem; padding:6px 10px;">
            <div class="l"><i class="bi bi-person-badge"></i><span>عُهد الموظفين</span></div>
          </a>

          <?php foreach ($menuSavedReports as $msr): ?>
            <?php
              $msrFilters = json_decode((string)($msr->filters_json ?? '{}'), true);
              if (!is_array($msrFilters)) $msrFilters = [];
              $msrHref = 'index.php?' . http_build_query(array_merge([
                  'page' => 'reports/index',
                  'type' => $msr->report_type ?? 'assets',
              ], array_filter($msrFilters)));
            ?>
            <a href="<?= htmlspecialchars($msrHref, ENT_QUOTES, 'UTF-8') ?>"
               data-label="<?= htmlspecialchars((string)$msr->title, ENT_QUOTES, 'UTF-8') ?>"
               style="font-size:0.82rem; padding:6px 10px; color:#8B7CFF;">
              <div class="l"><i class="bi bi-bookmark-fill"></i><span><?= htmlspecialchars((string)$msr->title, ENT_QUOTES, 'UTF-8') ?></span></div>
            </a>
          <?php endforeach; ?>
        </div>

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
        <?php endif; ?>

        <?php if ($logged && function_exists('isSuperAdmin') && isSuperAdmin()): ?>
          <a class="<?= (($_GET['page'] ?? '') === 'users/requests') ? 'active' : '' ?>" href="index.php?page=users/requests" data-label="طلبات التسجيل">
            <div class="l">
              <i class="bi bi-person-check"></i><span>طلبات التسجيل</span>
              <?php if ($navPending > 0): ?>
                <span class="badge bg-warning text-dark ms-auto"><?= (int)$navPending ?></span>
              <?php endif; ?>
            </div>
          </a>
        <?php endif; ?>
      </div>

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
            <div class="user-avatar" style="overflow:hidden;">
              <?php if ($hasAvatar): ?>
                <img src="<?= htmlspecialchars($topAvatarSrc, ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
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
              <!-- كبسولة اسم وصورة المستخدم -->
              <a class="topbar-user-chip<?= isActive('users/profile') ? ' active' : '' ?> no-print"
                 href="index.php?page=users/profile"
                 title="الملف الشخصي">
                <img src="<?= htmlspecialchars($topAvatarSrc, ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
                     class="topbar-user-avatar">
                <span class="topbar-user-greeting d-none d-sm-inline">
                  أهلاً، <strong><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></strong>
                </span>
              </a>

              <!-- ✅ زر البحث الشامل السريع (Ctrl + K) -->
              <button type="button"
                      class="btn btn-light border d-flex align-items-center gap-2 no-print"
                      style="border-radius:14px;"
                      data-bs-toggle="modal"
                      data-bs-target="#globalSearchModal"
                      title="بحث شامل سريع (Ctrl+K)">
                <i class="bi bi-search"></i>
                <span class="d-none d-md-inline small text-muted">بحث سريع...</span>
                <kbd class="d-none d-lg-inline bg-secondary-subtle text-body border px-1 rounded" style="font-size: 0.7rem;">Ctrl+K</kbd>
              </button>

              <!-- جرس مركز التنبيهات والإشعارات -->
              <?php
                $navAlerts   = [];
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
                      foreach ($navAlerts as $na) {
                        if (($na['level'] ?? '') === 'danger') {
                          $hasDanger = true;
                          break;
                        }
                      }
                    }
                  }
                } catch (Throwable $e) {
                  $notifActive = false;
                }
              ?>

              <?php if ($notifActive): ?>
                <div class="dropdown no-print">
                  <button class="btn btn-light border position-relative"
                          type="button"
                          data-bs-toggle="dropdown"
                          aria-expanded="false"
                          style="border-radius:14px;"
                          title="مركز التنبيهات والإشعارات">
                    <i class="bi bi-bell"></i>
                    <?php if (count($navAlerts) > 0): ?>
                      <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill <?= $hasDanger ? 'bg-danger' : 'bg-warning text-dark' ?>"
                            style="font-size: 0.65rem;">
                        <?= count($navAlerts) ?>
                      </span>
                    <?php endif; ?>
                  </button>

                  <div class="dropdown-menu dropdown-menu-end shadow-lg p-0"
                       style="width: min(350px, 90vw); max-height: 420px; overflow-y: auto; border-radius: 16px;">
                    <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
                      <span class="fw-bold small">
                        <i class="bi bi-bell-fill text-primary ms-1"></i> مركز التنبيهات
                      </span>
                      <span class="badge bg-primary rounded-pill"><?= count($navAlerts) ?></span>
                    </div>

                    <?php if (empty($navAlerts)): ?>
                      <div class="p-4 text-center text-muted small">
                        <i class="bi bi-check-circle text-success fs-3 d-block mb-1"></i>
                        أمورك طيبة! ما في أي تنبيهات حالياً.
                      </div>
                    <?php else: ?>
                      <div class="list-group list-group-flush">
                        <?php foreach ($navAlerts as $al): ?>
                          <a href="<?= htmlspecialchars($al['url'], ENT_QUOTES, 'UTF-8') ?>"
                             class="list-group-item list-group-item-action py-2 px-3">
                            <div class="d-flex align-items-start gap-2">
                              <i class="bi <?= htmlspecialchars($al['icon'], ENT_QUOTES, 'UTF-8') ?> text-<?= $al['level'] ?> mt-1"></i>
                              <div class="small">
                                <div class="fw-bold"><?= htmlspecialchars($al['title'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div class="text-muted" style="font-size: 0.78rem;">
                                  <?= htmlspecialchars($al['message'], ENT_QUOTES, 'UTF-8') ?>
                                </div>
                              </div>
                            </div>
                          </a>
                        <?php endforeach; ?>
                      </div>
                    <?php endif; ?>

                    <div class="p-2 border-top text-center">
                      <a href="index.php?page=settings/index" class="small text-decoration-none fw-bold">
                        <i class="bi bi-gear ms-1"></i> إعدادات الإشعارات
                      </a>
                    </div>
                  </div>
                </div>
              <?php endif; ?>

              <!-- زر الرجوع للوحة التحكم -->
              <a class="btn btn-light border no-print" style="border-radius:14px;" href="index.php?page=dashboard/index" title="الرجوع للوحة التحكم">
                <i class="bi bi-house"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- المحتوى الرئيسي -->
      <main class="site-content container-fluid py-3">

      <?php if ($logged) { ?>
<div class="modal fade" id="globalSearchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content shadow-lg" style="border-radius: 18px; overflow: hidden;">
      <div class="modal-header border-bottom py-3">
        <i class="bi bi-search text-primary fs-5 ms-2"></i>
        <input type="text"
               id="globalSearchInput"
               class="form-control border-0 shadow-none fs-6"
               placeholder="ابحث برقم الأصل، السيريال، اسم قطعة، رقم تذكرة، موقع، أو موظف..."
               autocomplete="off">
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-0" id="globalSearchResults" style="max-height: 440px;">
        <div class="p-4 text-center text-muted small">
          اكتب حرفين على الأقل للبحث الفوري في كامل النظام...
        </div>
      </div>

      <div class="modal-footer py-2 px-3 border-top d-flex justify-content-between small text-muted">
        <span><kbd>↑</kbd> <kbd>↓</kbd> للتنقل &nbsp;|&nbsp; <kbd>Enter</kbd> للفتح</span>
        <span><kbd>Esc</kbd> للإغلاق</span>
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
      resEl.innerHTML = '<div class="p-4 text-center text-muted small">اكتب حرفاً أو رقماً للبحث الفوري في كامل النظام...</div>';
      return;
    }

    timer = setTimeout(async function () {
      if (controller) controller.abort();
      controller = new AbortController();

      resEl.innerHTML = '<div class="p-4 text-center text-muted small">جاري البحث...</div>';

      try {
        const res  = await fetch('index.php?page=search/global&q=' + encodeURIComponent(q), {
          signal: controller.signal,
          credentials: 'same-origin'
        });
        const data = await res.json();

        if (!data || !data.ok || !data.groups || !data.groups.length) {
          resEl.innerHTML = '<div class="p-4 text-center text-muted small">ما لقينا نتائج مطابقة لـ "' + esc(q) + '"</div>';
          return;
        }

        let html = '';
        data.groups.forEach(function (g) {
          html += `<div class="px-3 py-2 bg-body-tertiary border-bottom small fw-bold text-primary">
                     <i class="bi ${esc(g.icon)} ms-1"></i> ${esc(g.title)}
                   </div>
                   <div class="list-group list-group-flush">`;
          g.items.forEach(function (it) {
            html += `<a href="${esc(it.url)}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-2 px-3 gs-item">
                       <div>
                         <div class="fw-bold small">${esc(it.title)}</div>
                         <div class="text-muted" style="font-size: 0.78rem;">${esc(it.subtitle)}</div>
                       </div>
                       ${it.badge ? `<span class="badge bg-secondary-subtle text-body border">${esc(it.badge)}</span>` : ''}
                     </a>`;
          });
          html += '</div>';
        });

        resEl.innerHTML = html;
      } catch (err) {
        if (err.name !== 'AbortError') {
          resEl.innerHTML = '<div class="p-4 text-center text-danger small">تعذر إتمام البحث حالياً</div>';
        }
      }
    }, 220);
  });
});
</script>
<?php } ?>