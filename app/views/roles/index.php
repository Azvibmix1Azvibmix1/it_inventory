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
  .perm-danger:checked {
    background-color: #dc3545 !important;
    border-color: #dc3545 !important;
  }
  .perm-sublabel {
    display: block;
    font-size: 0.68rem;
    line-height: 1.2;
    color: var(--bs-secondary-color, #6c757d);
    margin-top: 2px;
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
$permReview   = $data['permission_review'] ?? ['rows' => [], 'warning_count' => 0, 'sensitive_count' => 0];

$isSuperRole  = ($selectedSlug === 'superadmin');
$isSelfRole   = (!isSuperAdmin() && $selectedSlug === normalizedUserRole());
$isLocked     = ($isSuperRole || $isSelfRole);
$totalKeys    = count(RolePermission::visiblePermissionKeys());
$visibleKeys  = RolePermission::visiblePermissionKeys();

$roleNamesMap = [];
foreach ($roles as $rItem) {
    $roleNamesMap[$rItem->slug] = roleDisplayName($rItem);
}

// تسميات كتالوج الصلاحيات حسب اللغة (الموديل يحتفظ بالتسميات العربية)
$permModLabel = function (string $modKey, string $fallback): string {
    $v = t('roles_mod_' . $modKey);
    return $v === 'roles_mod_' . $modKey ? $fallback : $v;
};
$permActLabel = function (string $modKey, string $actKey, string $fallback): string {
    $v = t('roles_act_' . $modKey . '_' . $actKey);
    return $v === 'roles_act_' . $modKey . '_' . $actKey ? $fallback : $v;
};
$permFullLabel = function (string $permKey, string $fallback) use ($catalog, $permModLabel, $permActLabel): string {
    $parts = explode('.', $permKey, 2);
    if (count($parts) === 2 && isset($catalog[$parts[0]])) {
        $def = $catalog[$parts[0]];
        $actFallback = $def['crud'][$parts[1]] ?? $def['special'][$parts[1]] ?? $fallback;
        return $permModLabel($parts[0], (string)($def['label'] ?? $parts[0])) . ' — ' . $permActLabel($parts[0], $parts[1], (string)$actFallback);
    }
    return $fallback;
};
$roleDisplayName = function ($role) use ($roleNamesMap): string {
    $slug = RolePermission::normalizeRoleSlug((string)($role->slug ?? $role));
    $presetKeys = [
        'superadmin' => 'users_role_super_general',
        'manager' => 'users_role_manager_it',
        'labs_manager' => 'users_role_labs_manager',
        'classrooms_manager' => 'users_role_classrooms_manager',
        'warehouses_offices_manager' => 'users_role_warehouses_offices_manager',
        'lecturer' => 'users_role_lecturer',
        'technician' => 'users_role_technician',
        'storekeeper' => 'users_role_storekeeper',
        'stock_auditor' => 'users_role_stock_auditor',
        'auditor' => 'users_role_auditor',
        'user' => 'users_role_user_fallback',
    ];
    if (isset($presetKeys[$slug])) {
        $v = t($presetKeys[$slug]);
        if ($v !== $presetKeys[$slug]) return $v;
    }
    return is_object($role) ? roleDisplayName($role) : ($roleNamesMap[$slug] ?? roleDisplayName($slug));
};
$moduleHint = function (string $modKey, array $def): string {
    $v = t('roles_hint_' . $modKey);
    return $v === 'roles_hint_' . $modKey ? (string)($def['hint'] ?? '') : $v;
};
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-shield-lock text-primary ms-2"></i><?= t('roles_title') ?>
    </h3>
    <p class="text-muted small mb-0"><?= t('roles_subtitle') ?></p>
  </div>

  <button type="button" class="btn btn-primary px-4" style="border-radius: 12px;" data-bs-toggle="modal" data-bs-target="#newRoleModal">
    <i class="bi bi-plus-lg ms-1"></i> <?= t('roles_create_clone') ?>
  </button>
</div>

<?php if (function_exists('flash')) { flash('roles_msg'); } ?>

<!-- شريط اختيار الدور -->
<?php if ($activeTab !== 'users' && $activeTab !== 'audit' && $activeTab !== 'review') { ?>
<div class="cardx p-3 mb-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
    <div class="d-flex flex-wrap gap-2">
      <?php foreach ($roles as $r) { ?>
        <?php $active = ($r->slug === $selectedSlug); ?>
        <a href="<?= url('roles/index', ['role' => (string)$r->slug, 'tab' => $activeTab]) ?>"
           class="btn btn-sm <?= $active ? 'btn-primary fw-bold' : 'btn-light border' ?>"
           style="border-radius: 12px; padding: 8px 14px;">
          <?= htmlspecialchars($roleDisplayName($r), ENT_QUOTES, 'UTF-8') ?>
          <span class="badge <?= $active ? 'bg-white text-primary' : 'bg-secondary-subtle text-body' ?> ms-1">
            <?= (int)$r->perms_count ?>/<?= $totalKeys ?>
          </span>
          <span class="small opacity-75"><?= t('roles_users_count', ['count' => (int)($r->users_count ?? 0)]) ?></span>
        </a>
      <?php } ?>
    </div>

    <?php if ($selectedRole && !$isLocked && RolePermission::defaultPermissionsFor($selectedSlug) !== null) { ?>
      <form method="POST" action="<?= url('roles/restore_defaults') ?>" onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('roles_restore_defaults_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>);">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-sm btn-outline-warning" style="border-radius: 10px;">
          <i class="bi bi-arrow-counterclockwise ms-1"></i> <?= t('roles_restore_defaults') ?>
        </button>
      </form>
    <?php } ?>

    <?php if ($selectedRole && (int)($selectedRole->is_system ?? 0) === 0) { ?>
      <form method="POST" action="<?= url('roles/delete_role') ?>" onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('roles_delete_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>);">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius: 10px;">
          <i class="bi bi-trash ms-1"></i> <?= t('roles_delete_role') ?>
        </button>
      </form>
    <?php } ?>
  </div>

  <?php
    $presetDescKey = 'roles_desc_' . $selectedSlug;
    $roleDesc = t($presetDescKey);
    if ($roleDesc === $presetDescKey) $roleDesc = (string)($selectedRole->description ?? '');
  ?>
  <?php if ($selectedRole && $roleDesc !== '') { ?>
    <div class="small text-muted mt-2 pt-2 border-top">
      <i class="bi bi-info-circle ms-1"></i> <?= htmlspecialchars($roleDesc, ENT_QUOTES, 'UTF-8') ?>
    </div>
  <?php } ?>
</div>
<?php } ?>

<!-- التبويبات الأربعة -->
<ul class="nav nav-pills gap-2 mb-4">
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'matrix' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="<?= url('roles/index', ['role' => $selectedSlug, 'tab' => 'matrix']) ?>">
      <i class="bi bi-grid-3x3-gap ms-1"></i> <?= t('roles_tab_matrix') ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'scope' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="<?= url('roles/index', ['role' => $selectedSlug, 'tab' => 'scope']) ?>">
      <i class="bi bi-diagram-3 ms-1"></i> <?= t('roles_tab_scope') ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'audit' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="<?= url('roles/index', ['role' => $selectedSlug, 'tab' => 'audit']) ?>">
      <i class="bi bi-clock-history ms-1"></i> <?= t('roles_tab_audit') ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'users' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="<?= url('roles/index', ['role' => $selectedSlug, 'tab' => 'users']) ?>">
      <i class="bi bi-person-badge ms-1"></i> <?= t('roles_tab_users') ?>
      <?php if (!empty($allOverrides)) { ?>
        <span class="badge bg-warning text-dark ms-1"><?= count($allOverrides) ?></span>
      <?php } ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'review' ? 'active fw-bold' : 'bg-body-tertiary text-body border' ?>"
       style="border-radius: 12px;"
       href="<?= url('roles/index', ['role' => $selectedSlug, 'tab' => 'review']) ?>">
      <i class="bi bi-shield-exclamation ms-1"></i> <?= t('roles_tab_review') ?>
    </a>
  </li>
</ul>

<?php if ($activeTab === 'matrix') { ?>
  <!-- ==================== التبويب 1: مصفوفة الصلاحيات ==================== -->
  <form method="POST" action="<?= url('roles/save_matrix') ?>" id="matrixForm">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">

    <div class="cardx">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <h5 class="fw-bold mb-0">
          <?= t('roles_matrix_title') ?> <span class="text-primary"><?= htmlspecialchars($roleDisplayName($selectedRole ?: $selectedSlug), ENT_QUOTES, 'UTF-8') ?></span>
        </h5>

        <?php if (!$isLocked) { ?>
          <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-primary fw-bold px-3" style="border-radius: 10px;" id="btnSelectAll">
              <i class="bi bi-lightning-charge-fill ms-1"></i> <?= t('roles_select_all') ?>
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary px-3" style="border-radius: 10px;" id="btnClearAll">
              <?= t('roles_clear_all') ?>
            </button>
            <button type="button" class="btn btn-sm btn-outline-info px-3" style="border-radius: 10px;" id="btnViewOnly">
              <?= t('roles_view_only') ?>
            </button>
          </div>
        <?php } ?>
      </div>

      <?php if ($isSuperRole) { ?>
        <div class="alert alert-info m-3 mb-0 small">
          <i class="bi bi-shield-check ms-1"></i> <?= t('roles_super_note') ?>
        </div>
      <?php } elseif ($isSelfRole) { ?>
        <div class="alert alert-warning m-3 mb-0 small">
          <i class="bi bi-lock ms-1"></i> <?= t('roles_self_note') ?>
        </div>
      <?php } ?>

      <div class="px-3 pt-3">
        <input type="search" id="matrixSearch" class="form-control" style="border-radius: 12px;"
               placeholder="<?= t('roles_matrix_search') ?>" autocomplete="off">
      </div>

      <div class="alert alert-danger m-3 mb-0 small d-none" id="dangerPermBanner">
        <i class="bi bi-exclamation-triangle-fill ms-1"></i>
        <strong><?= t('roles_danger_title') ?></strong> <?= t('roles_danger_body') ?>
      </div>

      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 roles-matrix-table">
          <thead>
            <tr>
              <th style="min-width: 175px;"><?= t('roles_col_module') ?></th>
              <th class="text-center"><?= t('roles_col_view') ?></th>
              <th class="text-center"><?= t('roles_col_create') ?></th>
              <th class="text-center"><?= t('roles_col_edit') ?></th>
              <th class="text-center"><?= t('roles_col_delete') ?></th>
              <th><?= t('roles_col_special') ?></th>
              <th class="text-center"><?= t('roles_col_row') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php
              $crudCols = ['view', 'create', 'edit', 'delete'];
              foreach ($catalog as $modKey => $def) {
                $dangerList = $def['danger'] ?? [];
            ?>
              <?php
                $modKeys = [];
                foreach (array_merge($def['crud'], $def['special']) as $aK => $aL) $modKeys[] = "{$modKey}.{$aK}";
                $modActive = count(array_intersect($modKeys, $rolePerms));
                $modHint = $moduleHint($modKey, $def);
                $searchText = $permModLabel($modKey, (string)$def['label']) . ' ' . $modHint;
                foreach (array_merge($def['crud'], $def['special']) as $aK => $aL) {
                    $searchText .= ' ' . $permActLabel($modKey, $aK, (string)$aL);
                }
              ?>
              <tr data-module-row="<?= htmlspecialchars($modKey, ENT_QUOTES, 'UTF-8') ?>"
                  data-search="<?= htmlspecialchars(mb_strtolower($searchText), ENT_QUOTES, 'UTF-8') ?>">
                <td>
                  <div class="fw-bold text-nowrap">
                    <i class="bi <?= htmlspecialchars($def['icon'], ENT_QUOTES, 'UTF-8') ?> text-primary ms-2"></i>
                    <?= htmlspecialchars($permModLabel($modKey, (string)$def['label']), ENT_QUOTES, 'UTF-8') ?>
                    <span class="badge bg-secondary-subtle text-body ms-1 row-perm-count"><?= $modActive ?>/<?= count($modKeys) ?></span>
                  </div>
                  <?php if ($modHint !== '') { ?>
                    <div class="small text-muted mt-1" style="max-width: 260px;"><?= htmlspecialchars($modHint, ENT_QUOTES, 'UTF-8') ?></div>
                  <?php } ?>
                </td>

                <?php foreach ($crudCols as $act) { ?>
                  <td class="text-center">
                    <?php if (isset($def['crud'][$act])) { ?>
                      <?php
                        $pk       = "{$modKey}.{$act}";
                        $checked  = in_array($pk, $rolePerms, true);
                        $isDanger = in_array($act, $dangerList, true);
                      ?>
                      <?php $actLabel = $permActLabel($modKey, $act, (string)$def['crud'][$act]); ?>
                      <div class="form-check form-switch d-inline-flex justify-content-center m-0">
                        <input class="form-check-input perm-toggle <?= $isDanger ? 'perm-danger' : '' ?>"
                               type="checkbox"
                               role="switch"
                               name="perms[]"
                               value="<?= htmlspecialchars($pk, ENT_QUOTES, 'UTF-8') ?>"
                               data-action="<?= $act ?>"
                               title="<?= htmlspecialchars($permModLabel($modKey, (string)$def['label']) . ' — ' . $actLabel, ENT_QUOTES, 'UTF-8') ?>"
                               aria-label="<?= htmlspecialchars($permModLabel($modKey, (string)$def['label']) . ' — ' . $actLabel, ENT_QUOTES, 'UTF-8') ?>"
                               <?= $checked ? 'checked' : '' ?>
                               <?= $isLocked ? 'disabled' : '' ?>>
                      </div>
                      <?php if ($actLabel !== t('roles_col_' . $act)) { ?>
                        <span class="perm-sublabel"><?= htmlspecialchars($actLabel, ENT_QUOTES, 'UTF-8') ?></span>
                      <?php } ?>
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
                          <span><?= htmlspecialchars($permActLabel($modKey, $sAct, (string)$sLabel), ENT_QUOTES, 'UTF-8') ?></span>
                        </label>
                      <?php } ?>
                    </div>
                  <?php } ?>
                </td>

                <td class="text-center">
                  <?php if (!$isLocked) { ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary btn-row-all text-nowrap" style="border-radius: 10px;"
                            data-label-all="<?= t('roles_row_all') ?>" data-label-clear="<?= t('roles_row_clear') ?>">
                      <?= t('roles_row_all') ?>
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

      <div class="card-footer d-flex flex-wrap justify-content-between align-items-center gap-2 py-3" style="position: sticky; bottom: 0; z-index: 5; background: var(--bs-body-bg, #fff);">
        <div class="small text-muted fw-bold">
          <?= t('roles_active_perms') ?> <span class="text-primary fs-6" id="activePermsCount"><?= count(array_intersect($rolePerms, $visibleKeys)) ?></span> <?= t('roles_of') ?> <span dir="ltr"><?= $totalKeys ?></span>
        </div>

        <?php if (!$isLocked) { ?>
          <button type="submit" class="btn btn-success px-4 fw-bold" style="border-radius: 12px;">
            <i class="bi bi-check2-circle ms-1"></i> <?= t('roles_save_matrix') ?>
          </button>
        <?php } ?>
      </div>
    </div>
  </form>

<?php } elseif ($activeTab === 'scope') { ?>
  <!-- ==================== التبويب 2: نطاق المواقع ==================== -->
  <form method="POST" action="<?= url('roles/save_scope') ?>">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="role_slug" value="<?= htmlspecialchars($selectedSlug, ENT_QUOTES, 'UTF-8') ?>">

    <div class="cardx p-4">
      <h5 class="fw-bold mb-1"><?= t('roles_scope_title') ?> <span class="text-primary"><?= htmlspecialchars($roleDisplayName($selectedRole ?: $selectedSlug), ENT_QUOTES, 'UTF-8') ?></span></h5>
      <p class="text-muted small mb-4"><?= t('roles_scope_desc') ?></p>

      <?php $curMode = (string)($roleScope['mode'] ?? 'all'); ?>
      <div class="row g-3 mb-4">
        <div class="col-md-4">
          <label class="cardx p-3 h-100 d-block cursor-pointer border <?= $curMode === 'all' ? 'border-primary' : '' ?>">
            <div class="form-check">
              <input class="form-check-input scope-radio" type="radio" name="scope_mode" value="all"
                     <?= $curMode === 'all' ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
              <span class="fw-bold"><?= t('roles_scope_all') ?></span>
            </div>
            <div class="small text-muted mt-1"><?= t('roles_scope_all_desc') ?></div>
          </label>
        </div>

        <div class="col-md-4">
          <label class="cardx p-3 h-100 d-block cursor-pointer border <?= $curMode === 'locations' ? 'border-primary' : '' ?>">
            <div class="form-check">
              <input class="form-check-input scope-radio" type="radio" name="scope_mode" value="locations"
                     <?= $curMode === 'locations' ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
              <span class="fw-bold"><?= t('roles_scope_locations') ?></span>
            </div>
            <div class="small text-muted mt-1"><?= t('roles_scope_locations_desc') ?></div>
          </label>
        </div>

        <div class="col-md-4">
          <label class="cardx p-3 h-100 d-block cursor-pointer border <?= $curMode === 'own' ? 'border-primary' : '' ?>">
            <div class="form-check">
              <input class="form-check-input scope-radio" type="radio" name="scope_mode" value="own"
                     <?= $curMode === 'own' ? 'checked' : '' ?> <?= $isLocked ? 'disabled' : '' ?>>
              <span class="fw-bold"><?= t('roles_scope_own') ?></span>
            </div>
            <div class="small text-muted mt-1"><?= t('roles_scope_own_desc') ?></div>
          </label>
        </div>
      </div>

      <div id="locationsTreeBox" class="border rounded-4 p-3 mb-4 <?= $curMode === 'locations' ? '' : 'd-none' ?>">
        <div class="fw-bold small mb-3"><i class="bi bi-diagram-3 text-primary ms-1"></i> <?= t('roles_scope_pick') ?></div>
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
                  <?= htmlspecialchars((string)($loc->name_ar ?? $loc->name ?? t('roles_location_fallback', ['id' => $lid])), ENT_QUOTES, 'UTF-8') ?>
                </span>
              </label>
            </div>
          <?php } ?>
        </div>
      </div>

      <?php if (!$isLocked) { ?>
        <button type="submit" class="btn btn-primary px-4 fw-bold" style="border-radius: 12px;">
          <i class="bi bi-check2-circle ms-1"></i> <?= t('roles_save_scope') ?>
        </button>
      <?php } ?>
    </div>
  </form>

<?php } elseif ($activeTab === 'audit') { ?>
  <!-- ==================== التبويب 3: سجل التغييرات والتراجع ==================== -->
  <div class="cardx">
    <div class="card-header d-flex justify-content-between align-items-center">
      <span class="fw-bold"><i class="bi bi-clock-history text-primary ms-1"></i> <?= t('roles_audit_title') ?></span>
      <span class="text-muted small"><?= t('roles_count') ?> <?= count($auditLogs) ?></span>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0 small">
        <thead>
          <tr>
            <th><?= t('roles_audit_date') ?></th>
            <th><?= t('roles_audit_item') ?></th>
            <th><?= t('roles_audit_details') ?></th>
            <th><?= t('roles_audit_by') ?></th>
            <th class="text-center"><?= t('roles_audit_rollback_col') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($auditLogs)) { ?>
            <tr><td colspan="5" class="text-center py-4 text-muted"><?= t('roles_audit_empty') ?></td></tr>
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
                    <form method="POST" action="<?= url('roles/rollback') ?>" class="d-inline"
                          onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('roles_rollback_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>);">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="log_id" value="<?= (int)$log->id ?>">
                      <button type="submit" class="btn btn-sm btn-outline-warning" style="border-radius: 10px;">
                        <i class="bi bi-arrow-counterclockwise ms-1"></i> <?= t('roles_rollback') ?>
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


<?php } elseif ($activeTab === 'review') { ?>
  <!-- مراجعة الصلاحيات الحساسة: من يحملها ولماذا، وتنبيه التجاوز -->
  <div class="cardx p-3 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
      <div>
        <div class="fw-bold"><i class="bi bi-shield-exclamation text-warning ms-1"></i><?= t('roles_review_title') ?></div>
        <div class="small text-muted"><?= t('roles_review_hint') ?></div>
      </div>
      <span class="badge <?= (int)($permReview['warning_count'] ?? 0) > 0 ? 'bg-warning text-dark' : 'bg-success' ?>">
        <?= t('roles_review_warnings', ['count' => (int)($permReview['warning_count'] ?? 0)]) ?>
      </span>
    </div>
  </div>
  <?php foreach ((array)($permReview['rows'] ?? []) as $reviewRow) { ?>
    <?php $holders = (array)($reviewRow['holders'] ?? []); ?>
    <div class="cardx mb-3">
      <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2 py-2">
        <span class="fw-bold small">
          <i class="bi bi-key text-danger ms-1"></i>
          <?= htmlspecialchars($permFullLabel((string)$reviewRow['perm_key'], (string)$reviewRow['perm_key']), ENT_QUOTES, 'UTF-8') ?>
          <span class="text-muted" dir="ltr"><?= htmlspecialchars((string)$reviewRow['perm_key'], ENT_QUOTES, 'UTF-8') ?></span>
        </span>
        <span class="badge bg-secondary-subtle text-body"><?= t('roles_review_holders', ['count' => count($holders)]) ?></span>
      </div>
      <?php if ($holders === []) { ?>
        <div class="p-3 small text-muted"><?= t('roles_review_none') ?></div>
      <?php } else { ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <thead><tr>
              <th><?= t('roles_review_user') ?></th>
              <th><?= t('roles_review_why') ?></th>
              <th><?= t('roles_review_warning') ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($holders as $holder) { ?>
              <?php $hu = $holder['user']; ?>
              <tr>
                <td>
                  <div class="fw-bold"><?= htmlspecialchars((string)($hu->name ?? $hu->username ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-muted"><?= htmlspecialchars((string)$roleDisplayName((string)$holder['role_slug']), ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td>
                  <?php if ($holder['source'] === 'superadmin') { ?>
                    <?= t('roles_review_source_super') ?>
                  <?php } elseif ($holder['source'] === 'override') { ?>
                    <?= t('roles_review_source_override') ?>
                    <?php if (trim((string)$holder['reason']) !== '') { ?>
                      <div class="text-muted"><?= t('roles_review_reason') ?>: <?= htmlspecialchars((string)$holder['reason'], ENT_QUOTES, 'UTF-8') ?></div>
                    <?php } ?>
                    <?php if (trim((string)$holder['expires_at']) !== '') { ?>
                      <div class="text-muted"><?= t('roles_review_expires') ?>: <span dir="ltr"><?= htmlspecialchars((string)$holder['expires_at'], ENT_QUOTES, 'UTF-8') ?></span></div>
                    <?php } ?>
                  <?php } else { ?>
                    <?= t('roles_review_source_role') ?>
                  <?php } ?>
                </td>
                <td>
                  <?php if (empty($holder['warnings'])) { ?>
                    <span class="text-muted">—</span>
                  <?php } else { foreach ((array)$holder['warnings'] as $warn) { ?>
                    <span class="badge bg-warning text-dark d-inline-block mb-1">
                      <i class="bi bi-exclamation-triangle ms-1"></i><?= t('roles_review_warn_' . $warn) ?>
                    </span>
                  <?php } } ?>
                </td>
              </tr>
            <?php } ?>
            </tbody>
          </table>
        </div>
      <?php } ?>
    </div>
  <?php } ?>

<?php } else { ?>
  <!-- ==================== التبويب 4: المستخدمون، الاستثناءات المؤقتة، والمعاينة الحية ==================== -->
  <div class="row g-4">
    <!-- العمود الأيمن: اختيار الموظف وبطاقة المعاينة -->
    <div class="col-lg-4">
      <div class="cardx p-3 mb-3">
        <label class="form-label small fw-bold mb-2">
          <i class="bi bi-person-search text-primary ms-1"></i> <?= t('roles_pick_user') ?>
        </label>
        <form method="GET" action="<?= url('roles/index') ?>">

          <input type="hidden" name="tab" value="users">
          <select name="user_id" class="form-select" onchange="this.form.submit()" style="border-radius: 12px;">
            <?php foreach ($users as $u) { ?>
              <?php
                $uSlug = RolePermission::normalizeRoleSlug((string)($u->role ?? 'user'));
                $uRoleName = $roleDisplayName($uSlug);
                $isSel = ($selectedUser && (int)$selectedUser->id === (int)$u->id);
              ?>
              <option value="<?= (int)$u->id ?>" <?= $isSel ? 'selected' : '' ?>>
                <?= htmlspecialchars((string)$u->name, ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string)$uRoleName, ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php } ?>
          </select>
        </form>
      </div>

      <?php if ($selectedUser) { ?>
        <?php
          $selUid      = (int)$selectedUser->id;
          $selRoleSlug = RolePermission::normalizeRoleSlug((string)($selectedUser->role ?? 'user'));
          $selRoleName = $roleDisplayName($selRoleSlug);
          $isSelSelf   = ($selUid === (int)($_SESSION['user_id'] ?? 0));
          $isSelSuper  = ($selRoleSlug === 'superadmin');
          $canPreview  = (!$isSelSelf && !($isSelSuper && !isSuperAdmin()) && empty($_SESSION['impersonator']));
        ?>
        <div class="cardx p-4 mb-3">
          <div class="d-flex align-items-center gap-3 mb-3">
            <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center fw-bold fs-4"
                 style="width: 54px; height: 54px;">
              <?= htmlspecialchars(mb_substr((string)$selectedUser->name, 0, 1), ENT_QUOTES, 'UTF-8') ?>
            </div>
            <div>
              <h6 class="fw-bold mb-1"><?= htmlspecialchars((string)$selectedUser->name, ENT_QUOTES, 'UTF-8') ?></h6>
              <div class="small text-muted" dir="ltr"><?= htmlspecialchars((string)$selectedUser->email, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>

          <div class="d-flex flex-wrap gap-2 mb-3">
            <span class="badge bg-primary-subtle text-primary border px-3 py-2">
              <?= t('roles_base_role') ?> <?= htmlspecialchars((string)$selRoleName, ENT_QUOTES, 'UTF-8') ?>
            </span>
            <a href="<?= url('roles/index', ['role' => $selRoleSlug, 'tab' => 'matrix']) ?>"
               class="badge bg-light text-body border text-decoration-none px-3 py-2">
              <?= t('roles_edit_base_role') ?> <i class="bi bi-arrow-up-left"></i>
            </a>
          </div>

          <?php if ($canPreview) { ?>
            <form method="POST" action="<?= url('roles/start_preview') ?>"
                  onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('roles_preview_confirm', ['name' => (string)$selectedUser->name]), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>);">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="user_id" value="<?= $selUid ?>">
              <button type="submit" class="btn btn-warning w-100 fw-bold py-2" style="border-radius: 12px;">
                <i class="bi bi-eye-fill ms-1"></i> <?= t('roles_preview_btn') ?>
              </button>
            </form>
            <div class="form-text small mt-2 text-center">
              <?= t('roles_preview_hint') ?>
            </div>
          <?php } elseif ($isSelSelf) { ?>
            <div class="alert alert-light border small mb-0 text-center"><?= t('roles_this_is_you') ?></div>
          <?php } ?>
        </div>

        <!-- ملخص كافة التفويضات السارية في النظام -->
        <div class="cardx p-3">
          <h6 class="fw-bold small mb-2">
            <i class="bi bi-hourglass-split text-warning ms-1"></i> <?= t('roles_active_overrides') ?> (<?= count($allOverrides) ?>)
          </h6>
          <?php if (empty($allOverrides)) { ?>
            <div class="text-muted small py-2"><?= t('roles_no_active_overrides') ?></div>
          <?php } else { ?>
            <div class="list-group list-group-flush small">
              <?php foreach ($allOverrides as $ao) { ?>
                <a href="<?= url('roles/index', ['tab' => 'users', 'user_id' => (int)$ao->user_id]) ?>"
                   class="list-group-item list-group-item-action px-0 py-2">
                  <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><?= htmlspecialchars((string)$ao->user_name, ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge <?= $ao->effect === 'allow' ? 'bg-success' : 'bg-danger' ?>">
                      <?= $ao->effect === 'allow' ? t('roles_allow') : t('roles_deny') ?>
                    </span>
                  </div>
                  <div class="text-muted">
                    <?= htmlspecialchars($permFullLabel((string)$ao->perm_key, (string)($ao->perm_label ?: $ao->perm_key)), ENT_QUOTES, 'UTF-8') ?>
                    <?php if (!empty($ao->expires_at)) { ?>
                      • <?= t('roles_expires') ?> <span dir="ltr"><?= htmlspecialchars((string)$ao->expires_at) ?></span>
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
            <i class="bi bi-sliders text-primary ms-1"></i> <?= t('roles_override_title') ?>
          </h6>
          <p class="text-muted small mb-3"><?= t('roles_override_desc') ?></p>

          <?php if ($isSelSuper) { ?>
            <div class="alert alert-info small mb-0"><?= t('roles_super_no_override') ?></div>
          <?php } elseif ($isSelSelf) { ?>
            <div class="alert alert-warning small mb-0"><?= t('roles_self_no_override') ?></div>
          <?php } else { ?>
            <form method="POST" action="<?= url('roles/save_override') ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="user_id" value="<?= $selUid ?>">

              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label small fw-bold"><?= t('roles_perm_required') ?></label>
                  <select name="perm_key" class="form-select" required>
                    <?php foreach ($catalog as $mKey => $mDef) { ?>
                      <optgroup label="<?= htmlspecialchars($permModLabel($mKey, (string)$mDef['label']), ENT_QUOTES, 'UTF-8') ?>">
                        <?php foreach (array_merge($mDef['crud'], $mDef['special']) as $aKey => $aLbl) { ?>
                          <?php $fullPk = "{$mKey}.{$aKey}"; ?>
                          <option value="<?= htmlspecialchars($fullPk, ENT_QUOTES, 'UTF-8') ?>">
                            <?= htmlspecialchars($permActLabel($mKey, $aKey, (string)$aLbl), ENT_QUOTES, 'UTF-8') ?>
                          </option>
                        <?php } ?>
                      </optgroup>
                    <?php } ?>
                  </select>
                </div>

                <div class="col-md-6">
                  <label class="form-label small fw-bold"><?= t('roles_effect_required') ?></label>
                  <select name="effect" class="form-select">
                    <option value="allow"><?= t('roles_effect_allow') ?></option>
                    <option value="deny"><?= t('roles_effect_deny') ?></option>
                  </select>
                </div>

                <div class="col-md-6">
                  <label class="form-label small fw-bold"><?= t('roles_expiry_label') ?></label>
                  <input type="datetime-local" name="expires_at" id="overrideExpiryInput" class="form-control" dir="ltr">
                  <div class="d-flex flex-wrap gap-1 mt-2">
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="24"><?= t('roles_24h') ?></button>
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="72"><?= t('roles_3days') ?></button>
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="168"><?= t('roles_week') ?></button>
                    <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2 small quick-exp-btn" data-hours="0"><?= t('roles_permanent') ?></button>
                  </div>
                </div>

                <div class="col-md-6">
                  <label class="form-label small fw-bold"><?= t('roles_reason_label') ?></label>
                  <input type="text" name="reason" class="form-control" placeholder="<?= t('roles_reason_placeholder') ?>">
                </div>
              </div>

              <div class="mt-3 text-start">
                <button type="submit" class="btn btn-primary px-4 fw-bold" style="border-radius: 12px;">
                  <i class="bi bi-plus-circle ms-1"></i> <?= t('roles_save_override') ?>
                </button>
              </div>
            </form>
          <?php } ?>
        </div>

        <!-- 2) جدول الاستثناءات الفردية المسجلة لهذا الموظف -->
        <div class="cardx mb-4">
          <div class="card-header d-flex justify-content-between align-items-center">
            <span class="fw-bold"><i class="bi bi-list-check text-primary ms-1"></i> <?= t('roles_user_overrides') ?></span>
            <span class="text-muted small"><?= t('roles_count') ?> <?= count($overrides) ?></span>
          </div>
          <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
              <thead>
                <tr>
                  <th><?= t('roles_col_perm') ?></th>
                  <th><?= t('roles_col_type') ?></th>
                  <th><?= t('roles_col_expiry') ?></th>
                  <th><?= t('roles_col_reason') ?></th>
                  <th class="text-center"><?= t('roles_col_revoke') ?></th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($overrides)) { ?>
                  <tr><td colspan="5" class="text-center py-3 text-muted"><?= t('roles_no_user_overrides') ?></td></tr>
                <?php } else { ?>
                  <?php foreach ($overrides as $ov) { ?>
                    <?php $expired = ((int)($ov->is_expired ?? 0) === 1); ?>
                    <tr class="<?= $expired ? 'opacity-50' : '' ?>">
                      <td>
                        <div class="fw-bold"><?= htmlspecialchars($permFullLabel((string)$ov->perm_key, (string)($ov->perm_label ?: $ov->perm_key)), ENT_QUOTES, 'UTF-8') ?></div>
                        <code class="small"><?= htmlspecialchars((string)$ov->perm_key, ENT_QUOTES, 'UTF-8') ?></code>
                      </td>
                      <td>
                        <?php if ($ov->effect === 'allow') { ?>
                          <span class="badge bg-success-subtle text-success border"><?= t('roles_allow_badge') ?></span>
                        <?php } else { ?>
                          <span class="badge bg-danger-subtle text-danger border"><?= t('roles_deny_badge') ?></span>
                        <?php } ?>
                      </td>
                      <td dir="ltr">
                        <?php if (empty($ov->expires_at)) { ?>
                          <span class="badge bg-secondary-subtle text-body border"><?= t('roles_permanent') ?></span>
                        <?php } elseif ($expired) { ?>
                          <span class="badge bg-warning text-dark"><?= t('roles_expired') ?> (<?= htmlspecialchars((string)$ov->expires_at) ?>)</span>
                        <?php } else { ?>
                          <span class="text-primary fw-bold"><?= htmlspecialchars((string)$ov->expires_at) ?></span>
                        <?php } ?>
                      </td>
                      <td><?= htmlspecialchars((string)($ov->reason ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                      <td class="text-center">
                        <form method="POST" action="<?= url('roles/revoke_override') ?>" class="d-inline"
                              onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('roles_revoke_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>);">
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
          <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold"><i class="bi bi-shield-check text-success ms-1"></i> <?= t('roles_effective_title') ?></span>
            <span class="small text-muted">
              <?= t('roles_effective_count', ['count' => count(array_filter($effective, fn($i) => !empty($i['allowed']))), 'total' => count($effective)]) ?>
              • <?= t('roles_effective_legend') ?>
            </span>
          </div>
          <div class="card-body">
            <div class="row g-3">
              <?php foreach ($catalog as $mKey => $mDef) { ?>
                <div class="col-md-6">
                  <div class="border rounded-3 p-3 h-100">
                    <div class="fw-bold small mb-2">
                      <i class="bi <?= htmlspecialchars($mDef['icon'], ENT_QUOTES, 'UTF-8') ?> text-primary ms-1"></i>
                      <?= htmlspecialchars($permModLabel($mKey, (string)$mDef['label']), ENT_QUOTES, 'UTF-8') ?>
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
                              continue;
                          }
                        ?>
                        <span class="badge <?= $badgeCls ?> small"><?= $prefix . htmlspecialchars($permActLabel($mKey, $aKey, (string)$aLbl), ENT_QUOTES, 'UTF-8') ?></span>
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
    <form method="POST" action="<?= url('roles/create_role') ?>" class="modal-content" style="border-radius: 18px;">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="modal-header">
        <h5 class="modal-title fw-bold"><?= t('roles_new_title') ?></h5>
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-bold"><?= t('roles_new_name') ?></label>
          <input type="text" name="name_ar" class="form-control" required placeholder="<?= t('roles_new_name_ph') ?>">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-bold"><?= t('roles_clone_label') ?></label>
          <select name="clone_from" class="form-select">
            <option value=""><?= t('roles_clone_empty') ?></option>
            <?php foreach ($roles as $r) { ?>
              <option value="<?= htmlspecialchars((string)$r->slug, ENT_QUOTES, 'UTF-8') ?>">
                <?= t('roles_clone_from') ?> <?= htmlspecialchars($roleDisplayName($r), ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php } ?>
          </select>
        </div>
        <div class="mb-0">
          <label class="form-label small fw-bold"><?= t('roles_desc_label') ?></label>
          <input type="text" name="description" class="form-control" placeholder="<?= t('roles_desc_ph') ?>">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('roles_cancel') ?></button>
        <button type="submit" class="btn btn-primary px-4"><?= t('roles_create') ?></button>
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
    const active = toggles.filter(t => t.checked).length;
    if (countEl) countEl.textContent = active;

    const hasDanger = toggles.some(t => t.checked && t.classList.contains('perm-danger'));
    if (dangerBox) {
      dangerBox.classList.toggle('d-none', !hasDanger);
    }

    document.querySelectorAll('tr[data-module-row]').forEach(row => {
      const rowToggles = Array.from(row.querySelectorAll('.perm-toggle'));
      const badge = row.querySelector('.row-perm-count');
      if (badge) badge.textContent = rowToggles.filter(t => t.checked).length + '/' + rowToggles.length;
      const btn = row.querySelector('.btn-row-all');
      if (btn) {
        btn.textContent = rowToggles.every(t => t.checked) ? btn.dataset.labelClear : btn.dataset.labelAll;
      }
    });
  }

  toggles.forEach(t => t.addEventListener('change', function () {
    // أي صلاحية غير العرض تحتاج العرض معها حتى تشتغل فعلياً
    if (this.checked && this.dataset.action !== 'view') {
      const row = this.closest('tr');
      const viewToggle = row ? row.querySelector('.perm-toggle[data-action="view"]') : null;
      if (viewToggle && !viewToggle.disabled) viewToggle.checked = true;
    }
    refreshStats();
  }));

  document.getElementById('matrixSearch')?.addEventListener('input', function () {
    const q = this.value.trim().toLowerCase();
    document.querySelectorAll('tr[data-module-row]').forEach(row => {
      row.style.display = (!q || (row.dataset.search || '').includes(q)) ? '' : 'none';
    });
  });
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