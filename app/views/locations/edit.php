<?php
// app/views/locations/edit.php

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$locId = (int)($data['id'] ?? 0);

$typeLabels = [
  'College'    => t('locations_type_college'),
  'Building'   => t('locations_type_building'),
  'Department' => t('locations_type_department'),
  'Lab'        => t('locations_type_lab'),
  'Classroom'  => t('locations_type_classroom'),
  'Warehouse'  => t('locations_type_warehouse'),
  'Office'     => t('locations_type_office'),
  'Other'      => t('locations_type_other'),
];

$rolePerms = $data['rolePerms'] ?? [];
$getRole = function (string $role, string $key) use ($rolePerms): int {
  return !empty($rolePerms[$role][$key]) ? 1 : 0;
};

$userPerms    = $data['userPerms'] ?? [];
$users        = $data['users'] ?? [];
$children     = $data['children'] ?? [];
$audit        = $data['audit'] ?? [];
$spareSummary = $data['spareSummary'] ?? null;
$spareStocks  = $data['spareStocks'] ?? [];
$movements    = $data['movements'] ?? [];

$sp_items = (int)($spareSummary->items_count ?? $spareSummary->total_items ?? 0);
$sp_total = (int)($spareSummary->total_qty ?? 0);
$sp_low   = (int)($spareSummary->low_count ?? 0);
$sp_zero  = (int)($spareSummary->zero_count ?? $spareSummary->out_count ?? 0);

$canManage   = function_exists('canManageLocation') ? canManageLocation($locId, 'manage') : true;
$currentType = (string)($data['type'] ?? 'Other');
$returnTo    = url('locations/edit', ['id' => $locId]);
?>

<div class="page-wrap">

  <!-- رأس الصفحة (موحّد بدون تكرار) -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-geo-alt text-primary ms-2"></i> <?= t('locations_edit_title') ?>
      </h1>
      <div class="page-sub d-flex align-items-center flex-wrap gap-2 mt-1">
        <span><?= t('locations_editing_you') ?> <strong><?= h($data['name_ar'] ?? '') ?></strong></span>
        <span class="badgex info"><?= h($typeLabels[$currentType] ?? $currentType) ?></span>
      </div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= url('locations/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('locations_back_to_tree') ?>
      </a>
    </div>
  </div>

  <?php
    if (function_exists('flash')) {
      flash('location_msg');
      flash('part_message');
      flash('access_denied');
    }
  ?>

  <div class="row g-3">

    <!-- العمود الأيمن: بيانات الموقع + قطع الغيار + التوابع + السجل -->
    <div class="col-12 col-lg-7">

      <!-- بيانات الموقع -->
      <div class="cardx">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-info-circle text-primary"></i>
          <span><?= t('locations_basic_data') ?></span>
        </div>

        <div class="cardx-body">
          <form method="post" action="<?= url('locations/edit', ['id' => $locId]) ?>" autocomplete="off">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="save_location" value="1">

            <div class="row g-3">
              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('locations_name_ar') ?> <span class="text-danger">*</span></label>
                <input class="form-control input-soft" name="name_ar"
                       value="<?= h($data['name_ar'] ?? '') ?>" required>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('locations_name_en_optional') ?></label>
                <input class="form-control input-soft ltr-input" name="name_en"
                       value="<?= h($data['name_en'] ?? '') ?>" placeholder="<?= t('locations_name_en_placeholder_edit') ?>">
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('locations_type_label') ?></label>
                <select class="form-select select-soft" name="type">
                  <?php foreach ($typeLabels as $val => $label): ?>
                    <option value="<?= h($val) ?>" <?= ($currentType === $val) ? 'selected' : '' ?>>
                      <?= h($label) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('locations_parent_label') ?></label>
                <select class="form-select select-soft" name="parent_id">
                  <option value=""><?= t('locations_parent_none') ?></option>
                  <?php foreach (($data['locations'] ?? []) as $l): ?>
                    <?php if ((int)$l->id === $locId) continue; ?>
                    <option value="<?= (int)$l->id ?>" <?= ((string)($data['parent_id'] ?? '') === (string)$l->id) ? 'selected' : '' ?>>
                      <?= h($l->name_ar ?? t('locations_fallback', ['id' => $l->id])) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
                <div class="help"><?= t('locations_parent_top_hint') ?></div>
              </div>
            </div>

            <div class="mt-3 pt-3 border-top">
              <button class="btn btn-primary btn-soft" type="submit">
                <i class="bi bi-check2-circle ms-1"></i> <?= t('locations_save_data') ?>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- قطع الغيار في هذا الموقع -->
      <div class="cardx mt-3">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-box-seam text-primary"></i>
            <span><?= t('locations_spare_title') ?></span>
          </div>

          <?php if (!empty($data['spare_location_allowed'])): ?>
            <a class="btn btn-sm btn-primary btn-soft no-print"
               href="<?= url('spareparts/add', ['location_id' => $locId]) ?>">
              <i class="bi bi-plus-lg ms-1"></i> <?= t('locations_add_spare') ?>
            </a>
          <?php endif; ?>
        </div>

        <div class="cardx-body">
          <!-- ملخص مخزون الموقع -->
          <div class="row g-2 mb-3">
            <div class="col-6 col-sm-3">
              <div class="stat-tile">
                <div class="td-muted small fw-semibold"><?= t('locations_spare_total_items') ?></div>
                <div class="fs-5 fw-bold mt-1" dir="ltr"><?= $sp_items ?></div>
              </div>
            </div>
            <div class="col-6 col-sm-3">
              <div class="stat-tile">
                <div class="td-muted small fw-semibold"><?= t('locations_spare_total_qty') ?></div>
                <div class="fs-5 fw-bold mt-1 text-primary" dir="ltr"><?= $sp_total ?></div>
              </div>
            </div>
            <div class="col-6 col-sm-3">
              <div class="stat-tile">
                <div class="td-muted small fw-semibold"><?= t('locations_spare_below_min') ?></div>
                <div class="fs-5 fw-bold mt-1 text-warning" dir="ltr"><?= $sp_low ?></div>
              </div>
            </div>
            <div class="col-6 col-sm-3">
              <div class="stat-tile">
                <div class="td-muted small fw-semibold"><?= t('locations_spare_out_zero') ?></div>
                <div class="fs-5 fw-bold mt-1 text-danger" dir="ltr"><?= $sp_zero ?></div>
              </div>
            </div>
          </div>

          <?php if (empty($spareStocks)): ?>
            <div class="text-center td-muted py-4">
              <i class="bi bi-box-seam fs-2 d-block mb-2 opacity-50"></i>
              <?= t('locations_spare_empty') ?>
            </div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm table-hover tablex align-middle mb-0">
                <thead>
                  <tr>
                    <th>#</th>
                    <th><?= t('locations_col_part') ?></th>
                    <th><?= t('locations_col_qty') ?></th>
                    <th><?= t('locations_col_min') ?></th>
                    <th><?= t('locations_col_status') ?></th>
                    <th class="text-center no-print"><?= t('locations_col_quick_actions') ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php $i = 1; foreach ($spareStocks as $sp): ?>
                    <?php
                      $pid  = (int)($sp->spare_part_id ?? $sp->id ?? 0);
                      $name = (string)($sp->name ?? '—');
                      $pn   = (string)($sp->part_number ?? '');
                      $qty  = (int)($sp->quantity ?? 0);
                      $min  = (int)($sp->min_quantity ?? 0);

                      if ($qty <= 0) {
                        $stCls = 'danger'; $stLbl = t('locations_spare_status_out');
                      } elseif ($qty <= $min) {
                        $stCls = 'warn';   $stLbl = t('locations_spare_below_min');
                      } else {
                        $stCls = 'ok';     $stLbl = t('locations_spare_status_available');
                      }
                    ?>
                    <tr>
                      <td class="td-muted small" dir="ltr"><?= $i++ ?></td>
                      <td>
                        <div class="fw-bold"><?= h($name) ?></div>
                        <?php if ($pn !== ''): ?>
                          <div class="small td-muted" dir="ltr">PN: <?= h($pn) ?></div>
                        <?php endif; ?>
                      </td>
                      <td dir="ltr" class="fw-bold"><?= $qty ?></td>
                      <td dir="ltr" class="td-muted"><?= $min ?></td>
                      <td>
                        <span class="badgex <?= $stCls ?>"><?= $stLbl ?></span>
                      </td>
                      <td class="text-center text-nowrap no-print">
                        <div class="d-inline-flex gap-1 align-items-center">
                          <!-- توريد +1 -->
                          <form method="post" action="<?= url('spareparts/adjust') ?>" class="d-inline m-0">
                            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                            <input type="hidden" name="id" value="<?= $pid ?>">
                            <input type="hidden" name="delta" value="1">
                            <input type="hidden" name="location_id" value="<?= $locId ?>">
                            <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                            <button type="submit" class="btn btn-sm btn-success" title="<?= t('locations_spare_restock_one') ?>">
                              <i class="bi bi-plus-lg"></i>
                            </button>
                          </form>

                          <!-- صرف -1 -->
                          <form method="post" action="<?= url('spareparts/adjust') ?>" class="d-inline m-0">
                            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                            <input type="hidden" name="id" value="<?= $pid ?>">
                            <input type="hidden" name="delta" value="-1">
                            <input type="hidden" name="location_id" value="<?= $locId ?>">
                            <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                            <button type="submit" class="btn btn-sm btn-warning text-dark" title="<?= t('locations_spare_issue_one') ?>">
                              <i class="bi bi-dash-lg"></i>
                            </button>
                          </form>

                          <!-- تعديل -->
                          <a class="icon-btn text-primary" href="<?= url('spareparts/edit', ['id' => $pid]) ?>" title="<?= t('locations_edit_action') ?>">
                            <i class="bi bi-pencil"></i>
                          </a>

                          <!-- حذف -->
                          <form method="post" action="<?= url('spareparts/delete') ?>" class="d-inline m-0"
                                onsubmit="return confirm(<?= json_encode(t('locations_spare_delete_confirm'), JSON_UNESCAPED_UNICODE) ?>);">
                            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                            <input type="hidden" name="id" value="<?= $pid ?>">
                            <input type="hidden" name="return_to" value="<?= h($returnTo) ?>">
                            <button type="submit" class="icon-btn text-danger" title="<?= t('locations_delete_action') ?>">
                              <i class="bi bi-trash"></i>
                            </button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- سجل الحركات على هذا الموقع -->
      <div class="cardx mt-3">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-arrow-left-right text-primary"></i>
            <span><?= t('locations_movements_title') ?></span>
          </div>
          <span class="td-muted small"><?= t('locations_movements_last20') ?></span>
        </div>

        <div class="cardx-body p-0">
          <?php if (empty($movements)): ?>
            <div class="p-4 text-center td-muted"><?= t('locations_movements_empty') ?></div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm table-hover tablex align-middle mb-0">
                <thead>
                  <tr>
                    <th>#</th>
                    <th><?= t('locations_col_part') ?></th>
                    <th><?= t('locations_col_movement') ?></th>
                    <th><?= t('locations_col_qty') ?></th>
                    <th><?= t('locations_col_user') ?></th>
                    <th><?= t('locations_col_time') ?></th>
                    <th><?= t('locations_col_note') ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($movements as $m): ?>
                    <?php
                      $delta    = (int)($m->delta ?? 0);
                      $isIn     = $delta > 0;
                      $qtyAbs   = abs($delta);
                      $userName = trim((string)($m->user_name ?? ''));
                      $username = trim((string)($m->username ?? ''));
                      $who      = $userName !== '' ? $userName : ($username !== '' ? $username : t('locations_unknown_user'));
                    ?>
                    <tr>
                      <td class="td-muted small" dir="ltr"><?= (int)($m->id ?? 0) ?></td>
                      <td class="fw-bold"><?= h($m->part_name ?? '—') ?></td>
                      <td>
                        <?php if ($isIn): ?>
                          <span class="badgex ok"><?= t('locations_movement_in') ?></span>
                        <?php else: ?>
                          <span class="badgex warn"><?= t('locations_movement_out') ?></span>
                        <?php endif; ?>
                      </td>
                      <td class="fw-bold <?= $isIn ? 'text-success' : 'text-warning' ?>" dir="ltr">
                        <?= ($isIn ? '+' : '-') . $qtyAbs ?>
                      </td>
                      <td class="td-muted text-nowrap"><?= h($who) ?></td>
                      <td class="td-muted small text-nowrap" dir="ltr"><?= h($m->created_at ?? '—') ?></td>
                      <td class="td-muted small"><?= h($m->note ?? '') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- المواقع التابعة -->
      <div class="cardx mt-3">
        <div class="card-header d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-layers text-primary"></i>
            <span><?= t('locations_children_title') ?></span>
          </div>
          <span class="badgex muted"><?= count($children) ?></span>
        </div>

        <div class="cardx-body">
          <?php if (empty($children)): ?>
            <div class="td-muted text-center py-2"><?= t('locations_children_empty') ?></div>
          <?php else: ?>
            <div class="d-flex flex-column gap-2">
              <?php foreach ($children as $c): ?>
                <a class="stat-tile d-flex justify-content-between align-items-center text-decoration-none text-reset"
                   href="<?= url('locations/edit', ['id' => (int)$c->id]) ?>">
                  <div>
                    <div class="fw-bold"><?= h($c->name_ar ?? '') ?></div>
                    <div class="td-muted small"><?= h($typeLabels[$c->type ?? ''] ?? ($c->type ?? '')) ?></div>
                  </div>
                  <i class="bi bi-chevron-left td-muted"></i>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <div class="help mt-2">
            <i class="bi bi-info-circle ms-1"></i> <?= t('locations_children_hint') ?>
          </div>
        </div>
      </div>

      <!-- سجل آخر التعديلات -->
      <div class="cardx mt-3">
        <div class="card-header d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-clock-history text-primary"></i>
            <span><?= t('locations_audit_title') ?></span>
          </div>
          <span class="td-muted small"><?= t('locations_audit_last20') ?></span>
        </div>

        <div class="cardx-body p-0">
          <?php if (empty($audit)): ?>
            <div class="p-4 text-center td-muted"><?= t('locations_audit_empty') ?></div>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm table-hover tablex mb-0">
                <thead>
                  <tr>
                    <th><?= t('locations_col_time') ?></th>
                    <th><?= t('locations_col_user') ?></th>
                    <th><?= t('locations_col_action') ?></th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($audit as $a): ?>
                    <?php $who = (string)($a->name ?? $a->user_name ?? $a->username ?? $a->user_username ?? '—'); ?>
                    <tr>
                      <td class="td-muted small text-nowrap" dir="ltr"><?= h($a->created_at ?? '—') ?></td>
                      <td class="fw-semibold text-nowrap"><?= h($who) ?></td>
                      <td><?= h($a->action ?? '') ?></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <!-- العمود الأيسر: صلاحيات إدارة الموقع -->
    <div class="col-12 col-lg-5">
      <div class="cardx">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-shield-lock text-primary"></i>
          <span><?= t('locations_perms_title') ?></span>
        </div>

        <div class="cardx-body">
          <?php if (!$canManage): ?>
            <div class="alert alert-warning mb-0">
              <i class="bi bi-exclamation-triangle ms-1"></i> <?= t('locations_perms_no_access') ?>
            </div>
          <?php else: ?>
            <div class="help mt-0 mb-3">
              <?= t('locations_perms_hint') ?>
            </div>

            <form method="post" action="<?= url('locations/edit', ['id' => $locId]) ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="save_permissions" value="1">

              <div class="mb-3">
                <div class="fw-bold mb-2"><?= t('locations_perms_by_role') ?></div>

                <?php
                  $rolesUI = [
                    'manager' => t('locations_role_manager_label'),
                    'user'    => t('locations_role_user_label'),
                  ];
                  foreach ($rolesUI as $role => $label):
                ?>
                  <div class="perm-role-box">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                      <div class="fw-bold"><?= h($label) ?></div>
                                          </div>

                    <div class="row g-2">
                      <div class="col-6">
                        <label class="form-check">
                          <input class="form-check-input" type="checkbox" name="role_<?= $role ?>_manage" <?= $getRole($role, 'can_manage') ? 'checked' : '' ?>>
                          <span class="form-check-label small"><?= t('locations_perm_manage') ?></span>
                        </label>
                      </div>
                      <div class="col-6">
                        <label class="form-check">
                          <input class="form-check-input" type="checkbox" name="role_<?= $role ?>_add" <?= $getRole($role, 'can_add_children') ? 'checked' : '' ?>>
                          <span class="form-check-label small"><?= t('locations_perm_add_children') ?></span>
                        </label>
                      </div>
                      <div class="col-6">
                        <label class="form-check">
                          <input class="form-check-input" type="checkbox" name="role_<?= $role ?>_edit" <?= $getRole($role, 'can_edit') ? 'checked' : '' ?>>
                          <span class="form-check-label small"><?= t('locations_edit_action') ?></span>
                        </label>
                      </div>
                      <div class="col-6">
                        <label class="form-check">
                          <input class="form-check-input" type="checkbox" name="role_<?= $role ?>_delete" <?= $getRole($role, 'can_delete') ? 'checked' : '' ?>>
                          <span class="form-check-label small"><?= t('locations_delete_action') ?></span>
                        </label>
                      </div>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>

              <hr class="my-3">

              <div class="fw-bold mb-2"><?= t('locations_perms_user_title') ?></div>
              <div class="row g-2 align-items-end">
                <div class="col-12">
                  <label class="form-label fw-bold small"><?= t('locations_perms_choose_user_label') ?></label>
                  <select class="form-select select-soft" name="target_user_id">
                    <option value=""><?= t('locations_perms_choose_user') ?></option>
                    <?php foreach ($users as $u): ?>
                      <?php
                        $uLabel  = (string)($u->name ?? $u->username ?? $u->email ?? t('locations_user_fallback', ['id' => $u->id]));
                        $roleTxt = !empty($u->role) ? roleDisplayName($u->role) : '';
                      ?>
                      <option value="<?= (int)$u->id ?>">
                        <?= h($uLabel) ?><?= $roleTxt !== '' ? ' — ' . h($roleTxt) : '' ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>

                <div class="col-6">
                  <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="user_manage">
                    <span class="form-check-label small"><?= t('locations_perm_manage') ?></span>
                  </label>
                </div>
                <div class="col-6">
                  <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="user_add">
                    <span class="form-check-label small"><?= t('locations_perm_add_children') ?></span>
                  </label>
                </div>
                <div class="col-6">
                  <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="user_edit">
                    <span class="form-check-label small"><?= t('locations_edit_action') ?></span>
                  </label>
                </div>
                <div class="col-6">
                  <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="user_delete">
                    <span class="form-check-label small"><?= t('locations_delete_action') ?></span>
                  </label>
                </div>
              </div>

              <div class="mt-3">
                <button class="btn btn-primary btn-soft w-100" type="submit">
                  <i class="bi bi-check2-circle ms-1"></i> <?= t('locations_perms_save') ?>
                </button>
              </div>

              <hr class="my-3">

              <div class="fw-bold mb-2"><?= t('locations_perms_custom_title') ?></div>

              <?php if (empty($userPerms)): ?>
                <div class="td-muted small"><?= t('locations_perms_custom_empty') ?></div>
              <?php else: ?>
                <div class="table-responsive">
                  <table class="table table-sm table-hover tablex align-middle mb-0">
                    <thead>
                      <tr>
                        <th><?= t('locations_col_user') ?></th>
                        <th class="text-center" title="<?= t('locations_perm_manage') ?>"><?= t('locations_perms_col_manage') ?></th>
                        <th class="text-center" title="<?= t('locations_perms_col_add_title') ?>"><?= t('locations_perms_col_add') ?></th>
                        <th class="text-center" title="<?= t('locations_edit_action') ?>"><?= t('locations_edit_action') ?></th>
                        <th class="text-center" title="<?= t('locations_delete_action') ?>"><?= t('locations_delete_action') ?></th>
                        <th class="text-center"></th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($userPerms as $p): ?>
                        <?php
                          $pName = (string)($p->name ?? $p->username ?? $p->email ?? t('locations_user_fallback', ['id' => $p->user_id]));
                          $pSub  = (string)($p->email ?? $p->username ?? '');
                          $permIcon = function ($v): string {
                            return !empty($v)
                              ? '<i class="bi bi-check-circle-fill text-success"></i>'
                              : '<i class="bi bi-dash td-muted opacity-50"></i>';
                          };
                        ?>
                        <tr>
                          <td>
                            <div class="fw-bold small"><?= h($pName) ?></div>
                            <?php if ($pSub !== ''): ?>
                              <div class="td-muted" style="font-size: 11px;" dir="ltr"><?= h($pSub) ?></div>
                            <?php endif; ?>
                          </td>
                          <td class="text-center"><?= $permIcon($p->can_manage ?? 0) ?></td>
                          <td class="text-center"><?= $permIcon($p->can_add_children ?? 0) ?></td>
                          <td class="text-center"><?= $permIcon($p->can_edit ?? 0) ?></td>
                          <td class="text-center"><?= $permIcon($p->can_delete ?? 0) ?></td>
                          <td class="text-center">
                            <button class="icon-btn text-danger"
                                    type="submit"
                                    name="remove_user_id"
                                    value="<?= (int)$p->user_id ?>"
                                    title="<?= t('locations_perms_remove_title') ?>"
                                    onclick="return confirm(<?= json_encode(t('locations_perms_remove_confirm'), JSON_UNESCAPED_UNICODE) ?>);">
                              <i class="bi bi-trash"></i>
                            </button>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>

            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>

  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>