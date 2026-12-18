<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$byCampus  = $data['by_campus'] ?? [];
$campuses  = $data['campuses'] ?? [];
$q         = (string)($data['q'] ?? '');
$campus    = (string)($data['campus'] ?? '');
$readiness = (string)($data['readiness'] ?? '');
$totals    = $data['totals'] ?? ['rooms' => 0, 'ready_rooms' => 0, 'items' => 0,
                                 'maintenance' => 0, 'missing' => 0, 'damaged' => 0,
                                 'working' => 0, 'readiness' => 0];
$preview   = $data['preview'] ?? null;
$canCreate = function_exists('can') ? can('classrooms.create') : false;
$canEdit   = function_exists('can') ? can('classrooms.edit') : false;
$canDelete = function_exists('can') ? can('classrooms.delete') : false;
$canExport = !function_exists('can') || can('reports.export');
$exportQs  = http_build_query(array_filter(
    ['q' => $q, 'campus' => $campus, 'readiness' => $readiness],
    fn($v) => $v !== ''
));
$exportSuffix = $exportQs !== '' ? '&' . htmlspecialchars($exportQs, ENT_QUOTES, 'UTF-8') : '';
$readinessBadge = function (int $pct, int $itemsTotal): string {
    if ($itemsTotal === 0) {
        return '<span class="badge bg-secondary-subtle text-secondary border">'
            . htmlspecialchars(t('classrooms_readiness_empty'), ENT_QUOTES, 'UTF-8') . '</span>';
    }
    $cls = $pct >= 90 ? 'bg-success-subtle text-success'
        : ($pct >= 60 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger');
    return '<span class="badge ' . $cls . ' border" dir="ltr">' . $pct . '%</span>';
};
$roomIssuesHtml = function ($room): string {
    $issues = [];
    if ((int)$room->maintenance_items > 0) {
        $issues[] = t('classrooms_issue_maintenance', ['count' => (int)$room->maintenance_items]);
    }
    if ((int)$room->missing_items > 0) {
        $issues[] = t('classrooms_issue_missing', ['count' => (int)$room->missing_items]);
    }
    if ((int)$room->damaged_items > 0) {
        $issues[] = t('classrooms_issue_damaged', ['count' => (int)$room->damaged_items]);
    }
    return $issues
        ? '<span class="text-danger fw-bold">' . htmlspecialchars(implode(' · ', $issues), ENT_QUOTES, 'UTF-8') . '</span>'
        : '<span class="text-muted">-</span>';
};
$roomActionsHtml = function ($room) use ($canEdit, $canDelete): string {
    ob_start(); ?>
    <a href="index.php?page=classrooms/show&id=<?= (int)$room->id ?>" class="btn btn-sm btn-outline-primary classroom-card-view">
      <i class="bi bi-eye"></i> <?= t('classrooms_view') ?>
    </a>
    <?php if ($canEdit): ?>
      <button type="button" class="btn btn-sm btn-light border" title="<?= t('classrooms_edit') ?>"
              aria-label="<?= t('classrooms_edit') ?>"
              data-bs-toggle="modal" data-bs-target="#classroomFormModal"
              data-room-id="<?= (int)$room->id ?>"
              data-room-name="<?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?>"
              data-room-campus="<?= htmlspecialchars((string)$room->campus, ENT_QUOTES, 'UTF-8') ?>"
              data-room-building="<?= htmlspecialchars((string)$room->building, ENT_QUOTES, 'UTF-8') ?>"
              data-room-capacity="<?= (int)$room->capacity ?>"
              data-room-notes="<?= htmlspecialchars((string)($room->notes ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <i class="bi bi-pencil"></i>
      </button>
    <?php endif; ?>
    <?php if ($canDelete): ?>
      <form method="POST" action="index.php?page=classrooms/delete" class="d-inline"
            onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('classrooms_delete_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" value="<?= (int)$room->id ?>">
        <button type="submit" class="btn btn-sm btn-light border text-danger" title="<?= t('classrooms_delete') ?>"
                aria-label="<?= t('classrooms_delete') ?>">
          <i class="bi bi-trash"></i>
        </button>
      </form>
    <?php endif; ?>
    <?php return (string)ob_get_clean();
};
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-door-open text-primary"></i> <?= t('classrooms_title') ?></h1>
      <div class="page-sub"><?= t('classrooms_subtitle') ?></div>
      <div class="page-sub small text-muted"><?= t('classrooms_readiness_hint') ?></div>
    </div>
    <div class="page-actions">
      <a href="index.php?page=classrooms/print<?= $exportSuffix ?>" target="_blank" class="btn btn-light border">
        <i class="bi bi-printer"></i> <?= t('classrooms_print') ?>
      </a>
      <a href="index.php?page=classrooms/qr_stickers<?= $exportSuffix ?>" target="_blank" class="btn btn-light border">
        <i class="bi bi-qr-code"></i> <?= t('classrooms_qr_stickers') ?>
      </a>
      <?php if ($canExport): ?>
      <a href="index.php?page=classrooms/export_excel<?= $exportSuffix ?>" class="btn btn-success">
        <i class="bi bi-file-earmark-excel"></i> <?= t('classrooms_export_excel') ?>
      </a>
      <a href="index.php?page=classrooms/export_csv<?= $exportSuffix ?>" class="btn btn-light border">
        <i class="bi bi-filetype-csv"></i> <?= t('classrooms_export_csv') ?>
      </a>
      <?php endif; ?>
      <?php if ($canCreate): ?>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#classroomsImportModal">
          <i class="bi bi-file-earmark-spreadsheet"></i> <?= t('classrooms_import') ?>
        </button>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#classroomFormModal">
          <i class="bi bi-plus-lg"></i> <?= t('classrooms_add') ?>
        </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('classrooms_msg'); } ?>

  <?php if ($preview): $st = $preview['stats'] ?? []; ?>
    <div class="cardx p-3 mb-4 border-warning" id="classrooms-import-preview">
      <h5 class="fw-bold mb-2"><i class="bi bi-eye text-warning"></i> <?= t('classrooms_import_preview_title') ?></h5>
      <p class="small text-muted mb-3">
        <?= t('classrooms_import_preview_desc', [
            'file' => htmlspecialchars((string)($preview['file_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
            'new_rooms' => (int)($st['new_rooms'] ?? 0), 'upd_rooms' => (int)($st['upd_rooms'] ?? 0),
            'new_items' => (int)($st['new_items'] ?? 0), 'upd_items' => (int)($st['upd_items'] ?? 0),
            'skipped' => (int)($st['skipped'] ?? 0),
            'scope_skipped' => (int)($st['scope_skipped'] ?? 0),
        ]) ?>
      </p>
      <?php if (!empty($preview['tour'])): $tour = $preview['tour']; ?>
        <p class="small mb-3">
          <i class="bi bi-clipboard-check text-success"></i>
          <?= t('classrooms_import_tour_desc', [
              'campus' => htmlspecialchars((string)($tour['campus'] ?? ''), ENT_QUOTES, 'UTF-8'),
              'buildings' => htmlspecialchars(implode('، ', (array)($tour['buildings'] ?? [])), ENT_QUOTES, 'UTF-8'),
              'supervisor' => htmlspecialchars((string)($tour['supervisor'] ?? ''), ENT_QUOTES, 'UTF-8'),
              'date' => htmlspecialchars((string)($tour['date'] ?? ''), ENT_QUOTES, 'UTF-8'),
          ]) ?>
        </p>
      <?php endif; ?>
      <div class="table-responsive mb-3">
        <table class="table table-sm align-middle mb-0">
          <thead><tr>
            <th><?= t('classrooms_campus') ?></th><th><?= t('classrooms_kpi_rooms') ?></th>
            <th><?= t('classrooms_items') ?></th><th><?= t('classrooms_skipped') ?></th>
          </tr></thead>
          <tbody>
            <?php foreach (($preview['sheets'] ?? []) as $s): ?>
              <tr>
                <td><?= htmlspecialchars((string)$s['campus'], ENT_QUOTES, 'UTF-8') ?>
                  <?php if (!empty($s['no_header'])): ?>
                    <span class="badge bg-danger-subtle text-danger border"><?= t('classrooms_no_header') ?></span>
                  <?php endif; ?>
                </td>
                <td><?= (int)$s['rooms'] ?></td><td><?= (int)$s['items'] ?></td><td><?= (int)$s['skipped'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <form method="POST" action="index.php?page=classrooms/import_commit">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> <?= t('classrooms_import_commit') ?></button>
        </form>
        <form method="POST" action="index.php?page=classrooms/import_clear">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn btn-light border"><?= t('classrooms_cancel') ?></button>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <div class="row g-3 mb-4">
    <?php foreach ([
        ['classrooms_kpi_rooms', $totals['rooms'], 'bi-door-open', 'text-primary'],
        ['classrooms_kpi_ready', $totals['readiness'] . '%', 'bi-check2-circle', 'text-success'],
        ['classrooms_kpi_attention', (int)$totals['maintenance'] + (int)$totals['damaged'], 'bi-tools', 'text-warning'],
        ['classrooms_kpi_missing', $totals['missing'], 'bi-exclamation-triangle', 'text-danger'],
    ] as [$key, $val, $icon, $cls]): ?>
      <div class="col-6 col-lg-3">
        <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between h-100">
          <div>
            <div class="small fw-bold <?= $cls ?> mb-1"><?= t($key) ?></div>
            <div class="h2 fw-bold mb-0" dir="ltr"><?= htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8') ?></div>
            <?php if ($key === 'classrooms_kpi_ready'): ?>
              <div class="small text-muted"><?= t('classrooms_kpi_ready_rooms', [
                  'ready' => (int)$totals['ready_rooms'], 'rooms' => (int)$totals['rooms'],
              ]) ?></div>
            <?php endif; ?>
          </div>
          <div class="icon-circle bg-primary-soft"><i class="bi <?= $icon ?>"></i></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="cardx p-3 mb-4">
    <form method="GET" action="index.php" class="row g-2 align-items-center">
      <input type="hidden" name="page" value="classrooms/index">
      <div class="col-md-4">
        <input type="text" name="q" class="form-control" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="<?= t('classrooms_search_placeholder') ?>">
      </div>
      <div class="col-md-3">
        <select name="campus" class="form-select">
          <option value=""><?= t('classrooms_all_campuses') ?></option>
          <?php foreach ($campuses as $c): ?>
            <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= $campus === $c ? 'selected' : '' ?>>
              <?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <select name="readiness" class="form-select">
          <option value=""><?= t('classrooms_readiness_all') ?></option>
          <option value="ready" <?= $readiness === 'ready' ? 'selected' : '' ?>><?= t('classrooms_readiness_ready') ?></option>
          <option value="attention" <?= $readiness === 'attention' ? 'selected' : '' ?>><?= t('classrooms_readiness_attention') ?></option>
          <option value="empty" <?= $readiness === 'empty' ? 'selected' : '' ?>><?= t('classrooms_readiness_empty_filter') ?></option>
        </select>
      </div>
      <div class="col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-grow-1"><?= t('classrooms_apply') ?></button>
        <a href="index.php?page=classrooms/index" class="btn btn-light border"><?= t('classrooms_clear') ?></a>
      </div>
    </form>
  </div>

  <?php if (empty($byCampus)): ?>
    <div class="cardx p-5 text-center text-muted">
      <i class="bi bi-door-open fs-1 d-block mb-2 opacity-50"></i>
      <?= t('classrooms_empty') ?>
    </div>
  <?php else: ?>
    <?php foreach ($byCampus as $campusName => $block): ?>
      <div class="cardx mb-4">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
          <span><i class="bi bi-building text-primary"></i> <?= htmlspecialchars((string)$campusName, ENT_QUOTES, 'UTF-8') ?></span>
          <span class="small text-muted d-flex align-items-center gap-2">
            <?= t('classrooms_campus_totals', [
                'rooms' => count($block['rooms']),
                'items' => (int)($block['items'] ?? 0),
            ]) ?>
            <?= $readinessBadge((int)($block['readiness'] ?? 0), (int)($block['readiness_items'] ?? $block['items'] ?? 0)) ?>
          </span>
        </div>
        <div class="table-responsive classroom-table-wrap">
          <table class="table table-hover align-middle mb-0">
            <thead><tr>
              <th><?= t('classrooms_col_room') ?></th>
              <th><?= t('classrooms_building') ?></th>
              <th class="text-center"><?= t('classrooms_capacity') ?></th>
              <th class="text-center"><?= t('classrooms_items') ?></th>
              <th class="text-center"><?= t('classrooms_readiness') ?></th>
              <th><?= t('classrooms_issues') ?></th>
              <th class="text-center"><?= t('classrooms_actions') ?></th>
            </tr></thead>
            <tbody>
              <?php foreach ($block['rooms'] as $room): ?>
                <tr>
                  <td>
                    <a class="fw-bold text-decoration-none" href="index.php?page=classrooms/show&id=<?= (int)$room->id ?>">
                      <?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <?php if (!empty($room->notes)): ?>
                      <div class="small text-muted"><?= htmlspecialchars((string)$room->notes, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars((string)($room->building ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-center"><?= (int)$room->capacity > 0 ? (int)$room->capacity : '-' ?></td>
                  <td class="text-center"><span class="badge bg-info-subtle text-info border"><?= Classroom::roomReadinessTotal($room) ?></span></td>
                  <td class="text-center" style="min-width:130px">
                    <?= $readinessBadge((int)$room->readiness, Classroom::roomReadinessTotal($room)) ?>
                    <?php if (Classroom::roomReadinessTotal($room) > 0): ?>
                      <div class="progress mt-1" style="height:6px">
                        <div class="progress-bar <?= (int)$room->readiness >= 90 ? 'bg-success' : ((int)$room->readiness >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                             role="progressbar" style="width:<?= (int)$room->readiness ?>%"
                             aria-valuenow="<?= (int)$room->readiness ?>" aria-valuemin="0" aria-valuemax="100"></div>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td class="small"><?= $roomIssuesHtml($room) ?></td>
                  <td class="text-center text-nowrap"><?= $roomActionsHtml($room) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="classroom-cards">
          <?php foreach ($block['rooms'] as $room): $readyTotal = Classroom::roomReadinessTotal($room); ?>
            <article class="classroom-card">
              <div class="d-flex justify-content-between align-items-start gap-2">
                <a class="fw-bold text-decoration-none classroom-card-name" href="index.php?page=classrooms/show&id=<?= (int)$room->id ?>">
                  <?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?>
                </a>
                <?= $readinessBadge((int)$room->readiness, $readyTotal) ?>
              </div>
              <?php if ($readyTotal > 0): ?>
                <div class="progress classroom-card-progress" role="progressbar"
                     aria-valuenow="<?= (int)$room->readiness ?>" aria-valuemin="0" aria-valuemax="100"
                     aria-label="<?= t('classrooms_readiness') ?>">
                  <div class="progress-bar <?= (int)$room->readiness >= 90 ? 'bg-success' : ((int)$room->readiness >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                       style="width:<?= (int)$room->readiness ?>%"></div>
                </div>
              <?php endif; ?>
              <dl class="classroom-card-meta">
                <div><dt><?= t('classrooms_building') ?></dt>
                     <dd><?= htmlspecialchars((string)($room->building ?: '-'), ENT_QUOTES, 'UTF-8') ?></dd></div>
                <div><dt><?= t('classrooms_capacity') ?></dt>
                     <dd><?= (int)$room->capacity > 0 ? (int)$room->capacity : '-' ?></dd></div>
                <div><dt><?= t('classrooms_items') ?></dt><dd><?= $readyTotal ?></dd></div>
                <div><dt><?= t('classrooms_issues') ?></dt><dd><?= $roomIssuesHtml($room) ?></dd></div>
              </dl>
              <?php if (!empty($room->notes)): ?>
                <div class="small text-muted classroom-card-notes"><?= htmlspecialchars((string)$room->notes, ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
              <div class="classroom-card-actions"><?= $roomActionsHtml($room) ?></div>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<?php if ($canCreate || $canEdit): ?>
<div class="modal fade" id="classroomFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="index.php?page=classrooms/save" class="modal-content">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="id" id="classroomFormId" value="0">
      <div class="modal-header">
        <h5 class="modal-title" id="classroomFormTitle"><?= t('classrooms_add') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('classrooms_close') ?>"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-bold"><?= t('classrooms_col_room') ?> *</label>
          <input type="text" name="name" id="classroomFormName" class="form-control" required maxlength="190"
                 placeholder="<?= t('classrooms_name_placeholder') ?>">
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_campus') ?></label>
            <input type="text" name="campus" id="classroomFormCampus" class="form-control" maxlength="190" list="classroomsCampusList">
            <datalist id="classroomsCampusList">
              <?php foreach ($campuses as $c): ?><option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>"><?php endforeach; ?>
            </datalist>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_building') ?></label>
            <input type="text" name="building" id="classroomFormBuilding" class="form-control" maxlength="190">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_capacity') ?></label>
            <input type="number" name="capacity" id="classroomFormCapacity" class="form-control" min="0" step="1" value="0">
          </div>
        </div>
        <div class="mb-3 mt-3">
          <label class="form-label fw-bold"><?= t('classrooms_notes') ?></label>
          <textarea name="notes" id="classroomFormNotes" class="form-control" rows="2"></textarea>
        </div>
        <div class="form-check mb-2" id="classroomTemplateWrap">
          <input class="form-check-input" type="checkbox" name="apply_template" value="1"
                 id="classroomApplyTemplate" checked>
          <label class="form-check-label" for="classroomApplyTemplate">
            <?= t('classrooms_apply_template') ?>
          </label>
          <div class="small text-muted"><?= t('classrooms_apply_template_hint') ?></div>
        </div>
        <div class="alert alert-light border small mb-0">
          <i class="bi bi-geo-alt text-primary"></i> <?= t('classrooms_location_auto') ?>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('classrooms_cancel') ?></button>
        <button type="submit" class="btn btn-primary"><?= t('classrooms_save') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
document.getElementById('classroomFormModal')?.addEventListener('show.bs.modal', function (e) {
  var b = e.relatedTarget;
  var isEdit = b && b.dataset.roomId;
  document.getElementById('classroomFormId').value = isEdit ? b.dataset.roomId : 0;
  document.getElementById('classroomFormName').value = isEdit ? (b.dataset.roomName || '') : '';
  document.getElementById('classroomFormCampus').value = isEdit ? (b.dataset.roomCampus || '') : '';
  document.getElementById('classroomFormBuilding').value = isEdit ? (b.dataset.roomBuilding || '') : '';
  document.getElementById('classroomFormCapacity').value = isEdit ? (b.dataset.roomCapacity || 0) : 0;
  document.getElementById('classroomFormNotes').value = isEdit ? (b.dataset.roomNotes || '') : '';
  document.getElementById('classroomFormTitle').textContent =
    isEdit ? <?= json_encode(t('classrooms_edit'), JSON_UNESCAPED_UNICODE) ?>
           : <?= json_encode(t('classrooms_add'), JSON_UNESCAPED_UNICODE) ?>;
  document.getElementById('classroomTemplateWrap').style.display = isEdit ? 'none' : '';
});
</script>
<?php endif; ?>

<?php if ($canCreate): ?>
<div class="modal fade" id="classroomsImportModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="index.php?page=classrooms/import_preview" enctype="multipart/form-data" class="modal-content">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="modal-header">
        <h5 class="modal-title"><?= t('classrooms_import_title') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('classrooms_close') ?>"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted"><?= t('classrooms_import_desc') ?></p>
        <input type="file" name="classrooms_file" class="form-control" accept=".xlsx" required>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('classrooms_cancel') ?></button>
        <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> <?= t('classrooms_import_preview_btn') ?></button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>


<?php if ($canCreate && !empty($_GET['add'])): ?>
<script>
// وصول من إجراء «إضافة» بلوحة التحكم: افتح مودال الإضافة مباشرة
window.addEventListener('load', function () {
  var el = document.getElementById('classroomFormModal');
  if (el && window.bootstrap && bootstrap.Modal) {
    bootstrap.Modal.getOrCreateInstance(el).show();
  }
});
</script>
<?php endif; ?>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
