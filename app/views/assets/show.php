<?php
require_once APPROOT . '/views/layouts/header.php';

$a = $data['asset'] ?? null;
if (!$a) {
  echo '<div class="container py-4"><div class="alert alert-danger">لا توجد بيانات للجهاز.</div></div>';
  require_once APPROOT . '/views/layouts/footer.php';
  exit;
}

$id     = (int)($a->id ?? 0);
$tag    = (string)($a->asset_tag ?? '');
$serial = (string)($a->serial_no ?? ($a->serial ?? ''));
$mac    = (string)($a->mac_address ?? '');
$host   = (string)($a->host_name ?? '');
$type   = (string)($a->type ?? '');
$brand  = (string)($a->brand ?? '');
$model  = (string)($a->model ?? '');
$status = (string)($a->status ?? 'Active');

$loc    = (string)($a->location_name ?? ($a->location ?? '-'));
$purchase = (string)($a->purchase_date ?? '');
$warranty = (string)($a->warranty_expiry ?? '');
$notes    = (string)($a->notes ?? '');

// status badge
function statusBadgeClass(string $s): string {
  $s = strtolower(trim($s));
  if (in_array($s, ['active','available','نشط'], true)) return 'bg-success';
  if (in_array($s, ['repair','maintenance','صيانة'], true)) return 'bg-warning text-dark';
  if (in_array($s, ['inactive','retired','غير نشط'], true)) return 'bg-dark';
  if (in_array($s, ['lost','مفقود'], true)) return 'bg-danger';
  return 'bg-secondary';
}

// warranty badge
function warrantyBadge(string $dateStr): array {
  $dateStr = trim($dateStr);
  if ($dateStr === '' || $dateStr === '-') return ['text'=>'-', 'cls'=>'bg-secondary'];

  try {
    $w = new DateTime($dateStr);
    $today = new DateTime('today');
    $days = (int)$today->diff($w)->format('%r%a');

    if ($days < 0) return ['text'=>'منتهي', 'cls'=>'bg-danger'];
    if ($days <= 30) return ['text'=>"قريب ($days يوم)", 'cls'=>'bg-warning text-dark'];
    return ['text'=>"سليم ($days يوم)", 'cls'=>'bg-success'];
  } catch (Throwable $e) {
    return ['text'=>$dateStr, 'cls'=>'bg-secondary'];
  }
}

// QR URL
if (!empty($data['qrUrl'])) {
  $viewUrl = (string)$data['qrUrl'];
} else {
  $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $hostName = $_SERVER['HTTP_HOST'] ?? 'localhost';
  $script   = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
  $base     = preg_replace('#/index\.php$#', '', $script);
  $viewUrl  = $scheme . '://' . $hostName . $base . '/index.php?page=assets/show&id=' . $id;

  if (defined('URLROOT') && URLROOT) {
    $viewUrl = rtrim(URLROOT, '/') . '/index.php?page=assets/show&id=' . $id;
  }
}

$qrImg = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&margin=0&data=' . rawurlencode(trim($viewUrl));

$stCls = statusBadgeClass($status);
$w     = warrantyBadge($warranty);
?>

<div class="container-fluid py-3">

  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
      <h3 class="mb-0">تفاصيل الجهاز</h3>
      <small class="text-muted">Asset Tag: <b><?= htmlspecialchars($tag ?: '-') ?></b> — ID: <?= (int)$id ?></small>
    </div>

    <div class="d-flex gap-2">
      <a href="index.php?page=assets/index" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-right"></i> رجوع
      </a>
      <a href="index.php?page=assets/edit&id=<?= (int)$id ?>" class="btn btn-primary">
        <i class="bi bi-pencil-square"></i> تعديل
      </a>
      <a href="index.php?page=assets/print&id=<?= (int)$id ?>" class="btn btn-dark">
        <i class="bi bi-printer"></i> طباعة
      </a>
    </div>
  </div>

  <div class="row g-3">
    <!-- Info -->
    <div class="col-lg-8">
      <div class="card">
        <div class="card-body">

          <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="badge <?= htmlspecialchars($stCls) ?> px-3 py-2">الحالة: <?= htmlspecialchars($status ?: '-') ?></span>
            <span class="badge <?= htmlspecialchars($w['cls']) ?> px-3 py-2">الضمان: <?= htmlspecialchars($w['text']) ?></span>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">Asset Tag</div>
                <div class="fs-5 fw-semibold"><?= htmlspecialchars($tag ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">Serial</div>
                <div class="fs-5 fw-semibold"><?= htmlspecialchars($serial ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">MAC</div>
                <div class="fw-semibold"><?= htmlspecialchars($mac ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">Host Name</div>
                <div class="fw-semibold"><?= htmlspecialchars($host ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">النوع</div>
                <div class="fw-semibold"><?= htmlspecialchars($type ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">Brand / Model</div>
                <div class="fw-semibold"><?= htmlspecialchars(trim($brand.' '.$model) ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-6">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">الموقع</div>
                <div class="fw-semibold"><?= htmlspecialchars($loc ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-3">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">تاريخ الشراء</div>
                <div class="fw-semibold"><?= htmlspecialchars($purchase ?: '-') ?></div>
              </div>
            </div>

            <div class="col-md-3">
              <div class="border rounded p-3 h-100">
                <div class="text-muted small mb-1">انتهاء الضمان</div>
                <div class="fw-semibold"><?= htmlspecialchars($warranty ?: '-') ?></div>
              </div>
            </div>

            <div class="col-12">
              <div class="border rounded p-3">
                <div class="text-muted small mb-1">ملاحظات</div>
                <div><?= nl2br(htmlspecialchars($notes ?: '—')) ?></div>
              </div>
            </div>
          </div>

        </div>
      </div>
    </div>

    <!-- QR -->
    <div class="col-lg-4">
      <div class="card">
        <div class="card-body text-center">
          <div class="fw-semibold mb-2">QR للجهاز</div>

          <img src="<?= htmlspecialchars($qrImg) ?>" alt="QR" class="img-fluid rounded border" style="max-width:240px">

          <div class="small text-muted mt-2">يمسح لفتح صفحة الجهاز</div>

          <div class="d-grid gap-2 mt-3">
            <a class="btn btn-outline-dark" href="<?= htmlspecialchars($qrImg) ?>" target="_blank">
              <i class="bi bi-box-arrow-up-right"></i> فتح QR
            </a>

            <button class="btn btn-outline-secondary" type="button"
              onclick="navigator.clipboard.writeText('<?= htmlspecialchars($viewUrl) ?>').then(()=>{this.innerText='✅ تم النسخ'; setTimeout(()=>{this.innerHTML='<i class=&quot;bi bi-link-45deg&quot;></i> نسخ رابط الجهاز';},1200);});">
              <i class="bi bi-link-45deg"></i> نسخ رابط الجهاز
            </button>
          </div>

        </div>
      </div>
    </div>

  </div>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>