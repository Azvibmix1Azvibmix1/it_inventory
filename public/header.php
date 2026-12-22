<?php
// تأكد من بدء الجلسة (بكوكي آمنة وترويسات أمان)
$securityHelper = dirname(__DIR__) . '/app/helpers/security_helper.php';
if (file_exists($securityHelper)) require_once $securityHelper;
$urlHelper = dirname(__DIR__) . '/app/helpers/url_helper.php';
if (file_exists($urlHelper)) require_once $urlHelper;
if (function_exists('secureSessionStart')) {
    secureSessionStart();
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// إعدادات افتراضية للغة والوضع
$lang_dir = 'rtl'; 
$body_class = '';  
$bootstrap_css = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css'; 

// فحص تفضيلات المستخدم من السيشن
if (isset($_SESSION['user_id'])) {
    if (isset($_SESSION['dark_mode']) && $_SESSION['dark_mode'] == 1) {
        $body_class = 'dark-mode';
    }
    if (isset($_SESSION['lang']) && $_SESSION['lang'] == 'en') {
        $lang_dir = 'ltr';
        $bootstrap_css = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css';
    }
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars((string)($_SESSION['lang'] ?? 'ar'), ENT_QUOTES, 'UTF-8') ?>" dir="<?= $lang_dir ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>رَفد</title>
    
    <link rel="stylesheet" href="<?= $bootstrap_css ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f4f6f9;
            transition: background-color 0.3s, color 0.3s;
        }
        
        /* تنسيقات الوضع الليلي */
        body.dark-mode {
            background-color: #1a1a2e;
            color: #e0e0e0;
        }
        body.dark-mode .card {
            background-color: #16213e;
            border-color: #30475e;
            color: #fff;
        }
        body.dark-mode .form-control, 
        body.dark-mode .form-select {
            background-color: #0f3460;
            border: 1px solid #30475e;
            color: #fff;
        }
        body.dark-mode .text-muted {
            color: #aab8c5 !important;
        }
        body.dark-mode .navbar {
            background-color: #16213e !important;
            border-bottom: 1px solid #30475e;
        }
        .navbar-nav .nav-link {
            font-weight: 600;
            margin-left: 10px;
        }
    </style>
</head>
<body class="<?= $body_class ?>">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4 shadow-sm">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="<?= url('dashboard/index') ?>"><img src="<?= assetUrl('img/rafd-logo.png') ?>" alt="رَفد" width="44" height="44" class="me-2" style="object-fit:cover;border-radius:12px;">رَفد</a>
    
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
         <li class="nav-item">
             <a class="nav-link active" href="<?= url('dashboard/index') ?>">الرئيسية</a>
         </li>
         <li class="nav-item">
             <a class="nav-link" href="<?= url('assets/index') ?>">الأصول</a>
         </li>
         <li class="nav-item">
             <a class="nav-link" href="<?= url('spareparts/index') ?>">قطع الغيار</a>
         </li>
         <li class="nav-item">
             <a class="nav-link" href="<?= url('users/index') ?>">الموظفون</a>
         </li>
      </ul>
      
      <div class="d-flex align-items-center">
        <?php if(isset($_SESSION['user_id'])): ?>
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-white text-decoration-none dropdown-toggle" id="dropdownUser1" data-bs-toggle="dropdown" aria-expanded="false">
                    <?php
                        // avatarUrl يتحقق من الملف ويبني الرابط بـ assetUrl()
                        $headerAvatar = function_exists('avatarUrl')
                            ? avatarUrl((string)($_SESSION['user_avatar'] ?? ''))
                            : null;
                        if ($headerAvatar === null) {
                            $headerAvatar = 'data:image/svg+xml;utf8,' . rawurlencode(
                                '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 80 80">'
                                . '<rect width="80" height="80" rx="40" fill="#1E3A5F"/>'
                                . '<circle cx="40" cy="31" r="13" fill="#FFFFFF"/>'
                                . '<path d="M18 68c3-14 13-21 22-21s19 7 22 21" fill="#FFFFFF"/></svg>'
                            );
                        }
                    ?>
                    <img src="<?= htmlspecialchars((string)$headerAvatar, ENT_QUOTES, 'UTF-8') ?>" alt="" width="35" height="35" class="rounded-circle me-2 border border-2 border-white">
                    <strong><?= htmlspecialchars((string)($_SESSION['user_name'] ?? 'الموظف'), ENT_QUOTES, 'UTF-8') ?></strong>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><a class="dropdown-item" href="<?= url('users/profile') ?>"><i class="fas fa-user-circle me-2"></i>الملف الشخصي</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><form method="POST" action="<?= url('logout') ?>" class="m-0"><?= function_exists('csrf_field') ? csrf_field() : '' ?><button type="submit" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt me-2"></i>تسجيل الخروج</button></form></li>
                </ul>
            </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<div class="container"></div>