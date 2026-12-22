<?php
// public/ajax.php
require_once dirname(__DIR__) . '/app/config/config.php';
require_once dirname(__DIR__) . '/app/helpers/session_helper.php';
require_once dirname(__DIR__) . '/app/helpers/url_helper.php';
require_once dirname(__DIR__) . '/app/libraries/Database.php';
if (!defined('APPROOT')) define('APPROOT', dirname(__DIR__) . '/app');
require_once dirname(__DIR__) . '/app/helpers/rate_limit_helper.php';
require_once dirname(__DIR__) . '/app/helpers/rbac_helper.php';
require_once dirname(__DIR__) . '/app/helpers/department_scope_helper.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo "<div class='list-group-item text-danger'>يرجى تسجيل الدخول أولاً</div>";
    exit;
}
if (!function_exists('can') || !can('assets.view')) {
    http_response_code(403);
    echo "<div class='list-group-item text-danger'>ليست لديك صلاحية لعرض الأصول</div>";
    exit;
}

// بحث POST: نتحقق من التوكن (حقل أو هيدر) قبل أي معالجة
$sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
$postToken    = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST'
    || $sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
    http_response_code(403);
    echo "<div class='list-group-item text-danger'>الطلب غير صالح، يرجى تحديث الصفحة والمحاولة مرة أخرى</div>";
    exit;
}

// بحث سريع بلا حد يتحول لحلقة استعلامات: 240 طلباً بالدقيقة للمستخدم
if (function_exists('rateLimitHit')) {
    $rateResult = rateLimitHit('search_ajax', rateLimitActorKey(), 240, 60);
    if (!$rateResult['allowed']) {
        http_response_code(429);
        header('Retry-After: ' . max(1, (int)$rateResult['retry_after']));
        echo "<div class='list-group-item text-muted'>طلبات بحث كثيرة، يرجى الانتظار قليلاً والمحاولة مرة أخرى</div>";
        exit;
    }
}

if (isset($_POST['query'])) {
    $search = trim((string)$_POST['query']);
    if ($search === '') {
        exit;
    }

    $db = new Database();
    $q  = Database::likeContains($search);

    // نطاق المواقع/العهدة الشخصية مثل قائمة الأصول، حتى لا تتسرب
    // نتائج خارج نطاق دور المستخدم من البحث السريع
    $scopeParams = [];
    $scopeSql = function_exists('rbacAssetScopeSql')
        ? rbacAssetScopeSql('assets', $scopeParams, 'ajax_a')
        : '';

    // البحث في الأصول حسب الأعمدة الفعلية في جدول assets
    $db->query("
        SELECT id, asset_tag, brand, model, host_name
        FROM assets
        WHERE (asset_tag LIKE :q
           OR brand LIKE :q
           OR serial_no LIKE :q
           OR host_name LIKE :q
           OR mac_address LIKE :q)
        {$scopeSql}
        LIMIT 5
    ");
    $db->bind(':q', $q);
    foreach ($scopeParams as $ph => $val) {
        $db->bind($ph, $val);
    }
    $results = $db->resultSet();

    if ($results) {
        foreach ($results as $row) {
            $id    = (int)$row->id;
            $tag   = htmlspecialchars((string)($row->asset_tag ?? ''), ENT_QUOTES, 'UTF-8');
            $brand = htmlspecialchars((string)($row->brand ?? ''), ENT_QUOTES, 'UTF-8');
            $model = htmlspecialchars((string)($row->model ?? ''), ENT_QUOTES, 'UTF-8');
            $host  = htmlspecialchars((string)($row->host_name ?? ''), ENT_QUOTES, 'UTF-8');

            $assetLink = function_exists('url') ? url('assets/show', ['id' => $id]) : url('assets/show', ['id' => $id]);
            echo "<a href='" . htmlspecialchars($assetLink, ENT_QUOTES, 'UTF-8') . "' class='list-group-item list-group-item-action'>";
            echo "<i class='fa fa-laptop'></i> <strong>{$tag}</strong> - {$brand} {$model}";
            if ($host !== '') {
                echo " <small class='text-muted'>({$host})</small>";
            }
            echo "</a>";
        }
    } else {
        echo "<div class='list-group-item text-muted'>لا توجد نتائج...</div>";
    }
}