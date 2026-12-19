<?php
// app/views/tickets/index.php

if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/header.php';
} else {
  require_once __DIR__ . '/../layouts/header.php';
}

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('urlroot_prefix')) {
  function urlroot_prefix(): string {
    return defined('URLROOT') ? rtrim(URLROOT, '/') : '';
  }
}

if (!function_exists('buildTicketsUrl')) {
  function buildTicketsUrl(array $overrides = []): string {
    $base = $_GET ?? [];
    // page هنا اسم المسار من إعادة الكتابة، مو فلتر؛ لو بقى بالرابط
    // النظيف يصير ?page=tickets/index&p=2 ويضيع رقم الصفحة فعلياً
    unset($base['page']);

    foreach ($overrides as $k => $v) {
      $base[$k] = $v;
    }

    foreach ($base as $k => $v) {
      if ($v === '' || $v === null) {
        unset($base[$k]);
      }
    }

    if (function_exists('url')) {
      return url('tickets/index', $base);
    }
    return url('tickets/index', $base);
  }
}

if (!function_exists('statusUi')) {
  function statusUi(string $st): array {
    $st = trim($st);
    if ($st === 'Open')        return ['info',  t('tickets_status_open'),        'bi-circle-fill'];
    if ($st === 'In Progress') return ['warn',  t('tickets_status_in_progress'), 'bi-arrow-repeat'];
    if ($st === 'Resolved')    return ['ok',    t('tickets_status_resolved'),    'bi-check2-circle'];
    if ($st === 'Closed')      return ['muted', t('tickets_status_closed'),      'bi-lock-fill'];
    return ['info', ($st ?: '—'), 'bi-circle-fill'];
  }
}

if (!function_exists('priorityUi')) {
  function priorityUi(string $pr): array {
    $pr = trim($pr);
    if ($pr === 'Critical') return ['urgent', t('tickets_priority_critical'), 'bi-fire'];
    if ($pr === 'High')     return ['high',   t('tickets_priority_high'),     'bi-exclamation-triangle-fill'];
    if ($pr === 'Medium')   return ['medium', t('tickets_priority_medium'),   'bi-dash-circle'];
    if ($pr === 'Low')      return ['muted',  t('tickets_priority_low'),      'bi-arrow-down-circle'];
    return ['muted', ($pr ?: '—'), 'bi-dash-circle'];
  }
}

if (!function_exists('ticketDurationLabel')) {
  function ticketDurationLabel($from): string {
    $ts = is_numeric($from) ? (int)$from : strtotime((string)$from);
    if (!$ts) return '—';
    $diff = max(0, time() - $ts);
    if ($diff < 60) return t('tickets_time_under_minute');
    if ($diff < 3600) return t('tickets_time_minutes', ['count' => max(1, (int)floor($diff / 60))]);
    if ($diff < 86400) return t('tickets_time_hours', ['count' => max(1, (int)floor($diff / 3600))]);
    return t('tickets_time_days', ['count' => max(1, (int)floor($diff / 86400))]);
  }
}

if (!function_exists('teamLabel')) {
  function teamLabel(string $team): string {
    return function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel($team) : ($team !== '' ? $team : '—');
  }
}

// ===== Data =====
$tickets = $data['tickets'] ?? [];
if (!is_array($tickets)) $tickets = [];

$filters  = $data['filters'] ?? [];
$q        = (string)($filters['q'] ?? ($_GET['q'] ?? ''));
$status   = (string)($filters['status'] ?? ($_GET['status'] ?? ''));
$priority = (string)($filters['priority'] ?? ($_GET['priority'] ?? ''));
$team     = (string)($filters['team'] ?? ($_GET['team'] ?? ''));
$assTo    = (string)($filters['assigned_to'] ?? ($_GET['assigned_to'] ?? ''));
$placeTypeF = (string)($filters['place_type'] ?? '');
$labIdF = (int)($filters['lab_id'] ?? 0);
$roomIdF = (int)($filters['classroom_id'] ?? 0);
$followupF = !empty($filters['followup']);
$followupDays = (int)($data['followup_days'] ?? 3);
$followupCount = (int)($data['followup_count'] ?? 0);
$labsList = is_array($data['labs'] ?? null) ? $data['labs'] : [];
$roomsList = is_array($data['classrooms'] ?? null) ? $data['classrooms'] : [];

$teamsList = $data['teams'] ?? [];
$usersList = $data['users'] ?? [];

$pagination = $data['pagination'] ?? ['page' => 1, 'perPage' => 15, 'total' => 0, 'pages' => 1];
$page  = max(1, (int)($pagination['page'] ?? 1));
$pages = max(1, (int)($pagination['pages'] ?? 1));
$total = (int)($pagination['total'] ?? 0);

// Options (القيمة بالإنجليزية للخلفية والعرض بالعربية)
$statusOptions = [
  'Open'        => t('tickets_status_open'),
  'In Progress' => t('tickets_status_in_progress'),
  'Resolved'    => t('tickets_status_resolved'),
  'Closed'      => t('tickets_status_closed'),
];

$priorityOptions = [
  'Critical' => t('tickets_priority_critical'),
  'High'     => t('tickets_priority_high'),
  'Medium'   => t('tickets_priority_medium'),
  'Low'      => t('tickets_priority_low'),
];

// URLs
$addUrl = url('tickets/add');
// PART B: تحويل التذاكر المغلقة لتقرير رسمي (reports.create فقط)
$canConvertToReport = function_exists('can') && can('reports.create');
$convertReportUrl = url('reports/official_form', ['from_tickets' => '']);
$waStaff = !empty($data['whatsapp_staff']);
$assigneePhones = is_array($data['assignee_phones'] ?? null) ? $data['assignee_phones'] : [];
$meId = (int)($_SESSION['user_id'] ?? 0);
if (!class_exists('QrReporter') && defined('APPROOT') && is_file(APPROOT . '/models/QrReporter.php')) {
  require_once APPROOT . '/models/QrReporter.php';
}
?>

<div class="page-wrap">

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-ticket-perforated text-primary ms-2"></i> <?= t('tickets_index_title') ?>
      </h1>
      <div class="page-sub"><?= t('tickets_index_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <?= function_exists('guidedTourHtml') ? guidedTourHtml('tickets') : '' ?>
      <div class="btn-group tickets-view-toggle" role="group" aria-label="<?= h(t('tickets_view_mode')) ?>">
        <button type="button" class="btn btn-light border btn-soft active" data-tickets-view="cards" aria-pressed="true">
          <i class="bi bi-grid-1x2 ms-1"></i> <?= t('tickets_view_cards') ?>
        </button>
        <button type="button" class="btn btn-light border btn-soft" data-tickets-view="table" aria-pressed="false">
          <i class="bi bi-table ms-1"></i> <?= t('tickets_view_table') ?>
        </button>
      </div>
      <a class="btn btn-primary btn-soft" data-tour="tickets-new" href="<?= h($addUrl) ?>">
        <i class="bi bi-plus-lg ms-1"></i> <?= t('tickets_new') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <!-- بحث وفلترة -->
  <div class="cardx mb-3 no-print" data-tour="tickets-filters">
    <div class="cardx-body">
      <div class="cardx-title">
        <i class="bi bi-funnel text-primary ms-1"></i> <?= t('tickets_search_filter') ?>
      </div>

      <form method="get" class="filters">
        <input type="hidden" name="page" value="tickets/index">
        <input type="hidden" name="p" value="1">
        <?php if ($followupF): ?>
          <input type="hidden" name="followup" value="1">
        <?php endif; ?>

        <input class="form-control input-soft" name="q" value="<?= h($q) ?>"
               placeholder="<?= t('tickets_search_placeholder') ?>">

        <select class="form-select select-soft" name="status">
          <option value=""><?= t('tickets_all_statuses') ?></option>
          <?php foreach ($statusOptions as $val => $lbl): ?>
            <option value="<?= h($val) ?>" <?= $status === $val ? 'selected' : '' ?>>
              <?= h($lbl) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select class="form-select select-soft" name="priority">
          <option value=""><?= t('tickets_all_priorities') ?></option>
          <?php foreach ($priorityOptions as $val => $lbl): ?>
            <option value="<?= h($val) ?>" <?= $priority === $val ? 'selected' : '' ?>>
              <?= h($lbl) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select class="form-select select-soft" name="team">
          <option value=""><?= t('tickets_all_teams') ?></option>
          <?php foreach ($teamsList as $t): ?>
            <?php
              $val = is_object($t) ? (string)($t->team ?? $t->name ?? '') : (string)$t;
              if ($val === '') continue;
            ?>
            <option value="<?= h($val) ?>" <?= $team === $val ? 'selected' : '' ?>>
              <?= h(teamLabel($val)) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select class="form-select select-soft" name="assigned_to">
          <option value=""><?= t('tickets_all_assignees') ?></option>
          <?php foreach ($usersList as $u): ?>
            <?php
              $uid  = is_object($u) ? (string)($u->id ?? '') : (string)($u['id'] ?? '');
              $name = is_object($u) ? (string)($u->name ?? $u->full_name ?? '') : (string)($u['name'] ?? $u['full_name'] ?? '');
              if ($uid === '') continue;
            ?>
            <option value="<?= h($uid) ?>" <?= $assTo === $uid ? 'selected' : '' ?>>
              <?= h($name !== '' ? $name : ('ID ' . $uid)) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select class="form-select select-soft" name="place_type" aria-label="<?= t('tickets_filter_place_type') ?>">
          <option value=""><?= t('tickets_filter_all_places') ?></option>
          <option value="lab" <?= $placeTypeF === 'lab' ? 'selected' : '' ?>><?= t('tickets_place_lab') ?></option>
          <option value="classroom" <?= $placeTypeF === 'classroom' ? 'selected' : '' ?>><?= t('tickets_place_classroom') ?></option>
          <option value="general" <?= $placeTypeF === 'general' ? 'selected' : '' ?>><?= t('tickets_place_general') ?></option>
        </select>
        <select class="form-select select-soft" name="lab_id" aria-label="<?= t('tickets_filter_all_labs') ?>">
          <option value=""><?= t('tickets_filter_all_labs') ?></option>
          <?php foreach ($labsList as $lab): ?>
            <option value="<?= (int)$lab->id ?>" <?= $labIdF === (int)$lab->id ? 'selected' : '' ?>><?= h(trim((string)$lab->campus) . ' - ' . trim((string)$lab->name)) ?></option>
          <?php endforeach; ?>
        </select>
        <select class="form-select select-soft" name="classroom_id" aria-label="<?= t('tickets_filter_all_classrooms') ?>">
          <option value=""><?= t('tickets_filter_all_classrooms') ?></option>
          <?php foreach ($roomsList as $room): ?>
            <option value="<?= (int)$room->id ?>" <?= $roomIdF === (int)$room->id ? 'selected' : '' ?>><?= h(trim((string)$room->campus) . (trim((string)($room->building ?? '')) !== '' ? ' - ' . trim((string)$room->building) : '') . ' - ' . trim((string)$room->name)) ?></option>
          <?php endforeach; ?>
        </select>

        <div class="d-flex flex-wrap gap-2" style="grid-column: 1 / -1; justify-content: flex-start;">
          <button class="btn btn-primary btn-soft" type="submit">
            <i class="bi bi-search ms-1"></i> <?= t('tickets_apply') ?>
          </button>
          <a class="btn btn-light border btn-soft"
             href="<?= h(buildTicketsUrl(['q' => '', 'status' => '', 'priority' => '', 'team' => '', 'assigned_to' => '', 'place_type' => '', 'lab_id' => '', 'classroom_id' => '', 'followup' => '', 'p' => 1])) ?>">
            <i class="bi bi-x-circle ms-1"></i> <?= t('tickets_clear') ?>
          </a>
          <a class="btn <?= $followupF ? 'btn-warning' : 'btn-outline-warning' ?> btn-soft" data-tour="tickets-followup"
             href="<?= h(buildTicketsUrl(['followup' => $followupF ? '' : '1', 'p' => 1])) ?>"
             aria-pressed="<?= $followupF ? 'true' : 'false' ?>">
            <i class="bi bi-hourglass-split ms-1"></i> <?= t('tickets_followup_filter', ['count' => $followupCount]) ?>
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- جدول التذاكر -->
  <div class="cardx">
    <?php if ($canConvertToReport): ?>
      <!-- PART B: شريط تحويل المحدد لتقرير رسمي -->
      <div class="cardx-body border-bottom d-flex flex-wrap align-items-center gap-2 no-print" id="ticketConvertBar">
        <span class="small fw-bold" id="ticketConvertCount"><?= h(t('official_tickets_convert_count', ['count' => 0])) ?></span>
        <button type="button" class="btn btn-primary btn-soft btn-sm" id="ticketConvertBtn"
                data-base-url="<?= h($convertReportUrl) ?>" disabled>
          <i class="bi bi-file-earmark-text ms-1"></i> <?= t('official_tickets_convert') ?>
        </button>
        <span class="small td-muted"><?= t('official_tickets_convert_hint') ?></span>
      </div>
    <?php endif; ?>

    <!-- بطاقات البلاغات (الافتراضي) -->
    <div class="cardx-body" id="ticketsCardsWrap">
      <?php if (empty($tickets)): ?>
        <div class="text-center td-muted py-5">
          <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
          <?= t('tickets_empty') ?>
        </div>
      <?php else: ?>
        <div class="tickets-cards-grid">
          <?php foreach ($tickets as $ticket): ?>
            <?php
              $id = (int)($ticket->id ?? 0);
              $ticketNo = (string)($ticket->ticket_number ?? ($ticket->ticket_no ?? ('TCK-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT))));
              $subject = (string)($ticket->subject ?? '');
              $requester = (string)($ticket->user_name ?? $ticket->requester_name ?? '—');
              $assigned = (string)($ticket->assigned_to_name ?? t('tickets_unassigned'));
              $dept = (string)($ticket->department ?? ($ticket->team ?? ''));
              [$stCls, $stLbl, $stIcon] = statusUi((string)($ticket->status ?? ''));
              [$prCls, $prLbl, $prIcon] = priorityUi((string)($ticket->priority ?? ''));
              $showUrl = url('tickets/show', ['id' => $id]);
              $printUrl = url('tickets/print', ['id' => $id]);
              $rowPlaces = is_array($ticket->places ?? null) ? $ticket->places : [];
              $placeLabel = ''; $placeUrl = '';
              if ($rowPlaces !== []) {
                $fp = $rowPlaces[0];
                $placeLabel = (string)($fp->label ?? '');
                $placeUrl = url((($fp->place_type ?? '') === 'lab' ? 'labs/show' : 'classrooms/show'), ['id' => (int)$fp->place_id]);
                if (count($rowPlaces) > 1) {
                  $placeLabel .= ' ' . t('tickets_places_more', ['count' => count($rowPlaces) - 1])
                    . ' · ' . t('tickets_places_progress', ['done' => (int)($ticket->places_done ?? 0), 'total' => count($rowPlaces)]);
                }
              } elseif (!empty($ticket->lab_id) && !empty($ticket->lab_name)) {
                $placeLabel = trim((string)($ticket->lab_campus ?? '')) . ' - ' . trim((string)$ticket->lab_name);
                $placeUrl = url('labs/show', ['id' => (int)$ticket->lab_id]);
              } elseif (!empty($ticket->classroom_id) && !empty($ticket->classroom_name)) {
                $placeLabel = trim((string)($ticket->classroom_campus ?? ''))
                  . (trim((string)($ticket->classroom_building ?? '')) !== '' ? ' - ' . trim((string)$ticket->classroom_building) : '')
                  . ' - ' . trim((string)$ticket->classroom_name);
                $placeUrl = url('classrooms/show', ['id' => (int)$ticket->classroom_id]);
              } elseif (!empty($ticket->asset_tag)) {
                $placeLabel = (string)$ticket->asset_tag;
              } else {
                $placeLabel = teamLabel($dept);
              }
              $createdTs = strtotime((string)($ticket->created_at ?? '')) ?: 0;
              $isOpen = in_array(trim((string)($ticket->status ?? '')), ['Open', 'In Progress'], true);
              $slaHours = function_exists('slaHoursForPriority')
                ? slaHoursForPriority((string)($ticket->priority ?? ''))
                : 72;
              $isOverdue = $isOpen && $createdTs > 0 && (time() - $createdTs) > $slaHours * 3600;
              $needsFollowup = function_exists('ticketNeedsFollowup') && ticketNeedsFollowup($ticket, $followupDays);
              $assigneeId = (int)($ticket->assigned_to ?? 0);
              $waUrl = '';
              if ($waStaff && $assigneeId > 0 && $assigneeId !== $meId && class_exists('QrReporter')) {
                $waDigits = ltrim(QrReporter::normalizeWhatsapp((string)($assigneePhones[$assigneeId] ?? '')), '+');
                if ($waDigits !== '') {
                  $waUrl = 'https://wa.me/' . $waDigits . '?text=' . rawurlencode(t('tickets_whatsapp_msg_assignee', [
                    'name' => $assigned, 'no' => $ticketNo, 'subject' => $subject,
                    'place' => $placeLabel, 'priority' => $prLbl, 'status' => $stLbl,
                    'link' => function_exists('absoluteUrl') ? absoluteUrl('tickets/show', ['id' => $id]) : $showUrl,
                  ]));
                }
              }
            ?>
            <article class="ticket-card priority-<?= h($prCls) ?><?= $isOverdue ? ' is-overdue' : '' ?><?= $needsFollowup ? ' needs-followup' : '' ?>">
              <div class="ticket-card-head">
                <?php if ($canConvertToReport): ?>
                  <?php $ticketConvertible = in_array(trim((string)($ticket->status ?? '')), ['Closed', 'Resolved'], true); ?>
                  <input class="form-check-input ticket-convert-check" type="checkbox" value="<?= $id ?>"
                         <?= $ticketConvertible ? '' : 'disabled' ?>
                         title="<?= h(t($ticketConvertible ? 'official_tickets_convert' : 'official_tickets_convert_closed_only')) ?>"
                         aria-label="<?= h(t('official_tickets_convert')) ?>">
                <?php endif; ?>
                <span class="td-muted fw-bold small" dir="ltr"><?= h($ticketNo) ?></span>
                <span class="ms-auto d-flex flex-wrap gap-1">
                  <span class="badgex <?= h($stCls) ?>"><i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?></span>
                  <span class="badgex <?= h($prCls) ?>"><i class="bi <?= h($prIcon) ?>"></i> <?= h($prLbl) ?></span>
                  <?php if ($isOverdue): ?><span class="badgex urgent"><i class="bi bi-alarm"></i> <?= t('tickets_overdue_badge') ?></span><?php endif; ?>
                  <?php if ($needsFollowup): ?><span class="badgex followup" data-tour="tickets-badge"><i class="bi bi-hourglass-split"></i> <?= t('tickets_followup_badge') ?></span><?php endif; ?>
                </span>
              </div>
              <a class="ticket-card-subject" href="<?= h($showUrl) ?>"><?= h($subject !== '' ? $subject : '—') ?></a>
              <div class="ticket-card-meta">
                <span><i class="bi bi-geo-alt"></i>
                  <?php if ($placeUrl !== ''): ?><a class="text-decoration-none" href="<?= h($placeUrl) ?>"><?= h($placeLabel) ?></a>
                  <?php else: ?><?= h($placeLabel) ?><?php endif; ?>
                </span>
                <span><i class="bi bi-person"></i> <?= h(t('tickets_col_assignee')) ?>: <?= h($assigned) ?></span>
                <span><i class="bi bi-person-raised-hand"></i> <?= h(t('tickets_col_requester')) ?>: <?= h($requester) ?></span>
                <span title="<?= h((string)($ticket->updated_at ?? '')) ?>"><i class="bi bi-clock-history"></i>
                  <?= h(t('tickets_last_update_relative', ['time' => t('tickets_time_ago', ['time' => ticketDurationLabel($ticket->updated_at ?? $ticket->created_at ?? '')])])) ?>
                  · <?= h(t('tickets_age_label', ['time' => ticketDurationLabel($ticket->created_at ?? '')])) ?>
                </span>
                <span><i class="bi bi-chat-dots"></i> <?= (int)($ticket->updates_count ?? 0) ?> <?= h(t('tickets_col_updates')) ?>
                  · <i class="bi bi-paperclip"></i> <?= (int)($ticket->attachments_count ?? 0) ?> <?= h(t('tickets_col_attachments')) ?></span>
              </div>
              <div class="ticket-card-actions no-print">
                <a class="btn btn-light border btn-soft btn-sm" href="<?= h($showUrl) ?>"><i class="bi bi-eye ms-1"></i><?= t('tickets_view_details') ?></a>
                <a class="btn btn-light border btn-soft btn-sm" href="<?= h($printUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-printer ms-1"></i><?= t('tickets_print') ?></a>
                <?php if ($waUrl !== ''): ?>
                  <a class="btn btn-success btn-soft btn-sm" href="<?= h($waUrl) ?>" target="_blank" rel="noopener"><i class="bi bi-whatsapp ms-1"></i><?= t('tickets_whatsapp_assignee') ?></a>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="cardx-body p-0" id="ticketsTableWrap" hidden>
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0">
          <thead>
            <tr>
              <?php if ($canConvertToReport): ?>
                <th class="text-center no-print" style="width: 2.5rem;">
                  <input class="form-check-input" type="checkbox" id="ticketConvertAll"
                         aria-label="<?= h(t('official_tickets_convert_select_all')) ?>">
                </th>
              <?php endif; ?>
              <th><?= t('tickets_col_number') ?></th>
              <th><?= t('tickets_col_subject') ?></th>
              <th><?= t('tickets_col_requester') ?></th>
              <th><?= t('tickets_col_requested_for') ?></th>
              <th><?= t('tickets_col_assignee') ?></th>
              <th><?= t('tickets_col_asset') ?></th>
              <th><?= t('tickets_col_team') ?></th>
              <th><?= t('tickets_col_status') ?></th>
              <th><?= t('tickets_col_priority') ?></th>
              <th class="text-center"><i class="bi bi-chat-dots ms-1"></i><?= t('tickets_col_updates') ?></th>
              <th class="text-center"><i class="bi bi-paperclip ms-1"></i><?= t('tickets_col_attachments') ?></th>
              <th><?= t('tickets_col_last_update') ?></th>
              <th class="text-center no-print"><?= t('tickets_col_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($tickets)): ?>
              <tr>
                <td colspan="<?= $canConvertToReport ? 14 : 13 ?>" class="text-center td-muted py-5">
                  <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                  <?= t('tickets_empty') ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($tickets as $ticket): ?>
                <?php
                  $id = (int)($ticket->id ?? 0);

                  $ticketNo = (string)($ticket->ticket_number ?? ($ticket->ticket_no ?? ('TCK-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT))));
                  $subject  = (string)($ticket->subject ?? '');
                  $desc     = (string)($ticket->description ?? '');

                  $requester = (string)($ticket->user_name ?? $ticket->requester_name ?? '—');
                  $forName   = (string)($ticket->requested_for_name ?? '—');
                  $assigned  = (string)($ticket->assigned_to_name ?? t('tickets_unassigned'));

                  $dept     = (string)($ticket->department ?? ($ticket->team ?? ''));
                  $assetTag = (string)($ticket->asset_tag ?? '—');

                  $updatesCount = (int)($ticket->updates_count ?? 0);
                  $attachCount  = (int)($ticket->attachments_count ?? 0);

                  $dt = (string)($ticket->updated_at ?? ($ticket->created_at ?? '—'));

                  [$stCls, $stLbl, $stIcon] = statusUi((string)($ticket->status ?? ''));
                  [$prCls, $prLbl, $prIcon] = priorityUi((string)($ticket->priority ?? ''));

                  $showUrl = url('tickets/show', ['id' => $id]);

                  $short = $desc;
                  if (function_exists('mb_substr')) {
                    $short = mb_substr($desc, 0, 90, 'UTF-8');
                    if (mb_strlen($desc, 'UTF-8') > 90) $short .= '…';
                  } else {
                    $short = substr($desc, 0, 90);
                    if (strlen($desc) > 90) $short .= '…';
                  }
                ?>
                <tr>
                  <?php if ($canConvertToReport): ?>
                    <?php $ticketConvertible = in_array(trim((string)($ticket->status ?? '')), ['Closed', 'Resolved'], true); ?>
                    <td class="text-center no-print">
                      <input class="form-check-input ticket-convert-check" type="checkbox" value="<?= $id ?>"
                             <?= $ticketConvertible ? '' : 'disabled' ?>
                             title="<?= h(t($ticketConvertible ? 'official_tickets_convert' : 'official_tickets_convert_closed_only')) ?>"
                             aria-label="<?= h(t('official_tickets_convert')) ?>">
                    </td>
                  <?php endif; ?>
                  <td class="td-muted text-nowrap fw-semibold" dir="ltr"><?= h($ticketNo) ?></td>

                  <td style="min-width: 240px;">
                    <div class="fw-bold"><?= h($subject !== '' ? $subject : '—') ?></div>
                    <?php $rowPlaces = is_array($ticket->places ?? null) ? $ticket->places : []; ?>
                    <?php if ($rowPlaces !== []): ?>
                      <?php $firstPlace = $rowPlaces[0]; ?>
                      <div class="small mt-1">
                        <a class="text-decoration-none" href="<?= h(url((($firstPlace->place_type ?? '') === 'lab' ? 'labs/show' : 'classrooms/show'), ['id' => (int)$firstPlace->place_id])) ?>"><i class="bi <?= ($firstPlace->place_type ?? '') === 'lab' ? 'bi-easel2' : 'bi-door-open' ?>"></i> <?= h($firstPlace->label ?? '') ?></a>
                        <?php if (count($rowPlaces) > 1): ?>
                          <span class="badge bg-secondary"><?= t('tickets_places_more', ['count' => count($rowPlaces) - 1]) ?></span>
                          <span class="td-muted fw-bold"><?= t('tickets_places_progress', ['done' => (int)($ticket->places_done ?? 0), 'total' => count($rowPlaces)]) ?></span>
                        <?php endif; ?>
                      </div>
                    <?php elseif (!empty($ticket->lab_id) && !empty($ticket->lab_name)): ?>
                      <div class="small mt-1"><a class="text-decoration-none" href="<?= h(url('labs/show', ['id' => (int)$ticket->lab_id])) ?>"><i class="bi bi-easel2"></i> <?= h(trim((string)($ticket->lab_campus ?? '')) . ' - ' . trim((string)$ticket->lab_name)) ?></a></div>
                    <?php elseif (!empty($ticket->classroom_id) && !empty($ticket->classroom_name)): ?>
                      <div class="small mt-1"><a class="text-decoration-none" href="<?= h(url('classrooms/show', ['id' => (int)$ticket->classroom_id])) ?>"><i class="bi bi-door-open"></i> <?= h(trim((string)($ticket->classroom_campus ?? '')) . (trim((string)($ticket->classroom_building ?? '')) !== '' ? ' - ' . trim((string)$ticket->classroom_building) : '') . ' - ' . trim((string)$ticket->classroom_name)) ?></a></div>
                    <?php endif; ?>
                    <?php if (trim($desc) !== ''): ?>
                      <div class="td-muted small mt-1"><?= h($short) ?></div>
                    <?php endif; ?>
                  </td>

                  <td class="td-muted text-nowrap"><?= h($requester) ?></td>
                  <td class="td-muted text-nowrap"><?= h($forName) ?></td>
                  <td class="text-nowrap"><?= h($assigned) ?></td>
                  <td class="td-muted text-nowrap" dir="ltr"><?= h($assetTag) ?></td>
                  <td class="td-muted text-nowrap"><?= h(teamLabel($dept)) ?></td>

                  <td>
                    <span class="badgex <?= h($stCls) ?>">
                      <i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?>
                    </span>
                    <?php if (function_exists('ticketNeedsFollowup') && ticketNeedsFollowup($ticket, $followupDays)): ?>
                      <div class="mt-1">
                        <span class="badgex followup" data-tour="tickets-badge"
                              title="<?= h(t('tickets_followup_stale_days', ['days' => function_exists('ticketFollowupDaysStale') ? ticketFollowupDaysStale($ticket) : $followupDays])) ?>">
                          <i class="bi bi-hourglass-split"></i> <?= t('tickets_followup_badge') ?>
                        </span>
                      </div>
                    <?php endif; ?>
                  </td>

                  <td>
                    <span class="badgex <?= h($prCls) ?>">
                      <i class="bi <?= h($prIcon) ?>"></i> <?= h($prLbl) ?>
                    </span>
                  </td>

                  <td class="td-muted text-center fw-semibold" dir="ltr"><?= $updatesCount ?></td>
                  <td class="td-muted text-center fw-semibold" dir="ltr"><?= $attachCount ?></td>
                  <td class="td-muted text-nowrap small" dir="ltr"><?= h($dt) ?></td>

                  <td class="text-center no-print">
                    <a class="icon-btn" href="<?= h($showUrl) ?>" title="<?= t('tickets_view_details') ?>">
                      <i class="bi bi-eye"></i>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pagination -->
    <div class="cardx-body border-top d-flex align-items-center justify-content-between flex-wrap gap-2 no-print">
      <div class="td-muted fw-bold small">
        <?= t('tickets_pagination', ['total' => $total, 'page' => $page, 'pages' => $pages]) ?>
      </div>

      <div class="d-flex gap-2">
        <?php $prev = max(1, $page - 1); ?>
        <?php $next = min($pages, $page + 1); ?>

        <?php if ($page <= 1): ?>
          <span class="btn btn-light border btn-soft btn-sm disabled tickets-page-btn" aria-disabled="true">
            <i class="bi bi-chevron-right ms-1"></i> <?= t('tickets_prev') ?>
          </span>
        <?php else: ?>
          <a class="btn btn-light border btn-soft btn-sm tickets-page-btn"
             href="<?= h(buildTicketsUrl(['p' => $prev])) ?>" rel="prev">
            <i class="bi bi-chevron-right ms-1"></i> <?= t('tickets_prev') ?>
          </a>
        <?php endif; ?>

        <?php if ($page >= $pages): ?>
          <span class="btn btn-light border btn-soft btn-sm disabled tickets-page-btn" aria-disabled="true">
            <?= t('tickets_next') ?> <i class="bi bi-chevron-left me-1"></i>
          </span>
        <?php else: ?>
          <a class="btn btn-light border btn-soft btn-sm tickets-page-btn"
             href="<?= h(buildTicketsUrl(['p' => $next])) ?>" rel="next">
            <?= t('tickets_next') ?> <i class="bi bi-chevron-left me-1"></i>
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>

</div>

<script>
// وضع عرض البلاغات: بطاقات (افتراضي) أو جدول، محفوظ لكل مستخدم
(function () {
  var key = 'rafd_tickets_view_<?= $meId ?>';
  var cards = document.getElementById('ticketsCardsWrap');
  var table = document.getElementById('ticketsTableWrap');
  var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-tickets-view]'));
  function apply(mode) {
    if (mode !== 'table') { mode = 'cards'; }
    if (cards) { cards.hidden = mode !== 'cards'; }
    if (table) { table.hidden = mode !== 'table'; }
    buttons.forEach(function (btn) {
      var active = btn.getAttribute('data-tickets-view') === mode;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    try { localStorage.setItem(key, mode); } catch (e) {}
  }
  var saved = 'cards';
  try { saved = localStorage.getItem(key) || 'cards'; } catch (e) {}
  apply(saved);
  buttons.forEach(function (btn) {
    btn.addEventListener('click', function () { apply(btn.getAttribute('data-tickets-view')); });
  });
})();
</script>
<?php if ($canConvertToReport): ?>
<script>
// PART B: تحديد التذاكر المغلقة/المحلولة وتحويلها لتقرير رسمي
(function () {
  var countLabel = <?= json_encode(t('official_tickets_convert_count'), JSON_UNESCAPED_UNICODE) ?>;
  var button = document.getElementById('ticketConvertBtn');
  var countEl = document.getElementById('ticketConvertCount');
  var selectAll = document.getElementById('ticketConvertAll');
  function enabledBoxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.ticket-convert-check:not(:disabled)'));
  }
  function selectedIds() {
    var seen = {};
    return enabledBoxes().filter(function (box) { return box.checked; })
      .map(function (box) { return box.value; })
      .filter(function (id) { if (seen[id]) { return false; } seen[id] = true; return true; });
  }
  function syncBoxes(source) {
    enabledBoxes().forEach(function (box) {
      if (box.value === source.value) { box.checked = source.checked; }
    });
  }
  function refresh() {
    var ids = selectedIds();
    if (countEl) { countEl.textContent = countLabel.replace('{count}', ids.length); }
    if (button) { button.disabled = ids.length === 0; }
    if (selectAll) {
      var unique = {};
      enabledBoxes().forEach(function (box) { unique[box.value] = true; });
      var total = Object.keys(unique).length;
      selectAll.checked = total > 0 && ids.length === total;
      selectAll.indeterminate = ids.length > 0 && ids.length < total;
    }
  }
  document.querySelectorAll('.ticket-convert-check').forEach(function (box) {
    box.addEventListener('change', function () { syncBoxes(box); refresh(); });
  });
  if (selectAll) {
    selectAll.addEventListener('change', function () {
      enabledBoxes().forEach(function (box) { box.checked = selectAll.checked; });
      refresh();
    });
  }
  if (button) {
    button.addEventListener('click', function () {
      var ids = selectedIds();
      if (!ids.length) { return; }
      window.location.href = button.getAttribute('data-base-url') + ids.join(',');
    });
  }
  refresh();
})();
</script>
<?php endif; ?>
<?php if (!empty($data['clear_draft'])): ?>
<script>try{localStorage.removeItem('uj_ticket_wizard_draft_v1');}catch(e){}</script>
<?php endif; ?>
<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}