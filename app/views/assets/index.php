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
    if (empty($q['page'])) $q['page'] = 'assets/index';
    return 'index.php?' . http_build_query($q);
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
$canImportAssets = !function_exists('can') || can('assets.create');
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

// رابط تصدير CSV (يحافظ على الفلاتر)
$q2 = $_GET ?? [];
unset($q2['page']);
$exportHref = 'index.php?page=assets/exportcsv' . (!empty($q2) ? '&' . http_build_query($q2) : '');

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
      <div class="page-sub"><?= t('assets_index_results') ?> <strong><?= $resultsCount ?></strong> <?= t('assets_index_devices') ?></div>
    </div>

    <div class="page-actions no-print">
      <?php if ($canCreateAssets): ?>
        <a href="index.php?page=assets/add" class="btn btn-primary btn-soft">
          <i class="bi bi-plus-lg ms-1"></i> <?= t('assets_add_asset') ?>
        </a>
      <?php endif; ?>

      <?php if ($canImportAssets): ?>
        <a href="index.php?page=import/assets" class="btn btn-outline-success btn-soft">
          <i class="bi bi-file-earmark-arrow-up ms-1"></i> <?= t('assets_import_excel') ?>
        </a>
      <?php endif; ?>

      <a href="<?= h(buildAssetsUrl(['page' => 'assets/print'])) ?>" target="_blank" class="btn btn-light border btn-soft">
        <i class="bi bi-printer ms-1"></i> <?= t('assets_print') ?>
      </a>

      <?php if ($canExportAssets): ?>
        <a href="<?= h($exportHref) ?>" class="btn btn-success btn-soft">
          <i class="bi bi-file-earmark-excel ms-1"></i> <?= t('assets_export_excel') ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('asset_message'); flash('asset_msg'); flash('access_denied'); } ?>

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

      <form method="get" action="index.php" class="filters">
        <input type="hidden" name="page" value="assets/index">
        <?php if ($warranty !== ''): ?>
          <input type="hidden" name="warranty" value="<?= h($warranty) ?>">
        <?php endif; ?>

        <input type="text" class="form-control input-soft" name="q"
               value="<?= h($q) ?>"
               placeholder="<?= t('assets_search_placeholder') ?>">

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
          <a class="btn btn-light border btn-soft" href="index.php?page=assets/index">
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

                  $qrUrl = $baseUrl . '/index.php?page=assets/show&id=' . $id;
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
                  <td><?= h($bm !== '' ? $bm : '—') ?></td>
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
                      <a class="icon-btn" href="index.php?page=assets/show&id=<?= $id ?>" title="<?= t('assets_view_details') ?>">
                        <i class="bi bi-eye"></i>
                      </a>

                      <?php if ($canEditThisRow): ?>
                        <a class="icon-btn text-primary" href="index.php?page=assets/edit&id=<?= $id ?>" title="<?= t('assets_edit') ?>">
                          <i class="bi bi-pencil"></i>
                        </a>
                      <?php endif; ?>

                      <a class="icon-btn" target="_blank" href="index.php?page=assets/print&id=<?= $id ?>" title="<?= t('assets_print_card') ?>">
                        <i class="bi bi-printer"></i>
                      </a>

                      <a class="icon-btn text-success" target="_blank" href="<?= h($qrImg) ?>" title="<?= t('assets_qr_code') ?>">
                        <i class="bi bi-qr-code"></i>
                      </a>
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

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>