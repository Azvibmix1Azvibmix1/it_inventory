<?php
// public/logout.php — خروج مباشر (الرابط الأساسي داخل الموقع هو /logout)
$cfg = dirname(__DIR__) . '/app/config/config.php';
if (file_exists($cfg)) require_once $cfg;

$securityHelper = dirname(__DIR__) . '/app/helpers/security_helper.php';
if (file_exists($securityHelper)) require_once $securityHelper;

if (function_exists('secureSessionStart')) {
    secureSessionStart();
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// إفراغ جميع متغيرات الجلسة ومسح كوكيها وتدميرها نهائياً
$_SESSION = [];
if (function_exists('expireSessionCookie')) {
    expireSessionCookie();
}
session_destroy();

$urlHelper = dirname(__DIR__) . '/app/helpers/url_helper.php';
if (file_exists($urlHelper)) require_once $urlHelper;
header('Location: ' . (function_exists('url') ? url('login') : 'index.php?page=login'));
exit();
