<?php require_once APPROOT . '/views/layouts/header.php'; ?>
<?php
  $employees = $data['employees'] ?? [];
  $manageable = $data['manageable'] ?? [];
  $entries = $data['entries'] ?? [];
  $todayByUser = $data['today_by_user'] ?? [];
  $today = (string)($data['today'] ?? date('Y-m-d'));
  $h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
  $manageableIds = array_map(fn($u) => (int)$u->id, $manageable);
  $onLeave = [];
  $onShift = [];
  foreach ($employees as $employee) {
    $entry = $todayByUser[(int)$employee->id] ?? null;
    if ($entry && (string)$entry->type === 'leave') $onLeave[] = [$employee, $entry];
    if ($entry && (string)$entry->type === 'shift') $onShift[] = [$employee, $entry];
  }
  $byDate = [];
  foreach ($entries as $entry) {
    $cursor = max($today, (string)$entry->start_date);
    $last = min((string)($data['range_end'] ?? $today), (string)$entry->end_date);
    while ($cursor <= $last) {
      $byDate[$cursor][] = $entry;
      $cursor = date('Y-m-d', strtotime($cursor . ' +1 day'));
    }
  }
  ksort($byDate);
?>
<div class="page-wrap">
  <?php if (function_exists('flash')) { flash('availability_msg'); flash('access_denied'); } ?>
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-calendar2-check text-primary ms-2"></i><?= t('availability_title') ?></h1>
      <div class="page-sub"><?= t('availability_subtitle') ?></div>
    </div>
    <div class="page-actions no-print">
      <span class="badgex muted" dir="ltr"><?= $h($today) ?></span>
    </div>
  </div>

  <div class="row g-3 mb-3 availability-summary">
    <div class="col-6 col-lg-3">
      <div class="card kpi-stat kpi-accent-primary h-100"><div class="card-body">
        <div class="small fw-bold text-primary mb-1"><?= t('availability_team') ?></div>
        <div class="h2 mb-0 fw-bold" dir="ltr"><?= count($employees) ?></div>
      </div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card kpi-stat kpi-accent-danger h-100"><div class="card-body">
        <div class="small fw-bold text-danger mb-1"><?= t('availability_on_leave_today') ?></div>
        <div class="h2 mb-0 fw-bold" dir="ltr"><?= count($onLeave) ?></div>
      </div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card kpi-stat kpi-accent-success h-100"><div class="card-body">
        <div class="small fw-bold text-success mb-1"><?= t('availability_on_shift_today') ?></div>
        <div class="h2 mb-0 fw-bold" dir="ltr"><?= count($onShift) ?></div>
      </div></div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card kpi-stat kpi-accent-warning h-100"><div class="card-body">
        <div class="small fw-bold text-warning mb-1"><?= t('availability_available_today') ?></div>
        <div class="h2 mb-0 fw-bold" dir="ltr"><?= max(0, count($employees) - count($onLeave)) ?></div>
      </div></div>
    </div>
  </div>

  <?php if ($onLeave !== [] || $onShift !== []): ?>
  <div class="card mb-3 availability-today-card">
    <div class="card-header"><i class="bi bi-people text-primary ms-1"></i><?= t('availability_today') ?></div>
    <div class="card-body">
      <div class="availability-people">
        <?php foreach (array_merge($onLeave, $onShift) as [$employee, $entry]): ?>
          <span class="availability-person <?= (string)$entry->type === 'leave' ? 'is-leave' : 'is-shift' ?>">
            <i class="bi <?= (string)$entry->type === 'leave' ? 'bi-calendar-x' : 'bi-calendar-check' ?>"></i>
            <strong><?= $h($employee->name ?? '') ?></strong>
            <span><?= t((string)$entry->type === 'leave' ? 'availability_leave' : 'availability_shift') ?></span>
            <span dir="ltr"><?= $h($entry->start_date) ?> – <?= $h($entry->end_date) ?></span>
          </span>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!empty($data['can_manage'])): ?>
  <div class="card mb-3 no-print">
    <div class="card-header"><i class="bi bi-plus-circle text-primary ms-1"></i><?= t('availability_add') ?></div>
    <div class="card-body">
      <form method="post" action="<?= $h(url('availability/index')) ?>" class="row g-3 align-items-end">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="action" value="save">
        <div class="col-12 col-md-4">
          <label class="form-label fw-bold" for="availabilityUser"><?= t('availability_employee') ?></label>
          <select class="form-select select-soft" id="availabilityUser" name="user_id" required>
            <option value=""><?= t('availability_choose_employee') ?></option>
            <?php foreach ($manageable as $employee): ?>
              <option value="<?= (int)$employee->id ?>"><?= $h($employee->name ?? '') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-2">
          <label class="form-label fw-bold" for="availabilityType"><?= t('availability_type') ?></label>
          <select class="form-select select-soft" id="availabilityType" name="type" required>
            <option value="leave"><?= t('availability_leave') ?></option>
            <option value="shift"><?= t('availability_shift') ?></option>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="availabilityStart"><?= t('availability_start') ?></label>
          <input class="form-control input-soft" id="availabilityStart" type="date" name="start_date"
                 value="<?= $h($today) ?>" required>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="availabilityEnd"><?= t('availability_end') ?></label>
          <input class="form-control input-soft" id="availabilityEnd" type="date" name="end_date"
                 value="<?= $h($today) ?>" required>
        </div>
        <div class="col-12 col-md-2">
          <button class="btn btn-primary w-100" type="submit">
            <i class="bi bi-check2-circle ms-1"></i><?= t('availability_save') ?>
          </button>
        </div>
        <div class="col-12">
          <label class="form-label fw-bold" for="availabilityNote"><?= t('availability_note') ?></label>
          <input class="form-control input-soft" id="availabilityNote" type="text" name="note" maxlength="255"
                 placeholder="<?= $h(t('availability_note_placeholder')) ?>">
          <div class="help mt-1"><?= t('availability_manage_hint') ?></div>
        </div>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <div class="card">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
      <span><i class="bi bi-calendar3 text-primary ms-1"></i><?= t('availability_next_30') ?></span>
      <span class="badgex muted" dir="ltr"><?= count($entries) ?></span>
    </div>
    <div class="card-body">
      <?php if ($byDate === []): ?>
        <div class="text-center py-4 td-muted">
          <i class="bi bi-calendar2-check fs-1 d-block mb-2 opacity-50"></i>
          <?= t('availability_empty') ?>
        </div>
      <?php else: ?>
        <div class="availability-calendar">
          <?php foreach ($byDate as $date => $dayEntries): ?>
            <section class="availability-day <?= $date === $today ? 'is-today' : '' ?>">
              <div class="availability-day-head">
                <strong dir="ltr"><?= $h($date) ?></strong>
                <?php if ($date === $today): ?><span class="badgex ok"><?= t('availability_today_badge') ?></span><?php endif; ?>
              </div>
              <?php foreach ($dayEntries as $entry): ?>
                <div class="availability-entry <?= (string)$entry->type === 'leave' ? 'is-leave' : 'is-shift' ?>">
                  <div class="availability-entry-main">
                    <strong><?= $h($entry->user_name ?? '') ?></strong>
                    <span class="badgex <?= (string)$entry->type === 'leave' ? 'danger' : 'ok' ?>">
                      <?= t((string)$entry->type === 'leave' ? 'availability_leave' : 'availability_shift') ?>
                    </span>
                    <span class="small td-muted" dir="ltr"><?= $h($entry->start_date) ?> – <?= $h($entry->end_date) ?></span>
                    <?php if (trim((string)($entry->note ?? '')) !== ''
                        && ((int)$entry->user_id === (int)($_SESSION['user_id'] ?? 0)
                            || in_array((int)$entry->user_id, $manageableIds, true))): ?>
                      <span class="small td-muted"><?= $h($entry->note) ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if ($date === max($today, (string)$entry->start_date)
                      && in_array((int)$entry->user_id, $manageableIds, true)): ?>
                    <form method="post" action="<?= $h(url('availability/index')) ?>" class="no-print"
                          onsubmit="return confirm(<?= $h(json_encode(t('availability_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$entry->id ?>">
                      <button class="btn btn-sm btn-outline-danger rounded-pill px-3" type="submit">
                        <i class="bi bi-trash ms-1"></i><?= t('availability_delete') ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </section>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
(function(){
  var start=document.getElementById('availabilityStart');
  var end=document.getElementById('availabilityEnd');
  if(!start||!end) return;
  start.addEventListener('change',function(){
    if(start.value&&(!end.value||end.value<start.value)) end.value=start.value;
    end.min=start.value||'';
  });
  end.min=start.value||'';
})();
</script>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
