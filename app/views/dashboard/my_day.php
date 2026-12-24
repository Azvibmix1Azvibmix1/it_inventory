<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<?php
  $assigned  = $data['assigned'] ?? [];
  $followups = $data['followups'] ?? [];
  $bookings  = $data['bookings'] ?? [];
  $tours     = $data['tours'] ?? [];
  $actions   = $data['actions'] ?? [];
  $myAvailability = $data['my_availability'] ?? [];
  $h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
  $total = count($assigned) + count($followups) + count($bookings) + count($tours);
  $cap = 10;
?>

<div class="page-wrap">
  <?php if (function_exists('flash')) { flash('access_denied'); } ?>

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-list-check text-primary ms-2"></i> <?= t('my_day_title') ?>
      </h1>
      <div class="page-sub"><?= t('my_day_subtitle') ?></div>
    </div>
    <div class="page-actions no-print">
      <span class="badgex muted" dir="ltr"><?= $h(date('Y-m-d')) ?></span>
    </div>
  </div>

  <?php if ($actions !== []): ?>
  <div class="d-flex flex-wrap gap-2 mb-4 no-print">
    <?php foreach ($actions as $action): ?>
      <a href="<?= $h($action['url']) ?>"
         class="btn <?= !empty($action['primary']) ? 'btn-primary' : 'btn-outline-primary btn-soft' ?>">
        <i class="bi <?= $h($action['icon']) ?> ms-1"></i> <?= t($action['label']) ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($myAvailability !== []): ?>
    <?php foreach ($myAvailability as $entry): ?>
      <?php $todayRiyadh = (new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))->format('Y-m-d');
            $isToday = (string)$entry->start_date <= $todayRiyadh && (string)$entry->end_date >= $todayRiyadh; ?>
      <div class="alert <?= (string)$entry->type === 'leave' ? 'alert-warning' : 'alert-success' ?> d-flex flex-wrap align-items-center gap-2">
        <i class="bi <?= (string)$entry->type === 'leave' ? 'bi-calendar-x' : 'bi-calendar-check' ?>"></i>
        <span>
          <?php if ($isToday): ?>
            <?= t((string)$entry->type === 'leave' ? 'availability_my_today_leave' : 'availability_my_today_shift',
              ['date' => (string)$entry->end_date]) ?>
          <?php else: ?>
            <?= t('availability_my_upcoming', [
              'type' => t((string)$entry->type === 'leave' ? 'availability_leave' : 'availability_shift'),
              'start' => (string)$entry->start_date,
              'end' => (string)$entry->end_date,
            ]) ?>
          <?php endif; ?>
          <?php if (trim((string)($entry->note ?? '')) !== ''): ?> · <?= $h($entry->note) ?><?php endif; ?>
        </span>
        <?php if ((function_exists('can') && can('tickets.view'))
            || (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('isManager') && isManager())): ?>
        <a class="btn btn-sm btn-outline-primary rounded-pill px-3 ms-auto no-print" href="<?= url('availability/index') ?>">
          <?= t('availability_dashboard_open') ?>
        </a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php if ($total === 0): ?>
    <div class="card my-day-empty">
      <div class="card-body text-center py-5">
        <i class="bi bi-check2-circle fs-1 d-block mb-2 text-success"></i>
        <div class="fw-bold"><?= t('my_day_empty') ?></div>
      </div>
    </div>
  <?php else: ?>
  <div class="row g-3 mb-4 my-day-summary">
    <?php if (!empty($data['can_tickets'])): ?>
    <div class="col-6 col-lg-3">
      <a class="card kpi-stat kpi-accent-danger h-100 dash-kpi-link" href="#my-day-tickets">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-danger mb-1"><?= t('my_day_assigned') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= count($assigned) ?></div>
          </div>
          <div class="icon-circle bg-danger-soft"><i class="bi bi-ticket-perforated"></i></div>
        </div>
      </a>
    </div>
    <?php endif; ?>
    <?php if (!empty($data['can_bookings'])): ?>
    <div class="col-6 col-lg-3">
      <a class="card kpi-stat kpi-accent-primary h-100 dash-kpi-link" href="#my-day-bookings">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-primary mb-1"><?= t('my_day_bookings') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= count($bookings) ?></div>
          </div>
          <div class="icon-circle bg-primary-soft"><i class="bi bi-calendar-week"></i></div>
        </div>
      </a>
    </div>
    <?php endif; ?>
    <?php if (!empty($data['can_tours'])): ?>
    <div class="col-6 col-lg-3">
      <a class="card kpi-stat kpi-accent-success h-100 dash-kpi-link" href="#my-day-tours">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-success mb-1"><?= t('my_day_tours') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= count($tours) ?></div>
          </div>
          <div class="icon-circle bg-success-soft"><i class="bi bi-clipboard2-check"></i></div>
        </div>
      </a>
    </div>
    <?php endif; ?>
    <?php if (!empty($data['can_tickets'])): ?>
    <div class="col-6 col-lg-3">
      <a class="card kpi-stat kpi-accent-warning h-100 dash-kpi-link" href="#my-day-followups">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-warning mb-1"><?= t('my_day_followups') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= count($followups) ?></div>
          </div>
          <div class="icon-circle bg-warning-soft"><i class="bi bi-hourglass-split"></i></div>
        </div>
      </a>
    </div>
    <?php endif; ?>
  </div>

  <?php
    $ticketSection = function (array $items, string $id, string $titleKey, string $icon, string $viewUrl) use ($h, $cap) {
      if ($items === []) {
        return;
      }
  ?>
  <div class="card mb-3" id="<?= $h($id) ?>">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi <?= $h($icon) ?> text-primary"></i>
        <span><?= t($titleKey) ?></span>
        <span class="badgex muted" dir="ltr"><?= count($items) ?></span>
      </div>
      <a href="<?= $h($viewUrl) ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
        <?= t('my_day_view_tickets') ?>
      </a>
    </div>
    <div class="card-body py-2">
      <?php foreach (array_slice($items, 0, $cap) as $ticket): ?>
      <div class="my-day-row">
        <div class="my-day-row-main">
          <a class="fw-bold text-decoration-none" href="<?= url('tickets/show', ['id' => (int)$ticket->id]) ?>">
            <span dir="ltr">#<?= (int)$ticket->id ?></span> · <?= $h($ticket->subject ?? '') ?>
          </a>
          <div class="small td-muted">
            <?= t('my_day_priority', ['priority' => (string)($ticket->priority ?? '-')]) ?>
            · <?= t('my_day_created', ['date' => substr((string)($ticket->created_at ?? ''), 0, 10)]) ?>
            <?php if (trim((string)($ticket->user_name ?? '')) !== ''): ?>
              · <?= $h($ticket->user_name) ?>
            <?php endif; ?>
          </div>
        </div>
        <div class="my-day-row-badges">
          <?php if (!empty($ticket->dash_overdue)): ?>
            <span class="badgex danger"><?= t('my_day_overdue') ?></span>
          <?php endif; ?>
          <?php if (!empty($ticket->day_followup)): ?>
            <span class="badgex warn"><?= t('my_day_followup_badge') ?></span>
          <?php endif; ?>
          <a class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print"
             href="<?= url('tickets/show', ['id' => (int)$ticket->id]) ?>"><?= t('my_day_open') ?></a>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (count($items) > $cap): ?>
        <div class="small td-muted py-2"><?= t('my_day_more', ['count' => count($items) - $cap]) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <?php }; ?>

  <?php $ticketSection($assigned, 'my-day-tickets', 'my_day_assigned', 'bi-ticket-perforated',
    url('tickets/index', ['assigned_to' => (int)($_SESSION['user_id'] ?? 0)])); ?>

  <?php if ($bookings !== []): ?>
  <div class="card mb-3" id="my-day-bookings">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-calendar-week text-primary"></i>
        <span><?= t('my_day_bookings') ?></span>
        <span class="badgex muted" dir="ltr"><?= count($bookings) ?></span>
      </div>
      <a href="<?= url('bookings/index', ['quick' => 'pending']) ?>"
         class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
        <?= t('my_day_view_bookings') ?>
      </a>
    </div>
    <div class="card-body py-2">
      <?php foreach (array_slice($bookings, 0, $cap) as $booking): ?>
      <div class="my-day-row">
        <div class="my-day-row-main">
          <span class="fw-bold"><?= $h($booking->title ?? '') ?></span>
          <div class="small td-muted">
            <bdi class="booking-place-bidi"><?= $h($booking->place_name ?? '') ?></bdi>
            <?php if (trim((string)($booking->campus ?? '')) !== ''): ?>
              · <bdi class="booking-place-bidi"><?= $h($booking->campus) ?></bdi>
            <?php endif; ?>
            · <span dir="ltr"><?= $h($booking->booking_date ?? '') ?>
              <?= $h(substr((string)($booking->start_time ?? ''), 0, 5)) ?>–<?= $h(substr((string)($booking->end_time ?? ''), 0, 5)) ?></span>
            <?php if (trim((string)($booking->booked_by_name ?? '')) !== ''): ?>
              · <?= $h($booking->booked_by_name) ?>
            <?php endif; ?>
          </div>
        </div>
        <div class="my-day-row-badges">
          <?php if (!empty($booking->day_approve)): ?>
            <span class="badgex warn"><?= t('my_day_approve') ?></span>
          <?php elseif (!empty($booking->day_mine)): ?>
            <span class="badgex ok"><?= t('my_day_mine_today') ?></span>
          <?php endif; ?>
          <span class="badgex muted">
            <?= t((string)($booking->status ?? '') === 'pending'
              ? 'bookings_status_pending' : 'bookings_status_confirmed') ?>
          </span>
          <a class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print"
             href="<?= url('bookings/index', !empty($booking->day_approve)
               ? ['quick' => 'pending'] : ['mine' => '1']) ?>"><?= t('my_day_open') ?></a>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (count($bookings) > $cap): ?>
        <div class="small td-muted py-2"><?= t('my_day_more', ['count' => count($bookings) - $cap]) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($tours !== []): ?>
  <div class="card mb-3" id="my-day-tours">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-clipboard2-check text-primary"></i>
        <span><?= t('my_day_tours') ?></span>
        <span class="badgex muted" dir="ltr"><?= count($tours) ?></span>
      </div>
      <a href="<?= url('inspections/index', ['status' => 'in_progress']) ?>"
         class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
        <?= t('my_day_view_tours') ?>
      </a>
    </div>
    <div class="card-body py-2">
      <?php foreach (array_slice($tours, 0, $cap) as $tour): ?>
      <div class="my-day-row">
        <div class="my-day-row-main">
          <a class="fw-bold text-decoration-none" href="<?= url('inspections/show', ['id' => (int)$tour->id]) ?>">
            <bdi class="booking-place-bidi"><?= $h($tour->campus ?? '') ?></bdi>
            <?php if (trim((string)($tour->building ?? '')) !== ''): ?>
              — <bdi class="booking-place-bidi"><?= $h($tour->building) ?></bdi>
            <?php endif; ?>
          </a>
          <div class="small td-muted">
            <span dir="ltr"><?= $h($tour->tour_date ?? '') ?></span>
            · <?= t('my_day_tour_progress', [
              'checked' => (int)($tour->items_checked ?? 0),
              'total' => (int)($tour->items_total ?? 0),
              'places' => (int)($tour->places_count ?? 0),
            ]) ?>
            <?php if (trim((string)($tour->supervisor_name ?? '')) !== ''): ?>
              · <?= $h($tour->supervisor_name) ?>
            <?php endif; ?>
          </div>
        </div>
        <div class="my-day-row-badges">
          <span class="badgex warn"><?= t('my_day_tour_unfinished') ?></span>
          <?php if (!empty($tour->day_today)): ?>
            <span class="badgex ok"><?= t('my_day_tour_today') ?></span>
          <?php elseif (!empty($tour->day_mine)): ?>
            <span class="badgex muted"><?= t('my_day_tour_mine') ?></span>
          <?php endif; ?>
          <a class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print"
             href="<?= url('inspections/show', ['id' => (int)$tour->id]) ?>"><?= t('my_day_open') ?></a>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (count($tours) > $cap): ?>
        <div class="small td-muted py-2"><?= t('my_day_more', ['count' => count($tours) - $cap]) ?></div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($followups !== []): ?>
    <div class="small td-muted mb-2">
      <?= t('my_day_followups_hint', ['days' => (int)($data['followup_days'] ?? 3)]) ?>
    </div>
  <?php endif; ?>
  <?php $ticketSection($followups, 'my-day-followups', 'my_day_followups', 'bi-hourglass-split',
    url('tickets/index', ['followup' => '1'])); ?>
  <?php endif; ?>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
