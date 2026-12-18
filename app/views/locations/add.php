<?php require APPROOT . '/views/inc/header.php'; ?>

<style>
  .wrap{ direction: rtl; text-align: right; }
  .card{ border-radius: 12px; }
  .card-header{ border-top-left-radius:12px; border-top-right-radius:12px; }
  .hint{ color:#6c757d; font-size:.9rem; }
  .btn-save{ border-radius:10px!important; font-weight:800; padding:.55rem 1.2rem!important; }
</style>

<?php
  if (function_exists('flash')) {
    flash('location_msg');
    flash('access_denied');
  }

  $typeLabels = [
    'College'     => t('locations_type_college'),
    'Building'    => t('locations_type_building'),
    'Department'  => t('locations_type_department'),
    'Lab'         => t('locations_type_lab'),
    'Classroom'   => t('locations_type_classroom'),
    'Office'      => t('locations_type_office'),
    'Other'       => t('locations_type_other'),
  ];

  $locations  = $data['locations'] ?? [];

  $name_ar   = $data['name_ar'] ?? '';
  $name_en   = $data['name_en'] ?? '';
  $type      = $data['type'] ?? 'College';
  $parent_id = $data['parent_id'] ?? '';

  $name_err  = $data['name_err'] ?? '';
?>

<div class="container-fluid wrap py-4">

  <div class="alert alert-info d-flex align-items-center justify-content-between flex-wrap gap-2">
    <div>
      <strong><?= t('locations_add_title') ?></strong>
      <div class="hint mt-1"><?= t('locations_add_subtitle') ?></div>
    </div>

    <a class="btn btn-outline-secondary" href="index.php?page=locations/index">
      <i class="bi bi-arrow-right"></i> <?= t('locations_back') ?>
    </a>
  </div>

  <div class="row g-3">
    <div class="col-12 col-lg-8">
      <div class="card shadow-sm">
        <div class="card-header bg-dark text-white">
          <i class="bi bi-geo-alt"></i> <?= t('locations_data_title') ?>
        </div>

        <div class="card-body">

          <form method="post" action="index.php?page=locations/add">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

            <div class="row g-3">

              <div class="col-12 col-md-6">
                <label class="form-label"><?= t('locations_name_ar') ?> <span class="text-danger">*</span></label>
                <input
                  type="text"
                  name="name_ar"
                  class="form-control <?php echo (!empty($name_err)) ? 'is-invalid' : ''; ?>"
                  value="<?php echo htmlspecialchars($name_ar); ?>"
                  placeholder="<?= t('locations_name_ar_placeholder') ?>"
                  required
                >
                <?php if (!empty($name_err)): ?>
                  <div class="invalid-feedback"><?php echo htmlspecialchars($name_err); ?></div>
                <?php endif; ?>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label"><?= t('locations_name_en_optional') ?></label>
                <input
                  type="text"
                  name="name_en"
                  class="form-control"
                  value="<?php echo htmlspecialchars($name_en); ?>"
                  placeholder="<?= t('locations_name_en_placeholder') ?>"
                  style="direction:ltr;"
                >
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label"><?= t('locations_type_label') ?></label>
                <select name="type" class="form-select">
                  <?php foreach ($typeLabels as $k => $label): ?>
                    <option value="<?php echo htmlspecialchars($k); ?>" <?php echo ($type === $k) ? 'selected' : ''; ?>>
                      <?php echo htmlspecialchars($label); ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label"><?= t('locations_parent_label') ?></label>
                <select name="parent_id" class="form-select">
                  <option value=""><?= t('locations_parent_none_top') ?></option>
                  <?php foreach ($locations as $l): ?>
                    <?php
                      $id = (int)($l->id ?? 0);
                      if ($id <= 0) continue;
                      $label = $l->name_ar ?? ($l->name ?? t('locations_fallback', ['id' => $id]));
                      $sel = ((string)$parent_id === (string)$id) ? 'selected' : '';
                    ?>
                    <option value="<?php echo htmlspecialchars((string)($id), ENT_QUOTES, 'UTF-8'); ?>" <?php echo $sel; ?>>
                      <?php echo htmlspecialchars($label); ?>
                    </option>
                  <?php endforeach; ?>
                </select>

                <div class="hint mt-2">
                  <?= t('locations_parent_hint') ?>
                </div>
              </div>

            </div>

            <div class="d-flex gap-2 justify-content-end mt-4">
              <a class="btn btn-outline-dark" href="index.php?page=locations/index"><?= t('locations_cancel') ?></a>
              <button class="btn btn-success btn-save" type="submit">
                <i class="bi bi-check2-circle"></i> <?= t('locations_save') ?>
              </button>
            </div>

          </form>

        </div>
      </div>
    </div>
  </div>

</div>

<?php require APPROOT . '/views/inc/footer.php'; ?>
