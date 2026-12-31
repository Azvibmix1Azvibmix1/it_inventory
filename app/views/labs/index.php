<?php require APPROOT . '/views/layouts/header.php'; ?>
<?php
if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
    require_once APPROOT . '/models/DeviceSpec.php';
}
?>

<?php
$byCampus  = $data['by_campus'] ?? [];
$groupsByLab = $data['groups_by_lab'] ?? [];
$canTicket = function_exists('can') ? can('tickets.create') : false;
// زر «التفاصيل» اللي يفتح صف التفاصيل بنفس الصفحة
$expandToggleHtml = function (string $targetId): string {
    return '<button type="button" class="btn btn-sm btn-light border expand-toggle no-print" data-tour="labs-expand"'
        . ' aria-expanded="false" aria-controls="' . $targetId . '"'
        . ' data-label-show="' . htmlspecialchars(t('expand_details'), ENT_QUOTES, 'UTF-8') . '"'
        . ' data-label-hide="' . htmlspecialchars(t('expand_hide_details'), ENT_QUOTES, 'UTF-8') . '">'
        . '<i class="bi bi-chevron-down expand-chevron" aria-hidden="true"></i> '
        . '<span class="expand-toggle-label">' . htmlspecialchars(t('expand_details'), ENT_QUOTES, 'UTF-8') . '</span>'
        . '</button>';
};
$campuses  = $data['campuses'] ?? [];
$q         = (string)($data['q'] ?? '');
$campus    = (string)($data['campus'] ?? '');
$totals    = $data['totals'] ?? ['labs' => 0, 'devices' => 0, 'monitors' => 0, 'groups' => 0];
$locations = $data['locations'] ?? [];
$preview   = $data['preview'] ?? null;
$canCreate = function_exists('can') ? can('labs.create') : false;
$canEdit   = function_exists('can') ? can('labs.edit') : false;
$canDelete = function_exists('can') ? can('labs.delete') : false;
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-easel2 text-primary"></i> <?= t('labs_title') ?></h1>
      <div class="page-sub"><?= t('labs_subtitle') ?></div>
    </div>
    <div class="page-actions">
      <?= function_exists('guidedTourHtml') ? guidedTourHtml('labs') : '' ?>
      <?php $exportParams = array_filter(['q' => $q, 'campus' => $campus], fn($v) => $v !== ''); ?>
      <?php
        $labsPrintLabel = t('labs_print');
        if ($labsPrintLabel === 'labs_print') $labsPrintLabel = 'طباعة كشف المعامل';
      ?>
      <?php if (!function_exists('can') || can('reports.export')): ?>
      <a href="<?= htmlspecialchars(url('labs/print', $exportParams), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-light border">
        <i class="bi bi-printer"></i> <?= htmlspecialchars($labsPrintLabel, ENT_QUOTES, 'UTF-8') ?>
      </a>
      <?php endif; ?>
      <?php if (!function_exists('can') || can('reports.export')): ?>
      <a href="<?= htmlspecialchars(url('labs/export_excel', $exportParams), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-success">
        <i class="bi bi-file-earmark-excel"></i> <?= t('labs_export_excel') ?>
      </a>
      <?php endif; ?>
      <?php if ($canCreate): ?>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#labsImportModal">
          <i class="bi bi-file-earmark-spreadsheet"></i> <?= t('labs_import') ?>
        </button>
        <button type="button" class="btn btn-primary" data-tour="labs-add" data-bs-toggle="modal" data-bs-target="#labFormModal">
          <i class="bi bi-plus-lg"></i> <?= t('labs_add') ?>
        </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('labs_msg'); } ?>

  <?php if ($preview): $st = $preview['stats'] ?? []; ?>
    <div class="cardx p-3 mb-4 border-warning" id="labs-import-preview">
      <h5 class="fw-bold mb-2"><i class="bi bi-eye text-warning"></i> <?= t('labs_import_preview_title') ?></h5>
      <p class="small text-muted mb-3">
        <?= t('labs_import_preview_desc', [
            'file' => htmlspecialchars((string)($preview['file_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
            'new_labs' => (int)($st['new_labs'] ?? 0), 'upd_labs' => (int)($st['upd_labs'] ?? 0),
            'new_groups' => (int)($st['new_groups'] ?? 0), 'upd_groups' => (int)($st['upd_groups'] ?? 0),
            'devices' => (int)($st['devices'] ?? 0), 'monitors' => (int)($st['monitors'] ?? 0),
            'skipped' => (int)($st['skipped'] ?? 0),
        ]) ?>
      </p>
      <div class="table-responsive mb-3">
        <table class="table table-sm align-middle mb-0">
          <thead><tr>
            <th><?= t('labs_campus') ?></th><th><?= t('labs_kpi_labs') ?></th>
            <th><?= t('labs_groups') ?></th><th><?= t('labs_kpi_devices') ?></th>
            <th><?= t('labs_kpi_monitors') ?></th><th><?= t('labs_skipped') ?></th>
          </tr></thead>
          <tbody>
            <?php foreach (($preview['sheets'] ?? []) as $s): ?>
              <tr>
                <td><?= htmlspecialchars((string)$s['campus'], ENT_QUOTES, 'UTF-8') ?>
                  <?php if (!empty($s['no_header'])): ?>
                    <span class="badge bg-danger-subtle text-danger border"><?= t('labs_no_header') ?></span>
                  <?php endif; ?>
                </td>
                <td><?= (int)$s['labs'] ?></td><td><?= (int)$s['groups'] ?></td>
                <td><?= (int)($s['devices'] ?? 0) ?></td><td><?= (int)($s['monitors'] ?? 0) ?></td>
                <td><?= (int)$s['skipped'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (!empty($preview['skipped_details'])): ?>
        <div class="alert alert-warning py-2 px-3 mb-3">
          <div class="fw-bold small mb-1"><?= t('labs_skipped_details_title') ?></div>
          <ul class="small mb-0 ps-3">
            <?php foreach ($preview['skipped_details'] as $d): ?>
              <li><?= htmlspecialchars((string)($d['sheet'] ?? ''), ENT_QUOTES, 'UTF-8') ?><?php if ((int)($d['row'] ?? 0) > 0): ?> — <?= t('labs_skipped_row', ['row' => (int)$d['row']]) ?><?php endif; ?>: <?= t('labs_skip_reason_' . (string)($d['reason'] ?? '')) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <div class="d-flex flex-wrap gap-2">
        <form method="POST" action="<?= url('labs/import_commit') ?>">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> <?= t('labs_import_commit') ?></button>
        </form>
        <form method="POST" action="<?= url('labs/import_clear') ?>">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn btn-light border"><?= t('labs_cancel') ?></button>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <div class="row g-3 mb-4">
    <?php foreach ([
        ['labs_kpi_labs', $totals['labs'], 'bi-easel2', 'text-primary'],
        ['labs_kpi_device_types', $totals['device_types'] ?? 0, 'bi-pc-display', 'text-success'],
        ['labs_kpi_monitors', $totals['monitors'], 'bi-display', 'text-info'],
        ['labs_kpi_groups', $totals['groups'], 'bi-collection', 'text-warning'],
    ] as [$key, $val, $icon, $cls]): ?>
      <div class="col-6 col-lg-3">
        <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between h-100">
          <div>
            <div class="small fw-bold <?= $cls ?> mb-1"><?= t($key) ?></div>
            <div class="h2 fw-bold mb-0" dir="ltr"><?= (int)$val ?></div>
          </div>
          <div class="icon-circle bg-primary-soft"><i class="bi <?= $icon ?>"></i></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="cardx p-3 mb-4 no-print">
    <form method="GET" action="<?= url('labs/index') ?>" class="row g-2 align-items-center">

      <div class="col-md-5">
        <input type="text" name="q" class="form-control" data-tour="labs-search" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="<?= t('labs_search_placeholder') ?>">
      </div>
      <div class="col-md-4">
        <select name="campus" class="form-select">
          <option value=""><?= t('labs_all_campuses') ?></option>
          <?php foreach ($campuses as $c): ?>
            <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= $campus === $c ? 'selected' : '' ?>>
              <?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-grow-1"><?= t('labs_apply') ?></button>
        <a href="<?= url('labs/index') ?>" class="btn btn-light border"><?= t('labs_clear') ?></a>
      </div>
    </form>
  </div>

  <?php $groupFilterActive = $q !== '' || $campus !== ''; ?>
  <?php if (!empty($byCampus)): ?>
    <div class="tree-toolbar no-print">
      <span class="small text-muted"><i class="bi bi-diagram-3"></i> <?= t('labs_group_hint') ?></span>
      <span class="d-flex gap-2">
        <button class="btn btn-sm btn-light border" type="button" data-lab-groups="open">
          <i class="bi bi-arrows-expand"></i> <?= t('locations_expand_all') ?>
        </button>
        <button class="btn btn-sm btn-light border" type="button" data-lab-groups="close">
          <i class="bi bi-arrows-collapse"></i> <?= t('locations_collapse_all') ?>
        </button>
      </span>
    </div>
  <?php endif; ?>
  <?php if (empty($byCampus)): ?>
    <div class="cardx p-5 text-center text-muted">
      <i class="bi bi-easel2 fs-1 d-block mb-2 opacity-50"></i>
      <?= t('labs_empty') ?>
    </div>
  <?php else: ?>
    <?php $campusIndex = 0; ?>
    <?php foreach ($byCampus as $campusName => $block): $campusIndex++; $campusId = 'labCampus' . $campusIndex; ?>
      <section class="cardx mb-4 classroom-campus-group tree-campus">
        <div class="tree-campus-head">
          <button type="button" class="btn btn-link text-decoration-none text-reset p-0 classroom-group-toggle tree-toggle-btn"
                  data-bs-toggle="collapse" data-bs-target="#<?= $campusId ?>"
                  aria-expanded="<?= $groupFilterActive ? 'true' : 'false' ?>" aria-controls="<?= $campusId ?>"
                  title="<?= t('labs_toggle_campus') ?>">
            <i class="bi bi-chevron-down classroom-group-chevron tree-chevron" aria-hidden="true"></i>
            <span class="tree-icon-box"><i class="bi bi-bank text-primary"></i></span>
            <span class="tree-name"><?= htmlspecialchars((string)$campusName, ENT_QUOTES, 'UTF-8') ?></span>
          </button>
          <span class="tree-badges">
            <span class="badgex info"><i class="bi bi-pc-display"></i> <?= t('locations_labs_count', ['count' => count($block['labs'])]) ?></span>
            <span class="badgex ok"><i class="bi bi-hdd-stack"></i> <?= t('tree_devices_count', ['count' => (int)($block['devices'] ?? 0)]) ?></span>
            <span class="badgex muted"><i class="bi bi-display"></i> <?= t('tree_monitors_count', ['count' => (int)($block['monitors'] ?? 0)]) ?></span>
          </span>
        </div>
        <div id="<?= $campusId ?>" class="collapse<?= $groupFilterActive ? ' show' : '' ?> classroom-group-body tree-body">
          <?php $buildingIndex = 0; ?>
          <?php foreach (($block['buildings'] ?? []) as $buildingName => $buildingBlock): $buildingIndex++; $buildingId = $campusId . 'Building' . $buildingIndex; $buildingOpen = $groupFilterActive; ?>
            <div class="classroom-building-group tree-building">
              <div class="classroom-building-head tree-building-head">
                <button type="button" class="btn btn-link text-decoration-none text-reset p-0 classroom-group-toggle tree-toggle-btn"
                        data-bs-toggle="collapse" data-bs-target="#<?= $buildingId ?>"
                        aria-expanded="<?= $buildingOpen ? 'true' : 'false' ?>" aria-controls="<?= $buildingId ?>"
                        title="<?= t('labs_toggle_building') ?>">
                  <i class="bi bi-chevron-down classroom-group-chevron tree-chevron" aria-hidden="true"></i>
                  <span class="tree-icon-box tree-icon-box-sm"><i class="bi bi-buildings text-primary"></i></span>
                  <span class="tree-name"><?= htmlspecialchars((string)$buildingName, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
                <span class="tree-badges">
                  <span class="badgex info"><i class="bi bi-pc-display"></i> <?= t('locations_labs_count', ['count' => count($buildingBlock['labs'])]) ?></span>
                  <span class="badgex ok"><i class="bi bi-hdd-stack"></i> <?= t('tree_devices_count', ['count' => (int)($buildingBlock['devices'] ?? 0)]) ?></span>
                  <span class="badgex muted"><i class="bi bi-display"></i> <?= t('tree_monitors_count', ['count' => (int)($buildingBlock['monitors'] ?? 0)]) ?></span>
                </span>
              </div>
              <div id="<?= $buildingId ?>" class="collapse<?= $buildingOpen ? ' show' : '' ?> classroom-group-body tree-building-body">
        <div class="table-responsive tree-child-wrap">
          <table class="table table-hover align-middle mb-0">
            <thead><tr>
              <th><?= t('labs_col_lab') ?></th>
              <th><?= t('labs_groups') ?></th>
              <th><?= t('labs_kpi_devices') ?></th>
              <th><?= t('labs_kpi_monitors') ?></th>
              <th class="text-center no-print"><?= t('labs_actions') ?></th>
            </tr></thead>
            <tbody>
              <?php foreach ($buildingBlock['labs'] as $lab): ?>
                <tr>
                  <td>
                    <a class="fw-bold text-decoration-none tree-child-name" href="<?= url('labs/show', ['id' => (int)$lab->id]) ?>">
                      <i class="bi bi-pc-display text-primary"></i> <?= htmlspecialchars((string)($lab->display_name ?? $lab->name), ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <?php if (!empty($lab->building_name)): ?>
                      <div class="small text-muted"><i class="bi bi-buildings"></i> <?= htmlspecialchars((string)$lab->building_name, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= (int)$lab->groups_count ?></td>
                  <td><span class="badgex ok"><?= (int)$lab->devices_total ?></span></td>
                  <td><span class="badgex info"><?= (int)$lab->monitors_total ?></span></td>
                  <td class="text-center text-nowrap no-print">
                    <?= $expandToggleHtml('lab-detail-' . (int)$lab->id) ?>
                    <a href="<?= url('labs/show', ['id' => (int)$lab->id]) ?>" class="btn btn-sm btn-outline-primary" data-tour="labs-open">
                      <i class="bi bi-eye"></i> <?= t('labs_view') ?>
                    </a>
                    <?php if ($canEdit): ?>
                      <button type="button" class="btn btn-sm btn-light border" title="<?= t('labs_edit') ?>"
                              data-bs-toggle="modal" data-bs-target="#labFormModal"
                              data-lab-id="<?= (int)$lab->id ?>"
                              data-lab-name="<?= htmlspecialchars((string)$lab->name, ENT_QUOTES, 'UTF-8') ?>"
                              data-lab-campus="<?= htmlspecialchars((string)$lab->campus, ENT_QUOTES, 'UTF-8') ?>"
                              data-lab-location="<?= (int)($lab->location_id ?? 0) ?>"
                              data-lab-notes="<?= htmlspecialchars((string)($lab->notes ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                        <i class="bi bi-pencil"></i>
                      </button>
                    <?php endif; ?>
                    <?php if ($canDelete): ?>
                      <form method="POST" action="<?= url('labs/delete') ?>" class="d-inline"
                            onsubmit="return confirm('<?= t('labs_delete_confirm') ?>')">
                        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                        <input type="hidden" name="id" value="<?= (int)$lab->id ?>">
                        <button type="submit" class="btn btn-sm btn-light border text-danger" title="<?= t('labs_delete') ?>">
                          <i class="bi bi-trash"></i>
                        </button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
                <?php
                  $labGroups = $groupsByLab[(int)$lab->id] ?? [];
                  $labUpdated = (string)($lab->updated_at ?? '');
                  foreach ($labGroups as $g) {
                      if ((string)($g->updated_at ?? '') > $labUpdated) {
                          $labUpdated = (string)$g->updated_at;
                      }
                  }
                ?>
                <tr class="expand-detail no-print" id="lab-detail-<?= (int)$lab->id ?>" hidden>
                  <td colspan="5" class="expand-detail-cell">
                    <div class="expand-detail-inner">
                      <dl class="expand-meta">
                        <div><dt><?= t('labs_campus') ?></dt>
                             <dd><?= htmlspecialchars((string)($lab->campus ?: t('labs_no_campus')), ENT_QUOTES, 'UTF-8') ?></dd></div>
                        <div><dt><?= t('labs_location') ?></dt>
                             <dd><?= htmlspecialchars((string)($lab->location_name ?: t('labs_no_location')), ENT_QUOTES, 'UTF-8') ?></dd></div>
                        <div><dt><?= t('labs_kpi_devices') ?></dt><dd><?= (int)$lab->devices_total ?></dd></div>
                        <div><dt><?= t('labs_kpi_monitors') ?></dt><dd><?= (int)$lab->monitors_total ?></dd></div>
                        <div><dt><?= t('expand_last_update') ?></dt>
                             <dd dir="ltr" class="text-end"><?= $labUpdated !== '' ? htmlspecialchars(substr($labUpdated, 0, 16), ENT_QUOTES, 'UTF-8') : '—' ?></dd></div>
                      </dl>
                      <div class="expand-section-title"><?= t('labs_groups') ?> (<?= count($labGroups) ?>)</div>
                      <?php if (empty($labGroups)): ?>
                        <div class="small text-muted"><?= t('labs_groups_empty') ?></div>
                      <?php else: ?>
                        <?php foreach ($labGroups as $g): ?>
                          <?php
                            $specParts = array_filter(
                                [$g->cpu, $g->gpu, $g->ram, $g->storage, $g->psu, $g->os, $g->network, $g->windows],
                                fn($v) => trim((string)$v) !== ''
                            );
                          ?>
                          <div class="expand-line">
                            <span class="expand-line-main"><?= htmlspecialchars((string)($g->device_type ?: '—'), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierBadgeHtml')): ?>
                              <?= DeviceSpec::tierBadgeHtml($g) ?>
                            <?php endif; ?>
                            <span class="badge bg-success-subtle text-success border">
                              <?= (int)$g->device_count ?> <?= t('labs_f_device_count') ?>
                            </span>
                            <?php if ((int)$g->monitor_count > 0): ?>
                              <span class="badge bg-info-subtle text-info border">
                                <?= (int)$g->monitor_count ?> <?= htmlspecialchars((string)($g->monitor_type ?: t('labs_kpi_monitors')), ENT_QUOTES, 'UTF-8') ?>
                              </span>
                            <?php endif; ?>
                            <?php if (!empty($g->upgrade_status)): ?>
                              <span class="badge bg-warning-subtle text-warning-emphasis border">
                                <?= t('labs_f_upgrade') ?>: <?= htmlspecialchars((string)$g->upgrade_status, ENT_QUOTES, 'UTF-8') ?>
                              </span>
                            <?php endif; ?>
                            <?php if ($specParts): ?>
                              <span class="expand-line-sub"><?= htmlspecialchars(implode(' · ', $specParts), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                            <?php if (!empty($g->software) || !empty($g->notes)): ?>
                              <span class="expand-line-sub"><?= htmlspecialchars(trim((string)($g->software ?? '') . ' ' . (string)($g->notes ?? '')), ENT_QUOTES, 'UTF-8') ?></span>
                            <?php endif; ?>
                          </div>
                        <?php endforeach; ?>
                      <?php endif; ?>
                      <?php if (!empty($lab->notes)): ?>
                        <div class="small text-muted mt-2">
                          <span class="fw-bold"><?= t('labs_notes') ?>:</span>
                          <?= nl2br(htmlspecialchars((string)$lab->notes, ENT_QUOTES, 'UTF-8')) ?>
                        </div>
                      <?php endif; ?>
                      <div class="expand-actions">
                        <a href="<?= url('labs/show', ['id' => (int)$lab->id]) ?>" class="btn btn-sm btn-outline-primary">
                          <i class="bi bi-eye"></i> <?= t('labs_open_full') ?>
                        </a>
                        <?php if ($canTicket): ?>
                          <a href="<?= url('tickets/add', ['lab_id' => (int)$lab->id]) ?>" class="btn btn-sm btn-outline-warning">
                            <i class="bi bi-ticket-perforated"></i> <?= t('tickets_lab_ticket') ?>
                          </a>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
    <script>
    // لو Bootstrap ما حمّل، السهم نفسه يفتح/يسكّر بدون مكتبة.
    document.querySelectorAll('.classroom-group-toggle[data-bs-target]').forEach(function (toggle) {
      toggle.addEventListener('click', function () {
        if (window.bootstrap && bootstrap.Collapse) return;
        var el = document.querySelector(toggle.getAttribute('data-bs-target'));
        if (!el) return;
        var open = !el.classList.contains('show');
        el.classList.toggle('show', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    });
    document.querySelectorAll('[data-lab-groups]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var open = btn.getAttribute('data-lab-groups') === 'open';
        document.querySelectorAll('.classroom-campus-group .classroom-group-body').forEach(function (el) {
          if (!window.bootstrap || !bootstrap.Collapse) {
            el.classList.toggle('show', open);
            return;
          }
          var c = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
          if (open) { c.show(); } else { c.hide(); }
        });
        document.querySelectorAll('.classroom-campus-group .classroom-group-toggle').forEach(function (toggle) {
          toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
      });
    });
    </script>
  <?php endif; ?>
</div>

<?php if ($canCreate || $canEdit): ?>
<div class="modal fade" id="labFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= url('labs/save') ?>" class="modal-content">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="id" id="labFormId" value="0">
      <div class="modal-header">
        <h5 class="modal-title" id="labFormTitle"><?= t('labs_add') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('labs_close') ?>"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-bold"><?= t('labs_col_lab') ?> *</label>
          <input type="text" name="name" id="labFormName" class="form-control" required maxlength="190">
        </div>
        <div class="mb-3">
          <label class="form-label fw-bold"><?= t('labs_campus') ?></label>
          <input type="text" name="campus" id="labFormCampus" class="form-control" maxlength="190" list="labsCampusList">
          <datalist id="labsCampusList">
            <?php foreach ($campuses as $c): ?><option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>"><?php endforeach; ?>
          </datalist>
        </div>
        <div class="mb-3">
          <div class="alert alert-light border small mb-0">
            <i class="bi bi-geo-alt text-primary"></i> <?= t('labs_location_auto') ?>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label fw-bold"><?= t('labs_notes') ?></label>
          <textarea name="notes" id="labFormNotes" class="form-control" rows="2"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('labs_cancel') ?></button>
        <button type="submit" class="btn btn-primary"><?= t('labs_save') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
document.getElementById('labFormModal')?.addEventListener('show.bs.modal', function (e) {
  var b = e.relatedTarget;
  var isEdit = b && b.dataset.labId;
  document.getElementById('labFormId').value = isEdit ? b.dataset.labId : 0;
  document.getElementById('labFormName').value = isEdit ? (b.dataset.labName || '') : '';
  document.getElementById('labFormCampus').value = isEdit ? (b.dataset.labCampus || '') : '';
  document.getElementById('labFormNotes').value = isEdit ? (b.dataset.labNotes || '') : '';
  document.getElementById('labFormTitle').textContent = isEdit ? '<?= t('labs_edit') ?>' : '<?= t('labs_add') ?>';
});
</script>
<?php endif; ?>

<?php if ($canCreate): ?>
<div class="modal fade" id="labsImportModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= url('labs/import_preview') ?>" enctype="multipart/form-data" class="modal-content">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="modal-header">
        <h5 class="modal-title"><?= t('labs_import_title') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('labs_close') ?>"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted"><?= t('labs_import_desc') ?></p>
        <input type="file" name="labs_file" class="form-control" accept=".xlsx" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('labs_cancel') ?></button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> <?= t('labs_import_preview_btn') ?></button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canCreate && !empty($_GET['open_import'])): ?>
<script>
// وصول من تحذير «ملف معامل» باستيراد الأصول: افتح مودال الاستيراد مباشرة
window.addEventListener('load', function () {
  var el = document.getElementById('labsImportModal');
  if (el && window.bootstrap && bootstrap.Modal) {
    bootstrap.Modal.getOrCreateInstance(el).show();
  }
});
</script>
<?php endif; ?>


<?php if ($canCreate && !empty($_GET['add'])): ?>
<script>
// وصول من إجراء «إضافة» بلوحة التحكم: افتح مودال الإضافة مباشرة
window.addEventListener('load', function () {
  var el = document.getElementById('labFormModal');
  if (el && window.bootstrap && bootstrap.Modal) {
    bootstrap.Modal.getOrCreateInstance(el).show();
  }
});
</script>
<?php endif; ?>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
