<?php
// انسخ هذا الملف إلى config.php وعدّل القيم حسب بيئتك
define('APP_ENV', 'development'); // development | production
define('APPROOT', dirname(__DIR__));

// URLROOT = عنوان الموقع نفسه، بدون /public وبدون index.php:
//   InfinityFree: https://itinventory.freehosting.dev
//   XAMPP:        http://localhost/it_inventory
// وبكذا الروابط تصير نظيفة: /login بدل /public/index.php?page=login
define('URLROOT', 'http://localhost/it_inventory');

// روابط نظيفة. لو الاستضافة ما تدعم mod_rewrite خلّها false
// وارجع بـ URLROOT للصيغة القديمة آخرها /public.
define('PRETTY_URLS', true);

define('SITENAME', 'Rafd'); // الاسم الأساسي: رَفد / Rafd (المحفوظ بإعدادات الموقع يسبقه)
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'it_inventory');
define('DB_CHARSET', 'utf8mb4');
