<?php
// app/views/spare_parts/add.php

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$locations   = $data['locations'] ?? [];
$selectedLoc = (int)($data['location_id'] ?? ($_GET['location_id'] ?? 0));
$urlRoot     = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
?>

<div class="page-shell">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-plus-circle text-primary ms-2"></i> <?= t('parts_add_title') ?>
      </h1>
      <div class="page-sub"><?= t('parts_add_sub') ?></div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h(url('spareParts/index')) ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('parts_back_to_list') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="cardx-body">
      <form action="<?= h(url('spareParts/add')) ?>" method="post" autocomplete="off">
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

          <div class="col-12">
            <label class="form-label fw-bold"><?= t('parts_location_optional') ?></label>
            <select name="location_id" class="form-select select-soft">
              <option value=""><?= t('parts_unspecified_option') ?></option>
              <?php foreach ($locations as $loc): ?>
                <?php
                  $lid   = (int)($loc->id ?? 0);
                  $label = (string)($loc->name_ar ?? $loc->name_en ?? (t('parts_location_fallback', ['id' => $lid])));
                ?>
                <option value="<?= $lid ?>" <?= ($selectedLoc === $lid) ? 'selected' : '' ?>>
                  <?= h($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="help"><?= t('parts_location_auto_hint') ?></div>
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('parts_qty_available') ?> <span class="text-danger">*</span></label>
            <input type="number" name="quantity"
                   class="form-control input-soft ltr-input <?= !empty($data['qty_err']) ? 'is-invalid' : '' ?>"
                   value="<?= h($data['quantity'] ?? 1) ?>"
                   min="0" step="1" required>
            <?php if (!empty($data['qty_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['qty_err']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('parts_min_alert') ?></label>
            <input type="number" name="min_quantity"
                   class="form-control input-soft ltr-input"
                   value="<?= h($data['min_quantity'] ?? 5) ?>"
                   min="0" step="1">
            <div class="help"><?= t('parts_min_hint_add') ?></div>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold"><?= t('parts_description') ?></label>
            <textarea name="description" class="form-control input-soft" rows="3"
                      placeholder="<?= t('parts_description_placeholder') ?>"><?= h($data['description'] ?? '') ?></textarea>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-check2-circle ms-1"></i> <?= t('parts_save') ?>
          </button>
          <a href="<?= h(url('spareParts/index')) ?>" class="btn btn-light border btn-soft">
            <?= t('parts_cancel') ?>
          </a>
        </div>

      </form>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>