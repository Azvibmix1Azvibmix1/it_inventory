<?php
// app/views/assets/my_assets.php — عهدتي: الأجهزة المسجلة بعهدة المستخدم الحالي بس

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('myAssetsStatusUi')) {
  function myAssetsStatusUi(string $st): array {
    $sLower = strtolower(trim($st));
    if (in_array($sLower, ['active', 'available', 'نشط'], true)) {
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
    if (in_array($sLower, ['broken', 'معطّل'], true)) {
      return ['danger', t('assets_status_broken'), 'bi-exclamation-octagon'];
    }
    return ['muted', ($st !== '' ? $st : '—'), 'bi-circle'];
  }
}

if (!function_exists('myAssetsWarrantyUi')) {
  function myAssetsWarrantyUi($a): array {
    $dateStr = trim((string)($a->warranty_expiry ?? ($a->warranty_expiry_date ?? ($a->warranty_end ?? ''))));
    if ($dateStr === '' || $dateStr === '-') {
      return ['cls' => 'muted', 'text' => t('assets_warranty_unspecified'), 'icon' => 'bi-dash-circle'];
    }
    try {
      $w     = new DateTime($dateStr);
      $today = new DateTime('today');
      $days  = (int)$today->diff($w)->format('%r%a');
      if ($days < 0)   return ['cls' => 'danger', 'text' => t('assets_warranty_expired'), 'icon' => 'bi-x-circle'];
      if ($days <= 30) return ['cls' => 'warn', 'text' => t('assets_warranty_soon_days', ['days' => $days]), 'icon' => 'bi-exclamation-triangle'];
      return ['cls' => 'ok', 'text' => t('assets_warranty_ok_days', ['days' => $days]), 'icon' => 'bi-shield-check'];
    } catch (Throwable $e) {
      return ['cls' => 'muted', 'text' => $dateStr, 'icon' => 'bi-dash-circle'];
    }
  }
}

$assets = $data['assets'] ?? [];
if (!is_array($assets)) $assets = [];
$canEditAssets = !function_exists('can') || can('assets.edit');
?>

<div class="page-wrap">

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-person-check text-primary ms-2"></i> <?= t('dash_action_my_custody') ?>
      </h1>
      <div class="page-sub"><?= t('assets_index_results') ?> <strong><?= count($assets) ?></strong> <?= t('assets_index_devices') ?></div>
    </div>
    <div class="page-actions no-print">
      <a href="<?= url('assets/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-pc-display ms-1"></i> <?= t('assets_back_to_list') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('asset_message'); flash('asset_msg'); flash('access_denied'); } ?>

  <?php if (empty($assets)): ?>
    <div class="cardx"><div class="cardx-body text-center py-5 td-muted">
      <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
      <?= t('dash_custody_empty') ?>
    </div></div>
  <?php else: ?>

  <!-- بطاقات الجوال -->
  <div class="d-md-none no-print">
    <?php foreach ($assets as $a): ?>
      <?php
        $id     = (int)($a->id ?? 0);
        $tag    = (string)($a->asset_tag ?? '');
        $serial = (string)($a->serial_no ?? ($a->serial ?? ''));
        $typeV  = (string)($a->type ?? '');
        $bm     = trim((string)($a->brand ?? '') . ' ' . (string)($a->model ?? ''));
        $loc    = (string)($a->location_name ?? '');
        [$stCls, $stLbl, $stIcon] = myAssetsStatusUi((string)($a->status ?? 'Active'));
        $wb = myAssetsWarrantyUi($a);
      ?>
      <div class="cardx mb-2">
        <div class="cardx-body">
          <div class="d-flex justify-content-between align-items-start gap-2">
            <div>
              <div class="fw-bold"><?= h($bm !== '' ? $bm : ($typeV !== '' ? $typeV : '—')) ?></div>
              <div class="small td-muted">
                <?php if ($typeV !== '' && $bm !== ''): ?><?= h($typeV) ?> · <?php endif; ?>
                <span dir="ltr"><?= h($tag !== '' ? $tag : '—') ?></span>
              </div>
            </div>
            <span class="badgex <?= h($stCls) ?>"><i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?></span>
          </div>
          <div class="small td-muted mt-2">
            <div><?= t('assets_col_serial') ?>: <span dir="ltr"><?= h($serial !== '' ? $serial : '—') ?></span></div>
            <div><?= t('assets_col_location') ?>: <?= h($loc !== '' ? $loc : t('assets_unspecified')) ?></div>
            <div><?= t('assets_col_warranty') ?>:
              <span class="badgex <?= h($wb['cls']) ?>"><i class="bi <?= h($wb['icon']) ?>"></i> <?= h($wb['text']) ?></span>
            </div>
          </div>
          <a href="<?= url('assets/show', ['id' => $id]) ?>" class="btn btn-sm btn-outline-primary btn-soft mt-3">
            <i class="bi bi-eye ms-1"></i> <?= t('assets_view_details') ?>
          </a>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- جدول الشاشات الأكبر والطباعة -->
  <div class="cardx d-none d-md-block d-print-block">
    <div class="cardx-body p-0">
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0">
          <thead>
            <tr>
              <th style="width: 55px">#</th>
              <th><?= t('assets_col_tag') ?></th>
              <th><?= t('assets_col_serial') ?></th>
              <th><?= t('assets_col_type') ?></th>
              <th><?= t('assets_brand_model') ?></th>
              <th><?= t('assets_col_location') ?></th>
              <th><?= t('assets_col_warranty') ?></th>
              <th><?= t('assets_col_status') ?></th>
              <th class="text-center no-print"><?= t('assets_col_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($assets as $i => $a): ?>
              <?php
                $id     = (int)($a->id ?? 0);
                $tag    = (string)($a->asset_tag ?? '');
                $serial = (string)($a->serial_no ?? ($a->serial ?? ''));
                $typeV  = (string)($a->type ?? '');
                $bm     = trim((string)($a->brand ?? '') . ' ' . (string)($a->model ?? ''));
                $loc    = (string)($a->location_name ?? '');
                [$stCls, $stLbl, $stIcon] = myAssetsStatusUi((string)($a->status ?? 'Active'));
                $wb = myAssetsWarrantyUi($a);
                $canEditThisRow = $canEditAssets
                  && (!function_exists('canAccessAssetRow') || canAccessAssetRow($a));
              ?>
              <tr>
                <td class="td-muted small" dir="ltr"><?= $i + 1 ?></td>
                <td class="fw-bold text-nowrap" dir="ltr"><?= h($tag !== '' ? $tag : '—') ?></td>
                <td class="td-muted text-nowrap" dir="ltr"><?= h($serial !== '' ? $serial : '—') ?></td>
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
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <?php endif; ?>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
