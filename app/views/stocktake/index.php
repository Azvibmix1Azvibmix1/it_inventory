<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$sessions  = $data['sessions'] ?? [];
$locations = $data['locations'] ?? [];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-qr-code-scan text-primary ms-2"></i>الجرد الميداني بكاميرا الجوال (QR)
    </h3>
    <p class="text-muted small mb-0">افتح جلسة جرد لأي معمل أو مبنى وامسح ملصقات الأجهزة بكاميرا الجوال أو قارئ الباركود.</p>
  </div>
</div>

<?php if (function_exists('flash')) { flash('stocktake_msg'); } ?>

<?php if (can('stocktake.create')) { ?>
<!-- بدء جلسة جرد جديدة -->
 <?php } ?>
<div class="cardx p-4 mb-4">
  <h6 class="fw-bold mb-3"><i class="bi bi-plus-circle text-primary ms-1"></i> بدء جلسة جرد جديدة</h6>
  <form method="POST" action="index.php?page=stocktake/create" class="row g-3 align-items-end">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>

    <div class="col-md-5">
      <label class="form-label small fw-bold">اسم جلسة الجرد</label>
      <input type="text" name="title" class="form-control"
             placeholder="مثال: جرد معامل الحاسب — الفصل الأول"
             value="جرد ميداني — <?= date('Y-m-d') ?>" required>
    </div>

    <div class="col-md-4">
      <label class="form-label small fw-bold">الموقع المستهدف (اختياري)</label>
      <select name="location_id" class="form-select">
        <option value="0">جميع المواقع (جرد عام)</option>
        <?php foreach ($locations as $loc) { ?>
          <option value="<?= (int)$loc->id ?>">
            <?= htmlspecialchars((string)($loc->name_ar ?? $loc->name ?? ('موقع #' . $loc->id)), ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php } ?>
      </select>
    </div>

    <div class="col-md-3">
      <button type="submit" class="btn btn-primary w-100" style="border-radius: 12px;">
        <i class="bi bi-camera-video ms-1"></i> فتح الجلسة والماسح
      </button>
    </div>
  </form>
</div>

<!-- سجل جلسات الجرد السابقة -->
<div class="cardx">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-bold"><i class="bi bi-list-check text-primary ms-1"></i> جلسات الجرد المسجلة</span>
    <span class="text-muted small">العدد: <?= count($sessions) ?></span>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>#</th>
          <th>عنوان الجلسة</th>
          <th>الموقع</th>
          <th>الأجهزة الممسوحة</th>
          <th>الحالة</th>
          <th>بواسطة</th>
          <th>التاريخ</th>
          <th class="text-center">إجراء</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($sessions)) { ?>
          <tr>
            <td colspan="8" class="text-center py-5 text-muted">
              <i class="bi bi-qr-code fs-1 d-block mb-2 opacity-50"></i>
              لا توجد جلسات جرد بعد، ابدأ أول جلسة من النموذج أعلاه.
            </td>
          </tr>
        <?php } else { ?>
          <?php foreach ($sessions as $s) { ?>
            <?php $isActive = (($s->status ?? '') === 'active'); ?>
            <tr>
              <td class="fw-bold"><?= (int)$s->id ?></td>
              <td class="fw-bold"><?= htmlspecialchars((string)$s->title, ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-muted"><?= htmlspecialchars((string)($s->location_name ?? 'جميع المواقع'), ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="badge bg-primary-subtle text-primary border px-2 py-1"><?= (int)$s->scanned_count ?> جهاز</span></td>
              <td>
                <?php if ($isActive) { ?>
                  <span class="badge bg-success-subtle text-success border border-success-subtle">نشطة (قيد الجرد)</span>
                <?php } else { ?>
                  <span class="badge bg-secondary-subtle text-secondary border">معتمدة ومغلقة</span>
                <?php } ?>
              </td>
              <td class="text-muted small"><?= htmlspecialchars((string)($s->creator_name ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-muted small" dir="ltr"><?= htmlspecialchars((string)($s->created_at ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-center">
                <a href="index.php?page=stocktake/scan&id=<?= (int)$s->id ?>" class="btn btn-sm btn-outline-primary" style="border-radius: 10px;">
                  <i class="bi <?= $isActive ? 'bi-qr-code-scan' : 'bi-eye' ?> ms-1"></i>
                  <?= $isActive ? 'متابعة المسح' : 'عرض التقرير' ?>
                </a>
              </td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>