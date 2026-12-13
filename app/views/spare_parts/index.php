<?php
// app/views/spare_parts/index.php

require_once APPROOT . '/views/layouts/header.php';

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('spareSortUrl')) {
  function spareSortUrl(string $key, array $f): string {
    $sort    = $f['sort'] ?? 'name';
    $dir     = $f['dir'] ?? 'asc';
    $nextDir = ($sort === $key && $dir === 'asc') ? 'desc' : 'asc';

    $params = [
      'page'        => 'spareparts/index',
      'q'           => $f['q'] ?? '',
      'location_id' => (int)($f['location_id'] ?? 0),
      'status'      => $f['status'] ?? '',
      'sort'        => $key,
      'dir'         => $nextDir,
    ];
    return 'index.php?' . http_build_query($params);
  }
}

if (!function_exists('spareSortIcon')) {
  function spareSortIcon(string $key, string $currSort, string $currDir): string {
    if ($currSort !== $key) return '<i class="bi bi-arrow-down-up opacity-50 ms-1 small"></i>';
    return $currDir === 'asc'
      ? '<i class="bi bi-sort-up text-primary ms-1"></i>'
      : '<i class="bi bi-sort-down text-primary ms-1"></i>';
  }
}

if (!function_exists('sparePageUrl')) {
  function sparePageUrl(int $p, array $f): string {
    $params = [
      'page'        => 'spareparts/index',
      'q'           => $f['q'] ?? '',
      'location_id' => (int)($f['location_id'] ?? 0),
      'status'      => $f['status'] ?? '',
      'sort'        => $f['sort'] ?? 'name',
      'dir'         => $f['dir'] ?? 'asc',
      'p'           => $p,
    ];
    return 'index.php?' . http_build_query($params);
  }
}

// ===== Permissions =====
$canCreateParts = !function_exists('can') || can('spare_parts.create') || can('spare_parts.manage');
$canEditParts   = !function_exists('can') || can('spare_parts.edit')   || can('spare_parts.manage');
$canDeleteParts = !function_exists('can') || can('spare_parts.delete') || can('spare_parts.manage');
$canAdjustParts = !function_exists('can') || can('spare_parts.adjust') || can('spare_parts.edit') || can('spare_parts.manage');
$canExportParts = !function_exists('can') || can('reports.export');

// ===== Data =====
$printMode   = !empty($data['print_mode']);
$f           = $data['filters'] ?? ($data['filter'] ?? []);
$q           = (string)($f['q'] ?? '');
$selectedLoc = (int)($f['location_id'] ?? 0);
$status      = (string)($f['status'] ?? '');
$currSort    = (string)($f['sort'] ?? 'name');
$currDir     = (string)($f['dir'] ?? 'asc');

$paramsBase = [
  'q'           => $q,
  'location_id' => $selectedLoc,
  'status'      => $status,
  'sort'        => $currSort,
  'dir'         => $currDir,
];

$printUrl  = 'index.php?' . http_build_query(['page' => 'spareparts/print'] + $paramsBase);
$exportUrl = 'index.php?' . http_build_query(['page' => 'spareparts/export'] + $paramsBase);
$addUrl    = (defined('URLROOT') ? rtrim(URLROOT, '/') . '/' : '') . 'index.php?page=spareParts/add';

// KPI Counts
$parts      = $data['parts'] ?? [];
if (!is_array($parts)) $parts = [];
$totalCount = count($parts);
$outCount   = 0;
$lowCount   = 0;

foreach ($parts as $p) {
  $qty = (int)($p->quantity ?? 0);
  $min = (int)($p->min_quantity ?? 0);
  if ($qty <= 0) {
    $outCount++;
  } elseif ($qty <= $min) {
    $lowCount++;
  }
}

$pg       = $data['pagination'] ?? null;
$returnTo = (string)($_SERVER['REQUEST_URI'] ?? 'index.php?page=spareparts/index');
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-cpu text-primary ms-2"></i> إدارة قطع الغيار
      </h1>
      <div class="page-sub">متابعة أرصدة المخزون، التوريد والصرف السريع، وسجل الحركات.</div>
    </div>

    <div class="page-actions no-print">
      <?php if ($canCreateParts): ?>
        <a href="<?= h($addUrl) ?>" class="btn btn-primary btn-soft">
          <i class="bi bi-plus-lg ms-1"></i> إضافة قطعة جديدة
        </a>
      <?php endif; ?>

      <a href="<?= h($printUrl) ?>" target="_blank" class="btn btn-light border btn-soft">
        <i class="bi bi-printer ms-1"></i> طباعة
      </a>

      <?php if ($canExportParts): ?>
        <a href="<?= h($exportUrl) ?>" class="btn btn-success btn-soft">
          <i class="bi bi-file-earmark-excel ms-1"></i> Excel
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <!-- بطاقات المؤشرات (KPI) -->
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="card kpi-stat kpi-accent-primary h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-primary mb-1">إجمالي القطع المسجلة</div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $totalCount ?></div>
          </div>
          <div class="icon-circle bg-primary-soft">
            <i class="bi bi-box-seam"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-md-4">
      <div class="card kpi-stat kpi-accent-warning h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-warning mb-1">قطع منخفضة العدد</div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $lowCount ?></div>
          </div>
          <div class="icon-circle bg-warning-soft">
            <i class="bi bi-exclamation-triangle"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-md-4">
      <div class="card kpi-stat kpi-accent-danger h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-danger mb-1">قطع نفدت كميتها</div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $outCount ?></div>
          </div>
          <div class="icon-circle bg-danger-soft">
            <i class="bi bi-x-octagon"></i>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- بطاقة البحث والفلترة -->
  <div class="cardx mb-3 no-print">
    <div class="cardx-body">
      <div class="cardx-title">
        <i class="bi bi-funnel text-primary ms-1"></i> بحث وفلترة
      </div>

      <form method="get" action="index.php" class="filters">
        <input type="hidden" name="page" value="spareparts/index">

        <input type="text" name="q" class="form-control input-soft"
               value="<?= h($q) ?>" placeholder="بحث (اسم القطعة أو PN)">

        <select name="location_id" class="form-select select-soft">
          <option value="0">كل المواقع</option>
          <?php foreach (($data['locations'] ?? []) as $loc): ?>
            <?php $lid = (int)($loc->id ?? 0); ?>
            <option value="<?= $lid ?>" <?= $lid === $selectedLoc ? 'selected' : '' ?>>
              <?= h((string)($loc->name_ar ?? $loc->name_en ?? ('موقع #' . $lid))) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select name="status" class="form-select select-soft">
          <option value=""    <?= $status === '' ? 'selected' : '' ?>>كل الحالات</option>
          <option value="ok"  <?= $status === 'ok' ? 'selected' : '' ?>>متوفر</option>
          <option value="low" <?= $status === 'low' ? 'selected' : '' ?>>منخفض</option>
          <option value="out" <?= $status === 'out' ? 'selected' : '' ?>>منتهية</option>
        </select>

        <div class="d-flex gap-2" style="grid-column: 1 / -1; justify-content: flex-start;">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-search ms-1"></i> تطبيق
          </button>
          <a class="btn btn-light border btn-soft" href="index.php?page=spareparts/index">
            <i class="bi bi-x-circle ms-1"></i> مسح الفلاتر
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- جدول سجل المخزون -->
  <div class="cardx">
    <div class="card-header d-flex align-items-center justify-content-between">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-table text-primary"></i>
        <span>سجل المخزون</span>
      </div>
      <span class="td-muted small fw-bold">عدد السجلات: <?= $totalCount ?></span>
    </div>

    <div class="cardx-body p-0">
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0">
          <thead>
            <tr>
              <th>
                <a href="<?= h(spareSortUrl('name', $f)) ?>" class="text-decoration-none text-reset">
                  اسم القطعة <?= spareSortIcon('name', $currSort, $currDir) ?>
                </a>
              </th>
              <th>رقم القطعة (PN)</th>
              <th>
                <a href="<?= h(spareSortUrl('qty', $f)) ?>" class="text-decoration-none text-reset">
                  الكمية <?= spareSortIcon('qty', $currSort, $currDir) ?>
                </a>
              </th>
              <th>
                <a href="<?= h(spareSortUrl('location', $f)) ?>" class="text-decoration-none text-reset">
                  الموقع <?= spareSortIcon('location', $currSort, $currDir) ?>
                </a>
              </th>
              <th>
                <a href="<?= h(spareSortUrl('status', $f)) ?>" class="text-decoration-none text-reset">
                  الحالة <?= spareSortIcon('status', $currSort, $currDir) ?>
                </a>
              </th>
              <th class="text-center no-print">إجراءات سريعة</th>
            </tr>
          </thead>

          <tbody>
            <?php if (!empty($parts)): ?>
              <?php foreach ($parts as $part): ?>
                <?php
                  $pid     = (int)($part->id ?? 0);
                  $qty     = (int)($part->quantity ?? 0);
                  $minQty  = (int)($part->min_quantity ?? 0);
                  $locId   = (int)($part->location_id ?? 0);
                  $locName = (string)($part->location_name_ar ?? '');
                  if ($locName === '' && !empty($part->location_name_en)) {
                    $locName = (string)$part->location_name_en;
                  }

                  if ($qty <= 0) {
                    $qtyCls = 'text-danger';
                    $stCls  = 'danger';
                    $stLbl  = 'نافذ';
                    $stIcon = 'bi-x-circle';
                  } elseif ($qty <= $minQty) {
                    $qtyCls = 'text-warning';
                    $stCls  = 'warn';
                    $stLbl  = 'منخفض';
                    $stIcon = 'bi-exclamation-triangle';
                  } else {
                    $qtyCls = 'text-success';
                    $stCls  = 'ok';
                    $stLbl  = 'متوفر';
                    $stIcon = 'bi-check-circle';
                  }
                ?>
                <tr>
                  <td class="fw-bold"><?= h($part->name ?? '—') ?></td>
                  <td class="td-muted text-nowrap" dir="ltr"><?= h(($part->part_number ?? '') !== '' ? $part->part_number : '—') ?></td>

                  <td>
                    <span class="<?= $qtyCls ?> fw-bold" dir="ltr"><?= $qty ?></span>
                  </td>

                  <td class="td-muted text-nowrap"><?= h($locName !== '' ? $locName : 'غير محدد') ?></td>

                  <td>
                    <span class="badgex <?= $stCls ?>">
                      <i class="bi <?= $stIcon ?>"></i> <?= $stLbl ?>
                    </span>
                  </td>

                  <td class="text-center text-nowrap no-print">
                    <div class="d-inline-flex gap-1 align-items-center">

                      <?php if ($canAdjustParts): ?>
                        <!-- توريد +1 -->
                        <form method="post" action="index.php?page=spareparts/adjust" class="d-inline">
                          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                          <input type="hidden" name="id" value="<?= $pid ?>">
                          <input type="hidden" name="delta" value="1">
                          <input type="hidden" name="location_id" value="<?= $locId ?>">
                          <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                          <button type="submit" class="btn btn-sm btn-success" title="توريد +1">
                            <i class="bi bi-plus-circle"></i>
                          </button>
                        </form>

                        <!-- صرف -1 -->
                        <form method="post" action="index.php?page=spareparts/adjust" class="d-inline">
                          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                          <input type="hidden" name="id" value="<?= $pid ?>">
                          <input type="hidden" name="delta" value="-1">
                          <input type="hidden" name="location_id" value="<?= $locId ?>">
                          <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                          <button type="submit" class="btn btn-sm btn-warning text-dark" title="صرف -1">
                            <i class="bi bi-dash-circle"></i>
                          </button>
                        </form>

                        <!-- توريد / صرف كمية مخصصة -->
                        <button type="button"
                                class="btn btn-sm btn-outline-primary btn-custom-adjust"
                                data-bs-toggle="modal"
                                data-bs-target="#customAdjustModal"
                                data-id="<?= $pid ?>"
                                data-name="<?= h($part->name ?? '') ?>"
                                data-qty="<?= $qty ?>"
                                data-loc="<?= $locId ?>"
                                title="توريد أو صرف كمية محددة">
                          <i class="bi bi-plus-slash-minus"></i>
                        </button>
                      <?php endif; ?>

                      <?php if ($canEditParts): ?>
                        <!-- تعديل -->
                        <a href="index.php?page=spareparts/edit&id=<?= $pid ?>"
                           class="icon-btn text-primary" title="تعديل">
                          <i class="bi bi-pencil"></i>
                        </a>
                      <?php endif; ?>

                      <?php if ($canDeleteParts): ?>
                        <!-- حذف -->
                        <form method="post" action="index.php?page=spareparts/delete" class="d-inline"
                              onsubmit="return confirm('متأكد تبغى تحذف القطعة؟');">
                          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                          <input type="hidden" name="id" value="<?= $pid ?>">
                          <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                          <button type="submit" class="icon-btn text-danger" title="حذف">
                            <i class="bi bi-trash"></i>
                          </button>
                        </form>
                      <?php endif; ?>

                      <!-- سجل الحركة -->
                      <button type="button"
                              class="icon-btn btn-moves"
                              data-bs-toggle="modal"
                              data-bs-target="#movesModal"
                              data-id="<?= $pid ?>"
                              data-name="<?= h($part->name ?? '') ?>"
                              data-pn="<?= h($part->part_number ?? '') ?>"
                              title="سجل الحركة">
                        <i class="bi bi-clock-history"></i>
                      </button>

                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php else: ?>
              <tr>
                <td colspan="6" class="text-center py-5 td-muted">
                  <i class="bi bi-box-seam fs-1 d-block mb-2 opacity-50"></i>
                  لا توجد قطع غيار مسجلة مطابقة للفلاتر الحالية.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pagination -->
    <?php if ($pg && ($pg['total_pages'] ?? 1) > 1): ?>
      <?php
        $current = (int)$pg['page'];
        $total   = (int)$pg['total_pages'];
        $start   = max(1, $current - 3);
        $end     = min($total, $current + 3);
      ?>
      <div class="cardx-body border-top d-flex flex-column align-items-center gap-2 no-print">
        <nav>
          <ul class="pagination justify-content-center flex-wrap mb-0">
            <li class="page-item <?= $current <= 1 ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= $current <= 1 ? '#' : h(sparePageUrl($current - 1, $f)) ?>">السابق</a>
            </li>

            <?php if ($start > 1): ?>
              <li class="page-item"><a class="page-link" href="<?= h(sparePageUrl(1, $f)) ?>">1</a></li>
              <?php if ($start > 2): ?>
                <li class="page-item disabled"><span class="page-link">…</span></li>
              <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $start; $i <= $end; $i++): ?>
              <li class="page-item <?= $i === $current ? 'active' : '' ?>">
                <a class="page-link" href="<?= h(sparePageUrl($i, $f)) ?>"><?= $i ?></a>
              </li>
            <?php endfor; ?>

            <?php if ($end < $total): ?>
              <?php if ($end < $total - 1): ?>
                <li class="page-item disabled"><span class="page-link">…</span></li>
              <?php endif; ?>
              <li class="page-item"><a class="page-link" href="<?= h(sparePageUrl($total, $f)) ?>"><?= $total ?></a></li>
            <?php endif; ?>

            <li class="page-item <?= $current >= $total ? 'disabled' : '' ?>">
              <a class="page-link" href="<?= $current >= $total ? '#' : h(sparePageUrl($current + 1, $f)) ?>">التالي</a>
            </li>
          </ul>
        </nav>

        <div class="td-muted small fw-semibold">
          عرض <?= (int)($pg['per_page'] ?? 0) ?> لكل صفحة — إجمالي النتائج: <?= (int)($pg['total_rows'] ?? 0) ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

</div>

<!-- Movements Modal -->
<div class="modal fade" id="movesModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="movesModalTitle">سجل حركة القطعة</h5>
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">

        <div id="movesAlert" class="alert alert-danger d-none"></div>

        <div class="table-responsive">
          <table class="table table-sm table-hover tablex align-middle mb-0">
            <thead>
              <tr>
                <th class="text-nowrap">التاريخ</th>
                <th class="text-nowrap">الوقت</th>
                <th class="text-nowrap">الحركة</th>
                <th class="text-nowrap">الموقع</th>
                <th class="text-nowrap">المستخدم</th>
                <th>ملاحظة</th>
              </tr>
            </thead>
            <tbody id="movesTbody">
              <tr><td colspan="6" class="text-center td-muted py-4">...</td></tr>
            </tbody>
          </table>
        </div>

      </div>
    </div>
  </div>
</div>

<script>
(function () {
  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[m]));
  }

  const modalEl = document.getElementById('movesModal');
  const titleEl = document.getElementById('movesModalTitle');
  const tbodyEl = document.getElementById('movesTbody');
  const alertEl = document.getElementById('movesAlert');

  if (!modalEl || !titleEl || !tbodyEl || !alertEl) return;
  if (modalEl.dataset.bound) return;
  modalEl.dataset.bound = '1';

  function showError(msg) {
    alertEl.classList.remove('d-none');
    alertEl.textContent = msg;
  }

  function hideError() {
    alertEl.classList.add('d-none');
    alertEl.textContent = '';
  }

  function setLoading() {
    tbodyEl.innerHTML = '<tr><td colspan="6" class="text-center td-muted py-4">جاري التحميل...</td></tr>';
  }

  function splitDT(x) {
    if (!x) return { d: '', t: '' };
    const s = String(x);
    if (s.includes(' ')) {
      const parts = s.split(' ');
      return { d: parts[0] || '', t: parts[1] || '' };
    }
    return { d: '', t: s };
  }

  function renderRows(rows) {
    if (!rows || !rows.length) {
      tbodyEl.innerHTML = '<tr><td colspan="6" class="text-center td-muted py-4">لا توجد حركات مسجلة</td></tr>';
      return;
    }

    tbodyEl.innerHTML = rows.map(r => {
      const dt   = splitDT(r.time_full ?? r.time ?? '');
      const date = esc(r.date ?? dt.d);
      const time = esc(r.time ?? dt.t);

      return `
        <tr>
          <td class="text-nowrap" dir="ltr">${date}</td>
          <td class="text-nowrap" dir="ltr">${time}</td>
          <td class="fw-bold">${esc(r.move)}</td>
          <td class="td-muted">${esc(r.location)}</td>
          <td class="td-muted">${esc(r.user)}</td>
          <td>${esc(r.note)}</td>
        </tr>
      `;
    }).join('');
  }

  modalEl.addEventListener('show.bs.modal', async (ev) => {
    const btn  = ev.relatedTarget;
    const id   = btn?.getAttribute('data-id');
    const name = btn?.getAttribute('data-name') || '';
    const pn   = btn?.getAttribute('data-pn') || '';

    titleEl.textContent = `سجل حركة: ${name}${pn ? ` (PN: ${pn})` : ''}`;

    hideError();
    setLoading();

    try {
      const url  = `index.php?page=spareparts/movements&id=${encodeURIComponent(id)}`;
      const res  = await fetch(url, { credentials: 'same-origin' });
      const data = await res.json();

      if (!data || data.ok !== true) {
        showError((data && data.message) ? data.message : 'تعذر جلب السجل');
        renderRows([]);
        return;
      }

      renderRows(data.rows || []);
    } catch (e) {
      showError('خطأ أثناء جلب السجل: ' + (e?.message || e));
      renderRows([]);
    }
  });
})();
</script>

<?php if ($canAdjustParts): ?>
  <!-- Custom Adjust Modal -->
  <div class="modal fade" id="customAdjustModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <form method="post" action="index.php?page=spareparts/adjust" class="modal-content" id="customAdjustForm">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" id="adjPartId" value="">
        <input type="hidden" name="delta" id="adjDeltaVal" value="">
        <input type="hidden" name="location_id" id="adjLocId" value="">
        <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">

        <div class="modal-header">
          <h5 class="modal-title fw-bold">توريد / صرف كمية</h5>
          <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>

        <div class="modal-body">
          <div class="alert alert-light border small mb-3">
            القطعة: <strong id="adjPartName">-</strong> — الرصيد الحالي: <strong id="adjCurQty" dir="ltr">0</strong>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-bold">نوع الحركة</label>
              <select id="adjOpType" class="form-select">
                <option value="in">توريد / إضافة (+)</option>
                <option value="out">صرف / سحب (-)</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold">الكمية</label>
              <input type="number" id="adjAmount" class="form-control" min="1" value="1" required>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-1 mb-3">
            <button type="button" class="btn btn-sm btn-outline-success quick-qty" data-op="in" data-val="5">+5</button>
            <button type="button" class="btn btn-sm btn-outline-success quick-qty" data-op="in" data-val="10">+10</button>
            <button type="button" class="btn btn-sm btn-outline-success quick-qty" data-op="in" data-val="15">+15</button>
            <button type="button" class="btn btn-sm btn-outline-warning text-dark quick-qty" data-op="out" data-val="5">-5</button>
          </div>

          <div>
            <label class="form-label small fw-bold">ملاحظة / سبب الحركة (اختياري)</label>
            <input type="text" name="note" class="form-control" placeholder="مثال: توريد دفعة جديدة أو صرف لتذكرة #12">
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-light border" data-bs-dismiss="modal">إلغاء</button>
          <button type="submit" class="btn btn-primary">تأكيد وتسجيل الحركة</button>
        </div>
      </form>
    </div>
  </div>

  <script>
  document.addEventListener('DOMContentLoaded', function () {
    const adjModal = document.getElementById('customAdjustModal');
    const adjForm  = document.getElementById('customAdjustForm');
    if (!adjModal || !adjForm) return;

    if (adjModal.parentElement !== document.body) {
      document.body.appendChild(adjModal);
    }

    let currentStock = 0;

    adjModal.addEventListener('show.bs.modal', function (ev) {
      const btn = ev.relatedTarget;
      currentStock = parseInt(btn?.getAttribute('data-qty') || '0', 10);

      document.getElementById('adjPartId').value         = btn?.getAttribute('data-id') || '';
      document.getElementById('adjLocId').value          = btn?.getAttribute('data-loc') || '0';
      document.getElementById('adjPartName').textContent = btn?.getAttribute('data-name') || '-';
      document.getElementById('adjCurQty').textContent   = currentStock;
      document.getElementById('adjOpType').value         = 'in';
      document.getElementById('adjAmount').value         = '1';

      setTimeout(() => document.getElementById('adjAmount')?.select(), 150);
    });

    adjModal.querySelectorAll('.quick-qty').forEach(function (qBtn) {
      qBtn.addEventListener('click', function () {
        document.getElementById('adjOpType').value = this.getAttribute('data-op');
        document.getElementById('adjAmount').value = this.getAttribute('data-val');
      });
    });

    adjForm.addEventListener('submit', function (e) {
      const op  = document.getElementById('adjOpType').value;
      const amt = Math.abs(parseInt(document.getElementById('adjAmount').value || '0', 10));
      if (amt <= 0) {
        e.preventDefault();
        return;
      }
      if (op === 'out' && amt > currentStock) {
        alert('الكمية المطلوب صرفها (' + amt + ') أكبر من الرصيد المتوفر حالياً (' + currentStock + ')!');
        e.preventDefault();
        return;
      }
      document.getElementById('adjDeltaVal').value = (op === 'out') ? -amt : amt;
    });
  });
  </script>
<?php endif; ?>

<?php if (!empty($printMode)): ?>
  <script>
    window.addEventListener('load', () => {
      window.print();
      window.onafterprint = () => window.close();
    });
  </script>
<?php endif; ?>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>