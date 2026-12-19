<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$locations = $data['locations'] ?? [];
$preview   = $data['preview'] ?? null;
$mapping   = $data['mapping'] ?? null;
$fields    = $data['fields'] ?? [];
$templates = $data['templates'] ?? [];
$sheetPick = $data['sheet_pick'] ?? null;
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-file-earmark-spreadsheet text-success ms-2"></i><?= t('import_title') ?>
    </h3>
    <p class="text-muted small mb-0"><?= t('import_subtitle') ?></p>
  </div>

  <div class="d-flex gap-2">
    <a href="<?= url('import/template') ?>" class="btn btn-outline-success" style="border-radius: 12px;">
      <i class="bi bi-download ms-1"></i> <?= t('import_download_template') ?>
    </a>
    <a href="<?= url('assets/index') ?>" class="btn btn-light border" style="border-radius: 12px;">
      <i class="bi bi-arrow-right ms-1"></i> <?= t('import_back_to_assets') ?>
    </a>
  </div>
</div>

<?php if (function_exists('flash')) { flash('import_msg'); } ?>

<?php
$labDetected = !empty($preview['lab_detected']) || !empty($mapping['lab_detected']);
$labSheets   = (int)($preview['lab_sheets'] ?? $mapping['lab_sheets'] ?? 1);
?>
<?php if ($labDetected) { ?>
  <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-3" role="alert" style="border-radius:12px;">
    <div style="max-width:760px;">
      <div class="fw-bold mb-1">
        <i class="bi bi-easel2 ms-1"></i><?= t('import_lab_detected_title') ?>
        <?php if ($labSheets > 1) { ?>
          <span class="badge bg-warning text-dark ms-1"><?= t('import_lab_detected_sheets', ['count' => $labSheets]) ?></span>
        <?php } ?>
      </div>
      <div class="small"><?= t('import_lab_detected_desc') ?></div>
    </div>
    <a href="<?= url('labs/index', ['open_import' => '1']) ?>" class="btn btn-warning fw-bold" style="border-radius:12px;">
      <i class="bi bi-file-earmark-spreadsheet ms-1"></i><?= t('import_lab_go_import') ?>
    </a>
  </div>
<?php } ?>

<?php if (!empty($sheetPick) && !empty($sheetPick['sheets'])) { ?>
  <div class="cardx p-4 mb-4">
    <h5 class="fw-bold mb-1"><i class="bi bi-file-earmark-spreadsheet text-primary ms-2"></i><?= t('import_sheet_pick_title') ?></h5>
    <?php if (!empty($sheetPick['file_name'])) { ?>
      <div class="small fw-bold mb-1"><?= t('import_preview_file', ['file' => htmlspecialchars((string)$sheetPick['file_name'], ENT_QUOTES, 'UTF-8')]) ?></div>
    <?php } ?>
    <p class="text-muted small mb-3"><?= t('import_sheet_pick_desc') ?></p>
    <form method="POST" action="<?= url('import/sheet') ?>" class="js-disable-on-submit">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="d-flex flex-column gap-2 mb-3">
        <?php $sheetFirst = true; ?>
        <?php foreach ((array)$sheetPick['sheets'] as $sheetIdx => $sheet) { ?>
          <label class="form-check border rounded-3 px-3 py-2 mb-0 d-flex flex-wrap align-items-center gap-2">
            <input type="radio" name="sheet_index" value="<?= (int)$sheetIdx ?>" class="form-check-input mt-0" <?= $sheetFirst ? 'checked' : '' ?> required>
            <?php $sheetFirst = false; ?>
            <span class="fw-bold"><?= htmlspecialchars((string)($sheet['name'] ?? ('#' . ((int)$sheetIdx + 1))), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="badge bg-light text-dark border"><?= t('import_sheet_rows', ['count' => (int)($sheet['row_count'] ?? 0)]) ?></span>
          </label>
        <?php } ?>
      </div>
      <div class="d-flex flex-wrap gap-2 justify-content-md-end">
        <button type="submit" formaction="<?= url('import/clear') ?>" formmethod="post" formnovalidate class="btn btn-light border" style="border-radius:12px;"><?= t('import_mapping_cancel') ?></button>
        <button type="submit" class="btn btn-primary fw-bold" style="border-radius:12px;">
          <i class="bi bi-check2-circle ms-1"></i><?= t('import_sheet_submit') ?>
        </button>
      </div>
    </form>
  </div>
<?php } ?>

<!-- نموذج رفع الملف -->
<div class="cardx p-4 mb-4">
  <form method="POST" action="<?= url('import/preview') ?>" enctype="multipart/form-data" class="row g-3 align-items-end">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>

    <div class="col-md-5">
      <label class="form-label small fw-bold"><?= t('import_choose_file') ?></label>
      <input type="file" name="import_file" class="form-control" accept=".xlsx,.xls,.csv" required>
    </div>

    <div class="col-md-4">
      <label class="form-label small fw-bold"><?= t('import_default_location') ?></label>
      <select name="default_location_id" class="form-select">
        <option value="0"><?= t('import_location_from_file') ?></option>
        <?php foreach ($locations as $loc) { ?>
          <option value="<?= (int)$loc->id ?>">
            <?= htmlspecialchars((string)($loc->name_ar ?? $loc->name ?? t('import_location_fallback', ['id' => $loc->id])), ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php } ?>
      </select>
    </div>

    <div class="col-md-3">
      <button type="submit" class="btn btn-primary w-100" style="border-radius: 12px;">
        <i class="bi bi-search ms-1"></i> <?= t('import_preview_btn') ?>
      </button>
    </div>
  </form>
</div>


<!-- خطوة مطابقة الأعمدة لملفات بترتيب/أسماء مختلفة -->
<?php if (!empty($mapping) && !empty($mapping['headers'])) { ?>
  <div class="cardx p-4 mb-4">
    <h5 class="fw-bold mb-1"><i class="bi bi-layout-three-columns text-primary ms-2"></i><?= t('import_mapping_title') ?></h5>
    <p class="text-muted small mb-3"><?= t('import_mapping_subtitle') ?></p>
    <?php if (!empty($mapping['sheet_name'])) { ?>
      <div class="alert alert-info small py-2 mb-3" role="alert" style="border-radius:12px;">
        <i class="bi bi-file-earmark-spreadsheet ms-1"></i>
        <?php if (!empty($mapping['other_sheets'])) { ?>
          <?= t('import_sheet_imported_banner', ['sheet' => htmlspecialchars((string)$mapping['sheet_name'], ENT_QUOTES, 'UTF-8'), 'others' => htmlspecialchars(implode('، ', array_map('strval', (array)$mapping['other_sheets'])), ENT_QUOTES, 'UTF-8')]) ?>
        <?php } else { ?>
          <?= t('import_sheet_selected', ['sheet' => htmlspecialchars((string)$mapping['sheet_name'], ENT_QUOTES, 'UTF-8')]) ?>
        <?php } ?>
      </div>
    <?php } ?>
    <form method="POST" action="<?= url('import/mapping') ?>" class="js-disable-on-submit">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="table-responsive">
        <table class="table align-middle small mb-3">
          <thead><tr>
            <th><?= t('import_mapping_file_col') ?></th>
            <th><?= t('import_mapping_samples') ?></th>
            <th style="min-width:220px;"><?= t('import_mapping_site_field') ?></th>
          </tr></thead>
          <tbody>
          <?php foreach ((array)$mapping['headers'] as $i => $h) { ?>
            <?php $g = $mapping['guesses'][$i] ?? ['field' => '', 'score' => 0, 'samples' => []]; ?>
            <tr>
              <td class="fw-bold">
                <?= htmlspecialchars((string)($h !== '' ? $h : ('#' . ($i + 1))), ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($g['field'])) { ?>
                  <span class="badge <?= (int)$g['score'] >= 80 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' ?> ms-1">
                    <?= t('import_mapping_confidence', ['score' => (int)$g['score']]) ?>
                  </span>
                <?php } ?>
              </td>
              <td class="text-muted"><?= htmlspecialchars(implode('، ', array_map('strval', (array)($g['samples'] ?? []))) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <select name="mapping[<?= (int)$i ?>]" class="form-select form-select-sm import-mapping-select">
                  <option value=""><?= t('import_mapping_ignore') ?></option>
                  <?php foreach ($fields as $f) { ?>
                    <option value="<?= htmlspecialchars($f, ENT_QUOTES, 'UTF-8') ?>" <?= ($g['field'] ?? '') === $f ? 'selected' : '' ?>>
                      <?= t('import_field_' . $f) ?>
                    </option>
                  <?php } ?>
                </select>
              </td>
            </tr>
          <?php } ?>
          </tbody>
        </table>
      </div>
      <div class="row g-3 align-items-end">
        <div class="col-md-6">
          <label class="form-label small fw-bold"><?= t('import_mapping_template_name') ?></label>
          <input type="text" name="template_name" maxlength="80" class="form-control" placeholder="<?= t('import_mapping_template_placeholder') ?>">
          <div class="form-text"><?= t('import_mapping_template_hint') ?></div>
        </div>
        <div class="col-md-6 d-flex gap-2 justify-content-md-end">
          <button type="submit" formaction="<?= url('import/clear') ?>" formmethod="post" formnovalidate class="btn btn-light border" style="border-radius:12px;"><?= t('import_mapping_cancel') ?></button>
          <button type="submit" class="btn btn-primary fw-bold" style="border-radius:12px;">
            <i class="bi bi-check2-circle ms-1"></i><?= t('import_mapping_submit') ?>
          </button>
        </div>
      </div>
    </form>
  </div>
  <script>
  // منع اختيار نفس الحقل لعمودين من الواجهة (والتحقق النهائي بالسيرفر)
  document.querySelectorAll('.import-mapping-select').forEach(function (sel) {
    sel.addEventListener('change', function () {
      if (!sel.value) return;
      document.querySelectorAll('.import-mapping-select').forEach(function (other) {
        if (other !== sel && other.value === sel.value) other.value = '';
      });
    });
  });
  </script>
<?php } ?>

<!-- قوالب مطابقة محفوظة -->
<?php if (!empty($templates)) { ?>
  <div class="cardx p-4 mb-4">
    <h6 class="fw-bold mb-3"><i class="bi bi-bookmark-star text-warning ms-2"></i><?= t('import_templates_title') ?></h6>
    <div class="d-flex flex-wrap gap-2">
      <?php foreach ($templates as $sig => $tpl) { ?>
        <form method="POST" action="<?= url('import/mapping_delete') ?>" class="d-inline-flex align-items-center gap-2 border rounded-pill px-3 py-1"
              onsubmit="return confirm('<?= t('import_template_delete_confirm') ?>');">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="signature" value="<?= htmlspecialchars((string)$sig, ENT_QUOTES, 'UTF-8') ?>">
          <span class="small fw-bold"><?= htmlspecialchars((string)($tpl['name'] ?? $sig), ENT_QUOTES, 'UTF-8') ?></span>
          <button type="submit" class="btn btn-sm btn-link text-danger p-0" title="<?= t('import_template_delete') ?>">
            <i class="bi bi-trash"></i>
          </button>
        </form>
      <?php } ?>
    </div>
  </div>
<?php } ?>

<!-- جدول المعاينة بعد الرفع -->
<?php if (!empty($preview) && !empty($preview['rows'])) { ?>
  <?php
    $validCnt = (int)($preview['valid_count'] ?? 0);
    $errorCnt = (int)($preview['error_count'] ?? 0);
    $warningCnt = 0;
    foreach ((array)$preview['rows'] as $previewRow) {
      if (!empty($previewRow['warnings'])) $warningCnt++;
    }
  ?>
  <div class="cardx mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <span class="fw-bold"><?= t('import_preview_file', ['file' => htmlspecialchars((string)$preview['file_name'], ENT_QUOTES, 'UTF-8')]) ?></span>
        <span class="badge bg-success ms-2"><?= t('import_ready_count', ['count' => $validCnt]) ?></span>
        <span class="badge bg-danger ms-1"><?= t('import_error_count', ['count' => $errorCnt]) ?></span>
        <?php if ($warningCnt > 0) { ?>
          <span class="badge bg-warning text-dark ms-1"><i class="bi bi-exclamation-triangle ms-1"></i><?= t('import_warning_count', ['count' => $warningCnt]) ?></span>
        <?php } ?>
      </div>

      <div class="d-flex gap-2">
        <form method="POST" action="<?= url('import/clear') ?>" class="d-inline js-disable-on-submit">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn btn-sm btn-light border js-clear-btn" style="border-radius: 10px;">
            <?= t('import_cancel_preview') ?>
          </button>
        </form>

        <?php if ($validCnt > 0) { ?>
          <form method="POST" action="<?= url('import/commit') ?>" class="d-inline-flex flex-wrap align-items-center gap-2 js-commit-form">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <?php if (!empty($preview['commit_token'])) { ?>
              <input type="hidden" name="commit_token" value="<?= htmlspecialchars((string)$preview['commit_token'], ENT_QUOTES, 'UTF-8') ?>">
            <?php } ?>
            <?php if (!empty($preview['lab_detected'])) { ?>
              <label class="form-check small fw-bold mb-0">
                <input type="checkbox" name="lab_override" value="1" class="form-check-input" required>
                <?= t('import_lab_override') ?>
              </label>
            <?php } ?>
            <button type="submit" class="btn btn-sm btn-success px-3 fw-bold js-commit-btn" style="border-radius: 10px;" data-processing-text="<?= htmlspecialchars(t('import_commit_processing'), ENT_QUOTES, 'UTF-8') ?>">
              <i class="bi bi-check2-circle ms-1"></i> <?= t('import_commit', ['count' => $validCnt]) ?>
            </button>
          </form>
        <?php } ?>
      </div>
    </div>

    <?php if ((int)($preview['sheets_total'] ?? 1) > 1 && !empty($preview['sheet_name'])) { ?>
      <div class="alert alert-info small mx-3 mt-3 mb-0" role="alert" style="border-radius:12px;">
        <i class="bi bi-file-earmark-spreadsheet ms-1"></i>
        <?php if (!empty($preview['other_sheets'])) { ?>
          <?= t('import_sheet_imported_banner', ['sheet' => htmlspecialchars((string)$preview['sheet_name'], ENT_QUOTES, 'UTF-8'), 'others' => htmlspecialchars(implode('، ', array_map('strval', (array)$preview['other_sheets'])), ENT_QUOTES, 'UTF-8')]) ?>
        <?php } else { ?>
          <?= t('import_sheet_selected', ['sheet' => htmlspecialchars((string)$preview['sheet_name'], ENT_QUOTES, 'UTF-8')]) ?>
        <?php } ?>
      </div>
    <?php } ?>

    <?php
      $noLocCnt = 0;
      foreach ($preview['rows'] as $r) {
        $fromFile = array_key_exists('location_from_file', $r)
          ? !empty($r['location_from_file'])
          : (int)($r['location_id'] ?? 0) > 0;
        if (!$fromFile) $noLocCnt++;
      }
    ?>
    <?php if ($noLocCnt > 0) { ?>
      <form method="POST" action="<?= url('import/default_location') ?>"
            class="d-flex flex-wrap align-items-end gap-2 px-3 py-3 border-bottom bg-light">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <div class="flex-grow-1" style="min-width:240px;">
          <label class="form-label small fw-bold mb-1"><?= t('import_default_location') ?></label>
          <div class="form-text mt-0 mb-2"><?= t('import_preview_default_location_hint', ['count' => $noLocCnt]) ?></div>
          <select name="default_location_id" class="form-select form-select-sm">
            <option value="0"><?= t('import_preview_default_location_none') ?></option>
            <?php foreach ($locations as $loc) { ?>
              <option value="<?= (int)$loc->id ?>" <?= (int)($preview['default_location_id'] ?? 0) === (int)$loc->id ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)($loc->name_ar ?? $loc->name ?? t('import_location_fallback', ['id' => $loc->id])), ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php } ?>
          </select>
        </div>
        <button type="submit" class="btn btn-sm btn-primary fw-bold" style="border-radius:10px;">
          <i class="bi bi-geo-alt ms-1"></i><?= t('import_preview_default_location_apply') ?>
        </button>
      </form>
    <?php } ?>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small">
        <thead>
          <tr>
            <th><?= t('import_col_row') ?></th>
            <th><?= t('import_col_row_status') ?></th>
            <th><?= t('import_col_type') ?></th>
            <th><?= t('import_col_brand_model') ?></th>
            <th><?= t('import_col_tag') ?></th>
            <th>Serial</th>
            <th>MAC</th>
            <th><?= t('import_col_device_status') ?></th>
            <th><?= t('import_col_location') ?></th>
            <th><?= t('import_col_dates') ?></th>
            <th><?= t('import_col_custody') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($preview['rows'] as $r) { ?>
            <?php
              $ok = !empty($r['is_valid']);
              $rowWarnings = array_values(array_filter(array_map('strval', (array)($r['warnings'] ?? []))));
              $statusCanonical = trim((string)($r['status'] ?? ''));
              $statusRaw = trim((string)($r['status_raw'] ?? ''));
              $statusLabels = [
                'active' => t('assets_status_active'),
                'repair' => t('assets_status_repair'),
                'maintenance' => t('assets_status_repair'),
                'inactive' => t('assets_status_inactive'),
                'lost' => t('assets_status_lost'),
                'broken' => t('assets_status_broken'),
                'retired' => t('assets_status_retired'),
                'disposed' => t('assets_status_retired'),
              ];
              $statusLabel = $statusLabels[strtolower($statusCanonical)] ?? ($statusCanonical !== '' ? $statusCanonical : '-');
              $statusRawDiffers = $statusRaw !== ''
                && strcasecmp($statusRaw, $statusCanonical) !== 0
                && $statusRaw !== $statusLabel;
              $purchaseDate = trim((string)($r['purchase_date'] ?? ''));
              $purchaseRaw = trim((string)($r['purchase_date_raw'] ?? ''));
              $warrantyDate = trim((string)($r['warranty_expiry'] ?? ''));
              $warrantyRaw = trim((string)($r['warranty_expiry_raw'] ?? ''));
            ?>
            <tr class="<?= $ok ? '' : 'table-danger' ?>">
              <td class="fw-bold"><?= (int)($r['row_num'] ?? 0) ?></td>
              <td>
                <?php if ($ok) { ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <i class="bi bi-check-circle ms-1"></i> <?= t('import_row_ready') ?>
                  </span>
                <?php } else { ?>
                  <span class="badge bg-danger">
                    <i class="bi bi-x-circle ms-1"></i> <?= htmlspecialchars(implode(' | ', array_map('strval', (array)($r['issues'] ?? []))), ENT_QUOTES, 'UTF-8') ?>
                  </span>
                <?php } ?>
                <?php if (!empty($rowWarnings)) { ?>
                  <div class="mt-1">
                    <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle ms-1"></i><?= t('import_row_warning') ?></span>
                    <ul class="small mb-0 mt-1 ps-3">
                      <?php foreach ($rowWarnings as $rowWarning) { ?>
                        <li><?= htmlspecialchars($rowWarning, ENT_QUOTES, 'UTF-8') ?></li>
                      <?php } ?>
                    </ul>
                  </div>
                <?php } ?>
              </td>
              <td class="fw-bold">
                <?= htmlspecialchars((string)($r['type'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                <?php if (!empty($r['spec_name'])) { ?>
                  <div class="text-muted small fw-normal"><?= htmlspecialchars((string)$r['spec_name'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php } ?>
              </td>
              <td><?= htmlspecialchars(trim((string)($r['brand'] ?? '') . ' ' . (string)($r['model'] ?? '')) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
              <td dir="ltr"><?= htmlspecialchars((string)(($r['asset_tag'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td dir="ltr"><?= htmlspecialchars((string)(($r['serial_no'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td dir="ltr"><?= htmlspecialchars((string)(($r['mac_address'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td<?= $statusRawDiffers ? ' title="' . htmlspecialchars($statusRaw, ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
                <?= htmlspecialchars($statusLabel, ENT_QUOTES, 'UTF-8') ?>
                <?php if ($statusRawDiffers) { ?>
                  <div class="text-muted small">(<?= htmlspecialchars($statusRaw, ENT_QUOTES, 'UTF-8') ?>)</div>
                <?php } ?>
              </td>
              <td><?= htmlspecialchars((string)($r['location_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="small">
                <div>
                  <span class="text-muted"><?= t('import_field_purchase_date') ?>:</span>
                  <span dir="ltr"><?= htmlspecialchars($purchaseDate !== '' ? $purchaseDate : ($purchaseRaw !== '' ? $purchaseRaw : '-'), ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if ($purchaseDate !== '' && $purchaseRaw !== '' && $purchaseRaw !== $purchaseDate) { ?>
                    <span class="text-muted" dir="ltr">(<?= htmlspecialchars($purchaseRaw, ENT_QUOTES, 'UTF-8') ?>)</span>
                  <?php } ?>
                </div>
                <div>
                  <span class="text-muted"><?= t('import_field_warranty_expiry') ?>:</span>
                  <span dir="ltr"><?= htmlspecialchars($warrantyDate !== '' ? $warrantyDate : ($warrantyRaw !== '' ? $warrantyRaw : '-'), ENT_QUOTES, 'UTF-8') ?></span>
                  <?php if ($warrantyDate !== '' && $warrantyRaw !== '' && $warrantyRaw !== $warrantyDate) { ?>
                    <span class="text-muted" dir="ltr">(<?= htmlspecialchars($warrantyRaw, ENT_QUOTES, 'UTF-8') ?>)</span>
                  <?php } ?>
                </div>
              </td>
              <td><?= htmlspecialchars((string)(($r['assigned_to_label'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  </div>
<?php } ?>

<script>
// قفل الإرسال المزدوج: تعطيل الأزرار بعد أول ضغطة، وزر الحفظ يوضح إن الاستيراد شغال
document.querySelectorAll('form.js-disable-on-submit').forEach(function (form) {
  form.addEventListener('submit', function (event) {
    if (form.dataset.submitting === '1') {
      event.preventDefault();
      return;
    }
    form.dataset.submitting = '1';
    form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
      btn.disabled = true;
    });
  });
});
document.querySelectorAll('form.js-commit-form').forEach(function (form) {
  form.addEventListener('submit', function (event) {
    if (form.dataset.submitting === '1') {
      event.preventDefault();
      return;
    }
    form.dataset.submitting = '1';
    var commitBtn = form.querySelector('.js-commit-btn');
    if (commitBtn) {
      if (commitBtn.dataset.processingText) {
        commitBtn.textContent = commitBtn.dataset.processingText;
      }
      commitBtn.disabled = true;
    }
    form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
      btn.disabled = true;
    });
    document.querySelectorAll('.js-clear-btn').forEach(function (btn) {
      btn.disabled = true;
    });
  });
});
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>