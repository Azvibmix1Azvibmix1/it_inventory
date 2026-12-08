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
        <i class="bi bi-plus-circle text-primary ms-2"></i> إضافة قطعة غيار جديدة
      </h1>
      <div class="page-sub">تسجيل قطعة جديدة في المخزون مع تحديد الكمية والحد الأدنى للتنبيه.</div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h($urlRoot . '/index.php?page=spareParts/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> رجوع للقائمة
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="cardx-body">
      <form action="<?= h($urlRoot . '/index.php?page=spareParts/add') ?>" method="post" autocomplete="off">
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

          <div class="col-12">
            <label class="form-label fw-bold">الموقع (اختياري)</label>
            <select name="location_id" class="form-select select-soft">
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
            <div class="help">إذا فتحت الإضافة من صفحة موقع محدد، يتم اختياره تلقائياً.</div>
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">الكمية المتوفرة <span class="text-danger">*</span></label>
            <input type="number" name="quantity"
                   class="form-control input-soft ltr-input"
                   value="<?= (int)($data['quantity'] ?? 1) ?>"
                   min="0" required>
          </div>

          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">الحد الأدنى للتنبيه</label>
            <input type="number" name="min_quantity"
                   class="form-control input-soft ltr-input"
                   value="<?= (int)($data['min_quantity'] ?? 5) ?>"
                   min="0">
            <div class="help">سيظهر تنبيه «منخفض» عند وصول الكمية إلى هذا الرقم أو أقل.</div>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold">الوصف / ملاحظات</label>
            <textarea name="description" class="form-control input-soft" rows="3"
                      placeholder="أي مواصفات فنية أو ملاحظات تخزين..."><?= h($data['description'] ?? '') ?></textarea>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-check2-circle ms-1"></i> حفظ القطعة
          </button>
          <a href="<?= h($urlRoot . '/index.php?page=spareParts/index') ?>" class="btn btn-light border btn-soft">
            إلغاء
          </a>
        </div>

      </form>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>