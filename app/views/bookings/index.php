<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$bookings   = $data['bookings'] ?? [];
$weekDays   = $data['week_days'] ?? [];
$filters    = $data['filters'] ?? [];
$places     = $data['places'] ?? ['lab' => [], 'classroom' => [], 'office' => []];
$campuses   = $data['campuses'] ?? [];
$editing    = $data['editing'] ?? null;
$canCreateLab       = !empty($data['can_create_lab']);
$canCreateClassroom = !empty($data['can_create_classroom']);
$canCreateOffice = !empty($data['can_create_office']);
$canCreate = $canCreateLab || $canCreateClassroom || $canCreateOffice;
$bookedFor = $data['booked_for'] ?? ['users' => [], 'beneficiaries' => []];
$maintenanceAttention = $data['maintenance_attention'] ?? [];
$today = (string)($data['today'] ?? date('Y-m-d'));
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$placeValue = fn($type, $id) => $type . ':' . (int)$id;
$editPlace = $editing ? $placeValue($editing->place_type, $editing->place_id) : '';
$editFor = '';
if ($editing) {
    if ((int)($editing->booked_by_user_id ?? 0) > 0) {
        $editFor = 'user:' . (int)$editing->booked_by_user_id;
    } elseif ((int)($editing->beneficiary_id ?? 0) > 0) {
        $editFor = 'beneficiary:' . (int)$editing->beneficiary_id;
    }
}
$dayName = function (string $date): string {
    $names = ['bookings_day_sun', 'bookings_day_mon', 'bookings_day_tue',
        'bookings_day_wed', 'bookings_day_thu', 'bookings_day_fri', 'bookings_day_sat'];
    return t($names[(int)date('w', strtotime($date))]);
};
$statusBadge = function ($booking) {
    return (string)$booking->status === 'cancelled'
        ? '<span class="badge bg-secondary">' . t('bookings_status_cancelled') . '</span>'
        : '<span class="badge bg-success">' . t('bookings_status_confirmed') . '</span>';
};
$typeLabel = fn($type) => t($type === 'lab' ? 'bookings_type_lab' : ($type === 'office' ? 'bookings_type_office' : 'bookings_type_classroom'));
$maintBadge = fn($booking) => !empty($booking->maintenance_tickets)
    ? ' <span class="badge booking-maint-badge"><i class="bi bi-tools"></i> ' . t('bookings_maint_badge') . '</span>' : '';
$placeWarning = function ($place): string {
    $parts = [];
    if ((int)($place['open_tickets'] ?? 0) > 0) {
        $parts[] = t('bookings_warn_open_tickets', ['count' => (int)$place['open_tickets']]);
    }
    if ((int)($place['readiness'] ?? 0) < 100) {
        $parts[] = t('bookings_warn_readiness', ['percent' => (int)$place['readiness']]);
    }
    return $parts === [] ? '' : t('bookings_warn_place', [
        'place' => (string)$place['name'], 'details' => implode(' ', $parts),
    ]) . ' ' . t('bookings_warn_allowed');
};
$equipmentLabels = function ($place): string {
    $labels = [];
    foreach ((array)($place['equipment'] ?? []) as $key => $value) {
        $labels[] = $value === true ? (string)$key : (string)$value;
    }
    return implode('، ', array_slice(array_unique($labels), 0, 6));
};
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-calendar-week text-primary"></i> <?= t('bookings_title') ?></h1>
      <div class="page-sub"><?= t('bookings_subtitle') ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-light border" href="<?= url('bookings/index', ['week' => $data['prev_week']]) ?>">
        <i class="bi bi-chevron-right"></i> <?= t('bookings_prev_week') ?>
      </a>
      <a class="btn btn-light border" href="<?= url('bookings/index') ?>"><?= t('bookings_this_week') ?></a>
      <a class="btn btn-light border" href="<?= url('bookings/index', ['week' => $data['next_week']]) ?>">
        <?= t('bookings_next_week') ?> <i class="bi bi-chevron-left"></i>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('bookings_msg'); } ?>

  <?php if (!empty($maintenanceAttention)): ?>
  <div class="cardx p-3 mb-4 booking-maint-panel">
    <h5 class="fw-bold mb-1">
      <i class="bi bi-tools"></i>
      <?= t('bookings_maint_title', ['count' => count($maintenanceAttention)]) ?>
    </h5>
    <div class="small mb-3"><?= t('bookings_maint_hint') ?></div>
    <div class="row g-3">
      <?php foreach ($maintenanceAttention as $item): ?>
        <?php $booking = $item['booking']; ?>
        <div class="col-12 col-xl-6">
          <div class="booking-maint-card p-3 h-100" id="booking-maintenance-<?= (int)$booking->id ?>">
            <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
              <div class="fw-bold"><?= $h($booking->title) ?><?= $maintBadge($booking) ?></div>
              <div class="small" dir="ltr">
                <?= $h($booking->booking_date) ?>
                <?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?>
              </div>
            </div>
            <div class="small text-muted mt-1">
              <?= $h($typeLabel($booking->place_type) . ' · ' . $booking->place_name) ?>
              <?php if (trim((string)$booking->campus) !== ''): ?>· <?= $h($booking->campus) ?><?php endif; ?>
              <?php if (trim((string)$booking->building) !== ''): ?>· <?= $h($booking->building) ?><?php endif; ?>
              · <?= $h($booking->booked_by_name) ?>
            </div>
            <?php if (!empty($item['tickets'])): ?>
              <div class="small mt-1">
                <?= t('bookings_maint_tickets', ['tickets' => implode('، ', array_map(fn($id) => '#' . (int)$id, $item['tickets']))]) ?>
              </div>
            <?php endif; ?>

            <div class="fw-bold mt-3 mb-2"><?= t('bookings_maint_alternatives') ?></div>
            <?php if (empty($item['alternatives'])): ?>
              <div class="small text-muted"><?= t('bookings_maint_no_alternatives') ?></div>
            <?php endif; ?>
            <?php foreach ($item['alternatives'] as $alt): ?>
              <div class="booking-alt d-flex flex-wrap align-items-center gap-2 p-2 mb-2">
                <div class="flex-grow-1" style="min-width:180px">
                  <div class="fw-bold">
                    <?= $h($alt['name']) ?>
                    <?php if (trim((string)$alt['building']) !== '' && trim((string)$alt['building']) === trim((string)$booking->building) && trim((string)$alt['campus']) === trim((string)$booking->campus)): ?>
                      <span class="badge booking-alt-chip"><?= t('bookings_maint_same_building') ?></span>
                    <?php elseif (trim((string)$alt['campus']) !== '' && trim((string)$alt['campus']) === trim((string)$booking->campus)): ?>
                      <span class="badge booking-alt-chip"><?= t('bookings_maint_same_campus') ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="small text-muted">
                    <?php if (trim((string)$alt['campus']) !== ''): ?><?= $h($alt['campus']) ?><?php endif; ?>
                    <?php if (trim((string)$alt['building']) !== ''): ?>· <?= $h($alt['building']) ?><?php endif; ?>
                    <?php if ((int)$alt['capacity'] > 0): ?>· <?= t('bookings_maint_capacity', ['count' => (int)$alt['capacity']]) ?><?php endif; ?>
                    · <?= t('bookings_maint_readiness', ['percent' => (int)$alt['readiness']]) ?>
                  </div>
                  <?php $eq = $equipmentLabels($alt); if ($eq !== ''): ?>
                    <div class="small text-muted"><?= $h($eq) ?></div>
                  <?php endif; ?>
                </div>
                <?php if (!empty($booking->can_manage)): ?>
                  <form method="POST" action="<?= url('bookings/move') ?>"
                        onsubmit="return confirm(<?= $h(json_encode(t('bookings_move_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                    <input type="hidden" name="place" value="<?= $h($alt['type'] . ':' . (int)$alt['id']) ?>">
                    <input type="hidden" name="booking_date" value="<?= $h($booking->booking_date) ?>">
                    <input type="hidden" name="start_time" value="<?= $h(substr((string)$booking->start_time, 0, 5)) ?>">
                    <input type="hidden" name="end_time" value="<?= $h(substr((string)$booking->end_time, 0, 5)) ?>">
                    <button type="submit" class="btn btn-primary">
                      <i class="bi bi-arrow-left-right"></i> <?= t('bookings_maint_move_here') ?>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>

            <?php if (!empty($item['nearest_times'])): ?>
              <div class="fw-bold mt-3 mb-2"><?= t('bookings_maint_nearest_times') ?></div>
              <?php foreach ($item['nearest_times'] as $slot): ?>
                <?php $alt = $slot['place']; ?>
                <div class="booking-alt d-flex flex-wrap align-items-center gap-2 p-2 mb-2">
                  <div class="flex-grow-1" style="min-width:180px">
                    <div class="fw-bold"><?= $h($alt['name']) ?></div>
                    <div class="small text-muted">
                      <span dir="ltr"><?= $h($slot['date']) ?> <?= $h($slot['start']) ?>–<?= $h($slot['end']) ?></span>
                      <?php if (trim((string)$alt['campus']) !== ''): ?>· <?= $h($alt['campus']) ?><?php endif; ?>
                      <?php if (trim((string)$alt['building']) !== ''): ?>· <?= $h($alt['building']) ?><?php endif; ?>
                      <?php if ((int)$alt['capacity'] > 0): ?>· <?= t('bookings_maint_capacity', ['count' => (int)$alt['capacity']]) ?><?php endif; ?>
                      · <?= t('bookings_maint_readiness', ['percent' => (int)$alt['readiness']]) ?>
                    </div>
                    <?php $eq = $equipmentLabels($alt); if ($eq !== ''): ?>
                      <div class="small text-muted"><?= $h($eq) ?></div>
                    <?php endif; ?>
                  </div>
                  <?php if (!empty($booking->can_manage)): ?>
                    <form method="POST" action="<?= url('bookings/move') ?>"
                          onsubmit="return confirm(<?= $h(json_encode(t('bookings_move_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                      <input type="hidden" name="place" value="<?= $h($alt['type'] . ':' . (int)$alt['id']) ?>">
                      <input type="hidden" name="booking_date" value="<?= $h($slot['date']) ?>">
                      <input type="hidden" name="start_time" value="<?= $h($slot['start']) ?>">
                      <input type="hidden" name="end_time" value="<?= $h($slot['end']) ?>">
                      <button type="submit" class="btn btn-outline-primary">
                        <i class="bi bi-clock"></i> <?= t('bookings_maint_move_here') ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>

            <?php if (empty($booking->can_manage) && !empty($booking->is_mine)): ?>
              <div class="small text-muted mt-2"><?= t('bookings_maint_ask_staff') ?></div>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2 mt-3">
              <?php if (!empty($item['whatsapp_url'])): ?>
                <a class="btn btn-success" target="_blank" rel="noopener noreferrer"
                   href="<?= $h($item['whatsapp_url']) ?>">
                  <i class="bi bi-whatsapp"></i> <?= t('bookings_maint_whatsapp') ?>
                </a>
              <?php endif; ?>
              <?php if (!empty($booking->can_manage)): ?>
                <form method="POST" action="<?= url('bookings/cancel') ?>"
                      onsubmit="return confirm(<?= $h(json_encode(t('bookings_maint_cancel_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                  <button type="submit" class="btn btn-outline-danger">
                    <i class="bi bi-x-circle"></i> <?= t('bookings_cancel') ?>
                  </button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($canCreate || $editing): ?>
  <div class="cardx p-3 mb-4" id="booking-form-card">
    <h5 class="fw-bold mb-3">
      <i class="bi bi-calendar-plus text-primary"></i>
      <?= $editing ? t('bookings_edit_title') : t('bookings_create_title') ?>
    </h5>
    <form method="POST" id="booking-form" action="<?= url($editing ? 'bookings/update' : 'bookings/create') ?>">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$editing->id ?>">
      <?php endif; ?>
      <div class="row g-3">
        <div class="col-12 col-md-4">
          <label class="form-label fw-bold" for="bk-place"><?= t('bookings_place') ?></label>
          <select class="form-select form-select-lg" id="bk-place" name="place" required>
            <option value=""><?= t('bookings_choose_place') ?></option>
            <?php foreach (['lab', 'classroom', 'office'] as $type): ?>
              <?php $canType = $type === 'lab' ? $canCreateLab : ($type === 'office' ? $canCreateOffice : $canCreateClassroom); ?>
              <?php if (!$canType && !($editing && $editing->place_type === $type)) { continue; } ?>
              <?php foreach (($places[$type] ?? []) as $campus => $campusPlaces): ?>
                <optgroup label="<?= $h($typeLabel($type) . ' — ' . ($campus !== '' ? $campus : t('bookings_no_campus'))) ?>">
                  <?php foreach ($campusPlaces as $place): ?>
                    <?php $value = $placeValue($place['type'], $place['id']); ?>
                    <option value="<?= $h($value) ?>" data-warning="<?= $h($placeWarning($place)) ?>"
                            <?= $editPlace === $value ? 'selected' : '' ?>>
                      <?= $h($place['name'] . ($place['building'] !== '' ? ' — ' . $place['building'] : '')) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </select>
          <div class="alert alert-warning mt-2 mb-0 booking-place-warning" id="bk-place-warning" hidden></div>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label fw-bold" for="bk-title"><?= t('bookings_booking_title') ?></label>
          <input type="text" class="form-control form-control-lg" id="bk-title" name="title" required
                 maxlength="190" value="<?= $h($editing->title ?? '') ?>"
                 placeholder="<?= $h(t('bookings_booking_title_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label fw-bold" for="bk-purpose"><?= t('bookings_purpose') ?></label>
          <input type="text" class="form-control form-control-lg" id="bk-purpose" name="purpose"
                 maxlength="255" value="<?= $h($editing->purpose ?? '') ?>"
                 placeholder="<?= $h(t('bookings_purpose_placeholder')) ?>">
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label fw-bold" for="bk-date"><?= t('bookings_date') ?></label>
          <input type="date" class="form-control form-control-lg" id="bk-date" name="booking_date" required
                 value="<?= $h($editing->booking_date ?? ($filters['date'] !== '' ? $filters['date'] : $today)) ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="bk-start"><?= t('bookings_start') ?></label>
          <input type="time" class="form-control form-control-lg" id="bk-start" name="start_time" required
                 value="<?= $h($editing ? substr((string)$editing->start_time, 0, 5) : '08:00') ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="bk-end"><?= t('bookings_end') ?></label>
          <input type="time" class="form-control form-control-lg" id="bk-end" name="end_time" required
                 value="<?= $h($editing ? substr((string)$editing->end_time, 0, 5) : '10:00') ?>">
        </div>
        <div class="col-12 col-md-5">
          <label class="form-label fw-bold" for="bk-for"><?= t('bookings_booked_for') ?></label>
          <select class="form-select form-select-lg" id="bk-for" name="booked_for">
            <option value=""><?= t('bookings_booked_for_me', ['name' => $data['current_user_name'] ?? '']) ?></option>
            <?php if (!empty($bookedFor['users'])): ?>
              <optgroup label="<?= $h(t('bookings_employees')) ?>">
                <?php foreach ($bookedFor['users'] as $user): ?>
                  <option value="user:<?= (int)$user['id'] ?>"
                    <?= $editFor === 'user:' . (int)$user['id'] ? 'selected' : '' ?>><?= $h($user['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
            <?php if (!empty($bookedFor['beneficiaries'])): ?>
              <optgroup label="<?= $h(t('bookings_beneficiaries')) ?>">
                <?php foreach ($bookedFor['beneficiaries'] as $beneficiary): ?>
                  <option value="beneficiary:<?= (int)$beneficiary['id'] ?>"
                    <?= $editFor === 'beneficiary:' . (int)$beneficiary['id'] ? 'selected' : '' ?>><?= $h($beneficiary['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
          </select>
          <input type="text" class="form-control mt-2" name="booked_by_name" maxlength="190"
                 value="<?= $h($editing && $editFor === '' ? $editing->booked_by_name : '') ?>"
                 placeholder="<?= $h(t('bookings_booked_for_name_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-7">
          <label class="form-label fw-bold" for="bk-notes"><?= t('bookings_notes') ?></label>
          <input type="text" class="form-control form-control-lg" id="bk-notes" name="notes"
                 value="<?= $h($editing->notes ?? '') ?>"
                 placeholder="<?= $h(t('bookings_notes_placeholder')) ?>">
        </div>
        <?php if ($editing): ?>
          <div class="col-6 col-md-3">
            <label class="form-label fw-bold" for="bk-status"><?= t('bookings_status') ?></label>
            <select class="form-select form-select-lg" id="bk-status" name="status">
              <option value="confirmed" <?= $editing->status === 'confirmed' ? 'selected' : '' ?>>
                <?= t('bookings_status_confirmed') ?>
              </option>
              <option value="cancelled" <?= $editing->status === 'cancelled' ? 'selected' : '' ?>>
                <?= t('bookings_status_cancelled') ?>
              </option>
            </select>
          </div>
          <div class="col-12 col-md-9 d-flex align-items-end gap-2">
            <button type="submit" class="btn btn-primary btn-lg">
              <i class="bi bi-check2"></i> <?= t('bookings_save') ?>
            </button>
            <a href="<?= url('bookings/index', ['week' => $editing->booking_date]) ?>"
               class="btn btn-light border btn-lg"><?= t('bookings_cancel_edit') ?></a>
          </div>
          <div class="col-12 small text-muted"><?= t('bookings_edit_one_hint') ?></div>
        <?php else: ?>
          <div class="col-12 col-md-5 d-flex align-items-end gap-3 flex-wrap">
            <div class="form-check form-switch fs-6">
              <input class="form-check-input" type="checkbox" id="bk-repeat" name="repeat_weekly" value="1">
              <label class="form-check-label fw-bold" for="bk-repeat"><?= t('bookings_repeat_weekly') ?></label>
            </div>
            <div>
              <label class="form-label fw-bold mb-1" for="bk-weeks"><?= t('bookings_repeat_weeks') ?></label>
              <input type="number" class="form-control" id="bk-weeks" name="repeat_weeks"
                     min="2" max="16" value="4" style="width:110px">
            </div>
          </div>
          <div class="col-12 col-md-7 d-flex align-items-end">
            <button type="submit" class="btn btn-primary btn-lg w-100">
              <i class="bi bi-calendar-plus"></i> <?= t('bookings_create') ?>
            </button>
          </div>
        <?php endif; ?>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <div class="cardx p-3 mb-4 no-print">
    <form method="GET" action="<?= url('bookings/index') ?>">
      <div class="row g-3 align-items-end">
        <div class="col-12 col-md-3">
          <label class="form-label fw-bold" for="f-campus"><?= t('bookings_campus') ?></label>
          <select class="form-select" id="f-campus" name="campus">
            <option value=""><?= t('bookings_all_campuses') ?></option>
            <?php foreach ($campuses as $campus): ?>
              <option value="<?= $h($campus) ?>" <?= ($filters['campus'] ?? '') === $campus ? 'selected' : '' ?>>
                <?= $h($campus) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label fw-bold" for="f-place"><?= t('bookings_place') ?></label>
          <select class="form-select" id="f-place" name="place">
            <option value=""><?= t('bookings_all_places') ?></option>
            <?php foreach (['lab', 'classroom', 'office'] as $type): ?>
              <?php foreach (($places[$type] ?? []) as $campus => $campusPlaces): ?>
                <optgroup label="<?= $h($typeLabel($type) . ' — ' . ($campus !== '' ? $campus : t('bookings_no_campus'))) ?>">
                  <?php foreach ($campusPlaces as $place): ?>
                    <?php $value = $placeValue($place['type'], $place['id']); ?>
                    <option value="<?= $h($value) ?>" <?= ($filters['place'] ?? '') === $value ? 'selected' : '' ?>>
                      <?= $h($place['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="f-date"><?= t('bookings_date') ?></label>
          <input type="date" class="form-control" id="f-date" name="date"
                 value="<?= $h($filters['date'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="f-status"><?= t('bookings_status') ?></label>
          <select class="form-select" id="f-status" name="status">
            <option value=""><?= t('bookings_all_statuses') ?></option>
            <option value="confirmed" <?= ($filters['status'] ?? '') === 'confirmed' ? 'selected' : '' ?>>
              <?= t('bookings_status_confirmed') ?>
            </option>
            <option value="cancelled" <?= ($filters['status'] ?? '') === 'cancelled' ? 'selected' : '' ?>>
              <?= t('bookings_status_cancelled') ?>
            </option>
          </select>
        </div>
        <div class="col-12 col-md-2">
          <div class="form-check form-switch fs-6 mb-2">
            <input class="form-check-input" type="checkbox" id="f-mine" name="mine" value="1"
                   <?= !empty($filters['mine']) ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold" for="f-mine"><?= t('bookings_mine') ?></label>
          </div>
          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
              <i class="bi bi-funnel"></i> <?= t('bookings_apply') ?>
            </button>
            <a href="<?= url('bookings/index') ?>" class="btn btn-light border"><?= t('bookings_clear') ?></a>
          </div>
        </div>
      </div>
    </form>
  </div>

  <?php if (($filters['view'] ?? 'week') === 'week' && empty($filters['mine']) && ($filters['date'] ?? '') === ''): ?>
  <h5 class="fw-bold mb-3">
    <?= t('bookings_week_of', ['from' => $data['week_start'], 'to' => $data['week_end']]) ?>
  </h5>
  <div class="row g-3 mb-4">
    <?php foreach ($weekDays as $day): ?>
      <div class="col-12 col-md-6 col-xl" style="min-width:0">
        <div class="cardx p-3 h-100 <?= $day['date'] === $today ? 'border border-primary' : '' ?>">
          <div class="fw-bold mb-1"><?= $h($dayName($day['date'])) ?></div>
          <div class="small text-muted mb-3" dir="ltr"><?= $h($day['date']) ?></div>
          <?php if (empty($day['bookings'])): ?>
            <div class="small text-muted"><?= t('bookings_day_empty') ?></div>
          <?php endif; ?>
          <?php foreach ($day['bookings'] as $booking): ?>
            <div class="border rounded p-2 mb-2 <?= $booking->status === 'cancelled' ? 'opacity-50' : '' ?> <?= !empty($booking->maintenance_tickets) ? 'booking-affected' : '' ?>">
              <div class="fw-bold small" dir="ltr">
                <?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?>
              </div>
              <div class="fw-bold"><?= $h($booking->title) ?></div>
              <div class="small text-muted">
                <?= $h($typeLabel($booking->place_type) . ' · ' . $booking->place_name) ?>
                <?php if (trim((string)$booking->campus) !== ''): ?>· <?= $h($booking->campus) ?><?php endif; ?>
              </div>
              <div class="small"><?= $h($booking->booked_by_name) ?> <?= $statusBadge($booking) ?><?= $maintBadge($booking) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <h5 class="fw-bold mb-3"><?= t('bookings_list_title', ['count' => count($bookings)]) ?></h5>
  <?php if (empty($bookings)): ?>
    <div class="cardx p-4 text-center text-muted"><?= t('bookings_empty') ?></div>
  <?php else: ?>
    <div class="cardx p-0 overflow-hidden d-none d-md-block">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead>
            <tr>
              <th><?= t('bookings_date') ?></th>
              <th><?= t('bookings_time') ?></th>
              <th><?= t('bookings_place') ?></th>
              <th><?= t('bookings_booking_title') ?></th>
              <th><?= t('bookings_booked_for') ?></th>
              <th><?= t('bookings_status') ?></th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($bookings as $booking): ?>
              <tr class="<?= $booking->status === 'cancelled' ? 'opacity-50' : '' ?> <?= !empty($booking->maintenance_tickets) ? 'booking-affected-row' : '' ?>">
                <td>
                  <div class="fw-bold"><?= $h($dayName((string)$booking->booking_date)) ?></div>
                  <div class="small text-muted" dir="ltr"><?= $h($booking->booking_date) ?></div>
                </td>
                <td dir="ltr" class="fw-bold">
                  <?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?>
                </td>
                <td>
                  <div class="fw-bold"><?= $h($booking->place_name) ?></div>
                  <div class="small text-muted">
                    <?= $h($typeLabel($booking->place_type)) ?>
                    <?php if (trim((string)$booking->campus) !== ''): ?>· <?= $h($booking->campus) ?><?php endif; ?>
                    <?php if (trim((string)$booking->building) !== ''): ?>· <?= $h($booking->building) ?><?php endif; ?>
                  </div>
                </td>
                <td>
                  <div class="fw-bold"><?= $h($booking->title) ?></div>
                  <?php if (trim((string)$booking->purpose) !== ''): ?>
                    <div class="small text-muted"><?= $h($booking->purpose) ?></div>
                  <?php endif; ?>
                  <?php if (trim((string)($booking->notes ?? '')) !== ''): ?>
                    <div class="small text-muted"><?= $h($booking->notes) ?></div>
                  <?php endif; ?>
                </td>
                <td><?= $h($booking->booked_by_name) ?></td>
                <td><?= $statusBadge($booking) ?><?= $maintBadge($booking) ?></td>
                <td class="text-nowrap">
                  <?php if (!empty($booking->can_manage)): ?>
                    <a class="btn btn-sm btn-outline-primary"
                       href="<?= url('bookings/index', ['edit' => (int)$booking->id]) ?>#booking-form-card">
                      <i class="bi bi-pencil"></i> <?= t('bookings_edit') ?>
                    </a>
                    <?php if ($booking->status !== 'cancelled'): ?>
                      <form method="POST" action="<?= url('bookings/cancel') ?>" class="d-inline"
                            onsubmit="return confirm(<?= $h(json_encode(t('bookings_cancel_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                        <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                          <i class="bi bi-x-circle"></i> <?= t('bookings_cancel') ?>
                        </button>
                      </form>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="row g-3 d-md-none">
      <?php foreach ($bookings as $booking): ?>
        <div class="col-12">
          <div class="cardx p-3 <?= $booking->status === 'cancelled' ? 'opacity-50' : '' ?> <?= !empty($booking->maintenance_tickets) ? 'booking-affected' : '' ?>">
            <div class="d-flex justify-content-between align-items-start gap-2">
              <div class="fw-bold"><?= $h($booking->title) ?><?= $maintBadge($booking) ?></div>
              <?= $statusBadge($booking) ?>
            </div>
            <div class="small text-muted mt-1">
              <?= $h($dayName((string)$booking->booking_date)) ?>
              <span dir="ltr"><?= $h($booking->booking_date) ?></span> ·
              <span dir="ltr" class="fw-bold">
                <?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?>
              </span>
            </div>
            <div class="mt-2">
              <span class="fw-bold"><?= $h($booking->place_name) ?></span>
              <span class="small text-muted">
                <?= $h($typeLabel($booking->place_type)) ?>
                <?php if (trim((string)$booking->campus) !== ''): ?>· <?= $h($booking->campus) ?><?php endif; ?>
                <?php if (trim((string)$booking->building) !== ''): ?>· <?= $h($booking->building) ?><?php endif; ?>
              </span>
            </div>
            <?php if (trim((string)$booking->purpose) !== ''): ?>
              <div class="small text-muted"><?= $h($booking->purpose) ?></div>
            <?php endif; ?>
            <div class="small mt-1"><?= t('bookings_booked_for') ?>: <?= $h($booking->booked_by_name) ?></div>
            <?php if (!empty($booking->can_manage)): ?>
              <div class="d-flex gap-2 mt-3">
                <a class="btn btn-outline-primary flex-fill"
                   href="<?= url('bookings/index', ['edit' => (int)$booking->id]) ?>#booking-form-card">
                  <i class="bi bi-pencil"></i> <?= t('bookings_edit') ?>
                </a>
                <?php if ($booking->status !== 'cancelled'): ?>
                  <form method="POST" action="<?= url('bookings/cancel') ?>" class="flex-fill"
                        onsubmit="return confirm(<?= $h(json_encode(t('bookings_cancel_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                    <button type="submit" class="btn btn-outline-danger w-100">
                      <i class="bi bi-x-circle"></i> <?= t('bookings_cancel') ?>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<script>
(function () {
  var select = document.getElementById('bk-place');
  var warning = document.getElementById('bk-place-warning');
  var form = document.getElementById('booking-form');
  if (!select || !warning || !form) return;
  function currentWarning() {
    var option = select.options[select.selectedIndex];
    return option ? (option.getAttribute('data-warning') || '') : '';
  }
  function refresh() {
    var text = currentWarning();
    warning.textContent = text;
    warning.hidden = text === '';
  }
  select.addEventListener('change', refresh);
  refresh();
  form.addEventListener('submit', function (event) {
    var text = currentWarning();
    if (text !== '' && !window.confirm(text + '\n' + <?= json_encode(t('bookings_warn_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)) {
      event.preventDefault();
    }
  });
})();
</script>
<?php require APPROOT . '/views/layouts/footer.php'; ?>
