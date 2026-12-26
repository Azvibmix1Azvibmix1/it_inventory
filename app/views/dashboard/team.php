<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<?php
  $members = $data['members'] ?? [];
  $tickets = $data['tickets'] ?? [];
  $tours = $data['tours'] ?? [];
  $totals = $data['totals'] ?? [];
  $h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
  $statusLabels = [
    'Open' => 'tickets_status_open',
    'In Progress' => 'tickets_status_in_progress',
    'Resolved' => 'tickets_status_resolved',
    'Closed' => 'tickets_status_closed',
    'Escalated' => 'tickets_status_escalated',
  ];
  $priorityLabels = [
    'حرجة' => 'tickets_priority_critical', 'عالية جداً' => 'tickets_priority_critical',
    'عالية جدا' => 'tickets_priority_critical', 'عاجلة' => 'tickets_priority_critical',
    'عالية' => 'tickets_priority_high', 'متوسطة' => 'tickets_priority_medium',
    'منخفضة' => 'tickets_priority_low',
    'Critical' => 'tickets_priority_critical',
    'High' => 'tickets_priority_high',
    'Medium' => 'tickets_priority_medium',
    'Low' => 'tickets_priority_low',
  ];
?>

<div class="page-wrap team-board">
  <?php if (function_exists('flash')) { flash('access_denied'); } ?>

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-people text-primary ms-2"></i> <?= t('team_title') ?>
      </h1>
      <div class="page-sub"><?= t('team_subtitle') ?></div>
    </div>
  </div>

  <?php if ($members === []): ?>
    <div class="card">
      <div class="card-body text-center py-5">
        <i class="bi bi-people fs-1 d-block mb-2 text-muted"></i>
        <div class="fw-bold"><?= t('team_empty') ?></div>
      </div>
    </div>
  <?php else: ?>
    <div class="row g-3 mb-4">
      <?php
        $cards = [
          ['team_members', (int)($totals['members'] ?? 0), 'bi-people', 'primary'],
          ['team_open_tickets', (int)($totals['open'] ?? 0), 'bi-ticket-perforated', 'danger'],
          ['team_overdue_tickets', (int)($totals['overdue'] ?? 0), 'bi-alarm', 'warning'],
          ['team_closure_pending', (int)($totals['closure_pending'] ?? 0), 'bi-patch-check', 'success'],
        ];
      ?>
      <?php foreach ($cards as [$label, $value, $icon, $color]): ?>
        <div class="col-6 col-lg-3">
          <div class="card kpi-stat kpi-accent-<?= $h($color) ?> h-100">
            <div class="card-body d-flex align-items-center justify-content-between gap-3">
              <div>
                <div class="small fw-bold text-<?= $h($color) ?> mb-1"><?= t($label) ?></div>
                <div class="h2 mb-0 fw-bold" dir="ltr"><?= $value ?></div>
              </div>
              <div class="icon-circle bg-<?= $h($color) ?>-soft"><i class="bi <?= $h($icon) ?>"></i></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <span><i class="bi bi-people text-primary ms-1"></i> <?= t('team_members') ?></span>
        <span class="badgex muted" dir="ltr"><?= count($members) ?></span>
      </div>
      <div class="table-responsive">
        <table class="table align-middle mb-0 team-table">
          <thead>
            <tr>
              <th><?= t('team_member') ?></th>
              <th><?= t('team_load') ?></th>
              <th><?= t('team_overdue_tickets') ?></th>
              <th><?= t('team_urgent_tickets') ?></th>
              <th><?= t('team_closure_pending') ?></th>
              <?php if (!empty($data['can_ratings'])): ?>
              <th><?= t('team_rating') ?></th>
              <th><?= t('team_low_ratings') ?></th>
              <?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($members as $member): ?>
              <?php $user = $member['user']; $rating = $member['rating'] ?? []; ?>
              <tr>
                <td>
                  <div class="fw-bold"><?= $h($user->name ?? $user->username ?? '') ?></div>
                  <?php if (trim((string)($user->username ?? '')) !== ''): ?>
                    <div class="small td-muted" dir="ltr">@<?= $h($user->username) ?></div>
                  <?php endif; ?>
                </td>
                <td><span class="badgex info" dir="ltr"><?= (int)$member['open'] ?></span></td>
                <td>
                  <?php if ((int)$member['overdue'] > 0): ?>
                    <span class="badgex danger" dir="ltr"><?= (int)$member['overdue'] ?></span>
                  <?php else: ?>
                    <span class="td-muted" dir="ltr">0</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ((int)$member['urgent'] > 0): ?>
                    <span class="badgex warn" dir="ltr"><?= (int)$member['urgent'] ?></span>
                  <?php else: ?>
                    <span class="td-muted" dir="ltr">0</span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ((int)$member['closure_pending'] > 0): ?>
                    <span class="badgex pending" dir="ltr"><?= (int)$member['closure_pending'] ?></span>
                  <?php else: ?>
                    <span class="td-muted" dir="ltr">0</span>
                  <?php endif; ?>
                </td>
                <?php if (!empty($data['can_ratings'])): ?>
                <td>
                  <?php if ((int)($rating['count'] ?? 0) > 0): ?>
                    <span class="fw-bold" dir="ltr"><?= $h(number_format((float)$rating['avg'], 1)) ?> / 5</span>
                    <span class="small td-muted">· <?= t('team_rating_count', ['count' => (int)$rating['count']]) ?></span>
                  <?php else: ?>
                    <span class="td-muted"><?= t('team_no_rating') ?></span>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ((int)($rating['low'] ?? 0) > 0): ?>
                    <span class="badgex danger" dir="ltr"><?= (int)$rating['low'] ?></span>
                  <?php else: ?>
                    <span class="td-muted" dir="ltr">0</span>
                  <?php endif; ?>
                </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <span><i class="bi bi-ticket-perforated text-primary ms-1"></i> <?= t('team_tickets') ?></span>
        <span class="badgex muted" dir="ltr"><?= count($tickets) ?></span>
      </div>
      <div class="card-body py-2">
        <?php if ($tickets === []): ?>
          <div class="text-center py-4 fw-bold"><?= t('team_no_tickets') ?></div>
        <?php else: ?>
          <?php foreach ($tickets as $ticket): ?>
            <?php
              $status = class_exists('Ticket')
                ? (Ticket::normalizeStatus($ticket->status ?? '') ?: (string)($ticket->status ?? ''))
                : (string)($ticket->status ?? '');
              $priority = trim((string)($ticket->priority ?? ''));
            ?>
            <div class="my-day-row team-ticket-row">
              <div class="my-day-row-main">
                <a class="fw-bold text-decoration-none" href="<?= url('tickets/show', ['id' => (int)$ticket->id]) ?>">
                  <span dir="ltr">#<?= (int)$ticket->id ?></span> · <?= $h(renamedTicketSubject((string)($ticket->subject ?? ''))) ?>
                </a>
                <div class="small td-muted">
                  <?= t('team_assignee') ?>: <?= $h($ticket->assigned_to_name ?? '') ?>
                  · <?= isset($statusLabels[$status]) ? t($statusLabels[$status]) : $h($status) ?>
                  · <?= t('my_day_priority', [
                    'priority' => isset($priorityLabels[$priority]) ? t($priorityLabels[$priority]) : $priority,
                  ]) ?>
                  · <?= t('my_day_created', ['date' => substr((string)($ticket->created_at ?? ''), 0, 10)]) ?>
                </div>
              </div>
              <div class="my-day-row-badges">
                <?php if (!empty($ticket->team_closure_pending)): ?>
                  <span class="badgex pending"><?= t('tickets_closure_pending_badge') ?></span>
                <?php endif; ?>
                <?php if (!empty($ticket->dash_overdue)): ?>
                  <span class="badgex danger"><?= t('my_day_overdue') ?></span>
                <?php endif; ?>
                <?php if (!empty($ticket->team_urgent)): ?>
                  <span class="badgex warn"><?= t('team_urgent_tickets') ?></span>
                <?php endif; ?>
                <a class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print"
                   href="<?= url('tickets/show', ['id' => (int)$ticket->id]) ?>"><?= t('my_day_open') ?></a>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($tours !== []): ?>
    <div class="card mb-3">
      <div class="card-header d-flex justify-content-between align-items-center gap-2">
        <span><i class="bi bi-clipboard2-check text-primary ms-1"></i> <?= t('team_tours') ?></span>
        <span class="badgex muted" dir="ltr"><?= count($tours) ?></span>
      </div>
      <div class="card-body py-2">
        <?php foreach ($tours as $tour): ?>
          <div class="my-day-row team-ticket-row">
            <div class="my-day-row-main">
              <a class="fw-bold text-decoration-none" href="<?= url('inspections/show', ['id' => (int)$tour->id]) ?>">
                <bdi class="booking-place-bidi"><?= $h($tour->campus ?? '') ?></bdi>
                <?php if (trim((string)($tour->building ?? '')) !== ''): ?>
                  — <bdi class="booking-place-bidi"><?= $h($tour->building) ?></bdi>
                <?php endif; ?>
              </a>
              <div class="small td-muted">
                <?= $h($tour->supervisor_name ?? '') ?>
                · <span dir="ltr"><?= $h($tour->tour_date ?? '') ?></span>
                · <?= t('my_day_tour_progress', [
                  'checked' => (int)($tour->items_checked ?? 0),
                  'total' => (int)($tour->items_total ?? 0),
                  'places' => (int)($tour->places_count ?? 0),
                ]) ?>
              </div>
            </div>
            <div class="my-day-row-badges">
              <?php if ((int)($tour->items_bad ?? 0) > 0): ?>
                <span class="badgex danger"><?= t('team_tour_followup_items', ['count' => (int)$tour->items_bad]) ?></span>
              <?php endif; ?>
              <span class="badgex <?= (string)($tour->status ?? '') === 'completed' ? 'ok' : 'warn' ?>">
                <?= t((string)($tour->status ?? '') === 'completed' ? 'team_tour_completed' : 'my_day_tour_unfinished') ?>
              </span>
              <a class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print"
                 href="<?= url('inspections/show', ['id' => (int)$tour->id]) ?>"><?= t('my_day_open') ?></a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <div class="small td-muted"><?= t('team_scope_note') ?></div>
  <?php endif; ?>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
