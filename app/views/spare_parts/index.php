<?php
// app/views/spare_parts/index.php

require_once APPROOT . '/views/layouts/header.php';

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}


if (!function_exists('spareFilterParams')) {
  function spareFilterParams(array $f, array $overrides = []): array {
    $params = [
      'q'              => (string)($f['q'] ?? ''),
      'category'       => (string)($f['category'] ?? ''),
      'location_id'    => (int)($f['location_id'] ?? 0),
      'status'         => (string)($f['status'] ?? ''),
      'qty_min'        => $f['qty_min'] ?? null,
      'qty_max'        => $f['qty_max'] ?? null,
      'below_min'      => !empty($f['below_min']) ? 1 : 0,
      'updated_from'   => (string)($f['updated_from'] ?? ''),
      'updated_to'     => (string)($f['updated_to'] ?? ''),
      'compat_spec_id' => (int)($f['compat_spec_id'] ?? 0),
      'sort'           => (string)($f['sort'] ?? 'name'),
      'dir'            => (string)($f['dir'] ?? 'asc'),
    ];
    foreach ($overrides as $key => $value) {
      $params[$key] = $value;
    }
    return array_filter($params, function ($v, $k) {
      if ($v === '' || $v === null) return false;
      // صفر الكمية حد صالح، بينما صفر الموقع/التوافق/تحت الحد يعني بلا فلتر
      if ($v === 0 && in_array($k, ['location_id', 'below_min', 'compat_spec_id'], true)) return false;
      return true;
    }, ARRAY_FILTER_USE_BOTH);
  }
}

if (!function_exists('spareSortUrl')) {
  function spareSortUrl(string $key, array $f): string {
    $sort    = $f['sort'] ?? 'name';
    $dir     = $f['dir'] ?? 'asc';
    $nextDir = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';
    return url('spareparts/index', spareFilterParams($f, ['sort' => $key, 'dir' => $nextDir]));
  }
}

if (!function_exists('spareSortIcon')) {
  function spareSortIcon(string $key, string $currSort, string $currDir): string {
    if ($currSort !== $key) return '<i class="bi bi-arrow-down-up opacity-50 ms-1 small"></i>';
    return $currDir === 'asc'
      ? '<i class="bi bi-sort-up text-primary ms-1"></i>'
      : '<i class="bi bi-sort-down text-primary ms-1"></i>';
  }
}

if (!function_exists('sparePageUrl')) {
  function sparePageUrl(int $p, array $f): string {
    return url('spareparts/index', spareFilterParams($f, ['p' => $p]));
  }
}

if (!function_exists('spareCategoryLabel')) {
  function spareCategoryLabel(string $key): string {
    $map = [
      'memory'      => 'parts_cat_memory',
      'storage'     => 'parts_cat_storage',
      'power'       => 'parts_cat_power',
      'network'     => 'parts_cat_network',
      'screen'      => 'parts_cat_screen',
      'cables'      => 'parts_cat_cables',
      'accessories' => 'parts_cat_accessories',
      'internal'    => 'parts_cat_internal',
      'consumable'  => 'parts_cat_consumable',
      'peripherals' => 'parts_cat_accessories',
      'components'  => 'parts_cat_internal',
      'consumables' => 'parts_cat_consumable',
      'other'       => 'parts_cat_other',
    ];
    return t($map[$key] ?? 'parts_cat_other');
  }
}

if (!function_exists('spareCategoryIcon')) {
  function spareCategoryIcon(string $key): string {
    $map = [
      'memory' => 'bi-memory', 'storage' => 'bi-device-hdd', 'power' => 'bi-plug',
      'network' => 'bi-diagram-3', 'screen' => 'bi-display', 'cables' => 'bi-usb-plug',
      'accessories' => 'bi-mouse', 'internal' => 'bi-cpu',
      'consumable' => 'bi-droplet', 'other' => 'bi-box-seam',
      'peripherals' => 'bi-mouse', 'components' => 'bi-cpu',
      'consumables' => 'bi-droplet',
    ];
    return $map[$key] ?? 'bi-box-seam';
  }
}

if (!function_exists('spareRelativeLabel')) {
  function spareRelativeLabel($from): string {
    $ts = is_numeric($from) ? (int)$from : strtotime((string)$from);
    if (!$ts) return '';
    $diff = max(0, time() - $ts);
    if ($diff < 60) return t('parts_time_under_minute');
    if ($diff < 3600) return t('parts_time_minutes', ['count' => max(1, (int)floor($diff / 60))]);
    if ($diff < 86400) return t('parts_time_hours', ['count' => max(1, (int)floor($diff / 3600))]);
    if ($diff < 86400 * 60) return t('parts_time_days', ['count' => max(1, (int)floor($diff / 86400))]);
    return t('parts_time_months', ['count' => max(1, (int)floor($diff / (86400 * 30)))]);
  }
}

if (!function_exists('sparePartMeta')) {
  function sparePartMeta($part): array {
    $qty = (int)($part->quantity ?? 0);
    $min = (int)($part->min_quantity ?? 0);
    $monthly = (int)($part->monthly_out ?? 0);
    $locName = trim((string)($part->location_label ?? ''));
    if ($locName === '') {
      $locName = (string)($part->location_name_ar ?? '');
      if ($locName === '' && !empty($part->location_name_en)) {
        $locName = (string)$part->location_name_en;
      }
    }
    if ($qty <= 0) {
      $stCls = 'danger'; $stLbl = t('parts_status_out_label'); $stIcon = 'bi-x-circle';
      $reCls = 'danger'; $reLbl = t('parts_reorder_now');
    } elseif ($qty <= $min) {
      $stCls = 'warn'; $stLbl = t('parts_status_low_label'); $stIcon = 'bi-exclamation-triangle';
      $reCls = 'warn'; $reLbl = t('parts_reorder_needed');
    } else {
      $stCls = 'ok'; $stLbl = t('parts_status_good'); $stIcon = 'bi-check-circle';
      if ($monthly > 0 && $qty <= $min + $monthly) {
        $reCls = 'info'; $reLbl = t('parts_reorder_soon');
      } else {
        $reCls = 'muted'; $reLbl = t('parts_reorder_ok');
      }
    }
    // شريط المخزون: المقياس ضعف الحد الأدنى، وعلامة عند الحد نفسه
    $scale = max(1, $min * 2, $qty);
    $barPct = (int)round(min(100, max(0, $qty / $scale * 100)));
    $minPct = $min > 0 ? (int)round(min(100, $min / $scale * 100)) : 0;
    $levelLbl = $qty < $min ? t('parts_below_min') : ($qty === $min && $min > 0 ? t('parts_at_min') : t('parts_above_min'));

    $lastAt = (string)($part->last_movement_at ?? '');
    $lastDelta = $part->last_delta ?? null;
    if ($lastAt !== '') {
      $lastLbl = $lastDelta === null ? t('parts_last_movement')
        : ((int)$lastDelta > 0 ? t('parts_last_in') : ((int)$lastDelta < 0 ? t('parts_last_out') : t('parts_last_adjust')));
      $lastText = $lastLbl . ': ' . spareRelativeLabel($lastAt);
    } elseif (!empty($part->created_at)) {
      $lastText = t('parts_added') . ': ' . spareRelativeLabel($part->created_at);
    } else {
      $lastText = t('parts_no_movement');
    }

    // آخر تحديث للجدول: أحدث وقت بين تعديل السجل وآخر حركة وإضافته
    $updatedTs = 0;
    foreach ([$part->updated_at ?? '', $lastAt, $part->created_at ?? ''] as $candidate) {
      $candidateTs = is_numeric($candidate) ? (int)$candidate : strtotime((string)$candidate);
      if ($candidateTs && $candidateTs > $updatedTs) $updatedTs = $candidateTs;
    }
    $tableStatusLbl = $qty <= 0
      ? t('parts_table_status_out')
      : ($qty <= $min ? t('parts_table_status_low') : t('parts_table_status_available'));

    return [
      'qty' => $qty, 'min' => $min, 'monthly' => $monthly, 'locName' => $locName,
      'tableStatusLbl' => $tableStatusLbl,
      'updatedText' => $updatedTs > 0 ? spareRelativeLabel($updatedTs) : '—',
      'updatedTitle' => $updatedTs > 0 ? date('Y-m-d H:i', $updatedTs) : '',
      'stCls' => $stCls, 'stLbl' => $stLbl, 'stIcon' => $stIcon,
      'reCls' => $reCls, 'reLbl' => $reLbl,
      'barPct' => $barPct, 'minPct' => $minPct, 'levelLbl' => $levelLbl,
      'lastText' => $lastText,
      'catKey' => (string)($part->category_key ?? 'other'),
      'specsSummary' => (string)($part->specs_summary ?? ''),
    ];
  }
}

if (!function_exists('spareActionsHtml')) {
  function spareActionsHtml($part, array $perms, string $returnTo): string {
    $pid   = (int)($part->id ?? 0);
    $qty   = (int)($part->quantity ?? 0);
    $locId = (int)($part->location_id ?? 0);
    ob_start();
    ?>
    <div class="spare-actions d-inline-flex gap-1 align-items-center flex-wrap">
      <a href="<?= url('spareparts/show', ['id' => $pid]) ?>"
         class="icon-btn text-primary" title="<?= h(t('parts_view_details')) ?>" aria-label="<?= h(t('parts_view_details')) ?>">
        <i class="bi bi-eye"></i>
      </a>
      <?php if (!empty($perms['adjust'])): ?>
        <form method="post" action="<?= url('spareparts/adjust') ?>" class="d-inline">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $pid ?>">
          <input type="hidden" name="delta" value="1">
          <input type="hidden" name="location_id" value="<?= $locId ?>">
          <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
          <button type="submit" class="btn btn-sm btn-success" title="<?= h(t('parts_in_one')) ?>" aria-label="<?= h(t('parts_in_one')) ?>">
            <i class="bi bi-plus-circle"></i>
          </button>
        </form>
        <form method="post" action="<?= url('spareparts/adjust') ?>" class="d-inline">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $pid ?>">
          <input type="hidden" name="delta" value="-1">
          <input type="hidden" name="location_id" value="<?= $locId ?>">
          <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
          <button type="submit" class="btn btn-sm btn-warning text-dark" <?= $qty <= 0 ? 'disabled' : '' ?> title="<?= h(t('parts_out_one')) ?>" aria-label="<?= h(t('parts_out_one')) ?>">
            <i class="bi bi-dash-circle"></i>
          </button>
        </form>
        <button type="button" class="btn btn-sm btn-outline-primary btn-custom-adjust"
                data-bs-toggle="modal" data-bs-target="#customAdjustModal"
                data-id="<?= $pid ?>" data-name="<?= h($part->name ?? '') ?>"
                data-qty="<?= $qty ?>" data-loc="<?= $locId ?>"
                title="<?= h(t('parts_custom_adjust_title')) ?>" aria-label="<?= h(t('parts_custom_adjust_title')) ?>">
          <i class="bi bi-plus-slash-minus"></i>
        </button>
      <?php endif; ?>
      <?php if (!empty($perms['edit'])): ?>
        <a href="<?= url('spareparts/edit', ['id' => $pid]) ?>"
           class="icon-btn text-primary" title="<?= h(t('parts_edit')) ?>" aria-label="<?= h(t('parts_edit')) ?>">
          <i class="bi bi-pencil"></i>
        </a>
      <?php endif; ?>
      <?php if (!empty($perms['delete'])): ?>
        <form method="post" action="<?= url('spareparts/delete') ?>" class="d-inline"
              onsubmit="return confirm(<?= h(json_encode(t('parts_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $pid ?>">
          <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
          <button type="submit" class="icon-btn text-danger" title="<?= h(t('parts_delete')) ?>" aria-label="<?= h(t('parts_delete')) ?>">
            <i class="bi bi-trash"></i>
          </button>
        </form>
      <?php endif; ?>
      <button type="button" class="icon-btn btn-moves"
              data-bs-toggle="modal" data-bs-target="#movesModal"
              data-id="<?= $pid ?>" data-name="<?= h($part->name ?? '') ?>"
              data-pn="<?= h($part->part_number ?? '') ?>"
              title="<?= h(t('parts_moves_btn')) ?>" aria-label="<?= h(t('parts_moves_btn')) ?>">
        <i class="bi bi-clock-history"></i>
      </button>
    </div>
    <?php
    return (string)ob_get_clean();
  }
}

// ===== Permissions =====
$canCreateParts = !function_exists('can') || can('spare_parts.create');
$canEditParts   = !function_exists('can') || can('spare_parts.edit');
$canDeleteParts = !function_exists('can') || can('spare_parts.delete');
$canAdjustParts = !function_exists('can') || can('spare_parts.adjust');
$canExportParts = !function_exists('can') || can('reports.export');
$sparePerms = ['adjust' => $canAdjustParts, 'edit' => $canEditParts, 'delete' => $canDeleteParts];

// ===== Data =====
$printMode   = !empty($data['print_mode']);
$f           = $data['filters'] ?? ($data['filter'] ?? []);
$q           = (string)($f['q'] ?? '');
$selectedLoc = (int)($f['location_id'] ?? 0);
$status      = (string)($f['status'] ?? '');
$currSort    = (string)($f['sort'] ?? 'name');
$currDir     = (string)($f['dir'] ?? 'asc');
$meId        = (int)($_SESSION['user_id'] ?? 0);
// مثل البلاغات: العرض المحفوظ من الخادم قبل أول رسم، بدون وميض
$spareSavedView = function_exists('preferenceCookieValue')
  ? preferenceCookieValue('rafd_spare_view_' . $meId) : null;
$spareInitialView = $printMode ? 'table'
  : ($spareSavedView === 'cards' ? 'cards' : 'table');

$paramsBase = spareFilterParams($f);
$printUrl  = url('spareparts/print', $paramsBase);
$exportUrl = url('spareparts/export', $paramsBase);
$addUrl    = url('spareparts/add');

$parts = $data['parts'] ?? [];
if (!is_array($parts)) $parts = [];
$pg = $data['pagination'] ?? null;
$filteredCount = (int)($pg['total_rows'] ?? count($parts));

// إحصائيات كل النطاق من الكنترولر، مع بديل من الصفحة الحالية
$stats = is_array($data['stats'] ?? null) ? $data['stats'] : null;
if ($stats === null) {
  $stats = ['total' => count($parts), 'low' => 0, 'out' => 0];
  foreach ($parts as $p) {
    $qty = (int)($p->quantity ?? 0); $min = (int)($p->min_quantity ?? 0);
    if ($qty <= 0) $stats['out']++; elseif ($qty <= $min) $stats['low']++;
  }
}
$alerts = is_array($data['alerts'] ?? null) ? $data['alerts'] : [];
$alertCount = (int)($data['alert_count'] ?? count($alerts));
$returnTo = (string)($_SERVER['REQUEST_URI'] ?? url('spareparts/index'));
$filterCounts = is_array($data['filter_counts'] ?? null) ? $data['filter_counts'] : [];
$categoryCounts = is_array($filterCounts['categories'] ?? null) ? $filterCounts['categories'] : [];
$statusCounts = is_array($filterCounts['statuses'] ?? null) ? $filterCounts['statuses'] : [];
$compatOptions = is_array($data['compat_options'] ?? null) ? $data['compat_options'] : [];
$canCompatFilter = !empty($data['can_compat_filter']);
$selectedCategory = (string)($f['category'] ?? '');
$qtyMin = $f['qty_min'] ?? null;
$qtyMax = $f['qty_max'] ?? null;
$belowMin = !empty($f['below_min']);
$updatedFrom = (string)($f['updated_from'] ?? '');
$updatedTo = (string)($f['updated_to'] ?? '');
$selectedCompat = (int)($f['compat_spec_id'] ?? 0);
$advancedActive = $qtyMin !== null || $qtyMax !== null || $belowMin
  || $updatedFrom !== '' || $updatedTo !== '' || $selectedCompat > 0;
$categoryKeys = class_exists('SparePart') ? SparePart::CATEGORIES : array_keys($categoryCounts);
$statusLabels = [
  'ok' => t('parts_table_status_available'),
  'low' => t('parts_table_status_low'),
  'out' => t('parts_table_status_out'),
  'attention' => t('parts_status_attention'),
];
$locationLabels = [];
foreach ((array)($data['locations'] ?? []) as $locOption) {
  $locationLabels[(int)($locOption->id ?? 0)] = (string)($locOption->picker_label ?? '');
}
$compatLabels = [];
foreach ($compatOptions as $compatOption) {
  $compatLabels[(int)($compatOption['id'] ?? 0)] = (string)($compatOption['label'] ?? '');
}
$activeChips = [];
$addChip = function (string $label, array $remove) use (&$activeChips, $f): void {
  $activeChips[] = [
    'label' => $label,
    'url' => url('spareparts/index', spareFilterParams($f, $remove)),
  ];
};
if ($q !== '') $addChip(t('parts_filter_search_chip', ['q' => $q]), ['q' => '']);
if ($selectedCategory !== '') $addChip(spareCategoryLabel($selectedCategory), ['category' => '']);
if ($selectedLoc > 0) $addChip($locationLabels[$selectedLoc] ?? t('parts_location_fallback', ['id' => $selectedLoc]), ['location_id' => 0]);
if ($status !== '') $addChip($statusLabels[$status] ?? $status, ['status' => '']);
if ($qtyMin !== null && $qtyMax !== null) {
  $addChip(t('parts_filter_qty_range', ['from' => $qtyMin, 'to' => $qtyMax]), ['qty_min' => null, 'qty_max' => null]);
} elseif ($qtyMin !== null) {
  $addChip(t('parts_filter_qty_from', ['from' => $qtyMin]), ['qty_min' => null]);
} elseif ($qtyMax !== null) {
  $addChip(t('parts_filter_qty_to', ['to' => $qtyMax]), ['qty_max' => null]);
}
if ($belowMin) $addChip(t('parts_filter_below_min'), ['below_min' => 0]);
if ($updatedFrom !== '' && $updatedTo !== '') {
  $addChip(t('parts_filter_updated_range', ['from' => $updatedFrom, 'to' => $updatedTo]), ['updated_from' => '', 'updated_to' => '']);
} elseif ($updatedFrom !== '') {
  $addChip(t('parts_filter_updated_from_chip', ['from' => $updatedFrom]), ['updated_from' => '']);
} elseif ($updatedTo !== '') {
  $addChip(t('parts_filter_updated_to_chip', ['to' => $updatedTo]), ['updated_to' => '']);
}
if ($selectedCompat > 0) $addChip($compatLabels[$selectedCompat] ?? ('#' . $selectedCompat), ['compat_spec_id' => 0]);
?>

<div class="page-wrap">
  <?php
    $sparePrintMeta = [t('parts_records_count', ['count' => $printMode ? $filteredCount : count($parts)])];
    foreach ($activeChips as $chip) { $sparePrintMeta[] = (string)$chip['label']; }
    officialPrintHeader(t('parts_title'), 'UJ-SPR-' . date('Ymd'), $sparePrintMeta);
  ?>
  <div class="page-head no-print">
    <div>
      <h1 class="page-title">
        <i class="bi bi-cpu text-primary ms-2"></i> <?= t('parts_title') ?>
      </h1>
      <div class="page-sub"><?= t('parts_sub') ?></div>
    </div>

    <div class="page-actions no-print">
      <?php if (!$printMode): ?>
        <div class="btn-group spare-view-toggle" role="group" aria-label="<?= h(t('parts_view_mode')) ?>">
          <button type="button" class="btn btn-light border btn-soft<?= $spareInitialView === 'cards' ? ' active' : '' ?>" data-spare-view="cards" aria-pressed="<?= $spareInitialView === 'cards' ? 'true' : 'false' ?>">
            <i class="bi bi-grid-1x2 ms-1"></i> <?= t('parts_view_cards') ?>
          </button>
          <button type="button" class="btn btn-light border btn-soft<?= $spareInitialView === 'table' ? ' active' : '' ?>" data-spare-view="table" aria-pressed="<?= $spareInitialView === 'table' ? 'true' : 'false' ?>">
            <i class="bi bi-table ms-1"></i> <?= t('parts_view_table') ?>
          </button>
        </div>
      <?php endif; ?>
      <?php if (!$printMode): ?>
        <a href="<?= url('spareparts/stocktake') ?>" class="btn btn-light border btn-soft">
          <i class="bi bi-clipboard-check ms-1"></i> <?= t('parts_stocktake_btn') ?>
        </a>
      <?php endif; ?>
      <?php if (!$printMode && $canCreateParts): ?>
        <a href="<?= h($addUrl) ?>" class="btn btn-primary btn-soft">
          <i class="bi bi-plus-lg ms-1"></i> <?= t('parts_add_new') ?>
        </a>
      <?php endif; ?>
      <?php if ($canExportParts): ?>
      <a href="<?= h($printUrl) ?>" target="_blank" rel="noopener" class="btn btn-light border btn-soft">
        <i class="bi bi-printer ms-1"></i> <?= t('parts_print') ?>
      </a>
      <?php endif; ?>
      <?php if ($canExportParts): ?>
        <a href="<?= h($exportUrl) ?>" class="btn btn-success btn-soft">
          <i class="bi bi-file-earmark-excel ms-1"></i> Excel
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <!-- إحصائيات المخزون -->
  <div class="row g-3 mb-4 no-print">
    <div class="col-md-4">
      <a class="card kpi-stat kpi-accent-primary h-100 text-decoration-none" href="<?= url('spareparts/index') ?>">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-primary mb-1"><?= t('parts_kpi_total') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= (int)$stats['total'] ?></div>
          </div>
          <div class="icon-circle bg-primary-soft"><i class="bi bi-box-seam"></i></div>
        </div>
      </a>
    </div>
    <div class="col-md-4">
      <a class="card kpi-stat kpi-accent-warning h-100 text-decoration-none" href="<?= url('spareparts/index', ['status' => 'low']) ?>">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-warning mb-1"><?= t('parts_kpi_low') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= (int)$stats['low'] ?></div>
          </div>
          <div class="icon-circle bg-warning-soft"><i class="bi bi-exclamation-triangle"></i></div>
        </div>
      </a>
    </div>
    <div class="col-md-4">
      <a class="card kpi-stat kpi-accent-danger h-100 text-decoration-none" href="<?= url('spareparts/index', ['status' => 'out']) ?>">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-danger mb-1"><?= t('parts_kpi_out') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= (int)$stats['out'] ?></div>
          </div>
          <div class="icon-circle bg-danger-soft"><i class="bi bi-x-octagon"></i></div>
        </div>
      </a>
    </div>
  </div>

  <?php if (!$printMode && $alertCount > 0): ?>
    <!-- تنبيهات المخزون -->
    <div class="cardx mb-3 no-print spare-alerts">
      <div class="cardx-body">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
          <div class="cardx-title mb-0">
            <i class="bi bi-bell text-danger ms-1"></i> <?= t('parts_alerts_title') ?>
          </div>
          <span class="badgex danger"><?= h(t('parts_alerts_important', ['count' => $alertCount])) ?></span>
        </div>
        <ul class="spare-alert-list">
          <?php foreach ($alerts as $alertPart): ?>
            <?php
              $aQty = (int)($alertPart->quantity ?? 0);
              $aMin = (int)($alertPart->min_quantity ?? 0);
              $aText = $aQty <= 0
                ? t('parts_alert_out', ['name' => (string)($alertPart->name ?? '')])
                : t('parts_alert_low', ['name' => (string)($alertPart->name ?? '')]);
            ?>
            <li>
              <a href="<?= url('spareparts/show', ['id' => (int)($alertPart->id ?? 0)]) ?>" class="spare-alert-link">
                <i class="bi <?= $aQty <= 0 ? 'bi-x-octagon text-danger' : 'bi-exclamation-triangle text-warning' ?>"></i>
                <span><?= h($aText) ?></span>
                <span class="td-muted small" dir="ltr"><?= $aQty ?> / <?= $aMin ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ($alertCount > count($alerts)): ?>
          <a class="btn btn-light border btn-soft btn-sm mt-2" href="<?= url('spareparts/index', ['status' => 'attention']) ?>">
            <?= t('parts_alerts_view_all') ?> (<?= $alertCount ?>)
          </a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- البحث والفلترة: الأساسي ظاهر والزيادة مطوية -->
  <div class="cardx mb-3 no-print spare-filters-card">
    <div class="cardx-body">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
        <div class="cardx-title mb-0">
          <i class="bi bi-funnel text-primary ms-1"></i> <?= t('parts_search_filter') ?>
        </div>
        <span class="td-muted small fw-bold">
          <?= h(t('parts_records_count', ['count' => $filteredCount])) ?>
          / <?= (int)($filterCounts['total'] ?? $stats['total']) ?>
        </span>
      </div>

      <?php if ($activeChips !== []): ?>
        <div class="spare-active-filters" aria-label="<?= h(t('parts_filter_active')) ?>">
          <span class="spare-active-filters-label"><?= t('parts_filter_active') ?>:</span>
          <?php foreach ($activeChips as $chip): ?>
            <a class="spare-filter-chip" href="<?= h($chip['url']) ?>"
               title="<?= h(t('parts_filter_remove')) ?>" aria-label="<?= h(t('parts_filter_remove') . ': ' . $chip['label']) ?>">
              <span><?= h($chip['label']) ?></span><i class="bi bi-x-lg" aria-hidden="true"></i>
            </a>
          <?php endforeach; ?>
          <a class="spare-filter-clear" href="<?= url('spareparts/index', spareFilterParams([], ['sort' => $currSort, 'dir' => $currDir])) ?>">
            <?= t('parts_clear_filters') ?>
          </a>
        </div>
      <?php endif; ?>

      <form method="get" action="<?= url('spareparts/index') ?>" class="spare-filters-form">
        <input type="hidden" name="sort" value="<?= h($currSort) ?>">
        <input type="hidden" name="dir" value="<?= h($currDir) ?>">
        <div class="spare-filters-main">
          <label class="spare-filter-field spare-filter-search">
            <span><?= t('parts_filter_search') ?></span>
            <input type="search" name="q" class="form-control input-soft"
                   value="<?= h($q) ?>" placeholder="<?= h(t('parts_search_placeholder')) ?>">
          </label>
          <label class="spare-filter-field">
            <span><?= t('parts_filter_category') ?></span>
            <select name="category" class="form-select select-soft">
              <option value=""><?= t('parts_filter_all_categories') ?> <?= h(t('parts_filter_count', ['count' => (int)($filterCounts['total'] ?? $stats['total'])])) ?></option>
              <?php foreach ($categoryKeys as $catKey): ?>
                <option value="<?= h($catKey) ?>" <?= $selectedCategory === $catKey ? 'selected' : '' ?>>
                  <?= h(spareCategoryLabel((string)$catKey)) ?> <?= h(t('parts_filter_count', ['count' => (int)($categoryCounts[$catKey] ?? 0)])) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="spare-filter-field">
            <span><?= t('parts_filter_location') ?></span>
            <select name="location_id" class="form-select select-soft">
              <option value="0"><?= t('parts_all_locations') ?> <?= h(t('parts_filter_count', ['count' => (int)($filterCounts['total'] ?? $stats['total'])])) ?></option>
              <?php $locations = $data['locations'] ?? []; require APPROOT . '/views/spare_parts/_location_options.php'; ?>
            </select>
          </label>
          <label class="spare-filter-field">
            <span><?= t('parts_filter_status') ?></span>
            <select name="status" class="form-select select-soft">
              <option value="" <?= $status === '' ? 'selected' : '' ?>><?= t('parts_all_statuses') ?> <?= h(t('parts_filter_count', ['count' => (int)($filterCounts['total'] ?? $stats['total'])])) ?></option>
              <?php foreach ($statusLabels as $statusKey => $statusLabel): ?>
                <option value="<?= h($statusKey) ?>" <?= $status === $statusKey ? 'selected' : '' ?>>
                  <?= h($statusLabel) ?> <?= h(t('parts_filter_count', ['count' => (int)($statusCounts[$statusKey] ?? 0)])) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </label>
        </div>

        <div class="collapse spare-filters-advanced<?= $advancedActive ? ' show' : '' ?>" id="spareAdvancedFilters">
          <div class="spare-filters-advanced-grid">
            <label class="spare-filter-field">
              <span><?= t('parts_filter_qty_min') ?></span>
              <input type="number" name="qty_min" class="form-control input-soft" min="0" step="1" inputmode="numeric"
                     value="<?= $qtyMin === null ? '' : h($qtyMin) ?>">
            </label>
            <label class="spare-filter-field">
              <span><?= t('parts_filter_qty_max') ?></span>
              <input type="number" name="qty_max" class="form-control input-soft" min="0" step="1" inputmode="numeric"
                     value="<?= $qtyMax === null ? '' : h($qtyMax) ?>">
            </label>
            <label class="spare-filter-field">
              <span><?= t('parts_filter_updated_from') ?></span>
              <input type="date" name="updated_from" class="form-control input-soft" value="<?= h($updatedFrom) ?>">
            </label>
            <label class="spare-filter-field">
              <span><?= t('parts_filter_updated_to') ?></span>
              <input type="date" name="updated_to" class="form-control input-soft" value="<?= h($updatedTo) ?>">
            </label>
            <?php if ($canCompatFilter): ?>
              <label class="spare-filter-field spare-filter-compat">
                <span><?= t('parts_filter_compat') ?></span>
                <select name="compat_spec_id" class="form-select select-soft">
                  <option value="0"><?= t('parts_filter_all_compat') ?></option>
                  <?php foreach ($compatOptions as $compatOption): ?>
                    <option value="<?= (int)($compatOption['id'] ?? 0) ?>"
                            <?= $selectedCompat === (int)($compatOption['id'] ?? 0) ? 'selected' : '' ?>>
                      <?= h((string)($compatOption['label'] ?? '')) ?> <?= h(t('parts_filter_count', ['count' => (int)($compatOption['count'] ?? 0)])) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
            <?php endif; ?>
            <label class="spare-filter-check">
              <input type="checkbox" name="below_min" value="1" class="form-check-input" <?= $belowMin ? 'checked' : '' ?>>
              <span><?= t('parts_filter_below_min') ?></span>
            </label>
          </div>
        </div>

        <div class="spare-filters-actions">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-search ms-1"></i> <?= t('parts_apply') ?>
          </button>
          <button type="button" class="btn btn-light border btn-soft spare-advanced-toggle"
                  data-bs-toggle="collapse" data-bs-target="#spareAdvancedFilters"
                  aria-expanded="<?= $advancedActive ? 'true' : 'false' ?>" aria-controls="spareAdvancedFilters">
            <i class="bi bi-sliders ms-1"></i> <?= t('parts_filter_advanced') ?>
            <i class="bi bi-chevron-down spare-advanced-chevron" aria-hidden="true"></i>
          </button>
          <?php if ($activeChips !== []): ?>
            <a class="btn btn-light border btn-soft" href="<?= url('spareparts/index', spareFilterParams([], ['sort' => $currSort, 'dir' => $currDir])) ?>">
              <i class="bi bi-x-circle ms-1"></i> <?= t('parts_clear_filters') ?>
            </a>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>

  <!-- جدول طباعة مخصص: بدون أسهم فرز أو شارات واجهة -->
  <style>
    .spare-print-only{display:none}
    @media print{
      .spare-print-only{display:block}
      .spare-print-table{width:100%;border-collapse:collapse;font-size:10.5pt;table-layout:fixed}
      .spare-print-table th,.spare-print-table td{border:1px solid #000;padding:5px 7px;vertical-align:middle;word-wrap:break-word}
      .spare-print-table th{background:#dcebf7;text-align:center}
      .spare-print-table .c-num{text-align:center;font-weight:700}
      .spare-print-table .c-ltr{direction:ltr;text-align:left;unicode-bidi:isolate}
      .spare-print-table .c-name{font-weight:700}
      .spare-print-table .c-specs{font-weight:400;font-size:9pt;color:#333}
      .spare-print-table .c-loc{font-size:9.5pt;line-height:1.5}
      .spare-print-table .c-status{text-align:center;white-space:nowrap}
      .spare-print-table .low-mark{font-weight:700}
    }
  </style>
  <div class="spare-print-only" dir="<?= function_exists('langDir') ? langDir() : 'rtl' ?>">
    <table class="spare-print-table">
      <colgroup>
        <col style="width:24%"><col style="width:13%"><col style="width:12%">
        <col style="width:8%"><col style="width:8%"><col style="width:19%">
        <col style="width:9%"><col style="width:7%">
      </colgroup>
      <thead>
        <tr>
          <th><?= t('parts_name') ?></th>
          <th><?= t('parts_table_code') ?></th>
          <th><?= t('parts_table_category') ?></th>
          <th><?= t('parts_table_qty') ?></th>
          <th><?= t('parts_min_level') ?></th>
          <th><?= t('parts_table_location') ?></th>
          <th><?= t('parts_status') ?></th>
          <th><?= t('parts_table_updated') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($parts)): ?>
          <?php foreach ($parts as $part): ?>
            <?php $m = sparePartMeta($part); ?>
            <tr>
              <td class="c-name">
                <span dir="auto"><?= h($part->name ?? '—') ?></span>
                <?php if ($m['specsSummary'] !== ''): ?>
                  <div class="c-specs" dir="auto"><?= h($m['specsSummary']) ?></div>
                <?php endif; ?>
              </td>
              <td class="c-ltr"><?= h(($part->part_number ?? '') !== '' ? $part->part_number : '—') ?></td>
              <td><?= h(spareCategoryLabel($m['catKey'])) ?></td>
              <td class="c-num" dir="ltr"><?= $m['qty'] ?></td>
              <td class="c-num" dir="ltr"><?= $m['min'] ?></td>
              <td class="c-loc"><?php
                $locParts = preg_split('/\s*(?:--|←)\s*/u', $m['locName'] !== '' ? $m['locName'] : t('parts_unspecified'));
                echo implode('<br>', array_map(fn($x) => h($x), $locParts));
              ?></td>
              <td class="c-status"><?= h($m['tableStatusLbl']) ?><?php if ($m['qty'] <= $m['min']): ?> <span class="low-mark">!</span><?php endif; ?></td>
              <td class="c-num" dir="ltr"><?= h($m['updatedTitle'] !== '' ? substr($m['updatedTitle'], 0, 10) : '—') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="8" style="text-align:center"><?= t('parts_empty') ?></td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- قائمة القطع -->
  <div class="cardx no-print">
    <div class="card-header d-flex align-items-center justify-content-between">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-box-seam text-primary"></i>
        <span><?= t('parts_list_title') ?></span>
      </div>
      <span class="td-muted small fw-bold"><?= h(t('parts_records_count', ['count' => $filteredCount])) ?></span>
    </div>

    <!-- وضع البطاقات -->
    <div id="spareCardsWrap" class="cardx-body" <?= $spareInitialView === 'table' ? 'hidden' : '' ?>>
      <?php if (!empty($parts)): ?>
        <div class="spare-cards-grid">
          <?php foreach ($parts as $part): ?>
            <?php $m = sparePartMeta($part); ?>
            <article class="spare-card is-<?= h($m['stCls']) ?>">
              <div class="spare-card-head">
                <div class="spare-card-title">
                  <span class="spare-cat-icon"><i class="bi <?= h(spareCategoryIcon($m['catKey'])) ?>"></i></span>
                  <div class="min-w-0">
                    <div class="fw-bold text-truncate"><a class="text-decoration-none text-reset" href="<?= url('spareparts/show', ['id' => (int)($part->id ?? 0)]) ?>"><?= h($part->name ?? '—') ?></a></div>
                    <div class="td-muted small">
                      <span dir="ltr"><?= h(($part->part_number ?? '') !== '' ? $part->part_number : '—') ?></span>
                      · <?= h(spareCategoryLabel($m['catKey'])) ?>
                      <?php if ($m['specsSummary'] !== ''): ?>
                        <span class="spare-spec-summary" dir="auto">· <?= h($m['specsSummary']) ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
                <span class="badgex <?= h($m['stCls']) ?>">
                  <i class="bi <?= h($m['stIcon']) ?>"></i> <?= h($m['stLbl']) ?>
                </span>
              </div>

              <div class="spare-card-nums">
                <div>
                  <div class="spare-num" dir="ltr"><?= $m['qty'] ?></div>
                  <div class="td-muted small"><?= t('parts_qty_available') ?></div>
                </div>
                <div>
                  <div class="spare-num" dir="ltr"><?= $m['min'] ?></div>
                  <div class="td-muted small"><?= t('parts_min_level') ?></div>
                </div>
                <div>
                  <div class="spare-num" dir="ltr"><?= $m['monthly'] ?></div>
                  <div class="td-muted small"><?= t('parts_monthly_use') ?></div>
                </div>
              </div>

              <div class="spare-stock">
                <div class="d-flex justify-content-between small mb-1">
                  <span class="fw-bold"><?= t('parts_stock_level') ?></span>
                  <span class="<?= $m['qty'] <= $m['min'] ? 'text-warning fw-bold' : 'td-muted' ?>"><?= h($m['levelLbl']) ?></span>
                </div>
                <div class="spare-stock-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100"
                     aria-valuenow="<?= $m['barPct'] ?>" aria-label="<?= h(t('parts_stock_level')) ?>">
                  <span class="spare-stock-fill is-<?= h($m['stCls']) ?>" style="width: <?= $m['barPct'] ?>%"></span>
                  <?php if ($m['min'] > 0): ?>
                    <span class="spare-stock-min" style="inset-inline-start: <?= $m['minPct'] ?>%"></span>
                  <?php endif; ?>
                </div>
              </div>

              <div class="spare-card-meta small">
                <span><i class="bi bi-geo-alt"></i> <?= h($m['locName'] !== '' ? $m['locName'] : t('parts_unspecified')) ?></span>
                <span><i class="bi bi-clock-history"></i> <?= h($m['lastText']) ?></span>
                <span class="badgex <?= h($m['reCls']) ?>"><?= h($m['reLbl']) ?></span>
              </div>

              <div class="spare-card-actions no-print">
                <?= spareActionsHtml($part, $sparePerms, $returnTo) ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="text-center py-5 td-muted">
          <i class="bi bi-box-seam fs-1 d-block mb-2 opacity-50"></i>
          <?= t('parts_empty') ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- وضع الجدول: الافتراضي، وبنفس أعمدة قائمة القطع المطلوبة -->
    <div id="spareTableWrap" class="cardx-body p-0" <?= $spareInitialView === 'table' ? '' : 'hidden' ?>>
      <div class="table-responsive spare-table-responsive">
        <table class="table table-hover tablex spare-parts-table mb-0">
          <thead>
            <tr>
              <th scope="col">
                <a href="<?= h(spareSortUrl('name', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_name') ?> <?= spareSortIcon('name', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col">
                <a href="<?= h(spareSortUrl('code', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_table_code') ?> <?= spareSortIcon('code', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col">
                <a href="<?= h(spareSortUrl('category', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_table_category') ?> <?= spareSortIcon('category', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col" class="text-center">
                <a href="<?= h(spareSortUrl('qty', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_table_qty') ?> <?= spareSortIcon('qty', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col" class="text-center">
                <a href="<?= h(spareSortUrl('min', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_min_level') ?> <?= spareSortIcon('min', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col">
                <a href="<?= h(spareSortUrl('location', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_table_location') ?> <?= spareSortIcon('location', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col" class="text-center">
                <a href="<?= h(spareSortUrl('status', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_status') ?> <?= spareSortIcon('status', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col">
                <a href="<?= h(spareSortUrl('updated', $f)) ?>" class="text-decoration-none text-reset">
                  <?= t('parts_table_updated') ?> <?= spareSortIcon('updated', $currSort, $currDir) ?>
                </a>
              </th>
              <th scope="col" class="text-center no-print"><?= t('parts_table_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (!empty($parts)): ?>
              <?php foreach ($parts as $part): ?>
                <?php $m = sparePartMeta($part); ?>
                <tr class="is-<?= h($m['stCls']) ?>">
                  <td data-label="<?= h(t('parts_name')) ?>" class="spare-table-name">
                    <div class="spare-table-name-main">
                      <a class="fw-bold text-decoration-none text-reset" href="<?= url('spareparts/show', ['id' => (int)($part->id ?? 0)]) ?>"><?= h($part->name ?? '—') ?></a>
                      <?php if ($m['specsSummary'] !== ''): ?>
                        <div class="td-muted small spare-spec-summary" dir="auto"><?= h($m['specsSummary']) ?></div>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td data-label="<?= h(t('parts_table_code')) ?>" class="spare-table-code">
                    <span dir="ltr"><?= h(($part->part_number ?? '') !== '' ? $part->part_number : '—') ?></span>
                  </td>
                  <td data-label="<?= h(t('parts_table_category')) ?>">
                    <span class="spare-table-category">
                      <i class="bi <?= h(spareCategoryIcon($m['catKey'])) ?>" aria-hidden="true"></i>
                      <?= h(spareCategoryLabel($m['catKey'])) ?>
                    </span>
                  </td>
                  <td data-label="<?= h(t('parts_table_qty')) ?>" class="text-center spare-table-number">
                    <span class="spare-qty-value is-<?= h($m['stCls']) ?>" dir="ltr"><?= $m['qty'] ?></span>
                  </td>
                  <td data-label="<?= h(t('parts_min_level')) ?>" class="text-center spare-table-number" dir="ltr"><?= $m['min'] ?></td>
                  <td data-label="<?= h(t('parts_table_location')) ?>" class="spare-table-location">
                    <i class="bi bi-geo-alt" aria-hidden="true"></i>
                    <?= h($m['locName'] !== '' ? $m['locName'] : t('parts_unspecified')) ?>
                  </td>
                  <td data-label="<?= h(t('parts_status')) ?>" class="text-center">
                    <span class="badgex spare-status-badge <?= h($m['stCls']) ?>">
                      <i class="bi <?= h($m['stIcon']) ?>" aria-hidden="true"></i> <?= h($m['tableStatusLbl']) ?>
                    </span>
                  </td>
                  <td data-label="<?= h(t('parts_table_updated')) ?>" class="td-muted text-nowrap small"
                      <?php if ($m['updatedTitle'] !== ''): ?>title="<?= h($m['updatedTitle']) ?>"<?php endif; ?>>
                    <?= h($m['updatedText']) ?>
                  </td>
                  <td data-label="<?= h(t('parts_table_actions')) ?>" class="text-center text-nowrap no-print spare-table-actions">
                    <?= spareActionsHtml($part, $sparePerms, $returnTo) ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="9" class="text-center py-5 td-muted">
                  <i class="bi bi-box-seam fs-1 d-block mb-2 opacity-50"></i>
                  <?= t('parts_empty') ?>
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <?php if ($pg && ($pg['total_pages'] ?? 1) > 1): ?>
      <?php
        $current = (int)$pg['page'];
        $total   = (int)$pg['total_pages'];
        $start   = max(1, $current - 3);
        $end     = min($total, $current + 3);
      ?>
      <div class="cardx-body border-top d-flex flex-column align-items-center gap-2 no-print">
        <nav>
          <ul class="pagination justify-content-center flex-wrap mb-0">
            <li class="page-item <?= $current <= 1 ? 'disabled' : '' ?>">
              <?php if ($current <= 1): ?>
                <span class="page-link" aria-disabled="true"><?= t('parts_prev') ?></span>
              <?php else: ?>
                <a class="page-link" href="<?= h(sparePageUrl($current - 1, $f)) ?>" rel="prev"><?= t('parts_prev') ?></a>
              <?php endif; ?>
            </li>
            <?php if ($start > 1): ?>
              <li class="page-item"><a class="page-link" href="<?= h(sparePageUrl(1, $f)) ?>">1</a></li>
              <?php if ($start > 2): ?>
                <li class="page-item disabled"><span class="page-link">…</span></li>
              <?php endif; ?>
            <?php endif; ?>
            <?php for ($i = $start; $i <= $end; $i++): ?>
              <li class="page-item <?= $i === $current ? 'active' : '' ?>">
                <a class="page-link" href="<?= h(sparePageUrl($i, $f)) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>
            <?php if ($end < $total): ?>
              <?php if ($end < $total - 1): ?>
                <li class="page-item disabled"><span class="page-link">…</span></li>
              <?php endif; ?>
              <li class="page-item"><a class="page-link" href="<?= h(sparePageUrl($total, $f)) ?>"><?= $total ?></a></li>
            <?php endif; ?>
            <li class="page-item <?= $current >= $total ? 'disabled' : '' ?>">
              <?php if ($current >= $total): ?>
                <span class="page-link" aria-disabled="true"><?= t('parts_next') ?></span>
              <?php else: ?>
                <a class="page-link" href="<?= h(sparePageUrl($current + 1, $f)) ?>" rel="next"><?= t('parts_next') ?></a>
              <?php endif; ?>
            </li>
          </ul>
        </nav>
        <div class="td-muted small fw-semibold">
          <?= h(t('parts_pagination_info', ['per_page' => (int)($pg['per_page'] ?? 0), 'total' => (int)($pg['total_rows'] ?? 0)])) ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

</div>

<script>
// وضع عرض قطع الغيار: جدول (افتراضي) أو بطاقات، محفوظ لكل مستخدم
(function () {
  var key = 'rafd_spare_view_<?= $meId ?>';
  var cards = document.getElementById('spareCardsWrap');
  var table = document.getElementById('spareTableWrap');
  var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-spare-view]'));
  var printMode = <?= $printMode ? 'true' : 'false' ?>;
  function apply(mode, save) {
    if (mode !== 'cards') { mode = 'table'; }
    if (cards) { cards.hidden = mode !== 'cards'; }
    if (table) { table.hidden = mode !== 'table'; }
    buttons.forEach(function (btn) {
      var active = btn.getAttribute('data-spare-view') === mode;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    if (save) {
      if (window.RafdPrefs) { window.RafdPrefs.set(key, mode); }
      else { try { localStorage.setItem(key, mode); } catch (e) {} }
    }
  }
  if (printMode) {
    apply('table', false);
  } else {
    // Ctrl+P بوضع البطاقات: الجدول يطبع دائماً، نبدّل قبل الطباعة ونرجّع بعدها
    var beforePrintMode = null;
    window.addEventListener('beforeprint', function () {
      beforePrintMode = (table && !table.hidden) ? 'table' : 'cards';
      if (cards) { cards.hidden = true; }
      if (table) { table.hidden = false; }
    });
    window.addEventListener('afterprint', function () {
      if (beforePrintMode) { apply(beforePrintMode, false); beforePrintMode = null; }
    });
    var saved = 'table';
    try {
      saved = (window.RafdPrefs ? window.RafdPrefs.migrate(key) : localStorage.getItem(key)) || 'table';
    } catch (e) {}
    apply(saved, false);
    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () { apply(btn.getAttribute('data-spare-view'), true); });
    });
  }
})();
</script>

<!-- Movements Modal -->
<div class="modal fade" id="movesModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="movesModalTitle"><?= t('parts_moves_modal_title') ?></h5>
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">

        <div id="movesAlert" class="alert alert-danger d-none"></div>

        <div class="table-responsive">
          <table class="table table-sm table-hover tablex align-middle mb-0">
            <thead>
              <tr>
                <th class="text-nowrap"><?= t('parts_date') ?></th>
                <th class="text-nowrap"><?= t('parts_time') ?></th>
                <th class="text-nowrap"><?= t('parts_movement') ?></th>
                <th class="text-nowrap"><?= t('parts_location') ?></th>
                <th class="text-nowrap"><?= t('parts_user') ?></th>
                <th><?= t('parts_note') ?></th>
              </tr>
            </thead>
            <tbody id="movesTbody">
              <tr><td colspan="6" class="text-center td-muted py-4">...</td></tr>
            </tbody>
          </table>
        </div>

      </div>
    </div>
  </div>
</div>

<script>
(function () {
  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[m]));
  }

  const modalEl = document.getElementById('movesModal');
  const titleEl = document.getElementById('movesModalTitle');
  const tbodyEl = document.getElementById('movesTbody');
  const alertEl = document.getElementById('movesAlert');

  if (!modalEl || !titleEl || !tbodyEl || !alertEl) return;
  if (modalEl.dataset.bound) return;
  modalEl.dataset.bound = '1';

  function showError(msg) {
    alertEl.classList.remove('d-none');
    alertEl.textContent = msg;
  }

  function hideError() {
    alertEl.classList.add('d-none');
    alertEl.textContent = '';
  }

  function setLoading() {
    tbodyEl.innerHTML = '<tr><td colspan="6" class="text-center td-muted py-4">' + <?= json_encode(t('parts_loading'), JSON_UNESCAPED_UNICODE) ?> + '</td></tr>';
  }

  function splitDT(x) {
    if (!x) return { d: '', t: '' };
    const s = String(x);
    if (s.includes(' ')) {
      const parts = s.split(' ');
      return { d: parts[0] || '', t: parts[1] || '' };
    }
    return { d: '', t: s };
  }

  function renderRows(rows) {
    if (!rows || !rows.length) {
      tbodyEl.innerHTML = '<tr><td colspan="6" class="text-center td-muted py-4">' + <?= json_encode(t('parts_no_moves'), JSON_UNESCAPED_UNICODE) ?> + '</td></tr>';
      return;
    }

    tbodyEl.innerHTML = rows.map(r => {
      const dt   = splitDT(r.time_full ?? r.time ?? '');
      const date = esc(r.date ?? dt.d);
      const time = esc(r.time ?? dt.t);

      return `
        <tr>
          <td class="text-nowrap" dir="ltr">${date}</td>
          <td class="text-nowrap" dir="ltr">${time}</td>
          <td class="fw-bold">${esc(r.move)}</td>
          <td class="td-muted">${esc(r.location)}</td>
          <td class="td-muted">${esc(r.user)}</td>
          <td>${esc(r.note)}</td>
        </tr>
      `;
    }).join('');
  }

  modalEl.addEventListener('show.bs.modal', async (ev) => {
    const btn  = ev.relatedTarget;
    const id   = btn?.getAttribute('data-id');
    const name = btn?.getAttribute('data-name') || '';
    const pn   = btn?.getAttribute('data-pn') || '';

    titleEl.textContent = <?= json_encode(t('parts_moves_title_prefix'), JSON_UNESCAPED_UNICODE) ?> + `${name}${pn ? ` (PN: ${pn})` : ''}`;

    hideError();
    setLoading();

    try {
      const url  = <?= json_encode(url('spareparts/movements', ['id' => ''])) ?> + encodeURIComponent(id);
      const res  = await fetch(url, { credentials: 'same-origin' });
      const data = await res.json();

      if (!data || data.ok !== true) {
        showError((data && data.message) ? data.message : <?= json_encode(t('parts_moves_fetch_error'), JSON_UNESCAPED_UNICODE) ?>);
        renderRows([]);
        return;
      }

      renderRows(data.rows || []);
    } catch (e) {
      showError(<?= json_encode(t('parts_moves_fetch_error_detail'), JSON_UNESCAPED_UNICODE) ?> + (e?.message || e));
      renderRows([]);
    }
  });
})();
</script>

<?php if ($canAdjustParts): ?>
  <!-- Custom Adjust Modal -->
  <div class="modal fade" id="customAdjustModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="<?= url('spareparts/adjust') ?>" class="modal-content" id="customAdjustForm">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" id="adjPartId" value="">
        <input type="hidden" name="delta" id="adjDeltaVal" value="">
        <input type="hidden" name="location_id" id="adjLocId" value="">
        <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">

        <div class="modal-header">
          <h5 class="modal-title fw-bold"><?= t('parts_adjust_modal_title') ?></h5>
          <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <div class="alert alert-light border small mb-3">
            <?= t('parts_part_label') ?> <strong id="adjPartName">-</strong> — <?= t('parts_current_balance') ?> <strong id="adjCurQty" dir="ltr">0</strong>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-bold"><?= t('parts_movement_type') ?></label>
              <select id="adjOpType" class="form-select">
                <option value="in"><?= t('parts_in_option') ?></option>
                <option value="out"><?= t('parts_out_option') ?></option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold"><?= t('parts_qty') ?></label>
              <input type="number" id="adjAmount" class="form-control" min="1" step="1" value="1" required>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-1 mb-3">
            <button type="button" class="btn btn-sm btn-outline-success quick-qty" data-op="in" data-val="5">+5</button>
            <button type="button" class="btn btn-sm btn-outline-success quick-qty" data-op="in" data-val="10">+10</button>
            <button type="button" class="btn btn-sm btn-outline-success quick-qty" data-op="in" data-val="15">+15</button>
            <button type="button" class="btn btn-sm btn-outline-warning text-dark quick-qty" data-op="out" data-val="5">-5</button>
          </div>

          <div>
            <label class="form-label small fw-bold"><?= t('parts_note_reason') ?></label>
            <input type="text" name="note" class="form-control" placeholder="<?= t('parts_note_placeholder') ?>">
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('parts_cancel') ?></button>
          <button type="submit" class="btn btn-primary"><?= t('parts_confirm_movement') ?></button>
        </div>
      </form>
    </div>
  </div>

  <script>
  document.addEventListener('DOMContentLoaded', function () {
    const adjModal = document.getElementById('customAdjustModal');
    const adjForm  = document.getElementById('customAdjustForm');
    if (!adjModal || !adjForm) return;

    if (adjModal.parentElement !== document.body) {
      document.body.appendChild(adjModal);
    }

    let currentStock = 0;

    adjModal.addEventListener('show.bs.modal', function (ev) {
      const btn = ev.relatedTarget;
      currentStock = parseInt(btn?.getAttribute('data-qty') || '0', 10);

      document.getElementById('adjPartId').value         = btn?.getAttribute('data-id') || '';
      document.getElementById('adjLocId').value          = btn?.getAttribute('data-loc') || '0';
      document.getElementById('adjPartName').textContent = btn?.getAttribute('data-name') || '-';
      document.getElementById('adjCurQty').textContent   = currentStock;
      document.getElementById('adjOpType').value         = 'in';
      document.getElementById('adjAmount').value         = '1';

      setTimeout(() => document.getElementById('adjAmount')?.select(), 150);
    });

    adjModal.querySelectorAll('.quick-qty').forEach(function (qBtn) {
      qBtn.addEventListener('click', function () {
        document.getElementById('adjOpType').value = this.getAttribute('data-op');
        document.getElementById('adjAmount').value = this.getAttribute('data-val');
      });
    });

    adjForm.addEventListener('submit', function (e) {
      const op  = document.getElementById('adjOpType').value;
      const amtRaw = String(document.getElementById('adjAmount').value || '').trim();
      if (!/^\d+$/.test(amtRaw) || parseInt(amtRaw, 10) <= 0) {
        alert(<?= json_encode(t('parts_qty_invalid'), JSON_UNESCAPED_UNICODE) ?>);
        e.preventDefault();
        return;
      }
      const amt = parseInt(amtRaw, 10);
      if (op === 'out' && amt > currentStock) {
        alert(<?= json_encode(t('parts_out_exceeds'), JSON_UNESCAPED_UNICODE) ?>.replace('{amt}', amt).replace('{stock}', currentStock));
        e.preventDefault();
        return;
      }
      document.getElementById('adjDeltaVal').value = (op === 'out') ? -amt : amt;
    });
  });
  </script>
<?php endif; ?>

<?php if (!empty($printMode)): ?>
  <script>
    window.addEventListener('load', () => {
      window.print();
      window.onafterprint = () => window.close();
    });
  </script>
<?php endif; ?>

<?php officialPrintFooter(); ?>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>