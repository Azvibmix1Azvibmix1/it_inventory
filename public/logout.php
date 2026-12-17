<?php
session_start(); // بدء الجلسة للوصول إليها

// إفراغ جميع متغيرات الجلسة
session_unset();

// تدمير الجلسة نهائياً
session_destroy();

// توجيه المستخدم لصفحة تسجيل الدخول
$cfg = dirname(__DIR__) . '/app/config/config.php';
if (file_exists($cfg)) require_once $cfg;
$urlHelper = dirname(__DIR__) . '/app/helpers/url_helper.php';
if (file_exists($urlHelper)) require_once $urlHelper;
header('Location: ' . (function_exists('url') ? url('login') : 'index.php?page=login'));
exit();
?>