<?php
// app/views/users/add.php

$sessionRole    = strtolower(trim((string)($_SESSION['user_role'] ?? 'user')));
$canManageUsers = in_array($sessionRole, ['super_admin', 'superadmin'], true);

if (!$canManageUsers) {
  if (function_exists('flash')) {
    flash('access_denied', t('users_add_no_permission'), 'alert alert-danger');
  }
  if (function_exists('redirect')) {
    redirect(url('users/index'));
  } else {
    redirect(url('users/index'));
  }
  exit;
}

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$data    = $data ?? [];
$urlRoot = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
$roleVal = strtolower(trim((string)($data['role'] ?? 'user')));
if ($roleVal === 'superadmin') $roleVal = 'super_admin';
?>

<div class="page-shell" style="max-width: 920px;">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-person-plus text-primary ms-2"></i> <?= t('users_add_title') ?>
      </h1>
      <div class="page-sub"><?= t('users_add_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h(url('users/index')) ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('users_back_to_list') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('access_denied'); flash('user_message'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="card-header d-flex align-items-center gap-2">
      <i class="bi bi-person-vcard text-primary"></i>
      <span><?= t('users_account_data') ?></span>
    </div>

    <div class="cardx-body">
      <form action="<?= h(url('users/add')) ?>" method="POST" autocomplete="off" novalidate>
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3">

          <!-- اسم المستخدم -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('users_username_label') ?> <span class="text-danger">*</span></label>
            <input type="text"
                   name="username"
                   class="form-control input-soft ltr-input <?= !empty($data['username_err']) ? 'is-invalid' : '' ?>"
                   value="<?= h($data['username'] ?? '') ?>"
                   placeholder="<?= t('users_username_placeholder') ?>">
            <?php if (!empty($data['username_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['username_err']) ?></div>
            <?php else: ?>
              <div class="help"><?= t('users_username_auto_help') ?></div>
            <?php endif; ?>
          </div>

          <!-- الاسم الكامل -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('users_full_name') ?> <span class="text-danger">*</span></label>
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
            <label class="form-label fw-bold"><?= t('users_email') ?> <span class="text-danger">*</span></label>
            <input type="email"
                   name="email"
                   class="form-control input-soft ltr-input <?= !empty($data['email_err']) ? 'is-invalid' : '' ?>"
                   value="<?= h($data['email'] ?? '') ?>"
                   placeholder="name@uj.edu.sa"
                   required>
            <?php if (!empty($data['email_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['email_err']) ?></div>
            <?php endif; ?>
          </div>

          <!-- كلمة المرور -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('users_password') ?> <span class="text-danger">*</span></label>
            <div class="d-flex gap-2 align-items-center">
              <input type="password"
                     name="password"
                     class="form-control input-soft ltr-input <?= !empty($data['password_err']) ? 'is-invalid' : '' ?>"
                     value=""
                     placeholder="********"
                     required>
              <button class="btn btn-light border btn-soft px-3" type="button" onclick="togglePass(this)" title="<?= t('users_toggle_password') ?>">
                <i class="bi bi-eye"></i>
              </button>
            </div>
            <?php if (!empty($data['password_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['password_err']) ?></div>
            <?php else: ?>
              <div class="help"><?= t('users_password_min_help') ?></div>
            <?php endif; ?>
          </div>

          <!-- الدور -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('users_role_label_add') ?> <span class="text-danger">*</span></label>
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
<?php
if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
    require_once APPROOT . '/models/RolePermission.php';
}
$rolesList = $data['roles_list'] ?? (class_exists('RolePermission') ? (new RolePermission())->getRoles() : []);
$selectedRole = (string)($data['role'] ?? 'user');
if ($selectedRole === 'superadmin') {
    $selectedRole = 'super_admin';
}
?>
<div class="mb-3">
  <label for="role" class="form-label fw-semibold"><?= t('users_role_permissions_label') ?> <span class="text-danger">*</span></label>
  <select name="role" id="role" class="form-select <?= !empty($data['role_err']) ? 'is-invalid' : '' ?>" required>
    <?php foreach ($rolesList as $rObj): ?>
      <?php
        $optSlug = ($rObj->slug === 'superadmin') ? 'super_admin' : (string)$rObj->slug;
        if ($optSlug === 'super_admin' && (!function_exists('isSuperAdmin') || !isSuperAdmin())) {
            continue;
        }
        $isSel = ($selectedRole === $optSlug || ($selectedRole === 'super_admin' && $rObj->slug === 'superadmin'));
      ?>
      <option value="<?= htmlspecialchars($optSlug, ENT_QUOTES, 'UTF-8') ?>" <?= $isSel ? 'selected' : '' ?>>
        <?= htmlspecialchars(roleDisplayName($rObj), ENT_QUOTES, 'UTF-8') ?>
        <?php if (!empty($rObj->description)): ?>
          — <?= htmlspecialchars((string)$rObj->description, ENT_QUOTES, 'UTF-8') ?>
        <?php endif; ?>
      </option>
    <?php endforeach; ?>
  </select>
  <?php if (!empty($data['role_err'])): ?>
    <div class="invalid-feedback"><?= htmlspecialchars($data['role_err'], ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>
</div>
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
        <?= htmlspecialchars(roleDisplayName($rObj), ENT_QUOTES, 'UTF-8') ?>
      </option>
    <?php endforeach; ?>
  <?php else: ?>
    <option value="user" <?= $currentRoleVal === 'user' ? 'selected' : '' ?>><?= t('users_role_user_fallback') ?></option>
    <option value="labs_manager" <?= $currentRoleVal === 'labs_manager' ? 'selected' : '' ?>><?= t('users_role_labs_manager') ?></option>
    <option value="classrooms_manager" <?= $currentRoleVal === 'classrooms_manager' ? 'selected' : '' ?>><?= t('users_role_classrooms_manager') ?></option>
    <option value="warehouses_offices_manager" <?= $currentRoleVal === 'warehouses_offices_manager' ? 'selected' : '' ?>><?= t('users_role_warehouses_offices_manager') ?></option>
    <option value="lecturer" <?= $currentRoleVal === 'lecturer' ? 'selected' : '' ?>><?= t('users_role_lecturer') ?></option>
    <option value="technician" <?= $currentRoleVal === 'technician' ? 'selected' : '' ?>><?= t('users_role_technician') ?></option>
    <option value="storekeeper" <?= $currentRoleVal === 'storekeeper' ? 'selected' : '' ?>><?= t('users_role_storekeeper') ?></option>
    <option value="stock_auditor" <?= $currentRoleVal === 'stock_auditor' ? 'selected' : '' ?>><?= t('users_role_stock_auditor') ?></option>
    <option value="auditor" <?= $currentRoleVal === 'auditor' ? 'selected' : '' ?>><?= t('users_role_auditor') ?></option>
    <option value="manager" <?= $currentRoleVal === 'manager' ? 'selected' : '' ?>><?= t('users_role_manager_it') ?></option>
    <?php if (function_exists('isSuperAdmin') && isSuperAdmin()): ?>
      <option value="super_admin" <?= $currentRoleVal === 'super_admin' ? 'selected' : '' ?>><?= t('users_role_super_general') ?></option>
    <?php endif; ?>
  <?php endif; ?>
</select>
            <div class="help"><?= t('users_role_help') ?></div>
          </div>

          <!-- المدير المباشر -->
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('users_col_manager') ?></label>
            <select name="manager_id" class="form-select select-soft <?= !empty($data['manager_err']) ? 'is-invalid' : '' ?>">
              <option value=""><?= t('users_manager_none') ?></option>
              <?php foreach ((array)($data['manager_options'] ?? []) as $mgr): ?>
                <option value="<?= (int)$mgr->id ?>" <?= (int)($data['manager_id'] ?? 0) === (int)$mgr->id ? 'selected' : '' ?>>
                  <?= h((string)($mgr->name ?? $mgr->username ?? '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (!empty($data['manager_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['manager_err']) ?></div>
            <?php else: ?>
              <div class="help"><?= t('users_manager_help') ?></div>
            <?php endif; ?>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-check2-circle ms-1"></i> <?= t('users_save_data') ?>
          </button>
          <a href="<?= h(url('users/index')) ?>" class="btn btn-light border btn-soft">
            <?= t('users_cancel') ?>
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