<?php require APPROOT . '/views/layouts/header.php'; ?>

<style>
  .roles-matrix-table th,
  .roles-matrix-table td {
    padding-left: 0.65rem !important;
    padding-right: 0.65rem !important;
  }
  .special-perm-item {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin: 0;
    padding: 4px 10px;
    border-radius: 10px;
    background: rgba(148, 163, 184, 0.12);
    cursor: pointer;
    white-space: nowrap;
  }
  .special-perm-item .form-check-input {
    margin: 0 !important;
    float: none !important;
    flex-shrink: 0;
  }
</style>

<?php
$roles        = $data['roles'] ?? [];
$selectedRole = $data['selected_role'] ?? null;
$selectedSlug = (string)($data['selected_slug'] ?? 'manager');
$activeTab    = (string)($data['active_tab'] ?? 'matrix');
$catalog      = $data['catalog'] ?? [];
$rolePerms    = $data['role_perms'] ?? [];
$roleScope    = $data['role_scope'] ?? ['mode' => 'all', 'location_ids' => []];
$locations    = $data['locations'] ?? [];
$auditLogs    = $data['audit_logs'] ?? [];
$users        = $data['users'] ?? [];
$selectedUser = $data['selected_user'] ?? null;
$userEff      = $data['user_effective'] ?? null;
$allOverrides = $data['all_active_overrides'] ?? [];

$isSuperRole  = ($selectedSlug === 'superadmin');
$isSelfRole   = (!isSuperAdmin() && $selectedSlug === normalizedUserRole());
$isLocked     = ($isSuperRole || $isSelfRole);
$totalKeys    = count(RolePermission::allPermissionKeys());

$roleNamesMap = [];
foreach ($roles as $rItem) {
    $roleNamesMap[$rItem->slug] = $rItem->name_ar;
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-shield-lock text-primary ms-2"></i>إدارة الصلاحيات والأدوار
    </h3>
    <p class="text-muted small mb-0">التحكم الدقيق في صلاحيات الوحدات، نطاق المواقع الشجري، التفويضات الفردية المؤقتة، وسجل التغييرات.</p>
  </div>

  <button type="button" class="btn btn-primary px-4" style="border-radius: 12px;" data-bs-toggle="modal" data-bs-target="#newRoleModal">
    <i class="bi bi-plus-lg ms-1"></i> إنشاء / نسخ دور جديد
  </button>
</div>

<?php if (function_exists('flash')) { flash('roles_msg'); } ?>

<!-- شريط اختيار الدور -->
<?php if ($activeTab !== 'users' && $activeTab !== 'audit') { ?>
<div class="cardx p-3 mb-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex flex-wrap gap-2">
      <?php foreach ($roles as $r) { ?>
        <?php $active = ($r->slug === $selectedSlug); ?>
        <a href="index.php?page=roles/index&role=<?= urlencode((string)$r->slug) ?>&tab=<?= urlencode($activeTab) ?>"
           class="btn btn-sm <?= $active ? 'btn-primary fw-bold' : 'btn-light border' ?>"
           style="border-radius: 12px; padding: 8px 14px;">
          <?= htmlspecialchars((string)$r->name_ar, ENT_QUOTES, 'UTF-8') ?>
          <span class="badge <?= $active ? 'bg-white text-primary' : 'bg-secondary-subtle text-body' ?> ms-1">
            <?= (int)$r->perms_count ?>
          </span>
        </a>
      <?php } ?>
    </div>

    <?php if ($selectedRole && (int)($selectedRole->is_system ?? 0) === 0) { ?>
      <form method="POST" action="index.php?page=roles/delete_role" onsubmit="return confirm('متأكد من حذف هذا الدور؟');">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius: 10px;">
          <i class="bi bi-trash ms-1"></i> حذف الدور
        </button>
      </form>
    <?php } ?>
  </div>

  <?php if ($selectedRole && !empty($selectedRole->description)) { ?>
    <div class="small text-muted mt-2 pt-2 border-top">
      <i class="bi bi-info-circle ms-1"></i> <?= htmlspecialchars((string)$selectedRole->description, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php } ?>
</div>
<?php } ?>

<!-- التبويبات الأربعة -->
<ul class="nav nav-pills gap-2 mb-4">
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'matrix' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="index.php?page=roles/index&role=<?= urlencode($selectedSlug) ?>&tab=matrix">
      <i class="bi bi-grid-3x3-gap ms-1"></i> 1. مصفوفة الأدوار
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'scope' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="index.php?page=roles/index&role=<?= urlencode($selectedSlug) ?>&tab=scope">
      <i class="bi bi-diagram-3 ms-1"></i> 2. نطاق المواقع
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'audit' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="index.php?page=roles/index&role=<?= urlencode($selectedSlug) ?>&tab=audit">
      <i class="bi bi-clock-history ms-1"></i> 3. سجل التغييرات والتراجع
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'users' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="index.php?page=roles/index&role=<?= urlencode($selectedSlug) ?>&tab=users">
      <i class="bi bi-person-badge ms-1"></i> 4. المستخدمون والتفويضات المؤقتة
      <?php if (!empty($allOverrides)) { ?>
        <span class="badge bg-warning text-dark ms-1"><?= count($allOverrides) ?></span>
      <?php } ?>
    </a>
  </li>
</ul>

<?php if ($activeTab === 'matrix') { ?>
  <!-- ==================== التبويب 1: مصفوفة الصلاحيات ==================== -->
  <form method="POST" action="index.php?page=roles/save_matrix" id="matrixForm">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">

    <div class="cardx">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <h5 class="fw-bold mb-0">
          صلاحيات دور: <span class="text-primary"><?= htmlspecialchars((string)($selectedRole->name_ar ?? $selectedSlug), ENT_QUOTES, 'UTF-8') ?></span>
        </h5>

        <?php if (!$isLocked) { ?>
          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-primary fw-bold px-3" style="border-radius: 10px;" id="btnSelectAll">
              <i class="bi bi-lightning-charge-fill ms-1"></i> كل شيء
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary px-3" style="border-radius: 10px;" id="btnClearAll">
              إلغاء الكل
            </button>
            <button type="button" class="btn btn-sm btn-outline-info px-3" style="border-radius: 10px;" id="btnViewOnly">
              عرض فقط
            </button>
          </div>
        <?php } ?>
      </div>

      <?php if ($isSuperRole) { ?>
        <div class="alert alert-info m-3 mb-0 small">
          <i class="bi bi-shield-check ms-1"></i> المشرف العام يمتلك كافة الصلاحيات بشكل دائم ومحصّن ضد التعديل لضمان عدم فقدان الوصول للنظام.
        </div>
      <?php } elseif ($isSelfRole) { ?>
        <div class="alert alert-warning m-3 mb-0 small">
          <i class="bi bi-lock ms-1"></i> وضع القراءة فقط: لا يمكنك تعديل صلاحيات دورك الشخصي لمنع تصعيد الصلاحيات.
        </div>
      <?php } ?>

      <div class="alert alert-danger m-3 mb-0 small d-none" id="dangerPermBanner">
        <i class="bi bi-exclamation-triangle-fill ms-1"></i>
        <strong>تنبيه أمني:</strong> هذا الدور يمتلك صلاحيات حساسة (حذف سجلات، تعديل الإعدادات، أو اعتماد الاستيراد الجماعي). تأكد من منحها للمصرح لهم فقط.
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 roles-matrix-table">
          <thead>
            <tr>
              <th style="min-width: 175px;">الوحدة</th>
              <th class="text-center">عرض</th>
              <th class="text-center">إضافة</th>
              <th class="text-center">تعديل</th>
              <th class="text-center">حذف</th>
              <th>صلاحيات خاصة</th>
              <th class="text-center">تحديد الصف</th>
            </tr>
          </thead>
          <tbody>
            <?php
              $crudCols = ['view', 'create', 'edit', 'delete'];
              foreach ($catalog as $modKey => $def) {
                $dangerList = $def['danger'] ?? [];
            ?>
              <tr data-module-row="<?= htmlspecialchars($modKey, ENT_QUOTES, 'UTF-8') ?>">
                <td class="fw-bold text-nowrap">
                  <i class="bi <?= htmlspecialchars($def['icon'], ENT_QUOTES, 'UTF-8') ?> text-primary ms-2"></i>
                  <?= htmlspecialchars($def['label'], ENT_QUOTES, 'UTF-8') ?>
                </td>

                <?php foreach ($crudCols as $act) { ?>
                  <td class="text-center">
                    <?php if (isset($def['crud'][$act])) { ?>
                      <?php
                        $pk       = "{$modKey}.{$act}";
                        $checked  = in_array($pk, $rolePerms, true);
                        $isDanger = in_array($act, $dangerList, true);
                      ?>
                      <div class="form-check form-switch d-inline-flex justify-content-center m-0">
                        <input class="form-check-input perm-toggle <?= $isDanger ? 'perm-danger' : '' ?>"
                               type="checkbox"
                               role="switch"
                               name="perms[]"
                               value="<?= htmlspecialchars($pk, ENT_QUOTES, 'UTF-8') ?>"
                               data-action="<?= $act ?>"
                               <?= $checked ? 'checked' : '' ?>
                               <?= $isLocked ? 'disabled' : '' ?>>
                      </div>
                    <?php } else { ?>
                      <span class="text-muted opacity-25">—</span>
                    <?php } ?>
                  </td>
                <?php } ?>

                <td>
                  <?php if (empty($def['special'])) { ?>
                    <span class="text-muted small opacity-50">—</span>
                  <?php } else { ?>
                    <div class="d-flex flex-wrap gap-2">
                      <?php foreach ($def['special'] as $sAct => $sLabel) { ?>
                        <?php
                          $pk       = "{$modKey}.{$sAct}";
                          $checked  = in_array($pk, $rolePerms, true);
                          $isDanger = in_array($sAct, $dangerList, true);
                        ?>
                        <label class="form-switch special-perm-item small">
                          <input class="form-check-input perm-toggle <?= $isDanger ? 'perm-danger' : '' ?>"
                                 type="checkbox"
                                 role="switch"
                                 name="perms[]"
                                 value="<?= htmlspecialchars($pk, ENT_QUOTES, 'UTF-8') ?>"
                                 data-action="<?= $sAct ?>"
                                 <?= $checked ? 'checked' : '' ?>
                                 <?= $isLocked ? 'disabled' : '' ?>>
                          <span><?= htmlspecialchars($sLabel, ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                      <?php } ?>
                    </div>
                  <?php } ?>
                </td>

                <td class="text-center">
                  <?php if (!$isLocked) { ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-row-all text-nowrap" style="border-radius: 10px;">
                      كل شيء
                    </button>
                  <?php } else { ?>
                    <span class="text-muted small">—</span>
                  <?php } ?>
                </td>
              </tr>
            <?php } ?>
          </tbody>
        </table>
      </div>

      <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <div class="small text-muted fw-bold">
          الصلاحيات المفعّلة: <span class="text-primary fs-6" id="activePermsCount"><?= count($rolePerms) ?></span> من <span dir="ltr"><?= $totalKeys ?></span>
        </div>

        <?php if (!$isLocked) { ?>
          <button type="submit" class="btn btn-success px-4 fw-bold" style="border-radius: 12px;">
            <i class="bi bi-check2-circle ms-1"></i> حفظ مصفوفة الصلاحيات
          </button>
        <?php } ?>
      </div>
    </div>
  </form>

<?php } elseif ($activeTab === 'scope') { ?>
  <!-- ==================== التبويب 2: نطاق المواقع ==================== -->
  <form method="POST" action="index.php?page=roles/save_scope">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">

    <div class="cardx p-4">
      <h5 class="fw-bold mb-1">نطاق رؤية المواقع لدور: <span class="text-primary"><?= htmlspecialchars((string)($selectedRole->name_ar ?? $selectedSlug), ENT_QUOTES, 'UTF-8') ?></span></h5>
      <p class="text-muted small mb-4">يُطبّق هذا النطاق تلقائياً على قوائم الأصول، التذاكر، ونتائج البحث الشامل (Ctrl+K).</p>

      <?php $curMode = (string)($roleScope['mode'] ?? 'all'); ?>
      <div class="row g-3 mb-4">
        <div class="col-md-4">
          <label class="cardx p-3 h-100 d-block cursor-pointer border <?= $curMode === 'all' ? 'border-primary' : '' ?>">
            <div class="form-check">
              <input class="form-check-input scope-radio" type="radio" name="scope_mode" value="all"
                     <?= $curMode === 'all' ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
              <span class="fw-bold">كل المواقع في النظام</span>
            </div>
            <div class="small text-muted mt-1">يرى كافة المباني والمعامل والأقسام بلا قيود.</div>
          </label>
        </div>

        <div class="col-md-4">
          <label class="cardx p-3 h-100 d-block cursor-pointer border <?= $curMode === 'locations' ? 'border-primary' : '' ?>">
            <div class="form-check">
              <input class="form-check-input scope-radio" type="radio" name="scope_mode" value="locations"
                     <?= $curMode === 'locations' ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
              <span class="fw-bold">مواقع محددة (تشمل فروعها)</span>
            </div>
            <div class="small text-muted mt-1">عند اختيار مبنى أو كلية، تُشمل جميع معاملها وغرفها تلقائياً.</div>
          </label>
        </div>

        <div class="col-md-4">
          <label class="cardx p-3 h-100 d-block cursor-pointer border <?= $curMode === 'own' ? 'border-primary' : '' ?>">
            <div class="form-check">
              <input class="form-check-input scope-radio" type="radio" name="scope_mode" value="own"
                     <?= $curMode === 'own' ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
              <span class="fw-bold">أصوله وتذاكره الشخصية فقط</span>
            </div>
            <div class="small text-muted mt-1">لا يرى إلا الأجهزة المسجلة كعهدة باسمه والتذاكر الخاصة به.</div>
          </label>
        </div>
      </div>

      <div id="locationsTreeBox" class="border rounded-4 p-3 mb-4 <?= $curMode === 'locations' ? '' : 'd-none' ?>">
        <div class="fw-bold small mb-3"><i class="bi bi-diagram-3 text-primary ms-1"></i> حدد المواقع المصرح بها:</div>
        <div class="row g-2">
          <?php
            $savedLocs = array_map('intval', $roleScope['location_ids'] ?? []);
            foreach ($locations as $loc) {
              $lid = (int)$loc->id;
              $pid = (int)($loc->parent_id ?? 0);
              $chk = in_array($lid, $savedLocs, true);
          ?>
            <div class="col-md-4">
              <label class="form-check p-2 border rounded-3 d-flex align-items-center gap-2 m-0">
                <input class="form-check-input m-0" type="checkbox" name="location_ids[]" value="<?= $lid ?>"
                       <?= $chk ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
                <span class="small fw-semibold">
                  <?= $pid > 0 ? '<i class="bi bi-arrow-return-left text-muted ms-1"></i>' : '' ?>
                  <?= htmlspecialchars((string)($loc->name_ar ?? $loc->name ?? "موقع #{$lid}"), ENT_QUOTES, 'UTF-8') ?>
                </span>
              </label>
            </div>
          <?php } ?>
        </div>
      </div>

      <?php if (!$isLocked) { ?>
        <button type="submit" class="btn btn-primary px-4 fw-bold" style="border-radius: 12px;">
          <i class="bi bi-check2-circle ms-1"></i> حفظ نطاق المواقع
        </button>
      <?php } ?>
    </div>
  </form>

<?php } elseif ($activeTab === 'audit') { ?>
  <!-- ==================== التبويب 3: سجل التغييرات والتراجع ==================== -->
  <div class="cardx">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span class="fw-bold"><i class="bi bi-clock-history text-primary ms-1"></i> سجل تغييرات الصلاحيات والأدوار والتفويضات</span>
      <span class="text-muted small">العدد: <?= count($auditLogs) ?></span>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small">
        <thead>
          <tr>
            <th>التاريخ</th>
            <th>العنصر</th>
            <th>التفاصيل</th>
            <th>بواسطة</th>
            <th class="text-center">تراجع (Rollback)</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($auditLogs)) { ?>
            <tr><td colspan="5" class="text-center py-4 text-muted">لا توجد تغييرات مسجلة على الصلاحيات بعد.</td></tr>
          <?php } else { ?>
            <?php foreach ($auditLogs as $log) { ?>
              <?php
                $bData = !empty($log->before_data) ? json_decode((string)$log->before_data, true) : null;
                $canRollback = is_array($bData) && !empty($bData['_rollback_type']);
              ?>
              <tr>
                <td dir="ltr" class="text-muted text-nowrap"><?= htmlspecialchars((string)$log->created_at) ?></td>
                <td class="fw-bold"><?= htmlspecialchars((string)$log->item_name, ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$log->note, ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string)$log->user_name, ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-center">
                  <?php if ($canRollback) { ?>
                    <form method="POST" action="index.php?page=roles/rollback" class="d-inline"
                          onsubmit="return confirm('هل تريد التراجع واستعادة الصلاحيات السابقة لهذا التعديل؟');">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="log_id" value="<?= (int)$log->id ?>">
                      <button type="submit" class="btn btn-sm btn-outline-warning" style="border-radius: 10px;">
                        <i class="bi bi-arrow-counterclockwise ms-1"></i> تراجع
                      </button>
                    </form>
                  <?php } else { ?>
                    <span class="text-muted">—</span>
                  <?php } ?>
                </td>
              </tr>
            <?php } ?>
          <?php } ?>
        </tbody>
      </table>
    </div>
  </div>

<?php } else { ?>
  <!-- ==================== التبويب 4: المستخدمون، الاستثناءات المؤقتة، والمعاينة الحية ==================== -->
  <div class="row g-4">
    <!-- العمود الأيمن: اختيار الموظف وبطاقة المعاينة -->
    <div class="col-lg-4">
      <div class="cardx p-3 mb-3">
        <label class="form-label small fw-bold mb-2">
          <i class="bi bi-person-search text-primary ms-1"></i> اختر الموظف لإدارة تفويضاته أو معاينة حسابه:
        </label>
        <form method="GET" action="index.php">
          <input type="hidden" name="page" value="roles/index">
          <input type="hidden" name="tab" value="users">
          <select name="user_id" class="form-select" onchange="this.form.submit()" style="border-radius: 12px;">
            <?php foreach ($users as $u) { ?>
              <?php
                $uSlug = RolePermission::normalizeRoleSlug((string)($u->role ?? 'user'));
                $uRoleName = $roleNamesMap[$uSlug] ?? $uSlug;
                $isSel = ($selectedUser && (int)$selectedUser->id === (int)$u->id);
              ?>
              <option value="<?= (int)$u->id ?>" <?= $isSel ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)$u->name, ENT_QUOTES, 'UTF-8') ?> — (<?= htmlspecialchars((string)$uRoleName, ENT_QUOTES, 'UTF-8') ?>)
              </option>
            <?php } ?>
          </select>
        </form>
      </div>

      <?php if ($selectedUser) { ?>
        <?php
          $selUid      = (int)$selectedUser->id;
          $selRoleSlug = RolePermission::normalizeRoleSlug((string)($selectedUser->role ?? 'user'));
          $selRoleName = $roleNamesMap[$selRoleSlug] ?? $selRoleSlug;
          $isSelSelf   = ($selUid === (int)($_SESSION['user_id'] ?? 0));
          $isSelSuper  = ($selRoleSlug === 'superadmin');
          $canPreview  = (!$isSelSelf && !($isSelSuper && !isSuperAdmin()) && empty($_SESSION['impersonator']));
        ?>
        <div class="cardx p-4 mb-3">
          <div class="d-flex align-items-center gap-3 mb-3">
            <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center fw-bold fs-4"
                 style="width: 54px; height: 54px;">
              <?= mb_substr((string)$selectedUser->name, 0, 1) ?>
            </div>
            <div>
              <h6 class="fw-bold mb-1"><?= htmlspecialchars((string)$selectedUser->name, ENT_QUOTES, 'UTF-8') ?></h6>
              <div class="small text-muted" dir="ltr"><?= htmlspecialchars((string)$selectedUser->email, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="badge bg-primary-subtle text-primary border px-3 py-2">
              الدور الأساسي: <?= htmlspecialchars((string)$selRoleName, ENT_QUOTES, 'UTF-8') ?>
            </span>
            <a href="index.php?page=roles/index&role=<?= urlencode($selRoleSlug) ?>&tab=matrix"
               class="badge bg-light text-body border text-decoration-none px-3 py-2">
              تعديل الدور الأساسي <i class="bi bi-arrow-up-left"></i>
            </a>
          </div>

          <?php if ($canPreview) { ?>
            <form method="POST" action="index.php?page=roles/start_preview"
                  onsubmit="return confirm('ستتصفح النظام الآن بصلاحيات ونطاق رؤية (<?= htmlspecialchars((string)$selectedUser->name, ENT_QUOTES, 'UTF-8') ?>). يمكنك العودة لحسابك في أي لحظة من الشريط العلوي. متابعة؟');">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="user_id" value="<?= $selUid ?>">
              <button type="submit" class="btn btn-warning w-100 fw-bold py-2" style="border-radius: 12px;">
                <i class="bi bi-eye-fill ms-1"></i> معاينة النظام «كأنك هذا المستخدم»
              </button>
            </form>
            <div class="form-text small mt-2 text-center">
              تتيح لك التحقق الفوري من القوائم، نطاق المواقع، ونتائج البحث التي يراها هذا الموظف.
            </div>
          <?php } elseif ($isSelSelf) { ?>
            <div class="alert alert-light border small mb-0 text-center">هذا هو حسابك الحالي.</div>
          <?php } ?>
        </div>

        <!-- ملخص كافة التفويضات السارية في النظام -->
        <div class="cardx p-3">
          <h6 class="fw-bold small mb-2">
            <i class="bi bi-hourglass-split text-warning ms-1"></i> التفويضات السارية حالياً في النظام (<?= count($allOverrides) ?>)
          </h6>
          <?php if (empty($allOverrides)) { ?>
            <div class="text-muted small py-2">لا توجد استثناءات فردية نشطة حالياً.</div>
          <?php } else { ?>
            <div class="list-group list-group-flush small">
              <?php foreach ($allOverrides as $ao) { ?>
                <a href="index.php?page=roles/index&tab=users&user_id=<?= (int)$ao->user_id ?>"
                   class="list-group-item list-group-item-action px-0 py-2">
                  <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><?= htmlspecialchars((string)$ao->user_name, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge <?= $ao->effect === 'allow' ? 'bg-success' : 'bg-danger' ?>">
                      <?= $ao->effect === 'allow' ? 'منح' : 'سحب' ?>
                    </span>
                  </div>
                  <div class="text-muted">
                    <?= htmlspecialchars((string)($ao->perm_label ?: $ao->perm_key), ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($ao->expires_at)) { ?>
                      • ينتهي: <span dir="ltr"><?= htmlspecialchars((string)$ao->expires_at) ?></span>
                    <?php } ?>
                  </div>
                </a>
              <?php } ?>
            </div>
          <?php } ?>
        </div>
      <?php } ?>
    </div>

    <!-- العمود الأيسر: إضافة استثناء فردي + قائمة الاستثناءات + الصلاحيات الفعلية -->
    <div class="col-lg-8">
      <?php if ($selectedUser) { ?>
        <?php
          $selUid      = (int)$selectedUser->id;
          $selRoleSlug = RolePermission::normalizeRoleSlug((string)($selectedUser->role ?? 'user'));
          $isSelSelf   = ($selUid === (int)($_SESSION['user_id'] ?? 0));
          $isSelSuper  = ($selRoleSlug === 'superadmin');
          $overrides   = $userEff['overrides'] ?? [];
          $effective   = $userEff['effective'] ?? [];
        ?>

        <!-- 1) نموذج منح أو سحب صلاحية فردية -->
        <div class="cardx p-4 mb-4">
          <h6 class="fw-bold mb-1">
            <i class="bi bi-sliders text-primary ms-1"></i> منح أو سحب صلاحية فردية (تفويض مؤقت أو دائم)
          </h6>
          <p class="text-muted small mb-3">يُطبّق الاستثناء الفردي فوق صلاحيات الدور الأساسي للموظف، وينتهي تلقائياً عند حلول موعد الانتهاء.</p>

          <?php if ($isSelSuper) { ?>
            <div class="alert alert-info small mb-0">المشرف العام يمتلك جميع الصلاحيات تلقائياً ولا يحتاج لاستثناءات فردية.</div>
          <?php } elseif ($isSelSelf) { ?>
            <div class="alert alert-warning small mb-0">حماية أمنية: لا يمكنك إضافة استثناءات لحسابك الشخصي.</div>
          <?php } else { ?>
            <form method="POST" action="index.php?page=roles/save_override">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="user_id" value="<?= $selUid ?>">

              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label small fw-bold">الصلاحية المطلوبة *</label>
                  <select name="perm_key" class="form-select" required>
                    <?php foreach ($catalog as $mKey => $mDef) { ?>
                      <optgroup label="<?= htmlspecialchars($mDef['label'], ENT_QUOTES, 'UTF-8') ?>">
                        <?php foreach (array_merge($mDef['crud'], $mDef['special']) as $aKey => $aLbl) { ?>
                          <?php $fullPk = "{$mKey}.{$aKey}"; ?>
                          <option value="<?= htmlspecialchars($fullPk, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($mDef['label'] . ' — ' . $aLbl, ENT_QUOTES, 'UTF-8') ?> (<?= $fullPk ?>)
                          </option>
                        <?php } ?>
                      </optgroup>
                    <?php } ?>
                  </select>
                </div>

                <div class="col-md-6">
                  <label class="form-label small fw-bold">نوع الإجراء *</label>
                  <select name="effect" class="form-select">
                    <option value="allow">✅ منح صلاحية إضافية (Allow)</option>
                    <option value="deny">🚫 سحب وحظر صلاحية (Deny)</option>
                  </select>
                </div>

                <div class="col-md-6">
                  <label class="form-label small fw-bold">تاريخ ووقت انتهاء التفويض (اتركه فارغاً للدائم)</label>
                  <input type="datetime-local" name="expires_at" id="overrideExpiryInput" class="form-control" dir="ltr">
                  <div class="d-flex flex-wrap gap-1 mt-2">
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="24">24 ساعة</button>
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="72">3 أيام</button>
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="168">أسبوع</button>
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="0">دائم</button>
                  </div>
                </div>

                <div class="col-md-6">
                  <label class="form-label small fw-bold">سبب الاستثناء / التفويض</label>
                  <input type="text" name="reason" class="form-control" placeholder="مثال: تفويض مهام الجرد السنوي أثناء إجازة الزميل">
                </div>
              </div>

              <div class="mt-3 text-start">
                <button type="submit" class="btn btn-primary px-4 fw-bold" style="border-radius: 12px;">
                  <i class="bi bi-plus-circle ms-1"></i> حفظ الاستثناء الفردي
                </button>
              </div>
            </form>
          <?php } ?>
        </div>

        <!-- 2) جدول الاستثناءات الفردية المسجلة لهذا الموظف -->
        <div class="cardx mb-4">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-bold"><i class="bi bi-list-check text-primary ms-1"></i> الاستثناءات الفردية للموظف</span>
            <span class="text-muted small">العدد: <?= count($overrides) ?></span>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
              <thead>
                <tr>
                  <th>الصلاحية</th>
                  <th>النوع</th>
                  <th>تاريخ الانتهاء</th>
                  <th>السبب</th>
                  <th class="text-center">إلغاء</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($overrides)) { ?>
                  <tr><td colspan="5" class="text-center py-3 text-muted">لا توجد استثناءات فردية لهذا الموظف (يعمل بصلاحيات دوره الأساسي فقط).</td></tr>
                <?php } else { ?>
                  <?php foreach ($overrides as $ov) { ?>
                    <?php $expired = ((int)($ov->is_expired ?? 0) === 1); ?>
                    <tr class="<?= $expired ? 'opacity-50' : '' ?>">
                      <td>
                        <div class="fw-bold"><?= htmlspecialchars((string)($ov->perm_label ?: $ov->perm_key), ENT_QUOTES, 'UTF-8') ?></div>
                        <code class="small"><?= htmlspecialchars((string)$ov->perm_key, ENT_QUOTES, 'UTF-8') ?></code>
                      </td>
                      <td>
                        <?php if ($ov->effect === 'allow') { ?>
                          <span class="badge bg-success-subtle text-success border">منح استثنائي</span>
                        <?php } else { ?>
                          <span class="badge bg-danger-subtle text-danger border">سحب استثنائي</span>
                        <?php } ?>
                      </td>
                      <td dir="ltr">
                        <?php if (empty($ov->expires_at)) { ?>
                          <span class="badge bg-secondary-subtle text-body border">دائم</span>
                        <?php } elseif ($expired) { ?>
                          <span class="badge bg-warning text-dark">منتهي (<?= htmlspecialchars((string)$ov->expires_at) ?>)</span>
                        <?php } else { ?>
                          <span class="text-primary fw-bold"><?= htmlspecialchars((string)$ov->expires_at) ?></span>
                        <?php } ?>
                      </td>
                      <td><?= htmlspecialchars((string)($ov->reason ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="text-center">
                        <form method="POST" action="index.php?page=roles/revoke_override" class="d-inline"
                              onsubmit="return confirm('إلغاء هذا الاستثناء الفردي؟');">
                          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                          <input type="hidden" name="override_id" value="<?= (int)$ov->id ?>">
                          <input type="hidden" name="user_id" value="<?= $selUid ?>">
                          <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius: 8px;">
                            <i class="bi bi-x-lg"></i>
                          </button>
                        </form>
                      </td>
                    </tr>
                  <?php } ?>
                <?php } ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- 3) الصلاحيات الفعلية النهائية للموظف -->
        <div class="cardx">
          <div class="card-header">
            <span class="fw-bold"><i class="bi bi-shield-check text-success ms-1"></i> ملخص الصلاحيات الفعلية النهائية للموظف</span>
          </div>
          <div class="card-body">
            <div class="row g-3">
              <?php foreach ($catalog as $mKey => $mDef) { ?>
                <div class="col-md-6">
                  <div class="border rounded-3 p-3 h-100">
                    <div class="fw-bold small mb-2">
                      <i class="bi <?= htmlspecialchars($mDef['icon'], ENT_QUOTES, 'UTF-8') ?> text-primary ms-1"></i>
                      <?= htmlspecialchars($mDef['label'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                      <?php foreach (array_merge($mDef['crud'], $mDef['special']) as $aKey => $aLbl) { ?>
                        <?php
                          $fullPk = "{$mKey}.{$aKey}";
                          $info   = $effective[$fullPk] ?? ['allowed' => false, 'source' => 'none'];
                          $src    = $info['source'];
                          if ($src === 'override_allow') {
                              $badgeCls = 'bg-success text-white';
                              $prefix   = '+ ';
                          } elseif ($src === 'override_deny') {
                              $badgeCls = 'bg-danger text-white text-decoration-line-through';
                              $prefix   = '− ';
                          } elseif ($info['allowed']) {
                              $badgeCls = 'bg-primary-subtle text-primary border';
                              $prefix   = '';
                          } else {
                              $badgeCls = 'bg-light text-muted border opacity-50';
                              $prefix   = '';
                          }
                        ?>
                        <span class="badge <?= $badgeCls ?> small"><?= $prefix . htmlspecialchars($aLbl, ENT_QUOTES, 'UTF-8') ?></span>
                      <?php } ?>
                    </div>
                  </div>
                </div>
              <?php } ?>
            </div>
          </div>
        </div>
      <?php } ?>
    </div>
  </div>
<?php } ?>

<!-- نافذة إنشاء / نسخ دور جديد -->
<div class="modal fade" id="newRoleModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="index.php?page=roles/create_role" class="modal-content" style="border-radius: 18px;">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="modal-header">
        <h5 class="modal-title fw-bold">إنشاء دور جديد</h5>
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-bold">اسم الدور الجديد *</label>
          <input type="text" name="name_ar" class="form-control" required placeholder="مثال: مشرف معامل الحاسب">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-bold">نسخ الصلاحيات من دور جاهز (نقطة بداية)</label>
          <select name="clone_from" class="form-select">
            <option value="">-- دور فارغ (بدون صلاحيات) --</option>
            <?php foreach ($roles as $r) { ?>
              <option value="<?= htmlspecialchars((string)$r->slug, ENT_QUOTES, 'UTF-8') ?>">
                نسخ من: <?= htmlspecialchars((string)$r->name_ar, ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php } ?>
          </select>
        </div>
        <div class="mb-0">
          <label class="form-label small fw-bold">وصف مختصر للدور</label>
          <input type="text" name="description" class="form-control" placeholder="مهام ومسؤوليات هذا الدور...">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">إلغاء</button>
        <button type="submit" class="btn btn-primary px-4">إنشاء الدور</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const toggles   = Array.from(document.querySelectorAll('.perm-toggle'));
  const countEl   = document.getElementById('activePermsCount');
  const dangerBox = document.getElementById('dangerPermBanner');

  function refreshStats() {
    if (!countEl) return;
    const active = toggles.filter(t => t.checked).length;
    countEl.textContent = active;

    const hasDanger = toggles.some(t => t.checked && t.classList.contains('perm-danger'));
    if (dangerBox) {
      dangerBox.classList.toggle('d-none', !hasDanger);
    }
  }

  toggles.forEach(t => t.addEventListener('change', refreshStats));
  refreshStats();

  document.getElementById('btnSelectAll')?.addEventListener('click', () => {
    toggles.forEach(t => { if (!t.disabled) t.checked = true; });
    refreshStats();
  });

  document.getElementById('btnClearAll')?.addEventListener('click', () => {
    toggles.forEach(t => { if (!t.disabled) t.checked = false; });
    refreshStats();
  });

  document.getElementById('btnViewOnly')?.addEventListener('click', () => {
    toggles.forEach(t => {
      if (!t.disabled) t.checked = (t.dataset.action === 'view');
    });
    refreshStats();
  });

  document.querySelectorAll('.btn-row-all').forEach(btn => {
    btn.addEventListener('click', function () {
      const row = this.closest('tr');
      const rowToggles = Array.from(row.querySelectorAll('.perm-toggle'));
      const allChecked = rowToggles.every(t => t.checked);
      rowToggles.forEach(t => { if (!t.disabled) t.checked = !allChecked; });
      refreshStats();
    });
  });

  const treeBox = document.getElementById('locationsTreeBox');
  document.querySelectorAll('.scope-radio').forEach(radio => {
    radio.addEventListener('change', function () {
      if (treeBox) {
        treeBox.classList.toggle('d-none', this.value !== 'locations');
      }
    });
  });

  // أزرار المدة السريعة للتفويض المؤقت
  const expInput = document.getElementById('overrideExpiryInput');
  document.querySelectorAll('.quick-exp-btn').forEach(btn => {
    btn.addEventListener('click', function () {
      if (!expInput) return;
      const hrs = parseInt(this.dataset.hours || '0', 10);
      if (hrs <= 0) {
        expInput.value = '';
        return;
      }
      const dt = new Date(Date.now() + hrs * 3600 * 1000);
      const pad = n => String(n).padStart(2, '0');
      expInput.value = `${dt.getFullYear()}-${pad(dt.getMonth() + 1)}-${pad(dt.getDate())}T${pad(dt.getHours())}:${pad(dt.getMinutes())}`;
    });
  });
});
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>