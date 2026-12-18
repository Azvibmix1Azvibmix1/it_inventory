<?php
// app/views/users/show.php — بطاقة مستخدم كاملة

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$u = $data['card_user'] ?? null;
if (!$u) {
  echo '<div class="page-wrap user-card-page"><div class="alert alert-danger">' . h(t('users_card_not_found')) . '</div>'
     . '<a href="index.php?page=users/index" class="btn btn-light border btn-soft">'
     . '<i class="bi bi-arrow-right ms-1"></i> ' . h(t('users_back_to_list')) . '</a></div>';
  require_once APPROOT . '/views/layouts/footer.php';
  return;
}

$uid          = (int)($u->id ?? 0);
$name         = trim((string)($u->name ?? '')) !== '' ? (string)$u->name : (string)($u->username ?? '—');
$username     = (string)($u->username ?? '');
$email        = (string)($u->email ?? '');
$phone        = trim((string)($u->phone ?? ''));
$manager      = $data['manager'] ?? null;
$isSelf       = !empty($data['is_self']);
$isPending    = !empty($data['is_pending']);
$targetRole   = (string)($data['target_role'] ?? 'user');
$lockedUntil  = $data['locked_until'] ?? null;
$lastLogin    = $data['last_login'] ?? null;
$catalog      = $data['catalog'] ?? [];
$effective    = $data['effective']['effective'] ?? [];
$overrides    = $data['effective']['overrides'] ?? [];
$scope        = $data['scope'] ?? ['mode' => 'all', 'location_ids' => []];
$scopeLocs    = $data['scope_locations'] ?? [];
$assets       = $data['assets'] ?? [];
$ticketCounts = $data['ticket_counts'] ?? ['created' => 0, 'assigned' => 0, 'assigned_open' => 0];
$tickets      = $data['tickets'] ?? [];
$actions      = $data['actions'] ?? [];
$canEdit      = !empty($data['can_edit']);
$canDelete    = !empty($data['can_delete']);
$canRoles     = !empty($data['can_roles']);
$canRequests  = !empty($data['can_requests']);
$canPreview   = !empty($data['can_preview']);
$canQuickManage = !empty($data['can_quick_manage']);
$quickRoleOptions = isset($data['quick_role_options']) && is_array($data['quick_role_options'])
  ? $data['quick_role_options'] : [];
$active       = isset($u->is_active) ? (int)$u->is_active : 1;
$isEn         = function_exists('currentLang') && currentLang() === 'en';
$urlRoot      = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';

// اسم الدور بلغة الواجهة
$rolePresetKeys = [
  'superadmin'    => 'users_role_super_general',
  'manager'       => 'users_role_manager_it',
  'labs_manager'       => 'users_role_labs_manager',
  'classrooms_manager' => 'users_role_classrooms_manager',
  'technician'    => 'users_role_technician',
  'storekeeper'   => 'users_role_storekeeper',
  'stock_auditor' => 'users_role_stock_auditor',
  'auditor'       => 'users_role_auditor',
  'user'          => 'users_role_user_fallback',
];
$roleLabel = $quickRoleOptions[$targetRole]
  ?? (isset($rolePresetKeys[$targetRole]) ? t($rolePresetKeys[$targetRole]) : $targetRole);
if ($roleLabel === ($rolePresetKeys[$targetRole] ?? '')) {
  $roleLabel = $targetRole;
}

// الصورة الشخصية أو الحرف الأول
$publicDir = defined('APPROOT') ? dirname(APPROOT) . '/public' : '';
$avatarFile = basename((string)($u->avatar ?? ''));
$hasAvatar  = $avatarFile !== '' && $avatarFile !== 'default.png'
  && $publicDir !== '' && is_file($publicDir . '/uploads/avatars/' . $avatarFile);
$avatarSrc  = $hasAvatar
  ? $urlRoot . '/uploads/avatars/' . rawurlencode($avatarFile)
  : '';
$initial = mb_strtoupper(mb_substr(trim($name), 0, 1, 'UTF-8'), 'UTF-8');

// تسميات الصلاحيات بلغة الواجهة (نفس آلية صفحة الأدوار)
$permModLabel = function (string $modKey, string $fallback): string {
  $v = t('roles_mod_' . $modKey);
  return $v === 'roles_mod_' . $modKey ? $fallback : $v;
};
$permActLabel = function (string $modKey, string $actKey, string $fallback): string {
  $v = t('roles_act_' . $modKey . '_' . $actKey);
  return $v === 'roles_act_' . $modKey . '_' . $actKey ? $fallback : $v;
};
$permFullLabel = function (string $permKey) use ($catalog, $permModLabel, $permActLabel): string {
  $parts = explode('.', $permKey, 2);
  if (count($parts) === 2 && isset($catalog[$parts[0]])) {
    $def = $catalog[$parts[0]];
    $actFallback = $def['crud'][$parts[1]] ?? $def['special'][$parts[1]] ?? $parts[1];
    return $permModLabel($parts[0], (string)($def['label'] ?? $parts[0]))
      . ' — ' . $permActLabel($parts[0], $parts[1], (string)$actFallback);
  }
  return $permKey;
};

$visiblePermKeys = [];
foreach ($catalog as $mKey => $mDef) {
  foreach (array_merge($mDef['crud'] ?? [], $mDef['special'] ?? []) as $aKey => $aLbl) {
    $visiblePermKeys[] = $mKey . '.' . $aKey;
  }
}
$visibleEffective = array_intersect_key($effective, array_flip($visiblePermKeys));
$enabledCount = count(array_filter($visibleEffective, fn($i) => !empty($i['allowed'])));
$totalPerms   = count($visiblePermKeys);

$fmtDate = function ($v, bool $withTime = false): string {
  $v = trim((string)$v);
  if ($v === '' || $v === '0000-00-00' || $v === '0000-00-00 00:00:00') return '—';
  $ts = strtotime($v);
  return $ts === false ? $v : date($withTime ? 'Y-m-d H:i' : 'Y-m-d', $ts);
};

$assetStatusUi = function (string $s): array {
  $low = strtolower(trim($s));
  if (in_array($low, ['active', 'available', 'نشط'], true)) return ['ok', t('assets_status_active')];
  if (in_array($low, ['repair', 'maintenance', 'صيانة'], true)) return ['warn', t('assets_status_repair')];
  if (in_array($low, ['inactive', 'retired', 'غير نشط'], true)) return ['muted', t('assets_status_inactive')];
  if ($low === 'lost') return ['danger', t('assets_status_lost')];
  if ($low === 'broken') return ['danger', t('assets_status_broken')];
  return ['muted', $s !== '' ? $s : '—'];
};

$ticketStatusUi = function (string $s): array {
  $map = [
    'open'        => ['info', t('tickets_status_open')],
    'in progress' => ['warn', t('tickets_status_in_progress')],
    'resolved'    => ['ok', t('tickets_status_resolved')],
    'closed'      => ['muted', t('tickets_status_closed')],
    'escalated'   => ['danger', t('tickets_status_escalated')],
  ];
  return $map[strtolower(trim($s))] ?? ['muted', $s !== '' ? $s : '—'];
};

$moduleLabels = [
  'spare_parts' => t('actions_mod_spare_parts'),
  'assets'      => t('actions_mod_assets'),
  'tickets'     => t('actions_mod_tickets'),
  'locations'   => t('actions_mod_locations'),
  'users'       => t('actions_mod_users'),
  'settings'    => t('actions_mod_settings'),
  'roles'       => t('actions_mod_roles'),
  'licenses'    => t('actions_mod_licenses'),
  'labs'        => t('actions_mod_labs'),
  'stocktake'   => t('actions_mod_stocktake'),
  'import'      => t('actions_mod_import'),
  'inventory'   => t('actions_mod_inventory'),
];
$actionLabels = [
  'create'   => t('actions_type_create'),
  'update'   => t('actions_type_update'),
  'delete'   => t('actions_type_delete'),
  'transfer' => t('actions_type_transfer'),
  'in'       => t('actions_type_in'),
  'out'      => t('actions_type_out'),
];
?>

<style>
  @media print {
    .no-print { display: none !important; }
    .cardx { break-inside: avoid; }
  }
</style>

<div class="page-wrap user-card-page">

  <!-- رأس الصفحة -->
  <div class="page-head user-card-head no-print">
    <div>
      <h1 class="page-title">
        <i class="bi bi-person-vcard text-primary ms-2"></i> <?= h(t('users_card_title')) ?>
      </h1>
    </div>
    <div class="page-actions">
      <a class="btn btn-light border btn-soft" href="<?= h($urlRoot . '/index.php?page=users/index') ?>">
        <i class="bi bi-arrow-right ms-1"></i> <?= h(t('users_back_to_list')) ?>
      </a>
      <button type="button" class="btn btn-light border btn-soft" onclick="window.print()">
        <i class="bi bi-printer ms-1"></i> <?= h(t('users_card_print')) ?>
      </button>
    </div>
  </div>

  <?php
    if (function_exists('flash')) {
      flash('user_message');
      flash('register_success');
      flash('access_denied');
    }
  ?>

  <?php if ($isPending): ?>
    <div class="alert alert-warning d-flex flex-wrap align-items-center gap-3">
      <div class="flex-grow-1">
        <i class="bi bi-hourglass-split ms-1"></i> <?= h(t('users_card_pending_note')) ?>
      </div>
      <?php if ($canRequests): ?>
        <form method="POST" action="<?= h($urlRoot . '/index.php?page=users/approve') ?>" class="d-flex flex-wrap align-items-center gap-2 no-print">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $uid ?>">
          <label class="small fw-bold mb-0"><?= h(t('users_card_approve_role')) ?></label>
          <select name="role" class="form-select select-soft" style="width:auto">
            <option value="user"><?= h(t('users_role_user_fallback')) ?></option>
            <option value="manager"><?= h(t('users_role_manager_it')) ?></option>
            <option value="labs_manager"><?= h(t('users_role_labs_manager')) ?></option>
            <option value="classrooms_manager"><?= h(t('users_role_classrooms_manager')) ?></option>
          </select>
          <button type="submit" class="btn btn-success btn-soft">
            <i class="bi bi-check-circle ms-1"></i> <?= h(t('users_card_approve')) ?>
          </button>
        </form>
        <form method="POST" action="<?= h($urlRoot . '/index.php?page=users/reject') ?>" class="no-print"
              onsubmit="return confirm(<?= h(json_encode(t('users_card_reject') . '؟', JSON_UNESCAPED_UNICODE)) ?>);">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $uid ?>">
          <button type="submit" class="btn btn-outline-danger btn-soft">
            <i class="bi bi-x-circle ms-1"></i> <?= h(t('users_card_reject')) ?>
          </button>
        </form>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (!$isPending && $lockedUntil): ?>
    <div class="alert alert-danger">
      <i class="bi bi-lock ms-1"></i>
      <?= h(t('users_card_locked_until', ['time' => $fmtDate($lockedUntil, true)])) ?>
    </div>
  <?php endif; ?>

  <!-- الهوية والإجراءات السريعة -->
  <div class="cardx mb-3 user-identity-card">
    <div class="cardx-body">
      <div class="user-identity-top">
        <?php if ($hasAvatar): ?>
          <img src="<?= h($avatarSrc) ?>" alt="<?= h(t('users_profile_avatar_alt')) ?>"
               class="rounded-circle border" style="width:72px;height:72px;object-fit:cover">
        <?php else: ?>
          <div class="rounded-circle bg-primary-soft text-primary d-flex align-items-center justify-content-center fw-bold"
               style="width:72px;height:72px;font-size:1.8rem"><?= h($initial !== '' ? $initial : '؟') ?></div>
        <?php endif; ?>

        <div class="user-identity-main">
          <div class="h4 fw-bold mb-1 user-identity-name"><?= h($name) ?></div>
          <div class="td-muted user-identity-email" dir="ltr"><?= h($email) ?></div>
          <div class="user-identity-badges">
            <span class="badgex info"><i class="bi bi-person-badge"></i> <?= h($roleLabel) ?></span>
            <?php if ($isPending): ?>
              <span class="badgex warn"><i class="bi bi-hourglass-split"></i> <?= h(t('users_card_status_pending')) ?></span>
            <?php elseif ($active === 1): ?>
              <span class="badgex ok"><i class="bi bi-check-circle"></i> <?= h(t('users_status_active')) ?></span>
            <?php else: ?>
              <span class="badgex muted"><i class="bi bi-slash-circle"></i> <?= h(t('users_status_disabled')) ?></span>
            <?php endif; ?>
            <?php if (!$isPending && $lockedUntil): ?>
              <span class="badgex danger"><i class="bi bi-lock"></i> <?= h(t('users_card_status_locked')) ?></span>
            <?php endif; ?>
          </div>
        </div>

        <div class="no-print user-quick-wrap">
          <div class="small fw-bold td-muted mb-2"><?= h(t('users_card_quick_actions')) ?></div>
          <div class="user-quick-actions">
            <?php if ($canEdit && !$isPending): ?>
              <a class="btn btn-primary btn-soft" href="<?= h($urlRoot . '/index.php?page=users/edit&id=' . $uid) ?>">
                <i class="bi bi-pencil ms-1"></i> <?= h(t('users_card_edit')) ?>
              </a>
            <?php endif; ?>
            <?php if ($canQuickManage): ?>
              <button type="button" class="btn btn-light border btn-soft"
                      data-bs-toggle="modal" data-bs-target="#quickResetPasswordModal"
                      data-quick-reset-password
                      data-user-id="<?= $uid ?>"
                      data-user-name="<?= h($name) ?>">
                <i class="bi bi-key ms-1"></i> <?= h(t('users_card_reset_password')) ?>
              </button>
              <button type="button" class="btn btn-light border btn-soft"
                      data-bs-toggle="modal" data-bs-target="#quickChangeRoleModal"
                      data-quick-change-role
                      data-user-id="<?= $uid ?>"
                      data-user-name="<?= h($name) ?>"
                      data-current-role="<?= h($targetRole) ?>"
                      data-current-role-label="<?= h($roleLabel) ?>">
                <i class="bi bi-person-badge ms-1"></i> <?= h(t('users_quick_change_role')) ?>
              </button>
            <?php elseif ($isSelf && !$isPending): ?>
              <a class="btn btn-light border btn-soft" href="<?= h($urlRoot . '/index.php?page=users/profile') ?>">
                <i class="bi bi-key ms-1"></i> <?= h(t('users_quick_self_password')) ?>
              </a>
            <?php endif; ?>
            <?php if ($canDelete && !$isSelf && !$isPending): ?>
              <form method="POST" action="<?= h($urlRoot . '/index.php?page=users/delete') ?>" class="d-inline">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="id" value="<?= $uid ?>">
                <input type="hidden" name="return_to" value="show">
                <button type="submit"
                        class="btn <?= $active === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?> btn-soft"
                        onclick="return confirm(<?= h(json_encode($active === 1 ? t('users_disable_confirm') : t('users_enable_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
                  <i class="bi <?= $active === 1 ? 'bi-slash-circle' : 'bi-check-circle' ?> ms-1"></i>
                  <?= h($active === 1 ? t('users_card_disable') : t('users_card_enable')) ?>
                </button>
              </form>
            <?php endif; ?>
            <?php if ($canPreview): ?>
              <form method="POST" action="<?= h($urlRoot . '/index.php?page=roles/start_preview') ?>" class="d-inline"
                    onsubmit="return confirm(<?= h(json_encode(t('roles_preview_confirm', ['name' => $name]), JSON_UNESCAPED_UNICODE)) ?>);">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="user_id" value="<?= $uid ?>">
                <button type="submit" class="btn btn-light border btn-soft">
                  <i class="bi bi-eye ms-1"></i> <?= h(t('users_card_preview')) ?>
                </button>
              </form>
            <?php endif; ?>
            <?php if ($canRoles): ?>
              <a class="btn btn-light border btn-soft"
                 href="<?= h($urlRoot . '/index.php?page=roles/index&tab=users&user_id=' . $uid) ?>">
                <i class="bi bi-shield-lock ms-1"></i> <?= h(t('users_card_roles_link')) ?>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <hr>

      <div class="row g-3 small user-identity-fields">
        <div class="col-md-3 col-6 user-field">
          <div class="td-muted fw-bold"><?= h(t('users_card_username')) ?></div>
          <div dir="ltr" class="user-field-value"><?= h($username !== '' ? $username : '—') ?></div>
        </div>
        <div class="col-md-3 col-6 user-field">
          <div class="td-muted fw-bold"><?= h(t('users_card_phone')) ?></div>
          <div dir="ltr" class="user-field-value"><?= h($phone !== '' ? $phone : '—') ?></div>
        </div>
        <div class="col-md-3 col-6 user-field">
          <div class="td-muted fw-bold"><?= h(t('users_card_manager')) ?></div>
          <div>
            <?php if ($manager): ?>
              <a href="<?= h($urlRoot . '/index.php?page=users/show&id=' . (int)$manager->id) ?>">
                <?= h((string)($manager->name ?? $manager->username ?? '—')) ?>
              </a>
            <?php else: ?>
              —
            <?php endif; ?>
          </div>
        </div>
        <div class="col-md-3 col-6 user-field">
          <div class="td-muted fw-bold"><?= h(t('users_card_created')) ?></div>
          <div dir="ltr" class="user-field-value"><?= h($fmtDate($u->created_at ?? '')) ?></div>
        </div>
        <?php if ($lastLogin): ?>
          <div class="col-md-3 col-6 user-field">
            <div class="td-muted fw-bold"><?= h(t('users_card_last_login')) ?></div>
            <div dir="ltr" class="user-field-value"><?= h($fmtDate($lastLogin, true)) ?></div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- الصلاحيات الفعلية ونطاق المواقع -->
  <div class="cardx mb-3 user-permissions-card">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
      <span><i class="bi bi-shield-check text-primary ms-1"></i> <?= h(t('users_card_permissions')) ?></span>
      <span class="td-muted small fw-bold">
        <?= h(t('users_card_permissions_count', ['count' => $enabledCount, 'total' => $totalPerms])) ?>
      </span>
    </div>
    <div class="cardx-body">
      <div class="row g-3 user-perm-grid">
        <?php foreach ($catalog as $mKey => $mDef): ?>
          <?php
            $modPerms = [];
            foreach (array_merge($mDef['crud'] ?? [], $mDef['special'] ?? []) as $aKey => $aLbl) {
              $fullPk = $mKey . '.' . $aKey;
              $info = $effective[$fullPk] ?? ['allowed' => false, 'source' => 'none'];
              if (!empty($info['allowed']) || ($info['source'] ?? '') === 'override_deny') {
                $modPerms[] = [$aKey, $aLbl, $info];
              }
            }
            if (empty($modPerms)) continue;
          ?>
          <div class="col-md-6 user-perm-col">
            <div class="border rounded-3 p-3 h-100 user-perm-box">
              <div class="fw-bold small mb-2">
                <i class="bi <?= h((string)($mDef['icon'] ?? 'bi-grid')) ?> text-primary ms-1"></i>
                <?= h($permModLabel((string)$mKey, (string)($mDef['label'] ?? $mKey))) ?>
              </div>
              <div class="user-perm-badges">
                <?php foreach ($modPerms as [$aKey, $aLbl, $info]): ?>
                  <?php
                    $src = (string)($info['source'] ?? 'none');
                    if ($src === 'override_allow') {
                      $cls = 'bg-success text-white';
                      $prefix = '+ ';
                    } elseif ($src === 'override_deny') {
                      $cls = 'bg-danger text-white text-decoration-line-through';
                      $prefix = '− ';
                    } else {
                      $cls = 'bg-primary-subtle text-primary border';
                      $prefix = '';
                    }
                  ?>
                  <span class="badge <?= h($cls) ?> small">
                    <?= h($prefix . $permActLabel((string)$mKey, (string)$aKey, (string)$aLbl)) ?>
                  </span>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="small td-muted mt-3">
        <span class="badge bg-primary-subtle text-primary border small"><?= h(t('users_card_perm_from_role')) ?></span>
        <span class="badge bg-success text-white small">+ <?= h(t('users_card_perm_granted')) ?></span>
        <span class="badge bg-danger text-white small">− <?= h(t('users_card_perm_revoked')) ?></span>
      </div>

      <hr>

      <div class="fw-bold small mb-2">
        <i class="bi bi-sliders text-primary ms-1"></i> <?= h(t('users_card_overrides')) ?>
      </div>
      <?php if (empty($overrides)): ?>
        <div class="td-muted small"><?= h(t('users_card_no_overrides')) ?></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <tbody>
              <?php foreach ($overrides as $ov): ?>
                <?php $expired = ((int)($ov->is_expired ?? 0) === 1); ?>
                <tr class="<?= $expired ? 'opacity-50' : '' ?>">
                  <td class="fw-bold"><?= h($permFullLabel((string)$ov->perm_key)) ?></td>
                  <td>
                    <?php if (($ov->effect ?? '') === 'allow'): ?>
                      <span class="badge bg-success-subtle text-success border">+ <?= h(t('users_card_perm_granted')) ?></span>
                    <?php else: ?>
                      <span class="badge bg-danger-subtle text-danger border">− <?= h(t('users_card_perm_revoked')) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="text-nowrap">
                    <?php if (empty($ov->expires_at)): ?>
                      <?= h(t('users_card_perm_permanent')) ?>
                    <?php elseif ($expired): ?>
                      <span class="badge bg-warning text-dark"><?= h(t('users_card_override_expired')) ?></span>
                      <span dir="ltr"><?= h($fmtDate($ov->expires_at, true)) ?></span>
                    <?php else: ?>
                      <?= h(t('users_card_perm_until', ['date' => $fmtDate($ov->expires_at, true)])) ?>
                    <?php endif; ?>
                  </td>
                  <td class="td-muted"><?= h((string)($ov->reason ?? '') !== '' ? (string)$ov->reason : '—') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <hr>

      <div class="fw-bold small mb-2">
        <i class="bi bi-geo-alt text-primary ms-1"></i> <?= h(t('users_card_scope')) ?>
      </div>
      <?php $scopeMode = (string)($scope['mode'] ?? 'all'); ?>
      <?php if ($scopeMode === 'all'): ?>
        <div class="small"><?= h(t('users_card_scope_all')) ?></div>
      <?php elseif ($scopeMode === 'own'): ?>
        <div class="small"><?= h(t('users_card_scope_own')) ?></div>
      <?php else: ?>
        <div class="small mb-2"><?= h(t('users_card_scope_locations')) ?></div>
        <?php if (empty($scopeLocs)): ?>
          <div class="td-muted small"><?= h(t('users_card_scope_none')) ?></div>
        <?php else: ?>
          <div class="d-flex flex-wrap gap-1">
            <?php foreach ($scopeLocs as $loc): ?>
              <?php
                $locName = $isEn && trim((string)($loc->name_en ?? '')) !== ''
                  ? (string)$loc->name_en
                  : (string)($loc->name_ar ?? '—');
              ?>
              <span class="badge bg-secondary-subtle text-body border small">
                <i class="bi bi-geo-alt"></i> <?= h($locName) ?>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="row g-3 mb-3 user-card-sections">
    <!-- العهد -->
    <div class="col-lg-6">
      <div class="cardx h-100">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
          <span><i class="bi bi-pc-display text-primary ms-1"></i> <?= h(t('users_card_custody')) ?></span>
          <span class="td-muted small fw-bold">
            <?= h(t('users_card_custody_count', ['count' => count($assets)])) ?>
          </span>
        </div>
        <div class="cardx-body p-0">
          <?php if (empty($assets)): ?>
            <div class="text-center td-muted py-4 small"><?= h(t('users_card_custody_empty')) ?></div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-hover align-middle mb-0 small">
                <thead>
                  <tr>
                    <th><?= h(t('users_card_asset')) ?></th>
                    <th><?= h(t('users_card_serial')) ?></th>
                    <th><?= h(t('users_card_location')) ?></th>
                    <th><?= h(t('users_col_status')) ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($assets as $a): ?>
                    <?php
                      $assetName = trim(trim((string)($a->brand ?? '')) . ' ' . trim((string)($a->model ?? '')));
                      if ($assetName === '') $assetName = (string)($a->type ?? '—');
                      if (!empty($a->asset_tag)) $assetName .= ' (' . (string)$a->asset_tag . ')';
                      [$stCls, $stTxt] = $assetStatusUi((string)($a->status ?? ''));
                    ?>
                    <tr>
                      <td class="fw-bold">
                        <a href="<?= h($urlRoot . '/index.php?page=assets/show&id=' . (int)$a->id) ?>">
                          <?= h($assetName) ?>
                        </a>
                      </td>
                      <td class="td-muted text-nowrap" dir="ltr">
                        <?= h((string)($a->serial_no ?? ($a->serial ?? '')) !== '' ? (string)($a->serial_no ?? $a->serial) : '—') ?>
                      </td>
                      <td class="td-muted"><?= h((string)($a->location_name ?? '') !== '' ? (string)$a->location_name : '—') ?></td>
                      <td><span class="badgex <?= h($stCls) ?>"><?= h($stTxt) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- التذاكر -->
    <div class="col-lg-6">
      <div class="cardx h-100">
        <div class="card-header">
          <i class="bi bi-ticket-perforated text-primary ms-1"></i> <?= h(t('users_card_tickets')) ?>
        </div>
        <div class="cardx-body">
          <div class="row g-2 text-center mb-3">
            <div class="col-4">
              <div class="h4 fw-bold mb-0" dir="ltr"><?= (int)$ticketCounts['created'] ?></div>
              <div class="td-muted small"><?= h(t('users_card_tickets_created')) ?></div>
            </div>
            <div class="col-4">
              <div class="h4 fw-bold mb-0" dir="ltr"><?= (int)$ticketCounts['assigned'] ?></div>
              <div class="td-muted small"><?= h(t('users_card_tickets_assigned')) ?></div>
            </div>
            <div class="col-4">
              <div class="h4 fw-bold mb-0" dir="ltr"><?= (int)$ticketCounts['assigned_open'] ?></div>
              <div class="td-muted small"><?= h(t('users_card_tickets_open')) ?></div>
            </div>
          </div>

          <?php if (empty($tickets)): ?>
            <div class="text-center td-muted py-3 small"><?= h(t('users_card_tickets_empty')) ?></div>
          <?php else: ?>
            <div class="list-group list-group-flush">
              <?php foreach ($tickets as $tk): ?>
                <?php
                  [$tkCls, $tkTxt] = $ticketStatusUi((string)($tk->status ?? ''));
                  $relations = [];
                  if ((int)($tk->created_by ?? 0) === $uid) $relations[] = t('users_card_ticket_relation_created');
                  if ((int)($tk->assigned_to ?? 0) === $uid) $relations[] = t('users_card_ticket_relation_assigned');
                  if ((int)($tk->requested_for_user_id ?? 0) === $uid) $relations[] = t('users_card_ticket_relation_requested');
                ?>
                <a class="list-group-item list-group-item-action px-0"
                   href="<?= h($urlRoot . '/index.php?page=tickets/show&id=' . (int)$tk->id) ?>">
                  <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="fw-bold small flex-grow-1">
                      <?= h((string)($tk->subject ?? '—')) ?>
                      <?php if (!empty($tk->ticket_no)): ?>
                        <span class="td-muted" dir="ltr">(<?= h((string)$tk->ticket_no) ?>)</span>
                      <?php endif; ?>
                    </span>
                    <span class="badgex <?= h($tkCls) ?>"><?= h($tkTxt) ?></span>
                  </div>
                  <div class="td-muted small">
                    <?= h(implode(' • ', $relations)) ?>
                    · <span dir="ltr"><?= h($fmtDate($tk->created_at ?? '')) ?></span>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- آخر الإجراءات -->
  <div class="cardx">
    <div class="card-header">
      <i class="bi bi-clock-history text-primary ms-1"></i> <?= h(t('users_card_actions')) ?>
    </div>
    <div class="cardx-body p-0">
      <?php if (empty($actions)): ?>
        <div class="text-center td-muted py-4 small"><?= h(t('users_card_actions_empty')) ?></div>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0 small">
            <tbody>
              <?php foreach ($actions as $act): ?>
                <tr>
                  <td class="text-nowrap td-muted" dir="ltr">
                    <?= h($fmtDate($act->created_at ?? '', true)) ?>
                  </td>
                  <td class="text-nowrap">
                    <span class="badge bg-secondary-subtle text-body border small">
                      <?= h($moduleLabels[(string)($act->module ?? '')] ?? (string)($act->module ?? '—')) ?>
                    </span>
                    <span class="badge bg-primary-subtle text-primary border small">
                      <?= h($actionLabels[(string)($act->action_type ?? '')] ?? (string)($act->action_type ?? '—')) ?>
                    </span>
                  </td>
                  <td>
                    <div class="fw-bold"><?= h((string)($act->item_name ?? '') !== '' ? (string)$act->item_name : '—') ?></div>
                    <?php if (trim((string)($act->note ?? '')) !== ''): ?>
                      <div class="td-muted small"><?= h((string)$act->note) ?></div>
                    <?php endif; ?>
                    <?php if ((int)($act->user_id ?? 0) !== $uid && trim((string)($act->user_name ?? '')) !== ''): ?>
                      <div class="td-muted small">
                        <?= h(t('users_card_action_by', ['name' => (string)$act->user_name])) ?>
                      </div>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<?php if ($canQuickManage): ?>
  <?php
    $qaRoleOptions = $quickRoleOptions;
    $qaReturnTo = 'show';
    $qaReturnQuery = '';
    $qaUrlRoot = $urlRoot;
    require APPROOT . '/views/users/quick_actions.php';
  ?>
<?php endif; ?>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
