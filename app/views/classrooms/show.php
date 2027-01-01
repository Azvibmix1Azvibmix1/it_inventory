<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$room      = $data['room'];
$items     = $data['items'] ?? [];
$isPlaces  = ($data['mode'] ?? 'classrooms') === 'places';
$base      = (string)($data['route_base'] ?? 'classrooms');
$permModule = (string)($data['perm_module'] ?? 'classrooms');
$placeType = Classroom::normalizePlaceType((string)($room->place_type ?? 'classroom'));
$canCreate = function_exists('can') ? can($permModule . '.create') : false;
$canEdit   = function_exists('can') ? can($permModule . '.edit') : false;
$canDelete = function_exists('can') ? can($permModule . '.delete') : false;
$canTicket = function_exists('can') ? can('tickets.create') : false;
$statusBadge = [
    'working'           => 'bg-success-subtle text-success',
    'needs_maintenance' => 'bg-warning-subtle text-warning-emphasis',
    'missing'           => 'bg-danger-subtle text-danger',
    'damaged'           => 'bg-danger-subtle text-danger',
];
$specs     = $data['specs'] ?? [];
$specNames = [];
foreach ($specs as $sp) { $specNames[(int)$sp->id] = (string)$sp->name; }
$placeParts = array_filter([
    trim((string)$room->campus),
    trim((string)$room->building),
], fn($v) => $v !== '');
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi <?= Classroom::placeTypeIcon($placeType) ?> text-primary"></i>
        <?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?>
        <?php if ($isPlaces): ?>
          <span class="badgex <?= $placeType === 'warehouse' ? 'warn' : 'info' ?> align-middle">
            <i class="bi <?= Classroom::placeTypeIcon($placeType) ?>"></i>
            <?= htmlspecialchars(Classroom::placeTypeLabel($placeType), ENT_QUOTES, 'UTF-8') ?>
          </span>
        <?php endif; ?></h1>
      <div class="page-sub">
        <?= htmlspecialchars(implode(' · ', $placeParts), ENT_QUOTES, 'UTF-8') ?>
        <?php if ((int)$room->capacity > 0): ?>
          · <?= t($isPlaces ? 'places_capacity_value' : 'classrooms_capacity_value', ['count' => (int)$room->capacity]) ?>
        <?php endif; ?>
        · <?= t('classrooms_room_totals', [
            'items' => (int)$room->items_total,
            'readiness' => (int)$room->readiness,
        ]) ?>
      </div>
      <?php if (!empty($room->notes)): ?>
        <div class="small text-muted mt-1"><?= nl2br(htmlspecialchars((string)$room->notes, ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
      <div class="small text-muted mt-1"><?= t($isPlaces ? 'places_readiness_hint' : 'classrooms_readiness_hint') ?></div>
      <?php if (Classroom::roomReadinessTotal($room) > 0): ?>
        <div class="progress mt-2" style="height:8px;max-width:420px">
          <div class="progress-bar <?= (int)$room->readiness >= 90 ? 'bg-success' : ((int)$room->readiness >= 60 ? 'bg-warning' : 'bg-danger') ?>"
               role="progressbar" style="width:<?= (int)$room->readiness ?>%"
               aria-valuenow="<?= (int)$room->readiness ?>" aria-valuemin="0" aria-valuemax="100"></div>
        </div>
      <?php endif; ?>
    </div>
    <div class="page-actions">
      <a href="<?= url($base . '/index') ?>" class="btn btn-light border">
        <i class="bi bi-arrow-right"></i> <?= t($isPlaces ? 'places_back' : 'classrooms_back') ?>
      </a>
      <a href="<?= url($base . '/qr_stickers', ['id' => (int)$room->id]) ?>" target="_blank" rel="noopener" class="btn btn-light border">
        <i class="bi bi-qr-code"></i> <?= t('classrooms_qr_stickers') ?>
      </a>
      <?php if ($canTicket): ?>
        <a href="<?= url($base . '/ticket', ['classroom_id' => (int)$room->id]) ?>" class="btn btn-outline-warning">
          <i class="bi bi-ticket-perforated"></i> <?= t($isPlaces ? 'places_ticket_room' : 'classrooms_ticket_room') ?>
        </a>
      <?php endif; ?>
      <?php if ($canDelete): ?>
        <form method="POST" action="<?= url($base . '/delete') ?>" class="d-inline"
              onsubmit="return confirm(<?= htmlspecialchars(json_encode(t($isPlaces ? 'places_delete_confirm' : 'classrooms_delete_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= (int)$room->id ?>">
          <button type="submit" class="btn btn-outline-danger">
            <i class="bi bi-trash"></i> <?= t('classrooms_delete') ?>
          </button>
        </form>
      <?php endif; ?>
      <?php if ($canCreate): ?>
        <form method="POST" action="<?= url($base . '/item_template') ?>" class="d-inline">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>">
          <button type="submit" class="btn btn-outline-primary">
            <i class="bi bi-ui-checks"></i> <?= t('classrooms_add_template') ?>
          </button>
        </form>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#itemFormModal">
          <i class="bi bi-plus-lg"></i> <?= t('classrooms_item_add') ?>
        </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('classrooms_msg'); } ?>
<?php
$repeatFaultGroup = null;
try {
    if (!class_exists('RepeatFault') && defined('APPROOT') && is_file(APPROOT . '/models/RepeatFault.php')) {
        require_once APPROOT . '/models/RepeatFault.php';
    }
    if (class_exists('RepeatFault')) $repeatFaultGroup = (new RepeatFault())->groupForEntity($placeType, (int)$room->id);
} catch (Throwable $e) {}
?>
<?php if ($repeatFaultGroup): ?>
  <div class="mb-3"><a class="badgex repeat-fault text-decoration-none" href="<?= url('reports/repeat_faults') ?>"><i class="bi bi-arrow-repeat"></i> <?= t('repeat_fault_count_badge', ['count' => (int)$repeatFaultGroup['ticket_count'], 'days' => (int)$repeatFaultGroup['window_days']]) ?></a></div>
<?php endif; ?>

  <div class="cardx">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr>
          <th><?= t('classrooms_item') ?></th>
          <th class="text-center"><?= t('classrooms_quantity') ?></th>
          <th><?= t('classrooms_status') ?></th>
          <th><?= t('classrooms_brand_model') ?></th>
          <th><?= t('classrooms_serial') ?></th>
          <th class="text-center no-print"><?= t('classrooms_actions') ?></th>
        </tr></thead>
        <tbody>
          <?php if (empty($items)): ?>
            <tr><td colspan="6" class="text-center py-5 text-muted">
              <i class="bi bi-ui-checks fs-1 d-block mb-2 opacity-50"></i>
              <?= t($isPlaces ? 'places_items_empty' : 'classrooms_items_empty') ?>
            </td></tr>
          <?php else: ?>
            <?php foreach ($items as $item): ?>
              <tr>
                <td class="fw-bold">
                  <?= htmlspecialchars(Classroom::itemTypeLabel((string)$item->item_type), ENT_QUOTES, 'UTF-8') ?>
                  <?php if (!empty($item->notes)): ?>
                    <div class="small text-muted fw-normal"><?= htmlspecialchars((string)$item->notes, ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-center text-nowrap">
                  <?php if ($canEdit): ?>
                    <form method="POST" action="<?= url($base . '/item_adjust') ?>" class="d-inline">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="item_id" value="<?= (int)$item->id ?>">
                      <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>">
                      <input type="hidden" name="delta" value="-1">
                      <button type="submit" class="btn btn-sm btn-light border" title="-1"><i class="bi bi-dash"></i></button>
                    </form>
                  <?php endif; ?>
                  <span class="badge bg-info-subtle text-info border fs-6"><?= (int)$item->quantity ?></span>
                  <?php if ($canEdit): ?>
                    <form method="POST" action="<?= url($base . '/item_adjust') ?>" class="d-inline">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="item_id" value="<?= (int)$item->id ?>">
                      <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>">
                      <input type="hidden" name="delta" value="1">
                      <button type="submit" class="btn btn-sm btn-light border" title="+1"><i class="bi bi-plus"></i></button>
                    </form>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($canEdit): ?>
                    <form method="POST" action="<?= url($base . '/item_status') ?>" class="d-inline">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="item_id" value="<?= (int)$item->id ?>">
                      <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>">
                      <select name="status" class="form-select form-select-sm d-inline-block w-auto"
                              onchange="this.form.submit()" aria-label="<?= t('classrooms_status') ?>">
                        <?php foreach (Classroom::STATUSES as $st): ?>
                          <option value="<?= $st ?>" <?= (string)$item->status === $st ? 'selected' : '' ?>>
                            <?= t('classrooms_status_' . $st) ?>
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </form>
                  <?php else: ?>
                    <span class="badge <?= $statusBadge[(string)$item->status] ?? 'bg-secondary-subtle text-secondary' ?> border">
                      <?= htmlspecialchars(Classroom::statusLabel((string)$item->status), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  <?php endif; ?>
                </td>
                <td><?= htmlspecialchars((string)($item->brand_model ?: '-'), ENT_QUOTES, 'UTF-8') ?>
                  <?php if (!empty($item->spec_id) && isset($specNames[(int)$item->spec_id])): ?>
                    <div class="small text-muted"><?= t('classrooms_device_type') ?>: <?= htmlspecialchars($specNames[(int)$item->spec_id], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td dir="ltr" class="text-start"><?= htmlspecialchars((string)($item->serial ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-center text-nowrap no-print">
                  <?php if ($canTicket && (string)$item->status !== 'working'): ?>
                    <a href="<?= url($base . '/ticket', ['item_id' => (int)$item->id]) ?>"
                       class="btn btn-sm btn-outline-warning" title="<?= t('classrooms_ticket_item') ?>">
                      <i class="bi bi-ticket-perforated"></i>
                    </a>
                  <?php endif; ?>
                  <?php if ($canEdit): ?>
                    <button type="button" class="btn btn-sm btn-light border" title="<?= t('classrooms_edit') ?>"
                            data-bs-toggle="modal" data-bs-target="#itemFormModal"
                            data-item-id="<?= (int)$item->id ?>"
                            data-item-type="<?= htmlspecialchars((string)$item->item_type, ENT_QUOTES, 'UTF-8') ?>"
                            data-item-quantity="<?= (int)$item->quantity ?>"
                            data-item-status="<?= htmlspecialchars((string)$item->status, ENT_QUOTES, 'UTF-8') ?>"
                            data-item-brand="<?= htmlspecialchars((string)$item->brand_model, ENT_QUOTES, 'UTF-8') ?>"
                            data-item-spec="<?= (int)($item->spec_id ?? 0) ?>"
                            data-item-serial="<?= htmlspecialchars((string)$item->serial, ENT_QUOTES, 'UTF-8') ?>"
                            data-item-notes="<?= htmlspecialchars((string)($item->notes ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                      <i class="bi bi-pencil"></i>
                    </button>
                  <?php endif; ?>
                  <?php if ($canDelete): ?>
                    <form method="POST" action="<?= url($base . '/item_delete') ?>" class="d-inline"
                          onsubmit="return confirm(<?= htmlspecialchars(json_encode(t($isPlaces ? 'places_item_delete_confirm' : 'classrooms_item_delete_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="item_id" value="<?= (int)$item->id ?>">
                      <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>">
                      <button type="submit" class="btn btn-sm btn-light border text-danger" title="<?= t('classrooms_delete') ?>">
                        <i class="bi bi-trash"></i>
                      </button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <?php $timelinePlaceType = $placeType; $timelinePlaceId = (int)$room->id; ?>
  <?php require APPROOT . '/views/inc/place_timeline.php'; ?>
</div>

<?php if ($canCreate || $canEdit): ?>
<div class="modal fade" id="itemFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= url($base . '/item_save') ?>" class="modal-content">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="item_id" id="itemFormId" value="0">
      <input type="hidden" name="classroom_id" value="<?= (int)$room->id ?>">
      <div class="modal-header">
        <h5 class="modal-title" id="itemFormTitle"><?= t('classrooms_item_add') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('classrooms_close') ?>"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-bold"><?= t('classrooms_item') ?> *</label>
          <select name="item_type" id="itemFormType" class="form-select" required>
            <?php foreach (Classroom::itemTypesFor($placeType) as $type): ?>
              <option value="<?= $type ?>"><?= t('classrooms_item_' . $type) ?></option>
            <?php endforeach; ?>
            <option value="__custom"><?= t('classrooms_item_custom') ?></option>
          </select>
        </div>
        <div class="mb-3" id="itemCustomWrap" style="display:none">
          <label class="form-label fw-bold"><?= t('classrooms_item_custom_name') ?> *</label>
          <input type="text" name="item_type_custom" id="itemFormTypeCustom" class="form-control" maxlength="190">
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_quantity') ?></label>
            <input type="number" name="quantity" id="itemFormQuantity" class="form-control" min="0" step="1" value="1">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_status') ?></label>
            <select name="status" id="itemFormStatus" class="form-select">
              <?php foreach (Classroom::STATUSES as $st): ?>
                <option value="<?= $st ?>"><?= t('classrooms_status_' . $st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-12">
            <label class="form-label fw-bold"><?= t('classrooms_device_type') ?></label>
            <select name="spec_id" id="itemFormSpec" class="form-select">
              <option value="0"><?= t('classrooms_device_type_none') ?></option>
              <?php foreach ($specs as $sp): ?>
                <option value="<?= (int)$sp->id ?>" data-spec-name="<?= htmlspecialchars((string)$sp->name, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)$sp->name, ENT_QUOTES, 'UTF-8') ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text"><?= t('classrooms_device_type_none_hint') ?></div>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_brand_model') ?></label>
            <input type="text" name="brand_model" id="itemFormBrand" class="form-control" maxlength="190">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_serial') ?></label>
            <input type="text" name="serial" id="itemFormSerial" class="form-control" maxlength="190" dir="ltr">
          </div>
        </div>
        <div class="mb-3 mt-3">
          <label class="form-label fw-bold"><?= t('classrooms_notes') ?></label>
          <textarea name="notes" id="itemFormNotes" class="form-control" rows="2"></textarea>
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
(function () {
  var typeSelect = document.getElementById('itemFormType');
  var customWrap = document.getElementById('itemCustomWrap');
  var customInput = document.getElementById('itemFormTypeCustom');
  function syncCustom() {
    var isCustom = typeSelect.value === '__custom';
    customWrap.style.display = isCustom ? '' : 'none';
    customInput.required = isCustom;
  }
  typeSelect.addEventListener('change', syncCustom);
  var specSelectEl = document.getElementById('itemFormSpec');
  if (specSelectEl) specSelectEl.addEventListener('change', function () {
    var opt = specSelectEl.options[specSelectEl.selectedIndex];
    var brandInput = document.getElementById('itemFormBrand');
    if (opt && opt.dataset.specName && brandInput && !brandInput.value) {
      brandInput.value = opt.dataset.specName;
    }
  });
  document.getElementById('itemFormModal')?.addEventListener('show.bs.modal', function (e) {
    var b = e.relatedTarget;
    var isEdit = b && b.dataset.itemId;
    var presetTypes = <?= json_encode(Classroom::itemTypesFor($placeType)) ?>;
    document.getElementById('itemFormId').value = isEdit ? b.dataset.itemId : 0;
    if (isEdit && presetTypes.indexOf(b.dataset.itemType) === -1) {
      typeSelect.value = '__custom';
      customInput.value = b.dataset.itemType || '';
    } else {
      typeSelect.value = isEdit ? b.dataset.itemType : presetTypes[0];
      customInput.value = '';
    }
    document.getElementById('itemFormQuantity').value = isEdit ? (b.dataset.itemQuantity || 0) : 1;
    document.getElementById('itemFormStatus').value = isEdit ? (b.dataset.itemStatus || 'working') : 'working';
    document.getElementById('itemFormBrand').value = isEdit ? (b.dataset.itemBrand || '') : '';
    var specSelect = document.getElementById('itemFormSpec');
    if (specSelect) specSelect.value = isEdit ? (b.dataset.itemSpec || 0) : 0;
    document.getElementById('itemFormSerial').value = isEdit ? (b.dataset.itemSerial || '') : '';
    document.getElementById('itemFormNotes').value = isEdit ? (b.dataset.itemNotes || '') : '';
    document.getElementById('itemFormTitle').textContent =
      isEdit ? <?= json_encode(t('classrooms_item_edit'), JSON_UNESCAPED_UNICODE) ?>
             : <?= json_encode(t('classrooms_item_add'), JSON_UNESCAPED_UNICODE) ?>;
    syncCustom();
  });
})();
</script>
<?php endif; ?>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
