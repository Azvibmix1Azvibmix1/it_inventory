<?php
// app/views/spare_parts/edit.php

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$partId      = (int)($data['id'] ?? 0);
$locations   = $data['locations'] ?? [];
$selectedLoc = (int)($data['location_id'] ?? 0);
?>

<div class="page-shell">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-pencil-square text-primary ms-2"></i> <?= t('parts_edit_title') ?>
        <?php if ($partId > 0): ?>
          <span class="td-muted fs-5 fw-bold" dir="ltr">#<?= $partId ?></span>
        <?php endif; ?>
      </h1>
      <div class="page-sub"><?= t('parts_edit_sub') ?></div>
    </div>

    <div class="page-actions no-print">
      <a class="btn btn-light border btn-soft" href="<?= url('spareparts/index') ?>">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('parts_back_to_list') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="cardx-body">
      <form method="post" action="<?= url('spare_parts/edit', ['id' => $partId]) ?>" autocomplete="off">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3">

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('parts_name') ?> <span class="text-danger">*</span></label>
            <input type="text" name="name"
                   class="form-control input-soft <?= !empty($data['name_err']) ? 'is-invalid' : '' ?>"
                   placeholder="<?= t('parts_name_placeholder') ?>"
                   value="<?= h($data['name'] ?? '') ?>"
                   required>
            <?php if (!empty($data['name_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['name_err']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('parts_pn_label') ?></label>
            <input type="text" name="part_number"
                   class="form-control input-soft ltr-input"
                   placeholder="<?= t('parts_pn_placeholder') ?>"
                   value="<?= h($data['part_number'] ?? '') ?>">
          </div>

          <?php require APPROOT . '/views/spare_parts/_category_fields.php'; ?>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('parts_location') ?></label>
            <select class="form-select select-soft <?= !empty($data['location_err']) ? 'is-invalid' : '' ?>" name="location_id">
              <option value=""><?= t('parts_unspecified_option') ?></option>
              <?php require APPROOT . '/views/spare_parts/_location_options.php'; ?>
            </select>
            <?php if (!empty($data['location_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['location_err']) ?></div>
            <?php endif; ?>
            <div class="help">
              <?= t('parts_location_warehouses_offices_hint') ?>
              <?php if (!empty($data['legacy_location'])): ?>
                <?= t('parts_location_legacy_warning') ?>
              <?php endif; ?>
            </div>
          </div>

          <div class="col-6 col-md-3">
            <label class="form-label fw-bold"><?= t('parts_qty') ?></label>
            <input class="form-control input-soft ltr-input <?= !empty($data['qty_err']) ? 'is-invalid' : '' ?>" name="quantity"
                   type="number" min="0" step="1"
                   value="<?= h($data['quantity'] ?? 0) ?>">
            <?php if (!empty($data['qty_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['qty_err']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-6 col-md-3">
            <label class="form-label fw-bold"><?= t('parts_min_alert') ?></label>
            <input class="form-control input-soft ltr-input" name="min_quantity"
                   type="number" min="0" step="1"
                   value="<?= h($data['min_quantity'] ?? 0) ?>">
            <div class="help"><?= t('parts_min_hint_edit') ?></div>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold"><?= t('parts_description') ?></label>
            <textarea class="form-control input-soft" name="description" rows="3"
                      placeholder="<?= t('parts_description_placeholder') ?>"><?= h($data['description'] ?? '') ?></textarea>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-check2-circle ms-1"></i> <?= t('parts_save_edit') ?>
          </button>
          <a class="btn btn-light border btn-soft" href="<?= url('spareparts/index') ?>">
            <?= t('parts_cancel') ?>
          </a>
        </div>

      </form>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>