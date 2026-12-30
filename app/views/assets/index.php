<?php
// app/views/assets/index.php

require_once APPROOT . '/views/layouts/header.php';

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('buildAssetsUrl')) {
  function buildAssetsUrl(array $overrides = []): string {
    $q = $_GET ?? [];
    foreach ($overrides as $k => $v) {
      if ($v === null || $v === '') unset($q[$k]);
      else $q[$k] = $v;
    }
    $route = (string)($q['page'] ?? 'assets/index');
    unset($q['page']);
    return url($route, $q);
  }
}

if (!function_exists('getWarrantyDate')) {
  function getWarrantyDate($a): string {
    return (string)($a->warranty_expiry ?? ($a->warranty_expiry_date ?? ($a->warranty_end ?? '')));
  }
}

if (!function_exists('warrantyMeta')) {
  function warrantyMeta($dateStr): ?array {
    $dateStr = trim((string)$dateStr);
    if ($dateStr === '' || $dateStr === '-') return null;
    try {
      $wDate = new DateTime($dateStr);
      $today = new DateTime('today');
      $days  = (int)$today->diff($wDate)->format('%r%a');
      return ['days' => $days, 'date' => $dateStr];
    } catch (Exception $e) {
      return null;
    }
  }
}

if (!function_exists('warrantyBadgeUi')) {
  function warrantyBadgeUi($dateStr): array {
    $m = warrantyMeta($dateStr);
    if (!$m) return ['cls' => 'muted', 'text' => t('assets_warranty_unspecified'), 'icon' => 'bi-dash-circle'];
    $days = (int)$m['days'];
    if ($days < 0)   return ['cls' => 'danger', 'text' => t('assets_warranty_expired'),          'icon' => 'bi-x-circle'];
    if ($days <= 30) return ['cls' => 'warn',   'text' => t('assets_warranty_soon_days', ['days' => $days]), 'icon' => 'bi-exclamation-triangle'];
    return ['cls' => 'ok', 'text' => t('assets_warranty_ok_days', ['days' => $days]), 'icon' => 'bi-shield-check'];
  }
}

if (!function_exists('assetStatusUi')) {
  function assetStatusUi(string $st): array {
    $sLower = strtolower(trim($st));
    if (in_array($sLower, ['active', 'نشط'], true)) {
      return ['ok', t('assets_status_active'), 'bi-check-circle'];
    }
    if (in_array($sLower, ['repair', 'maintenance', 'صيانة'], true)) {
      return ['warn', t('assets_status_repair'), 'bi-tools'];
    }
    if (in_array($sLower, ['inactive', 'retired', 'غير نشط'], true)) {
      return ['muted', t('assets_status_inactive'), 'bi-pause-circle'];
    }
    if (in_array($sLower, ['lost', 'مفقود'], true)) {
      return ['danger', t('assets_status_lost'), 'bi-exclamation-octagon'];
    }
    return ['muted', ($st !== '' ? $st : '—'), 'bi-circle'];
  }
}

// ===== Data =====
$assets     = $data['assets'] ?? [];
if (!is_array($assets)) $assets = [];
$locations  = $data['locations'] ?? [];

$q          = trim((string)($_GET['q'] ?? ''));
$status     = trim((string)($_GET['status'] ?? ''));
$type       = trim((string)($_GET['type'] ?? ''));
$locationId = (int)($_GET['location_id'] ?? 0);
$warranty   = trim((string)($_GET['warranty'] ?? '')); // '' | soon | expired

// صلاحيات العرض والأزرار
$canCreateAssets = (!function_exists('can') || can('assets.create')) && !empty($data['can_add_asset']);
$canImportAssets = !function_exists('can') || can('import.view');
$canEditAssets   = !function_exists('can') || can('assets.edit');
$canExportAssets = !function_exists('can') || can('reports.export');

// base url لروابط QR
$scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/\\');
$baseUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath;

// فلترة الضمان (عرض فقط)
if ($warranty === 'soon') {
  $assets = array_values(array_filter($assets, function ($a) {
    $m = warrantyMeta(getWarrantyDate($a));
    return $m && $m['days'] >= 0 && $m['days'] <= 30;
  }));
} elseif ($warranty === 'expired') {
  $assets = array_values(array_filter($assets, function ($a) {
    $m = warrantyMeta(getWarrantyDate($a));
    return $m && $m['days'] < 0;
  }));
}

$resultsCount = count($assets);

// تبويب الكتالوج
$viewMode       = (($data['view_mode'] ?? 'list') === 'catalog') ? 'catalog' : 'list';
$specs          = is_array($data['specs'] ?? null) ? $data['specs'] : [];
$catalogQ       = (string)($data['catalog_q'] ?? '');
$specsAvailable = !empty($data['specs_available']);
$canViewSpec    = !empty($data['can_view_spec']);
$canCreateSpec  = !empty($data['can_create_spec']);
$canEditSpec    = !empty($data['can_edit_spec']);
$canDeleteSpec  = !empty($data['can_delete_spec']);
$catalogFilters = is_array($data['catalog_filters'] ?? null) ? $data['catalog_filters'] : ['q'=>'','brand'=>'','ram'=>'','os'=>'','cpu'=>'','gpu'=>'','storage'=>'','campus'=>'','usage'=>'','tier'=>'','sort'=>'name','alert'=>''];
$specOptions    = is_array($data['spec_options'] ?? null) ? $data['spec_options'] : ['brand'=>[],'ram'=>[],'os'=>[],'campus'=>[]];
$catalogPresets = is_array($data['catalog_presets'] ?? null) ? $data['catalog_presets'] : [];
$assetsTotal = (int)($data['assets_total'] ?? $resultsCount);
$specsTotal  = (int)($data['specs_total'] ?? count($specs));
$specsMatch  = (int)($data['specs_match'] ?? $specsTotal);
$sharedQ     = trim((string)($data['shared_q'] ?? ($q !== '' ? $q : $catalogQ)));
$specAssetsMap = is_array($data['spec_assets'] ?? null) ? $data['spec_assets'] : [];
$canLabsView = !empty($data['can_labs']);
$canClassroomsView = !empty($data['can_classrooms']);
$canPlacesView = !empty($data['can_places']);
$canAssetsView = !empty($data['can_assets']);
$catalogParamMap = [
  'cq' => 'q', 'cram' => 'ram', 'cos' => 'os', 'ccpu' => 'cpu',
  'cgpu' => 'gpu', 'cstorage' => 'storage', 'ccampus' => 'campus', 'cusage' => 'usage',
  'ctier' => 'tier', 'csort' => 'sort', 'calert' => 'alert',
];
$specPrintParams = [];
foreach ($catalogParamMap as $param => $key) {
  $v = (string)($catalogFilters[$key] ?? '');
  if ($v !== '' && !($key === 'sort' && $v === 'name')) $specPrintParams[$param] = $v;
}
$specPrintHref = url('assets/spec_print', $specPrintParams);
$specExportHref = url('assets/spec_export', $specPrintParams);
$specColumns    = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];
// زر «التفاصيل» اللي يفتح تفاصيل الصف/البطاقة بنفس الصفحة
$expandToggleHtml = function (string $targetId) {
  return '<button type="button" class="btn btn-sm btn-light border expand-toggle no-print"'
    . (strpos($targetId, 'spec-detail-') === 0 ? ' data-tour="catalog-expand"' : '')
    . ' aria-expanded="false" aria-controls="' . $targetId . '"'
    . ' data-label-show="' . h(t('expand_details')) . '"'
    . ' data-label-hide="' . h(t('expand_hide_details')) . '">'
    . '<i class="bi bi-chevron-down expand-chevron" aria-hidden="true"></i> '
    . '<span class="expand-toggle-label">' . h(t('expand_details')) . '</span>'
    . '</button>';
};
// أماكن استخدام نوع الجهاز: مقر||اسم||عدد||id مفصولة بـ ;;
$parseSpecPlaces = function ($raw) {
  $rows = [];
  foreach (explode(';;', (string)$raw) as $part) {
    if ($part === '') continue;
    $bits = explode('||', $part);
    $rows[] = ['campus' => $bits[0] ?? '', 'name' => $bits[1] ?? '',
               'count' => (int)($bits[2] ?? 0), 'id' => (int)($bits[3] ?? 0)];
  }
  return $rows;
};
// سطر استخدام واحد واضح + بيانات تفاصيله للمودال
$specPayloadAttr = function ($sp) use ($specAssetsMap, $canLabsView, $canClassroomsView, $canPlacesView, $canAssetsView, $parseSpecPlaces) {
  $parsePlaces = $parseSpecPlaces;
  return h(json_encode([
    'id' => (int)($sp->id ?? 0),
    'name' => (string)($sp->name ?? ''),
    'assets' => $canAssetsView ? array_map(function ($a) use ($sp) {
      $a['duplicate'] = in_array((string)(int)($a['id'] ?? 0),
        array_filter(explode(',', (string)($sp->duplicate_asset_ids ?? ''))), true);
      return $a;
    }, array_values($specAssetsMap[(int)($sp->id ?? 0)] ?? [])) : [],
    'assets_count' => (int)($sp->assets_count ?? 0),
    'labs' => $canLabsView ? $parsePlaces($sp->usage_labs ?? '') : [],
    'rooms' => $canClassroomsView ? $parsePlaces($sp->usage_classrooms ?? '') : [],
    'places' => $canPlacesView ? $parsePlaces($sp->usage_places ?? '') : [],
    'hidden' => ($canLabsView ? 0 : max(0, (int)($sp->devices_count ?? 0)))
      + ($canClassroomsView ? 0 : max(0, (int)($sp->classroom_devices ?? 0)))
      + ($canPlacesView ? 0 : max(0, (int)($sp->place_devices ?? 0)))
      + ($canAssetsView ? 0 : max(0, (int)($sp->assets_count ?? 0))),
  ], JSON_UNESCAPED_UNICODE));
};
$specUsageHtml = function ($sp) use ($specPayloadAttr) {
  $labDevices  = max(0, (int)($sp->devices_count ?? 0));
  $assets      = max(0, (int)($sp->assets_count ?? 0));
  $roomDevices = max(0, (int)($sp->classroom_devices ?? 0));
  $placeDevices = max(0, (int)($sp->place_devices ?? 0));
  $total = $labDevices + $assets + $roomDevices + $placeDevices;
  $payload = $specPayloadAttr($sp);

  if ($total === 0) {
    return '<button type="button" class="spec-usage-btn is-unused" data-tour="catalog-usage"'
      . ' data-bs-toggle="modal" data-bs-target="#specUsageModal" data-usage="' . $payload . '"'
      . ' title="' . h(t('specs_open_type_details')) . '"'
      . ' aria-label="' . h(t('specs_usage_unused') . ' — ' . t('specs_open_type_details')) . '">'
      . '<span class="spec-usage-unused">' . h(t('specs_usage_unused')) . '</span></button>';
  }

  $items = [
    [t('specs_usage_labs_short'), $labDevices],
    [t('specs_usage_custody_short'), $assets],
    [t('specs_usage_classrooms_short'), $roomDevices],
    [t('specs_usage_places_short'), $placeDevices],
  ];
  $duplicateDeduct = max(0, (int)($sp->duplicate_deduct ?? 0));
  $ariaParts = [$duplicateDeduct > 0
    ? t('specs_duplicate_note', ['total' => $total, 'count' => $duplicateDeduct])
    : t('specs_usage_total') . ' ' . $total];
  $itemsHtml = '';
  foreach ($items as $i => [$label, $count]) {
    $ariaParts[] = $label . ' ' . $count;
    if ($i > 0) $itemsHtml .= '<span class="spec-usage-sep" aria-hidden="true">·</span>';
    $itemsHtml .= '<span class="spec-usage-item' . ($count === 0 ? ' is-zero' : '') . '">'
      . '<span class="spec-usage-label">' . h($label) . '</span> '
      . '<strong class="spec-usage-number">' . $count . '</strong></span>';
  }

  return '<button type="button" class="spec-usage-btn" data-tour="catalog-usage"'
    . ' data-bs-toggle="modal" data-bs-target="#specUsageModal" data-usage="' . $payload . '"'
    . ' title="' . h(t('specs_open_type_details')) . '"'
    . ' aria-label="' . h(implode('، ', $ariaParts) . ' — ' . t('specs_open_type_details')) . '">'
    . '<span class="spec-usage-total"><span>' . h(t('specs_usage_total')) . '</span> '
    . '<strong>' . $total . '</strong></span>'
    . '<span class="spec-usage-breakdown">' . $itemsHtml . '</span>'
    . ($duplicateDeduct > 0
      ? '<span class="spec-usage-duplicate td-muted small d-block">'
        . h(t('specs_duplicate_note', ['total' => $total, 'count' => $duplicateDeduct])) . '</span>'
      : '')
    . '</button>';
};


// محتوى تفاصيل نوع الجهاز القابلة للتوسيع (جدول الكتالوج وبطاقة الجوال).
// أماكن الاستخدام محكومة بصلاحيات أقسامها مثل مودال الاستخدام بالضبط:
// المعامل بـ labs.view، القاعات بـ classrooms.view، الأجهزة الفردية
// (ضمن نطاق مواقع المستخدم أصلاً) بـ assets.view، والباقي عدّاد مخفي.
$specDetailHtml = function ($sp) use ($specColumns, $specAssetsMap, $canLabsView, $canClassroomsView, $canPlacesView, $canAssetsView, $parseSpecPlaces) {
  $spId = (int)($sp->id ?? 0);
  $labDevices  = max(0, (int)($sp->devices_count ?? 0));
  $assetsCount = max(0, (int)($sp->assets_count ?? 0));
  $roomDevices = max(0, (int)($sp->classroom_devices ?? 0));
  $placeDevices = max(0, (int)($sp->place_devices ?? 0));
  $hidden = ($canLabsView ? 0 : $labDevices)
    + ($canClassroomsView ? 0 : $roomDevices)
    + ($canPlacesView ? 0 : $placeDevices)
    + ($canAssetsView ? 0 : $assetsCount);
  $labs  = $canLabsView ? $parseSpecPlaces($sp->usage_labs ?? '') : [];
  $rooms = $canClassroomsView ? $parseSpecPlaces($sp->usage_classrooms ?? '') : [];
  $places = $canPlacesView ? $parseSpecPlaces($sp->usage_places ?? '') : [];
  $indiv = $canAssetsView ? array_values($specAssetsMap[$spId] ?? []) : [];
  $updated = (string)($sp->updated_at ?? '');
  $placeLines = function (array $rows, string $page) {
    $html = '';
    foreach (array_slice($rows, 0, 6) as $row) {
      $label = ($row['campus'] !== '' ? $row['campus'] . ' — ' : '') . $row['name'];
      $html .= '<div class="expand-line">'
        . ($row['id'] > 0
            ? '<a class="expand-line-main text-decoration-none" href="' . h(url($page, ['id' => (int)$row['id']])) . '">' . h($label) . '</a>'
            : '<span class="expand-line-main">' . h($label) . '</span>')
        . '<span class="badge bg-success-subtle text-success border">' . (int)$row['count'] . ' ' . h(t('specs_usage_device_word')) . '</span>'
        . '</div>';
    }
    if (count($rows) > 6) {
      $html .= '<div class="td-muted small py-1">'
        . h(str_replace('%d', (string)(count($rows) - 6), t('specs_usage_more'))) . '</div>';
    }
    return $html;
  };
  ob_start(); ?>
  <div class="expand-detail-inner">
    <dl class="expand-meta">
      <div><dt><?= t('specs_brand') ?></dt><dd><?= h(trim((string)($sp->brand ?? '')) !== '' ? $sp->brand : '—') ?></dd></div>
      <div><dt><?= t('specs_type') ?></dt><dd><?= h(trim((string)($sp->type ?? '')) !== '' ? $sp->type : '—') ?></dd></div>
      <?php if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierBadgeHtml')): ?>
        <div><dt><?= t('specs_tier') ?></dt><dd><?= DeviceSpec::tierBadgeHtml($sp) ?></dd></div>
      <?php endif; ?>
      <div><dt><?= t('expand_last_update') ?></dt>
           <dd dir="ltr" class="text-end"><?= $updated !== '' ? h(substr($updated, 0, 16)) : '—' ?></dd></div>
    </dl>
    <div class="expand-section-title"><?= t('specs_section_title') ?></div>
    <dl class="expand-meta">
      <?php foreach ($specColumns as $col): ?>
        <div><dt><?= t('specs_' . $col) ?></dt>
             <dd><?= h(trim((string)($sp->$col ?? '')) !== '' ? $sp->$col : '—') ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <div class="expand-section-title"><?= t('specs_usage') ?></div>
    <div class="small mb-1">
      <?= t('specs_usage_total') ?> <strong><?= $labDevices + $assetsCount + $roomDevices + $placeDevices ?></strong>
      · <?= t('specs_usage_labs_short') ?> <strong><?= $labDevices ?></strong>
      · <?= t('specs_usage_custody_short') ?> <strong><?= $assetsCount ?></strong>
      · <?= t('specs_usage_classrooms_short') ?> <strong><?= $roomDevices ?></strong>
      · <?= t('specs_usage_places_short') ?> <strong><?= $placeDevices ?></strong>
    </div>
    <?php if ($labs): ?>
      <div class="fw-bold small mt-2"><?= t('specs_usage_labs_title') ?></div>
      <?= $placeLines($labs, 'labs/show') ?>
    <?php endif; ?>
    <?php if ($rooms): ?>
      <div class="fw-bold small mt-2"><?= t('specs_usage_classrooms_title') ?></div>
      <?= $placeLines($rooms, 'classrooms/show') ?>
    <?php endif; ?>
    <?php if ($places): ?>
      <div class="fw-bold small mt-2"><?= t('specs_usage_places_title') ?></div>
      <?= $placeLines($places, 'places/show') ?>
    <?php endif; ?>
    <?php if ($indiv): ?>
      <div class="fw-bold small mt-2"><?= t('specs_usage_individual') ?></div>
      <?php foreach (array_slice($indiv, 0, 6) as $a): ?>
        <div class="expand-line">
          <a class="expand-line-main text-decoration-none" dir="ltr"
             href="<?= url('assets/show', ['id' => (int)($a['id'] ?? 0)]) ?>"><?= h(($a['tag'] ?? '') !== '' ? $a['tag'] : ('#' . (int)($a['id'] ?? 0))) ?></a>
          <span class="expand-line-sub"><?= h(implode(' · ', array_filter([
              (string)($a['serial'] ?? ''), (string)($a['location'] ?? ''), (string)($a['assigned'] ?? ''),
          ], fn($v) => trim($v) !== ''))) ?></span>
        </div>
      <?php endforeach; ?>
      <?php if (count($indiv) > 6): ?>
        <div class="td-muted small py-1"><?= h(str_replace('%d', (string)(count($indiv) - 6), t('specs_usage_more'))) ?></div>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($hidden > 0): ?>
      <div class="td-muted small py-1"><?= h(t('specs_hidden_details', ['count' => $hidden])) ?></div>
    <?php elseif (!$labs && !$rooms && !$places && !$indiv): ?>
      <div class="td-muted small py-1"><?= t('specs_usage_none') ?></div>
    <?php endif; ?>
    <?php if (!empty($sp->notes)): ?>
      <div class="small td-muted mt-2">
        <span class="fw-bold"><?= t('specs_notes') ?>:</span> <?= nl2br(h($sp->notes)) ?>
      </div>
    <?php endif; ?>
    <div class="expand-actions">
      <a class="btn btn-sm btn-outline-primary" href="<?= url('assets/spec_distribution', ['id' => $spId]) ?>">
        <i class="bi bi-geo-alt ms-1"></i><?= t('dist_where') ?>
      </a>
    </div>
  </div>
  <?php return (string)ob_get_clean();
};

// رابط تصدير CSV (يحافظ على الفلاتر)
$q2 = $_GET ?? [];
unset($q2['page']);
$exportHref = url('assets/exportcsv', $q2);

$statusOptions = [
  'Active'   => t('assets_status_active'),
  'Repair'   => t('assets_status_repair'),
  'Inactive' => t('assets_status_inactive'),
  'Lost'     => t('assets_status_lost'),
];
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-pc-display text-primary ms-2"></i> <?= t('assets_index_title') ?>
      </h1>
      <?php if ($viewMode === 'catalog'): ?>
        <div class="page-sub"><?= t('specs_catalog_sub') ?> — <strong><?= count($specs) ?></strong> <?= t('specs_results') ?></div>
      <?php else: ?>
        <div class="page-sub"><?= t('assets_index_results') ?> <strong><?= $resultsCount ?></strong> <?= t('assets_index_devices') ?></div>
      <?php endif; ?>
    </div>

    <div class="page-actions no-print">
      <?php if ($viewMode === 'catalog'): ?>
        <?= function_exists('guidedTourHtml') ? guidedTourHtml('catalog') : '' ?>
      <?php endif; ?>
      <?php if ($viewMode === 'catalog' && $canViewSpec): ?>
        <a href="<?= url('assets/distribution_map') ?>" class="btn btn-outline-primary btn-soft" data-tour="catalog-map">
          <i class="bi bi-grid-3x3-gap ms-1"></i> <?= t('vmap_open_map') ?>
        </a>
      <?php endif; ?>
      <?php if ($viewMode === 'catalog' && function_exists('can') && can('reports.view')): ?>
        <a href="<?= url('reports/rasd') ?>" class="btn btn-outline-primary btn-soft">
          <i class="bi bi-clipboard2-data ms-1"></i> <?= t('nav.rasd') ?>
        </a>
      <?php endif; ?>
      <?php if ($viewMode === 'catalog' && (!function_exists('can') || can('reports.export'))): ?>
        <a href="<?= h($specPrintHref) ?>" target="_blank" rel="noopener" class="btn btn-light border btn-soft">
          <i class="bi bi-printer ms-1"></i> <?= t('specs_print') ?>
        </a>
        <?php if (!function_exists('can') || can('reports.export')): ?>
        <a href="<?= h($specExportHref) ?>" class="btn btn-success btn-soft">
          <i class="bi bi-file-earmark-excel ms-1"></i> <?= t('specs_export') ?>
        </a>
        <?php endif; ?>
      <?php endif; ?>
      <?php if ($viewMode === 'catalog' && $canCreateSpec): ?>
        <button type="button" class="btn btn-primary btn-soft" data-bs-toggle="modal" data-bs-target="#specFormModal" data-spec="{}">
          <i class="bi bi-plus-lg ms-1"></i> <?= t('specs_add') ?>
        </button>
      <?php endif; ?>
      <?php if ($viewMode !== 'catalog' && function_exists('can') && can('assets.scan')): ?>
        <a href="<?= url('assets/scan') ?>" class="btn btn-outline-primary btn-soft">
          <i class="bi bi-upc-scan ms-1"></i> <?= t('nav.device_scan') ?>
        </a>
      <?php endif; ?>
      <?php if ($viewMode !== 'catalog' && $canCreateAssets): ?>
        <a href="<?= url('assets/add') ?>" class="btn btn-primary btn-soft">
          <i class="bi bi-plus-lg ms-1"></i> <?= t('assets_add_asset') ?>
        </a>
      <?php endif; ?>

      <?php if ($viewMode !== 'catalog' && $canImportAssets): ?>
        <a href="<?= url('import/assets') ?>" class="btn btn-outline-success btn-soft">
          <i class="bi bi-file-earmark-arrow-up ms-1"></i> <?= t('assets_import_excel') ?>
        </a>
      <?php endif; ?>

      <?php if ($viewMode !== 'catalog' && $canExportAssets): ?>
      <a href="<?= h(buildAssetsUrl(['page' => 'assets/print'])) ?>" target="_blank" rel="noopener" class="btn btn-light border btn-soft">
        <i class="bi bi-printer ms-1"></i> <?= t('assets_print') ?>
      </a>

      <?php endif; ?>
      <?php if ($viewMode !== 'catalog' && $canExportAssets): ?>
        <a href="<?= h($exportHref) ?>" class="btn btn-success btn-soft">
          <i class="bi bi-file-earmark-excel ms-1"></i> <?= t('assets_export_excel') ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('asset_message'); flash('asset_msg'); flash('access_denied'); } ?>

  <?= localQrWarningHtml(absoluteUrl('assets/show', ['id' => 0])) ?>


  <!-- تبويبات: قائمة الأجهزة | أنواع الأجهزة ومواصفاتها -->
  <ul class="nav nav-pills gap-2 mb-2 no-print flex-wrap">
    <li class="nav-item">
      <a class="nav-link <?= $viewMode === 'list' ? 'active' : '' ?>"
         href="<?= h(buildAssetsUrl(['view' => null, 'cq' => null, 'q' => $sharedQ !== '' ? $sharedQ : null, 'cram' => null, 'cos' => null, 'ccpu' => null, 'cgpu' => null, 'cstorage' => null, 'ccampus' => null, 'cusage' => null, 'ctier' => null, 'csort' => null, 'calert' => null])) ?>">
        <i class="bi bi-pc-display ms-1"></i> <?= t('specs_tab_assets') ?>
        <span class="badge rounded-pill <?= $viewMode === 'list' ? 'bg-light text-dark' : 'bg-secondary' ?>"><?= (int)$assetsTotal ?></span>
      </a>
    </li>
    <?php if ($canViewSpec): ?>
    <li class="nav-item">
      <a class="nav-link <?= $viewMode === 'catalog' ? 'active' : '' ?>"
         href="<?= h(buildAssetsUrl(['view' => 'catalog', 'q' => null, 'cq' => $sharedQ !== '' ? $sharedQ : null, 'status' => null, 'type' => null, 'location_id' => null, 'warranty' => null, 'include_children' => null])) ?>">
        <i class="bi bi-collection ms-1"></i> <?= t('specs_tab_catalog') ?>
        <span class="badge rounded-pill <?= $viewMode === 'catalog' ? 'bg-light text-dark' : 'bg-secondary' ?>"><?= (int)$specsMatch ?></span>
      </a>
    </li>
    <?php endif; ?>
  </ul>
  <div class="td-muted small mb-3 no-print">
    <i class="bi bi-info-circle ms-1"></i><?= t('assets_unified_hint') ?>
    <?php if ($sharedQ !== ''): ?>
      <span class="d-block d-md-inline"> <?= t('assets_unified_search_hint') ?></span>
    <?php endif; ?>
  </div>

  <?php if ($viewMode === 'catalog'): ?>
  <!-- شرح مبسط: وش يعني نوع جهاز؟ (قابل للإخفاء، يُحفظ الاختيار بالمتصفح) -->
  <div class="cardx mb-3 no-print" id="catalogExplainBox" style="border-inline-start:4px solid var(--bs-primary,#0d6efd)">
    <div class="cardx-body">
      <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
        <div>
          <strong><i class="bi bi-lightbulb ms-1 text-primary"></i> <?= t('specs_explain_title') ?></strong>
          <div class="td-muted small mt-1"><?= t('specs_explain_intro') ?></div>
          <div class="small mt-1"><span class="fw-bold"><?= t('specs_explain_example_label') ?></span> <span dir="ltr" class="fw-bold"><?= t('specs_explain_example') ?></span></div>
        </div>
        <button type="button" class="btn btn-light border btn-sm btn-soft" id="catalogExplainDismiss">
          <i class="bi bi-check-lg ms-1"></i> <?= t('specs_explain_dismiss') ?>
        </button>
      </div>
      <div class="row g-3 mt-1">
        <div class="col-12 col-md-4">
          <div class="fw-bold small"><i class="bi bi-pencil-square ms-1 text-primary"></i> 1. <?= t('specs_explain_step1_title') ?></div>
          <div class="td-muted small"><?= t('specs_explain_step1') ?></div>
        </div>
        <div class="col-12 col-md-4">
          <div class="fw-bold small"><i class="bi bi-link-45deg ms-1 text-primary"></i> 2. <?= t('specs_explain_step2_title') ?></div>
          <div class="td-muted small"><?= t('specs_explain_step2') ?></div>
        </div>
        <div class="col-12 col-md-4">
          <div class="fw-bold small"><i class="bi bi-arrow-repeat ms-1 text-primary"></i> 3. <?= t('specs_explain_step3_title') ?></div>
          <div class="td-muted small"><?= t('specs_explain_step3') ?></div>
        </div>
      </div>
    </div>
  </div>
  <div class="mb-3 no-print d-none" id="catalogExplainShowWrap">
    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" id="catalogExplainShow">
      <i class="bi bi-lightbulb ms-1"></i> <?= t('specs_explain_show') ?>
    </button>
  </div>
  <script>
  (function () {
    var box = document.getElementById('catalogExplainBox');
    var showWrap = document.getElementById('catalogExplainShowWrap');
    if (!box || !showWrap) return;
    var key = 'uj_catalog_explain_hidden';
    function apply(hidden) {
      box.classList.toggle('d-none', hidden);
      showWrap.classList.toggle('d-none', !hidden);
    }
    var hidden = false;
    try { hidden = localStorage.getItem(key) === '1'; } catch (e) {}
    apply(hidden);
    document.getElementById('catalogExplainDismiss').addEventListener('click', function () {
      try { localStorage.setItem(key, '1'); } catch (e) {}
      apply(true);
    });
    document.getElementById('catalogExplainShow').addEventListener('click', function () {
      try { localStorage.removeItem(key); } catch (e) {}
      apply(false);
    });
  })();

  document.addEventListener('show.bs.modal', function (ev) {
    if (!ev.target || ev.target.id !== 'specUsageModal') return;
    var btn = ev.relatedTarget;
    var data = {};
    try { data = JSON.parse((btn && btn.getAttribute('data-usage')) || '{}'); } catch (e) { data = {}; }
    var whereLink = document.getElementById('specUsageWhereLink');
    if (whereLink) whereLink.href = <?= json_encode(url('assets/spec_distribution', ['id' => ''])) ?> + (data.id || 0);
    document.getElementById('specUsageTitle').textContent =
      <?= json_encode(t('specs_usage_details'), JSON_UNESCAPED_UNICODE) ?> + (data.name ? ' — ' + data.name : '');
    var deviceWord = <?= json_encode(t('specs_usage_device_word'), JSON_UNESCAPED_UNICODE) ?>;
    function section(boxId, title, rows, renderRow) {
      var box = document.getElementById(boxId);
      box.textContent = '';
      if (!rows || !rows.length) return;
      var h = document.createElement('div');
      h.className = 'fw-bold mb-1';
      h.textContent = title;
      box.appendChild(h);
      rows.slice(0, 50).forEach(function (row) { box.appendChild(renderRow(row)); });
      if (rows.length > 50) {
        var more = document.createElement('div');
        more.className = 'td-muted small py-1';
        more.textContent = <?= json_encode(t('specs_usage_more'), JSON_UNESCAPED_UNICODE) ?>.replace('%d', rows.length - 50);
        box.appendChild(more);
      }
    }
    function line(main, side, href) {
      var el = document.createElement('div');
      el.className = 'd-flex justify-content-between align-items-center gap-2 border-bottom py-2';
      var left = href ? document.createElement('a') : document.createElement('span');
      if (href) { left.href = href; left.className = 'text-decoration-none fw-bold'; }
      left.textContent = main;
      var right = document.createElement('span');
      right.className = 'td-muted small text-nowrap';
      right.textContent = side || '';
      el.appendChild(left); el.appendChild(right);
      return el;
    }
    section('specUsageAssets', <?= json_encode(t('specs_usage_individual'), JSON_UNESCAPED_UNICODE) ?>,
      data.assets || [], function (a) {
        var main = (a.tag || ('#' + a.id)) + (a.serial ? ' · \u2066' + a.serial + '\u2069' : '');
        var side = [a.location, a.assigned, a.duplicate ? <?= json_encode(t('vmap_asset_duplicate_badge'), JSON_UNESCAPED_UNICODE) ?> : ''].filter(Boolean).join(' · ');
        return line(main, side, <?= json_encode(url('assets/show', ['id' => ''])) ?> + a.id);
      });
    section('specUsageLabs', <?= json_encode(t('specs_usage_labs_title'), JSON_UNESCAPED_UNICODE) ?>,
      data.labs || [], function (row) {
        return line((row.campus ? row.campus + ' — ' : '') + row.name,
          row.count + ' ' + deviceWord,
          row.id ? <?= json_encode(url('labs/show', ['id' => ''])) ?> + row.id : null);
      });
    section('specUsageRooms', <?= json_encode(t('specs_usage_classrooms_title'), JSON_UNESCAPED_UNICODE) ?>,
      data.rooms || [], function (row) {
        return line((row.campus ? row.campus + ' — ' : '') + row.name,
          row.count + ' ' + deviceWord,
          row.id ? <?= json_encode(url('classrooms/show', ['id' => ''])) ?> + row.id : null);
      });
    if ((data.hidden || 0) > 0) {
      var hiddenBox = document.getElementById('specUsageRooms');
      var hiddenLine = document.createElement('div');
      hiddenLine.className = 'td-muted small py-2';
      hiddenLine.textContent = <?= json_encode(t('specs_hidden_details'), JSON_UNESCAPED_UNICODE) ?>.replace('{count}', data.hidden);
      hiddenBox.appendChild(hiddenLine);
    }
    if (!(data.assets || []).length && !(data.labs || []).length && !(data.rooms || []).length && !(data.hidden > 0)) {
      var empty = document.getElementById('specUsageAssets');
      empty.className = 'td-muted text-center py-3';
      empty.textContent = <?= json_encode(t('specs_usage_none'), JSON_UNESCAPED_UNICODE) ?>;
    }
  });
</script>
  <!-- ===== أنواع الأجهزة ومواصفاتها ===== -->
  <div class="cardx mb-3 no-print" data-tour="catalog-filters">
    <div class="cardx-body">
      <?php
        // الفلاتر المتقدمة مطوية افتراضياً وتُفتح تلقائياً إن كان أيٌّ منها نشطاً
        $advancedActive = 0;
        foreach (['ram', 'os', 'cpu', 'gpu', 'storage'] as $advKey) {
          if (trim((string)($catalogFilters[$advKey] ?? '')) !== '') $advancedActive++;
        }
        if ((($catalogFilters['sort'] ?? 'name') !== 'name')) $advancedActive++;
      ?>
      <form method="get" action="<?= url('assets/index') ?>" class="d-flex flex-wrap gap-2">

        <input type="hidden" name="view" value="catalog">
        <input type="text" class="form-control input-soft" style="flex:1;min-width:200px" name="cq" data-tour="catalog-search"
               value="<?= h($catalogQ) ?>" placeholder="<?= t('assets_unified_search_placeholder') ?>">
        <select class="form-select select-soft" style="width:auto;min-width:160px" name="ccampus">
          <option value=""><?= t('specs_filter_campus') ?></option>
          <?php foreach (($specOptions['campus'] ?? []) as $opt): ?>
            <option value="<?= h($opt) ?>" <?= ($catalogFilters['campus'] ?? '') === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="form-select select-soft" style="width:auto;min-width:140px" name="ctier">
          <option value=""><?= t('specs_filter_tier') ?></option>
          <?php foreach (['modern', 'mid', 'old', 'unknown'] as $tierOpt): ?>
            <option value="<?= $tierOpt ?>" <?= ($catalogFilters['tier'] ?? '') === $tierOpt ? 'selected' : '' ?>><?= t('specs_tier_' . $tierOpt) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="form-select select-soft" style="width:auto;min-width:150px" name="cusage">
          <option value=""><?= t('specs_filter_usage') ?></option>
          <option value="labs" <?= ($catalogFilters['usage'] ?? '') === 'labs' ? 'selected' : '' ?>><?= t('specs_usage_labs_only') ?></option>
          <option value="assets" <?= ($catalogFilters['usage'] ?? '') === 'assets' ? 'selected' : '' ?>><?= t('specs_usage_assets_only') ?></option>
          <option value="classrooms" <?= ($catalogFilters['usage'] ?? '') === 'classrooms' ? 'selected' : '' ?>><?= t('specs_usage_classrooms_only') ?></option>
          <option value="unused" <?= ($catalogFilters['usage'] ?? '') === 'unused' ? 'selected' : '' ?>><?= t('specs_usage_unused') ?></option>
        </select>
        <button class="btn btn-outline-secondary btn-soft" type="button"
                data-bs-toggle="collapse" data-bs-target="#catalogAdvancedFilters"
                aria-expanded="<?= $advancedActive > 0 ? 'true' : 'false' ?>"
                aria-controls="catalogAdvancedFilters">
          <i class="bi bi-sliders ms-1"></i> <?= t('specs_advanced_filters') ?>
          <?php if ($advancedActive > 0): ?>
            <span class="badge rounded-pill bg-primary"><?= $advancedActive ?></span>
          <?php endif; ?>
        </button>
        <button class="btn btn-primary btn-soft" type="submit">
          <i class="bi bi-search ms-1"></i> <?= t('assets_apply') ?>
        </button>
        <a class="btn btn-light border btn-soft" href="<?= url('assets/index', ['view' => 'catalog']) ?>">
          <i class="bi bi-x-circle ms-1"></i> <?= t('assets_clear') ?>
        </a>
        <div class="collapse w-100 <?= $advancedActive > 0 ? 'show' : '' ?>" id="catalogAdvancedFilters">
          <div class="d-flex flex-wrap gap-2 pt-1">
            <select class="form-select select-soft" style="width:auto;min-width:120px" name="cram">
              <option value=""><?= t('specs_filter_ram') ?></option>
              <?php foreach (($specOptions['ram'] ?? []) as $opt): ?>
                <option value="<?= h($opt) ?>" <?= ($catalogFilters['ram'] ?? '') === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
              <?php endforeach; ?>
            </select>
            <select class="form-select select-soft" style="width:auto;min-width:150px" name="cos">
              <option value=""><?= t('specs_filter_os') ?></option>
              <?php foreach (($specOptions['os'] ?? []) as $opt): ?>
                <option value="<?= h($opt) ?>" <?= ($catalogFilters['os'] ?? '') === $opt ? 'selected' : '' ?>><?= h($opt) ?></option>
              <?php endforeach; ?>
            </select>
            <input type="text" class="form-control input-soft" style="width:auto;min-width:140px" name="ccpu"
                   value="<?= h($catalogFilters['cpu'] ?? '') ?>" placeholder="<?= t('specs_filter_cpu') ?>">
            <input type="text" class="form-control input-soft" style="width:auto;min-width:140px" name="cgpu"
                   value="<?= h($catalogFilters['gpu'] ?? '') ?>" placeholder="<?= t('specs_filter_gpu') ?>">
            <select class="form-select select-soft" style="width:auto;min-width:140px" name="cstorage">
              <option value=""><?= t('specs_filter_storage') ?></option>
              <?php foreach (['ssd' => 'SSD', 'hdd' => 'HDD', 'nvme' => 'NVMe'] as $stOpt => $stLabel): ?>
                <option value="<?= $stOpt ?>" <?= ($catalogFilters['storage'] ?? '') === $stOpt ? 'selected' : '' ?>><?= $stLabel ?></option>
              <?php endforeach; ?>
            </select>
            <select class="form-select select-soft" style="width:auto;min-width:150px" name="csort" title="<?= t('specs_filter_sort') ?>">
              <?php foreach (['name', 'tier', 'usage', 'ram'] as $sortOpt): ?>
                <option value="<?= $sortOpt ?>" <?= (($catalogFilters['sort'] ?? 'name') === $sortOpt) ? 'selected' : '' ?>><?= t('specs_sort_' . $sortOpt) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>
      </form>
      <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
        <span class="td-muted small fw-bold"><i class="bi bi-bookmark ms-1"></i><?= t('specs_preset_title') ?>:</span>
        <?php foreach ($catalogPresets as $preset): ?>
          <?php $presetHref = url('assets/index', array_merge(['view' => 'catalog'], (array)($preset['params'] ?? []))); ?>
          <span class="d-inline-flex align-items-center gap-1">
            <a href="<?= h($presetHref) ?>" class="badgex muted text-decoration-none"
               title="<?= t('specs_preset_apply_hint') ?>"><?= h($preset['name']) ?></a>
            <form method="post" action="<?= url('assets/spec_preset') ?>" class="d-inline"
                  onsubmit="return confirm(<?= h(json_encode(t('specs_preset_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="preset_action" value="delete">
              <input type="hidden" name="preset_name" value="<?= h($preset['name']) ?>">
              <?php foreach ($specPrintParams as $pk => $pv): ?>
                <input type="hidden" name="<?= h($pk) ?>" value="<?= h($pv) ?>">
              <?php endforeach; ?>
              <button type="submit" class="btn btn-link btn-sm p-0 text-danger" title="<?= t('specs_preset_delete') ?>">
                <i class="bi bi-x-circle"></i>
              </button>
            </form>
          </span>
        <?php endforeach; ?>
        <form method="post" action="<?= url('assets/spec_preset') ?>" class="d-inline-flex gap-1">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="preset_action" value="save">
          <?php foreach ($specPrintParams as $pk => $pv): ?>
            <input type="hidden" name="<?= h($pk) ?>" value="<?= h($pv) ?>">
          <?php endforeach; ?>
          <input type="text" class="form-control input-soft form-control-sm" style="width:auto;min-width:150px"
                 name="preset_name" maxlength="60" placeholder="<?= t('specs_preset_name_placeholder') ?>">
          <button type="submit" class="btn btn-outline-secondary btn-sm btn-soft">
            <i class="bi bi-bookmark-plus ms-1"></i><?= t('specs_preset_save') ?>
          </button>
        </form>
      </div>
    </div>
  </div>

  <?php $tierSummary = is_array($data['tier_summary'] ?? null) ? $data['tier_summary'] : []; ?>
  <?php if (!empty($tierSummary)): ?>
  <div class="d-flex flex-wrap align-items-center gap-2 mb-3 no-print">
    <span class="td-muted small fw-bold"><i class="bi bi-speedometer2 ms-1"></i><?= t('specs_tier_distribution') ?>:</span>
    <?php
      $tierChipMeta = ['modern' => 'ok', 'mid' => 'warn', 'old' => 'danger', 'unknown' => 'muted'];
      $tierBaseParams = $specPrintParams;
      unset($tierBaseParams['ctier']);
    ?>
    <?php foreach ($tierChipMeta as $tierKey => $tierCls): ?>
      <?php
        $isActiveTier = (($catalogFilters['tier'] ?? '') === $tierKey);
        $chipParams = $tierBaseParams;
        if (!$isActiveTier) $chipParams['ctier'] = $tierKey;
        $chipHref = url('assets/index', array_merge(['view' => 'catalog'], $chipParams));
      ?>
      <a href="<?= h($chipHref) ?>" class="badgex <?= $tierCls ?> text-decoration-none"
         <?= $isActiveTier ? 'style="outline:2px solid currentColor;outline-offset:1px"' : '' ?>
         title="<?= t('specs_tier_filter_hint') ?>">
        <?= t('specs_tier_' . $tierKey) ?>:
        <?= (int)($tierSummary[$tierKey]['cards'] ?? 0) ?> <?= t('specs_results') ?>
        · <?= (int)($tierSummary[$tierKey]['devices'] ?? 0) ?> <?= t('specs_usage_devices') ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php
    $similarGroups = is_array($data['similar_groups'] ?? null) ? $data['similar_groups'] : [];
    $similarCardsCount = 0;
    foreach ($similarGroups as $g) $similarCardsCount += count($g['cards'] ?? []);
    $mergeFields = ['name', 'brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'notes'];
  ?>
  <?php if ($canEditSpec && !empty($similarGroups)): ?>
  <!-- تنبيه بطاقات متشابهة + مراجعة ودمج -->
  <div class="alert alert-warning no-print" role="alert">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <i class="bi bi-files ms-1"></i> <strong><?= t('specs_merge_title') ?></strong>
        <div class="small"><?= t('specs_merge_banner', ['groups' => count($similarGroups), 'cards' => $similarCardsCount]) ?></div>
      </div>
      <button class="btn btn-warning btn-soft" type="button" data-bs-toggle="collapse" data-bs-target="#similarSpecsBox" aria-expanded="false">
        <i class="bi bi-intersect ms-1"></i> <?= t('specs_merge_review') ?>
      </button>
    </div>
    <div class="collapse mt-3" id="similarSpecsBox">
      <?php foreach ($similarGroups as $gi => $group): ?>
        <?php $gCards = $group['cards'] ?? []; if (count($gCards) < 2) continue; ?>
        <form method="post" action="<?= url('assets/spec_merge') ?>" class="cardx mb-3"
              onsubmit="return confirmSpecMerge(this);">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <?php foreach ($gCards as $gc): ?>
            <input type="hidden" name="merge_ids[]" value="<?= (int)($gc->id ?? 0) ?>">
          <?php endforeach; ?>
          <div class="cardx-body">
            <div class="mb-2">
              <?php foreach (($group['reasons'] ?? []) as $reason): ?>
                <span class="badgex warn"><i class="bi bi-exclamation-triangle"></i> <?= t('specs_merge_reason_' . $reason) ?></span>
              <?php endforeach; ?>
            </div>
            <div class="alert alert-danger py-2 small mb-2">
              <i class="bi bi-exclamation-octagon ms-1"></i>
              <?= t('specs_merge_warning', ['names' => implode('، ', array_map(fn($c) => h((string)($c->name ?? ('#' . (int)($c->id ?? 0)))), $gCards))]) ?>
            </div>
            <div class="table-responsive">
              <table class="table table-sm tablex mb-2 align-middle">
                <thead>
                  <tr>
                    <th style="min-width:130px"><?= t('specs_merge_field') ?></th>
                    <?php foreach ($gCards as $gc): ?>
                      <th style="min-width:180px">
                        <label class="d-flex align-items-center gap-2 mb-0" style="cursor:pointer">
                          <input type="radio" class="form-check-input mt-0" name="keeper_id" value="<?= (int)($gc->id ?? 0) ?>"
                                 data-card-name="<?= h((string)($gc->name ?? ('#' . (int)($gc->id ?? 0)))) ?>"
                                 <?= (int)($gc->id ?? 0) === (int)($group['keeper_id'] ?? 0) ? 'checked' : '' ?>>
                          <span><?= t('specs_merge_keeper') ?><?= (int)($gc->id ?? 0) === (int)($group['keeper_id'] ?? 0) ? ' <span class="badgex ok">' . t('specs_merge_suggested') . '</span>' : '' ?></span>
                        </label>
                      </th>
                    <?php endforeach; ?>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($mergeFields as $mf): ?>
                    <?php
                      $vals = array_map(fn($c) => trim((string)($c->$mf ?? '')), $gCards);
                      $differs = count(array_unique(array_map(fn($v) => mb_strtolower($v), $vals))) > 1;
                    ?>
                    <tr>
                      <th class="td-muted small"><?= t('specs_' . $mf) ?></th>
                      <?php foreach ($vals as $v): ?>
                        <td class="<?= $differs ? 'table-warning' : '' ?>"><?= h($v !== '' ? $v : '—') ?></td>
                      <?php endforeach; ?>
                    </tr>
                  <?php endforeach; ?>
                  <tr>
                    <th class="td-muted small"><?= t('specs_usage') ?></th>
                    <?php foreach ($gCards as $gc): ?>
                      <td class="small">
                        <span class="badgex muted" title="<?= t('specs_usage_assets_hint') ?>"><i class="bi bi-pc-display"></i> <?= (int)($gc->assets_count ?? 0) ?> <?= t('specs_usage_assets') ?></span>
                        <span class="badgex muted" title="<?= t('specs_usage_groups_hint') ?>"><i class="bi bi-diagram-3"></i> <?= (int)($gc->groups_count ?? 0) ?> <?= t('specs_usage_groups') ?></span>
                        <span class="badgex muted" title="<?= t('specs_usage_devices_hint') ?>"><i class="bi bi-hdd-stack"></i> <?= (int)($gc->devices_count ?? 0) ?> <?= t('specs_usage_devices') ?></span>
                        <span class="badgex muted"><i class="bi bi-door-open"></i> <?= (int)($gc->classroom_devices ?? 0) ?> <?= t('specs_usage_classrooms_short') ?></span>
                        <span class="badgex muted"><i class="bi bi-box-seam"></i> <?= (int)($gc->place_devices ?? 0) ?> <?= t('specs_usage_places_short') ?></span>
                        <span class="badgex ok"><strong><?= t('specs_usage_total') ?>: <?= (int)($gc->devices_count ?? 0) + (int)($gc->assets_count ?? 0) + (int)($gc->classroom_devices ?? 0) + (int)($gc->place_devices ?? 0) ?> <?= t('specs_usage_device_word') ?></strong></span>
                      </td>
                    <?php endforeach; ?>
                  </tr>
                </tbody>
              </table>
            </div>
            <button type="submit" class="btn btn-primary btn-soft">
              <i class="bi bi-intersect ms-1"></i> <?= t('specs_merge_button') ?>
            </button>
          </div>
        </form>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($canEditSpec): ?>
  <!-- شريط الدمج اليدوي: يظهر عند تحديد بطاقتين أو أكثر -->
  <form method="post" action="<?= url('assets/spec_merge') ?>" id="manualMergeForm" class="cardx mb-3 no-print d-none"
        onsubmit="return confirmSpecMerge(this);">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <div class="cardx-body d-flex flex-wrap align-items-center gap-2">
      <strong><i class="bi bi-intersect ms-1"></i> <?= t('specs_merge_manual') ?></strong>
      <span class="td-muted small" id="manualMergeCount"></span>
      <label class="td-muted small mb-0" for="manualMergeKeeper"><?= t('specs_merge_keeper') ?></label>
      <select class="form-select select-soft" style="width:auto;min-width:200px" name="keeper_id" id="manualMergeKeeper" required></select>
      <span id="manualMergeIds"></span>
      <button type="submit" class="btn btn-primary btn-soft">
        <i class="bi bi-intersect ms-1"></i> <?= t('specs_merge_button') ?>
      </button>
      <span class="td-muted small"><?= t('specs_merge_manual_hint') ?></span>
    </div>
  </form>
  <?php endif; ?>

  <?php if (!$specsAvailable): ?>
    <div class="alert alert-warning"><?= t('specs_unavailable') ?></div>
  <?php elseif (empty($specs)): ?>
    <div class="cardx"><div class="cardx-body text-center py-5 td-muted">
      <i class="bi bi-collection fs-1 d-block mb-2 opacity-50"></i>
      <?= t('specs_empty') ?>
    </div></div>
  <?php else: ?>
  <!-- جدول الكتالوج (شاشات متوسطة وفوق) -->
  <style>
    .catalog-table-wrap { max-height: 72vh; overflow: auto; }
    .catalog-scroll-top { overflow-x: auto; overflow-y: hidden; height: 16px; }
    .catalog-scroll-top > div { height: 1px; }
    .catalog-table-wrap thead th {
      position: sticky; top: 0; z-index: 3;
      background: var(--card, #fff);
    }
    .catalog-table-wrap th:first-child,
    .catalog-table-wrap td:first-child {
      position: sticky; inset-inline-start: 0; z-index: 2;
      background: var(--card, #fff);
      box-shadow: 1px 0 0 var(--border, #e5e7eb);
      min-width: 190px;
    }
    .catalog-table-wrap thead th:first-child { z-index: 4; }
  </style>
  <div class="cardx d-none d-md-block">
    <div class="cardx-body p-0">
      <div class="catalog-scroll-top" id="catalogScrollTop" aria-hidden="true"><div></div></div>
      <div class="table-responsive catalog-table-wrap" id="catalogTableWrap">
        <table class="table table-hover tablex mb-0" id="catalogTable">
          <thead>
            <tr>
              <th><?= t('specs_name') ?></th>
              <?php foreach ($specColumns as $col): ?>
                <th><?= t('specs_' . $col) ?></th>
              <?php endforeach; ?>
              <th class="spec-usage-heading"><?= t('specs_usage') ?></th>
              <th class="text-center no-print"><?= t('specs_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($specs as $sp): ?>
              <?php
                $spId = (int)($sp->id ?? 0);
                $spJson = h(json_encode([
                  'id' => $spId, 'name' => (string)($sp->name ?? ''), 'brand' => (string)($sp->brand ?? ''),
                  'type' => (string)($sp->type ?? ''), 'cpu' => (string)($sp->cpu ?? ''), 'gpu' => (string)($sp->gpu ?? ''),
                  'ram' => (string)($sp->ram ?? ''), 'storage' => (string)($sp->storage ?? ''), 'psu' => (string)($sp->psu ?? ''),
                  'os' => (string)($sp->os ?? ''), 'network' => (string)($sp->network ?? ''), 'notes' => (string)($sp->notes ?? ''),
                ], JSON_UNESCAPED_UNICODE));
              ?>
              <tr>
                <td class="fw-bold">
                  <?php if ($canEditSpec): ?>
                    <input type="checkbox" class="form-check-input spec-merge-check ms-1" value="<?= $spId ?>"
                           data-name="<?= h(($sp->name ?? '') !== '' ? $sp->name : ('#' . $spId)) ?>"
                           title="<?= t('specs_merge_select') ?>" aria-label="<?= t('specs_merge_select') ?>">
                  <?php endif; ?>
                  <button type="button" class="btn btn-link p-0 text-decoration-none fw-bold text-start"
                          data-bs-toggle="modal" data-bs-target="#specUsageModal"
                          data-usage="<?= $specPayloadAttr($sp) ?>"
                          title="<?= t('specs_open_type_details') ?>"><?= h(($sp->name ?? '') !== '' ? $sp->name : '—') ?></button>
                  <?php if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierBadgeHtml')): ?>
                    <div class="mt-1"><?= DeviceSpec::tierBadgeHtml($sp) ?></div>
                  <?php endif; ?>
                  <?php if (!empty($sp->notes)): ?><div class="td-muted small fw-normal"><?= h($sp->notes) ?></div><?php endif; ?>
                </td>
                <?php foreach ($specColumns as $col): ?>
                  <td class="text-nowrap"><?= h((($sp->$col ?? '') !== '' && ($sp->$col ?? null) !== null) ? $sp->$col : '—') ?></td>
                <?php endforeach; ?>
                <td class="spec-usage-cell"><?= $specUsageHtml($sp) ?></td>
                <td class="text-center text-nowrap no-print">
                  <div class="d-inline-flex gap-1 align-items-center">
                    <?= $expandToggleHtml('spec-detail-t-' . $spId) ?>
                    <a class="btn btn-outline-primary btn-sm btn-soft text-nowrap" title="<?= t('dist_where_title') ?>"
                         href="<?= url('assets/spec_distribution', ['id' => $spId]) ?>">
                        <i class="bi bi-geo-alt ms-1"></i><?= t('dist_where') ?>
                      </a>
                    <?php if ($canCreateAssets): ?>
                      <a class="icon-btn text-success" title="<?= t('specs_add_asset_from_type') ?>"
                         href="<?= url('assets/add', ['spec_id' => $spId]) ?>">
                        <i class="bi bi-plus-circle"></i>
                      </a>
                    <?php endif; ?>
                    <?php if ($canEditSpec): ?>
                      <button type="button" class="icon-btn text-primary" title="<?= t('specs_edit') ?>"
                              data-bs-toggle="modal" data-bs-target="#specFormModal" data-spec="<?= $spJson ?>">
                        <i class="bi bi-pencil"></i>
                      </button>
                    <?php endif; ?>
                    <?php if ($canDeleteSpec): ?>
                      <form method="post" action="<?= url('assets/spec_delete') ?>" class="d-inline"
                            onsubmit="return confirm(<?= h(json_encode(t('specs_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
                        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                        <input type="hidden" name="id" value="<?= $spId ?>">
                        <button type="submit" class="icon-btn text-danger" title="<?= t('specs_delete') ?>">
                          <i class="bi bi-trash"></i>
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <tr class="expand-detail no-print" id="spec-detail-t-<?= $spId ?>" hidden>
                <td colspan="10" class="expand-detail-cell"><?= $specDetailHtml($sp) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- أنواع الأجهزة (جوال) -->
  <div class="row g-3 d-md-none">
    <?php foreach ($specs as $sp): ?>
      <?php
        $spId = (int)($sp->id ?? 0);
        $spJson = h(json_encode([
          'id' => $spId, 'name' => (string)($sp->name ?? ''), 'brand' => (string)($sp->brand ?? ''),
          'type' => (string)($sp->type ?? ''), 'cpu' => (string)($sp->cpu ?? ''), 'gpu' => (string)($sp->gpu ?? ''),
          'ram' => (string)($sp->ram ?? ''), 'storage' => (string)($sp->storage ?? ''), 'psu' => (string)($sp->psu ?? ''),
          'os' => (string)($sp->os ?? ''), 'network' => (string)($sp->network ?? ''), 'notes' => (string)($sp->notes ?? ''),
        ], JSON_UNESCAPED_UNICODE));
      ?>
      <div class="col-12">
        <div class="cardx"><div class="cardx-body">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <div>
              <div class="fw-bold">
                <?php if ($canEditSpec): ?>
                  <input type="checkbox" class="form-check-input spec-merge-check ms-1" value="<?= $spId ?>"
                         data-name="<?= h(($sp->name ?? '') !== '' ? $sp->name : ('#' . $spId)) ?>"
                         title="<?= t('specs_merge_select') ?>" aria-label="<?= t('specs_merge_select') ?>">
                <?php endif; ?>
                <button type="button" class="btn btn-link p-0 text-decoration-none fw-bold text-start"
                        data-bs-toggle="modal" data-bs-target="#specUsageModal"
                        data-usage="<?= $specPayloadAttr($sp) ?>"
                        title="<?= t('specs_open_type_details') ?>"><?= h(($sp->name ?? '') !== '' ? $sp->name : '—') ?></button>
              </div>
              <?php if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierBadgeHtml')): ?>
                <div class="mt-1"><?= DeviceSpec::tierBadgeHtml($sp) ?></div>
              <?php endif; ?>
            </div>
            <div class="d-inline-flex gap-1 no-print">
              <?php if ($canCreateAssets): ?>
                <a class="icon-btn text-success" title="<?= t('specs_add_asset_from_type') ?>"
                   href="<?= url('assets/add', ['spec_id' => $spId]) ?>">
                  <i class="bi bi-plus-circle"></i>
                </a>
              <?php endif; ?>
              <?php if ($canEditSpec): ?>
                <button type="button" class="icon-btn text-primary" title="<?= t('specs_edit') ?>"
                        data-bs-toggle="modal" data-bs-target="#specFormModal" data-spec="<?= $spJson ?>">
                  <i class="bi bi-pencil"></i>
                </button>
              <?php endif; ?>
              <?php if ($canDeleteSpec): ?>
                <form method="post" action="<?= url('assets/spec_delete') ?>" class="d-inline"
                      onsubmit="return confirm(<?= h(json_encode(t('specs_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <input type="hidden" name="id" value="<?= $spId ?>">
                  <button type="submit" class="icon-btn text-danger" title="<?= t('specs_delete') ?>">
                    <i class="bi bi-trash"></i>
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>
          <div class="row g-2 mt-2 small">
            <?php foreach ($specColumns as $col): ?>
              <?php if ((($sp->$col ?? '') !== '') && (($sp->$col ?? null) !== null)): ?>
                <div class="col-6"><span class="td-muted"><?= t('specs_' . $col) ?>:</span> <strong><?= h($sp->$col) ?></strong></div>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
          <?php if (!empty($sp->notes)): ?><div class="td-muted small mt-2"><?= h($sp->notes) ?></div><?php endif; ?>
          <div class="spec-usage-mobile mt-2"><?= $specUsageHtml($sp) ?></div>
          <div class="d-flex gap-2 mt-2">
            <?= $expandToggleHtml('spec-detail-c-' . $spId) ?>
            <a class="btn btn-outline-primary btn-soft flex-grow-1" title="<?= t('dist_where_title') ?>"
               href="<?= url('assets/spec_distribution', ['id' => $spId]) ?>">
              <i class="bi bi-geo-alt ms-1"></i><?= t('dist_where') ?>
            </a>
          </div>
          <div class="expand-detail no-print mt-2" id="spec-detail-c-<?= $spId ?>" hidden>
            <?= $specDetailHtml($sp) ?>
          </div>
        </div></div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>


  <!-- مودال تفاصيل الاستخدام -->
  <div class="modal fade" id="specUsageModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title" id="specUsageTitle"><?= t('specs_usage_details') ?></h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <div id="specUsageAssets" class="mb-3"></div>
          <div id="specUsageLabs" class="mb-3"></div>
          <div id="specUsageRooms"></div>
        </div>
        <div class="modal-footer">
          <a id="specUsageWhereLink" href="#" class="btn btn-primary btn-soft">
            <i class="bi bi-geo-alt ms-1"></i><?= t('dist_where') ?>
          </a>
        </div>
      </div>
    </div>
  </div>

  <!-- مودال إضافة/تعديل نوع جهاز -->
  <div class="modal fade" id="specFormModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content">
        <form method="post" action="<?= url('assets/spec_save') ?>">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" id="specFormId" value="">
          <div class="modal-header">
            <h5 class="modal-title" id="specFormTitle"><?= t('specs_add') ?></h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
          </div>
          <div class="modal-body">
            <div class="row g-3">
              <div class="col-12 col-md-6">
                <label class="form-label"><?= t('specs_name') ?> <span class="text-danger">*</span></label>
                <input type="text" class="form-control" name="name" required>
              </div>
              <div class="col-12 col-md-3">
                <label class="form-label"><?= t('specs_brand') ?></label>
                <input type="text" class="form-control" name="brand">
              </div>
              <div class="col-12 col-md-3">
                <label class="form-label"><?= t('specs_type') ?></label>
                <input type="text" class="form-control" name="type" list="specTypeList">
                <datalist id="specTypeList">
                  <option value="Laptop"></option><option value="Desktop"></option><option value="Printer"></option>
                  <option value="Monitor"></option><option value="Server"></option><option value="Network"></option>
                  <option value="Other"></option>
                </datalist>
              </div>
              <?php foreach ($specColumns as $col): ?>
                <div class="col-12 col-md-4">
                  <label class="form-label"><?= t('specs_' . $col) ?></label>
                  <input type="text" class="form-control" name="<?= $col ?>">
                </div>
              <?php endforeach; ?>
              <div class="col-12">
                <label class="form-label"><?= t('specs_notes') ?></label>
                <textarea class="form-control" name="notes" rows="2"></textarea>
              </div>
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-light border btn-soft" data-bs-dismiss="modal"><?= t('specs_cancel') ?></button>
            <button type="submit" class="btn btn-primary btn-soft"><i class="bi bi-save ms-1"></i> <?= t('specs_save') ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>
  <script>
  (function () {
    var modal = document.getElementById('specFormModal');
    if (!modal) return;
    var fields = ['name','brand','type','cpu','gpu','ram','storage','psu','os','network','notes'];
    modal.addEventListener('show.bs.modal', function (ev) {
      var btn = ev.relatedTarget;
      var sp = {};
      try { sp = JSON.parse((btn && btn.getAttribute('data-spec')) || '{}'); } catch (e) { sp = {}; }
      document.getElementById('specFormId').value = sp.id || '';
      document.getElementById('specFormTitle').textContent =
        sp.id ? <?= json_encode(t('specs_edit'), JSON_UNESCAPED_UNICODE) ?> : <?= json_encode(t('specs_add'), JSON_UNESCAPED_UNICODE) ?>;
      fields.forEach(function (f) {
        var el = modal.querySelector('[name="' + f + '"]');
        if (el) el.value = sp[f] || '';
      });
    });
  })();
  (function () {
    var top = document.getElementById('catalogScrollTop');
    var wrap = document.getElementById('catalogTableWrap');
    var table = document.getElementById('catalogTable');
    if (!top || !wrap || !table) return;
    var spacer = top.firstElementChild;
    function syncWidth() { spacer.style.width = table.scrollWidth + 'px'; }
    var lock = false;
    top.addEventListener('scroll', function () {
      if (lock) return; lock = true; wrap.scrollLeft = top.scrollLeft; lock = false;
    });
    wrap.addEventListener('scroll', function () {
      if (lock) return; lock = true; top.scrollLeft = wrap.scrollLeft; lock = false;
    });
    syncWidth();
    window.addEventListener('resize', syncWidth);
    if (window.ResizeObserver) new ResizeObserver(syncWidth).observe(table);
  })();
  (function () {
    var form = document.getElementById('manualMergeForm');
    var keeperSel = document.getElementById('manualMergeKeeper');
    var idsBox = document.getElementById('manualMergeIds');
    var countEl = document.getElementById('manualMergeCount');
    var countTpl = <?= json_encode(t('specs_merge_selected'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    window.confirmSpecMerge = function (mergeForm) {
      var keeperName = '';
      var checked = mergeForm.querySelector('input[name="keeper_id"]:checked');
      if (checked) keeperName = checked.getAttribute('data-card-name') || '';
      if (!keeperName) {
        var sel = mergeForm.querySelector('select[name="keeper_id"]');
        if (sel && sel.selectedIndex >= 0) keeperName = sel.options[sel.selectedIndex].textContent;
      }
      var tpl = <?= json_encode(t('specs_merge_confirm'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
      return confirm(tpl.replace('{keeper}', keeperName || '—'));
    };
    if (!form) return;
    function refresh() {
      var seen = {}, selected = [];
      document.querySelectorAll('.spec-merge-check:checked').forEach(function (cb) {
        if (!seen[cb.value]) { seen[cb.value] = true; selected.push(cb); }
      });
      var prevKeeper = keeperSel.value;
      keeperSel.innerHTML = '';
      idsBox.innerHTML = '';
      selected.forEach(function (cb) {
        var opt = document.createElement('option');
        opt.value = cb.value;
        opt.textContent = cb.getAttribute('data-name') || ('#' + cb.value);
        keeperSel.appendChild(opt);
        var hidden = document.createElement('input');
        hidden.type = 'hidden'; hidden.name = 'merge_ids[]'; hidden.value = cb.value;
        idsBox.appendChild(hidden);
      });
      if (prevKeeper && seen[prevKeeper]) keeperSel.value = prevKeeper;
      countEl.textContent = countTpl.replace('{count}', selected.length);
      form.classList.toggle('d-none', selected.length < 2);
    }
    document.querySelectorAll('.spec-merge-check').forEach(function (cb) {
      cb.addEventListener('change', function () {
        document.querySelectorAll('.spec-merge-check[value="' + cb.value + '"]').forEach(function (other) {
          other.checked = cb.checked;
        });
        refresh();
      });
    });
    refresh();
  })();
  </script>
  <?php else: ?>
  <!-- فلاتر الضمان السريعة -->
  <div class="d-flex flex-wrap gap-2 mb-3 no-print">
    <a class="btn btn-sm btn-soft <?= $warranty === '' ? 'btn-primary' : 'btn-light border' ?>"
       href="<?= h(buildAssetsUrl(['warranty' => null])) ?>">
      <i class="bi bi-grid ms-1"></i> <?= t('assets_show_all') ?>
    </a>

    <a class="btn btn-sm btn-soft <?= $warranty === 'soon' ? 'btn-warning text-dark' : 'btn-light border' ?>"
       href="<?= h(buildAssetsUrl(['warranty' => 'soon'])) ?>">
      <i class="bi bi-exclamation-triangle ms-1"></i> <?= t('assets_warranty_soon') ?>
    </a>

    <a class="btn btn-sm btn-soft <?= $warranty === 'expired' ? 'btn-danger' : 'btn-light border' ?>"
       href="<?= h(buildAssetsUrl(['warranty' => 'expired'])) ?>">
      <i class="bi bi-x-circle ms-1"></i> <?= t('assets_warranty_expired_filter') ?>
    </a>
  </div>

  <!-- بطاقة البحث والفلترة -->
  <div class="cardx mb-3 no-print">
    <div class="cardx-body">
      <div class="cardx-title">
        <i class="bi bi-funnel text-primary ms-1"></i> <?= t('assets_search_filter') ?>
      </div>

      <form method="get" action="<?= url('assets/index') ?>" class="filters">

        <?php if ($warranty !== ''): ?>
          <input type="hidden" name="warranty" value="<?= h($warranty) ?>">
        <?php endif; ?>

        <input type="text" class="form-control input-soft" name="q"
               value="<?= h($q) ?>"
               placeholder="<?= t('assets_unified_search_placeholder') ?>">

        <select class="form-select select-soft" name="status">
          <option value=""><?= t('assets_all_statuses') ?></option>
          <?php foreach ($statusOptions as $val => $lbl): ?>
            <option value="<?= h($val) ?>" <?= $status === $val ? 'selected' : '' ?>>
              <?= h($lbl) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <input type="text" class="form-control input-soft" name="type"
               value="<?= h($type) ?>"
               placeholder="<?= t('assets_type_placeholder') ?>">

        <select class="form-select select-soft" name="location_id">
          <option value="0"><?= t('assets_all_locations') ?></option>
          <?php foreach ($locations as $loc):
            $lid   = (int)($loc->id ?? 0);
            $label = (string)($loc->name_ar ?? ($loc->name ?? (t('assets_location_fallback', ['id' => $lid]))));
          ?>
            <option value="<?= $lid ?>" <?= $locationId === $lid ? 'selected' : '' ?>>
              <?= h($label) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <div class="d-flex gap-2" style="grid-column: 1 / -1; justify-content: flex-start;">
          <button class="btn btn-primary btn-soft" type="submit">
            <i class="bi bi-search ms-1"></i> <?= t('assets_apply') ?>
          </button>
          <a class="btn btn-light border btn-soft" href="<?= url('assets/index') ?>">
            <i class="bi bi-x-circle ms-1"></i> <?= t('assets_clear') ?>
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- جدول الأصول -->
  <div class="cardx">
    <div class="cardx-body p-0">
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0">
          <thead>
            <tr>
              <th style="width: 55px">#</th>
              <th><?= t('assets_col_tag') ?></th>
              <th><?= t('assets_col_serial') ?></th>
              <th>MAC</th>
              <th><?= t('assets_col_type') ?></th>
              <th><?= t('assets_brand_model') ?></th>
              <th><?= t('assets_col_location') ?></th>
              <th><?= t('assets_col_warranty') ?></th>
              <th><?= t('assets_col_status') ?></th>
              <th class="text-center no-print"><?= t('assets_col_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($assets)): ?>
              <tr>
                <td colspan="10" class="text-center py-5 td-muted">
                  <i class="bi bi-pc-display fs-1 d-block mb-2 opacity-50"></i>
                  <?= t('assets_index_empty') ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($assets as $i => $a): ?>
                <?php
                  $id      = (int)($a->id ?? 0);
                  $tag     = (string)($a->asset_tag ?? '');
                  $serial  = (string)($a->serial_no ?? ($a->serial ?? ''));
                  $mac     = (string)($a->mac_address ?? '');
                  $typeV   = (string)($a->type ?? '');
                  $brand   = (string)($a->brand ?? '');
                  $model   = (string)($a->model ?? '');
                  $loc     = (string)($a->location_name ?? '');
                  $statusV = (string)($a->status ?? 'Active');

                  [$stCls, $stLbl, $stIcon] = assetStatusUi($statusV);
                  $wb = warrantyBadgeUi(getWarrantyDate($a));

                  $qrUrl = absoluteUrl('assets/show', ['id' => $id]);
                  $qrImg = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&margin=0&data=' . urlencode($qrUrl);
                  $bm    = trim($brand . ' ' . $model);

                  $canEditThisRow = $canEditAssets && (!function_exists('canAccessAssetRow') || canAccessAssetRow($a));
                ?>
                <tr>
                  <td class="td-muted small" dir="ltr"><?= $i + 1 ?></td>
                  <td class="fw-bold text-nowrap" dir="ltr"><?= h($tag !== '' ? $tag : '—') ?></td>
                  <td class="td-muted text-nowrap" dir="ltr"><?= h($serial !== '' ? $serial : '—') ?></td>
                  <td class="td-muted text-nowrap small" dir="ltr"><?= h($mac !== '' ? $mac : '—') ?></td>
                  <td class="text-nowrap"><?= h($typeV !== '' ? $typeV : '—') ?></td>
                  <td>
                    <?= h($bm !== '' ? $bm : '—') ?>
                    <?php if ($canViewSpec && !empty($a->spec_name)): ?>
                      <div class="small">
                        <span class="td-muted"><?= t('assets_type_link_label') ?>:</span>
                        <a class="text-decoration-none fw-bold"
                           href="<?= url('assets/index', ['view' => 'catalog', 'cq' => (string)$a->spec_name]) ?>"><?= h($a->spec_name) ?></a>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td class="td-muted text-nowrap"><?= h($loc !== '' ? $loc : t('assets_unspecified')) ?></td>

                  <td>
                    <span class="badgex <?= h($wb['cls']) ?>">
                      <i class="bi <?= h($wb['icon']) ?>"></i> <?= h($wb['text']) ?>
                    </span>
                  </td>

                  <td>
                    <span class="badgex <?= h($stCls) ?>">
                      <i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?>
                    </span>
                  </td>

                  <td class="text-center text-nowrap no-print">
                    <div class="d-inline-flex gap-1 align-items-center">
                      <?= $expandToggleHtml('asset-detail-' . $id) ?>
                      <a class="icon-btn" href="<?= url('assets/show', ['id' => $id]) ?>" title="<?= t('assets_view_details') ?>">
                        <i class="bi bi-eye"></i>
                      </a>

                      <?php if ($canEditThisRow): ?>
                        <a class="icon-btn text-primary" href="<?= url('assets/edit', ['id' => $id]) ?>" title="<?= t('assets_edit') ?>">
                          <i class="bi bi-pencil"></i>
                        </a>
                      <?php endif; ?>

                      <a class="icon-btn" target="_blank" rel="noopener" href="<?= url('assets/print', ['id' => $id]) ?>" title="<?= t('assets_print_card') ?>">
                        <i class="bi bi-printer"></i>
                      </a>

                      <a class="icon-btn text-success" target="_blank" rel="noopener" href="<?= h($qrImg) ?>" title="<?= t('assets_qr_code') ?>">
                        <i class="bi bi-qr-code"></i>
                      </a>
                    </div>
                  </td>
                </tr>
                <?php
                  // مواصفات الجهاز: قيمته الخاصة، وإلا قيمة نوعه بالكتالوج
                  // (قيم الكتالوج بس لمن عنده device_types.view)
                  $assetSpecs = [];
                  foreach ($specColumns as $sf) {
                    $own = trim((string)($a->$sf ?? ''));
                    $cat = $canViewSpec ? trim((string)($a->{'spec_' . $sf} ?? '')) : '';
                    $assetSpecs[$sf] = $own !== '' ? $own : $cat;
                  }
                  $assetUpdated = (string)($a->updated_at ?? ($a->created_at ?? ''));
                  $custody = trim((string)($a->assigned_name ?? ''));
                ?>
                <tr class="expand-detail no-print" id="asset-detail-<?= $id ?>" hidden>
                  <td colspan="10" class="expand-detail-cell">
                    <div class="expand-detail-inner">
                      <dl class="expand-meta">
                        <div><dt><?= t('assets_custody') ?></dt>
                             <dd><?= h($custody !== '' ? $custody : t('assets_custody_none')) ?></dd></div>
                        <div><dt><?= t('assets_field_location') ?></dt>
                             <dd><?= h($loc !== '' ? $loc : t('assets_unspecified')) ?></dd></div>
                        <div><dt><?= t('assets_col_status') ?></dt>
                             <dd><span class="badgex <?= h($stCls) ?>"><i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?></span></dd></div>
                        <div><dt><?= t('assets_field_host') ?></dt>
                             <dd dir="ltr" class="text-end"><?= h(trim((string)($a->host_name ?? '')) !== '' ? $a->host_name : '—') ?></dd></div>
                        <div><dt><?= t('assets_field_purchase') ?></dt>
                             <dd dir="ltr" class="text-end"><?= h(trim((string)($a->purchase_date ?? '')) !== '' ? $a->purchase_date : '—') ?></dd></div>
                        <div><dt><?= t('assets_field_warranty_expiry') ?></dt>
                             <dd><span class="badgex <?= h($wb['cls']) ?>"><i class="bi <?= h($wb['icon']) ?>"></i> <?= h($wb['text']) ?></span>
                                 <?php if (trim(getWarrantyDate($a)) !== ''): ?>
                                   <span class="td-muted small" dir="ltr"><?= h(getWarrantyDate($a)) ?></span>
                                 <?php endif; ?></dd></div>
                        <div><dt><?= t('expand_last_update') ?></dt>
                             <dd dir="ltr" class="text-end"><?= $assetUpdated !== '' ? h(substr($assetUpdated, 0, 16)) : '—' ?></dd></div>
                      </dl>
                      <div class="expand-section-title"><?= t('specs_section_title') ?><?php if ($canViewSpec && !empty($a->spec_name)): ?> — <?= h($a->spec_name) ?><?php endif; ?></div>
                      <?php if (implode('', $assetSpecs) === ''): ?>
                        <div class="small td-muted"><?= t('specs_none') ?></div>
                      <?php else: ?>
                        <dl class="expand-meta">
                          <?php foreach ($specColumns as $sf): ?>
                            <div><dt><?= t('specs_' . $sf) ?></dt>
                                 <dd><?= h($assetSpecs[$sf] !== '' ? $assetSpecs[$sf] : '—') ?></dd></div>
                          <?php endforeach; ?>
                        </dl>
                      <?php endif; ?>
                      <?php if (trim((string)($a->notes ?? '')) !== ''): ?>
                        <div class="small td-muted mt-2">
                          <span class="fw-bold"><?= t('assets_field_notes') ?>:</span>
                          <?= nl2br(h($a->notes)) ?>
                        </div>
                      <?php endif; ?>
                      <div class="expand-actions">
                        <a href="<?= url('assets/show', ['id' => $id]) ?>" class="btn btn-sm btn-outline-primary">
                          <i class="bi bi-eye"></i> <?= t('assets_view_details') ?>
                        </a>
                        <?php if ($canViewSpec && !empty($a->spec_name)): ?>
                          <a class="btn btn-sm btn-light border"
                             href="<?= url('assets/index', ['view' => 'catalog', 'cq' => (string)$a->spec_name]) ?>">
                            <i class="bi bi-collection"></i> <?= t('specs_tab_catalog') ?>
                          </a>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="cardx-body border-top td-muted small no-print">
      <i class="bi bi-info-circle ms-1"></i> <?= t('assets_index_note') ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>