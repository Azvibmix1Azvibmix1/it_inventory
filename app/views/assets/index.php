<?php
require_once APPROOT . '/views/layouts/header.php';

$assets     = $data['assets'] ?? [];
$locations  = $data['locations'] ?? [];

$q          = trim($_GET['q'] ?? '');
$status     = trim($_GET['status'] ?? '');
$type       = trim($_GET['type'] ?? '');
$locationId = (int)($_GET['location_id'] ?? 0);
$warranty   = trim($_GET['warranty'] ?? ''); // all | soon | expired

function buildUrl(array $overrides = []): string {
  $q = $_GET ?? [];
  foreach ($overrides as $k => $v) {
    if ($v === null || $v === '') unset($q[$k]);
    else $q[$k] = $v;
  }
  if (empty($q['page'])) $q['page'] = 'assets/index';
  return 'index.php?' . http_build_query($q);
}

// base url لروابط QR
$scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'), '/\\');
$baseUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath;

// warranty helpers
function getWarrantyDate($a): string {
  return (string)($a->warranty_expiry ?? ($a->warranty_expiry_date ?? ($a->warranty_end ?? '')));
}
function warrantyMeta($dateStr): ?array {
  $dateStr = trim((string)$dateStr);
  if ($dateStr === '' || $dateStr === '-') return null;
  try {
    $wDate = new DateTime($dateStr);
    $today = new DateTime('today');
    $days  = (int)$today->diff($wDate)->format('%r%a');
    return ['days' => $days, 'date' => $dateStr];
  } catch (Exception $e) {
    return null;
  }
}
function warrantyBadge($dateStr): array {
  $m = warrantyMeta($dateStr);
  if (!$m) return ['text' => '-', 'cls' => 'bg-secondary'];
  $days = (int)$m['days'];
  if ($days < 0)  return ['text' => 'منتهي', 'cls' => 'bg-danger'];
  if ($days <= 30) return ['text' => "قريب ($days يوم)", 'cls' => 'bg-warning text-dark'];
  return ['text' => "سليم ($days يوم)", 'cls' => 'bg-success'];
}

// فلترة الضمان (عرض فقط)
if ($warranty === 'soon') {
  $assets = array_values(array_filter($assets, function($a){
    $m = warrantyMeta(getWarrantyDate($a));
    return $m && $m['days'] >= 0 && $m['days'] <= 30;
  }));
} elseif ($warranty === 'expired') {
  $assets = array_values(array_filter($assets, function($a){
    $m = warrantyMeta(getWarrantyDate($a));
    return $m && $m['days'] < 0;
  }));
}

$resultsCount = is_array($assets) ? count($assets) : 0;

// رابط تصدير (يحافظ على الفلاتر)
$q2 = $_GET ?? [];
unset($q2['page']);
$exportHref = 'index.php?page=assets/exportcsv';
if (!empty($q2)) $exportHref .= '&' . http_build_query($q2);
?>

<div class="container-fluid py-3">

  <!-- Header -->
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
      <h3 class="mb-0">الأصول / الأجهزة</h3>
      <small class="text-muted">النتائج: <b><?= (int)$resultsCount ?></b> جهاز</small>
    </div>

    <div class="d-flex gap-2">
      <?php if (!empty($data['can_add_asset'])): ?>
        <a href="index.php?page=assets/add" class="btn btn-dark">
          <i class="bi bi-plus-lg"></i> إضافة أصل
        </a>
      <?php endif; ?>

      <a href="<?= htmlspecialchars(buildUrl(['page'=>'assets/print'])) ?>" class="btn btn-outline-secondary">
        <i class="bi bi-printer"></i> طباعة
      </a>

      <a href="<?= htmlspecialchars($exportHref) ?>" class="btn btn-outline-secondary">
        <i class="bi bi-file-earmark-excel"></i> تصدير Excel
      </a>
    </div>
  </div>

  <!-- Quick warranty filters -->
  <div class="d-flex flex-wrap gap-2 mb-3">
    <a class="btn btn-sm <?= $warranty==='' ? 'btn-primary' : 'btn-outline-primary' ?>"
       href="<?= htmlspecialchars(buildUrl(['warranty'=>null])) ?>">عرض الكل</a>

    <a class="btn btn-sm <?= $warranty==='soon' ? 'btn-warning text-dark' : 'btn-outline-warning' ?>"
       href="<?= htmlspecialchars(buildUrl(['warranty'=>'soon'])) ?>">قرب انتهاء الضمان</a>

    <a class="btn btn-sm <?= $warranty==='expired' ? 'btn-danger' : 'btn-outline-danger' ?>"
       href="<?= htmlspecialchars(buildUrl(['warranty'=>'expired'])) ?>">منتهي الضمان</a>
  </div>

  <!-- Filters Card -->
  <form class="card p-3 mb-3" method="get" action="index.php">
    <input type="hidden" name="page" value="assets/index">

    <div class="row g-2 align-items-end">
      <div class="col-md-5">
        <label class="form-label mb-1">بحث</label>
        <input type="text" class="form-control" name="q"
               value="<?= htmlspecialchars($q) ?>"
               placeholder="Asset Tag / Serial / MAC / Brand / Model ...">
      </div>

      <div class="col-md-2">
        <label class="form-label mb-1">الحالة</label>
        <select class="form-select" name="status">
          <option value="">الكل</option>
          <option value="Active"   <?= $status==='Active'?'selected':''; ?>>Active</option>
          <option value="Repair"   <?= $status==='Repair'?'selected':''; ?>>Repair</option>
          <option value="Inactive" <?= $status==='Inactive'?'selected':''; ?>>Inactive</option>
          <option value="Lost"     <?= $status==='Lost'?'selected':''; ?>>Lost</option>
        </select>
      </div>

      <div class="col-md-2">
        <label class="form-label mb-1">النوع</label>
        <input type="text" class="form-control" name="type"
               value="<?= htmlspecialchars($type) ?>" placeholder="مثال: Laptop">
      </div>

      <div class="col-md-2">
        <label class="form-label mb-1">الموقع</label>
        <select class="form-select" name="location_id">
          <option value="0">— كل المواقع —</option>
          <?php foreach ($locations as $loc): 
            $id = (int)($loc->id ?? 0);
            $label = $loc->name_ar ?? ($loc->name ?? ('موقع #'.$id));
          ?>
            <option value="<?= $id ?>" <?= ($locationId===$id)?'selected':''; ?>>
              <?= htmlspecialchars($label) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-1 d-flex gap-2">
        <button class="btn btn-primary w-100" type="submit">
          <i class="bi bi-search"></i>
        </button>
        <a class="btn btn-outline-secondary w-100" href="index.php?page=assets/index">
          <i class="bi bi-x-lg"></i>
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
              <th style="width:60px">#</th>
              <th>Asset Tag</th>
              <th>Serial</th>
              <th>MAC</th>
              <th>النوع</th>
              <th>Brand/Model</th>
              <th>الموقع</th>
              <th>الضمان</th>
              <th>الحالة</th>
              <th class="text-end">إجراءات</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($assets)): ?>
              <tr>
                <td colspan="10" class="text-center py-4 text-muted">
                  لا توجد أجهزة مطابقة للفلاتر الحالية.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($assets as $i => $a): ?>
                <?php
                  $id     = (int)($a->id ?? 0);
                  $tag    = (string)($a->asset_tag ?? '');
                  $serial = (string)($a->serial_no ?? ($a->serial ?? ''));
                  $mac    = (string)($a->mac_address ?? '');
                  $typeV  = (string)($a->type ?? '');
                  $brand  = (string)($a->brand ?? '');
                  $model  = (string)($a->model ?? '');
                  $loc    = (string)($a->location_name ?? '');
                  $statusV = (string)($a->status ?? 'Active');

                  // status badge
                  $badgeCls = 'bg-secondary';
                  $sLower = strtolower($statusV);
                  if (in_array($sLower, ['active','نشط'], true)) $badgeCls = 'bg-success';
                  elseif (in_array($sLower, ['repair','maintenance','صيانة'], true)) $badgeCls = 'bg-warning text-dark';
                  elseif (in_array($sLower, ['inactive','retired','غير نشط'], true)) $badgeCls = 'bg-dark';
                  elseif (in_array($sLower, ['lost','مفقود'], true)) $badgeCls = 'bg-danger';

                  // warranty badge
                  $wb = warrantyBadge(getWarrantyDate($a));

                  // QR
                  $qrUrl = $baseUrl . '/index.php?page=assets/show&id=' . $id;
                  $qrImg = 'https://api.qrserver.com/v1/create-qr-code/?size=120x120&margin=0&data=' . urlencode($qrUrl);
                ?>
                <tr>
                  <td><?= $i+1 ?></td>
                  <td class="fw-semibold"><?= htmlspecialchars($tag) ?></td>
                  <td><?= htmlspecialchars($serial) ?></td>
                  <td><?= htmlspecialchars($mac) ?></td>
                  <td><?= htmlspecialchars($typeV) ?></td>
                  <td><?= htmlspecialchars(trim(($brand.' '.$model))) ?></td>
                  <td><?= htmlspecialchars($loc ?: '-') ?></td>

                  <td>
                    <span class="badge <?= htmlspecialchars($wb['cls']) ?>">
                      <?= htmlspecialchars($wb['text']) ?>
                    </span>
                  </td>

                  <td><span class="badge <?= htmlspecialchars($badgeCls) ?>"><?= htmlspecialchars($statusV) ?></span></td>

                  <td class="text-end">
                    <div class="btn-group btn-group-sm">
                      <a class="btn btn-outline-secondary" href="index.php?page=assets/show&id=<?= $id ?>">عرض</a>
                      <a class="btn btn-outline-primary" href="index.php?page=assets/edit&id=<?= $id ?>">تعديل</a>
                      <a class="btn btn-outline-dark" href="index.php?page=assets/print&id=<?= $id ?>">طباعة</a>
                      <a class="btn btn-outline-success" target="_blank" href="<?= htmlspecialchars($qrImg) ?>">QR</a>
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

  <div class="text-muted small mt-2">ملاحظة: “طباعة” تطبع النتائج الحالية حسب الفلاتر.</div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
