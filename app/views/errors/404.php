<?php
// صفحة 404 مستقلة — بدون هيكل الموقع، على نمط صفحة الصيانة.
// مفاتيح error_404_* تنضاف لملفات اللغة؛ لين تنضاف يظهر النص العربي.
$nfLang  = function_exists('currentLang') ? currentLang() : 'ar';
$nfDir   = function_exists('langDir') ? langDir() : 'rtl';
$nfSite  = function_exists('siteName') ? siteName() : 'رِفد';
$nfLogo  = function_exists('brandLogoUrl') ? brandLogoUrl() : (function_exists('siteLogoUrl') ? siteLogoUrl() : null);
$nfLogoIsDefault = function_exists('brandLogoIsDefault') ? brandLogoIsDefault() : false;
$nfTitle = function_exists('t') ? t('error_404_title') : 'error_404_title';
if ($nfTitle === 'error_404_title') {
    $nfTitle = 'الصفحة غير موجودة';
}
$nfMsg = function_exists('t') ? t('error_404_message') : 'error_404_message';
if ($nfMsg === 'error_404_message') {
    $nfMsg = 'الرابط الذي فتحته غير موجود أو تغيّر. يُرجى التحقق من الرابط، أو العودة إلى لوحة المتابعة.';
}
$nfLogged = function_exists('isLoggedIn') ? isLoggedIn() : !empty($_SESSION['user_id']);
$nfHomeUrl  = function_exists('url') ? url($nfLogged ? 'dashboard/index' : 'login') : '/';
$nfHomeText = function_exists('t')
    ? t($nfLogged ? 'nav.back_dashboard' : 'nav.login')
    : ($nfLogged ? 'العودة إلى لوحة المتابعة' : 'تسجيل الدخول');
?>
<!doctype html>
<html lang="<?= htmlspecialchars($nfLang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= htmlspecialchars($nfDir, ENT_QUOTES, 'UTF-8') ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>404 — <?= htmlspecialchars($nfTitle . ' — ' . $nfSite, ENT_QUOTES, 'UTF-8') ?></title>
  <?php if ($nfLogo) { ?>
    <link rel="icon" href="<?= htmlspecialchars($nfLogo, ENT_QUOTES, 'UTF-8') ?>">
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
    .site { font-weight: 900; font-size: 1.25rem; margin-bottom: 18px; }
    .code { font-size: 3.4rem; font-weight: 900; line-height: 1; color: #4f46e5; margin-bottom: 8px; }
    h1 { font-size: 1.6rem; margin: 0 0 12px; font-weight: 900; }
    p { color: #475569; line-height: 1.9; margin: 0 0 26px; }
    a.btn {
      display: inline-block; padding: 10px 22px; border-radius: 12px; text-decoration: none; font-weight: 700;
      background: #4f46e5; color: #fff;
    }
  </style>
</head>
<body>
  <main class="card">
    <?php if ($nfLogo) { ?>
      <img class="logo<?= $nfLogoIsDefault ? ' logo--default' : '' ?>" src="<?= htmlspecialchars($nfLogo, ENT_QUOTES, 'UTF-8') ?>"
           alt="<?= htmlspecialchars($nfSite, ENT_QUOTES, 'UTF-8') ?>">
    <?php } ?>
    <div class="site"><?= htmlspecialchars($nfSite, ENT_QUOTES, 'UTF-8') ?></div>
    <div class="code" dir="ltr">404</div>
    <h1><?= htmlspecialchars($nfTitle, ENT_QUOTES, 'UTF-8') ?></h1>
    <p><?= htmlspecialchars($nfMsg, ENT_QUOTES, 'UTF-8') ?></p>
    <a class="btn" href="<?= htmlspecialchars($nfHomeUrl, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($nfHomeText, ENT_QUOTES, 'UTF-8') ?></a>
  </main>
</body>
</html>
