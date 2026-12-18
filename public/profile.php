<?php
// public/profile.php — ملف قديم ما عاد يُستخدم؛ الملف الشخصي الحقيقي
// داخل الموقع (users/profile). نحوّل له بدل معالجة نموذج قديم هنا.
$cfg = dirname(__DIR__) . '/app/config/config.php';
if (file_exists($cfg)) require_once $cfg;
$urlHelper = dirname(__DIR__) . '/app/helpers/url_helper.php';
if (file_exists($urlHelper)) require_once $urlHelper;
header('Location: ' . (function_exists('url') ? url('users/profile') : 'index.php?page=users/profile'));
exit();
