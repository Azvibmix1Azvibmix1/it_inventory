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
$entryMode  = !empty($data['entry_mode']);
$checklistLocked = !$canEdit || $completed;
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
// عدد البنود القابلة للتعديل، يرسل بأول النموذج عشان السيرفر يكشف
// لو قصّ الخادم آخر الطلب (max_input_vars) بجولة كبيرة
$expectedItems = 0;
foreach ($places as $placeRow) {
    $placeEditableRow = $canEdit && !empty($data[$placeRow['place_type'] === 'lab' ? 'edit_lab' : (in_array($placeRow['place_type'], ['warehouse', 'office'], true) ? 'edit_warehouses_offices' : 'edit_classroom')]);
    if (!$checklistLocked && $placeEditableRow) {
        $expectedItems += count($placeRow['items']);
    }
}
$statusBtn = [
    'pending'               => 'btn-outline-secondary',
    'working'               => 'btn-outline-success',
    'good'                  => 'btn-outline-success',
    'needs_maintenance'     => 'btn-outline-warning',
    'needs_cleaning'        => 'btn-outline-warning',
    'weak'                  => 'btn-outline-warning',
    'partially_not_working' => 'btn-outline-warning',
    'slow'                  => 'btn-outline-warning',
    'needs_repair'                           => 'btn-outline-warning',
    'shortage'                           => 'btn-outline-warning',
    'some_missing'                           => 'btn-outline-warning',
    'some_damaged'                           => 'btn-outline-warning',
    'missing'               => 'btn-outline-danger',
    'damaged'               => 'btn-outline-danger',
    'very_dirty'            => 'btn-outline-danger',
    'not_working'           => 'btn-outline-danger',
    'torn'                           => 'btn-outline-danger',
    'broken'                           => 'btn-outline-danger',
];
?>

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
      <div class="small text-muted mt-1"><?= t('inspections_readiness_note') ?></div>
      <div class="progress mt-2" style="height:12px;max-width:520px">
        <div class="progress-bar <?= (int)$data['progress'] >= 100 ? 'bg-success' : 'bg-primary' ?>"
             role="progressbar" style="width:<?= (int)$data['progress'] ?>%"
             aria-valuenow="<?= (int)$data['progress'] ?>" aria-valuemin="0" aria-valuemax="100"></div>
      </div>
    </div>
    <div class="page-actions">
      <a href="<?= url('inspections/index') ?>" class="btn btn-light border">
        <i class="bi bi-arrow-right"></i> <?= t('inspections_back') ?>
      </a>
      <a href="<?= url('inspections/print', ['id' => (int)$tour->id]) ?>" target="_blank" rel="noopener" class="btn btn-light border">
        <i class="bi bi-printer"></i> <?= t('inspections_print') ?>
      </a>
      <?php if ($canExport): ?>
        <a href="<?= url('inspections/export_excel', ['id' => (int)$tour->id]) ?>" class="btn btn-success">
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

  <?php if ($entryMode && $canEdit && !$completed): ?>
    <div class="alert alert-primary" id="insp-entry-hint">
      <i class="bi bi-qr-code-scan"></i> <?= t('inspections_entry_hint') ?>
    </div>
  <?php endif; ?>

  <?php if (!$canEdit): ?>
    <div class="alert alert-info"><i class="bi bi-eye"></i> <?= t('inspections_readonly_hint') ?></div>
  <?php elseif (!$completed && !$canFinish): ?>
    <div class="alert alert-warning"><i class="bi bi-info-circle"></i> <?= t('inspections_finish_no_permission') ?></div>
  <?php elseif ($completed): ?>
    <div class="alert alert-success"><i class="bi bi-check2-circle"></i> <?= t('inspections_completed_hint') ?></div>
  <?php endif; ?>

  <form method="POST" action="<?= url('inspections/save') ?>" id="insp-form"
        data-saving-batch="<?= $h(t('inspections_saving_batch')) ?>"
        data-save-batch-failed="<?= $h(t('inspections_save_batch_failed')) ?>">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="id" value="<?= (int)$tour->id ?>">
    <input type="hidden" name="expected_items" value="<?= (int)$expectedItems ?>">

    <?php if (empty($places)): ?>
      <div class="cardx p-5 text-center text-muted">
        <i class="bi bi-clipboard2-check fs-1 d-block mb-2 opacity-50"></i>
        <?= t('inspections_no_visible_places') ?>
      </div>
    <?php endif; ?>

    <?php foreach ($places as $place):
      $placeEditable = $canEdit && !empty($data[$place['place_type'] === 'lab' ? 'edit_lab' : (in_array($place['place_type'], ['warehouse', 'office'], true) ? 'edit_warehouses_offices' : 'edit_classroom')]);
      $itemLocked = $checklistLocked || !$placeEditable;
    ?>
    <div class="cardx p-3 mb-3 insp-place">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
        <h5 class="fw-bold mb-0">
          <i class="bi <?= $place['place_type'] === 'lab' ? 'bi-easel2' : ($place['place_type'] === 'office' ? 'bi-briefcase' : ($place['place_type'] === 'warehouse' ? 'bi-box-seam' : 'bi-door-open')) ?> text-primary"></i>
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
        <?php if (!$itemLocked): ?>
          <button type="button" class="btn btn-outline-success insp-all-working">
            <i class="bi bi-check2-all"></i> <?= t('inspections_all_working') ?>
          </button>
        <?php endif; ?>
      </div>

      <?php foreach ($place['items'] as $item): ?>
      <div class="insp-item">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
          <div class="fw-bold"><?= $h(InspectionTour::itemLabel((string)$item->item_key)) ?></div>
          <div class="small text-muted">
            <?php if (!empty($item->ticket_id)): ?>
              <a href="<?= url('tickets/show', ['id' => (int)$item->ticket_id]) ?>" class="badge bg-primary-subtle text-primary border text-decoration-none">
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
          <?php foreach (InspectionTour::optionsFor((string)$item->item_key, (string)$item->status) as $status):
            $inputId = 'insp-' . (int)$item->id . '-' . $status;
          ?>
            <input type="radio" class="btn-check insp-status" name="items[<?= (int)$item->id ?>][status]"
                   id="<?= $inputId ?>" value="<?= $status ?>"
                   <?= InspectionTour::displayStatus((string)$item->item_key, (string)$item->status) === $status ? 'checked' : '' ?>
                   <?= $itemLocked ? 'disabled' : '' ?>>
            <label class="btn <?= $statusBtn[$status] ?>" for="<?= $inputId ?>">
              <?= $h(InspectionTour::statusLabel($status, (string)$item->item_key)) ?>
            </label>
          <?php endforeach; ?>
        </div>
        <input type="text" class="form-control mt-2 insp-item-notes" name="items[<?= (int)$item->id ?>][notes]"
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
        <button type="submit" class="btn btn-primary btn-lg flex-fill" id="insp-save">
          <i class="bi bi-save"></i> <?= t('inspections_save_progress') ?>
        </button>
        <?php if (!$completed && $canFinish): ?>
          <button type="submit" class="btn btn-success btn-lg flex-fill" id="insp-finish"
                  formaction="<?= url('inspections/finish') ?>"
                  data-confirm="<?= $h(t('inspections_finish_confirm')) ?>"
                  data-confirm-pending="<?= $h(t('inspections_finish_confirm_pending')) ?>">
            <i class="bi bi-check2-circle"></i> <?= t('inspections_finish') ?>
          </button>
        <?php endif; ?>
      </div>
    </div>
    <div class="alert alert-info d-none" id="insp-save-progress" role="status"></div>
    <div class="alert alert-danger d-none" id="insp-save-error" role="alert"></div>
    <?php endif; ?>
  </form>

  <?php if ($canEdit && $completed): ?>
    <form method="POST" action="<?= url('inspections/reopen') ?>" class="mb-3">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="id" value="<?= (int)$tour->id ?>">
      <button type="submit" class="btn btn-outline-warning">
        <i class="bi bi-arrow-counterclockwise"></i> <?= t('inspections_reopen') ?>
      </button>
    </form>
  <?php endif; ?>

  <?php if ($canDelete): ?>
    <form method="POST" action="<?= url('inspections/delete') ?>" class="mb-4"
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
  document.querySelectorAll('.insp-all-working').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var place = btn.closest('.insp-place');
      if (!place) return;
      place.querySelectorAll('.insp-status[value="working"]:not(:disabled), .insp-status[value="good"]:not(:disabled)')
        .forEach(function (input) { input.checked = true; });
    });
  });
  <?php if ($entryMode): ?>
  var firstPending = document.querySelector('.insp-status[value="pending"]:checked:not(:disabled)');
  if (firstPending) {
    var item = firstPending.closest('.insp-item');
    if (item) item.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  <?php endif; ?>
})();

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

// حفظ الجولات الكبيرة على دفعات مكان مكان، عشان حد max_input_vars
// بالخادم ما يقص آخر الطلب بصمت. الجولات الصغيرة تحفظ عادي.
(function () {
  var form = document.getElementById('insp-form');
  if (!form || !window.fetch || !window.FormData) return;
  var BATCH_ITEMS = 100;
  var progressBox = document.getElementById('insp-save-progress');
  var errorBox = document.getElementById('insp-save-error');

  function enabledItems() {
    var items = [];
    form.querySelectorAll('.insp-place').forEach(function (place) {
      var placeItems = [];
      place.querySelectorAll('.insp-status:checked').forEach(function (radio) {
        if (radio.disabled) return;
        var match = radio.name.match(/^items\[(\d+)\]\[status\]$/);
        if (!match) return;
        var notes = place.querySelector('input[name="items[' + match[1] + '][notes]"]');
        placeItems.push({
          id: match[1],
          status: radio.value,
          notes: notes && !notes.disabled ? notes.value : ''
        });
      });
      if (placeItems.length) items.push(placeItems);
    });
    return items;
  }

  function baseData() {
    var data = new FormData();
    form.querySelectorAll('input[type="hidden"]').forEach(function (input) {
      if (input.name && input.name !== 'expected_items') data.append(input.name, input.value);
    });
    var coordinator = document.getElementById('insp-coordinator-name');
    if (coordinator) data.append('coordinator_name', coordinator.value);
    var approved = document.getElementById('insp-coordinator-approved');
    if (approved && approved.checked) data.append('coordinator_approved', '1');
    var notes = document.getElementById('insp-notes');
    if (notes) data.append('notes', notes.value);
    return data;
  }

  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      body: data,
      credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    }).then(function (response) {
      return response.text().then(function (text) {
        var json = null;
        try { json = JSON.parse(text); } catch (e) { json = null; }
        if (!json || !json.ok) {
          throw new Error(json && json.message ? json.message : 'save_failed');
        }
        return json;
      });
    });
  }

  var lastSubmitterId = '';
  form.querySelectorAll('button[type="submit"]').forEach(function (btn) {
    btn.addEventListener('click', function () { lastSubmitterId = btn.id || ''; });
  });

  form.addEventListener('submit', function (event) {
    var places = enabledItems();
    var totalItems = places.reduce(function (sum, place) { return sum + place.length; }, 0);
    if (totalItems <= 120) return; // جولة صغيرة: حفظ عادي بطلب واحد
    event.preventDefault();

    var finishing = (event.submitter && event.submitter.id === 'insp-finish')
      || lastSubmitterId === 'insp-finish';
    var createTickets = document.getElementById('insp-create-tickets');
    var wantTickets = !!(createTickets && createTickets.checked && !createTickets.disabled);
    var department = document.getElementById('insp-department');

    var batches = [];
    var current = [];
    var currentCount = 0;
    places.forEach(function (place) {
      if (currentCount > 0 && currentCount + place.length > BATCH_ITEMS) {
        batches.push(current);
        current = [];
        currentCount = 0;
      }
      current = current.concat(place);
      currentCount += place.length;
    });
    if (current.length) batches.push(current);

    var buttons = form.querySelectorAll('button[type="submit"]');
    buttons.forEach(function (btn) { btn.disabled = true; });
    if (errorBox) errorBox.classList.add('d-none');
    if (progressBox) progressBox.classList.remove('d-none');

    var chain = Promise.resolve();
    batches.forEach(function (batch, index) {
      chain = chain.then(function () {
        if (progressBox) {
          progressBox.textContent = form.dataset.savingBatch
            .replace('{batch}', index + 1).replace('{total}', batches.length);
        }
        var data = baseData();
        data.append('ajax', '1');
        data.append('partial', '1');
        data.append('expected_items', String(batch.length));
        if (index === batches.length - 1 && !finishing && !wantTickets) {
          data.append('last_batch', '1');
        }
        batch.forEach(function (item) {
          data.append('items[' + item.id + '][status]', item.status);
          data.append('items[' + item.id + '][notes]', item.notes);
        });
        return post(<?= json_encode(url('inspections/save')) ?>, data).catch(function (err) {
          err.batch = index + 1;
          throw err;
        });
      });
    });

    chain.then(function () {
      if (!finishing && !wantTickets) {
        window.location.href = <?= json_encode(url('inspections/show', ['id' => ''])) ?> +
          encodeURIComponent(form.querySelector('input[name="id"]').value);
        return null;
      }
      // طلب أخير صغير: الإنهاء و/أو البلاغات، بدون بنود
      var data = baseData();
      data.append('ajax', '1');
      data.append('expected_items', '0');
      if (wantTickets) {
        data.append('create_tickets', '1');
        if (department) data.append('ticket_department', department.value);
      }
      return post(finishing ? <?= json_encode(url('inspections/finish')) ?> : <?= json_encode(url('inspections/save')) ?>, data)
        .then(function (json) {
          window.location.href = json.redirect ||
            (<?= json_encode(url('inspections/show', ['id' => ''])) ?> +
             encodeURIComponent(form.querySelector('input[name="id"]').value));
        });
    }).catch(function (err) {
      buttons.forEach(function (btn) { btn.disabled = false; });
      if (progressBox) progressBox.classList.add('d-none');
      if (errorBox) {
        errorBox.textContent = err && err.message && err.message !== 'save_failed'
          ? err.message
          : form.dataset.saveBatchFailed
              .replace('{batch}', (err && err.batch) || 1)
              .replace('{total}', batches.length);
        errorBox.classList.remove('d-none');
        errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  });
})();
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
