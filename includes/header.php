<?php
// تأكد من بدء الجلسة (بكوكي آمنة وترويسات أمان)
$securityHelper = dirname(__DIR__) . '/app/helpers/security_helper.php';
if (file_exists($securityHelper)) require_once $securityHelper;
if (function_exists('secureSessionStart')) {
    secureSessionStart();
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// إعدادات افتراضية للغة والوضع
$lang_dir = 'rtl'; // الاتجاه الافتراضي
$body_class = '';  // كلاس البودي (للوضع الليلي)
$bootstrap_css = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.rtl.min.css'; // بوتستراب العربي

// فحص تفضيلات المستخدم من السيشن (التي تم تحديثها في صفحة البروفايل)
if (isset($_SESSION['user_id'])) {
    
    // 1. تطبيق الوضع الليلي
    if (isset($_SESSION['dark_mode']) && $_SESSION['dark_mode'] == 1) {
        $body_class = 'dark-mode';
    }
    
    // 2. تطبيق اللغة (إنجليزي أو عربي)
    if (isset($_SESSION['lang']) && $_SESSION['lang'] == 'en') {
        $lang_dir = 'ltr';
        // تغيير البوتستراب للنسخة الإنجليزية
        $bootstrap_css = 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css';
    }
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars((string)($_SESSION['lang'] ?? 'ar'), ENT_QUOTES, 'UTF-8') ?>" dir="<?= $lang_dir ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IT Inventory System</title>
    
    <link rel="stylesheet" href="<?= $bootstrap_css ?>">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">

    <style>
        body {
            font-family: 'Cairo', sans-serif;
            background-color: #f4f6f9;
            transition: background-color 0.3s, color 0.3s;
        }
        
        /* ========================
           تنسيقات الوضع الليلي
           ======================== */
        body.dark-mode {
            background-color: #1a1a2e;
            color: #e0e0e0;
        }
        
        /* تعديل ألوان البطاقات في الوضع الليلي */
        body.dark-mode .card {
            background-color: #16213e; /* لون كحلي غامق للبطاقة */
            border-color: #30475e;
            color: #fff;
        }
        
        /* تعديل حقول الإدخال في الوضع الليلي */
        body.dark-mode .form-control, 
        body.dark-mode .form-select {
            background-color: #0f3460;
            border: 1px solid #30475e;
            color: #fff;
        }
        
        /* تعديل النصوص الرمادية لتكون مقروءة */
        body.dark-mode .text-muted {
            color: #aab8c5 !important;
        }
        
        body.dark-mode .navbar {
            background-color: #16213e !important;
            border-bottom: 1px solid #30475e;
        }
    </style>
</head>
<body class="<?= $body_class ?>">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary mb-4 shadow-sm">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="index.php"><i class="fas fa-boxes me-2"></i>IT Inventory</a>
    
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        </ul>
      
      <div class="d-flex align-items-center">
        <?php if(isset($_SESSION['user_id'])): ?>
            <div class="dropdown">
                <a href="#" class="d-flex align-items-center text-white text-decoration-none dropdown-toggle" id="dropdownUser1" data-bs-toggle="dropdown" aria-expanded="false">
                    <?php 
                        $headerAvatar = !empty($_SESSION['user_avatar']) ? "../public/uploads/avatars/" . $_SESSION['user_avatar'] : "https://via.placeholder.com/32";
                    ?>
                    <img src="<?= htmlspecialchars((string)$headerAvatar, ENT_QUOTES, 'UTF-8') ?>" alt="" width="35" height="35" class="rounded-circle me-2 border border-2 border-white">
                    <strong><?= htmlspecialchars((string)($_SESSION['user_name'] ?? 'الموظف'), ENT_QUOTES, 'UTF-8') ?></strong>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow">
                    <li><a class="dropdown-item" href="index.php?page=users/profile"><i class="fas fa-user-circle me-2"></i>الملف الشخصي</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><form method="POST" action="logout.php" class="m-0"><?= function_exists('csrf_field') ? csrf_field() : '' ?><button type="submit" class="dropdown-item text-danger"><i class="fas fa-sign-out-alt me-2"></i>تسجيل الخروج</button></form></li>
                </ul>
            </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<div class="container"></div>