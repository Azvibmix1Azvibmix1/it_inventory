<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$actions  = $data['actions'] ?? [];
$filters  = $data['filters'] ?? [];
$users    = $data['users'] ?? [];
$role     = mb_strtolower(trim((string)($data['role'] ?? 'employee')));
$isAdmin  = in_array($role, ['super_admin', 'superadmin'], true);
$isMgr    = ($role === 'manager');

$moduleLabels = [
    'spare_parts' => ['label' => 'قطع الغيار',   'icon' => 'bi-tools',            'badge' => 'bg-warning-subtle text-warning border-warning-subtle'],
    'assets'      => ['label' => 'الأصول',       'icon' => 'bi-pc-display',       'badge' => 'bg-primary-subtle text-primary border-primary-subtle'],
    'locations'   => ['label' => 'المواقع',      'icon' => 'bi-geo-alt',          'badge' => 'bg-info-subtle text-info border-info-subtle'],
    'tickets'     => ['label' => 'التذاكر',      'icon' => 'bi-ticket-perforated','badge' => 'bg-secondary-subtle text-secondary border-secondary-subtle'],
    'users'       => ['label' => 'الموظفين',     'icon' => 'bi-people',           'badge' => 'bg-dark-subtle text-body border'],
];

$actionLabels = [
    'restock'  => ['label' => 'توريد / زيادة كمية', 'class' => 'bg-success text-white'],
    'dispense' => ['label' => 'صرف / سحب كمية',    'class' => 'bg-warning text-dark'],
    'create'   => ['label' => 'إضافة جديدة',        'class' => 'bg-primary text-white'],
    'update'   => ['label' => 'تعديل بيانات',       'class' => 'bg-info text-dark'],
    'delete'   => ['label' => 'حذف',                'class' => 'bg-danger text-white'],
    'transfer' => ['label' => 'نقل / تسليم عهدة',   'class' => 'bg-secondary text-white'],
    'approve'  => ['label' => 'تفعيل حساب',         'class' => 'bg-success text-white'],
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-clock-history text-primary me-2"></i>صفحة الإجراءات وسجل الحركات
    </h3>
    <p class="text-muted small mb-0">
      <?php if ($isAdmin): ?>
        عرض شامل لجميع الإجراءات والحركات في كامل النظام (صلاحية مدير النظام).
      <?php elseif ($isMgr): ?>
        عرض الإجراءات والحركات ضمن نطاق صلاحياتك الإدارية.
      <?php else: ?>
        عرض الإجراءات والحركات التي قمت بتنفيذها في النظام.
      <?php endif; ?>
    </p>
  </div>

  <div class="d-flex gap-2 no-print">
    <button type="button" onclick="window.print()" class="btn btn-light border" style="border-radius: 12px;">
      <i class="bi bi-printer me-1"></i> طباعة السجل
    </button>
  </div>
</div>

<!-- فلاتر البحث -->
<div class="cardx p-3 mb-4 no-print">
  <form method="GET" action="index.php" class="row g-2 align-items-end">
    <input type="hidden" name="page" value="actions/index">

    <div class="col-md-2">
      <label class="form-label small fw-bold">القسم</label>
      <select name="module" class="form-select form-select-sm">
        <option value="">كل الأقسام</option>
        <option value="spare_parts" <?= (($filters['module'] ?? '') === 'spare_parts') ? 'selected' : '' ?>>قطع الغيار</option>
        <option value="assets"      <?= (($filters['module'] ?? '') === 'assets') ? 'selected' : '' ?>>الأصول / الأجهزة</option>
        <option value="locations"   <?= (($filters['module'] ?? '') === 'locations') ? 'selected' : '' ?>>المواقع</option>
        <option value="tickets"     <?= (($filters['module'] ?? '') === 'tickets') ? 'selected' : '' ?>>التذاكر</option>
        <option value="users"       <?= (($filters['module'] ?? '') === 'users') ? 'selected' : '' ?>>الموظفين</option>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">نوع الإجراء</label>
      <select name="action_type" class="form-select form-select-sm">
        <option value="">الكل</option>
        <option value="restock"  <?= (($filters['action_type'] ?? '') === 'restock') ? 'selected' : '' ?>>توريد (+)</option>
        <option value="dispense" <?= (($filters['action_type'] ?? '') === 'dispense') ? 'selected' : '' ?>>صرف (-)</option>
        <option value="create"   <?= (($filters['action_type'] ?? '') === 'create') ? 'selected' : '' ?>>إضافة</option>
        <option value="update"   <?= (($filters['action_type'] ?? '') === 'update') ? 'selected' : '' ?>>تعديل</option>
        <option value="delete"   <?= (($filters['action_type'] ?? '') === 'delete') ? 'selected' : '' ?>>حذف</option>
        <option value="transfer" <?= (($filters['action_type'] ?? '') === 'transfer') ? 'selected' : '' ?>>نقل / عهدة</option>
      </select>
    </div>

    <?php if ($isAdmin || $isMgr): ?>
      <div class="col-md-2">
        <label class="form-label small fw-bold">المنفّذ</label>
        <select name="user_id" class="form-select form-select-sm">
          <option value="">جميع الموظفين</option>
          <?php foreach ($users as $u): ?>
            <option value="<?= (int)$u->user_id ?>" <?= ((string)($filters['user_id'] ?? '') === (string)$u->user_id) ? 'selected' : '' ?>>
              <?= htmlspecialchars((string)$u->user_name, ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>

    <div class="col-md-2">
      <label class="form-label small fw-bold">من تاريخ</label>
      <input type="date" name="date_from" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($filters['date_from'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">بحث</label>
      <input type="text" name="q" class="form-control form-control-sm" placeholder="اسم قطعة، جهاز، ملاحظة..." value="<?= htmlspecialchars((string)($filters['q'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-2 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-primary flex-grow-1" style="border-radius: 10px;">
        <i class="bi bi-funnel me-1"></i> تصفية
      </button>
      <a href="index.php?page=actions/index" class="btn btn-sm btn-light border" style="border-radius: 10px;">مسح</a>
    </div>
  </form>
</div>

<!-- جدول الإجراءات -->
<div class="cardx p-0 overflow-hidden">
  <div class="p-3 border-bottom d-flex justify-content-between align-items-center">
    <h6 class="fw-bold mb-0">سجل الإجراءات المسجلة</h6>
    <span class="badge bg-primary rounded-pill"><?= count($actions) ?> إجراء</span>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th class="px-3 py-3">التاريخ والوقت</th>
          <th>القسم</th>
          <th>العنصر</th>
          <th>الإجراء والكمية</th>
          <th>الموقع</th>
          <th>المستخدم</th>
          <th>ملاحظة / تفاصيل</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($actions)): ?>
          <tr>
            <td colspan="7" class="text-center py-5 text-muted">
              <i class="bi bi-journal-x fs-2 d-block mb-2"></i>
              لا توجد إجراءات مسجلة مطابقة لبحثك حالياً.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($actions as $act): ?>
            <?php
              $modInfo = $moduleLabels[$act->module] ?? ['label' => $act->module, 'icon' => 'bi-dot', 'badge' => 'bg-light text-dark border'];
              $actInfo = $actionLabels[$act->action_type] ?? ['label' => $act->action_type, 'class' => 'bg-secondary text-white'];
              $hasQty  = ($act->qty_change !== null && (int)$act->qty_change !== 0);
              $qChange = (int)($act->qty_change ?? 0);
              $sign    = $qChange > 0 ? '+' : '';
            ?>
            <tr>
              <td class="px-3 text-nowrap small">
                <div class="fw-bold"><?= date('Y-m-d', strtotime((string)$act->created_at)) ?></div>
                <div class="text-muted"><?= date('H:i:s', strtotime((string)$act->created_at)) ?></div>
              </td>

              <td>
                <span class="badge border <?= $modInfo['badge'] ?> px-2 py-1">
                  <i class="bi <?= $modInfo['icon'] ?> me-1"></i><?= htmlspecialchars($modInfo['label'], ENT_QUOTES, 'UTF-8') ?>
                </span>
              </td>

              <td class="fw-bold"><?= htmlspecialchars((string)$act->item_name, ENT_QUOTES, 'UTF-8') ?></td>

              <td>
                <span class="badge <?= $actInfo['class'] ?> px-2 py-1">
                  <?= htmlspecialchars($actInfo['label'], ENT_QUOTES, 'UTF-8') ?>
                  <?php if ($hasQty): ?>
                    <strong class="ms-1" dir="ltr">(<?= $sign . $qChange ?>)</strong>
                  <?php endif; ?>
                </span>

                <?php if ($act->qty_before !== null && $act->qty_after !== null): ?>
                  <div class="small text-muted mt-1" dir="ltr">
                    الرصيد: <strong><?= (int)$act->qty_before ?></strong> ➔ <strong><?= (int)$act->qty_after ?></strong>
                  </div>
                <?php endif; ?>
              </td>

              <td class="small"><?= htmlspecialchars((string)($act->location_name ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>

              <td class="small fw-semibold">
                <i class="bi bi-person-circle text-muted me-1"></i>
                <?= htmlspecialchars((string)$act->user_name, ENT_QUOTES, 'UTF-8') ?>
              </td>

              <td class="small text-muted"><?= htmlspecialchars((string)($act->note ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>