<?php
// app/views/users/edit.php

$sessionRole    = strtolower(trim((string)($_SESSION['user_role'] ?? 'user')));
$canManageUsers = in_array($sessionRole, ['super_admin', 'superadmin'], true);

if (!$canManageUsers) {
  if (function_exists('flash')) {
    flash('access_denied', 'ليس لديك صلاحية لتعديل المستخدمين', 'alert alert-danger');
  }
  if (function_exists('redirect')) {
    redirect('index.php?page=users/index');
  } else {
    header('Location: index.php?page=users/index');
  }
  exit;
}

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$data          = $data ?? [];
$urlRoot       = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
$currentUserId = (int)($_SESSION['user_id'] ?? 0);
$targetId      = (int)($data['id'] ?? 0);
$isSelf        = ($currentUserId > 0 && $targetId > 0 && $currentUserId === $targetId);

$roleVal = strtolower(trim((string)($data['role'] ?? 'user')));
if ($roleVal === 'superadmin') $roleVal = 'super_admin';
?>

<div class="page-shell" style="max-width: 920px;">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-person-gear text-primary ms-2"></i> تعديل بيانات المستخدم
        <?php if ($targetId > 0): ?>
          <span class="td-muted fs-5 fw-bold" dir="ltr">#<?= $targetId ?></span>
        <?php endif; ?>
      </h1>
      <div class="page-sub">حدّث بيانات الموظف والصلاحية. اترك كلمة المرور فارغة إذا لا ترغب في تغييرها.</div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h($urlRoot . '/index.php?page=users/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> رجوع للقائمة
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('access_denied'); flash('user_message'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-person-vcard text-primary"></i>
        <span>بيانات الحساب</span>
      </div>
      <?php if ($isSelf): ?>
        <span class="badgex warn">
          <i class="bi bi-info-circle"></i> حسابك الحالي
        </span>
      <?php endif; ?>
    </div>

    <div class="cardx-body">
      <form action="<?= h($urlRoot . '/index.php?page=users/edit&id=' . $targetId) ?>" method="POST" autocomplete="off" novalidate>
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" value="<?= $targetId ?>">

        <div class="row g-3">

          <!-- اسم المستخدم -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">اسم المستخدم (Username) <span class="text-danger">*</span></label>
            <input type="text"
                   name="username"
                   class="form-control input-soft ltr-input <?= !empty($data['username_err']) ? 'is-invalid' : '' ?>"
                   value="<?= h($data['username'] ?? '') ?>"
                   required>
            <?php if (!empty($data['username_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['username_err']) ?></div>
            <?php endif; ?>
          </div>

          <!-- الاسم الكامل -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">الاسم الكامل <span class="text-danger">*</span></label>
            <input type="text"
                   name="name"
                   class="form-control input-soft <?= !empty($data['name_err']) ? 'is-invalid' : '' ?>"
                   value="<?= h($data['name'] ?? '') ?>"
                   required>
            <?php if (!empty($data['name_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['name_err']) ?></div>
            <?php endif; ?>
          </div>

          <!-- البريد الإلكتروني -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">البريد الإلكتروني <span class="text-danger">*</span></label>
            <input type="email"
                   name="email"
                   class="form-control input-soft ltr-input <?= !empty($data['email_err']) ? 'is-invalid' : '' ?>"
                   value="<?= h($data['email'] ?? '') ?>"
                   required>
            <?php if (!empty($data['email_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['email_err']) ?></div>
            <?php else: ?>
              <div class="help">تأكد أن البريد الإلكتروني صحيح وغير مكرر.</div>
            <?php endif; ?>
          </div>

          <!-- كلمة المرور الجديدة -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">كلمة المرور الجديدة</label>
            <div class="d-flex gap-2 align-items-center">
              <input type="password"
                     name="password"
                     class="form-control input-soft ltr-input <?= !empty($data['password_err']) ? 'is-invalid' : '' ?>"
                     value=""
                     placeholder="********">
              <button class="btn btn-light border btn-soft px-3" type="button" onclick="togglePass(this)" title="إظهار / إخفاء كلمة المرور">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <?php if (!empty($data['password_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['password_err']) ?></div>
            <?php else: ?>
              <div class="help">اختياري — إذا تركتها فارغة لن تتغير كلمة المرور الحالية.</div>
            <?php endif; ?>
          </div>

          <!-- الدور -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold">الدور (الصلاحية) <span class="text-danger">*</span></label>
            <?php
              $rolesList = $data['roles_list'] ?? (class_exists('RolePermission') ? (new RolePermission())->getRoles() : []);
              $curRoleNorm = class_exists('RolePermission')
                  ? RolePermission::normalizeRoleSlug($roleVal ?? 'user')
                  : ($roleVal ?? 'user');
              $canAssignSuper = function_exists('isSuperAdmin') && isSuperAdmin();
            ?>
            <?php
if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
    require_once APPROOT . '/models/RolePermission.php';
}
$dynamicRoles = $data['roles_list'] ?? (class_exists('RolePermission') ? (new RolePermission())->getRoles() : []);
$currentRoleVal = (string)($data['role'] ?? 'user');
if ($currentRoleVal === 'superadmin') {
    $currentRoleVal = 'super_admin';
}
?>
<select name="role" id="role" class="form-select" required>
  <?php if (!empty($dynamicRoles)): ?>
    <?php foreach ($dynamicRoles as $rObj): ?>
      <?php
        $optSlug = ($rObj->slug === 'superadmin') ? 'super_admin' : (string)$rObj->slug;
        if ($optSlug === 'super_admin' && (!function_exists('isSuperAdmin') || !isSuperAdmin())) {
            continue;
        }
        $isSelected = ($currentRoleVal === $optSlug || ($currentRoleVal === 'super_admin' && $rObj->slug === 'superadmin'));
      ?>
      <option value="<?= htmlspecialchars($optSlug, ENT_QUOTES, 'UTF-8') ?>" <?= $isSelected ? 'selected' : '' ?>>
        <?= htmlspecialchars((string)$rObj->name_ar, ENT_QUOTES, 'UTF-8') ?>
      </option>
    <?php endforeach; ?>
  <?php else: ?>
    <option value="user" <?= $currentRoleVal === 'user' ? 'selected' : '' ?>>موظف مستفيد</option>
    <option value="technician" <?= $currentRoleVal === 'technician' ? 'selected' : '' ?>>فني دعم</option>
    <option value="storekeeper" <?= $currentRoleVal === 'storekeeper' ? 'selected' : '' ?>>أمين مخزن</option>
    <option value="stock_auditor" <?= $currentRoleVal === 'stock_auditor' ? 'selected' : '' ?>>مسؤول جرد</option>
    <option value="auditor" <?= $currentRoleVal === 'auditor' ? 'selected' : '' ?>>مدقق</option>
    <option value="manager" <?= $currentRoleVal === 'manager' ? 'selected' : '' ?>>مدير تقنية</option>
    <?php if (function_exists('isSuperAdmin') && isSuperAdmin()): ?>
      <option value="super_admin" <?= $currentRoleVal === 'super_admin' ? 'selected' : '' ?>>مشرف عام</option>
    <?php endif; ?>
  <?php endif; ?>
</select>
              <?php if (!empty($rolesList)): ?>
                <?php foreach ($rolesList as $r): ?>
                  <?php
                    $rSlug = (string)$r->slug;
                    if ($rSlug === 'superadmin' && !$canAssignSuper && $curRoleNorm !== 'superadmin') {
                        continue;
                    }
                  ?>
                  <option value="<?= htmlspecialchars($rSlug, ENT_QUOTES, 'UTF-8') ?>" <?= $curRoleNorm === $rSlug ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string)$r->name_ar, ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($rSlug, ENT_QUOTES, 'UTF-8') ?>)
                  </option>
                <?php endforeach; ?>
              <?php else: ?>
                <option value="user"        <?= ($roleVal ?? '') === 'user'        ? 'selected' : '' ?>>موظف (User)</option>
                <option value="manager"     <?= ($roleVal ?? '') === 'manager'     ? 'selected' : '' ?>>مدير (Manager)</option>
                <?php if ($canAssignSuper || $curRoleNorm === 'superadmin'): ?>
                  <option value="super_admin" <?= $curRoleNorm === 'superadmin' ? 'selected' : '' ?>>سوبر أدمن (Super Admin)</option>
                <?php endif; ?>
              <?php endif; ?>
            </select>
            <?php if (!empty($isSelf)): ?>
              <input type="hidden" name="role" value="<?= htmlspecialchars((string)($roleVal ?? 'user'), ENT_QUOTES, 'UTF-8') ?>">
            <?php endif; ?>
          </div>

            <?php if ($isSelf): ?>
              <div class="help text-warning">
                <i class="bi bi-exclamation-triangle ms-1"></i> لا يمكنك تغيير دور حسابك الحالي من هذه الصفحة.
              </div>
              <input type="hidden" name="role" value="<?= h($roleVal) ?>">
            <?php endif; ?>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-check2-circle ms-1"></i> تحديث البيانات
          </button>
          <a href="<?= h($urlRoot . '/index.php?page=users/index') ?>" class="btn btn-light border btn-soft">
            إلغاء
          </a>
        </div>

      </form>
    </div>
  </div>

</div>

<script>
function togglePass(btn) {
  const input = btn.parentElement.querySelector('input[type="password"], input[type="text"]');
  if (!input) return;
  if (input.type === 'password') {
    input.type = 'text';
    btn.innerHTML = '<i class="bi bi-eye-slash"></i>';
  } else {
    input.type = 'password';
    btn.innerHTML = '<i class="bi bi-eye"></i>';
  }
}
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>