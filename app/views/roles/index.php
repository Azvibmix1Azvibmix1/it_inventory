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
    background: rgba(148, 163, 184, 0.1);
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

$isSuperRole  = ($selectedSlug === 'superadmin');
$isSelfRole   = (!isSuperAdmin() && $selectedSlug === normalizedUserRole());
$isLocked     = ($isSuperRole || $isSelfRole);
$totalKeys    = count(RolePermission::allPermissionKeys());
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-shield-lock text-primary ms-2"></i>إدارة الصلاحيات والأدوار
    </h3>
    <p class="text-muted small mb-0">التحكم الدقيق في صلاحيات الوحدات، نطاق المواقع الشجري، وسجل التغييرات مع إمكانية التراجع.</p>
  </div>

  <button type="button" class="btn btn-primary px-4" style="border-radius: 12px;" data-bs-toggle="modal" data-bs-target="#newRoleModal">
    <i class="bi bi-plus-lg ms-1"></i> إنشاء / نسخ دور جديد
  </button>
</div>

<?php if (function_exists('flash')) { flash('roles_msg'); } ?>

<!-- شريط اختيار الدور -->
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
      <i class="bi bi-people ms-1"></i> 4. المستخدمون والصلاحيات الفعلية
    </a>
  </li>
</ul>

<?php if ($activeTab === 'matrix') { ?>
  <!-- ==================== التبويب 1: مصفوفة الصلاحيات ==================== -->
  <form method="POST" action="index.php?page=roles/save_matrix" id="matrixForm">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">

    <div class="cardx">
      <!-- شريط عنوان المصفوفة والأزرار السريعة -->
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

      <!-- تنبيه الصلاحيات الخطرة -->
      <div class="alert alert-danger m-3 mb-0 small d-none" id="dangerPermBanner">
        <i class="bi bi-exclamation-triangle-fill ms-1"></i>
        <strong>تنبيه أمني:</strong> هذا الدور يمتلك صلاحيات حساسة (حذف سجلات، تعديل الإعدادات، أو اعتماد الاستيراد الجماعي). تأكد من منحها للمصرح لهم فقط.
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 roles-matrix-table">
          <thead>
            <tr>
              <th style="min-width: 190px;">الوحدة</th>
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
                <td class="fw-bold">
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
                    <div class="d-flex flex-wrap gap-3">
                      <?php foreach ($def['special'] as $sAct => $sLabel) { ?>
                        <?php
                          $pk       = "{$modKey}.{$sAct}";
                          $checked  = in_array($pk, $rolePerms, true);
                          $isDanger = in_array($sAct, $dangerList, true);
                        ?>
                        <label class="form-switch special-perm-item small">>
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
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-row-all" style="border-radius: 10px;">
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

      <!-- تذييل العداد المباشر وزر الحفظ -->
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

      <!-- شجرة المواقع -->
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
      <span class="fw-bold"><i class="bi bi-clock-history text-primary ms-1"></i> سجل تغييرات الصلاحيات والأدوار</span>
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
  <!-- ==================== التبويب 4: المستخدمون والصلاحيات الفعلية ==================== -->
  <div class="cardx">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span class="fw-bold"><i class="bi bi-people text-primary ms-1"></i> توزيع المستخدمين على الأدوار</span>
      <a href="index.php?page=users/index" class="btn btn-sm btn-outline-primary" style="border-radius: 10px;">إدارة حسابات الموظفين</a>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small">
        <thead>
          <tr>
            <th>الموظف</th>
            <th>البريد الإلكتروني</th>
            <th>الدور الحالي</th>
            <th class="text-center">فحص صلاحيات الدور</th>
          </tr>
        </thead>
        <tbody>
          <?php
            $roleNames = [];
            foreach ($roles as $r) { $roleNames[$r->slug] = $r->name_ar; }
            foreach ($users as $u) {
              $uSlug = RolePermission::normalizeRoleSlug((string)($u->role ?? 'user'));
          ?>
            <tr>
              <td class="fw-bold"><?= htmlspecialchars((string)$u->name, ENT_QUOTES, 'UTF-8') ?></td>
              <td dir="ltr" class="text-muted"><?= htmlspecialchars((string)$u->email, ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <span class="badge bg-primary-subtle text-primary border">
                  <?= htmlspecialchars((string)($roleNames[$uSlug] ?? $uSlug), ENT_QUOTES, 'UTF-8') ?>
                </span>
              </td>
              <td class="text-center">
                <a href="index.php?page=roles/index&role=<?= urlencode($uSlug) ?>&tab=matrix"
                   class="btn btn-sm btn-light border" style="border-radius: 10px;">
                  عرض مصفوفة الدور
                </a>
              </td>
            </tr>
          <?php } ?>
        </tbody>
      </table>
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

  // أزرار التحكم السريع العليا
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

  // زر "كل شيء" لكل صف وحدة
  document.querySelectorAll('.btn-row-all').forEach(btn => {
    btn.addEventListener('click', function () {
      const row = this.closest('tr');
      const rowToggles = Array.from(row.querySelectorAll('.perm-toggle'));
      const allChecked = rowToggles.every(t => t.checked);
      rowToggles.forEach(t => { if (!t.disabled) t.checked = !allChecked; });
      refreshStats();
    });
  });

  // إظهار/إخفاء شجرة المواقع في تبويب نطاق المواقع
  const treeBox = document.getElementById('locationsTreeBox');
  document.querySelectorAll('.scope-radio').forEach(radio => {
    radio.addEventListener('change', function () {
      if (treeBox) {
        treeBox.classList.toggle('d-none', this.value !== 'locations');
      }
    });
  });
});
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>