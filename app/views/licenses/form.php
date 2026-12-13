<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$mode   = $data['mode'] ?? 'add';
$lic    = $data['license'] ?? null;
$isEdit = ($mode === 'edit' && $lic);
$action = $isEdit
    ? 'index.php?page=licenses/edit&id=' . (int)$lic->id
    : 'index.php?page=licenses/add';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
  <h3 class="fw-bold mb-0">
    <i class="bi bi-key text-primary ms-2"></i><?= $isEdit ? t('licenses_edit_title') : t('licenses_add_title') ?>
  </h3>
  <a href="index.php?page=licenses/index" class="btn btn-light border" style="border-radius: 12px;">
    <i class="bi bi-arrow-right ms-1"></i> <?= t('licenses_back_to_list') ?>
  </a>
</div>

<?php if (function_exists('flash')) { flash('license_msg'); } ?>

<div class="cardx p-4">
  <form method="POST" action="<?= $action ?>" class="row g-3">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>

    <div class="col-md-6">
      <label class="form-label small fw-bold"><?= t('licenses_name_label') ?></label>
      <input type="text" name="name" class="form-control" required
             placeholder="<?= t('licenses_name_placeholder') ?>"
             value="<?= htmlspecialchars((string)($lic->name ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label small fw-bold"><?= t('licenses_vendor_label') ?></label>
      <input type="text" name="vendor" class="form-control"
             placeholder="<?= t('licenses_vendor_placeholder') ?>"
             value="<?= htmlspecialchars((string)($lic->vendor ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label small fw-bold"><?= t('licenses_key_label') ?></label>
      <input type="text" name="license_key" class="form-control" dir="ltr"
             placeholder="XXXXX-XXXXX-XXXXX-XXXXX-XXXXX"
             value="<?= htmlspecialchars((string)($lic->license_key ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label small fw-bold"><?= t('licenses_total_seats_label') ?></label>
      <input type="number" name="total_seats" class="form-control" min="1" required
             value="<?= (int)($lic->total_seats ?? 1) ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label small fw-bold"><?= t('licenses_purchase_date') ?></label>
      <input type="date" name="purchase_date" class="form-control"
             value="<?= htmlspecialchars((string)($lic->purchase_date ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-6">
      <label class="form-label small fw-bold"><?= t('licenses_expiry_date_label') ?></label>
      <input type="date" name="expiry_date" class="form-control"
             value="<?= htmlspecialchars((string)($lic->expiry_date ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-12">
      <label class="form-label small fw-bold"><?= t('licenses_notes_label') ?></label>
      <textarea name="notes" class="form-control" rows="2"
                placeholder="<?= t('licenses_notes_placeholder') ?>"><?= htmlspecialchars((string)($lic->notes ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
    </div>

    <div class="col-12 d-flex gap-2 pt-2">
      <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
        <i class="bi bi-check2-circle ms-1"></i> <?= $isEdit ? t('licenses_save_changes') : t('licenses_save') ?>
      </button>
      <a href="index.php?page=licenses/index" class="btn btn-light border" style="border-radius: 12px;"><?= t('licenses_cancel') ?></a>
    </div>
  </form>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>