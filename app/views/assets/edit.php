<?php require APPROOT . '/views/inc/header.php'; ?>

<style>
  .wrap{ direction: rtl; text-align: right; }
  .card{ border-radius:12px; }
  .btn-round{ border-radius:10px !important; }
  .ltr-input{ direction:ltr; text-align:left; font-family:monospace; }
</style>

<div class="container-fluid wrap py-3">
  <?php if (function_exists('flash')) { flash('asset_msg'); flash('access_denied'); } ?>

  <?php
    $locations = $data['locations'] ?? [];
    $users     = $data['users_list'] ?? [];
    $role      = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
    if (function_exists('normalizeRole')) {
      $role = normalizeRole($role);
    }

    $locById = [];
    foreach ($locations as $loc) { $locById[(int)$loc->id] = $loc; }

    if (!function_exists('buildLocationPath')) {
      function buildLocationPath($loc, $locById) {
        $parts = [ $loc->name_ar ?? ('موقع#'.$loc->id) ];
        $current = $loc;
        $guard = 0;
        while ($guard < 30 && !empty($current->parent_id) && isset($locById[(int)$current->parent_id])) {
          $guard++;
          $current = $locById[(int)$current->parent_id];
          array_unshift($parts, $current->name_ar ?? ('موقع#'.$current->id));
        }
        return implode(' › ', $parts);
      }
    }

    $allowedTypes = ['Laptop','Desktop','Printer','Monitor','Server','Network','Other'];
    $statuses     = ['Active','Maintenance','Repair','Broken','Inactive','Retired','Lost'];
    $assetId      = (int)($data['id'] ?? 0);
  ?>

  <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
    <h4 class="m-0 fw-bold"><i class="bi bi-pencil"></i> تعديل جهاز (#<?= $assetId ?>)</h4>
    <a class="btn btn-outline-secondary btn-round" href="index.php?page=assets/index">
      <i class="bi bi-arrow-right"></i> رجوع
    </a>
  </div>

  <div class="card shadow-sm mt-3">
    <div class="card-body">
      <form id="assetEditForm" method="post" action="index.php?page=assets/edit&id=<?= $assetId ?>">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3">

          <div class="col-12 col-lg-4">
            <label class="form-label">Tag (رقم الجهاز)</label>
            <input class="form-control ltr-input bg-light" name="asset_tag" readonly
                   value="<?= e($data['asset_tag'] ?? '') ?>">
          </div>

          <div class="col-12 col-lg-4">
            <label class="form-label">Serial</label>
            <input class="form-control ltr-input" name="serial_no"
                   value="<?= e($data['serial_no'] ?? '') ?>">
          </div>

          <div class="col-12 col-lg-4">
            <label class="form-label">النوع <span class="text-danger">*</span></label>
            <select class="form-select" name="type" required>
              <option value="">— اختر النوع —</option>
              <?php foreach ($allowedTypes as $t): ?>
                <option value="<?= e($t) ?>" <?= (($data['type'] ?? '') === $t) ? 'selected' : '' ?>>
                  <?= e($t) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-12 col-lg-6">
            <label class="form-label">Physical address (MAC)</label>
            <input class="form-control ltr-input" name="mac_address" placeholder="AA-BB-CC-DD-EE-FF"
                   value="<?= e($data['mac_address'] ?? '') ?>">
          </div>

          <div class="col-12 col-lg-6">
            <label class="form-label">Host Name</label>
            <input class="form-control ltr-input" name="host_name" placeholder="PC-IT-001"
                   value="<?= e($data['host_name'] ?? '') ?>">
          </div>

          <div class="col-12 col-lg-6">
            <label class="form-label">الماركة</label>
            <input class="form-control" name="brand"
                   value="<?= e($data['brand'] ?? '') ?>">
          </div>

          <div class="col-12 col-lg-6">
            <label class="form-label">الموديل</label>
            <input class="form-control" name="model"
                   value="<?= e($data['model'] ?? '') ?>">
          </div>

          <div class="col-12 col-lg-6">
            <label class="form-label">تاريخ الشراء</label>
            <input type="date" class="form-control" name="purchase_date"
                   value="<?= e($data['purchase_date'] ?? '') ?>">
          </div>

          <div class="col-12 col-lg-6">
            <label class="form-label">انتهاء الضمان</label>
            <input type="date" class="form-control" name="warranty_expiry"
                   value="<?= e($data['warranty_expiry'] ?? '') ?>">
          </div>

          <div class="col-12">
            <label class="form-label">الموقع <span class="text-danger">*</span></label>
            <select class="form-select" name="location_id" required>
              <option value="">— اختر موقع الجهاز —</option>
              <?php foreach ($locations as $loc): ?>
                <?php
                  $label = buildLocationPath($loc, $locById);
                  $selected = (!empty($data['location_id']) && (int)$data['location_id'] === (int)$loc->id) ? 'selected' : '';
                ?>
                <option value="<?= (int)$loc->id ?>" <?= $selected ?>>
                  <?= e($label) ?><?php if (!empty($loc->type)): ?> (<?= e($loc->type) ?>)<?php endif; ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <?php if (in_array($role, ['super_admin', 'manager'], true)): ?>
            <div class="col-12">
              <label class="form-label">الموظف المستلم (اختياري)</label>
              <select class="form-select" name="assigned_to">
                <option value="">— بدون تعيين / في المخزن —</option>
                <?php foreach ($users as $u): ?>
                  <?php
                    $name = $u->name ?? $u->username ?? $u->email ?? ('User#'.$u->id);
                    $selected = (!empty($data['assigned_to']) && (int)$data['assigned_to'] === (int)$u->id) ? 'selected' : '';
                  ?>
                  <option value="<?= (int)$u->id ?>" <?= $selected ?>>
                    <?= e($name) ?><?php if (!empty($u->role)): ?> (<?= e($u->role) ?>)<?php endif; ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endif; ?>

          <div class="col-12 col-lg-4">
            <label class="form-label">الحالة</label>
            <select class="form-select" name="status">
              <?php foreach ($statuses as $s): ?>
                <option value="<?= e($s) ?>" <?= (($data['status'] ?? 'Active') === $s) ? 'selected' : '' ?>>
                  <?= e($s) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label">ملاحظات</label>
            <textarea class="form-control" name="notes" rows="3"><?= e($data['notes'] ?? '') ?></textarea>
          </div>

        </div>
      </form>

      <!-- الأزرار بعد إغلاق نموذج التعديل لمنع تداخل النماذج -->
      <div class="mt-3 d-flex gap-2 flex-wrap">
        <button class="btn btn-success btn-round" type="submit" form="assetEditForm">
          <i class="bi bi-save"></i> حفظ التعديلات
        </button>

        <form method="post" action="index.php?page=assets/delete"
              onsubmit="return confirm('متأكد من حذف هذا الجهاز؟');">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $assetId ?>">
          <button class="btn btn-outline-danger btn-round" type="submit">
            <i class="bi bi-trash"></i> حذف الجهاز
          </button>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require APPROOT . '/views/inc/footer.php'; ?>