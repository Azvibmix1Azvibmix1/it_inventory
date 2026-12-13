<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$actions = $data['actions'] ?? [];
$filters = $data['filters'] ?? [];
$mod     = (string)($filters['module'] ?? ($_GET['module'] ?? ''));
$act     = (string)($filters['action_type'] ?? ($_GET['action_type'] ?? ''));
$q       = (string)($filters['q'] ?? ($_GET['q'] ?? ''));
$dFrom   = (string)($filters['date_from'] ?? ($_GET['date_from'] ?? ''));
$dTo     = (string)($filters['date_to'] ?? ($_GET['date_to'] ?? ''));

$moduleLabels = [
    'spare_parts' => ['قطع الغيار', 'bg-warning-subtle text-warning-emphasis border'],
    'assets'      => ['الأصول والعُهد', 'bg-primary-subtle text-primary border'],
    'tickets'     => ['التذاكر', 'bg-info-subtle text-info-emphasis border'],
    'locations'   => ['المواقع', 'bg-secondary-subtle text-body border'],
    'users'       => ['الموظفين', 'bg-dark-subtle text-body border'],
    'settings'    => ['الإعدادات', 'bg-danger-subtle text-danger border'],
    'roles'       => ['الصلاحيات والأدوار', 'bg-danger-subtle text-danger border'],
    'licenses'    => ['التراخيص', 'bg-info-subtle text-info-emphasis border'],
    'stocktake'   => ['الجرد', 'bg-warning-subtle text-warning-emphasis border'],
    'import'      => ['الاستيراد', 'bg-secondary-subtle text-body border'],
    'inventory'   => ['المخزون', 'bg-success-subtle text-success border'],
];

$actionLabels = [
    'create'   => ['إضافة', 'bg-success-subtle text-success border'],
    'update'   => ['تعديل', 'bg-primary-subtle text-primary border'],
    'delete'   => ['حذف', 'bg-danger-subtle text-danger border'],
    'transfer' => ['نقل / عهدة', 'bg-info-subtle text-info-emphasis border'],
    'in'       => ['توريد (+)', 'bg-success-subtle text-success border'],
    'out'      => ['صرف (-)', 'bg-warning-subtle text-warning-emphasis border'],
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-clock-history text-primary ms-2"></i>سجل التدقيق والإجراءات (قبل / بعد)
    </h3>
    <p class="text-muted small mb-0">مراقبة شاملة لكل حركات الإضافة والتعديل والحذف والتوريد مع مقارنة القيم قبل وبعد التعديل.</p>
  </div>
</div>

<!-- الفلاتر -->
<div class="cardx p-3 mb-4">
  <form method="GET" action="index.php" class="row g-2 align-items-end">
    <input type="hidden" name="page" value="actions/index">

    <div class="col-md-3">
      <label class="form-label small fw-bold">بحث</label>
      <input type="text" name="q" class="form-control"
             value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
             placeholder="اسم العنصر، الموظف، أو تفاصيل...">
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">القسم</label>
      <select name="module" class="form-select">
        <option value="">كل الأقسام</option>
        <?php foreach ($moduleLabels as $k => $info) { ?>
          <option value="<?= $k ?>" <?= $mod === $k ? 'selected' : '' ?>><?= $info[0] ?></option>
        <?php } ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">نوع الإجراء</label>
      <select name="action_type" class="form-select">
        <option value="">كل الإجراءات</option>
        <?php foreach ($actionLabels as $k => $info) { ?>
          <option value="<?= $k ?>" <?= $act === $k ? 'selected' : '' ?>><?= $info[0] ?></option>
        <?php } ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">من تاريخ</label>
      <input type="date" name="date_from" class="form-control" value="<?= htmlspecialchars($dFrom, ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">إلى تاريخ</label>
      <input type="date" name="date_to" class="form-control" value="<?= htmlspecialchars($dTo, ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-1 d-flex gap-1">
      <button type="submit" class="btn btn-primary w-100" title="تطبيق"><i class="bi bi-search"></i></button>
      <a href="index.php?page=actions/index" class="btn btn-light border" title="مسح"><i class="bi bi-x-lg"></i></a>
    </div>
  </form>
</div>

<!-- جدول السجل -->
<div class="cardx">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-bold"><i class="bi bi-shield-check text-primary ms-1"></i> سجل الحركات</span>
    <span class="text-muted small">عدد السجلات: <?= count($actions) ?></span>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead>
        <tr>
          <th class="text-nowrap">التاريخ والوقت</th>
          <th>القسم</th>
          <th>الإجراء</th>
          <th>العنصر</th>
          <th>الموقع</th>
          <th>التفاصيل / التغيير</th>
          <th class="text-center">تدقيق قبل/بعد</th>
          <th>المستخدم</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($actions)) { ?>
          <tr>
            <td colspan="8" class="text-center py-5 text-muted">
              <i class="bi bi-journal-text fs-1 d-block mb-2 opacity-50"></i>
              لا توجد إجراءات مسجلة مطابقة للفلاتر الحالية.
            </td>
          </tr>
        <?php } else { ?>
          <?php foreach ($actions as $row) { ?>
            <?php
              $mKey   = (string)($row->module ?? '');
              $aKey   = (string)($row->action_type ?? '');
              $mBadge = $moduleLabels[$mKey] ?? [$mKey ?: 'عام', 'bg-secondary-subtle text-body border'];
              $aBadge = $actionLabels[$aKey] ?? [$aKey ?: 'حركة', 'bg-secondary-subtle text-body border'];

              $hasDiff = !empty($row->before_data) && !empty($row->after_data);
            ?>
            <tr>
              <td class="text-nowrap text-muted" dir="ltr"><?= htmlspecialchars((string)($row->created_at ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="badge <?= $mBadge[1] ?>"><?= htmlspecialchars($mBadge[0]) ?></span></td>
              <td><span class="badge <?= $aBadge[1] ?>"><?= htmlspecialchars($aBadge[0]) ?></span></td>
              <td class="fw-bold"><?= htmlspecialchars((string)($row->item_name ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-muted"><?= htmlspecialchars((string)($row->location_name ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?php if ($row->qty_before !== null && $row->qty_after !== null) { ?>
                  <span class="badge bg-body-tertiary text-body border ms-1" dir="ltr">
                    <?= (int)$row->qty_before ?> ➔ <?= (int)$row->qty_after ?>
                  </span>
                <?php } ?>
                <span><?= htmlspecialchars((string)($row->note ?? '-'), ENT_QUOTES, 'UTF-8') ?></span>
              </td>
              <td class="text-center">
                <?php if ($hasDiff) { ?>
                  <button type="button"
                          class="btn btn-sm btn-outline-primary btn-diff-view"
                          style="border-radius: 10px;"
                          data-item="<?= htmlspecialchars((string)($row->item_name ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                          data-user="<?= htmlspecialchars((string)($row->user_name ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                          data-time="<?= htmlspecialchars((string)($row->created_at ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                          data-before="<?= htmlspecialchars((string)$row->before_data, ENT_QUOTES, 'UTF-8') ?>"
                          data-after="<?= htmlspecialchars((string)$row->after_data, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-arrow-left-right ms-1"></i> قبل / بعد
                  </button>
                <?php } else { ?>
                  <span class="text-muted opacity-50">—</span>
                <?php } ?>
              </td>
              <td class="fw-semibold"><?= htmlspecialchars((string)($row->user_name ?? 'النظام'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
</div>

<!-- نافذة مقارنة قبل / بعد -->
<div class="modal fade" id="diffModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow-lg" style="border-radius: 16px;">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0"><i class="bi bi-arrow-left-right text-primary ms-1"></i> تفاصيل التعديل (قبل / بعد)</h5>
          <div class="small text-muted" id="diffMeta"></div>
        </div>
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-0">
        <div class="table-responsive">
          <table class="table table-bordered align-middle mb-0">
            <thead>
              <tr>
                <th style="width: 26%;">الحقل المعدّل</th>
                <th style="width: 37%;" class="text-danger">القيمة السابقة (قبل)</th>
                <th style="width: 37%;" class="text-success">القيمة الجديدة (بعد)</th>
              </tr>
            </thead>
            <tbody id="diffTableBody"></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const modalEl = document.getElementById('diffModal');
  const tbodyEl = document.getElementById('diffTableBody');
  const metaEl  = document.getElementById('diffMeta');
  if (!modalEl || !tbodyEl) return;

  if (modalEl.parentElement !== document.body) {
    document.body.appendChild(modalEl);
  }

  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[m]));
  }

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.btn-diff-view');
    if (!btn) return;

    const item   = btn.getAttribute('data-item') || '';
    const user   = btn.getAttribute('data-user') || '';
    const time   = btn.getAttribute('data-time') || '';
    let before   = {};
    let after    = {};

    try { before = JSON.parse(btn.getAttribute('data-before') || '{}'); } catch (err) {}
    try { after  = JSON.parse(btn.getAttribute('data-after') || '{}'); } catch (err) {}

    metaEl.textContent = `${item} — بواسطة: ${user} (${time})`;

    const keys = Array.from(new Set([...Object.keys(before), ...Object.keys(after)]));
    tbodyEl.innerHTML = keys.map(k => `
      <tr>
        <td class="fw-bold">${esc(k)}</td>
        <td class="bg-danger-subtle text-danger-emphasis">${esc(before[k] ?? '—')}</td>
        <td class="bg-success-subtle text-success-emphasis fw-bold">${esc(after[k] ?? '—')}</td>
      </tr>
    `).join('');

    if (window.bootstrap && bootstrap.Modal) {
      bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
  });
});
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>