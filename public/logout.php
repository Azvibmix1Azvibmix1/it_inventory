<?php
// public/logout.php — خروج مباشر (الرابط الأساسي داخل الموقع هو /logout)
// الخروج يغيّر الجلسة: POST + CSRF بس، ورابط GET ما يطلّع المستخدم.
$cfg = dirname(__DIR__) . '/app/config/config.php';
if (file_exists($cfg)) require_once $cfg;

$sessionHelper = dirname(__DIR__) . '/app/helpers/session_helper.php';
if (file_exists($sessionHelper)) {
    require_once $sessionHelper;
} elseif (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$urlHelper = dirname(__DIR__) . '/app/helpers/url_helper.php';
if (file_exists($urlHelper)) require_once $urlHelper;
$loginUrl = function_exists('url') ? url('login') : 'index.php?page=login';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ' . (!empty($_SESSION['user_id'])
        ? (function_exists('url') ? url('dashboard/index') : 'index.php?page=dashboard/index')
        : $loginUrl));
    exit();
}
if (function_exists('verify_csrf')) {
    verify_csrf('index.php?page=dashboard/index');
}

// إفراغ جميع متغيرات الجلسة ومسح كوكيها وتدميرها نهائياً
$_SESSION = [];
if (function_exists('expireSessionCookie')) {
    expireSessionCookie();
}
session_destroy();

header('Location: ' . $loginUrl);
exit();
