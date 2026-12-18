<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$locations = $data['locations'] ?? [];
$preview   = $data['preview'] ?? null;
$mapping   = $data['mapping'] ?? null;
$fields    = $data['fields'] ?? [];
$templates = $data['templates'] ?? [];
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
    <form method="POST" action="<?= url('import/mapping') ?>">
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
  ?>
  <div class="cardx mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <span class="fw-bold"><?= t('import_preview_file', ['file' => htmlspecialchars((string)$preview['file_name'], ENT_QUOTES, 'UTF-8')]) ?></span>
        <span class="badge bg-success ms-2"><?= t('import_ready_count', ['count' => $validCnt]) ?></span>
        <span class="badge bg-danger ms-1"><?= t('import_error_count', ['count' => $errorCnt]) ?></span>
      </div>

      <div class="d-flex gap-2">
        <form method="POST" action="<?= url('import/clear') ?>" class="d-inline">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn btn-sm btn-light border" style="border-radius: 10px;">
            <?= t('import_cancel_preview') ?>
          </button>
        </form>

        <?php if ($validCnt > 0) { ?>
          <form method="POST" action="<?= url('import/commit') ?>" class="d-inline-flex flex-wrap align-items-center gap-2">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <?php if (!empty($preview['lab_detected'])) { ?>
              <label class="form-check small fw-bold mb-0">
                <input type="checkbox" name="lab_override" value="1" class="form-check-input" required>
                <?= t('import_lab_override') ?>
              </label>
            <?php } ?>
            <button type="submit" class="btn btn-sm btn-success px-3 fw-bold" style="border-radius: 10px;">
              <i class="bi bi-check2-circle ms-1"></i> <?= t('import_commit', ['count' => $validCnt]) ?>
            </button>
          </form>
        <?php } ?>
      </div>
    </div>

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
            <th><?= t('import_col_status') ?></th>
            <th><?= t('import_col_type') ?></th>
            <th><?= t('import_col_brand_model') ?></th>
            <th>Serial</th>
            <th>MAC</th>
            <th><?= t('import_col_location') ?></th>
            <th><?= t('import_col_warranty_expiry') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($preview['rows'] as $r) { ?>
            <?php $ok = !empty($r['is_valid']); ?>
            <tr class="<?= $ok ? '' : 'table-danger' ?>">
              <td class="fw-bold"><?= (int)$r['row_num'] ?></td>
              <td>
                <?php if ($ok) { ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle">
                    <i class="bi bi-check-circle ms-1"></i> <?= t('import_row_ready') ?>
                  </span>
                <?php } else { ?>
                  <span class="badge bg-danger">
                    <i class="bi bi-x-circle ms-1"></i> <?= htmlspecialchars(implode(' | ', $r['issues']), ENT_QUOTES, 'UTF-8') ?>
                  </span>
                <?php } ?>
              </td>
              <td class="fw-bold"><?= htmlspecialchars((string)$r['type'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars(trim($r['brand'] . ' ' . $r['model']) ?: '-', ENT_QUOTES, 'UTF-8') ?></td>
              <td dir="ltr"><?= htmlspecialchars((string)($r['serial_no'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td dir="ltr"><?= htmlspecialchars((string)($r['mac_address'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['location_name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td dir="ltr"><?= htmlspecialchars((string)($r['warranty_expiry'] ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>
  </div>
<?php } ?>

<?php require APPROOT . '/views/layouts/footer.php'; ?>