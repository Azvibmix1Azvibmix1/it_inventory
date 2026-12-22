<?php
// صفحة صيانة مستقلة (503) — بدون هيكل الموقع
$mntLang  = function_exists('currentLang') ? currentLang() : 'ar';
$mntDir   = function_exists('langDir') ? langDir() : 'rtl';
$mntSite  = function_exists('siteName') ? siteName() : 'رَفد';
$mntOrg   = function_exists('orgName') ? orgName() : '';
$mntLogo  = function_exists('brandLogoUrl') ? brandLogoUrl() : (function_exists('siteLogoUrl') ? siteLogoUrl() : null);
$mntLogoIsDefault = function_exists('brandLogoIsDefault') ? brandLogoIsDefault() : false;
$mntTitle = function_exists('t') ? t('maintenance_title') : 'الموقع قيد الصيانة';
$mntMsg   = function_exists('maintenanceMessage') ? maintenanceMessage() : '';
$mntLogin = function_exists('t') ? t('maintenance_login_link') : 'تسجيل دخول المشرف';
$mntOther = $mntLang === 'en' ? 'ar' : 'en';
$mntOtherLabel = $mntLang === 'en' ? 'العربية' : 'EN';
// رابط مطلق من جذر الموقع: الرابط النسبي index.php ينكسر إذا ظهرت
// صفحة الصيانة على رابط عميق مثل /settings/index
$mntLoginUrl = function_exists('url') ? url('login') : '/login';
$mntLangUrl  = function_exists('url') ? url('dashboard/index', ['lang' => $mntOther]) : '/?lang=' . $mntOther;
$mntPreview = (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator']))
  ? $_SESSION['impersonator'] : null;
$mntStopPreviewUrl = function_exists('url') ? url('roles/stop_preview') : '/roles/stop_preview';
?>
<!doctype html>
<html lang="<?= htmlspecialchars($mntLang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= htmlspecialchars($mntDir, ENT_QUOTES, 'UTF-8') ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title><?= htmlspecialchars($mntTitle . ' — ' . $mntSite, ENT_QUOTES, 'UTF-8') ?></title>
  <?php if ($mntLogo) { ?>
    <link rel="icon" href="<?= htmlspecialchars($mntLogo, ENT_QUOTES, 'UTF-8') ?>">
  <?php } ?>
  <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
  <style>
    * { box-sizing: border-box; }
    body {
      margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
      font-family: 'Cairo', Tahoma, Arial, sans-serif; background: #f1f5f9; color: #0f172a; padding: 24px;
    }
    .card {
      background: #fff; border: 1px solid #e2e8f0; border-radius: 20px; box-shadow: 0 18px 45px rgba(15,23,42,.10);
      max-width: 560px; width: 100%; padding: 40px 32px; text-align: center;
    }
    .logo { max-height: 84px; max-width: 220px; object-fit: contain; margin-bottom: 14px; }
    .logo--default { width: 84px; height: 84px; object-fit: cover; border-radius: 18px; }
    .site { font-weight: 900; font-size: 1.25rem; }
    .org { color: #64748b; font-size: .9rem; margin-bottom: 22px; }
    .icon { font-size: 2.6rem; line-height: 1; margin-bottom: 10px; }
    h1 { font-size: 1.6rem; margin: 0 0 12px; font-weight: 900; }
    p { color: #475569; line-height: 1.9; margin: 0 0 26px; white-space: pre-line; }
    .actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
    a.btn {
      display: inline-block; padding: 10px 22px; border-radius: 12px; text-decoration: none; font-weight: 700;
      background: #4f46e5; color: #fff;
    }
    a.btn.secondary { background: #fff; color: #334155; border: 1px solid #cbd5e1; }
    form { margin: 0; }
    button.btn {
      display: inline-block; padding: 10px 22px; border-radius: 12px; border: 0;
      font: inherit; font-weight: 700; background: #b45309; color: #fff; cursor: pointer;
    }
  </style>
</head>
<body>
  <main class="card">
    <?php if ($mntLogo) { ?>
      <img class="logo<?= $mntLogoIsDefault ? ' logo--default' : '' ?>" src="<?= htmlspecialchars($mntLogo, ENT_QUOTES, 'UTF-8') ?>"
           alt="<?= htmlspecialchars($mntSite, ENT_QUOTES, 'UTF-8') ?>">
    <?php } ?>
    <div class="site"><?= htmlspecialchars($mntSite, ENT_QUOTES, 'UTF-8') ?></div>
    <?php if ($mntOrg !== '') { ?>
      <div class="org"><?= htmlspecialchars($mntOrg, ENT_QUOTES, 'UTF-8') ?></div>
    <?php } ?>
    <div class="icon" aria-hidden="true">🛠️</div>
    <h1><?= htmlspecialchars($mntTitle, ENT_QUOTES, 'UTF-8') ?></h1>
    <p><?= htmlspecialchars($mntMsg, ENT_QUOTES, 'UTF-8') ?></p>
    <div class="actions">
      <?php if ($mntPreview !== null) { ?>
        <form method="POST" action="<?= htmlspecialchars($mntStopPreviewUrl, ENT_QUOTES, 'UTF-8') ?>">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn"><?= htmlspecialchars(function_exists('t') ? t('header_end_preview', ['name' => (string)($mntPreview['user_name'] ?? '')]) : 'End preview', ENT_QUOTES, 'UTF-8') ?></button>
        </form>
      <?php } ?>
      <a class="btn" href="<?= htmlspecialchars($mntLoginUrl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($mntLogin, ENT_QUOTES, 'UTF-8') ?></a>
      <a class="btn secondary" href="<?= htmlspecialchars($mntLangUrl, ENT_QUOTES, 'UTF-8') ?>"><?= $mntOtherLabel ?></a>
    </div>
  </main>
</body>
</html>
