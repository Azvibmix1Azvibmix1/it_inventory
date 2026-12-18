<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$session  = $data['session'];
$summary  = $data['summary'] ?? [];
$scanned  = $summary['scanned'] ?? [];
$missing  = $summary['missing'] ?? [];
$expected = (int)($summary['expected_count'] ?? 0);
$isActive = (($session->status ?? '') === 'active');
$sid      = (int)$session->id;
// Display-only labels for raw asset status values (matching logic unchanged)
$assetStatusLabels = [
    'active' => t('stocktake_asset_status_active'), 'نشط' => t('stocktake_asset_status_active'),
    'repair' => t('stocktake_asset_status_repair'), 'maintenance' => t('stocktake_asset_status_repair'), 'صيانة' => t('stocktake_asset_status_repair'),
    'inactive' => t('stocktake_asset_status_inactive'), 'retired' => t('stocktake_asset_status_inactive'), 'غير نشط' => t('stocktake_asset_status_inactive'),
    'lost' => t('stocktake_asset_status_lost'), 'مفقود' => t('stocktake_asset_status_lost'),
    'broken' => t('stocktake_asset_status_broken'), 'معطّل' => t('stocktake_asset_status_broken'),
    'disposed' => t('stocktake_asset_status_disposed'), 'مستبعد' => t('stocktake_asset_status_disposed'),
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <div class="d-flex align-items-center gap-2 mb-1">
      <a href="<?= url('stocktake/index') ?>" class="btn btn-sm btn-light border" style="border-radius: 10px;">
        <i class="bi bi-arrow-right"></i>
      </a>
      <h4 class="fw-bold mb-0"><?= htmlspecialchars((string)$session->title, ENT_QUOTES, 'UTF-8') ?></h4>
    </div>
    <p class="text-muted small mb-0">
      <?= t('stocktake_location_colon') ?> <strong><?= htmlspecialchars((string)($session->location_name ?? t('stocktake_all_locations')), ENT_QUOTES, 'UTF-8') ?></strong>
      &nbsp;|&nbsp; <?= t('stocktake_status_colon') ?>
      <span class="badge <?= $isActive ? 'bg-success' : 'bg-secondary' ?>">
        <?= $isActive ? t('stocktake_status_active') : t('stocktake_status_closed') ?>
      </span>
    </p>
  </div>

  <?php if ($isActive) { ?>
    <form method="POST" action="<?= url('stocktake/complete') ?>"
          onsubmit="return confirm(<?= json_encode(t('stocktake_complete_confirm'), JSON_UNESCAPED_UNICODE) ?>);">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="session_id" value="<?= $sid ?>">
      <button type="submit" class="btn btn-success px-4" style="border-radius: 12px;">
        <i class="bi bi-check2-all ms-1"></i> <?= t('stocktake_complete') ?>
      </button>
    </form>
  <?php } ?>
</div>

<?php if (function_exists('flash')) { flash('stocktake_msg'); } ?>

<!-- بطاقات العداد الفوري -->
<div class="row g-3 mb-4">
  <div class="col-4">
    <div class="cardx p-3 text-center">
      <div class="small text-muted fw-bold"><?= t('stocktake_expected') ?></div>
      <div class="h3 fw-bold mb-0 text-primary" id="cntExpected" dir="ltr"><?= $expected ?></div>
    </div>
  </div>
  <div class="col-4">
    <div class="cardx p-3 text-center">
      <div class="small text-muted fw-bold"><?= t('stocktake_scanned_label') ?></div>
      <div class="h3 fw-bold mb-0 text-success" id="cntScanned" dir="ltr"><?= count($scanned) ?></div>
    </div>
  </div>
  <div class="col-4">
    <div class="cardx p-3 text-center">
      <div class="small text-muted fw-bold"><?= t('stocktake_missing_label') ?></div>
      <div class="h3 fw-bold mb-0 text-danger" id="cntMissing" dir="ltr"><?= count($missing) ?></div>
    </div>
  </div>
</div>

<?php if ($isActive) { ?>
  <!-- منطقة الماسح بالكاميرا + الإدخال اليدوي -->
  <div class="row g-3 mb-4">
    <div class="col-lg-6">
      <div class="cardx p-3 h-100">
        <div class="d-flex justify-content-between align-items-center mb-2">
          <h6 class="fw-bold mb-0"><i class="bi bi-camera text-primary ms-1"></i> <?= t('stocktake_camera_title') ?></h6>
          <button type="button" id="toggleCamBtn" class="btn btn-sm btn-primary" style="border-radius: 10px;">
            <i class="bi bi-play-fill ms-1"></i> <?= t('stocktake_start_camera') ?>
          </button>
        </div>
        <div id="qrReaderBox" style="width: 100%; border-radius: 12px; overflow: hidden; background: #111; min-height: 220px;" class="d-flex align-items-center justify-content-center text-white-50 small">
          <?= t('stocktake_camera_hint') ?>
        </div>
      </div>
    </div>

    <div class="col-lg-6">
      <div class="cardx p-3 h-100 d-flex flex-column justify-content-between">
        <div>
          <h6 class="fw-bold mb-2"><i class="bi bi-upc-scan text-primary ms-1"></i> <?= t('stocktake_manual_title') ?></h6>
          <p class="small text-muted"><?= t('stocktake_manual_hint') ?></p>

          <form id="manualScanForm" class="d-flex gap-2 mb-3">
            <input type="text" id="manualCodeInput" class="form-control" dir="ltr"
                   placeholder="<?= t('stocktake_manual_placeholder') ?>" autofocus>
            <button type="submit" class="btn btn-primary px-4"><?= t('stocktake_record') ?></button>
          </form>
        </div>

        <div id="scanFeedback" class="alert alert-light border mb-0 small">
          <?= t('stocktake_waiting') ?>
        </div>
      </div>
    </div>
  </div>
<?php } ?>

<!-- تبويبات: الأجهزة الممسوحة / الأجهزة المتبقية -->
<div class="cardx">
  <div class="card-header">
    <ul class="nav nav-tabs card-header-tabs" role="tablist">
      <li class="nav-item">
        <button class="nav-link active fw-bold" data-bs-toggle="tab" data-bs-target="#tabScanned" type="button">
          <i class="bi bi-check-circle text-success ms-1"></i> <?= t('stocktake_tab_scanned') ?> (<span id="tabCntScanned"><?= count($scanned) ?></span>)
        </button>
      </li>
      <li class="nav-item">
        <button class="nav-link fw-bold" data-bs-toggle="tab" data-bs-target="#tabMissing" type="button">
          <i class="bi bi-exclamation-circle text-danger ms-1"></i> <?= t('stocktake_tab_missing') ?> (<span id="tabCntMissing"><?= count($missing) ?></span>)
        </button>
      </li>
    </ul>
  </div>

  <div class="tab-content">
    <!-- جدول الممسوحة -->
    <div class="tab-pane fade show active" id="tabScanned">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Tag</th>
              <th><?= t('stocktake_col_device') ?></th>
              <th>Serial</th>
              <th><?= t('stocktake_col_registered_location') ?></th>
              <th><?= t('stocktake_col_scan_time') ?></th>
            </tr>
          </thead>
          <tbody id="scannedTableBody">
            <?php if (empty($scanned)) { ?>
              <tr id="emptyScannedRow">
                <td colspan="5" class="text-center py-4 text-muted"><?= t('stocktake_no_scans') ?></td>
              </tr>
            <?php } else { ?>
              <?php foreach ($scanned as $item) { ?>
                <?php $gName = trim(($item->brand ?? '') . ' ' . ($item->model ?? '')) ?: ($item->type ?? t('stocktake_device_fallback')); ?>
                <tr class="<?= !empty($item->is_misplaced) ? 'table-warning' : '' ?>">
                  <td class="fw-bold" dir="ltr"><?= htmlspecialchars((string)($item->asset_tag ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td>
                    <?= htmlspecialchars($gName, ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($item->is_misplaced)) { ?>
                      <span class="badge bg-warning text-dark ms-1"><?= t('stocktake_misplaced') ?></span>
                    <?php } ?>
                  </td>
                  <td class="text-muted" dir="ltr"><?= htmlspecialchars((string)($item->serial_no ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= htmlspecialchars((string)($item->location_name ?? t('stocktake_unspecified')), ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-muted small" dir="ltr"><?= htmlspecialchars((string)($item->scanned_at ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
              <?php } ?>
            <?php } ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- جدول المتبقية -->
    <div class="tab-pane fade" id="tabMissing">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th>Tag</th>
              <th><?= t('stocktake_col_device') ?></th>
              <th>Serial</th>
              <th><?= t('stocktake_col_status') ?></th>
              <th><?= t('stocktake_col_device_page') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($missing)) { ?>
              <tr>
                <td colspan="5" class="text-center py-4 text-success fw-bold">
                  <?= t('stocktake_all_scanned') ?>
                </td>
              </tr>
            <?php } else { ?>
              <?php foreach ($missing as $m) { ?>
                <?php
                      $mName = trim(($m->brand ?? '') . ' ' . ($m->model ?? '')) ?: ($m->type ?? t('stocktake_device_fallback'));
                      $rawStatus = trim((string)($m->status ?? '-'));
                      $statusLabel = $assetStatusLabels[strtolower($rawStatus)] ?? $rawStatus;
                    ?>
                <tr>
                  <td class="fw-bold" dir="ltr"><?= htmlspecialchars((string)($m->asset_tag ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= htmlspecialchars($mName, ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-muted" dir="ltr"><?= htmlspecialchars((string)($m->serial_no ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><span class="badge bg-secondary-subtle text-body border"><?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td>
                    <a href="<?= url('assets/show', ['id' => (int)$m->id]) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-light border">
                      <?= t('stocktake_open') ?>
                    </a>
                  </td>
                </tr>
              <?php } ?>
            <?php } ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php if ($isActive) { ?>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const sessionId   = <?= $sid ?>;
  const feedbackEl  = document.getElementById('scanFeedback');
  const tbodyEl     = document.getElementById('scannedTableBody');
  const manualForm  = document.getElementById('manualScanForm');
  const manualInput = document.getElementById('manualCodeInput');
  const toggleBtn   = document.getElementById('toggleCamBtn');

  let html5Qr = null;
  let camRunning = false;
  let lastScannedCode = '';
  let lastScanTime = 0;

  // صوت بيب خفيف عند المسح الناجح
  function playBeep(ok = true) {
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = ok ? 'sine' : 'sawtooth';
      osc.frequency.value = ok ? 880 : 240;
      gain.gain.value = 0.12;
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      setTimeout(() => { osc.stop(); ctx.close(); }, ok ? 130 : 300);
    } catch (e) {}
  }

  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[m]));
  }

  async function submitScan(code) {
    const clean = String(code || '').trim();
    if (!clean) return;

    // منع تكرار نفس الرمز خلال ثانيتين
    const now = Date.now();
    if (clean === lastScannedCode && (now - lastScanTime) < 2200) return;
    lastScannedCode = clean;
    lastScanTime = now;

    const fd = new FormData();
    const csrfInput = document.querySelector('input[name="csrf_token"]');
    if (csrfInput) fd.append('csrf_token', csrfInput.value);
    fd.append('session_id', sessionId);
    fd.append('code', clean);

    try {
      const res  = await fetch(<?= json_encode(url('stocktake/process_scan')) ?>, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin'
      });
      const data = await res.json();

      if (data.counts) {
        document.getElementById('cntScanned').textContent    = data.counts.scanned;
        document.getElementById('cntMissing').textContent    = data.counts.missing;
        document.getElementById('tabCntScanned').textContent = data.counts.scanned;
        document.getElementById('tabCntMissing').textContent = data.counts.missing;
      }

      if (data.type === 'success' || data.type === 'warning') {
        playBeep(true);
        feedbackEl.className = 'alert ' + (data.type === 'warning' ? 'alert-warning' : 'alert-success') + ' mb-0 small fw-bold';
        feedbackEl.textContent = data.message;

        const emptyRow = document.getElementById('emptyScannedRow');
        if (emptyRow) emptyRow.remove();

        if (data.asset) {
          const a = data.asset;
          const tr = document.createElement('tr');
          if (a.is_misplaced) tr.className = 'table-warning';
          tr.innerHTML = `
            <td class="fw-bold" dir="ltr">${esc(a.tag || '-')}</td>
            <td>${esc(a.name)} ${a.is_misplaced ? '<span class="badge bg-warning text-dark ms-1">' + <?= json_encode(t('stocktake_misplaced'), JSON_UNESCAPED_UNICODE) ?> + '</span>' : ''}</td>
            <td class="text-muted" dir="ltr">${esc(a.serial)}</td>
            <td>${esc(a.location_name)}</td>
            <td class="text-muted small" dir="ltr">${<?= json_encode(t('stocktake_js_now'), JSON_UNESCAPED_UNICODE) ?>}</td>
          `;
          tbodyEl.prepend(tr);
        }
      } else if (data.type === 'duplicate') {
        playBeep(true);
        feedbackEl.className = 'alert alert-info mb-0 small fw-bold';
        feedbackEl.textContent = data.message;
      } else {
        playBeep(false);
        feedbackEl.className = 'alert alert-danger mb-0 small fw-bold';
        feedbackEl.textContent = data.message || <?= json_encode(t('stocktake_js_unknown_code'), JSON_UNESCAPED_UNICODE) ?>;
      }
    } catch (e) {
      playBeep(false);
      feedbackEl.className = 'alert alert-danger mb-0 small';
      feedbackEl.textContent = <?= json_encode(t('stocktake_js_server_error'), JSON_UNESCAPED_UNICODE) ?>;
    }
  }

  manualForm.addEventListener('submit', function (e) {
    e.preventDefault();
    const val = manualInput.value;
    manualInput.value = '';
    manualInput.focus();
    submitScan(val);
  });

  toggleBtn.addEventListener('click', async function () {
    if (!window.Html5Qrcode) {
      alert(<?= json_encode(t('stocktake_js_camera_lib_error'), JSON_UNESCAPED_UNICODE) ?>);
      return;
    }

    if (!camRunning) {
      html5Qr = new Html5Qrcode('qrReaderBox');
      try {
        await html5Qr.start(
          { facingMode: 'environment' },
          { fps: 10, qrbox: { width: 220, height: 220 } },
          (decodedText) => { submitScan(decodedText); },
          () => {}
        );
        camRunning = true;
        toggleBtn.className = 'btn btn-sm btn-danger';
        toggleBtn.innerHTML = '<i class="bi bi-stop-fill ms-1"></i> ' + <?= json_encode(t('stocktake_stop_camera'), JSON_UNESCAPED_UNICODE) ?>;
      } catch (err) {
        alert(<?= json_encode(t('stocktake_js_camera_open_error'), JSON_UNESCAPED_UNICODE) ?>);
      }
    } else {
      await html5Qr.stop();
      camRunning = false;
      toggleBtn.className = 'btn btn-sm btn-primary';
      toggleBtn.innerHTML = '<i class="bi bi-play-fill ms-1"></i> ' + <?= json_encode(t('stocktake_start_camera'), JSON_UNESCAPED_UNICODE) ?>;
    }
  });
});
</script>
<?php } ?>

<?php require APPROOT . '/views/layouts/footer.php'; ?>