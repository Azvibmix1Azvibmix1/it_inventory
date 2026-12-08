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
        <i class="bi bi-pencil-square text-primary ms-2"></i> تعديل قطعة غيار
        <?php if ($partId > 0): ?>
          <span class="td-muted fs-5 fw-bold" dir="ltr">#<?= $partId ?></span>
        <?php endif; ?>
      </h1>
      <div class="page-sub">تحديث بيانات القطعة، الموقع، الكمية المتوفرة، والحد الأدنى للتنبيه.</div>
    </div>

    <div class="page-actions no-print">
      <a class="btn btn-light border btn-soft" href="index.php?page=spareparts/index">
        <i class="bi bi-arrow-right ms-1"></i> رجوع للقائمة
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="cardx-body">
      <form method="post" action="index.php?page=spare_parts/edit&id=<?= $partId ?>" autocomplete="off">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3">

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">اسم القطعة <span class="text-danger">*</span></label>
            <input type="text" name="name"
                   class="form-control input-soft <?= !empty($data['name_err']) ? 'is-invalid' : '' ?>"
                   placeholder="مثال: RAM 8GB DDR4"
                   value="<?= h($data['name'] ?? '') ?>"
                   required>
            <?php if (!empty($data['name_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['name_err']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">رقم القطعة (Part Number)</label>
            <input type="text" name="part_number"
                   class="form-control input-soft ltr-input"
                   placeholder="مثال: KM-8GB-2400 (اختياري)"
                   value="<?= h($data['part_number'] ?? '') ?>">
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">الموقع</label>
            <select class="form-select select-soft" name="location_id">
              <option value="">— غير محدد —</option>
              <?php foreach ($locations as $loc): ?>
                <?php
                  $lid   = (int)($loc->id ?? 0);
                  $label = (string)($loc->name_ar ?? $loc->name_en ?? ('موقع #' . $lid));
                ?>
                <option value="<?= $lid ?>" <?= ($selectedLoc === $lid) ? 'selected' : '' ?>>
                  <?= h($label) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-6 col-md-3">
            <label class="form-label fw-bold">الكمية</label>
            <input class="form-control input-soft ltr-input" name="quantity"
                   type="number" min="0"
                   value="<?= (int)($data['quantity'] ?? 0) ?>">
          </div>

          <div class="col-6 col-md-3">
            <label class="form-label fw-bold">الحد الأدنى للتنبيه</label>
            <input class="form-control input-soft ltr-input" name="min_quantity"
                   type="number" min="0"
                   value="<?= (int)($data['min_quantity'] ?? 0) ?>">
            <div class="help">يظهر تنبيه «منخفض» عند هذا الحد أو أقل.</div>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold">الوصف / ملاحظات</label>
            <textarea class="form-control input-soft" name="description" rows="3"
                      placeholder="أي مواصفات فنية أو ملاحظات تخزين..."><?= h($data['description'] ?? '') ?></textarea>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-check2-circle ms-1"></i> حفظ التعديل
          </button>
          <a class="btn btn-light border btn-soft" href="index.php?page=spareparts/index">
            إلغاء
          </a>
        </div>

      </form>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>