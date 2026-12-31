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

if (!function_exists('displayStatusUi')) {
  // حالات العرض الست الموحدة (display_status_key من الخادم)؛
  // شارة الإحالة منفصلة عنها ولا تستبدلها
  function displayStatusUi(string $key): array {
    return [
      'open'             => ['info',   t('tickets_status_open'),             'bi-circle-fill'],
      'in_progress'      => ['warn',   t('tickets_status_in_progress'),      'bi-arrow-repeat'],
      'on_hold'          => ['muted',  t('tickets_status_on_hold'),          'bi-pause-circle-fill'],
      'pending_closure'  => ['pending', t('tickets_status_pending_closure'), 'bi-patch-check'],
      'closure_rejected' => ['danger', t('tickets_status_closure_rejected'), 'bi-x-octagon-fill'],
      'closed'           => ['closed', t('tickets_status_closed'),           'bi-lock-fill'],
    ][$key] ?? ['info', t('tickets_status_open'), 'bi-circle-fill'];
  }
}

if (!function_exists('priorityUi')) {
  function priorityUi(string $pr): array {
    $pr = trim($pr);
    // أولويات عربية مخزنة قديمة تُعرض بنفس تسمية الكود الإنجليزي
    $pr = ['حرجة' => 'Critical', 'عالية جداً' => 'Critical',
        'عالية جدا' => 'Critical', 'عاجلة' => 'Critical',
        'عالية' => 'High', 'متوسطة' => 'Medium', 'منخفضة' => 'Low'][$pr] ?? $pr;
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

if (!function_exists('ticketAgeLabel')) {
  // عمر البلاغ «منذ ...» ويتوقف عند الإغلاق (age_seconds من الخادم)
  function ticketAgeLabel($ticket): string {
    $seconds = $ticket->age_seconds ?? null;
    if ($seconds === null && class_exists('Ticket')) {
      $seconds = Ticket::ageSeconds($ticket);
    }
    if ($seconds === null) return '—';
    $seconds = max(0, (int)$seconds);
    if ($seconds < 60) $duration = t('tickets_time_under_minute');
    elseif ($seconds < 3600) $duration = t('tickets_time_minutes', ['count' => max(1, (int)floor($seconds / 60))]);
    elseif ($seconds < 86400) $duration = t('tickets_time_hours', ['count' => max(1, (int)floor($seconds / 3600))]);
    else $duration = t('tickets_time_days', ['count' => max(1, (int)floor($seconds / 86400))]);
    return t('tickets_age_since', ['time' => $duration]);
  }
}

if (!function_exists('ticketPlaceInfo')) {
  // [تسمية المكان (مبنى وقاعة/معمل)، رابط المكان، عدد الأماكن، المنجز منها]
  function ticketPlaceInfo($ticket): array {
    $rowPlaces = is_array($ticket->places ?? null) ? $ticket->places : [];
    if ($rowPlaces !== []) {
      $fp = $rowPlaces[0];
      $label = (string)($fp->label ?? '');
      $type = (string)($fp->place_type ?? '');
      $url = url($type === 'lab' ? 'labs/show'
        : (in_array($type, ['warehouse', 'office'], true) ? 'places/show' : 'classrooms/show'),
        ['id' => (int)$fp->place_id]);
      return [$label, $url, count($rowPlaces), (int)($ticket->places_done ?? 0)];
    }
    if (!empty($ticket->lab_id) && !empty($ticket->lab_name)) {
      $label = trim(trim((string)($ticket->lab_campus ?? '')) . ' - ' . trim((string)$ticket->lab_name), ' -');
      return [$label, url('labs/show', ['id' => (int)$ticket->lab_id]), 1, 0];
    }
    if (!empty($ticket->classroom_id) && !empty($ticket->classroom_name)) {
      $label = trim((string)($ticket->classroom_campus ?? ''))
        . (trim((string)($ticket->classroom_building ?? '')) !== '' ? ' - ' . trim((string)$ticket->classroom_building) : '')
        . ' - ' . trim((string)$ticket->classroom_name);
      return [$label, url('classrooms/show', ['id' => (int)$ticket->classroom_id]), 1, 0];
    }
    if (!empty($ticket->asset_tag)) {
      return [(string)$ticket->asset_tag, '', 0, 0];
    }
    return ['', '', 0, 0];
  }
}

if (!function_exists('teamLabel')) {
  function teamLabel(string $team): string {
    return function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel($team) : ($team !== '' ? $team : '—');
  }
}

if (!function_exists('ticketPerfDuration')) {
  function ticketPerfDuration($hours): string {
    if ($hours === null) return '—';
    $hours = max(0.0, (float)$hours);
    if ($hours < 48) {
      $value = rtrim(rtrim(number_format($hours, 1), '0'), '.');
      return t('tickets_perf_hours', ['count' => $value === '' ? '0' : $value]);
    }
    $value = rtrim(rtrim(number_format($hours / 24, 1), '0'), '.');
    return t('tickets_perf_days_value', ['count' => $value]);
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
$woIdF = (int)($filters['warehouse_office_id'] ?? 0);
$followupF = !empty($filters['followup']);
$followupDays = (int)($data['followup_days'] ?? 3);
$followupCount = (int)($data['followup_count'] ?? 0);
$urgentF = (string)($filters['urgent'] ?? '');
$sourceF = (string)($filters['source'] ?? '');
$urgentCounts = is_array($data['urgent_counts'] ?? null) ? $data['urgent_counts'] : [];
$campusF = (string)($filters['campus'] ?? '');
$buildingF = (string)($filters['building'] ?? '');
$dateFromF = (string)($filters['date_from'] ?? '');
$dateToF = (string)($filters['date_to'] ?? '');
$repeatF = !empty($filters['repeat']);
$overdueF = !empty($filters['overdue']);
$statusCounts = is_array($data['status_counts'] ?? null) ? $data['status_counts'] : [];
$totalScope = (int)($data['total_scope'] ?? ($data['pagination']['total'] ?? 0));
$campusOptions = is_array($data['campus_options'] ?? null) ? $data['campus_options'] : [];
$buildingOptions = is_array($data['building_options'] ?? null) ? $data['building_options'] : [];
// الفلاتر المتقدمة تنفتح تلقائياً إن فيها أي قيمة
$advancedOpen = $assTo !== '' && $assTo !== '0' || $placeTypeF !== '' || $labIdF > 0
  || $roomIdF > 0 || $woIdF > 0 || $campusF !== '' || $buildingF !== ''
  || $dateFromF !== '' || $dateToF !== '' || $repeatF || $overdueF;
$previewUrl = url('tickets/preview');
$performance = is_array($data['performance'] ?? null) ? $data['performance'] : null;
$perfDays = (int)($performance['days'] ?? 30) === 7 ? 7 : 30;
$labsList = is_array($data['labs'] ?? null) ? $data['labs'] : [];
$roomsList = is_array($data['classrooms'] ?? null) ? $data['classrooms'] : [];
$woList = is_array($data['warehouses_offices'] ?? null) ? $data['warehouses_offices'] : [];

$teamsList = $data['teams'] ?? [];
$usersList = $data['users'] ?? [];

$pagination = $data['pagination'] ?? ['page' => 1, 'perPage' => 15, 'total' => 0, 'pages' => 1];
$page  = max(1, (int)($pagination['page'] ?? 1));
$pages = max(1, (int)($pagination['pages'] ?? 1));
$total = (int)($pagination['total'] ?? 0);

// Options (القيمة بالإنجليزية للخلفية والعرض بالعربية)
$statusOptions = [];
foreach ((is_array($data['display_statuses'] ?? null) ? $data['display_statuses'] : []) as $key => $definition) {
  $statusOptions[(string)$key] = t((string)($definition['label_key'] ?? $key));
}
if ($statusOptions === []) {
  $statusOptions = [
    'open' => t('tickets_status_open'),
    'in_progress' => t('tickets_status_in_progress'),
    'on_hold' => t('tickets_status_on_hold'),
    'pending_closure' => t('tickets_status_pending_closure'),
    'closure_rejected' => t('tickets_status_closure_rejected'),
    'closed' => t('tickets_status_closed'),
  ];
}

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
$canCreateTicket = function_exists('can') && can('tickets.create');
$canExportTickets = function_exists('can') && can('reports.export');
$convertReportUrl = url('reports/official_form', ['from_tickets' => '']);
$waStaff = !empty($data['whatsapp_staff']);
$assigneePhones = is_array($data['assignee_phones'] ?? null) ? $data['assignee_phones'] : [];
$meId = (int)($_SESSION['user_id'] ?? 0);
// العرض المحفوظ ينطبق من الخادم قبل أول رسم، فما تومض البطاقات
// لحظة ثم يبدلها السكربت لجدول. localStorage القديم يرحّله
// السكربت لكوكي بأول زيارة، وبعدها الخادم يعرفه مباشرة.
$ticketsInitialView = function_exists('preferenceCookieValue')
  ? (preferenceCookieValue('rafd_tickets_view_' . $meId) ?? 'cards') : 'cards';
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
      <div class="page-sub fw-bold"><?= h(t('tickets_total_scope', ['count' => $totalScope])) ?></div>
    </div>

    <div class="page-actions no-print">
      <?= function_exists('guidedTourHtml') ? guidedTourHtml('tickets') : '' ?>
      <div class="btn-group tickets-view-toggle" role="group" aria-label="<?= h(t('tickets_view_mode')) ?>">
        <button type="button" class="btn btn-light border btn-soft<?= $ticketsInitialView === 'cards' ? ' active' : '' ?>" data-tickets-view="cards" aria-pressed="<?= $ticketsInitialView === 'cards' ? 'true' : 'false' ?>">
          <i class="bi bi-grid-1x2 ms-1"></i> <?= t('tickets_view_cards') ?>
        </button>
        <button type="button" class="btn btn-light border btn-soft<?= $ticketsInitialView === 'table' ? ' active' : '' ?>" data-tickets-view="table" aria-pressed="<?= $ticketsInitialView === 'table' ? 'true' : 'false' ?>">
          <i class="bi bi-table ms-1"></i> <?= t('tickets_view_table') ?>
        </button>
      </div>
      <?php
        // طباعة كل البلاغات المطابقة للفلاتر الحالية (مو صفحة الـ15)
        // الطباعة والتصدير بنفس فلاتر القائمة الحالية كلها
        $printListParams = array_filter([
          'q' => $q, 'status' => $status, 'priority' => $priority, 'team' => $team,
          'assigned_to' => $assTo, 'place_type' => $placeTypeF,
          'lab_id' => $labIdF ?: '', 'classroom_id' => $roomIdF ?: '', 'warehouse_office_id' => $woIdF ?: '',
          'campus' => $campusF, 'building' => $buildingF,
          'date_from' => $dateFromF, 'date_to' => $dateToF,
          'repeat' => $repeatF ? '1' : '', 'overdue' => $overdueF ? '1' : '',
          'followup' => $followupF ? '1' : '', 'urgent' => $urgentF, 'source' => $sourceF,
        ], fn($v) => $v !== '' && $v !== '0');
        $printListLabel = t('tickets_print_list');
        if ($printListLabel === 'tickets_print_list') $printListLabel = 'طباعة جميع البلاغات';
      ?>
      <?php if ($canExportTickets): ?>
      <a class="btn btn-light border btn-soft" target="_blank" rel="noopener"
         href="<?= h(url('tickets/print_list', $printListParams)) ?>">
        <i class="bi bi-printer ms-1"></i> <?= h($printListLabel) ?>
      </a>
      <a class="btn btn-light border btn-soft"
         href="<?= h(url('tickets/export_list', $printListParams)) ?>">
        <i class="bi bi-file-earmark-excel ms-1"></i> <?= t('tickets_export_excel') ?>
      </a>
      <?php endif; ?>
      <?php if ($canCreateTicket): ?>
      <a class="btn btn-primary btn-soft" data-tour="tickets-new" href="<?= h($addUrl) ?>">
        <i class="bi bi-plus-lg ms-1"></i> <?= t('tickets_new') ?>
      </a>
      <?php endif; ?>
    </div>
  </div>

  <?php require __DIR__ . '/_focus_shortcuts.php'; ?>

  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <!-- إحصائيات الحالات الأربع بنطاق المستخدم وفلاتره (عدا فلتر الحالة) -->
  <?php
    $ticketStats = [
      ['key' => 'open', 'label' => t('tickets_stat_open'), 'icon' => 'bi-circle-fill'],
      ['key' => 'in_progress', 'label' => t('tickets_status_in_progress'), 'icon' => 'bi-arrow-repeat'],
      ['key' => 'pending_closure', 'label' => t('tickets_stat_pending_closure'), 'icon' => 'bi-patch-check'],
      ['key' => 'closed', 'label' => t('tickets_stat_closed'), 'icon' => 'bi-lock-fill'],
    ];
  ?>
  <div class="tickets-stats no-print" role="group" aria-label="<?= h(t('tickets_col_status')) ?>">
    <?php foreach ($ticketStats as $stat): ?>
      <a class="tickets-stat<?= $status === $stat['key'] ? ' is-active' : '' ?>"
         href="<?= h(buildTicketsUrl(['status' => $status === $stat['key'] ? '' : $stat['key'], 'p' => 1])) ?>"
         aria-pressed="<?= $status === $stat['key'] ? 'true' : 'false' ?>">
        <span class="tickets-stat-label"><i class="bi <?= h($stat['icon']) ?>"></i> <?= h($stat['label']) ?></span>
        <strong class="tickets-stat-count" dir="ltr"><?= (int)($statusCounts[$stat['key']] ?? 0) ?></strong>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- مركز العاجلة: أعداد ضمن نطاقك، والضغط يفلتر القائمة -->
  <?php
    $urgentChips = [
      ['key' => 'critical', 'icon' => 'bi-fire', 'label' => t('tickets_urgent_critical'),
       'count' => (int)($urgentCounts['critical'] ?? 0), 'active' => $urgentF === 'critical',
       'url' => buildTicketsUrl(['urgent' => $urgentF === 'critical' ? '' : 'critical',
         'followup' => '', 'status' => '', 'priority' => '', 'p' => 1])],
      ['key' => 'overdue', 'icon' => 'bi-alarm', 'label' => t('tickets_urgent_overdue'),
       'count' => (int)($urgentCounts['overdue'] ?? 0), 'active' => $urgentF === 'overdue',
       'url' => buildTicketsUrl(['urgent' => $urgentF === 'overdue' ? '' : 'overdue',
         'followup' => '', 'status' => '', 'p' => 1])],
      ['key' => 'followup', 'icon' => 'bi-hourglass-split', 'label' => t('tickets_urgent_followup'),
       'count' => $followupCount, 'active' => $followupF,
       'url' => buildTicketsUrl(['followup' => $followupF ? '' : '1', 'urgent' => '', 'p' => 1])],
      ['key' => 'unassigned', 'icon' => 'bi-person-exclamation', 'label' => t('tickets_urgent_unassigned'),
       'count' => (int)($urgentCounts['unassigned'] ?? 0), 'active' => $urgentF === 'unassigned',
       'url' => buildTicketsUrl(['urgent' => $urgentF === 'unassigned' ? '' : 'unassigned',
         'followup' => '', 'status' => '', 'assigned_to' => '', 'p' => 1])],
    ];
  ?>
  <div class="tickets-urgent no-print" data-focus-secondary role="group" aria-label="<?= h(t('tickets_urgent_title')) ?>">
    <span class="tickets-urgent-title"><i class="bi bi-lightning-charge-fill"></i> <?= t('tickets_urgent_title') ?></span>
    <?php foreach ($urgentChips as $chip): ?>
      <a class="tickets-urgent-chip<?= $chip['active'] ? ' is-active' : '' ?><?= $chip['count'] > 0 ? ' has-count' : '' ?>"
         href="<?= h($chip['url']) ?>" aria-pressed="<?= $chip['active'] ? 'true' : 'false' ?>">
        <i class="bi <?= h($chip['icon']) ?>"></i> <?= h($chip['label']) ?>
        <strong dir="ltr"><?= (int)$chip['count'] ?></strong>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- مقارنة الأداء: الفترة الحالية مقابل اللي قبلها، ضمن نطاقك -->
  <?php if ($performance !== null): ?>
    <?php
      $perfCur = is_array($performance['current'] ?? null) ? $performance['current'] : [];
      $perfPrev = is_array($performance['previous'] ?? null) ? $performance['previous'] : [];
      $perfMetrics = [
        ['label' => t('tickets_perf_opened'), 'icon' => 'bi-plus-circle',
         'cur' => (int)($perfCur['opened'] ?? 0), 'prev' => (int)($perfPrev['opened'] ?? 0),
         'curText' => (string)(int)($perfCur['opened'] ?? 0),
         'prevText' => (string)(int)($perfPrev['opened'] ?? 0), 'good' => 'neutral'],
        ['label' => t('tickets_perf_closed'), 'icon' => 'bi-check2-circle',
         'cur' => (int)($perfCur['closed'] ?? 0), 'prev' => (int)($perfPrev['closed'] ?? 0),
         'curText' => (string)(int)($perfCur['closed'] ?? 0),
         'prevText' => (string)(int)($perfPrev['closed'] ?? 0), 'good' => 'up'],
        ['label' => t('tickets_perf_avg'), 'icon' => 'bi-stopwatch',
         'cur' => $perfCur['avg_hours'] ?? null, 'prev' => $perfPrev['avg_hours'] ?? null,
         'curText' => ticketPerfDuration($perfCur['avg_hours'] ?? null),
         'prevText' => ticketPerfDuration($perfPrev['avg_hours'] ?? null), 'good' => 'down'],
        ['label' => t('tickets_perf_breach'), 'icon' => 'bi-alarm',
         'cur' => (int)($perfCur['sla_breach'] ?? 0), 'prev' => (int)($perfPrev['sla_breach'] ?? 0),
         'curText' => (string)(int)($perfCur['sla_breach'] ?? 0),
         'prevText' => (string)(int)($perfPrev['sla_breach'] ?? 0), 'good' => 'down'],
      ];
    ?>
    <div class="cardx mb-3 no-print tickets-perf" data-focus-secondary>
      <div class="cardx-body">
        <div class="tickets-perf-head">
          <div>
            <div class="cardx-title mb-0">
              <i class="bi bi-graph-up-arrow text-primary ms-1"></i> <?= t('tickets_perf_title') ?>
            </div>
            <div class="td-muted small"><?= h(t('tickets_perf_subtitle', ['days' => $perfDays])) ?></div>
          </div>
          <div class="btn-group" role="group" aria-label="<?= h(t('tickets_perf_title')) ?>">
            <?php foreach ([7, 30] as $daysOption): ?>
              <a class="btn btn-sm btn-soft <?= $perfDays === $daysOption ? 'btn-primary' : 'btn-light border' ?>"
                 href="<?= h(buildTicketsUrl(['perf' => $daysOption])) ?>"
                 aria-pressed="<?= $perfDays === $daysOption ? 'true' : 'false' ?>">
                <?= h(t('tickets_perf_days', ['days' => $daysOption])) ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="tickets-perf-grid">
          <?php foreach ($perfMetrics as $metric): ?>
            <?php
              $curVal = $metric['cur']; $prevVal = $metric['prev'];
              $deltaClass = 'is-neutral'; $deltaText = t('tickets_perf_no_data');
              if ($curVal !== null && $prevVal !== null) {
                $diff = (float)$curVal - (float)$prevVal;
                if (abs($diff) < 0.0001) {
                  $deltaText = '→ ' . t('tickets_perf_same');
                } else {
                  $arrow = $diff > 0 ? '↑' : '↓';
                  $deltaText = $arrow . ' ' . ((float)$prevVal != 0.0
                    ? number_format(abs($diff) / abs((float)$prevVal) * 100) . '%'
                    : '+' . rtrim(rtrim(number_format(abs($diff), 1), '0'), '.'));
                  if ($metric['good'] === 'up') $deltaClass = $diff > 0 ? 'is-good' : 'is-bad';
                  if ($metric['good'] === 'down') $deltaClass = $diff < 0 ? 'is-good' : 'is-bad';
                }
              }
            ?>
            <div class="tickets-perf-item">
              <div class="tickets-perf-label"><i class="bi <?= h($metric['icon']) ?>"></i> <?= h($metric['label']) ?></div>
              <div class="tickets-perf-value"><?= h($metric['curText']) ?></div>
              <div class="tickets-perf-delta <?= h($deltaClass) ?>" dir="auto"><?= h($deltaText) ?></div>
              <div class="td-muted small"><?= h(t('tickets_perf_previous', ['value' => $metric['prevText']])) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- بحث وفلترة -->
  <div class="cardx mb-3 no-print" data-tour="tickets-filters" data-focus-secondary>
    <div class="cardx-body">
      <div class="cardx-title">
        <i class="bi bi-funnel text-primary ms-1"></i> <?= t('tickets_search_filter') ?>
      </div>

      <form method="get" data-tickets-filter-form>
        <input type="hidden" name="page" value="tickets/index">
        <input type="hidden" name="p" value="1">
        <input type="hidden" name="perf" value="<?= $perfDays ?>">
        <?php if ($followupF): ?>
          <input type="hidden" name="followup" value="1">
        <?php endif; ?>
        <?php if ($urgentF !== ''): ?>
          <input type="hidden" name="urgent" value="<?= h($urgentF) ?>">
        <?php endif; ?>
        <?php if ($sourceF !== ''): ?>
          <input type="hidden" name="source" value="<?= h($sourceF) ?>">
        <?php endif; ?>

        <!-- فلاتر أساسية ظاهرة: بحث، حالة، قسم، أولوية -->
        <div class="filters">
          <input class="form-control input-soft" id="ticketsSearchInput" name="q" value="<?= h($q) ?>"
                 placeholder="<?= t('tickets_search_placeholder') ?>">

          <select class="form-select select-soft" name="status" aria-label="<?= t('tickets_col_status') ?>">
            <option value=""><?= t('tickets_all_statuses') ?></option>
            <?php foreach ($statusOptions as $val => $lbl): ?>
              <option value="<?= h($val) ?>" <?= $status === $val ? 'selected' : '' ?>>
                <?= h($lbl) ?>
              </option>
            <?php endforeach; ?>
          </select>

          <select class="form-select select-soft" name="team" aria-label="<?= t('tickets_col_team') ?>">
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

          <select class="form-select select-soft" name="priority" aria-label="<?= t('tickets_col_priority') ?>">
            <option value=""><?= t('tickets_all_priorities') ?></option>
            <?php foreach ($priorityOptions as $val => $lbl): ?>
              <option value="<?= h($val) ?>" <?= $priority === $val ? 'selected' : '' ?>>
                <?= h($lbl) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <!-- فلاتر متقدمة مطوية، تنفتح تلقائياً إن فيها قيمة -->
        <details class="tickets-advanced-filters"<?= $advancedOpen ? ' open' : '' ?>>
          <summary><i class="bi bi-sliders ms-1"></i> <?= t('tickets_advanced_filters') ?></summary>
          <div class="filters mt-2">
            <?php if (!empty($usersList)): ?>
            <select class="form-select select-soft" name="assigned_to" aria-label="<?= t('tickets_col_assignee') ?>">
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
            <?php endif; ?>

            <select class="form-select select-soft" name="place_type" aria-label="<?= t('tickets_filter_place_type') ?>">
              <option value=""><?= t('tickets_filter_all_places') ?></option>
              <option value="lab" <?= $placeTypeF === 'lab' ? 'selected' : '' ?>><?= t('tickets_place_lab') ?></option>
              <option value="classroom" <?= $placeTypeF === 'classroom' ? 'selected' : '' ?>><?= t('tickets_place_classroom') ?></option>
              <option value="warehouse" <?= $placeTypeF === 'warehouse' ? 'selected' : '' ?>><?= t('places_type_warehouse') ?></option>
              <option value="office" <?= $placeTypeF === 'office' ? 'selected' : '' ?>><?= t('places_type_office') ?></option>
              <option value="warehouses_offices" <?= $placeTypeF === 'warehouses_offices' ? 'selected' : '' ?>><?= t('tickets_place_warehouses_offices') ?></option>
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
            <?php if ($woList !== []): ?>
            <select class="form-select select-soft" name="warehouse_office_id" aria-label="<?= t('tickets_filter_all_warehouses_offices') ?>">
              <option value=""><?= t('tickets_filter_all_warehouses_offices') ?></option>
              <?php foreach ($woList as $place): ?>
                <option value="<?= (int)$place->id ?>" <?= $woIdF === (int)$place->id ? 'selected' : '' ?>><?= h(t('places_type_' . (string)($place->place_type ?? 'warehouse')) . ' — ' . trim((string)$place->campus) . (trim((string)($place->building ?? '')) !== '' ? ' - ' . trim((string)$place->building) : '') . ' - ' . trim((string)$place->name)) ?></option>
              <?php endforeach; ?>
            </select>
            <?php endif; ?>

            <select class="form-select select-soft" name="campus" aria-label="<?= t('tickets_filter_all_campuses') ?>">
              <option value=""><?= t('tickets_filter_all_campuses') ?></option>
              <?php foreach ($campusOptions as $campusOption): ?>
                <option value="<?= h($campusOption) ?>" <?= $campusF === $campusOption ? 'selected' : '' ?>><?= h($campusOption) ?></option>
              <?php endforeach; ?>
              <?php if ($campusF !== '' && !in_array($campusF, $campusOptions, true)): ?>
                <option value="<?= h($campusF) ?>" selected><?= h($campusF) ?></option>
              <?php endif; ?>
            </select>
            <select class="form-select select-soft" name="building" aria-label="<?= t('tickets_filter_all_buildings') ?>">
              <option value=""><?= t('tickets_filter_all_buildings') ?></option>
              <?php foreach ($buildingOptions as $buildingOption): ?>
                <option value="<?= h($buildingOption) ?>" <?= $buildingF === $buildingOption ? 'selected' : '' ?>><?= h($buildingOption) ?></option>
              <?php endforeach; ?>
              <?php if ($buildingF !== '' && !in_array($buildingF, $buildingOptions, true)): ?>
                <option value="<?= h($buildingF) ?>" selected><?= h($buildingF) ?></option>
              <?php endif; ?>
            </select>
            <label class="tickets-filter-date">
              <span><?= t('tickets_filter_date_from') ?></span>
              <input type="date" class="form-control input-soft" name="date_from" value="<?= h($dateFromF) ?>">
            </label>
            <label class="tickets-filter-date">
              <span><?= t('tickets_filter_date_to') ?></span>
              <input type="date" class="form-control input-soft" name="date_to" value="<?= h($dateToF) ?>">
            </label>
            <label class="form-check tickets-filter-check">
              <input class="form-check-input" type="checkbox" name="repeat" value="1" <?= $repeatF ? 'checked' : '' ?>>
              <span class="form-check-label"><?= t('tickets_filter_repeat_only') ?></span>
            </label>
            <label class="form-check tickets-filter-check">
              <input class="form-check-input" type="checkbox" name="overdue" value="1" <?= $overdueF ? 'checked' : '' ?>>
              <span class="form-check-label"><?= t('tickets_filter_overdue_only') ?></span>
            </label>
          </div>
        </details>

        <div class="d-flex flex-wrap gap-2 mt-3" style="justify-content: flex-start;">
          <button class="btn btn-primary btn-soft" type="submit">
            <i class="bi bi-search ms-1"></i> <?= t('tickets_apply') ?>
          </button>
          <?php // المسح يرجع لقائمة نظيفة تماماً، بما فيه source=qr والمتابعة والعاجلة ?>
          <a class="btn btn-light border btn-soft" href="<?= h(url('tickets/index')) ?>">
            <i class="bi bi-x-circle ms-1"></i> <?= t('tickets_clear') ?>
          </a>
          <a class="btn <?= $followupF ? 'btn-warning' : 'btn-outline-warning' ?> btn-soft" data-tour="tickets-followup"
             href="<?= h(buildTicketsUrl(['followup' => $followupF ? '' : '1', 'urgent' => '', 'p' => 1])) ?>"
             aria-pressed="<?= $followupF ? 'true' : 'false' ?>">
            <i class="bi bi-hourglass-split ms-1"></i> <?= t('tickets_followup_filter', ['count' => $followupCount]) ?>
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- جدول التذاكر -->
  <div class="cardx tickets-results" id="ticketsResults">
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
    <div class="cardx-body" id="ticketsCardsWrap"<?= $ticketsInitialView === 'table' ? ' hidden' : '' ?>>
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
              $subject = renamedTicketSubject((string)($ticket->subject ?? ''));
              $requester = (string)($ticket->user_name ?? $ticket->requester_name ?? '—');
              $assigned = (string)($ticket->assigned_to_name ?? t('tickets_unassigned'));
              $dept = (string)($ticket->department ?? ($ticket->team ?? ''));
              [$stCls, $stLbl, $stIcon] = displayStatusUi((string)($ticket->display_status_key ?? 'open'));
              [$prCls, $prLbl, $prIcon] = priorityUi((string)($ticket->priority ?? ''));
              $showUrl = url('tickets/show', ['id' => $id]);
              $printUrl = url('tickets/print', ['id' => $id]);
              [$placeLabel, $placeUrl, $placesCount, $placesDone] = ticketPlaceInfo($ticket);
              if ($placesCount > 1) {
                $placeLabel .= ' ' . t('tickets_places_more', ['count' => $placesCount - 1])
                  . ' · ' . t('tickets_places_progress', ['done' => $placesDone, 'total' => $placesCount]);
              }
              if ($placeLabel === '') {
                $placeLabel = teamLabel($dept);
              }
              $createdTs = strtotime((string)($ticket->created_at ?? '')) ?: 0;
              $isOpen = function_exists('ticketFollowupIsOpen')
                ? ticketFollowupIsOpen((string)($ticket->status ?? ''))
                : in_array(trim((string)($ticket->status ?? '')), ['Open', 'In Progress'], true);
              // شارة متأخر بنفس تعريف الفلتر: SLA قسم×أولوية،
              // بدون زمن التعليق، والمعلّق ما يُحسب متأخراً
              $isOverdue = class_exists('Ticket')
                ? Ticket::isOverdue($ticket)
                : ($isOpen && $createdTs > 0 && (time() - $createdTs) > 72 * 3600);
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
                  <?php if (!empty($ticket->escalated_badge)): ?><span class="badgex danger"><i class="bi bi-exclamation-diamond-fill"></i> <?= t('tickets_escalated_badge') ?></span><?php endif; ?>
                  <?php if (!empty($ticket->manager_escalated_to)): ?><span class="badgex danger"><i class="bi bi-arrow-up-right-circle"></i> <?= t('tickets_manager_escalated_badge') ?></span><?php endif; ?>
                  <?php if (!empty($ticket->is_repeat_fault)): ?><a class="badgex repeat-fault text-decoration-none" href="<?= h($showUrl) ?>#ticket-related" title="<?= h(t('tickets_repeat_related')) ?>"><i class="bi bi-arrow-repeat"></i> <?= t('repeat_fault_badge') ?></a><?php endif; ?>
                </span>
              </div>
              <a class="ticket-card-subject" href="<?= h($showUrl) ?>"><?= h($subject !== '' ? $subject : '—') ?></a>
              <div class="ticket-card-meta">
                <span><i class="bi bi-geo-alt"></i>
                  <?php if ($placeUrl !== ''): ?><a class="text-decoration-none" href="<?= h($placeUrl) ?>"><?= h($placeLabel) ?></a>
                  <?php else: ?><?= h($placeLabel) ?><?php endif; ?>
                </span>
                <span><i class="bi bi-diagram-3"></i> <?= h(t('tickets_col_team')) ?>: <?= h(teamLabel($dept)) ?></span>
                <span><i class="bi bi-person"></i> <?= h(t('tickets_col_assignee')) ?>: <?= h($assigned) ?></span>
                <span><i class="bi bi-person-raised-hand"></i> <?= h(t('tickets_col_requester')) ?>: <?= h($requester) ?></span>
                <span title="<?= h((string)($ticket->updated_at ?? '')) ?>"><i class="bi bi-clock-history"></i>
                  <?= h(t('tickets_last_update_relative', ['time' => t('tickets_time_ago', ['time' => ticketDurationLabel($ticket->updated_at ?? $ticket->created_at ?? '')])])) ?>
                  · <?= h(t('tickets_col_age')) ?>: <?= h(ticketAgeLabel($ticket)) ?>
                </span>
                <span><i class="bi bi-chat-dots"></i> <?= (int)($ticket->updates_count ?? 0) ?> <?= h(t('tickets_col_updates')) ?>
                  · <i class="bi bi-paperclip"></i> <?= (int)($ticket->attachments_count ?? 0) ?> <?= h(t('tickets_col_attachments')) ?></span>
                <?php
                  $healthMissing = class_exists('Ticket') ? Ticket::healthMissing($ticket) : [];
                  $healthLabels = [
                    'assignee' => t('tickets_health_missing_assignee'),
                    'place' => t('tickets_health_missing_place'),
                    'description' => t('tickets_health_missing_description'),
                    'photo' => t('tickets_health_missing_photo'),
                  ];
                ?>
                <?php if ($healthMissing === []): ?>
                  <span class="ticket-health is-complete"><i class="bi bi-check-circle-fill"></i> <?= t('tickets_health_complete') ?></span>
                <?php else: ?>
                  <span class="ticket-health is-missing"><i class="bi bi-exclamation-circle-fill"></i>
                    <?= h(t('tickets_health_missing', ['items' => implode((function_exists('currentLang') && currentLang() === 'en') ? ', ' : '، ', array_map(
                      fn($key) => $healthLabels[$key] ?? $key, $healthMissing))])) ?></span>
                <?php endif; ?>
              </div>
              <div class="ticket-card-actions no-print">
                <button type="button" class="btn btn-light border btn-soft btn-sm" data-ticket-preview="<?= $id ?>"
                        aria-haspopup="dialog"><i class="bi bi-layout-sidebar-reverse ms-1"></i><?= t('tickets_preview') ?></button>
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
    <div class="cardx-body p-0" id="ticketsTableWrap"<?= $ticketsInitialView === 'table' ? '' : ' hidden' ?>>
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
              <th><?= t('tickets_col_place') ?></th>
              <th><?= t('tickets_col_requester') ?></th>
              <th><?= t('tickets_col_requested_for') ?></th>
              <th><?= t('tickets_col_assignee') ?></th>
              <th><?= t('tickets_col_asset') ?></th>
              <th><?= t('tickets_col_team') ?></th>
              <th><?= t('tickets_col_status') ?></th>
              <th><?= t('tickets_col_priority') ?></th>
              <th><?= t('tickets_col_age') ?></th>
              <th class="text-center"><i class="bi bi-chat-dots ms-1"></i><?= t('tickets_col_updates') ?></th>
              <th class="text-center"><i class="bi bi-paperclip ms-1"></i><?= t('tickets_col_attachments') ?></th>
              <th><?= t('tickets_col_last_update') ?></th>
              <th class="text-center no-print"><?= t('tickets_col_actions') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($tickets)): ?>
              <tr>
                <td colspan="<?= $canConvertToReport ? 16 : 15 ?>" class="text-center td-muted py-5">
                  <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                  <?= t('tickets_empty') ?>
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($tickets as $ticket): ?>
                <?php
                  $id = (int)($ticket->id ?? 0);

                  $ticketNo = (string)($ticket->ticket_number ?? ($ticket->ticket_no ?? ('TCK-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT))));
                  $subject  = renamedTicketSubject((string)($ticket->subject ?? ''));
                  $desc     = (string)($ticket->description ?? '');

                  $requester = (string)($ticket->user_name ?? $ticket->requester_name ?? '—');
                  $forName   = (string)($ticket->requested_for_name ?? '—');
                  $assigned  = (string)($ticket->assigned_to_name ?? t('tickets_unassigned'));

                  $dept     = (string)($ticket->department ?? ($ticket->team ?? ''));
                  $assetTag = (string)($ticket->asset_tag ?? '—');

                  $updatesCount = (int)($ticket->updates_count ?? 0);
                  $attachCount  = (int)($ticket->attachments_count ?? 0);

                  $dt = (string)($ticket->updated_at ?? ($ticket->created_at ?? '—'));

                  [$stCls, $stLbl, $stIcon] = displayStatusUi((string)($ticket->display_status_key ?? 'open'));
                  [$placeLabel, $placeUrl, $placesCount, $placesDone] = ticketPlaceInfo($ticket);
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
                    <?php if (trim($desc) !== ''): ?>
                      <div class="td-muted small mt-1"><?= h($short) ?></div>
                    <?php endif; ?>
                  </td>

                  <td style="min-width: 180px;">
                    <?php if ($placeLabel !== ''): ?>
                      <?php if ($placeUrl !== ''): ?>
                        <a class="text-decoration-none" href="<?= h($placeUrl) ?>"><i class="bi bi-geo-alt"></i> <?= h($placeLabel) ?></a>
                      <?php else: ?>
                        <span dir="auto"><?= h($placeLabel) ?></span>
                      <?php endif; ?>
                      <?php if ($placesCount > 1): ?>
                        <span class="badge bg-secondary"><?= t('tickets_places_more', ['count' => $placesCount - 1]) ?></span>
                        <span class="td-muted fw-bold"><?= t('tickets_places_progress', ['done' => $placesDone, 'total' => $placesCount]) ?></span>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="td-muted">—</span>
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
                    <?php if (!empty($ticket->escalated_badge)): ?>
                      <div class="mt-1"><span class="badgex danger"><i class="bi bi-exclamation-diamond-fill"></i> <?= t('tickets_escalated_badge') ?></span></div>
                    <?php endif; ?>
                    <?php if (!empty($ticket->manager_escalated_to)): ?>
                      <div class="mt-1"><span class="badgex danger"><i class="bi bi-arrow-up-right-circle"></i> <?= t('tickets_manager_escalated_badge') ?></span></div>
                    <?php endif; ?>
                    <?php if (!empty($ticket->is_repeat_fault)): ?>
                      <div class="mt-1"><a class="badgex repeat-fault text-decoration-none" href="<?= h($showUrl) ?>#ticket-related" title="<?= h(t('tickets_repeat_related')) ?>"><i class="bi bi-arrow-repeat"></i> <?= t('repeat_fault_badge') ?></a></div>
                    <?php endif; ?>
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

                  <td class="td-muted text-nowrap small" title="<?= h((string)($ticket->created_at ?? '')) ?>"><?= h(ticketAgeLabel($ticket)) ?></td>
                  <td class="td-muted text-center fw-semibold" dir="ltr"><?= $updatesCount ?></td>
                  <td class="td-muted text-center fw-semibold" dir="ltr"><?= $attachCount ?></td>
                  <td class="td-muted text-nowrap small" dir="ltr"><?= h($dt) ?></td>

                  <td class="text-center no-print text-nowrap">
                    <button type="button" class="icon-btn" data-ticket-preview="<?= $id ?>"
                            title="<?= h(t('tickets_preview')) ?>" aria-label="<?= h(t('tickets_preview')) ?>"
                            aria-haspopup="dialog">
                      <i class="bi bi-layout-sidebar-reverse"></i>
                    </button>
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

<!-- معاينة سريعة: لوحة جانبية بدون مغادرة القائمة -->
<div class="ticket-preview-backdrop no-print" id="ticketPreviewBackdrop" hidden></div>
<aside class="ticket-preview no-print" id="ticketPreview" role="dialog" aria-modal="true"
       aria-labelledby="ticketPreviewTitle" hidden>
  <div class="ticket-preview-head">
    <strong id="ticketPreviewTitle"><?= t('tickets_preview') ?></strong>
    <button type="button" class="icon-btn" id="ticketPreviewClose"
            aria-label="<?= h(t('tickets_preview_close')) ?>" title="<?= h(t('tickets_preview_close')) ?>">
      <i class="bi bi-x-lg"></i>
    </button>
  </div>
  <div class="ticket-preview-body" id="ticketPreviewBody"></div>
  <div class="ticket-preview-actions" id="ticketPreviewActions"></div>
</aside>

<script>
// معاينة سريعة للبلاغ بلوحة جانبية؛ النصوص تُبنى بـ textContent فما
// يتنفذ أي HTML جاي من بيانات البلاغ، والصلاحيات محسومة بالخادم.
(function () {
  var baseUrl = <?= json_encode($previewUrl, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var L = <?= json_encode([
    'loading' => t('tickets_preview_loading'),
    'error' => t('tickets_preview_error'),
    'places' => t('tickets_preview_places'),
    'lastUpdates' => t('tickets_preview_last_updates'),
    'noUpdates' => t('tickets_no_updates'),
    'internal' => t('tickets_internal_badge'),
    'assignee' => t('tickets_col_assignee'),
    'requester' => t('tickets_col_requester'),
    'requestedFor' => t('tickets_col_requested_for'),
    'department' => t('tickets_col_team'),
    'asset' => t('tickets_col_asset'),
    'created' => t('tickets_created_at'),
    'updated' => t('tickets_col_last_update'),
    'healthComplete' => t('tickets_health_complete'),
    'healthMissing' => t('tickets_health_missing'),
    'open' => t('tickets_view_details'),
    'print' => t('tickets_print'),
    'whatsapp' => t('tickets_whatsapp_assignee'),
    'sep' => (function_exists('currentLang') && currentLang() === 'en') ? ', ' : '، ',
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var panel = document.getElementById('ticketPreview');
  var backdrop = document.getElementById('ticketPreviewBackdrop');
  var body = document.getElementById('ticketPreviewBody');
  var actions = document.getElementById('ticketPreviewActions');
  var closeBtn = document.getElementById('ticketPreviewClose');
  var lastTrigger = null;
  var requestSeq = 0;

  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) { node.className = cls; }
    if (text !== undefined && text !== null && text !== '') { node.textContent = text; }
    return node;
  }
  function badgeClass(cls, fallback) {
    // ألوان الحالة/الأولوية الموحّدة: قائمة بيضاء فقط من الخادم
    var allowed = ['ok', 'info', 'warn', 'medium', 'high', 'urgent', 'danger', 'muted'];
    return allowed.indexOf(cls) !== -1 ? cls : fallback;
  }
  function metaRow(label, value) {
    if (!value) { return null; }
    var row = el('div', 'ticket-preview-meta-row');
    row.appendChild(el('span', 'ticket-preview-meta-label', label));
    row.appendChild(el('span', '', value));
    return row;
  }
  function actionLink(href, cls, icon, label, blank) {
    var a = el('a', cls);
    a.href = href;
    if (blank) { a.target = '_blank'; a.rel = 'noopener'; }
    var i = el('i', 'bi ' + icon + ' ms-1');
    a.appendChild(i);
    a.appendChild(document.createTextNode(label));
    return a;
  }
  function render(ticket) {
    body.textContent = '';
    actions.textContent = '';
    var head = el('div', 'ticket-preview-summary');
    var badges = el('div', 'd-flex flex-wrap gap-1 align-items-center');
    badges.appendChild(el('span', 'td-muted fw-bold small', ticket.ticket_no));
    badges.appendChild(el('span', 'badgex ' + badgeClass(ticket.status_class, 'info'), ticket.status_label));
    badges.appendChild(el('span', 'badgex ' + badgeClass(ticket.priority_class, 'warn'), ticket.priority_label));
    head.appendChild(badges);
    head.appendChild(el('div', 'ticket-preview-subject', ticket.subject || '—'));
    if (ticket.description) {
      head.appendChild(el('p', 'ticket-preview-desc', ticket.description));
    }
    var meta = el('div', 'ticket-preview-meta');
    [metaRow(L.assignee, ticket.assignee),
     metaRow(L.requester, ticket.requester),
     metaRow(L.requestedFor, ticket.requested_for),
     metaRow(L.department, ticket.department_label),
     metaRow(L.asset, ticket.asset_tag),
     metaRow(L.created, ticket.created_at),
     metaRow(L.updated, ticket.updated_at)].forEach(function (row) {
      if (row) { meta.appendChild(row); }
    });
    var missing = ticket.health_missing || [];
    var health = el('div', 'ticket-health ' + (missing.length ? 'is-missing' : 'is-complete'));
    health.appendChild(el('i', 'bi ' + (missing.length ? 'bi-exclamation-circle-fill' : 'bi-check-circle-fill')));
    health.appendChild(document.createTextNode(' ' + (missing.length
      ? L.healthMissing.replace('{items}', missing.join(L.sep))
      : L.healthComplete)));
    meta.appendChild(health);
    head.appendChild(meta);
    body.appendChild(head);

    if ((ticket.places || []).length) {
      body.appendChild(el('div', 'ticket-preview-heading', L.places));
      var list = el('ul', 'ticket-preview-places');
      ticket.places.forEach(function (place) {
        var item = el('li', '');
        var link = el('a', 'text-decoration-none', place.label);
        link.href = place.url;
        item.appendChild(link);
        if (place.done) {
          item.appendChild(el('span', 'badgex ok ms-2', '✓'));
        }
        list.appendChild(item);
      });
      body.appendChild(list);
    }

    body.appendChild(el('div', 'ticket-preview-heading', L.lastUpdates));
    if (!(ticket.updates || []).length) {
      body.appendChild(el('div', 'td-muted small', L.noUpdates));
    } else {
      var updates = el('div', 'ticket-preview-updates');
      ticket.updates.forEach(function (update) {
        var item = el('div', 'ticket-preview-update' + (update.internal ? ' is-internal' : ''));
        var top = el('div', 'd-flex flex-wrap gap-2 align-items-center');
        top.appendChild(el('strong', '', update.user || '—'));
        top.appendChild(el('span', 'td-muted small', update.created_at));
        if (update.internal) {
          top.appendChild(el('span', 'badgex warn', L.internal));
        }
        item.appendChild(top);
        item.appendChild(el('div', 'ticket-preview-update-text', update.text));
        updates.appendChild(item);
      });
      body.appendChild(updates);
    }

    actions.appendChild(actionLink(ticket.show_url, 'btn btn-primary btn-soft btn-sm', 'bi-eye', L.open, false));
    actions.appendChild(actionLink(ticket.print_url, 'btn btn-light border btn-soft btn-sm', 'bi-printer', L.print, true));
    if (ticket.whatsapp_url) {
      actions.appendChild(actionLink(ticket.whatsapp_url, 'btn btn-success btn-soft btn-sm', 'bi-whatsapp', L.whatsapp, true));
    }
  }
  function openPanel(trigger) {
    lastTrigger = trigger;
    panel.hidden = false;
    backdrop.hidden = false;
    document.body.classList.add('ticket-preview-open');
    requestAnimationFrame(function () {
      panel.classList.add('is-open');
      backdrop.classList.add('is-open');
    });
    if (closeBtn) { closeBtn.focus(); }
  }
  function closePanel() {
    requestSeq++;
    panel.classList.remove('is-open');
    backdrop.classList.remove('is-open');
    document.body.classList.remove('ticket-preview-open');
    setTimeout(function () {
      panel.hidden = true;
      backdrop.hidden = true;
    }, 220);
    if (lastTrigger) { lastTrigger.focus(); }
  }
  document.querySelectorAll('[data-ticket-preview]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var seq = ++requestSeq;
      openPanel(btn);
      body.textContent = '';
      actions.textContent = '';
      body.appendChild(el('div', 'td-muted py-4 text-center', L.loading));
      var sep = baseUrl.indexOf('?') === -1 ? '?' : '&';
      fetch(baseUrl + sep + 'id=' + encodeURIComponent(btn.getAttribute('data-ticket-preview')),
        { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (res) {
          if (!res.ok) { throw new Error('preview'); }
          return res.json();
        })
        .then(function (data) {
          if (seq !== requestSeq) { return; }
          if (!data || !data.ok || !data.ticket) { throw new Error('preview'); }
          render(data.ticket);
        })
        .catch(function () {
          if (seq !== requestSeq) { return; }
          body.textContent = '';
          body.appendChild(el('div', 'alert alert-danger mb-0', L.error));
        });
    });
  });
  if (closeBtn) { closeBtn.addEventListener('click', closePanel); }
  if (backdrop) { backdrop.addEventListener('click', closePanel); }
  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !panel.hidden) { closePanel(); }
  });
})();
</script>

<script>
// وضع عرض البلاغات: بطاقات (افتراضي) أو جدول، محفوظ لكل مستخدم
(function () {
  var key = 'rafd_tickets_view_<?= $meId ?>';
  var cards = document.getElementById('ticketsCardsWrap');
  var table = document.getElementById('ticketsTableWrap');
  var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-tickets-view]'));
  function apply(mode, save) {
    if (mode !== 'table') { mode = 'cards'; }
    if (cards) { cards.hidden = mode !== 'cards'; }
    if (table) { table.hidden = mode !== 'table'; }
    buttons.forEach(function (btn) {
      var active = btn.getAttribute('data-tickets-view') === mode;
      btn.classList.toggle('active', active);
      btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    if (save) {
      if (window.RafdPrefs) { window.RafdPrefs.set(key, mode); }
      else { try { localStorage.setItem(key, mode); } catch (e) {} }
    }
  }
  var saved = 'cards';
  try {
    saved = (window.RafdPrefs ? window.RafdPrefs.migrate(key) : localStorage.getItem(key)) || 'cards';
  } catch (e) {}
  apply(saved, false);
  buttons.forEach(function (btn) {
    btn.addEventListener('click', function () { apply(btn.getAttribute('data-tickets-view'), true); });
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
<script>
// هيكل تحميل عند إرسال فلتر البلاغات: الفلترة تبقى بالخادم مثل
// ما هي، بس المستخدم يشوف إن القائمة تتحدث بدل صفحة جامدة.
(function () {
  var form = document.querySelector('[data-tickets-filter-form]');
  var results = document.getElementById('ticketsResults');
  if (!form || !results) return;
  var label = <?= json_encode(t('tickets_filter_loading'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var submitted = false;
  form.addEventListener('submit', function (ev) {
    if (submitted) { ev.preventDefault(); return; }
    submitted = true;
    results.setAttribute('aria-busy', 'true');
    var box = document.createElement('div');
    box.className = 'tickets-skeleton no-print';
    box.setAttribute('role', 'status');
    var head = document.createElement('div');
    head.className = 'tickets-skeleton-label';
    var spin = document.createElement('span');
    spin.className = 'spinner-border spinner-border-sm';
    spin.setAttribute('aria-hidden', 'true');
    head.appendChild(spin);
    head.appendChild(document.createTextNode(label));
    box.appendChild(head);
    for (var i = 0; i < 4; i++) {
      var row = document.createElement('div');
      row.className = 'tickets-skeleton-row';
      row.setAttribute('aria-hidden', 'true');
      ['w-40', 'w-90', 'w-70'].forEach(function (w) {
        var bar = document.createElement('div');
        bar.className = 'tickets-skeleton-bar ' + w;
        row.appendChild(bar);
      });
      box.appendChild(row);
    }
    results.appendChild(box);
  });
  // الرجوع بزر المتصفح من ذاكرة الصفحة: شيل الهيكل واسمح بالإرسال
  window.addEventListener('pageshow', function (ev) {
    if (!ev.persisted) return;
    submitted = false;
    results.removeAttribute('aria-busy');
    var box = results.querySelector('.tickets-skeleton');
    if (box) box.remove();
  });
})();
</script>
<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}