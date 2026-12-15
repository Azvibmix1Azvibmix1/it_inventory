<?php
// app/views/users/index.php

require_once APPROOT . '/views/layouts/header.php';

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('userRoleUi')) {
  function userRoleUi(string $r): array {
    if ($r === 'super_admin') return ['danger', t('users_role_super_admin'), 'bi-shield-lock'];
    if ($r === 'manager')     return ['warn',   t('users_role_manager'), 'bi-person-badge'];
    return ['info', t('users_role_user'), 'bi-person'];
  }
}

// ===== Data & Permissions =====
$users = $data['users'] ?? ($users ?? []);
if (!is_array($users)) $users = [];

$sessionRole    = strtolower(trim((string)($_SESSION['user_role'] ?? 'user')));
$canManageUsers = in_array($sessionRole, ['super_admin', 'superadmin'], true);
$currentUserId  = (int)($_SESSION['user_id'] ?? 0);

// ===== Filters =====
$q            = trim((string)($_GET['q'] ?? ''));
$roleFilter   = trim((string)($_GET['role'] ?? ''));
$statusFilter = trim((string)($_GET['status'] ?? ''));

$toLower = function ($s) { return mb_strtolower((string)$s, 'UTF-8'); };
$pos     = function ($hay, $needle) { return mb_stripos((string)$hay, (string)$needle, 0, 'UTF-8'); };

$normRole = function ($r) {
  $r = strtolower(trim((string)$r));
  if ($r === 'superadmin' || $r === 'super_admin') return 'super_admin';
  if ($r === 'manager') return 'manager';
  return 'user';
};

$filtered = $users;
if ($q !== '' || $roleFilter !== '' || $statusFilter !== '') {
  $filtered = array_values(array_filter($users, function ($u) use ($q, $roleFilter, $statusFilter, $toLower, $pos, $normRole) {
    $uRole  = $normRole($u->role ?? 'user');
    $active = isset($u->is_active) ? (int)$u->is_active : 1;

    if ($roleFilter !== '' && $uRole !== $roleFilter) return false;
    if ($statusFilter !== '' && (string)$active !== (string)$statusFilter) return false;

    if ($q !== '') {
      $hay    = $toLower(($u->name ?? '') . ' ' . ($u->username ?? '') . ' ' . ($u->email ?? ''));
      $needle = $toLower($q);
      if ($pos($hay, $needle) === false) return false;
    }
    return true;
  }));
}

// ===== KPI Stats =====
$total        = count($users);
$superCount   = 0;
$managerCount = 0;
$userCount    = 0;
$activeCount  = 0;
$inactiveCount = 0;

foreach ($users as $u) {
  $r = $normRole($u->role ?? 'user');
  if ($r === 'super_admin') $superCount++;
  elseif ($r === 'manager') $managerCount++;
  else $userCount++;

  $a = isset($u->is_active) ? (int)$u->is_active : 1;
  if ($a === 1) $activeCount++; else $inactiveCount++;
}

$adminsCount = $superCount + $managerCount;
$urlRoot     = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-people text-primary ms-2"></i> <?= t('users_index_title') ?>
      </h1>
      <div class="page-sub"><?= t('users_index_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <?php if ($canManageUsers): ?>
        <a class="btn btn-primary btn-soft" href="<?= h($urlRoot . '/index.php?page=users/add') ?>">
          <i class="bi bi-person-plus ms-1"></i> <?= t('users_add_title') ?>
          <?php if (function_exists('isSuperAdmin') && isSuperAdmin()): ?>
  <?php
    $pendingCount = 0;
    try {
      if (class_exists('User')) {
        $pendingCount = (new User())->countPendingUsers();
      }
    } catch (Throwable $e) {}
    $reqUrl = defined('URLROOT') ? rtrim(URLROOT, '/') . '/index.php?page=users/requests' : 'index.php?page=users/requests';
  ?>
  <a href="<?= htmlspecialchars($reqUrl, ENT_QUOTES, 'UTF-8') ?>"
     class="btn btn-light border btn-soft d-inline-flex align-items-center gap-2">
    <i class="bi bi-person-check text-warning"></i>
    <span><?= t('users_requests_btn') ?></span>
    <?php if ($pendingCount > 0): ?>
      <span class="badgex warn"><?= (int)$pendingCount ?></span>
    <?php endif; ?>
  </a>
<?php endif; ?>
        </a>
      <?php else: ?>
        <span class="badgex muted">
          <i class="bi bi-eye"></i> <?= t('users_view_only') ?>
        </span>
      <?php endif; ?>
    </div>
  </div>

  <?php
    if (function_exists('flash')) {
      flash('user_message');
      flash('register_success');
      flash('access_denied');
    }
  ?>

  <!-- بطاقات المؤشرات (KPI) -->
  <div class="row g-3 mb-4">
    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-primary h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-primary mb-1"><?= t('users_kpi_total') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $total ?></div>
          </div>
          <div class="icon-circle bg-primary-soft">
            <i class="bi bi-people"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-success h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-success mb-1"><?= t('users_kpi_active') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $activeCount ?></div>
          </div>
          <div class="icon-circle bg-success-soft">
            <i class="bi bi-person-check"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-danger h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-danger mb-1"><?= t('users_kpi_disabled') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $inactiveCount ?></div>
          </div>
          <div class="icon-circle bg-danger-soft">
            <i class="bi bi-person-slash"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-warning h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-warning mb-1"><?= t('users_kpi_admins') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $adminsCount ?></div>
          </div>
          <div class="icon-circle bg-warning-soft">
            <i class="bi bi-shield-check"></i>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- بطاقة البحث والفلترة -->
  <div class="cardx mb-3 no-print">
    <div class="cardx-body">
      <div class="cardx-title">
        <i class="bi bi-funnel text-primary ms-1"></i> <?= t('users_filter_title') ?>
      </div>

      <form class="filters" method="GET" action="<?= h($urlRoot . '/index.php') ?>">
        <input type="hidden" name="page" value="users/index">

        <input type="text" name="q" class="form-control input-soft"
               value="<?= h($q) ?>" placeholder="<?= t('users_search_placeholder') ?>">

        <select name="role" class="form-select select-soft">
          <option value=""><?= t('users_filter_all_roles') ?></option>
          <option value="super_admin" <?= $roleFilter === 'super_admin' ? 'selected' : '' ?>><?= t('users_role_super_admin') ?></option>
          <option value="manager"     <?= $roleFilter === 'manager'     ? 'selected' : '' ?>><?= t('users_role_manager') ?></option>
          <option value="user"        <?= $roleFilter === 'user'        ? 'selected' : '' ?>><?= t('users_role_user') ?></option>
        </select>

        <select name="status" class="form-select select-soft">
          <option value=""><?= t('users_filter_all_statuses') ?></option>
          <option value="1" <?= $statusFilter === '1' ? 'selected' : '' ?>><?= t('users_status_active') ?></option>
          <option value="0" <?= $statusFilter === '0' ? 'selected' : '' ?>><?= t('users_status_disabled') ?></option>
        </select>

        <div class="d-flex gap-2" style="grid-column: 1 / -1; justify-content: flex-start;">
          <button class="btn btn-primary btn-soft" type="submit">
            <i class="bi bi-search ms-1"></i> <?= t('users_filter_apply') ?>
          </button>
          <a class="btn btn-light border btn-soft" href="<?= h($urlRoot . '/index.php?page=users/index') ?>">
            <i class="bi bi-x-circle ms-1"></i> <?= t('users_filter_reset') ?>
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- جدول المستخدمين -->
  <div class="cardx">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-table text-primary"></i>
        <span><?= t('users_list_title') ?></span>
        <span class="td-muted small fw-bold">(<?= count($filtered) ?>)</span>
      </div>

      <div class="d-flex flex-wrap gap-2">
        <span class="badgex danger"><?= t('users_count_super', ['count' => $superCount]) ?></span>
        <span class="badgex warn"><?= t('users_count_manager', ['count' => $managerCount]) ?></span>
        <span class="badgex info"><?= t('users_count_user', ['count' => $userCount]) ?></span>
      </div>
    </div>

    <div class="cardx-body p-0">
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0">
          <thead>
            <tr>
              <th><?= t('users_col_name') ?></th>
              <th><?= t('users_email') ?></th>
              <th><?= t('users_role_label_edit') ?></th>
              <th><?= t('users_col_registered_at') ?></th>
              <th><?= t('users_col_status') ?></th>
              <th class="text-center no-print"><?= t('users_col_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($filtered)): ?>
              <tr>
                <td colspan="6" class="text-center td-muted py-5">
                  <i class="bi bi-people fs-1 d-block mb-2 opacity-50"></i>
                  <?= t('users_empty_filtered') ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($filtered as $u): ?>
                <?php
                  $name      = (string)($u->name ?? ($u->username ?? '—'));
                  $email     = (string)($u->email ?? '—');
                  $r         = $normRole($u->role ?? 'user');
                  $createdAt = !empty($u->created_at) ? date('Y-m-d', strtotime((string)$u->created_at)) : '—';
                  $uid       = (int)($u->id ?? 0);
                  $active    = isset($u->is_active) ? (int)$u->is_active : 1;

                  [$roleCls, $roleTxt, $roleIcon] = userRoleUi($r);
                ?>
                <tr>
                  <td class="fw-bold text-nowrap">
                    <i class="bi bi-person-circle td-muted ms-1"></i>
                    <a href="<?= h($urlRoot . '/index.php?page=users/show&id=' . $uid) ?>"
                       title="<?= t('users_card_view') ?>"><?= h($name) ?></a>
                  </td>

                  <td class="td-muted text-nowrap" dir="ltr"><?= h($email) ?></td>

                  <td>
                    <span class="badgex <?= h($roleCls) ?>">
                      <i class="bi <?= h($roleIcon) ?>"></i> <?= h($roleTxt) ?>
                    </span>
                  </td>

                  <td class="td-muted text-nowrap small" dir="ltr"><?= h($createdAt) ?></td>

                  <td>
                    <?php if ($active === 1): ?>
                      <span class="badgex ok">
                        <i class="bi bi-check-circle"></i> <?= t('users_status_active') ?>
                      </span>
                    <?php else: ?>
                      <span class="badgex muted">
                        <i class="bi bi-slash-circle"></i> <?= t('users_status_disabled') ?>
                      </span>
                    <?php endif; ?>
                  </td>

                  <td class="text-center text-nowrap no-print">
                    <a class="icon-btn text-primary"
                       href="<?= h($urlRoot . '/index.php?page=users/show&id=' . $uid) ?>"
                       title="<?= t('users_card_view') ?>">
                      <i class="bi bi-eye"></i>
                    </a>
                    <?php if ($canManageUsers): ?>
                      <div class="d-inline-flex gap-1 align-items-center">
                        <a class="icon-btn text-primary"
                           href="<?= h($urlRoot . '/index.php?page=users/edit&id=' . $uid) ?>"
                           title="<?= t('users_edit_user_title') ?>">
                          <i class="bi bi-pencil"></i>
                        </a>

                        <?php if ($currentUserId !== $uid): ?>
                          <form method="POST" action="<?= h($urlRoot . '/index.php?page=users/delete') ?>" class="d-inline">
                            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                            <input type="hidden" name="id" value="<?= $uid ?>">
                            <button type="submit"
                                    class="icon-btn <?= $active === 1 ? 'text-danger' : 'text-success' ?>"
                                    title="<?= $active === 1 ? t('users_disable_user_title') : t('users_enable_user_title') ?>"
                                    onclick="return confirm(<?= json_encode($active === 1 ? t('users_disable_confirm') : t('users_enable_confirm'), JSON_UNESCAPED_UNICODE) ?>);">
                              <i class="bi <?= $active === 1 ? 'bi-slash-circle' : 'bi-check-circle' ?>"></i>
                            </button>
                          </form>
                        <?php else: ?>
                          <button type="button" class="icon-btn opacity-50" disabled title="<?= t('users_cannot_disable_self') ?>">
                            <i class="bi bi-slash-circle"></i>
                          </button>
                        <?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>