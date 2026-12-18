<?php
// public/ajax.php
require_once '../app/config/config.php';
require_once '../app/helpers/session_helper.php';
require_once '../app/helpers/url_helper.php';
require_once '../app/libraries/Database.php';
if (!defined('APPROOT')) define('APPROOT', dirname(__DIR__) . '/app');
require_once '../app/helpers/rbac_helper.php';
require_once '../app/helpers/department_scope_helper.php';

if (!isLoggedIn()) {
    http_response_code(401);
    echo "<div class='list-group-item text-danger'>يجب تسجيل الدخول أولاً</div>";
    exit;
}
if (!function_exists('can') || !can('assets.view')) {
    http_response_code(403);
    echo "<div class='list-group-item text-danger'>ليس لديك صلاحية عرض الأصول</div>";
    exit;
}

if (isset($_POST['query'])) {
    $search = trim((string)$_POST['query']);
    if ($search === '') {
        exit;
    }

    $db = new Database();
    $q  = '%' . $search . '%';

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

            $assetLink = function_exists('url') ? url('assets/show', ['id' => $id]) : "index.php?page=assets/show&id={$id}";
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