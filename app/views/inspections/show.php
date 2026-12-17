<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$tour       = $data['tour'];
$places     = $data['places'] ?? [];
$canEdit    = !empty($data['can_edit']);
$canFinish  = !empty($data['can_finish']);
$canDelete  = !empty($data['can_delete']);
$canExport  = !empty($data['can_export']);
$canTicket  = !empty($data['can_ticket']);
$departments = $data['departments'] ?? [];
$completed  = (string)$tour->status === 'completed';
$checklistLocked = !$canEdit || $completed;
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$statusBtn = [
    'pending'           => 'btn-outline-secondary',
    'working'           => 'btn-outline-success',
    'needs_maintenance' => 'btn-outline-warning',
    'missing'           => 'btn-outline-danger',
    'damaged'           => 'btn-outline-danger',
];
?>

<style>
  .insp-status-group { display: flex; flex-wrap: wrap; gap: .4rem; }
  .insp-status-group .btn { min-height: 48px; padding: .55rem .9rem; font-weight: 700; flex: 1 1 auto; }
  .insp-item { padding: .85rem 0; border-bottom: 1px solid var(--bs-border-color, #dee2e6); }
  .insp-item:last-child { border-bottom: 0; }
  .insp-actions { position: sticky; bottom: 0; z-index: 20; }
  .insp-actions .btn { min-height: 52px; font-weight: 800; }
</style>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-clipboard2-check text-primary"></i>
        <?= $h($tour->campus) ?><?= trim((string)$tour->building) !== '' ? ' — ' . $h($tour->building) : '' ?>
      </h1>
      <div class="page-sub">
        <?= t('inspections_supervisor') ?>: <strong><?= $h($tour->supervisor_name) ?></strong>
        · <?= $h($tour->tour_date) ?>
        · <?= t('inspections_type_' . (string)$tour->place_type) ?>
        · <span class="badge <?= $completed ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> border">
            <?= t('inspections_status_' . ($completed ? 'completed' : 'in_progress')) ?>
          </span>
      </div>
      <div class="small text-muted mt-1">
        <?= t('inspections_checked_of', ['checked' => (int)$data['items_checked'], 'total' => (int)$data['items_total']]) ?>
        <?php if ((int)$data['items_pending'] > 0): ?>
          · <?= t('inspections_pending_count', ['count' => (int)$data['items_pending']]) ?>
        <?php endif; ?>
        <?php if ((int)$data['items_bad'] > 0): ?>
          · <span class="text-danger fw-bold"><?= t('inspections_bad_count', ['count' => (int)$data['items_bad']]) ?></span>
        <?php endif; ?>
      </div>
      <div class="progress mt-2" style="height:12px;max-width:520px">
        <div class="progress-bar <?= (int)$data['progress'] >= 100 ? 'bg-success' : 'bg-primary' ?>"
             role="progressbar" style="width:<?= (int)$data['progress'] ?>%"
             aria-valuenow="<?= (int)$data['progress'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
      </div>
    </div>
    <div class="page-actions">
      <a href="index.php?page=inspections/index" class="btn btn-light border">
        <i class="bi bi-arrow-right"></i> <?= t('inspections_back') ?>
      </a>
      <a href="index.php?page=inspections/print&id=<?= (int)$tour->id ?>" target="_blank" class="btn btn-light border">
        <i class="bi bi-printer"></i> <?= t('inspections_print') ?>
      </a>
      <?php if ($canExport): ?>
        <a href="index.php?page=inspections/export_excel&id=<?= (int)$tour->id ?>" class="btn btn-success">
          <i class="bi bi-file-earmark-excel"></i> <?= t('inspections_export_excel') ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) {
      flash('inspections_msg');
      flash('inspections_warn');
      flash('inspections_tickets_msg');
  } ?>

  <?php if (!$canEdit): ?>
    <div class="alert alert-info"><i class="bi bi-eye"></i> <?= t('inspections_readonly_hint') ?></div>
  <?php elseif (!$completed && !$canFinish): ?>
    <div class="alert alert-warning"><i class="bi bi-info-circle"></i> <?= t('inspections_finish_no_permission') ?></div>
  <?php elseif ($completed): ?>
    <div class="alert alert-success"><i class="bi bi-check2-circle"></i> <?= t('inspections_completed_hint') ?></div>
  <?php endif; ?>

  <form method="POST" action="index.php?page=inspections/save" id="insp-form">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="id" value="<?= (int)$tour->id ?>">

    <?php if (empty($places)): ?>
      <div class="cardx p-5 text-center text-muted">
        <i class="bi bi-clipboard2-check fs-1 d-block mb-2 opacity-50"></i>
        <?= t('inspections_no_visible_places') ?>
      </div>
    <?php endif; ?>

    <?php foreach ($places as $place):
      $placeEditable = $canEdit && !empty($data[$place['place_type'] === 'lab' ? 'edit_lab' : 'edit_classroom']);
      $itemLocked = $checklistLocked || !$placeEditable;
    ?>
    <div class="cardx p-3 mb-3">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
        <h5 class="fw-bold mb-0">
          <i class="bi <?= $place['place_type'] === 'lab' ? 'bi-easel2' : 'bi-door-open' ?> text-primary"></i>
          <?= $h($place['place_name']) ?>
          <span class="badge bg-secondary-subtle text-secondary border">
            <?= t('inspections_place_' . $place['place_type']) ?>
          </span>
        </h5>
        <div class="small text-muted">
          <?= $h($place['campus']) ?><?= trim((string)$place['building']) !== '' ? ' — ' . $h($place['building']) : '' ?>
          · <?= t('inspections_checked_of', ['checked' => (int)$place['checked'], 'total' => count($place['items'])]) ?>
          <?php if ((int)$place['bad'] > 0): ?>
            · <span class="text-danger fw-bold"><?= t('inspections_bad_count', ['count' => (int)$place['bad']]) ?></span>
          <?php endif; ?>
        </div>
      </div>

      <?php foreach ($place['items'] as $item): ?>
      <div class="insp-item">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div class="fw-bold"><?= $h(InspectionTour::itemLabel((string)$item->item_key)) ?></div>
          <div class="small text-muted">
            <?php if (!empty($item->ticket_id)): ?>
              <a href="index.php?page=tickets/show&id=<?= (int)$item->ticket_id ?>" class="badge bg-primary-subtle text-primary border text-decoration-none">
                <i class="bi bi-ticket-perforated"></i>
                <?= $h($item->ticket_no ?: ('#' . (int)$item->ticket_id)) ?>
              </a>
            <?php endif; ?>
            <?php if (trim((string)($item->checked_by_name ?? '')) !== ''): ?>
              <?= t('inspections_checked_by', [
                  'name' => $h($item->checked_by_name),
                  'date' => $h($item->checked_at ? date('Y-m-d H:i', strtotime((string)$item->checked_at)) : ''),
              ]) ?>
            <?php endif; ?>
          </div>
        </div>
        <div class="insp-status-group" role="group" aria-label="<?= $h(InspectionTour::itemLabel((string)$item->item_key)) ?>">
          <?php foreach (InspectionTour::STATUSES as $status):
            $inputId = 'insp-' . (int)$item->id . '-' . $status;
          ?>
            <input type="radio" class="btn-check insp-status" name="items[<?= (int)$item->id ?>][status]"
                   id="<?= $inputId ?>" value="<?= $status ?>"
                   <?= (string)$item->status === $status ? 'checked' : '' ?>
                   <?= $itemLocked ? 'disabled' : '' ?>>
            <label class="btn <?= $statusBtn[$status] ?>" for="<?= $inputId ?>">
              <?= t('inspections_status_' . $status) ?>
            </label>
          <?php endforeach; ?>
        </div>
        <input type="text" class="form-control mt-2" name="items[<?= (int)$item->id ?>][notes]"
               value="<?= $h($item->notes ?? '') ?>"
               placeholder="<?= $h(t('inspections_item_notes_placeholder')) ?>"
               <?= $itemLocked ? 'disabled' : '' ?>>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>

    <?php if ($canEdit): ?>
    <div class="cardx p-3 mb-3">
      <h5 class="fw-bold mb-3"><i class="bi bi-person-check text-primary"></i> <?= t('inspections_coordinator_section') ?></h5>
      <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label fw-bold" for="insp-coordinator-name"><?= t('inspections_coordinator') ?></label>
          <input type="text" class="form-control form-control-lg" id="insp-coordinator-name"
                 name="coordinator_name" value="<?= $h($tour->coordinator_name ?? '') ?>"
                 placeholder="<?= $h(t('inspections_coordinator_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-6 d-flex align-items-end">
          <div class="form-check form-switch fs-5">
            <input class="form-check-input" type="checkbox" id="insp-coordinator-approved"
                   name="coordinator_approved" value="1" <?= !empty($tour->coordinator_approved) ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold" for="insp-coordinator-approved">
              <?= t('inspections_coordinator_approved') ?>
            </label>
          </div>
        </div>
        <div class="col-12">
          <label class="form-label fw-bold" for="insp-notes"><?= t('inspections_notes') ?></label>
          <textarea class="form-control" id="insp-notes" name="notes" rows="2"
                    placeholder="<?= $h(t('inspections_notes_placeholder')) ?>"><?= $h($tour->notes ?? '') ?></textarea>
        </div>
      </div>

      <hr>
      <div class="row g-3 align-items-end">
        <div class="col-12 col-md-6">
          <div class="form-check form-switch fs-5">
            <input class="form-check-input" type="checkbox" id="insp-create-tickets"
                   name="create_tickets" value="1" <?= $canTicket ? '' : 'disabled' ?>>
            <label class="form-check-label fw-bold" for="insp-create-tickets">
              <?= t('inspections_create_tickets') ?>
            </label>
          </div>
          <div class="form-text">
            <?= $canTicket ? t('inspections_create_tickets_hint') : t('inspections_ticket_no_permission') ?>
          </div>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label fw-bold" for="insp-department"><?= t('inspections_ticket_department') ?></label>
          <select class="form-select form-select-lg" id="insp-department" name="ticket_department">
            <option value=""><?= t('inspections_ticket_department_default') ?></option>
            <?php foreach ($departments as $code => $label): ?>
              <option value="<?= $h($code) ?>"><?= $h($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>

    <div class="insp-actions cardx p-3 mb-4">
      <div class="d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary btn-lg flex-fill">
          <i class="bi bi-save"></i> <?= t('inspections_save_progress') ?>
        </button>
        <?php if (!$completed && $canFinish): ?>
          <button type="submit" class="btn btn-success btn-lg flex-fill" id="insp-finish"
                  formaction="index.php?page=inspections/finish"
                  data-confirm="<?= $h(t('inspections_finish_confirm')) ?>"
                  data-confirm-pending="<?= $h(t('inspections_finish_confirm_pending')) ?>">
            <i class="bi bi-check2-circle"></i> <?= t('inspections_finish') ?>
          </button>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </form>

  <?php if ($canEdit && $completed): ?>
    <form method="POST" action="index.php?page=inspections/reopen" class="mb-3">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="id" value="<?= (int)$tour->id ?>">
      <button type="submit" class="btn btn-outline-warning">
        <i class="bi bi-arrow-counterclockwise"></i> <?= t('inspections_reopen') ?>
      </button>
    </form>
  <?php endif; ?>

  <?php if ($canDelete): ?>
    <form method="POST" action="index.php?page=inspections/delete" class="mb-4"
          onsubmit="return confirm(<?= $h(json_encode(t('inspections_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="id" value="<?= (int)$tour->id ?>">
      <button type="submit" class="btn btn-outline-danger">
        <i class="bi bi-trash"></i> <?= t('inspections_delete') ?>
      </button>
    </form>
  <?php endif; ?>
</div>

<script>
(function () {
  var finishBtn = document.getElementById('insp-finish');
  if (!finishBtn) return;
  finishBtn.addEventListener('click', function (event) {
    // عدّ البنود المعلقة من الاختيارات الحالية قبل الحفظ
    var places = {};
    document.querySelectorAll('.insp-status:checked').forEach(function (input) {
      places[input.name] = input.value;
    });
    var pending = 0;
    Object.keys(places).forEach(function (name) {
      if (places[name] === 'pending') pending++;
    });
    var message = pending > 0
      ? finishBtn.dataset.confirmPending.replace('{count}', pending)
      : finishBtn.dataset.confirm;
    if (!window.confirm(message)) {
      event.preventDefault();
    }
  });
})();
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
