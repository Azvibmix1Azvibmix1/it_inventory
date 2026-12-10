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
  </style>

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
              <a class="topbar-user-chip<?= isActive('users/profile') ? ' active' : '' ?> no-print"
                 href="index.php?page=users/profile"
                 title="الملف الشخصي">
                <img src="<?= htmlspecialchars($topAvatarSrc, ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>"
                     class="topbar-user-avatar">
                <span class="topbar-user-greeting">
                  أهلاً، <strong><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></strong>
                </span>
              </a>

              <a class="btn btn-light border" style="border-radius:14px;" href="index.php?page=dashboard/index" title="الرجوع للوحة التحكم">
                <i class="bi bi-house"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <!-- المحتوى الرئيسي -->
      <main class="site-content container-fluid py-3">