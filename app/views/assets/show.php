<?php
// app/views/assets/show.php

require_once APPROOT . '/views/layouts/header.php';

if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
  require_once APPROOT . '/models/DeviceSpec.php';
}

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('assetShowStatusUi')) {
  function assetShowStatusUi(string $s): array {
    $low = strtolower(trim($s));
    if (in_array($low, ['active', 'available', 'نشط'], true)) {
      return ['ok', t('assets_status_active'), 'bi-check-circle'];
    }
    if (in_array($low, ['repair', 'maintenance', 'صيانة'], true)) {
      return ['warn', t('assets_status_repair'), 'bi-tools'];
    }
    if (in_array($low, ['inactive', 'retired', 'غير نشط'], true)) {
      return ['muted', t('assets_status_inactive'), 'bi-pause-circle'];
    }
    if (in_array($low, ['lost', 'broken', 'مفقود'], true)) {
      return ['danger', $low === 'broken' ? t('assets_status_broken') : t('assets_status_lost'), 'bi-exclamation-octagon'];
    }
    return ['muted', ($s !== '' ? $s : '—'), 'bi-circle'];
  }
}

if (!function_exists('assetShowWarrantyUi')) {
  function assetShowWarrantyUi(string $dateStr): array {
    $dateStr = trim($dateStr);
    if ($dateStr === '' || $dateStr === '-') {
      return ['cls' => 'muted', 'text' => t('assets_warranty_unspecified'), 'icon' => 'bi-dash-circle'];
    }

    try {
      $w     = new DateTime($dateStr);
      $today = new DateTime('today');
      $days  = (int)$today->diff($w)->format('%r%a');

      if ($days < 0)   return ['cls' => 'danger', 'text' => t('assets_warranty_expired'),          'icon' => 'bi-x-circle'];
      if ($days <= 30) return ['cls' => 'warn',   'text' => t('assets_warranty_soon_days', ['days' => $days]), 'icon' => 'bi-exclamation-triangle'];
      return ['cls' => 'ok', 'text' => t('assets_warranty_ok_days', ['days' => $days]), 'icon' => 'bi-shield-check'];
    } catch (Throwable $e) {
      return ['cls' => 'muted', 'text' => $dateStr, 'icon' => 'bi-dash-circle'];
    }
  }
}

$a = $data['asset'] ?? null;
if (!$a) {
  echo '<div class="page-wrap"><div class="alert alert-danger">' . t('assets_show_not_found') . '</div>'
     . '<a href="' . url('assets/index') . '" class="btn btn-light border btn-soft"><i class="bi bi-arrow-right ms-1"></i> ' . t('assets_back_to_list') . '</a></div>';
  require_once APPROOT . '/views/layouts/footer.php';
  return;
}

$id       = (int)($a->id ?? 0);
$tag      = (string)($a->asset_tag ?? '');
$serial   = (string)($a->serial_no ?? ($a->serial ?? ''));
$mac      = (string)($a->mac_address ?? '');
$host     = (string)($a->host_name ?? '');
$type     = (string)($a->type ?? '');
$brand    = (string)($a->brand ?? '');
$model    = (string)($a->model ?? '');
$status   = (string)($a->status ?? 'Active');
$loc      = (string)($a->location_name ?? ($a->location ?? ''));
$purchase = (string)($a->purchase_date ?? '');
$warranty = (string)($a->warranty_expiry ?? '');
$notes    = (string)($a->notes ?? '');

// صلاحية تعديل هذا الأصل
$canEditThisAsset = (!function_exists('can') || can('assets.edit'))
  && (!function_exists('canAccessAssetRow') || canAccessAssetRow($a));

// QR URL
if (!empty($data['qrUrl'])) {
  $viewUrl = (string)$data['qrUrl'];
} else {
  $viewUrl = function_exists('absoluteUrl')
    ? absoluteUrl('assets/show', ['id' => $id])
    : absoluteUrl('assets/show', ['id' => $id]);
}

$qrImg = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=0&data=' . rawurlencode(trim($viewUrl));

// المواصفات الفعلية: قيمة الجهاز الخاصة (override) وإلا قيمة بطاقة الكتالوج
$specValues = [];
foreach (['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $sf) {
  $own = trim((string)($a->$sf ?? ''));
  $cat = trim((string)($a->{'spec_' . $sf} ?? ''));
  $specValues[$sf] = $own !== '' ? $own : $cat;
}
$specCardName = trim((string)($a->spec_name ?? ''));
$hasSpecs = $specCardName !== '' || implode('', $specValues) !== '';

[$stCls, $stLbl, $stIcon] = assetShowStatusUi($status);
$wb = assetShowWarrantyUi($warranty);
$bm = trim($brand . ' ' . $model);
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-pc-display text-primary ms-2"></i> <?= t('assets_show_title') ?>
      </h1>
      <div class="page-sub d-flex align-items-center flex-wrap gap-2 mt-1">
        <span><?= t('assets_tag_label') ?> <strong dir="ltr"><?= h($tag !== '' ? $tag : '—') ?></strong></span>
        <span class="td-muted">•</span>
        <span dir="ltr">ID: #<?= $id ?></span>
      </div>
    </div>

    <div class="page-actions no-print">
      <?php if ($canEditThisAsset): ?>
        <a href="<?= url('assets/edit', ['id' => $id]) ?>" class="btn btn-primary btn-soft">
          <i class="bi bi-pencil-square ms-1"></i> <?= t('assets_edit') ?>
        </a>
      <?php endif; ?>
      <a href="<?= url('assets/print', ['id' => $id]) ?>" target="_blank" rel="noopener" class="btn btn-light border btn-soft">
        <i class="bi bi-printer ms-1"></i> <?= t('assets_print') ?>
      </a>
      <a href="<?= url('assets/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('assets_back_to_list') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('asset_msg'); flash('asset_message'); flash('access_denied'); } ?>
  <?php $custodyPending = $data['custody_pending'] ?? null; ?>
  <?php if ($custodyPending): ?>
    <?php $meId = (int)($_SESSION['user_id'] ?? 0); ?>
    <div class="cardx mb-3">
      <div class="card-header d-flex align-items-center gap-2">
        <i class="bi bi-arrow-left-right text-warning"></i>
        <span><?= t('custody_pending_title') ?></span>
        <span class="badgex warn"><?= t('custody_pending_badge') ?></span>
      </div>
      <div class="cardx-body">
        <div class="mb-2"><?= t('custody_pending_text', [
          'from' => (string)($custodyPending->from_name ?? ''),
          'to' => trim((string)($custodyPending->to_name ?? '')) !== ''
            ? (string)$custodyPending->to_name : t('custody_clear'),
          'manager' => (string)($custodyPending->manager_name ?? ''),
        ]) ?></div>
        <?php if ((int)$custodyPending->manager_id === $meId
            || (function_exists('isSuperAdmin') && isSuperAdmin())): ?>
          <form method="post" action="<?= url('assets/custody_decide') ?>" class="d-flex flex-wrap gap-2 align-items-center no-print">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="request_id" value="<?= (int)$custodyPending->id ?>">
            <input type="text" name="reason" class="form-control" style="max-width:320px"
                   placeholder="<?= t('custody_reason_placeholder') ?>" maxlength="500">
            <button type="submit" name="decision" value="approve" class="btn btn-success btn-soft">
              <i class="bi bi-check2 ms-1"></i> <?= t('custody_approve') ?>
            </button>
            <button type="submit" name="decision" value="reject" class="btn btn-outline-danger btn-soft">
              <i class="bi bi-x-lg ms-1"></i> <?= t('custody_reject') ?>
            </button>
          </form>
        <?php elseif ((int)($custodyPending->requested_by ?? 0) === $meId): ?>
          <form method="post" action="<?= url('assets/custody_cancel') ?>" class="no-print">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="request_id" value="<?= (int)$custodyPending->id ?>">
            <button type="submit" class="btn btn-outline-secondary btn-soft"><?= t('custody_cancel_request') ?></button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
<?php
$repeatFaultGroup = null;
try {
    if (!class_exists('RepeatFault') && defined('APPROOT') && is_file(APPROOT . '/models/RepeatFault.php')) {
        require_once APPROOT . '/models/RepeatFault.php';
    }
    if (class_exists('RepeatFault')) $repeatFaultGroup = (new RepeatFault())->groupForEntity('asset', $id);
} catch (Throwable $e) {}
?>
<?php if ($repeatFaultGroup): ?>
  <div class="mb-3"><a class="badgex repeat-fault text-decoration-none" href="<?= url('reports/repeat_faults') ?>"><i class="bi bi-arrow-repeat"></i> <?= t('repeat_fault_count_badge', ['count' => (int)$repeatFaultGroup['ticket_count'], 'days' => (int)$repeatFaultGroup['window_days']]) ?></a></div>
<?php endif; ?>

  <div class="row g-3">

    <!-- بطاقة المواصفات والبيانات -->
    <div class="col-lg-8">
      <div class="cardx h-100">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-card-list text-primary"></i>
            <span><?= t('assets_card_title') ?></span>
          </div>

          <div class="d-flex flex-wrap gap-2">
            <span class="badgex <?= h($stCls) ?>">
              <i class="bi <?= h($stIcon) ?>"></i> <?= t('assets_status_label') ?> <?= h($stLbl) ?>
            </span>
            <span class="badgex <?= h($wb['cls']) ?>">
              <i class="bi <?= h($wb['icon']) ?>"></i> <?= t('assets_warranty_label') ?> <?= h($wb['text']) ?>
            </span>
          </div>
        </div>

        <div class="cardx-body">
          <div class="row g-3">

            <div class="col-md-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_tag') ?></div>
                <div class="fs-5 fw-bold" dir="ltr" style="text-align:right;"><?= h($tag !== '' ? $tag : '—') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_serial') ?></div>
                <div class="fs-5 fw-bold" dir="ltr" style="text-align:right;"><?= h($serial !== '' ? $serial : '—') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_mac') ?></div>
                <div class="fw-bold" dir="ltr" style="text-align:right;"><?= h($mac !== '' ? $mac : '—') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_host') ?></div>
                <div class="fw-bold" dir="ltr" style="text-align:right;"><?= h($host !== '' ? $host : '—') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_type') ?></div>
                <div class="fw-bold"><?= h($type !== '' ? $type : '—') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_brand_model') ?></div>
                <div class="fw-bold"><?= h($bm !== '' ? $bm : '—') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_location') ?></div>
                <div class="fw-bold"><?= h($loc !== '' ? $loc : t('assets_unspecified')) ?></div>
              </div>
            </div>

            <div class="col-md-3 col-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_purchase') ?></div>
                <div class="fw-bold" dir="ltr" style="text-align:right;"><?= h($purchase !== '' ? $purchase : '—') ?></div>
              </div>
            </div>

            <div class="col-md-3 col-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_warranty_expiry') ?></div>
                <div class="fw-bold" dir="ltr" style="text-align:right;"><?= h($warranty !== '' ? $warranty : '—') ?></div>
              </div>
            </div>

            <div class="col-12">
              <div class="stat-tile">
                <div class="td-muted small fw-semibold mb-1"><?= t('assets_field_notes') ?></div>
                <div style="line-height: 1.8;"><?= nl2br(h($notes !== '' ? $notes : '—')) ?></div>
              </div>
            </div>

          </div>
        </div>
      </div>
    </div>

    <!-- بطاقة رمز QR -->
    <div class="col-lg-4">
      <div class="cardx h-100">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-qr-code text-primary"></i>
          <span><?= t('assets_qr_title') ?></span>
        </div>

        <div class="cardx-body text-center d-flex flex-column align-items-center justify-content-center">
          <div class="qr-frame mb-2">
            <img src="<?= h($qrImg) ?>" alt="QR Code" class="img-fluid" style="max-width: 210px; display: block;">
          </div>

          <div class="td-muted small mb-3"><?= t('assets_qr_hint') ?></div>

          <?= localQrWarningHtml($viewUrl, 'w-100') ?>

          <div class="d-grid gap-2 w-100 no-print">
            <a class="btn btn-primary btn-soft" href="<?= h($qrImg) ?>" target="_blank" rel="noopener">
              <i class="bi bi-box-arrow-up-left ms-1"></i> <?= t('assets_qr_open') ?>
            </a>

            <button class="btn btn-light border btn-soft" type="button" id="copyAssetLinkBtn" data-copy="<?= h($viewUrl) ?>">
              <i class="bi bi-link-45deg ms-1"></i> <?= t('assets_copy_link') ?>
            </button>
          </div>
        </div>
      </div>
    </div>

  </div>


  <!-- قسم مواصفات الجهاز -->
  <div class="cardx mt-3">
    <div class="card-header d-flex align-items-center gap-2">
      <i class="bi bi-cpu text-primary"></i>
      <span><?= t('specs_section_title') ?></span>
      <?php if ($hasSpecs && class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierBadgeHtml')): ?>
        <?= DeviceSpec::tierBadgeHtml($specValues) ?>
      <?php endif; ?>
      <?php if ($specCardName !== ''): ?>
        <span class="badgex muted ms-auto">
          <i class="bi bi-collection"></i> <?= t('specs_catalog_card') ?>: <?= h($specCardName) ?>
        </span>
      <?php endif; ?>
    </div>
    <div class="cardx-body">
      <?php if (!$hasSpecs): ?>
        <div class="td-muted"><?= t('specs_none') ?></div>
      <?php else: ?>
        <div class="row g-3">
          <?php foreach ($specValues as $sf => $sv): ?>
            <div class="col-md-3 col-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('specs_' . $sf) ?></div>
                <div class="fw-bold"><?= h($sv !== '' ? $sv : '—') ?></div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if ($specCardName !== ''): ?>
            <div class="col-md-3 col-6">
              <div class="stat-tile h-100">
                <div class="td-muted small fw-semibold mb-1"><?= t('specs_catalog_card') ?></div>
                <div class="fw-bold"><?= h($specCardName) ?></div>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <?php
    $compatParts = is_array($data['compat_parts'] ?? null) ? $data['compat_parts'] : [];
    $canSpareParts = !empty($data['can_spare_parts']);
    $compatForType = false;
    $compatHasType = !empty($data['compat_has_type']);
    require APPROOT . '/views/assets/_compat_parts.php';
  ?>

</div>

<script>
(function () {
  const btn = document.getElementById('copyAssetLinkBtn');
  if (!btn) return;
  const defaultHtml = btn.innerHTML;

  btn.addEventListener('click', function () {
    const url = btn.getAttribute('data-copy') || window.location.href;
    if (!navigator.clipboard) return;
    navigator.clipboard.writeText(url).then(function () {
      btn.innerHTML = '<i class="bi bi-check2-circle text-success ms-1"></i> ' + <?= json_encode(t('assets_link_copied')) ?>;
      setTimeout(function () {
        btn.innerHTML = defaultHtml;
      }, 1400);
    });
  });
})();
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>