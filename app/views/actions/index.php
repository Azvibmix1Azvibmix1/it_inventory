<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$actions = $data['actions'] ?? [];
$filters = $data['filters'] ?? [];
$mod     = (string)($filters['module'] ?? ($_GET['module'] ?? ''));
$act     = (string)($filters['action_type'] ?? ($_GET['action_type'] ?? ''));
$q       = (string)($filters['q'] ?? ($_GET['q'] ?? ''));
$dFrom   = (string)($filters['date_from'] ?? ($_GET['date_from'] ?? ''));
$dTo     = (string)($filters['date_to'] ?? ($_GET['date_to'] ?? ''));

$viewMode = (($data['view_mode'] ?? 'timeline') === 'table') ? 'table' : 'timeline';
$period   = (string)($data['period'] ?? 'all');
$filterUsers = $data['users'] ?? [];
$selectedUser = (string)($filters['user_id'] ?? ($_GET['user_id'] ?? ''));

$pagination = $data['pagination'] ?? ['page' => 1, 'perPage' => 25, 'total' => count($actions), 'pages' => 1];
$pageNum = max(1, (int)($pagination['page'] ?? 1));
$pages   = max(1, (int)($pagination['pages'] ?? 1));
$total   = (int)($pagination['total'] ?? count($actions));

if (!function_exists('buildActionsUrl')) {
  function buildActionsUrl(array $overrides = []): string {
    $base = $_GET ?? [];
    // page اسم المسار من إعادة الكتابة بالروابط النظيفة، مو رقم الصفحة؛
    // لو بقى بالرابط يضيع التنقل فعلياً (نفس إصلاح التذاكر)
    unset($base['page']);
    foreach ($overrides as $k => $v) { $base[$k] = $v; }
    foreach ($base as $k => $v) {
      if ($v === '' || $v === null) { unset($base[$k]); }
    }
    if (function_exists('url')) {
      return url('actions/index', $base);
    }
    return url('actions/index', $base);
  }
}

$moduleLabels = [
    'spare_parts' => [t('actions_mod_spare_parts'), 'bg-warning-subtle text-warning-emphasis border'],
    'assets'      => [t('actions_mod_assets'), 'bg-primary-subtle text-primary border'],
    'tickets'     => [t('actions_mod_tickets'), 'bg-info-subtle text-info-emphasis border'],
    'locations'   => [t('actions_mod_locations'), 'bg-secondary-subtle text-body border'],
    'users'       => [t('actions_mod_users'), 'bg-dark-subtle text-body border'],
    'settings'    => [t('actions_mod_settings'), 'bg-danger-subtle text-danger border'],
    'roles'       => [t('actions_mod_roles'), 'bg-danger-subtle text-danger border'],
    'licenses'    => [t('actions_mod_licenses'), 'bg-info-subtle text-info-emphasis border'],
    'labs'        => [t('actions_mod_labs'), 'bg-success-subtle text-success border'],
    'classrooms'  => [t('actions_mod_classrooms'), 'bg-info-subtle text-info-emphasis border'],
    'stocktake'   => [t('actions_mod_stocktake'), 'bg-warning-subtle text-warning-emphasis border'],
    'import'      => [t('actions_mod_import'), 'bg-secondary-subtle text-body border'],
    'inventory'   => [t('actions_mod_inventory'), 'bg-success-subtle text-success border'],
    'inspections' => [t('actions_mod_inspections'), 'bg-primary-subtle text-primary border'],
    'bookings'    => [t('actions_mod_bookings'), 'bg-info-subtle text-info-emphasis border'],
    'archive'     => [t('actions_mod_archive'), 'bg-secondary-subtle text-body border'],
    'reports'     => [t('actions_mod_reports'), 'bg-info-subtle text-info-emphasis border'],
];

$actionLabels = [
    'create'   => [t('actions_type_create'), 'bg-success-subtle text-success border'],
    'update'   => [t('actions_type_update'), 'bg-primary-subtle text-primary border'],
    'delete'   => [t('actions_type_delete'), 'bg-danger-subtle text-danger border'],
    'transfer' => [t('actions_type_transfer'), 'bg-info-subtle text-info-emphasis border'],
    'in'       => [t('actions_type_in'), 'bg-success-subtle text-success border'],
    'out'      => [t('actions_type_out'), 'bg-warning-subtle text-warning-emphasis border'],
    'export'   => [t('actions_type_export'), 'bg-secondary-subtle text-body border'],
    'finish'   => [t('actions_type_finish'), 'bg-success-subtle text-success border'],
    'import'   => [t('actions_type_import'), 'bg-info-subtle text-info-emphasis border'],
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-clock-history text-primary ms-2"></i><?= $viewMode === 'timeline' ? t('activity_title') : t('actions_title') ?>
    </h3>
    <p class="text-muted small mb-0"><?= $viewMode === 'timeline' ? t('activity_subtitle') : t('actions_subtitle') ?></p>
  </div>
  <div class="btn-group no-print" role="group" aria-label="<?= t('activity_title') ?>">
    <a href="<?= htmlspecialchars(buildActionsUrl(['view' => 'timeline', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>"
       class="btn btn-sm <?= $viewMode === 'timeline' ? 'btn-primary' : 'btn-light border' ?>">
      <i class="bi bi-list-timeline ms-1"></i><?= t('activity_view_timeline') ?>
    </a>
    <a href="<?= htmlspecialchars(buildActionsUrl(['view' => 'table', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>"
       class="btn btn-sm <?= $viewMode === 'table' ? 'btn-primary' : 'btn-light border' ?>">
      <i class="bi bi-table ms-1"></i><?= t('activity_view_table') ?>
    </a>
  </div>
</div>

<!-- الفلاتر: الظاهر قليل (فترة/موظف/قسم) والباقي مطوي -->
<div class="cardx p-3 mb-4 no-print">
  <form method="GET" action="<?= htmlspecialchars(function_exists('url') ? url('actions/index') : 'index.php', ENT_QUOTES, 'UTF-8') ?>">
    <?php if (!function_exists('url') || (function_exists('prettyUrlsEnabled') && !prettyUrlsEnabled())): ?>
      <input type="hidden" name="page" value="actions/index">
    <?php endif; ?>
    <input type="hidden" name="p" value="1">
    <input type="hidden" name="view" value="<?= $viewMode ?>">

    <div class="row g-2 align-items-end">
      <div class="col-6 col-md-3">
        <label class="form-label small fw-bold"><?= t('activity_period') ?></label>
        <select name="period" class="form-select" onchange="if(this.value==='custom'){document.getElementById('activityMoreFilters').open=true;}">
          <?php foreach (['all', 'today', 'week', 'month', 'custom'] as $pk): ?>
            <option value="<?= $pk ?>" <?= $period === $pk ? 'selected' : '' ?>><?= t('activity_period_' . $pk) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-6 col-md-3">
        <label class="form-label small fw-bold"><?= t('activity_user') ?></label>
        <select name="user_id" class="form-select">
          <option value=""><?= t('activity_all_users') ?></option>
          <?php foreach ($filterUsers as $fu): ?>
            <?php $fuId = (string)(is_object($fu) ? ($fu->id ?? '') : ($fu['id'] ?? '')); ?>
            <?php $fuName = (string)(is_object($fu) ? ($fu->name ?? '') : ($fu['name'] ?? '')); ?>
            <?php if ($fuId !== ''): ?>
              <option value="<?= htmlspecialchars($fuId, ENT_QUOTES, 'UTF-8') ?>" <?= $selectedUser === $fuId ? 'selected' : '' ?>><?= htmlspecialchars($fuName, ENT_QUOTES, 'UTF-8') ?></option>
            <?php endif; ?>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-6 col-md-3">
        <label class="form-label small fw-bold"><?= t('actions_module') ?></label>
        <select name="module" class="form-select">
          <option value=""><?= t('actions_all_modules') ?></option>
          <?php foreach ($moduleLabels as $k => $info) { ?>
            <option value="<?= $k ?>" <?= $mod === $k ? 'selected' : '' ?>><?= $info[0] ?></option>
          <?php } ?>
        </select>
      </div>

      <div class="col-6 col-md-3 d-flex gap-1">
        <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-search ms-1"></i><?= t('actions_apply') ?></button>
        <a href="<?= htmlspecialchars(buildActionsUrl(['q' => '', 'module' => '', 'action_type' => '', 'user_id' => '', 'period' => '', 'date_from' => '', 'date_to' => '', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-light border" title="<?= t('actions_clear') ?>"><i class="bi bi-x-lg"></i></a>
      </div>
    </div>

    <details class="mt-2" id="activityMoreFilters" <?= ($q !== '' || $act !== '' || $period === 'custom') ? 'open' : '' ?>>
      <summary class="small fw-bold text-muted" style="cursor:pointer;"><?= t('activity_more_filters') ?></summary>
      <div class="row g-2 align-items-end mt-1">
        <div class="col-md-3">
          <label class="form-label small fw-bold"><?= t('actions_search') ?></label>
          <input type="text" name="q" class="form-control"
                 value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="<?= t('actions_search_ph') ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-bold"><?= t('actions_type') ?></label>
          <select name="action_type" class="form-select">
            <option value=""><?= t('actions_all_types') ?></option>
            <?php foreach ($actionLabels as $k => $info) { ?>
              <option value="<?= $k ?>" <?= $act === $k ? 'selected' : '' ?>><?= $info[0] ?></option>
            <?php } ?>
          </select>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label small fw-bold"><?= t('actions_date_from') ?></label>
          <input type="date" name="date_from" class="form-control" value="<?= $period === 'custom' ? htmlspecialchars($dFrom, ENT_QUOTES, 'UTF-8') : '' ?>">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label small fw-bold"><?= t('actions_date_to') ?></label>
          <input type="date" name="date_to" class="form-control" value="<?= $period === 'custom' ? htmlspecialchars($dTo, ENT_QUOTES, 'UTF-8') : '' ?>">
        </div>
      </div>
    </details>
  </form>
</div>

<!-- السجل: خط زمني أو جدول، نفس البيانات والفلاتر والتنقل -->
<div class="cardx">
  <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
    <span class="fw-bold"><i class="bi bi-shield-check text-primary ms-1"></i> <?= $viewMode === 'timeline' ? t('activity_title') : t('actions_log_title') ?></span>
    <span class="d-flex align-items-center gap-2">
      <span class="text-muted small"><?= t('actions_records_count') ?> <?= $total ?></span>
      <?php if ($viewMode === 'timeline'): ?>
        <a href="<?= htmlspecialchars(buildActionsUrl(['view' => 'table', 'p' => 1]), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
          <?= t('dash_view_all') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
        </a>
      <?php endif; ?>
    </span>
  </div>

  <?php if ($viewMode === 'timeline'): ?>
  <div class="p-3">
    <?php $timelineRows = $actions; $timelineCompact = false; require APPROOT . '/views/actions/_timeline_items.php'; ?>
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead>
        <tr>
          <th class="text-nowrap"><?= t('actions_col_datetime') ?></th>
          <th><?= t('actions_col_module') ?></th>
          <th><?= t('actions_col_action') ?></th>
          <th><?= t('actions_col_item') ?></th>
          <th><?= t('actions_col_location') ?></th>
          <th><?= t('actions_col_details') ?></th>
          <th class="text-center"><?= t('actions_col_diff') ?></th>
          <th><?= t('actions_col_user') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($actions)) { ?>
          <tr>
            <td colspan="8" class="text-center py-5 text-muted">
              <i class="bi bi-journal-text fs-1 d-block mb-2 opacity-50"></i>
              <?= t('actions_empty') ?>
            </td>
          </tr>
        <?php } else { ?>
          <?php foreach ($actions as $row) { ?>
            <?php
              $mKey   = (string)($row->module ?? '');
              $aKey   = (string)($row->action_type ?? '');
              $mBadge = $moduleLabels[$mKey] ?? [$mKey ?: t('actions_general'), 'bg-secondary-subtle text-body border'];
              $aBadge = $actionLabels[$aKey] ?? [$aKey ?: t('actions_movement'), 'bg-secondary-subtle text-body border'];

              $hasDiff = !empty($row->before_data) && !empty($row->after_data);
            ?>
            <tr>
              <td class="text-nowrap text-muted" dir="ltr"><?= htmlspecialchars((string)($row->created_at ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="badge <?= $mBadge[1] ?>"><?= htmlspecialchars($mBadge[0]) ?></span></td>
              <td><span class="badge <?= $aBadge[1] ?>"><?= htmlspecialchars($aBadge[0]) ?></span></td>
              <td class="fw-bold"><?= htmlspecialchars(renamedDepartmentNamesInText((string)($row->item_name ?? '-')), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-muted"><?= htmlspecialchars((string)($row->location_name ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?php if ($row->qty_before !== null && $row->qty_after !== null) { ?>
                  <span class="badge bg-body-tertiary text-body border ms-1" dir="ltr">
                    <?= (int)$row->qty_before ?> ➔ <?= (int)$row->qty_after ?>
                  </span>
                <?php } ?>
                <span><?= htmlspecialchars(function_exists('normalizeTicketDepartmentCodesInText') ? normalizeTicketDepartmentCodesInText((string)($row->note ?? '-')) : (string)($row->note ?? '-'), ENT_QUOTES, 'UTF-8') ?></span>
              </td>
              <td class="text-center">
                <?php if ($hasDiff) { ?>
                  <button type="button"
                          class="btn btn-sm btn-outline-primary btn-diff-view"
                          style="border-radius: 10px;"
                          data-item="<?= htmlspecialchars(renamedDepartmentNamesInText((string)($row->item_name ?? '')), ENT_QUOTES, 'UTF-8') ?>"
                          data-user="<?= htmlspecialchars((string)($row->user_name ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                          data-time="<?= htmlspecialchars((string)($row->created_at ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                          data-before="<?= htmlspecialchars((string)$row->before_data, ENT_QUOTES, 'UTF-8') ?>"
                          data-after="<?= htmlspecialchars((string)$row->after_data, ENT_QUOTES, 'UTF-8') ?>">
                    <i class="bi bi-arrow-left-right ms-1"></i> <?= t('actions_before_after') ?>
                  </button>
                <?php } else { ?>
                  <span class="text-muted opacity-50">—</span>
                <?php } ?>
              </td>
              <td class="fw-semibold"><?= htmlspecialchars((string)($row->user_name ?? t('actions_system')), ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <!-- التنقل بين الصفحات -->
  <div class="card-header border-top d-flex align-items-center justify-content-between flex-wrap gap-2 no-print">
    <div class="text-muted fw-bold small">
      <?= t('actions_pagination', ['total' => $total, 'page' => $pageNum, 'pages' => $pages]) ?>
    </div>
    <div class="d-flex gap-2">
      <?php if ($pageNum <= 1): ?>
        <span class="btn btn-light border btn-sm disabled actions-page-btn" aria-disabled="true">
          <i class="bi bi-chevron-right ms-1"></i> <?= t('actions_prev') ?>
        </span>
      <?php else: ?>
        <a class="btn btn-light border btn-sm actions-page-btn"
           href="<?= htmlspecialchars(buildActionsUrl(['p' => $pageNum - 1]), ENT_QUOTES, 'UTF-8') ?>" rel="prev">
          <i class="bi bi-chevron-right ms-1"></i> <?= t('actions_prev') ?>
        </a>
      <?php endif; ?>
      <?php if ($pageNum >= $pages): ?>
        <span class="btn btn-light border btn-sm disabled actions-page-btn" aria-disabled="true">
          <?= t('actions_next') ?> <i class="bi bi-chevron-left me-1"></i>
        </span>
      <?php else: ?>
        <a class="btn btn-light border btn-sm actions-page-btn"
           href="<?= htmlspecialchars(buildActionsUrl(['p' => $pageNum + 1]), ENT_QUOTES, 'UTF-8') ?>" rel="next">
          <?= t('actions_next') ?> <i class="bi bi-chevron-left me-1"></i>
        </a>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- نافذة مقارنة قبل / بعد -->
<div class="modal fade" id="diffModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content shadow-lg" style="border-radius: 16px;">
      <div class="modal-header">
        <div>
          <h5 class="modal-title fw-bold mb-0"><i class="bi bi-arrow-left-right text-primary ms-1"></i> <?= t('actions_diff_title') ?></h5>
          <div class="small text-muted" id="diffMeta"></div>
        </div>
        <button type="button" class="btn-close ms-0 me-auto" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body">
        <div id="diffSummary" class="d-flex flex-wrap gap-2 mb-3"></div>
        <div id="diffLists" class="row g-3"></div>
        <div class="table-responsive mt-3" id="diffTableWrap">
          <table class="table table-bordered align-middle mb-0 small">
            <thead>
              <tr>
                <th style="width: 26%;"><?= t('actions_diff_field') ?></th>
                <th style="width: 37%;" class="text-danger"><?= t('actions_before') ?></th>
                <th style="width: 37%;" class="text-success"><?= t('actions_after') ?></th>
              </tr>
            </thead>
            <tbody id="diffTableBody"></tbody>
          </table>
        </div>
      </div>

      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('actions_close') ?></button>
      </div>
    </div>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const modalEl = document.getElementById('diffModal');
  const tbodyEl = document.getElementById('diffTableBody');
  const metaEl  = document.getElementById('diffMeta');
  if (!modalEl || !tbodyEl) return;

  if (modalEl.parentElement !== document.body) {
    document.body.appendChild(modalEl);
  }

  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, m => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[m]));
  }

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.btn-diff-view');
    if (!btn) return;

    const item   = btn.getAttribute('data-item') || '';
    const user   = btn.getAttribute('data-user') || '';
    const time   = btn.getAttribute('data-time') || '';
    let before   = {};
    let after    = {};

    try { before = JSON.parse(btn.getAttribute('data-before') || '{}'); } catch (err) {}
    try { after  = JSON.parse(btn.getAttribute('data-after') || '{}'); } catch (err) {}

    const L = <?= json_encode([
      'by' => t('actions_by'), 'none' => t('actions_none'),
      'addedKey' => t('actions_added'), 'removedKey' => t('actions_removed'),
      'permCountKey' => t('actions_perm_count'),
      'before' => t('actions_before'), 'after' => t('actions_after'),
      'addedCount' => t('actions_added_count'), 'removedCount' => t('actions_removed_count'),
      'noPermChange' => t('actions_no_perm_change'),
      'addedPerms' => t('actions_added_perms'), 'removedPerms' => t('actions_removed_perms'),
      'fieldsChanged' => t('actions_fields_changed'), 'noChanges' => t('actions_no_changes'),
    ], JSON_UNESCAPED_UNICODE) ?>;

    metaEl.textContent = `${item} — ${L.by} ${user} (${time})`;

    const keys = Array.from(new Set([...Object.keys(before), ...Object.keys(after)]))
      .filter(k => !k.startsWith('_') && !['المضافة', 'المسحوبة', L.addedKey, L.removedKey].includes(k));

    const permLabels = <?= json_encode([
      'assets.view' => t('actions_perm_assets_view'),
      'assets.create' => t('actions_perm_assets_create'),
      'assets.edit' => t('actions_perm_assets_edit'),
      'assets.delete' => t('actions_perm_assets_delete'),
      'assets.assign' => t('actions_perm_assets_assign'),
      'tickets.view' => t('actions_perm_tickets_view'),
      'tickets.create' => t('actions_perm_tickets_create'),
      'tickets.edit' => t('actions_perm_tickets_edit'),
      'tickets.delete' => t('actions_perm_tickets_delete'),
      'tickets.assign' => t('actions_perm_tickets_assign'),
      'spare_parts.view' => t('actions_perm_spare_parts_view'),
      'spare_parts.create' => t('actions_perm_spare_parts_create'),
      'spare_parts.edit' => t('actions_perm_spare_parts_edit'),
      'spare_parts.delete' => t('actions_perm_spare_parts_delete'),
      'spare_parts.adjust' => t('actions_perm_spare_parts_adjust'),
      'licenses.view' => t('actions_perm_licenses_view'),
      'licenses.create' => t('actions_perm_licenses_create'),
      'licenses.edit' => t('actions_perm_licenses_edit'),
      'licenses.delete' => t('actions_perm_licenses_delete'),
      'licenses.assign' => t('actions_perm_licenses_assign'),
      'labs.view' => t('actions_perm_labs_view'),
      'labs.create' => t('actions_perm_labs_create'),
      'labs.edit' => t('actions_perm_labs_edit'),
      'labs.delete' => t('actions_perm_labs_delete'),
      'classrooms.view' => t('actions_perm_classrooms_view'),
      'classrooms.create' => t('actions_perm_classrooms_create'),
      'classrooms.edit' => t('actions_perm_classrooms_edit'),
      'classrooms.delete' => t('actions_perm_classrooms_delete'),
      'stocktake.view' => t('actions_perm_stocktake_view'),
      'stocktake.create' => t('actions_perm_stocktake_create'),
      'stocktake.edit' => t('actions_perm_stocktake_edit'),
      'stocktake.delete' => t('actions_perm_stocktake_delete'),
      'stocktake.complete' => t('actions_perm_stocktake_complete'),
      'import.view' => t('actions_perm_import_view'),
      'import.create' => t('actions_perm_import_create'),
      'import.commit' => t('actions_perm_import_commit'),
      'reports.view' => t('actions_perm_reports_view'),
      'reports.export' => t('actions_perm_reports_export'),
      'reports.create' => t('actions_perm_reports_create'),
      'locations.view' => t('actions_perm_locations_view'),
      'locations.create' => t('actions_perm_locations_create'),
      'locations.edit' => t('actions_perm_locations_edit'),
      'locations.delete' => t('actions_perm_locations_delete'),
      'users.view' => t('actions_perm_users_view'),
      'users.create' => t('actions_perm_users_create'),
      'users.edit' => t('actions_perm_users_edit'),
      'users.delete' => t('actions_perm_users_delete'),
      'settings.view' => t('actions_perm_settings_view'),
      'settings.edit' => t('actions_perm_settings_edit'),
      'settings.roles' => t('actions_perm_settings_roles'),
      'device_types.view' => t('actions_perm_device_types_view'),
      'device_types.create' => t('actions_perm_device_types_create'),
      'device_types.edit' => t('actions_perm_device_types_edit'),
      'device_types.delete' => t('actions_perm_device_types_delete'),
      'reports.actions' => t('actions_perm_reports_actions'),
      'users.requests' => t('actions_perm_users_requests'),
      'settings.backup' => t('actions_perm_settings_backup'),
    ], JSON_UNESCAPED_UNICODE) ?>;
    const splitList = v => (!v || v === 'لا يوجد' || v === L.none) ? [] : String(v).split(/[,،]/).map(x => x.trim()).filter(Boolean).map(x => permLabels[x] || x);
    const added = splitList(after['المضافة'] ?? after[L.addedKey]);
    const removed = splitList(before['المسحوبة'] ?? before[L.removedKey]);

    const summaryEl = document.getElementById('diffSummary');
    const listsEl = document.getElementById('diffLists');
    summaryEl.innerHTML = [
      (before['عدد الصلاحيات'] ?? before[L.permCountKey]) ? `<span class="badge bg-danger-subtle text-danger border">${esc(L.before)}: ${esc(before['عدد الصلاحيات'] ?? before[L.permCountKey])}</span>` : '',
      (after['عدد الصلاحيات'] ?? after[L.permCountKey]) ? `<span class="badge bg-success-subtle text-success border">${esc(L.after)}: ${esc(after['عدد الصلاحيات'] ?? after[L.permCountKey])}</span>` : '',
      added.length ? `<span class="badge bg-success">+${added.length} ${esc(L.addedCount)}</span>` : '',
      removed.length ? `<span class="badge bg-danger">-${removed.length} ${esc(L.removedCount)}</span>` : '',
      (!added.length && !removed.length) ? `<span class="badge bg-secondary-subtle text-body border">${esc(L.noPermChange)}</span>` : ''
    ].join('');

    const listCard = (title, items, cls, icon) => items.length ? `
      <div class="col-md-6"><div class="border rounded-3 p-2 h-100">
        <div class="fw-bold small mb-2 ${cls}"><i class="bi ${icon} ms-1"></i>${title} (${items.length})</div>
        <div class="d-flex flex-wrap gap-1">${items.map(i => `<span class="badge ${cls === 'text-success' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'} border">${esc(i)}</span>`).join('')}</div>
      </div></div>` : '';
    listsEl.innerHTML = listCard(L.addedPerms, added, 'text-success', 'bi-plus-circle')
                      + listCard(L.removedPerms, removed, 'text-danger', 'bi-dash-circle');

    // لباقي أقسام الموقع: بطاقة لكل حقل تغيّر، قبل بالأحمر وبعد بالأخضر
    const changed = keys.filter(k => String(before[k] ?? '') !== String(after[k] ?? ''));
    if (!added.length && !removed.length) {
      summaryEl.innerHTML = changed.length
        ? `<span class="badge bg-primary">${changed.length} ${esc(L.fieldsChanged)}</span>`
        : `<span class="badge bg-secondary-subtle text-body border">${esc(L.noChanges)}</span>`;
      listsEl.innerHTML = changed.map(k => `
        <div class="col-md-6"><div class="border rounded-3 p-2 h-100">
          <div class="fw-bold small mb-2">${esc(k)}</div>
          <div class="d-flex flex-wrap align-items-center gap-1 small">
            <span class="badge bg-danger-subtle text-danger border text-wrap text-start">${esc(before[k] ?? '—')}</span>
            <i class="bi bi-arrow-left text-muted"></i>
            <span class="badge bg-success-subtle text-success border text-wrap text-start fw-bold">${esc(after[k] ?? '—')}</span>
          </div>
        </div></div>`).join('');
    }
    document.getElementById('diffTableWrap').style.display = 'none';
    tbodyEl.innerHTML = '';

    if (window.bootstrap && bootstrap.Modal) {
      bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
  });
});
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>