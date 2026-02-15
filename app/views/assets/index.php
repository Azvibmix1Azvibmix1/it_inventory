<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="container-fluid py-3">

  <!-- Top Bar -->
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
      <h3 class="mb-0">الأصول / الأجهزة</h3>
      <small class="text-muted">إدارة الأجهزة والأصول مع بحث وفلترة سريعة</small>
    </div>

    <div class="d-flex gap-2">
      <a href="index.php?page=assets/add" class="btn btn-dark">
        <i class="bi bi-plus-lg"></i> إضافة أصل
      </a>

      <a href="index.php?page=assets/print" class="btn btn-outline-secondary">
        <i class="bi bi-printer"></i> طباعة
      </a>

      <a href="index.php?page=assets/labels" class="btn btn-outline-secondary">
        <i class="bi bi-qr-code"></i> QR
      </a>
    </div>
  </div>

  <!-- Filters -->
  <form class="card p-3 mb-3" method="get" action="index.php">
    <input type="hidden" name="page" value="assets/index">

    <div class="row g-2 align-items-end">
      <div class="col-md-4">
        <label class="form-label mb-1">بحث</label>
        <input type="text" class="form-control" name="q"
               value="<?= htmlspecialchars($data['q'] ?? '') ?>"
               placeholder="بحث بالـ Asset Tag / Serial / MAC / Brand / Model...">
      </div>

      <div class="col-md-2">
        <label class="form-label mb-1">الحالة</label>
        <select class="form-select" name="status">
          <option value="">الكل</option>
          <option value="Active"   <?= (($data['status'] ?? '')==='Active')?'selected':''; ?>>Active</option>
          <option value="Repair"   <?= (($data['status'] ?? '')==='Repair')?'selected':''; ?>>Repair</option>
          <option value="Inactive" <?= (($data['status'] ?? '')==='Inactive')?'selected':''; ?>>Inactive</option>
          <option value="Lost"     <?= (($data['status'] ?? '')==='Lost')?'selected':''; ?>>Lost</option>
        </select>
      </div>

      <div class="col-md-2">
        <label class="form-label mb-1">النوع</label>
        <input type="text" class="form-control" name="type"
               value="<?= htmlspecialchars($data['type'] ?? '') ?>"
               placeholder="مثال: Laptop">
      </div>

      <div class="col-md-2">
        <label class="form-label mb-1">الموقع (ID)</label>
        <input type="number" class="form-control" name="location_id"
               value="<?= (int)($data['location_id'] ?? 0) ?>" placeholder="مثال: 3">
      </div>

      <div class="col-md-2 d-flex gap-2">
        <button class="btn btn-primary w-100" type="submit">
          <i class="bi bi-search"></i> تطبيق
        </button>
        <a class="btn btn-outline-secondary w-100" href="index.php?page=assets/index">
          مسح
        </a>
      </div>
    </div>
  </form>

  <!-- Table -->
  <div class="card">
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>#</th>
              <th>Asset Tag</th>
              <th>Serial</th>
              <th>MAC</th>
              <th>النوع</th>
              <th>Brand/Model</th>
              <th>الموقع</th>
              <th>الحالة</th>
              <th class="text-end">إجراءات</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($data['assets'])): ?>
              <tr>
                <td colspan="9" class="text-center py-4 text-muted">
                  لا يوجد بيانات مطابقة للبحث/الفلترة
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($data['assets'] as $i => $a): ?>
                <?php
                  $status = $a->status ?? '';
                  $badge = 'bg-secondary';
                  if ($status === 'Active') $badge = 'bg-success';
                  elseif ($status === 'Repair') $badge = 'bg-warning text-dark';
                  elseif ($status === 'Inactive') $badge = 'bg-dark';
                  elseif ($status === 'Lost') $badge = 'bg-danger';
                ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td class="fw-semibold"><?= htmlspecialchars($a->asset_tag ?? '') ?></td>
                  <td><?= htmlspecialchars($a->serial_no ?? '') ?></td>
                  <td><?= htmlspecialchars($a->mac_address ?? '') ?></td>
                  <td><?= htmlspecialchars($a->type ?? '') ?></td>
                  <td><?= htmlspecialchars(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?></td>
                  <td><?= htmlspecialchars($a->location_name ?? '-') ?></td>
                  <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($status) ?></span></td>

                  <td class="text-end">
                    <div class="btn-group btn-group-sm">
                      <a class="btn btn-outline-secondary"
                         href="index.php?page=assets/show&id=<?= (int)$a->id ?>">
                        عرض
                      </a>
                      <a class="btn btn-outline-primary"
                         href="index.php?page=assets/edit&id=<?= (int)$a->id ?>">
                        تعديل
                      </a>
                      <a class="btn btn-outline-dark"
                         href="index.php?page=assets/print&id=<?= (int)$a->id ?>">
                        طباعة
                      </a>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
