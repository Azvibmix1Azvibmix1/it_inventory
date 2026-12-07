<?php
// app/views/locations/index.php

if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/header.php';
} else {
  require_once __DIR__ . '/../layouts/header.php';
}

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('intv')) {
  function intv($v): int {
    return (int)$v;
  }
}

if (!function_exists('buildUrl')) {
  function buildUrl(string $page, array $params = []): string {
    $q = array_merge(['page' => $page], $params);
    return 'index.php?' . http_build_query($q);
  }
}

// ===== Data =====
$locations = $data['locations'] ?? [];
if (!is_array($locations) && !is_object($locations)) $locations = [];
$flash  = $data['flash'] ?? null;
$errors = $data['errors'] ?? [];

// ===== Build tree: parent_id => children =====
$byId = [];
$kids = [];
foreach ($locations as $l) {
  $id = intv($l->id ?? 0);
  if (!$id) continue;

  $byId[$id] = $l;

  $pid = $l->parent_id ?? 0;
  $pid = ($pid === '' || $pid === null) ? 0 : intv($pid);
  $kids[$pid][] = $id;
}

$totalLocations = count($byId);
$rootsCount     = count($kids[0] ?? []);

// ===== Type labels, icons & badge styles =====
$typeLabels = [
  'College'    => 'كلية / فرع رئيسي',
  'Building'   => 'مبنى',
  'Department' => 'قسم',
  'Lab'        => 'معمل',
  'Office'     => 'مكتب',
  'Other'      => 'أخرى',
];

$typeIcons = [
  'College'    => 'bi-bank',
  'Building'   => 'bi-buildings',
  'Department' => 'bi-diagram-3',
  'Lab'        => 'bi-pc-display',
  'Office'     => 'bi-door-open',
  'Other'      => 'bi-geo-alt',
];

$typeBadges = [
  'College'    => 'info',
  'Building'   => 'warn',
  'Department' => 'ok',
  'Lab'        => 'info',
  'Office'     => 'muted',
  'Other'      => 'muted',
];

// ===== Flatten tree for parent select =====
$flat = [];
$walk = function ($parent, $depth) use (&$walk, &$kids, &$flat) {
  foreach (($kids[$parent] ?? []) as $id) {
    $flat[] = [$id, $depth];
    $walk($id, $depth + 1);
  }
};
$walk(0, 0);

// ===== Root add permission =====
$role = function_exists('currentRole') ? (string)currentRole() : 'user';
if (function_exists('normalizeRole')) {
  $role = normalizeRole($role);
}
$canAddRoot = in_array($role, ['super_admin', 'manager'], true);

// ===== Render tree node =====
$renderNode = function (int $id, int $depth = 0) use (
  &$renderNode, &$byId, &$kids, $typeLabels, $typeIcons, $typeBadges
) {
  if (!isset($byId[$id])) return;

  $loc      = $byId[$id];
  $childIds = $kids[$id] ?? [];
  $hasKids  = !empty($childIds);

  $name = trim((string)($loc->name_ar ?? ''));
  if ($name === '') $name = 'موقع #' . $id;

  $type = trim((string)($loc->type ?? 'Other'));
  if ($type === '') $type = 'Other';

  $typeLabel = $typeLabels[$type] ?? $type;
  $icon      = $typeIcons[$type] ?? 'bi-diagram-3';
  $badgeCls  = $typeBadges[$type] ?? 'muted';

  $collapseId = 'locCollapse_' . $id;

  $canAdd    = function_exists('canManageLocation') ? (bool)canManageLocation($id, 'add') : true;
  $canEdit   = function_exists('canManageLocation') ? (bool)canManageLocation($id, 'edit') : true;
  $canDelete = function_exists('canManageLocation') ? (bool)canManageLocation($id, 'delete') : true;

  $pad = min(56, $depth * 18);
  ?>
  <div class="loc-node">
    <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
      <div class="d-flex align-items-center gap-2 flex-grow-1" style="min-width: 0;">
        <?php if ($pad > 0): ?>
          <div style="width: <?= (int)$pad ?>px; flex: 0 0 auto;"></div>
        <?php endif; ?>

        <button
          class="icon-btn loc-toggle-btn <?= $hasKids ? '' : 'opacity-0' ?>"
          type="button"
          data-bs-toggle="collapse"
          data-bs-target="#<?= h($collapseId) ?>"
          aria-expanded="false"
          aria-controls="<?= h($collapseId) ?>"
          title="<?= $hasKids ? 'عرض/إخفاء المواقع التابعة' : '' ?>"
          <?= $hasKids ? '' : 'tabindex="-1" aria-hidden="true"' ?>
        >
          <i class="bi bi-chevron-down"></i>
        </button>

        <div class="loc-icon-box">
          <i class="bi <?= h($icon) ?> text-primary"></i>
        </div>

        <div style="min-width: 0;">
          <div class="fw-bold text-truncate" style="max-width: 520px;">
            <?= h($name) ?>
          </div>
          <div class="d-flex align-items-center gap-2 flex-wrap mt-1">
            <span class="td-muted small" dir="ltr">ID: <?= (int)$id ?></span>
            <span class="badgex <?= h($badgeCls) ?>"><?= h($typeLabel) ?></span>
            <?php if ($hasKids): ?>
              <span class="td-muted small">(<?= count($childIds) ?> تابع)</span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="d-flex align-items-center gap-1 no-print">
        <?php if ($canAdd): ?>
          <button
            class="icon-btn text-success"
            type="button"
            title="إضافة موقع تابع"
            data-set-parent="<?= (int)$id ?>"
          >
            <i class="bi bi-plus-lg"></i>
          </button>
        <?php endif; ?>

        <?php if ($canEdit): ?>
          <a class="icon-btn text-primary" title="تعديل" href="<?= h(buildUrl('locations/edit', ['id' => $id])) ?>">
            <i class="bi bi-pencil"></i>
          </a>
        <?php endif; ?>

        <?php if ($canDelete): ?>
          <form method="post" action="<?= h(buildUrl('locations/delete', ['id' => $id])) ?>" class="m-0 d-inline"
                onsubmit="return confirm('تأكيد حذف الموقع؟');">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <button class="icon-btn text-danger" type="submit" title="حذف">
              <i class="bi bi-trash"></i>
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($hasKids): ?>
      <div id="<?= h($collapseId) ?>" class="collapse">
        <div class="loc-node-children">
          <?php foreach ($childIds as $cid) $renderNode((int)$cid, $depth + 1); ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
  <?php
};
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-geo-alt text-primary ms-2"></i> إدارة الهيكل التنظيمي والمواقع
      </h1>
      <div class="page-sub">قم ببناء الهيكل: أضف الكليات ثم المباني التابعة لها، ثم الأقسام والمعامل والمكاتب.</div>
    </div>

    <div class="page-actions no-print">
      <button class="btn btn-light border btn-soft" type="button" onclick="openAll()">
        <i class="bi bi-arrows-expand ms-1"></i> فتح الكل
      </button>
      <button class="btn btn-light border btn-soft" type="button" onclick="closeAll()">
        <i class="bi bi-arrows-collapse ms-1"></i> إغلاق الكل
      </button>

      <?php if ($canAddRoot): ?>
        <a class="btn btn-primary btn-soft" href="#addForm">
          <i class="bi bi-plus-lg ms-1"></i> إضافة موقع جديد
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php
    if (function_exists('flash')) {
      flash('location_msg');
      flash('access_denied');
    }
  ?>

  <?php if (!empty($flash)): ?>
    <div class="alert alert-info alert-dismissible fade show" role="alert">
      <?= h($flash) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif; ?>

  <?php if (!empty($errors) && is_array($errors)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle ms-1"></i> يوجد أخطاء:</div>
      <ul class="m-0">
        <?php foreach ($errors as $e): ?>
          <li><?= h($e) ?></li>
        <?php endforeach; ?>
      </ul>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
  <?php endif; ?>

  <!-- نموذج إضافة موقع جديد -->
  <div id="addForm" class="cardx mb-3 no-print">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-plus-circle text-primary"></i>
        <span>إضافة موقع جديد</span>
      </div>
      <?php if (!$canAddRoot): ?>
        <span class="td-muted small">إضافة مستوى أعلى (بدون أب) للمدير/السوبر أدمن فقط.</span>
      <?php endif; ?>
    </div>

    <div class="cardx-body">
      <form method="post" action="<?= h(buildUrl('locations/add')) ?>">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3 align-items-end">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-bold" for="parent_id">يتبع لـ (الموقع الأب)</label>
            <select id="parent_id" name="parent_id" class="form-select select-soft">
              <?php if ($canAddRoot): ?>
                <option value="0">— لا يوجد (مستوى أعلى) —</option>
              <?php else: ?>
                <option value="">— اختر الموقع الأب —</option>
              <?php endif; ?>

              <?php foreach ($flat as $row): ?>
                <?php
                  [$pid, $depth] = $row;
                  $p     = $byId[$pid] ?? null;
                  $pName = $p ? trim((string)($p->name_ar ?? '')) : '';
                  if ($pName === '') $pName = 'موقع #' . (int)$pid;
                  $pref = str_repeat('— ', (int)$depth);
                ?>
                <option value="<?= (int)$pid ?>">
                  <?= h($pref . $pName) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="td-muted small mt-1">الكلية أو الفرع الرئيسي هو أعلى مستوى.</div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-bold">نوع المكان</label>
            <select name="type" class="form-select select-soft">
              <?php foreach ($typeLabels as $k => $label): ?>
                <option value="<?= h($k) ?>"><?= h($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-bold">الاسم (عربي) <span class="text-danger">*</span></label>
            <input name="name_ar" class="form-control input-soft" required placeholder="مثال: كلية الحاسب">
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-bold">الاسم (إنجليزي)</label>
            <input name="name_en" class="form-control input-soft" dir="ltr" placeholder="Optional">
          </div>

          <div class="col-12">
            <button class="btn btn-primary btn-soft" type="submit">
              <i class="bi bi-check2-circle ms-1"></i> حفظ الموقع
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <!-- شجرة الهيكل التنظيمي -->
  <div id="locationsTree" class="cardx">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-diagram-3 text-primary"></i>
        <span>شجرة الهيكل التنظيمي</span>
      </div>
      <div class="d-flex gap-2">
        <span class="badgex info">المستويات الرئيسية: <?= $rootsCount ?></span>
        <span class="badgex muted">إجمالي المواقع: <?= $totalLocations ?></span>
      </div>
    </div>

    <div class="cardx-body">
      <div class="td-muted small mb-3">
        <i class="bi bi-info-circle ms-1"></i> اضغط السهم لعرض أو إخفاء المواقع التابعة، أو زر (+) لإضافة موقع فرعي مباشرة.
      </div>

      <?php if (empty($kids[0])): ?>
        <div class="text-center td-muted py-5">
          <i class="bi bi-geo-alt fs-1 d-block mb-2 opacity-50"></i>
          لا توجد مواقع مضافة حتى الآن.
        </div>
      <?php else: ?>
        <?php foreach ($kids[0] as $rootId): ?>
          <?php $renderNode((int)$rootId, 0); ?>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

</div>

<script>
  function openAll() {
    document.querySelectorAll('#locationsTree .collapse').forEach(function (el) {
      const c = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
      c.show();
    });
  }

  function closeAll() {
    document.querySelectorAll('#locationsTree .collapse.show').forEach(function (el) {
      const c = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
      c.hide();
    });
  }

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-set-parent]');
    if (!btn) return;
    const parentId = btn.getAttribute('data-set-parent');
    const sel = document.getElementById('parent_id');
    if (sel) {
      sel.value = parentId;
      sel.focus();
    }
    const form = document.getElementById('addForm');
    if (form) form.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
</script>

<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}