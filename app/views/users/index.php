<?php
// app/views/users/index.php

require_once APPROOT . '/views/layouts/header.php';

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

// توحيد اسم الدور: super_admin/superadmin صيغة واحدة، وبقية الأدوار كما هي
// (فني، أمين مخزن، أدوار مخصصة...) بدل طيّها كلها تحت «موظف».
$normRole = function ($r) {
  $r = strtolower(trim((string)$r));
  if ($r === 'superadmin' || $r === 'super_admin') return 'superadmin';
  return $r !== '' ? $r : 'user';
};

// تسمية الدور بلغة الواجهة
$roleLabels = [
  'superadmin'    => t('users_role_super_general'),
  'manager'       => t('users_role_manager_it'),
  'labs_manager'       => t('users_role_labs_manager'),
  'classrooms_manager' => t('users_role_classrooms_manager'),
  'warehouses_offices_manager' => t('users_role_warehouses_offices_manager'),
  'lecturer'       => t('users_role_lecturer'),
  'technician'    => t('users_role_technician'),
  'storekeeper'   => t('users_role_storekeeper'),
  'stock_auditor' => t('users_role_stock_auditor'),
  'auditor'       => t('users_role_auditor'),
  'user'          => t('users_role_user_fallback'),
];
$rolesList = $data['roles_list'] ?? [];
if (is_array($rolesList)) {
  foreach ($rolesList as $rObj) {
    $slug = $normRole($rObj->slug ?? '');
    if ($slug !== '' && !isset($roleLabels[$slug])) {
      $roleLabels[$slug] = roleDisplayName($rObj);
    }
  }
}
$roleUi = function (string $r) use ($roleLabels): array {
  $label = $roleLabels[$r] ?? roleDisplayName($r);
  if ($r === 'superadmin') return ['danger', $label, 'bi-shield-lock'];
  if ($r === 'manager')    return ['warn',   $label, 'bi-person-badge'];
  if ($r === 'user')       return ['info',   $label, 'bi-person'];
  return ['open', $label, 'bi-person-gear'];
};

// حالة الحساب الواضحة: نشط / معطل / بانتظار الموافقة / مقفل
$userStatus = function ($u): string {
  $active = isset($u->is_active) ? (int)$u->is_active : 1;
  if ($active === 2) return 'pending';
  if ($active !== 1) return 'disabled';
  if (!empty($u->locked_until) && strtotime((string)$u->locked_until) > time()) return 'locked';
  return 'active';
};
$statusUi = [
  'active'   => ['ok',      'bi-check-circle',   t('users_status_active')],
  'disabled' => ['muted',   'bi-slash-circle',   t('users_status_disabled')],
  'pending'  => ['pending', 'bi-hourglass-split', t('users_card_status_pending')],
  'locked'   => ['danger',  'bi-lock',            t('users_card_status_locked')],
];

// ===== Data & Permissions =====
$users = $data['users'] ?? ($users ?? []);
if (!is_array($users)) $users = [];

$sessionRole    = $normRole($_SESSION['user_role'] ?? 'user');
$actorIsSuper   = !empty($data['actor_is_super']) || $sessionRole === 'superadmin';
$canCreateUsers = !empty($data['can_create_users']);
$canEditUsers   = !empty($data['can_edit_users']);
$canDeleteUsers = !empty($data['can_delete_users']);
$canRequests    = function_exists('can') ? can('users.requests') : $actorIsSuper;
$currentUserId  = (int)($_SESSION['user_id'] ?? 0);

// ===== Filters =====
// ظاهرة: بحث + دور + حالة + مدير مباشر (لا يوجد مقر/قسم ببيانات المستخدم)
// متقدمة مطوية: تاريخ التسجيل + عهد + تذاكر مفتوحة + ترتيب
$q            = trim((string)($_GET['q'] ?? ''));
$roleFilter   = $normRole($_GET['role'] ?? '');
if (trim((string)($_GET['role'] ?? '')) === '') $roleFilter = '';
$statusFilter = trim((string)($_GET['status'] ?? ''));
if ($statusFilter === '1') $statusFilter = 'active';
if ($statusFilter === '0') $statusFilter = 'disabled';
if (!in_array($statusFilter, ['active', 'disabled', 'pending', 'locked'], true)) $statusFilter = '';
$managerFilter = trim((string)($_GET['manager'] ?? ''));
$fromFilter    = trim((string)($_GET['from'] ?? ''));
$toFilter      = trim((string)($_GET['to'] ?? ''));
$custodyFilter = trim((string)($_GET['custody'] ?? ''));
if (!in_array($custodyFilter, ['has', 'none'], true)) $custodyFilter = '';
$ticketsFilter = trim((string)($_GET['tickets'] ?? ''));
if (!in_array($ticketsFilter, ['has', 'none'], true)) $ticketsFilter = '';
$sortFilter = trim((string)($_GET['sort'] ?? 'created'));
if (!in_array($sortFilter, ['created', 'name', 'role'], true)) $sortFilter = 'created';

$advancedActive = 0;
foreach ([$fromFilter, $toFilter, $custodyFilter, $ticketsFilter] as $advVal) {
  if ($advVal !== '') $advancedActive++;
}
if ($sortFilter !== 'created') $advancedActive++;

$toLower = function ($s) { return mb_strtolower((string)$s, 'UTF-8'); };

$filtered = array_values(array_filter($users, function ($u) use (
  $q, $roleFilter, $statusFilter, $managerFilter, $fromFilter, $toFilter,
  $custodyFilter, $ticketsFilter, $normRole, $userStatus, $toLower
) {
  if ($roleFilter !== '' && $normRole($u->role ?? 'user') !== $roleFilter) return false;
  if ($statusFilter !== '' && $userStatus($u) !== $statusFilter) return false;

  if ($managerFilter === 'none') {
    if (!empty($u->manager_id)) return false;
  } elseif ($managerFilter !== '') {
    if ((int)($u->manager_id ?? 0) !== (int)$managerFilter) return false;
  }

  $createdDay = !empty($u->created_at) ? date('Y-m-d', strtotime((string)$u->created_at)) : '';
  if ($fromFilter !== '' && ($createdDay === '' || $createdDay < $fromFilter)) return false;
  if ($toFilter !== '' && ($createdDay === '' || $createdDay > $toFilter)) return false;

  $custody = (int)($u->custody_count ?? 0);
  if ($custodyFilter === 'has' && $custody === 0) return false;
  if ($custodyFilter === 'none' && $custody > 0) return false;

  $openTickets = (int)($u->open_tickets_count ?? 0);
  if ($ticketsFilter === 'has' && $openTickets === 0) return false;
  if ($ticketsFilter === 'none' && $openTickets > 0) return false;

  if ($q !== '') {
    $hay = $toLower(($u->name ?? '') . ' ' . ($u->username ?? '') . ' ' . ($u->email ?? '')
      . ' ' . ($u->phone ?? '') . ' ' . ($u->manager_name ?? ''));
    if (mb_stripos($hay, $toLower($q), 0, 'UTF-8') === false) return false;
  }
  return true;
}));

// الترتيب
usort($filtered, function ($a, $b) use ($sortFilter, $normRole, $roleLabels) {
  if ($sortFilter === 'name') {
    return strcmp((string)($a->name ?? ''), (string)($b->name ?? ''));
  }
  if ($sortFilter === 'role') {
    $ra = $roleLabels[$normRole($a->role ?? 'user')] ?? roleDisplayName($a->role ?? 'user');
    $rb = $roleLabels[$normRole($b->role ?? 'user')] ?? roleDisplayName($b->role ?? 'user');
    $cmp = strcmp($ra, $rb);
    return $cmp !== 0 ? $cmp : strcmp((string)($a->name ?? ''), (string)($b->name ?? ''));
  }
  return ((int)($b->id ?? 0)) <=> ((int)($a->id ?? 0)); // الأحدث تسجيلًا
});

// خيارات الفلاتر من البيانات الفعلية
$roleOptions = $roleLabels;
foreach ($users as $u) {
  $r = $normRole($u->role ?? 'user');
  if (!isset($roleOptions[$r])) $roleOptions[$r] = roleDisplayName($r);
}
$managerOptions = [];
foreach ($users as $u) {
  $mid = (int)($u->manager_id ?? 0);
  if ($mid > 0 && (string)($u->manager_name ?? '') !== '') {
    $managerOptions[$mid] = (string)$u->manager_name;
  }
}
asort($managerOptions);

// فلاتر القائمة الحالية ليرجع لها المستخدم بعد أي إجراء سريع
$returnQueryParams = array_filter([
  'q' => $q,
  'role' => $roleFilter,
  'status' => $statusFilter,
  'manager' => $managerFilter,
  'from' => $fromFilter,
  'to' => $toFilter,
  'custody' => $custodyFilter,
  'tickets' => $ticketsFilter,
  'sort' => $sortFilter !== 'created' ? $sortFilter : '',
], fn($v) => (string)$v !== '');
$returnQuery = http_build_query($returnQueryParams);

// ===== KPI Stats =====
$total         = count($users);
$activeCount   = 0;
$inactiveCount = 0;
$pendingCount  = 0;
$adminsCount   = 0;
foreach ($users as $u) {
  $st = $userStatus($u);
  if ($st === 'pending') $pendingCount++;
  elseif ($st === 'disabled') $inactiveCount++;
  else $activeCount++;
  if (in_array($normRole($u->role ?? 'user'), ['superadmin', 'manager'], true)) $adminsCount++;
}

$urlRoot   = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
$publicDir = defined('APPROOT') ? dirname(APPROOT) . '/public' : '';
?>

<div class="page-wrap users-page">

  <!-- رأس الصفحة -->
  <div class="page-head users-page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-people text-primary ms-2"></i> <?= t('users_index_title') ?>
      </h1>
      <div class="page-sub"><?= t('users_index_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <?php if ($canCreateUsers): ?>
        <a class="btn btn-primary btn-soft" href="<?= h(url('users/add')) ?>">
          <i class="bi bi-person-plus ms-1"></i> <?= t('users_add_title') ?>
        </a>
      <?php elseif (!$canEditUsers && !$canDeleteUsers): ?>
        <span class="badgex muted">
          <i class="bi bi-eye"></i> <?= t('users_view_only') ?>
        </span>
      <?php endif; ?>
      <?php if ($canRequests): ?>
        <a href="<?= h(url('users/requests')) ?>"
           class="btn btn-light border btn-soft d-inline-flex align-items-center gap-2">
          <i class="bi bi-person-check text-warning"></i>
          <span><?= t('users_requests_btn') ?></span>
          <?php if ($pendingCount > 0): ?>
            <span class="badgex warn"><?= (int)$pendingCount ?></span>
          <?php endif; ?>
        </a>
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
  <div class="row g-3 mb-3 users-kpis">
    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-primary h-100">
        <div class="card-body users-kpi-body">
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
        <div class="card-body users-kpi-body">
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
        <div class="card-body users-kpi-body">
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
        <div class="card-body users-kpi-body">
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

  <!-- بحث وفلاتر: قليلة ظاهرة، والباقي متقدمة مطوية -->
  <div class="cardx mb-3 no-print">
    <div class="cardx-body">
      <form class="filters users-filters" method="GET" action="<?= h(url('users/index')) ?>">

        <input type="text" name="q" class="form-control input-soft users-filter-search"
               value="<?= h($q) ?>" placeholder="<?= t('users_search_placeholder') ?>">

        <select name="role" class="form-select select-soft" aria-label="<?= t('users_role_label_edit') ?>">
          <option value=""><?= t('users_filter_all_roles') ?></option>
          <?php foreach ($roleOptions as $slug => $label): ?>
            <option value="<?= h($slug) ?>" <?= $roleFilter === $slug ? 'selected' : '' ?>><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>

        <select name="status" class="form-select select-soft" aria-label="<?= t('users_col_status') ?>">
          <option value=""><?= t('users_filter_all_statuses') ?></option>
          <?php foreach ($statusUi as $stKey => $stUi): ?>
            <option value="<?= h($stKey) ?>" <?= $statusFilter === $stKey ? 'selected' : '' ?>><?= h($stUi[2]) ?></option>
          <?php endforeach; ?>
        </select>

        <select name="manager" class="form-select select-soft" aria-label="<?= t('users_col_manager') ?>">
          <option value=""><?= t('users_filter_all_managers') ?></option>
          <option value="none" <?= $managerFilter === 'none' ? 'selected' : '' ?>><?= t('users_filter_no_manager') ?></option>
          <?php foreach ($managerOptions as $mid => $mName): ?>
            <option value="<?= (int)$mid ?>" <?= $managerFilter === (string)$mid ? 'selected' : '' ?>><?= h($mName) ?></option>
          <?php endforeach; ?>
        </select>

        <div class="users-filter-actions">
          <button class="btn btn-primary btn-soft" type="submit">
            <i class="bi bi-search ms-1"></i> <?= t('users_filter_apply') ?>
          </button>
          <button type="button" class="btn btn-light border btn-soft"
                  data-bs-toggle="collapse" data-bs-target="#usersAdvancedFilters"
                  aria-expanded="<?= $advancedActive > 0 ? 'true' : 'false' ?>"
                  aria-controls="usersAdvancedFilters">
            <i class="bi bi-sliders ms-1"></i> <?= t('users_advanced_filters') ?>
            <?php if ($advancedActive > 0): ?>
              <span class="badge rounded-pill bg-primary"><?= $advancedActive ?></span>
            <?php endif; ?>
          </button>
          <a class="btn btn-light border btn-soft" href="<?= h(url('users/index')) ?>">
            <i class="bi bi-x-circle ms-1"></i> <?= t('users_filter_reset') ?>
          </a>
          <span class="td-muted small fw-bold users-filter-count">
            <?= t('users_results_count', ['shown' => count($filtered), 'total' => $total]) ?>
          </span>
        </div>

        <div class="collapse w-100 <?= $advancedActive > 0 ? 'show' : '' ?>" id="usersAdvancedFilters" style="grid-column: 1 / -1;">
          <div class="d-flex flex-wrap gap-2 pt-1">
            <label class="d-flex align-items-center gap-1 small fw-bold">
              <?= t('users_filter_created_from') ?>
              <input type="date" name="from" class="form-control input-soft" style="width:auto"
                     value="<?= h($fromFilter) ?>">
            </label>
            <label class="d-flex align-items-center gap-1 small fw-bold">
              <?= t('users_filter_created_to') ?>
              <input type="date" name="to" class="form-control input-soft" style="width:auto"
                     value="<?= h($toFilter) ?>">
            </label>
            <select name="custody" class="form-select select-soft" style="width:auto;min-width:140px"
                    aria-label="<?= t('users_filter_custody') ?>">
              <option value=""><?= t('users_filter_custody') ?></option>
              <option value="has"  <?= $custodyFilter === 'has'  ? 'selected' : '' ?>><?= t('users_filter_custody_has') ?></option>
              <option value="none" <?= $custodyFilter === 'none' ? 'selected' : '' ?>><?= t('users_filter_custody_none') ?></option>
            </select>
            <select name="tickets" class="form-select select-soft" style="width:auto;min-width:160px"
                    aria-label="<?= t('users_filter_open_tickets') ?>">
              <option value=""><?= t('users_filter_open_tickets') ?></option>
              <option value="has"  <?= $ticketsFilter === 'has'  ? 'selected' : '' ?>><?= t('users_filter_tickets_has') ?></option>
              <option value="none" <?= $ticketsFilter === 'none' ? 'selected' : '' ?>><?= t('users_filter_tickets_none') ?></option>
            </select>
            <select name="sort" class="form-select select-soft" style="width:auto;min-width:150px"
                    aria-label="<?= t('users_sort_label') ?>">
              <option value="created" <?= $sortFilter === 'created' ? 'selected' : '' ?>><?= t('users_sort_created') ?></option>
              <option value="name"    <?= $sortFilter === 'name'    ? 'selected' : '' ?>><?= t('users_sort_name') ?></option>
              <option value="role"    <?= $sortFilter === 'role'    ? 'selected' : '' ?>><?= t('users_sort_role') ?></option>
            </select>
          </div>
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
        <span class="td-muted small fw-bold">
          (<?= t('users_results_count', ['shown' => count($filtered), 'total' => $total]) ?>)
        </span>
      </div>
    </div>

    <div class="cardx-body p-0">
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0 users-table">
          <colgroup><col class="users-col-name"><col class="users-col-role"><col class="users-col-manager"><col class="users-col-counts"><col class="users-col-date"><col class="users-col-date"><col class="users-col-status"><col class="users-col-actions"></colgroup>
          <thead>
            <tr>
              <th><?= t('users_col_name') ?></th>
              <th><?= t('users_role_label_edit') ?></th>
              <th><?= t('users_col_manager') ?></th>
              <th><?= t('users_col_custody_tickets') ?></th>
              <th><?= t('users_col_registered_at') ?></th>
              <th><?= t('users_card_last_login') ?></th>
              <th><?= t('users_col_status') ?></th>
              <th class="text-center no-print"><?= t('users_col_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($filtered)): ?>
              <tr>
                <td colspan="8" class="text-center td-muted py-5">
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
                  $lastLoginAt = !empty($u->last_login) ? date('Y-m-d H:i', strtotime((string)$u->last_login)) : '';
                  $uid       = (int)($u->id ?? 0);
                  $active    = isset($u->is_active) ? (int)$u->is_active : 1;
                  $st        = $userStatus($u);
                  $custody   = (int)($u->custody_count ?? 0);
                  $openTk    = (int)($u->open_tickets_count ?? 0);

                  [$roleCls, $roleTxt, $roleIcon] = $roleUi($r);
                  [$stCls, $stIcon, $stTxt] = $statusUi[$st];

                  $avatarSrc  = function_exists('avatarUrl') ? avatarUrl((string)($u->avatar ?? '')) : null;
                  $hasAvatar  = $avatarSrc !== null;
                  $initial = mb_strtoupper(mb_substr(trim($name), 0, 1, 'UTF-8'), 'UTF-8');
                ?>
                <tr>
                  <td>
                    <a class="users-name-cell text-decoration-none"
                       href="<?= h(url('users/show', ['id' => $uid])) ?>"
                       title="<?= t('users_card_view') ?>">
                      <?php if ($hasAvatar): ?>
                        <img src="<?= h((string)$avatarSrc) ?>"
                             alt="<?= t('users_profile_avatar_alt') ?>"
                             onerror="this.style.display='none';"
                             class="rounded-circle flex-shrink-0"
                             style="width:38px;height:38px;object-fit:cover">
                      <?php else: ?>
                        <span class="rounded-circle flex-shrink-0 d-inline-flex align-items-center justify-content-center fw-bold bg-primary-soft text-primary"
                              style="width:38px;height:38px"><?= h($initial !== '' ? $initial : '؟') ?></span>
                      <?php endif; ?>
                      <span class="users-name-text">
                        <span class="fw-bold users-name"><?= h($name) ?></span>
                        <span class="td-muted small users-email" dir="ltr"><?= h($email) ?></span>
                      </span>
                    </a>
                  </td>

                  <td class="text-nowrap text-center">
                    <span class="badgex <?= h($roleCls) ?>">
                      <i class="bi <?= h($roleIcon) ?>"></i> <?= h($roleTxt) ?>
                    </span>
                  </td>

                  <td class="td-muted text-nowrap text-center">
                    <?= (string)($u->manager_name ?? '') !== '' ? h($u->manager_name) : '—' ?>
                  </td>

                  <td class="td-muted small text-nowrap text-center">
                    <?php if ($custody === 0 && $openTk === 0): ?>
                      —
                    <?php else: ?>
                      <?php if ($custody > 0): ?>
                        <span><?= t('users_custody_short', ['count' => $custody]) ?></span>
                      <?php endif; ?>
                      <?php if ($custody > 0 && $openTk > 0): ?><span class="mx-1">·</span><?php endif; ?>
                      <?php if ($openTk > 0): ?>
                        <span><?= t('users_open_tickets_short', ['count' => $openTk]) ?></span>
                      <?php endif; ?>
                    <?php endif; ?>
                  </td>

                  <td class="td-muted text-nowrap small text-center" dir="ltr"><?= h($createdAt) ?></td>

                  <td class="td-muted text-nowrap small text-center" dir="ltr"><?= $lastLoginAt !== '' ? h($lastLoginAt) : h(t('users_last_login_never')) ?></td>

                  <td class="text-nowrap text-center">
                    <span class="badgex <?= h($stCls) ?>">
                      <i class="bi <?= h($stIcon) ?>"></i> <?= h($stTxt) ?>
                    </span>
                  </td>

                  <td class="text-center text-nowrap no-print">
                    <?php
                      $isSelfRow = ($currentUserId === $uid);
                      $targetIsSuper = ($r === 'superadmin');
                      $canRowEdit = $canEditUsers && $active !== 2 && !($targetIsSuper && !$actorIsSuper);
                      $canQuickManage = $canRowEdit && !$isSelfRow;
                      $canRowDelete = $canDeleteUsers && $active !== 2 && !$isSelfRow
                        && !($targetIsSuper && !$actorIsSuper);
                    ?>
                    <div class="dropdown d-inline-block users-actions-dropdown">
                      <button type="button" class="icon-btn text-primary"
                              data-bs-toggle="dropdown" data-bs-boundary="viewport"
                              data-bs-display="dynamic" data-users-actions-toggle
                              aria-expanded="false" title="<?= t('users_col_actions') ?>"
                              aria-label="<?= t('users_col_actions') ?>">
                        <i class="bi bi-three-dots-vertical"></i>
                      </button>
                      <ul class="dropdown-menu dropdown-menu-end action-menu users-actions-menu">
                        <li>
                          <a class="dropdown-item" href="<?= h(url('users/show', ['id' => $uid])) ?>">
                            <span class="action-menu-icon"><i class="bi bi-eye"></i></span><span><?= t('users_card_view') ?></span>
                          </a>
                        </li>
                        <?php if ($canRowEdit): ?>
                          <li>
                            <a class="dropdown-item" href="<?= h(url('users/edit', ['id' => $uid])) ?>">
                              <span class="action-menu-icon"><i class="bi bi-pencil"></i></span><span><?= t('users_edit_user_title') ?></span>
                            </a>
                          </li>
                        <?php endif; ?>
                        <?php if ($canQuickManage): ?>
                          <li>
                            <button type="button" class="dropdown-item"
                                    data-bs-toggle="modal" data-bs-target="#quickResetPasswordModal"
                                    data-quick-reset-password
                                    data-user-id="<?= $uid ?>"
                                    data-user-name="<?= h($name) ?>">
                              <span class="action-menu-icon"><i class="bi bi-key"></i></span><span><?= t('users_card_reset_password') ?></span>
                            </button>
                          </li>
                          <li>
                            <button type="button" class="dropdown-item"
                                    data-bs-toggle="modal" data-bs-target="#quickChangeRoleModal"
                                    data-quick-change-role
                                    data-user-id="<?= $uid ?>"
                                    data-user-name="<?= h($name) ?>"
                                    data-current-role="<?= h($r) ?>"
                                    data-current-role-label="<?= h($roleTxt) ?>">
                              <span class="action-menu-icon"><i class="bi bi-person-gear"></i></span><span><?= t('users_quick_change_role') ?></span>
                            </button>
                          </li>
                        <?php endif; ?>
                        <?php if ($canRowDelete): ?>
                          <li><hr class="dropdown-divider"></li>
                          <li>
                            <form method="POST" action="<?= h(url('users/delete')) ?>">
                              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                              <input type="hidden" name="id" value="<?= $uid ?>">
                              <input type="hidden" name="return_to" value="index">
                              <input type="hidden" name="return_query" value="<?= h($returnQuery) ?>">
                              <button type="submit"
                                      class="dropdown-item <?= $active === 1 ? 'action-menu-danger text-danger' : 'action-menu-success text-success' ?>"
                                      onclick="return confirm(<?= h(json_encode($active === 1 ? t('users_disable_confirm') : t('users_enable_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
                                <span class="action-menu-icon"><i class="bi <?= $active === 1 ? 'bi-slash-circle' : 'bi-check-circle' ?>"></i></span>
                                <span><?= $active === 1 ? t('users_card_disable') : t('users_card_enable') ?></span>
                              </button>
                            </form>
                          </li>
                        <?php endif; ?>
                      </ul>
                    </div>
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

<?php if ($canEditUsers): ?>
  <?php
    $qaRoleOptions = $data['quick_role_options'] ?? [];
    $qaReturnTo = 'index';
    $qaReturnQuery = $returnQuery;
    $qaUrlRoot = $urlRoot;
    require APPROOT . '/views/users/quick_actions.php';
  ?>
<?php endif; ?>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
