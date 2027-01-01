<?php
// app/views/tickets/show.php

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

if (!function_exists('fmt_dt')) {
  function fmt_dt($v): string {
    if (!$v) return '—';
    $ts = strtotime((string)$v);
    if (!$ts) return (string)$v;
    return date('Y-m-d H:i', $ts);
  }
}

if (!function_exists('ticketStatusUi')) {
  function ticketStatusUi(string $st): array {
    $st = trim($st);
    // العربية القديمة تطلع بشارة حالتها الرسمية
    $legacy = [
      'مفتوح' => 'Open', 'مفتوحة' => 'Open', 'جديدة' => 'Open',
      'قيد المعالجة' => 'In Progress', 'جاري الشغل عليه' => 'In Progress',
      'جاري الشغل عليها' => 'In Progress', 'جاري العمل' => 'In Progress',
      'تم الحل' => 'Resolved', 'انحل' => 'Resolved', 'محلولة' => 'Resolved',
      'مغلق' => 'Closed', 'مغلقة' => 'Closed', 'مقفل' => 'Closed',
      'مصعّد' => 'Escalated', 'مصعد' => 'Escalated',
      'مصعّدة' => 'Escalated', 'مصعدة' => 'Escalated',
      'محال' => 'Escalated', 'محالة' => 'Escalated',
      'محال إلى قسم آخر' => 'Escalated',
    ];
    $st = $legacy[mb_strtolower($st)] ?? $st;
    if ($st === 'Open')        return ['info',   t('tickets_status_open'),        'bi-circle-fill'];
    if ($st === 'In Progress') return ['warn',   t('tickets_status_in_progress'), 'bi-arrow-repeat'];
    if ($st === 'On Hold')     return ['muted',  t('tickets_status_on_hold'),     'bi-pause-circle-fill'];
    if ($st === 'Resolved')    return ['ok',     t('tickets_status_resolved'),    'bi-check2-circle'];
    if ($st === 'Closed')      return ['muted',  t('tickets_status_closed'),      'bi-lock-fill'];
    if ($st === 'Escalated')   return ['danger', t('tickets_status_escalated'),   'bi-exclamation-diamond-fill'];
    return ['info', ($st !== '' ? $st : '—'), 'bi-circle-fill'];
  }
}

if (!function_exists('ticketDisplayStatusUi')) {
  // حالات العرض الست الموحدة (نفس مفاتيح النموذج والقائمة)
  function ticketDisplayStatusUi(string $key): array {
    return match ($key) {
      'in_progress'      => ['warn',   t('tickets_status_in_progress'),      'bi-arrow-repeat'],
      'on_hold'          => ['muted',  t('tickets_status_on_hold'),          'bi-pause-circle-fill'],
      'pending_closure'  => ['pending', t('tickets_status_pending_closure'), 'bi-patch-question'],
      'closure_rejected' => ['danger', t('tickets_status_closure_rejected'), 'bi-patch-exclamation-fill'],
      'closed'           => ['muted',  t('tickets_status_closed'),           'bi-lock-fill'],
      default            => ['info',   t('tickets_status_open'),             'bi-circle-fill'],
    };
  }
}

if (!function_exists('ticketDurationLabel')) {
  function ticketDurationLabel(?int $seconds): string {
    if ($seconds === null) return '—';
    $seconds = max(0, $seconds);
    if ($seconds < 60) return t('tickets_duration_under_minute');
    $minutes = intdiv($seconds, 60);
    if ($minutes < 60) return t('tickets_duration_minutes', ['count' => $minutes]);
    $hours = intdiv($minutes, 60);
    if ($hours < 24) {
      $rest = $minutes % 60;
      return $rest > 0
        ? t('tickets_duration_hours_minutes', ['hours' => $hours, 'minutes' => $rest])
        : t('tickets_duration_hours', ['count' => $hours]);
    }
    $days = intdiv($hours, 24);
    $restHours = $hours % 24;
    return $restHours > 0
      ? t('tickets_duration_days_hours', ['days' => $days, 'hours' => $restHours])
      : t('tickets_duration_days', ['count' => $days]);
  }
}

if (!function_exists('ticketPriorityUi')) {
  function ticketPriorityUi(string $pr): array {
    $pr = trim($pr);
    // أولويات عربية مخزنة قديمة تُعرض بنفس تسمية الكود الإنجليزي
    $pr = ['حرجة' => 'Critical', 'عالية جداً' => 'Critical',
        'عالية جدا' => 'Critical', 'عاجلة' => 'Critical',
        'عالية' => 'High', 'متوسطة' => 'Medium', 'منخفضة' => 'Low'][$pr] ?? $pr;
    if ($pr === 'Critical') return ['urgent', t('tickets_priority_critical'), 'bi-fire'];
    if ($pr === 'High')     return ['high',   t('tickets_priority_high'),     'bi-exclamation-triangle-fill'];
    if ($pr === 'Medium')   return ['medium', t('tickets_priority_medium'),   'bi-dash-circle'];
    if ($pr === 'Low')      return ['muted',  t('tickets_priority_low'),      'bi-arrow-down-circle'];
    return ['muted', ($pr !== '' ? $pr : '—'), 'bi-dash-circle'];
  }
}

if (!function_exists('ticketTeamLabel')) {
  function ticketTeamLabel(string $team): string {
    return function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel($team) : ($team !== '' ? $team : '—');
  }
}

// ===== Data =====
$data        = $data ?? [];
if (!is_array($data)) $data = [];

$ticket      = $data['ticket'] ?? null;
$ticketPlaces = is_array($data['places'] ?? null) ? $data['places'] : (is_array($ticket->places ?? null) ? $ticket->places : []);
$canTogglePlaces = !empty($data['can_toggle_places']);
$canInternal = !empty($data['can_internal']);
// نفس بوابات الخادم (من الكنترولر): المحاضر/المدقق عرض بس،
// فما تظهر لهم نماذج حالة/تصعيد تُرفض عند الحفظ
$canUpdateStatus = array_key_exists('can_update_status', $data)
  ? !empty($data['can_update_status'])
  : (function_exists('can') && (can('tickets.edit') || can('tickets.assign')));
$canAssignTicket = array_key_exists('can_assign_ticket', $data)
  ? !empty($data['can_assign_ticket'])
  : (function_exists('can') && can('tickets.assign'));
// تحويل القسم بصلاحية tickets.assign خادمياً فقط، لا بصلاحية
// الإسناد الأوسع (مدير إحالة/اعتماد) حتى لا يظهر نموذج يُرفض
$canTransferDepartment = !empty($data['can_transfer_department']);
$canChangePriority = !empty($data['can_change_priority']);
$canEditDetails = !empty($data['can_edit_details']);
$isStaff = !empty($data['is_staff']);
$displayStatusKey = (string)($data['display_status_key'] ?? 'open');
$escalatedBadge = !empty($data['escalated_badge']);
$closureRejectedReason = trim((string)($data['closure_rejected_reason'] ?? ''));
$uploadLimits = is_array($data['upload_limits'] ?? null) ? $data['upload_limits'] : [];
$updates     = is_array($data['updates'] ?? null) ? $data['updates'] : [];
$attachments = is_array($data['attachments'] ?? null) ? $data['attachments'] : [];
$users       = is_array($data['users'] ?? null) ? $data['users'] : [];
$relatedTickets = is_array($data['related_tickets'] ?? null) ? $data['related_tickets'] : [];
$activity    = is_array($data['activity'] ?? null) ? $data['activity'] : [];
$activityEntries = is_array($activity['entries'] ?? null) ? $activity['entries'] : [];
$ratingState = is_array($data['rating_state'] ?? null) ? $data['rating_state'] : [];
$ratingLatest = $ratingState['latest'] ?? null;
$ratingHistory = is_array($ratingState['history'] ?? null) ? $ratingState['history'] : [];
// «بانتظار الرد» للطلب المعلّق فعلاً بس؛ الملغي بعد إعادة الفتح/الإحالة لا يظهر معلّقاً
$ratingPending = $ratingLatest && ($ratingLatest->status ?? '') === 'active'
  && $ratingLatest->rating === null;

$prefix  = urlroot_prefix();
$backUrl = url('tickets/index');

if (!$ticket) {
  echo '<div class="page-wrap"><div class="alert alert-danger">' . t('tickets_not_found') . '</div>'
     . '<a class="btn btn-light border btn-soft" href="' . h($backUrl) . '"><i class="bi bi-arrow-right ms-1"></i> ' . t('tickets_back_to_list_short') . '</a></div>';
  if (defined('APPROOT')) {
    require_once APPROOT . '/views/layouts/footer.php';
  } else {
    require_once __DIR__ . '/../layouts/footer.php';
  }
  return;
}

$ticketId = (int)($ticket->id ?? 0);
$ticketNo = (string)($ticket->ticket_no ?? ($ticket->ticket_number ?? ('TCK-' . str_pad((string)$ticketId, 6, '0', STR_PAD_LEFT))));

$status   = (string)($ticket->status ?? '');
// الحالة الحالية بصيغتها الرسمية عشان تنختار بالنموذج، فبلاغ
// مصعّد/عربي قديم ما يرجع مفتوحاً بمجرد حفظ النموذج
$statusLegacyMap = [
  'open' => 'Open', 'مفتوح' => 'Open', 'مفتوحة' => 'Open', 'جديدة' => 'Open',
  'in progress' => 'In Progress', 'قيد المعالجة' => 'In Progress',
  'جاري الشغل عليه' => 'In Progress', 'جاري الشغل عليها' => 'In Progress',
  'resolved' => 'Resolved', 'تم الحل' => 'Resolved', 'انحل' => 'Resolved',
  'closed' => 'Closed', 'مغلق' => 'Closed', 'مغلقة' => 'Closed', 'مقفل' => 'Closed',
  'on hold' => 'On Hold', 'معلّق' => 'On Hold', 'معلق' => 'On Hold',
  'معلّقة' => 'On Hold', 'معلقة' => 'On Hold', 'موقوف' => 'On Hold',
  'escalated' => 'Escalated', 'مصعّد' => 'Escalated', 'مصعد' => 'Escalated',
  'مصعّدة' => 'Escalated', 'مصعدة' => 'Escalated',
  'محال' => 'Escalated', 'محالة' => 'Escalated',
  'محال إلى قسم آخر' => 'Escalated',
];
$status = $statusLegacyMap[mb_strtolower(trim($status))] ?? $status;
$priority = (string)($ticket->priority ?? '');

[$stCls, $stLbl, $stIcon] = ticketStatusUi($status);
[$dispCls, $dispLbl, $dispIcon] = ticketDisplayStatusUi($displayStatusKey);
[$prCls, $prLbl, $prIcon] = ticketPriorityUi($priority);

$togglePlaceUrl = url('tickets/toggle_place');
$updateUrl = url('tickets/update_status');
$canDecideClosure = !empty($data['can_decide_closure']);
$closurePending = !empty($ticket->closure_approval_manager_id);
$closureTarget = Ticket::normalizeStatus($ticket->closure_target_status ?? '') ?: 'Closed';
[, $closureTargetLabel] = ticketStatusUi($closureTarget);
$escUrl    = url('tickets/escalate');
$uploadUrl = url('tickets/upload');
$commentUrl = url('tickets/comment');

$subject   = renamedTicketSubject((string)($ticket->subject ?? '—'));
$desc      = (string)($ticket->description ?? '—');
$contact   = (string)($ticket->contact_info ?? '—');
$team      = (string)($ticket->team ?? '');

$requester = (string)($ticket->user_name ?? $ticket->requester_name ?? '—');
$forName   = (string)($ticket->requested_for_name ?? '—');
$assignee  = (string)($ticket->assigned_to_name ?? t('tickets_unassigned'));

$createdAt = $ticket->created_at ?? null;
$closedAt  = $ticket->closed_at ?? null;
$assetTag  = (string)($ticket->asset_tag ?? (!empty($ticket->asset_id) ? ('ID: ' . (int)$ticket->asset_id) : '—'));

// بديل قديم إن لم تصل الأماكن من الكنترولر
if ($ticketPlaces === [] && (!empty($ticket->lab_id) || !empty($ticket->classroom_id))) {
  if (!empty($ticket->lab_id)) {
    $ticketPlaces[] = (object)['place_type' => 'lab', 'place_id' => (int)$ticket->lab_id, 'status' => 'pending',
      'label' => trim((string)($ticket->lab_campus ?? '')) . ' - ' . trim((string)($ticket->lab_name ?? ('#' . (int)$ticket->lab_id)))];
  }
  if (!empty($ticket->classroom_id)) {
    $legacyPlaceType = in_array(($ticket->classroom_place_type ?? ''), ['classroom', 'warehouse', 'office'], true)
      ? (string)$ticket->classroom_place_type : 'classroom';
    $ticketPlaces[] = (object)['place_type' => $legacyPlaceType, 'place_id' => (int)$ticket->classroom_id, 'status' => 'pending',
      'label' => trim((string)($ticket->classroom_campus ?? ''))
        . (trim((string)($ticket->classroom_building ?? '')) !== '' ? ' - ' . trim((string)$ticket->classroom_building) : '')
        . ' - ' . trim((string)($ticket->classroom_name ?? ('#' . (int)$ticket->classroom_id)))];
  }
}
$placesTotal = count($ticketPlaces);
$placesDone = count(array_filter($ticketPlaces, fn($p) => ($p->status ?? '') === 'done'));

// مدة المعالجة: من الإنشاء للآن أو للإغلاق، مطروحاً زمن التعليق
$durationSeconds = null;
$holdSeconds = 0;
$createdTs = $createdAt ? strtotime((string)$createdAt) : false;
if ($createdTs !== false) {
  $isClosedTicket = in_array($status, ['Resolved', 'Closed'], true);
  $endTs = time();
  if ($isClosedTicket) {
    $closedTs = $closedAt ? strtotime((string)$closedAt) : false;
    if ($closedTs === false && !empty($ticket->updated_at)) {
      $closedTs = strtotime((string)$ticket->updated_at);
    }
    if ($closedTs !== false) $endTs = $closedTs;
  }
  $holdSeconds = max(0, (int)($ticket->on_hold_seconds ?? 0));
  $holdSinceTs = !empty($ticket->on_hold_since)
    ? strtotime((string)$ticket->on_hold_since) : false;
  if ($holdSinceTs !== false) {
    $holdSeconds += max(0, min($endTs, time()) - $holdSinceTs);
  }
  $durationSeconds = max(0, ($endTs - $createdTs) - $holdSeconds);
}

// القابلة للاختيار مباشرة: بانتظار الاعتماد/مرفوض الإغلاق
// مشتقتان للعرض، والإحالة من نموذج تحويل القسم لا من هنا
$statusOptions = [
  'Open'        => t('tickets_status_open_opt'),
  'In Progress' => t('tickets_status_in_progress_opt'),
  'On Hold'     => t('tickets_status_on_hold_opt'),
  'Resolved'    => t('tickets_status_resolved_opt'),
  'Closed'      => t('tickets_status_closed_opt'),
];
$priorityOptions = [
  'Critical' => t('tickets_priority_critical'),
  'High'     => t('tickets_priority_high'),
  'Medium'   => t('tickets_priority_medium'),
  'Low'      => t('tickets_priority_low'),
];
$priorityCanonical = class_exists('Ticket')
  ? (Ticket::normalizePriority($priority) ?? '') : $priority;

// ===== واتساب: محادثة جاهزة برسالة معبأة (بدون API) =====
if (!class_exists('QrReporter') && defined('APPROOT') && is_file(APPROOT . '/models/QrReporter.php')) {
  require_once APPROOT . '/models/QrReporter.php';
}
$waDigits = static function ($raw): string {
  $raw = trim((string)$raw);
  if ($raw === '' || !class_exists('QrReporter')) return '';
  return ltrim(QrReporter::normalizeWhatsapp($raw), '+');
};
$waPlaces = [];
foreach ($ticketPlaces as $place) {
  $label = trim((string)($place->label ?? ''));
  if ($label !== '') $waPlaces[] = $label;
}
$waPlaceText = $waPlaces !== [] ? implode('، ', $waPlaces) : ($assetTag !== '—' ? $assetTag : ticketTeamLabel($team));
$waLink = function_exists('absoluteUrl') ? absoluteUrl('tickets/show', ['id' => $ticketId]) : url('tickets/show', ['id' => $ticketId]);
$waParams = [
  'no' => $ticketNo, 'subject' => $subject, 'place' => $waPlaceText,
  'priority' => $prLbl, 'status' => $dispLbl, 'link' => $waLink,
];
// الخصوصية تنحسم بالكنترولر: الأرقام ما توصل هنا إلا للطاقم،
// وهذي البوابات حماية ثانية بالعرض (لا زر للنفس أبدًا)
$waStaff = !empty($data['whatsapp_staff']);
$meId = (int)($_SESSION['user_id'] ?? 0);
$assigneeId = (int)($ticket->assigned_to ?? 0);
$assigneeWa = $waStaff && $assigneeId !== $meId
  ? $waDigits($data['assignee_phone'] ?? '') : '';
$assigneeWaUrl = ($assigneeWa !== '' && $assigneeId !== $meId)
  ? 'https://wa.me/' . $assigneeWa . '?text=' . rawurlencode(t('tickets_whatsapp_msg_assignee', $waParams + ['name' => $assignee]))
  : '';
$reporterIsMe = $meId > 0
  && ((int)($ticket->created_by ?? 0) === $meId
    || (int)($ticket->requested_for_user_id ?? 0) === $meId);
$reporterWa = $reporterIsMe ? '' : $waDigits($data['reporter_phone'] ?? '');
$reporterWaUrl = $reporterWa !== ''
  ? 'https://wa.me/' . $reporterWa . '?text=' . rawurlencode(t('tickets_whatsapp_msg_reporter', $waParams + ['name' => $requester]))
  : '';

// ===== رحلة البلاغ: مراحل من التحديثات المسجلة =====
if (!function_exists('ticketStatusKey')) {
  function ticketStatusKey(string $st): string {
    $st = mb_strtolower(trim($st));
    if (in_array($st, ['open', 'مفتوح'], true)) return 'Open';
    if (in_array($st, ['in progress', 'جاري الشغل عليه', 'قيد المعالجة'], true)) return 'In Progress';
    if (in_array($st, ['on hold', 'معلّق', 'معلق', 'معلقة', 'موقوف'], true)) return 'On Hold';
    if (in_array($st, ['resolved', 'تم الحل', 'انحل'], true)) return 'Resolved';
    if (in_array($st, ['closed', 'مغلق', 'مغلقة', 'مقفل'], true)) return 'Closed';
    if (in_array($st, ['escalated', 'مصعّد', 'مصعد', 'مصعّدة', 'مصعدة', 'محال', 'محالة', 'محال إلى قسم آخر'], true)) return 'Escalated';
    return trim($st) === '' ? '' : $st;
  }
}

$userNameById = [];
foreach ($users as $formUser) {
  $formUserId = (int)($formUser->id ?? 0);
  if ($formUserId > 0) $userNameById[$formUserId] = (string)($formUser->name ?? ('#' . $formUserId));
}
if ($assigneeId > 0 && !isset($userNameById[$assigneeId])) {
  $userNameById[$assigneeId] = $assignee;
}

$journey = [];
$journeySeq = 0;
$addJourney = static function (string $title, string $detail, $date, string $icon, string $state) use (&$journey, &$journeySeq): void {
  $ts = $date ? strtotime((string)$date) : false;
  $journey[] = [
    'title' => $title,
    'detail' => $detail,
    'date' => $date,
    'icon' => $icon,
    'state' => $state,
    'ts' => $ts === false ? 0 : $ts,
    'seq' => $journeySeq++,
  ];
};

$addJourney(
  t('tickets_journey_created'),
  $requester !== '—' ? t('tickets_journey_by', ['name' => $requester]) : '',
  $createdAt,
  'bi-plus-circle-fill',
  'done'
);

$updatesAsc = array_reverse($updates);
$hasAssignmentEvent = false;
$hasProgressEvent = false;
$hasCloseEvent = false;
foreach ($updatesAsc as $u) {
  $actor = trim((string)($u->user_name ?? ''));
  $actorDetail = $actor !== '' ? t('tickets_journey_by', ['name' => $actor]) : '';
  $eventDate = $u->created_at ?? null;

  $oldAssigneeId = (int)($u->old_assignee_id ?? 0);
  $newAssigneeId = (int)($u->new_assignee_id ?? 0);
  if ($oldAssigneeId !== $newAssigneeId) {
    $hasAssignmentEvent = true;
    if ($newAssigneeId > 0) {
      $newName = trim((string)($u->new_assignee_name ?? ''));
      if ($newName === '') $newName = $userNameById[$newAssigneeId] ?? ('#' . $newAssigneeId);
      $addJourney(
        t($oldAssigneeId > 0 ? 'tickets_journey_reassigned' : 'tickets_journey_assigned', ['name' => $newName]),
        $actor !== '' && $actor !== $newName ? $actorDetail : '',
        $eventDate,
        $oldAssigneeId > 0 ? 'bi-person-gear' : 'bi-person-check',
        'done'
      );
    } else {
      $oldName = trim((string)($u->old_assignee_name ?? ''));
      if ($oldName === '') $oldName = $userNameById[$oldAssigneeId] ?? ('#' . $oldAssigneeId);
      $addJourney(
        t('tickets_journey_unassigned', ['name' => $oldName]),
        $actorDetail,
        $eventDate,
        'bi-person-slash',
        'current'
      );
    }
  }

  $oldStatusKey = ticketStatusKey((string)($u->old_status ?? ''));
  $newStatusKey = ticketStatusKey((string)($u->new_status ?? ($u->status ?? '')));
  $isSecondTransfer = $newStatusKey === 'Escalated' && $oldStatusKey === 'Escalated'
    && preg_match('/^(?:تصعّد|أُحيل) البلاغ إلى:/u', trim((string)($u->comment ?? ''))) === 1;
  if ($newStatusKey !== '' && ($newStatusKey !== $oldStatusKey || $isSecondTransfer)) {
    if ($newStatusKey === 'Escalated') {
      $addJourney(t('tickets_journey_escalated'), $actorDetail, $eventDate, 'bi-arrow-up-right-circle', 'danger');
    } elseif ($newStatusKey === 'On Hold') {
      $addJourney(t('tickets_status_on_hold'), $actorDetail, $eventDate, 'bi-pause-circle-fill', 'current');
    } elseif ($newStatusKey === 'In Progress') {
      $hasProgressEvent = true;
      $addJourney(t('tickets_journey_in_progress'), $actorDetail, $eventDate, 'bi-arrow-repeat', 'current');
    } elseif ($newStatusKey === 'Resolved') {
      $hasCloseEvent = true;
      $addJourney(t('tickets_journey_resolved'), $actorDetail, $eventDate, 'bi-check2-circle', 'done');
    } elseif ($newStatusKey === 'Closed') {
      $hasCloseEvent = true;
      $addJourney(t('tickets_journey_closed'), $actorDetail, $eventDate, 'bi-lock-fill', 'done');
    } elseif ($newStatusKey === 'Open' && in_array($oldStatusKey, ['Resolved', 'Closed', 'Escalated', 'In Progress'], true)) {
      $addJourney(t('tickets_journey_reopened'), $actorDetail, $eventDate, 'bi-arrow-counterclockwise', 'current');
    } elseif ($oldStatusKey !== '') {
      [, $fromLbl] = ticketStatusUi($oldStatusKey);
      [, $toLbl] = ticketStatusUi($newStatusKey);
      $addJourney(
        t('tickets_journey_status_changed', ['from' => $fromLbl, 'to' => $toLbl]),
        $actorDetail,
        $eventDate,
        'bi-activity',
        'current'
      );
    }
  }
}

// تعيين أول ما انكتب له تحديث (انعيّن وقت فتح البلاغ)
if ($assigneeId > 0 && !$hasAssignmentEvent) {
  $addJourney(
    t('tickets_journey_assigned', ['name' => $assignee]),
    '',
    $createdAt,
    'bi-person-check',
    'done'
  );
}
// حالة حالية بدون انتقال مسجل (بيانات قديمة)
$currentStatusKey = ticketStatusKey($status);
if ($currentStatusKey === 'In Progress' && !$hasProgressEvent) {
  $addJourney(t('tickets_journey_in_progress'), '', $ticket->updated_at ?? $createdAt, 'bi-arrow-repeat', 'current');
}
if (in_array($currentStatusKey, ['Resolved', 'Closed'], true) && !$hasCloseEvent) {
  $addJourney(
    t($currentStatusKey === 'Resolved' ? 'tickets_journey_resolved' : 'tickets_journey_closed'),
    '',
    $closedAt ?: ($ticket->updated_at ?? $createdAt),
    $currentStatusKey === 'Resolved' ? 'bi-check2-circle' : 'bi-lock-fill',
    'done'
  );
}

usort($journey, static function (array $a, array $b): int {
  if ($a['ts'] !== $b['ts']) return $a['ts'] <=> $b['ts'];
  return $a['seq'] <=> $b['seq'];
});

// المرحلة الجاية لسا ما صارت
if (!in_array($currentStatusKey, ['Resolved', 'Closed'], true)) {
  if ($assigneeId <= 0) {
    $addJourney(t('tickets_journey_waiting_assignment'), t('tickets_journey_not_yet'), null, 'bi-person-plus', 'pending');
  } elseif ($currentStatusKey === 'Open') {
    $addJourney(t('tickets_journey_waiting_progress'), t('tickets_journey_not_yet'), null, 'bi-hourglass-split', 'pending');
  } else {
    $addJourney(t('tickets_journey_waiting_close'), t('tickets_journey_not_yet'), null, 'bi-lock', 'pending');
  }
}

// ===== المحادثة: تحديثات، ومرفقات كل تعليق داخل فقاعته =====
// المرفقات كلها (المرئية للمستخدم) بقسم مستقل تحت، فلا تتكرر
// هنا إلا مرتبطة بتعليقها؛ والمستقلة لا تظهر فقاعات مكررة.
$attachmentsByUpdate = [];
foreach ($attachments as $a) {
  $linkedUpdateId = (int)($a->update_id ?? 0);
  if ($linkedUpdateId > 0) $attachmentsByUpdate[$linkedUpdateId][] = $a;
}
$stream = [];
foreach ($updates as $u) {
  $ts = !empty($u->created_at) ? strtotime((string)$u->created_at) : false;
  $stream[] = ['type' => 'update', 'item' => $u, 'ts' => $ts === false ? 0 : $ts, 'id' => (int)($u->id ?? 0)];
}
// المحادثة بترتيبها الطبيعي: القديم فوق والجديد تحت عند خانة الكتابة
usort($stream, static function (array $a, array $b): int {
  if ($a['ts'] !== $b['ts']) return $a['ts'] <=> $b['ts'];
  return $a['id'] <=> $b['id'];
});
// مرفقات القسم المستقل: الأحدث أولاً كما وصلت من النموذج
$visibleAttachments = array_values(array_filter($attachments, static function ($a) {
  return (string)($a->file_path ?? '') !== '' || (int)($a->id ?? 0) > 0;
}));

// صورة/أحرف صاحب الرسالة
if (!function_exists('ticketChatAvatar')) {
  function ticketChatAvatar(string $name, $rawAvatar): string {
    $url = function_exists('avatarUrl') ? avatarUrl($rawAvatar !== null ? (string)$rawAvatar : null) : null;
    if ($url !== null && $url !== '') {
      return '<span class="ticket-chat-avatar"><img src="'
        . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" alt="" loading="lazy"'
        . ' onerror="this.parentNode.classList.add(\'is-initials\');this.remove();"></span>';
    }
    $initials = '';
    foreach (preg_split('/\s+/u', trim($name)) ?: [] as $part) {
      if ($part === '') continue;
      $initials .= mb_substr($part, 0, 1);
      if (mb_strlen($initials) >= 2) break;
    }
    return '<span class="ticket-chat-avatar is-initials" aria-hidden="true">'
      . htmlspecialchars($initials !== '' ? $initials : '؟', ENT_QUOTES, 'UTF-8') . '</span>';
  }
}
$contactDisplay = trim((string)($data['contact_info_display'] ?? '')) !== ''
  ? trim((string)$data['contact_info_display']) : '—';
$reporterPhoneDisplay = trim((string)($data['reporter_phone_display'] ?? ''));
$reporterEmailDisplay = trim((string)($data['reporter_email_display'] ?? ''));
$assigneePhoneDisplay = $isStaff ? trim((string)($data['assignee_phone'] ?? '')) : '';
?>

<div class="page-wrap">

  <?php require __DIR__ . '/_focus_shortcuts.php'; ?>

  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <!-- رأس البلاغ: الرقم والعنوان والحالة والأولوية والقسم والإجراءات -->
  <div class="cardx ticket-show-hero mb-3">
    <div class="cardx-body">
      <div class="d-flex align-items-start justify-content-between flex-wrap gap-2">
        <div class="ticket-show-head-main">
          <div class="td-muted small fw-bold">
            <i class="bi bi-ticket-perforated text-primary"></i>
            <?= t('tickets_details_title', ['id' => $ticketId]) ?>
            <span dir="ltr">(<?= h($ticketNo) ?>)</span>
          </div>
          <h1 class="ticket-show-hero-subject mb-0"><?= h($subject) ?></h1>
        </div>
        <div class="page-actions no-print">
          <?php if ($canEditDetails): ?>
            <button type="button" class="btn btn-light border btn-soft" id="ticketEditToggle"
                    aria-expanded="false" aria-controls="ticketEditPanel">
              <i class="bi bi-pencil-square ms-1"></i> <?= t('tickets_edit_details') ?>
            </button>
          <?php endif; ?>
          <a class="btn btn-light border btn-soft" target="_blank" rel="noopener"
             href="<?= h(url('tickets/print', ['id' => $ticketId])) ?>">
            <i class="bi bi-printer ms-1"></i> <?= t('tickets_print') ?>
          </a>
          <a class="btn btn-light border btn-soft" href="<?= h($backUrl) ?>">
            <i class="bi bi-arrow-right ms-1"></i> <?= t('tickets_back_to_list_short') ?>
          </a>
        </div>
      </div>
      <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
        <span class="badgex <?= h($dispCls) ?>">
          <i class="bi <?= h($dispIcon) ?>"></i> <?= h($dispLbl) ?>
        </span>
        <?php if ($escalatedBadge): ?>
          <span class="badgex danger">
            <i class="bi bi-arrow-up-right-circle"></i> <?= t('tickets_escalated_badge') ?>
          </span>
        <?php endif; ?>
        <span class="badgex <?= h($prCls) ?>">
          <i class="bi <?= h($prIcon) ?>"></i> <?= h($prLbl) ?>
        </span>
        <span class="badgex info">
          <i class="bi bi-diagram-3"></i> <?= h(ticketTeamLabel($team)) ?>
        </span>
        <?php if (!empty($ticket->manager_escalated_to)): ?>
          <span class="badgex danger"><i class="bi bi-arrow-up-right-circle"></i> <?= t('tickets_manager_escalated_badge') ?></span>
        <?php endif; ?>
        <?php if (!empty($data['repeat_fault_groups'])): ?>
          <a class="badgex repeat-fault text-decoration-none" href="<?= url('reports/repeat_faults') ?>"><i class="bi bi-arrow-repeat"></i> <?= t('repeat_fault_badge') ?></a>
        <?php endif; ?>
      </div>

      <?php if ($canEditDetails): ?>
      <form class="ticket-edit-panel no-print" id="ticketEditPanel" method="post"
            action="<?= h(url('tickets/edit_details')) ?>" hidden>
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
        <div class="mb-2">
          <label class="form-label fw-bold small" for="ticketEditSubject"><?= t('tickets_subject_label') ?></label>
          <input class="form-control input-soft" id="ticketEditSubject" name="subject"
                 maxlength="190" required value="<?= h($subject) ?>">
        </div>
        <div class="mb-2">
          <label class="form-label fw-bold small" for="ticketEditDescription"><?= t('tickets_description_label') ?></label>
          <textarea class="form-control input-soft" id="ticketEditDescription" name="description"
                    rows="4" maxlength="10000" required><?= h($desc === '—' ? '' : $desc) ?></textarea>
        </div>
        <div class="d-flex gap-2 flex-wrap">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-check2 ms-1"></i> <?= t('tickets_edit_details_save') ?>
          </button>
          <button type="button" class="btn btn-light border btn-soft" id="ticketEditCancel">
            <?= t('tickets_cancel') ?>
          </button>
        </div>
      </form>
      <?php endif; ?>

      <!-- شريط معلومات سريع -->
      <div class="ticket-quick-strip">
        <div class="ticket-quick-item">
          <span class="ticket-quick-label"><i class="bi bi-person-circle"></i> <?= t('tickets_quick_requester') ?></span>
          <span class="ticket-quick-value"><?= h($requester) ?></span>
        </div>
        <div class="ticket-quick-item">
          <span class="ticket-quick-label"><i class="bi bi-person-check"></i> <?= t('tickets_quick_assignee') ?></span>
          <span class="ticket-quick-value"><?= h($assignee) ?></span>
        </div>
        <div class="ticket-quick-item">
          <span class="ticket-quick-label"><i class="bi bi-clock-history"></i> <?= t('tickets_quick_created') ?></span>
          <span class="ticket-quick-value" dir="ltr"><?= h(fmt_dt($createdAt)) ?></span>
        </div>
        <div class="ticket-quick-item">
          <span class="ticket-quick-label"><i class="bi bi-hourglass-split"></i> <?= t('tickets_quick_duration') ?></span>
          <span class="ticket-quick-value"><?= h(ticketDurationLabel($durationSeconds)) ?>
            <?php if ($holdSeconds > 0): ?>
              <span class="td-muted small fw-semibold">(<?= h(t('tickets_duration_hold_note', ['hold' => ticketDurationLabel($holdSeconds)])) ?>)</span>
            <?php elseif (in_array($status, ['Resolved', 'Closed'], true)): ?>
              <span class="td-muted small fw-semibold">(<?= t('tickets_duration_closed_note') ?>)</span>
            <?php endif; ?>
          </span>
        </div>
      </div>
    </div>
  </div>

  <?php if ($displayStatusKey === 'closure_rejected' && $canInternal): ?>
  <!-- سبب رفض الإغلاق للفني/الطاقم -->
  <div class="alert alert-danger ticket-closure-rejected-card" role="alert">
    <div class="fw-bold"><i class="bi bi-patch-exclamation-fill ms-1"></i><?= t('tickets_closure_rejected_title') ?></div>
    <?php if ($closureRejectedReason !== ''): ?>
      <div class="mt-1"><span class="fw-bold"><?= t('tickets_closure_rejected_reason_label') ?>:</span>
        <span style="white-space:pre-wrap"><?= h($closureRejectedReason) ?></span></div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- زر إجراءات الجوال: الشريط الجانبي ينهار هنا بدل التكدس أسفل الصفحة -->
  <button type="button" class="btn btn-primary btn-soft w-100 mb-3 no-print ticket-actions-toggle"
          id="ticketActionsToggle" aria-expanded="false" aria-controls="ticketActionsAside"
          data-open-label="<?= h(t('tickets_actions_toggle_open')) ?>"
          data-close-label="<?= h(t('tickets_actions_toggle_close')) ?>">
    <i class="bi bi-ui-checks ms-1"></i><span><?= t('tickets_actions_toggle_open') ?></span>
  </button>

  <div class="ticket-grid">

    <!-- العمود الرئيسي -->
    <div>

      <?php if ($placesTotal > 0): ?>
                  <?= h(implode('، ', array_filter(array_map(
                    static fn($p) => trim((string)($p->label ?? '')),
                    $ticketPlaces
                  )))) ?>
                <?php else: ?>
                  <?= t('tickets_place_general') ?>
                <?php endif; ?>
              </div>
            </div>
            <div class="kv">
              <div class="k"><?= t('tickets_related_asset') ?></div>
              <div class="v" dir="ltr">
                <?php if (!empty($ticket->asset_id)): ?>
                  <a href="<?= h(url('assets/show', ['id' => (int)$ticket->asset_id])) ?>" class="text-decoration-none">
                    <?= h($assetTag) ?> <i class="bi bi-box-arrow-up-left small"></i>
                  </a>
                <?php else: ?>
                  <?= h($assetTag) ?>
                <?php endif; ?>
              </div>
            </div>
            <div class="kv">
              <div class="k"><?= t('tickets_created_at') ?></div>
              <div class="v" dir="ltr"><?= h(fmt_dt($createdAt)) ?></div>
            </div>
            <div class="kv">
              <div class="k"><?= t('tickets_closed_at') ?></div>
              <div class="v" dir="ltr"><?= h($closedAt ? fmt_dt($closedAt) : '—') ?></div>
            </div>
          </div>
        </div>
      </div>

      <!-- وصف المشكلة -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-info-circle text-primary"></i>
          <span><?= t('tickets_description_label') ?></span>
        </div>
        <div class="cardx-body">
          <div class="stat-tile ticket-desc"><?= h($desc) ?></div>
        </div>
      </div>

      <?php if ($placesTotal > 0): ?>
      <!-- أماكن التذكرة وحالة كل مكان -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-geo-alt text-primary"></i>
            <span><?= t('tickets_places_title') ?></span>
          </div>
          <span class="badgex <?= $placesDone === $placesTotal ? 'ok' : 'info' ?>">
            <?= t('tickets_places_progress', ['done' => $placesDone, 'total' => $placesTotal]) ?>
          </span>
        </div>
        <div class="cardx-body">
          <div class="official-wizard-progress mb-3" aria-hidden="true">
            <span style="width: <?= $placesTotal > 0 ? (int)round($placesDone * 100 / $placesTotal) : 0 ?>%"></span>
          </div>
          <?php if ($placesDone === $placesTotal && !in_array($status, ['Closed', 'Resolved'], true)): ?>
            <div class="alert alert-success py-2"><?= t('tickets_places_all_done') ?></div>
          <?php endif; ?>
          <?php foreach (['lab' => 'tickets_place_lab', 'classroom' => 'tickets_place_classroom', 'warehouse' => 'places_type_warehouse', 'office' => 'places_type_office'] as $groupType => $groupKey): ?>
            <?php $groupPlaces = array_values(array_filter($ticketPlaces, fn($p) => ($p->place_type ?? '') === $groupType)); ?>
            <?php if ($groupPlaces === []) continue; ?>
            <div class="td-muted small fw-bold mb-2 mt-2">
              <i class="bi <?= $groupType === 'lab' ? 'bi-easel2' : ($groupType === 'office' ? 'bi-briefcase' : ($groupType === 'warehouse' ? 'bi-box-seam' : 'bi-door-open')) ?>"></i>
              <?= t($groupKey) ?> <span class="badge bg-secondary"><?= count($groupPlaces) ?></span>
            </div>
            <div class="d-flex flex-column gap-2">
              <?php foreach ($groupPlaces as $place): ?>
                <?php $isDone = ($place->status ?? '') === 'done'; ?>
                <div class="ticket-place-row">
                  <a class="text-decoration-none fw-bold" href="<?= h(url($groupType === 'lab' ? 'labs/show' : (in_array($groupType, ['warehouse', 'office'], true) ? 'places/show' : 'classrooms/show'), ['id' => (int)$place->place_id])) ?>">
                    <i class="bi <?= $groupType === 'lab' ? 'bi-easel2' : ($groupType === 'office' ? 'bi-briefcase' : ($groupType === 'warehouse' ? 'bi-box-seam' : 'bi-door-open')) ?>"></i> <?= h($place->label ?? ('#' . (int)$place->place_id)) ?>
                  </a>
                  <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badgex <?= $isDone ? 'ok' : 'warn' ?>">
                      <i class="bi <?= $isDone ? 'bi-check2-circle' : 'bi-hourglass-split' ?>"></i>
                      <?= $isDone ? t('tickets_place_done') : t('tickets_place_pending') ?>
                    </span>
                    <?php if ($canTogglePlaces): ?>
                      <form method="post" action="<?= h($togglePlaceUrl) ?>" class="no-print">
                        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                        <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                        <input type="hidden" name="place_type" value="<?= h($place->place_type ?? $groupType) ?>">
                        <input type="hidden" name="place_id" value="<?= (int)$place->place_id ?>">
                        <?php if (!empty($place->junction_id)): ?>
                          <input type="hidden" name="junction_id" value="<?= (int)$place->junction_id ?>">
                        <?php endif; ?>
                        <input type="hidden" name="status" value="<?= $isDone ? 'pending' : 'done' ?>">
                        <button type="submit" class="btn btn-sm <?= $isDone ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                          <i class="bi <?= $isDone ? 'bi-arrow-counterclockwise' : 'bi-check2' ?>"></i>
                          <?= $isDone ? t('tickets_place_mark_pending') : t('tickets_place_mark_done') ?>
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- سجل المحادثة: تحديثات ظاهرة للمبلّغ وتعليقات داخلية للطاقم -->
      <div class="cardx mb-3" id="ticket-conversation">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-chat-dots text-primary"></i>
            <span><?= t('tickets_conversation_title') ?></span>
          </div>
          <span class="badgex muted"><?= t('tickets_stream_count', ['updates' => count($updates), 'files' => count($attachments)]) ?></span>
        </div>

        <div class="cardx-body">
          <?php if ($stream === []): ?>
            <div class="text-center td-muted py-3">
              <i class="bi bi-chat-square-text fs-3 d-block mb-1 opacity-50"></i>
              <?= t('tickets_conversation_empty') ?>
            </div>
          <?php else: ?>
            <div class="ticket-chat">
              <?php foreach ($stream as $entry): ?>
                <?php if ($entry['type'] === 'update'): ?>
                  <?php
                    $u = $entry['item'];
                    $who = trim((string)($u->user_name ?? '')) !== '' ? (string)$u->user_name : '—';
                    $cm  = trim((string)($u->comment ?? ''));
                    $dt  = $u->created_at ?? null;
                    $isInternalMsg = !empty($u->is_internal);
                    $isMine = $meId > 0 && (int)($u->user_id ?? 0) === $meId;
                    $oldKey = ticketStatusKey((string)($u->old_status ?? ''));
                    $newKey = ticketStatusKey((string)($u->new_status ?? ($u->status ?? '')));
                    $systemLines = [];
                    $oldA = (int)($u->old_assignee_id ?? 0);
                    $newA = (int)($u->new_assignee_id ?? 0);
                    if ($oldA !== $newA && $newA > 0) {
                      $newName = trim((string)($u->new_assignee_name ?? ''));
                      if ($newName === '') $newName = $userNameById[$newA] ?? ('#' . $newA);
                      $systemLines[] = ['bi-person-check', t($oldA > 0 ? 'tickets_journey_reassigned' : 'tickets_journey_assigned', ['name' => $newName])];
                    } elseif ($oldA !== $newA) {
                      $oldName = trim((string)($u->old_assignee_name ?? ''));
                      if ($oldName === '') $oldName = $userNameById[$oldA] ?? ('#' . $oldA);
                      $systemLines[] = ['bi-person-slash', t('tickets_journey_unassigned', ['name' => $oldName])];
                    }
                    $oldPrioUi = class_exists('Ticket')
                      ? Ticket::normalizePriority($u->old_priority ?? '') : null;
                    $newPrioUi = class_exists('Ticket')
                      ? Ticket::normalizePriority($u->new_priority ?? '') : null;
                    if ($newPrioUi !== null && $newPrioUi !== $oldPrioUi) {
                      [, $oldPrioLbl] = ticketPriorityUi((string)$oldPrioUi);
                      [, $newPrioLbl] = ticketPriorityUi((string)$newPrioUi);
                      $systemLines[] = ['bi-flag-fill', t('tickets_priority_changed_note', [
                        'old' => $oldPrioLbl, 'new' => $newPrioLbl])];
                    }
                    if ($newKey !== '' && $newKey !== $oldKey) {
                      if ($newKey === 'Escalated') {
                        $systemLines[] = ['bi-arrow-up-right-circle', t('tickets_system_escalated')];
                      } else {
                        [, $toLbl] = ticketStatusUi($newKey);
                        $systemLines[] = ['bi-activity', t('tickets_system_status', ['status' => $toLbl])];
                      }
                    }
                  ?>
                  <?php foreach ($systemLines as [$sysIcon, $sysText]): ?>
                    <div class="ticket-chat-system">
                      <span><i class="bi <?= h($sysIcon) ?>"></i> <?= h($who) ?> · <?= h($sysText) ?>
                        <span class="ticket-chat-system-time" dir="ltr"><?= h(fmt_dt($dt)) ?></span></span>
                    </div>
                  <?php endforeach; ?>
                  <?php $linkedAttachments = $attachmentsByUpdate[(int)($u->id ?? 0)] ?? []; ?>
                  <?php if ($cm !== '' || $linkedAttachments !== []): ?>
                    <div class="ticket-chat-row<?= $isMine ? ' is-mine' : '' ?>">
                      <?= ticketChatAvatar($who, $u->user_avatar ?? null) ?>
                      <div class="ticket-chat-bubble<?= $isInternalMsg ? ' is-internal' : '' ?>">
                        <div class="ticket-chat-head">
                          <span class="ticket-chat-name"><?= h($who) ?></span>
                          <?php if ($isInternalMsg): ?>
                            <span class="badgex warn"><i class="bi bi-lock-fill"></i> <?= t('tickets_internal_badge') ?></span>
                          <?php endif; ?>
                          <span class="ticket-chat-time" dir="ltr"><?= h(fmt_dt($dt)) ?></span>
                        </div>
                        <?php if ($cm !== ''): ?>
                          <div class="ticket-chat-text"><?= h($cm) ?></div>
                        <?php endif; ?>
                        <?php foreach ($linkedAttachments as $a): ?>
                          <?php
                            $attPath = (string)($a->file_path ?? '');
                            $attId = (int)($a->id ?? 0);
                            $attName = (string)($a->original_name ?? basename($attPath));
                            $attExt = strtolower(pathinfo($attPath !== '' ? $attPath : $attName, PATHINFO_EXTENSION));
                            $attIsImg = in_array($attExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
                            // المرفقات خاصة: عبر المتحكم بعد التحقق من الوصول والداخلية
                            $attUrl = $attId > 0
                              ? url('tickets/attachment', ['id' => $attId])
                              : ($prefix !== '' ? $prefix . '/' . ltrim($attPath, '/') : $attPath);
                          ?>
                          <div class="ticket-chat-attachment">
                            <?php if ($attIsImg): ?>
                              <a href="<?= h($attUrl) ?>" target="_blank" rel="noopener" class="ticket-chat-photo">
                                <img src="<?= h($attUrl) ?>" alt="<?= h($attName) ?>" loading="lazy">
                              </a>
                            <?php endif; ?>
                            <div class="d-flex align-items-center gap-2 flex-wrap mt-1">
                              <span class="fw-bold" title="<?= h($attName) ?>" style="overflow-wrap:anywhere;">
                                <i class="bi bi-paperclip"></i> <?= h($attName) ?>
                              </span>
                              <?php if ($isInternalMsg || !empty($a->is_internal)): ?>
                                <span class="badgex warn"><i class="bi bi-lock-fill"></i> <?= t('tickets_internal_badge') ?></span>
                              <?php endif; ?>
                              <a class="btn btn-light border btn-soft btn-sm text-nowrap" href="<?= h($attUrl) ?>" target="_blank" rel="noopener">
                                <i class="bi bi-box-arrow-up-left"></i> <?= t('tickets_open_file') ?>
                              </a>
                            </div>
                          </div>
                        <?php endforeach; ?>
                      </div>
                    </div>
                  <?php endif; ?>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- خانة الكتابة -->
          <form class="ticket-composer no-print" method="post" action="<?= h($commentUrl) ?>" enctype="multipart/form-data">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
            <?php if ($canInternal): ?>
              <div class="ticket-composer-visibility" role="radiogroup" aria-label="<?= h(t('tickets_visibility_label')) ?>">
                <label>
                  <input type="radio" name="visibility" value="visible" checked>
                  <span><i class="bi bi-eye"></i> <?= t('tickets_comment_visible') ?></span>
                </label>
                <label>
                  <input type="radio" name="visibility" value="internal">
                  <span><i class="bi bi-lock-fill"></i> <?= t('tickets_comment_internal') ?></span>
                </label>
              </div>
              <div class="ticket-composer-hint" id="ticketComposerHint"
                   data-visible="<?= h(t('tickets_comment_visible_hint')) ?>"
                   data-internal="<?= h(t('tickets_comment_internal_hint')) ?>"><?= t('tickets_comment_visible_hint') ?></div>
            <?php else: ?>
              <input type="hidden" name="visibility" value="visible">
              <div class="ticket-composer-hint"><i class="bi bi-eye"></i> <?= t('tickets_comment_visible_hint') ?></div>
            <?php endif; ?>
            <textarea class="form-control input-soft" name="comment" rows="3" maxlength="5000"
                      placeholder="<?= h(t('tickets_composer_placeholder')) ?>"></textarea>
            <div class="d-flex align-items-center gap-2 flex-wrap mt-2">
              <label class="btn btn-light border btn-soft btn-sm mb-0">
                <i class="bi bi-paperclip ms-1"></i> <?= t('tickets_composer_files') ?>
                <input type="file" name="files[]" multiple class="d-none" id="ticketComposerPhoto"
                       accept="image/jpeg,image/png,image/webp,.pdf,.doc,.docx,.xls,.xlsx,.zip,.txt">
              </label>
              <span class="td-muted small fw-semibold" id="ticketComposerPhotoName"></span>
              <button class="btn btn-primary btn-soft ms-auto" type="submit">
                <i class="bi bi-send ms-1"></i> <?= t('tickets_composer_send') ?>
              </button>
            </div>
            <div class="help mt-1"><?= h(t('tickets_composer_files_help', [
              'count' => (int)($uploadLimits['max_photos'] ?? 10),
              'limit' => (string)($uploadLimits['max_file_label'] ?? '5 MB'),
            ])) ?></div>
          </form>
        </div>
      </div>

      <!-- سجل إجراءات البلاغ: أحداث مسماة بمنفذ ووقت -->
      <div class="cardx mb-3" id="ticket-timeline" data-focus-secondary>
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-list-ul text-primary"></i>
            <span><?= t('tickets_timeline_title') ?></span>
          </div>
          <span class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badgex muted">
              <i class="bi bi-chat-left-text"></i>
              <?= t('tickets_activity_comments', ['count' => (int)($activity['comments_count'] ?? 0)]) ?>
            </span>
            <span class="badgex muted">
              <i class="bi bi-paperclip"></i>
              <?= t('tickets_activity_attachments', ['count' => (int)($activity['attachments_count'] ?? 0)]) ?>
            </span>
          </span>
        </div>
        <div class="cardx-body">
          <ol class="ticket-activity">
            <?php foreach ($activityEntries as $entry): ?>
              <li class="ticket-activity-item<?= !empty($entry['internal']) ? ' is-internal' : '' ?>">
                <span class="ticket-activity-dot" aria-hidden="true">
                  <i class="bi <?= h($entry['icon'] ?? 'bi-activity') ?>"></i>
                </span>
                <div class="ticket-activity-body">
                  <div class="ticket-activity-text">
                    <?= h($entry['text'] ?? '') ?>
                    <?php if (!empty($entry['internal'])): ?>
                      <span class="badgex warn"><i class="bi bi-lock-fill"></i> <?= t('tickets_internal_badge') ?></span>
                    <?php endif; ?>
                  </div>
                  <?php if (!empty($entry['date'])): ?>
                    <div class="ticket-activity-date" dir="ltr"><?= h(fmt_dt($entry['date'])) ?></div>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        </div>
      </div>

      <!-- المرفقات: قسم مستقل يجمع المرئية للمستخدم -->
      <div class="cardx mb-3" id="ticket-attachments">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-paperclip text-primary"></i>
            <span><?= t('tickets_attachments') ?></span>
          </div>
          <span class="badgex muted"><?= t('tickets_files_count', ['count' => count($visibleAttachments)]) ?></span>
        </div>
        <div class="cardx-body">
          <?php if ($visibleAttachments === []): ?>
            <div class="text-center td-muted py-2">
              <i class="bi bi-paperclip fs-3 d-block mb-1 opacity-50"></i>
              <?= t('tickets_attachments_empty') ?>
            </div>
          <?php else: ?>
            <div class="ticket-attachments-list">
              <?php foreach ($visibleAttachments as $a): ?>
                <?php
                  $attPath = (string)($a->file_path ?? '');
                  $attId = (int)($a->id ?? 0);
                  $attName = (string)($a->original_name ?? basename($attPath));
                  $attExt = strtolower(pathinfo($attPath !== '' ? $attPath : $attName, PATHINFO_EXTENSION));
                  $attIsImg = in_array($attExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
                  $attUrl = $attId > 0
                    ? url('tickets/attachment', ['id' => $attId])
                    : ($prefix !== '' ? $prefix . '/' . ltrim($attPath, '/') : $attPath);
                  // داخلية مرفق التعليق تتبع تعليقه: النموذج حجبها
                  // عن غير الطاقم، والشارة هنا من عموده أو تعليقه
                  $linkedUpdateInternal = false;
                  foreach ($updates as $linkedRow) {
                    if ((int)($linkedRow->id ?? 0) === (int)($a->update_id ?? 0)) {
                      $linkedUpdateInternal = !empty($linkedRow->is_internal);
                      break;
                    }
                  }
                  $attInternal = !empty($a->is_internal) || $linkedUpdateInternal;
                  $attUploader = trim((string)($a->uploaded_by_name ?? ''));
                ?>
                <div class="ticket-attachment-item<?= $attInternal ? ' is-internal' : '' ?>">
                  <?php if ($attIsImg): ?>
                    <a href="<?= h($attUrl) ?>" target="_blank" rel="noopener" class="ticket-attachment-thumb">
                      <img src="<?= h($attUrl) ?>" alt="<?= h($attName) ?>" loading="lazy">
                    </a>
                  <?php else: ?>
                    <span class="ticket-attachment-thumb" aria-hidden="true"><i class="bi bi-file-earmark"></i></span>
                  <?php endif; ?>
                  <div class="ticket-attachment-main">
                    <div class="ticket-attachment-name" title="<?= h($attName) ?>">
                      <i class="bi bi-paperclip"></i> <?= h($attName) ?>
                      <?php if ($attInternal): ?>
                        <span class="badgex warn"><i class="bi bi-lock-fill"></i> <?= t('tickets_internal_badge') ?></span>
                      <?php endif; ?>
                    </div>
                    <div class="td-muted small fw-semibold">
                      <?php if ($attUploader !== ''): ?><?= h(t('tickets_uploaded_by', ['name' => $attUploader])) ?> · <?php endif; ?>
                      <span dir="ltr"><?= h(fmt_dt($a->created_at ?? null)) ?></span>
                      <?php if ($attInternal): ?> · <?= t('tickets_attachment_internal_note') ?><?php endif; ?>
                    </div>
                  </div>
                  <a class="btn btn-light border btn-soft btn-sm text-nowrap" href="<?= h($attUrl) ?>" target="_blank" rel="noopener">
                    <i class="bi bi-box-arrow-up-left"></i> <?= t('tickets_open_file') ?>
                  </a>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- بلاغات مرتبطة: نفس مكان/جهاز/مبلّغ أو موضوع مشابه -->
      <div class="cardx mb-3" id="ticket-related" data-focus-secondary>
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-diagram-2 text-primary"></i>
            <span><?= t('tickets_related_title') ?></span>
          </div>
          <span class="badgex muted"><?= count($relatedTickets) ?></span>
        </div>
        <div class="cardx-body">
          <?php if ($relatedTickets === []): ?>
            <div class="text-center td-muted py-2">
              <i class="bi bi-diagram-2 fs-3 d-block mb-1 opacity-50"></i>
              <?= t('tickets_related_empty') ?>
            </div>
          <?php else: ?>
            <div class="ticket-related-list">
              <?php foreach ($relatedTickets as $related): ?>
                <?php
                  [$relStCls, $relStLbl, $relStIcon] = ticketStatusUi((string)($related['status'] ?? ''));
                  $reasonLabels = [
                    'place' => t('tickets_related_reason_place'),
                    'asset' => t('tickets_related_reason_asset'),
                    'reporter' => t('tickets_related_reason_reporter'),
                    'subject' => t('tickets_related_reason_subject'),
                  ];
                ?>
                <a class="ticket-related-item" href="<?= h(url('tickets/show', ['id' => (int)$related['id']])) ?>">
                  <span class="ticket-related-main">
                    <span class="ticket-related-subject"><?= h(renamedTicketSubject((string)($related['subject'] ?? '—'))) ?></span>
                    <span class="ticket-related-meta">
                      <span dir="ltr"><i class="bi bi-hash"></i><?= h($related['ticket_no'] ?? '') ?></span>
                      <span dir="ltr"><i class="bi bi-clock-history"></i> <?= h(fmt_dt($related['created_at'] ?? null)) ?></span>
                      <?php if (!empty($related['place_labels'])): ?>
                        <span><i class="bi bi-geo-alt"></i> <?= h(implode('، ', (array)$related['place_labels'])) ?></span>
                      <?php endif; ?>
                      <?php if (trim((string)($related['asset_tag'] ?? '')) !== ''): ?>
                        <span dir="ltr"><i class="bi bi-pc-display"></i> <?= h($related['asset_tag']) ?></span>
                      <?php endif; ?>
                    </span>
                    <span class="ticket-related-reasons">
                      <?php foreach ((array)($related['reasons'] ?? []) as $reason): ?>
                        <?php if (isset($reasonLabels[$reason])): ?>
                          <span class="badgex info"><?= h($reasonLabels[$reason]) ?></span>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </span>
                  </span>
                  <span class="badgex <?= h($relStCls) ?> ticket-related-status">
                    <i class="bi <?= h($relStIcon) ?>"></i> <?= h($relStLbl) ?>
                  </span>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>


      <!-- تقييم رضا المستفيد: مرة واحدة لكل دورة إغلاق، والسجل محفوظ -->
      <?php if ($ratingLatest || !empty($ratingState['can_rate'])): ?>
      <div class="cardx mb-3 ticket-rating-card" id="ticket-rating">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-star-fill text-warning"></i>
            <span><?= t('surveys_ticket_title') ?></span>
          </div>
          <?php if ($ratingLatest && $ratingLatest->rating !== null): ?>
            <span class="badgex <?= (int)$ratingLatest->rating >= 4 ? 'ok' : ((int)$ratingLatest->rating === 3 ? 'warn' : 'danger') ?>" dir="ltr">
              <?= (int)$ratingLatest->rating ?> / 5 ★
            </span>
          <?php elseif ($ratingPending): ?>
            <span class="badgex warn"><?= t('surveys_awaiting_reply') ?></span>
          <?php elseif ($ratingLatest): ?>
            <span class="badgex muted"><?= t('surveys_cycle_superseded') ?></span>
          <?php endif; ?>
        </div>
        <div class="cardx-body">
          <?php if (!empty($ratingState['can_rate'])): ?>
            <p class="td-muted small mb-3"><?= t('surveys_ticket_prompt') ?></p>
            <form method="post" action="<?= h(url('surveys/submit_ticket')) ?>" class="ticket-rating-form">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
              <div class="ticket-rating-stars" dir="ltr" role="radiogroup" aria-label="<?= h(t('surveys_rate_question')) ?>">
                <?php for ($star = 1; $star <= 5; $star++): ?>
                  <label>
                    <input type="radio" name="rating" value="<?= $star ?>" required>
                    <span aria-hidden="true"><i class="bi bi-star-fill"></i></span>
                    <span class="visually-hidden"><?= h(t('surveys_stars', ['count' => $star])) ?></span>
                  </label>
                <?php endfor; ?>
              </div>
              <label class="form-label small fw-bold mt-3" for="ticketRatingComment"><?= t('surveys_rate_notes_label') ?></label>
              <textarea class="form-control input-soft" id="ticketRatingComment" name="comment" rows="2" maxlength="2000"
                        placeholder="<?= h(t('surveys_rate_notes_placeholder')) ?>"></textarea>
              <button class="btn btn-primary btn-soft mt-3" type="submit">
                <i class="bi bi-send-check ms-1"></i><?= t('surveys_rate_submit') ?>
              </button>
            </form>
          <?php elseif ($ratingLatest && $ratingLatest->rating !== null): ?>
            <div class="ticket-rating-result">
              <span class="ticket-rating-stars is-readonly" dir="ltr" aria-label="<?= h(t('surveys_rate_of_5', ['rating' => (int)$ratingLatest->rating])) ?>">
                <?php for ($star = 1; $star <= 5; $star++): ?>
                  <span class="<?= $star <= (int)$ratingLatest->rating ? 'is-active' : '' ?>"><i class="bi bi-star-fill"></i></span>
                <?php endfor; ?>
              </span>
              <span class="td-muted small" dir="ltr"><?= h(fmt_dt($ratingLatest->submitted_at ?? null)) ?></span>
            </div>
            <?php if (trim((string)($ratingLatest->comment ?? '')) !== ''): ?>
              <p class="mb-0 mt-2"><?= h($ratingLatest->comment) ?></p>
            <?php endif; ?>
          <?php elseif ($ratingPending): ?>
            <p class="td-muted small mb-0"><?= t('surveys_ticket_waiting') ?></p>
          <?php else: ?>
            <p class="td-muted small mb-0"><?= t('surveys_cycle_superseded') ?></p>
          <?php endif; ?>

          <?php if (count($ratingHistory) > 1): ?>
            <details class="ticket-rating-history mt-3">
              <summary><?= t('surveys_history_title', ['count' => count($ratingHistory)]) ?></summary>
              <ul class="list-unstyled mb-0 mt-2">
                <?php foreach ($ratingHistory as $historyRow): ?>
                  <li class="d-flex flex-wrap align-items-center gap-2 py-1">
                    <span class="fw-bold"><?= t('surveys_cycle', ['count' => (int)($historyRow->cycle_no ?? 1)]) ?></span>
                    <?php if ($historyRow->rating !== null): ?>
                      <span dir="ltr"><?= (int)$historyRow->rating ?> / 5 ★</span>
                      <span class="td-muted small" dir="ltr"><?= h(fmt_dt($historyRow->submitted_at ?? null)) ?></span>
                    <?php else: ?>
                      <span class="td-muted small"><?= t(($historyRow->status ?? '') === 'superseded' ? 'surveys_cycle_superseded' : 'surveys_awaiting_reply') ?></span>
                    <?php endif; ?>
                    <?php if (trim((string)($historyRow->comment ?? '')) !== ''): ?>
                      <span class="w-100 small"><?= h($historyRow->comment) ?></span>
                    <?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            </details>
          <?php endif; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- رحلة البلاغ -->
      <div class="cardx mb-3" data-focus-secondary>
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-signpost-split text-primary"></i>
          <span><?= t('tickets_journey_title') ?></span>
        </div>
        <div class="cardx-body">
          <ol class="ticket-journey">
            <?php foreach ($journey as $event): ?>
              <li class="ticket-journey-item is-<?= h($event['state']) ?>">
                <span class="ticket-journey-dot" aria-hidden="true"><i class="bi <?= h($event['icon']) ?>"></i></span>
                <div class="ticket-journey-body">
                  <div class="ticket-journey-title"><?= h($event['title']) ?></div>
                  <?php if ($event['detail'] !== ''): ?>
                    <div class="ticket-journey-detail"><?= h($event['detail']) ?></div>
                  <?php endif; ?>
                  <?php if (!empty($event['date'])): ?>
                    <div class="ticket-journey-date" dir="ltr"><?= h(fmt_dt($event['date'])) ?></div>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        </div>
      </div>

    </div>

    <!-- الشريط الجانبي: الأطراف والإجراءات (ثابت سطح مكتب، منهار جوال) -->
    <aside class="ticket-aside no-print" id="ticketActionsAside">

      <!-- بطاقة الأطراف -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-people text-primary"></i>
          <span><?= t('tickets_people_title') ?></span>
        </div>
        <div class="cardx-body">
          <div class="kv">
            <div class="k"><?= t('tickets_col_requester') ?></div>
            <div class="v"><?= h($requester) ?></div>
          </div>
          <?php if ($forName !== '—' && $forName !== '' && $forName !== $requester): ?>
          <div class="kv">
            <div class="k"><?= t('tickets_col_requested_for') ?></div>
            <div class="v"><?= h($forName) ?></div>
          </div>
          <?php endif; ?>
          <?php if ($isStaff): ?>
            <?php if ($reporterPhoneDisplay !== ''): ?>
            <div class="kv">
              <div class="k"><?= t('tickets_reporter_phone') ?></div>
              <div class="v" dir="ltr"><?= h($reporterPhoneDisplay) ?></div>
            </div>
            <?php endif; ?>
            <?php if ($reporterEmailDisplay !== ''): ?>
            <div class="kv">
              <div class="k"><?= t('tickets_reporter_email') ?></div>
              <div class="v" dir="ltr" style="overflow-wrap:anywhere;"><?= h($reporterEmailDisplay) ?></div>
            </div>
            <?php endif; ?>
            <?php if ($contactDisplay !== '—'
                && $contactDisplay !== $reporterPhoneDisplay
                && $contactDisplay !== $reporterEmailDisplay): ?>
            <div class="kv">
              <div class="k"><?= t('tickets_contact_label') ?></div>
              <div class="v" dir="ltr" style="overflow-wrap:anywhere;"><?= h($contactDisplay) ?></div>
            </div>
            <?php endif; ?>
          <?php endif; ?>
          <div class="kv">
            <div class="k"><?= t('tickets_col_assignee') ?></div>
            <div class="v"><?= h($assignee) ?></div>
          </div>
          <?php if ($isStaff && $assigneePhoneDisplay !== ''): ?>
          <div class="kv">
            <div class="k"><?= t('tickets_assignee_phone') ?></div>
            <div class="v" dir="ltr"><?= h($assigneePhoneDisplay) ?></div>
          </div>
          <?php endif; ?>
          <?php if (!$isStaff): ?>
            <div class="td-muted small fw-semibold mt-2"><?= t('tickets_reporter_contact_staff_only') ?></div>
          <?php endif; ?>
        </div>
      </div>

      <div class="cardx ticket-actions-card">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-ui-checks text-primary"></i>
          <span><?= t('tickets_actions_title') ?></span>
        </div>

        <div class="cardx-body">

          <!-- ملخص الحالة -->
          <div class="ticket-actions-section d-flex flex-column gap-3">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="td-muted small fw-bold"><?= t('tickets_current_status') ?></span>
              <span class="d-flex gap-1 flex-wrap justify-content-end">
                <span class="badgex <?= h($dispCls) ?>">
                  <i class="bi <?= h($dispIcon) ?>"></i> <?= h($dispLbl) ?>
                </span>
                <?php if ($escalatedBadge): ?>
                  <span class="badgex danger"><i class="bi bi-arrow-up-right-circle"></i> <?= t('tickets_escalated_badge') ?></span>
                <?php endif; ?>
              </span>
            </div>
            <div class="d-flex align-items-center justify-content-between">
              <span class="td-muted small fw-bold"><?= t('tickets_col_priority') ?></span>
              <span class="badgex <?= h($prCls) ?>">
                <i class="bi <?= h($prIcon) ?>"></i> <?= h($prLbl) ?>
              </span>
            </div>
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="td-muted small fw-bold"><?= t('tickets_col_team') ?></span>
              <span class="fw-bold text-end"><?= h(ticketTeamLabel($team)) ?></span>
            </div>
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="td-muted small fw-bold"><?= t('tickets_col_assignee') ?></span>
              <span class="fw-bold text-end"><?= h($assignee) ?></span>
            </div>
            <?php if ($displayStatusKey === 'pending_closure'): ?>
              <div class="help"><?= t('tickets_status_derived_note') ?></div>
            <?php elseif ($displayStatusKey === 'closure_rejected'): ?>
              <div class="help"><?= t('tickets_status_rejected_note') ?></div>
            <?php endif; ?>
            <a class="btn btn-light border btn-soft w-100" target="_blank" rel="noopener"
               href="<?= h(url('tickets/print', ['id' => $ticketId])) ?>">
              <i class="bi bi-printer ms-1"></i> <?= t('tickets_print_paper') ?>
            </a>
          </div>

          <!-- تواصل واتساب -->
          <?php if ($reporterWaUrl !== '' || ($waStaff && ($assigneeWaUrl !== '' || $assigneeId <= 0 || ($assigneeWa === '' && $assigneeId !== $meId)))): ?>
          <div class="ticket-actions-section">
            <div class="ticket-actions-heading">
              <i class="bi bi-whatsapp text-success"></i>
              <span><?= t('tickets_whatsapp_title') ?></span>
            </div>
            <div class="d-flex flex-column gap-2">
              <?php if ($assigneeWaUrl !== ''): ?>
                <a class="btn btn-success btn-soft w-100" href="<?= h($assigneeWaUrl) ?>" target="_blank" rel="noopener">
                  <i class="bi bi-whatsapp ms-1"></i> <?= t('tickets_whatsapp_assignee') ?>
                </a>
              <?php elseif ($waStaff && $assigneeId <= 0): ?>
                <div class="td-muted small fw-semibold"><?= t('tickets_whatsapp_hint_no_assignee') ?></div>
              <?php elseif ($waStaff && $assigneeWa === '' && $assigneeId !== $meId): ?>
                <div class="td-muted small fw-semibold"><?= t('tickets_whatsapp_hint_no_phone') ?></div>
              <?php endif; ?>

              <?php if ($reporterWaUrl !== ''): ?>
                <a class="btn btn-outline-success btn-soft w-100" href="<?= h($reporterWaUrl) ?>" target="_blank" rel="noopener">
                  <i class="bi bi-whatsapp ms-1"></i> <?= t('tickets_whatsapp_reporter') ?>
                </a>
              <?php endif; ?>
            </div>
          </div>
          <?php endif; ?>

          <?php if ($closurePending): ?>
          <div class="ticket-actions-section ticket-closure-approval" id="ticket-closure-approval">
            <div class="ticket-actions-heading">
              <i class="bi bi-patch-check text-warning"></i>
              <span><?= t('tickets_closure_title') ?></span>
            </div>
            <div class="small td-muted mb-2">
              <?= t('tickets_closure_pending_detail', [
                'requester' => (string)($ticket->closure_requested_by_name ?? '—'),
                'manager' => (string)($ticket->closure_manager_name ?? '—'),
                'status' => $closureTargetLabel,
              ]) ?>
            </div>
            <?php if (!empty($ticket->closure_solution) && !empty($canInternal)): ?>
              <div class="border rounded p-2 mb-3 bg-light">
                <div class="fw-bold small mb-1"><i class="bi bi-tools ms-1"></i><?= t('tickets_closure_solution_label') ?></div>
                <div class="small" style="white-space:pre-wrap"><?= h((string)$ticket->closure_solution) ?></div>
              </div>
            <?php endif; ?>
            <?php if (!empty($ticket->closure_requested_at)): ?>
              <div class="small td-muted mb-3" dir="ltr"><?= h(fmt_dt($ticket->closure_requested_at)) ?></div>
            <?php endif; ?>
            <?php if ($canDecideClosure): ?>
              <form method="post" action="<?= h(url('tickets/closure_decision')) ?>" class="mb-2">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                <input type="hidden" name="decision" value="approve">
                <label class="form-label fw-bold small" for="closureApproveReason"><?= t('tickets_closure_reason_optional') ?></label>
                <textarea class="form-control input-soft mb-2" id="closureApproveReason" name="reason" rows="2" maxlength="1000"></textarea>
                <button class="btn btn-success btn-soft w-100" type="submit">
                  <i class="bi bi-check2-circle ms-1"></i> <?= t('tickets_closure_approve') ?>
                </button>
              </form>
              <form method="post" action="<?= h(url('tickets/closure_decision')) ?>">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
                <input type="hidden" name="decision" value="reject">
                <label class="form-label fw-bold small" for="closureRejectReason"><?= t('tickets_closure_reason_required') ?></label>
                <textarea class="form-control input-soft mb-2" id="closureRejectReason" name="reason" rows="2" maxlength="1000" required></textarea>
                <button class="btn btn-outline-danger btn-soft w-100" type="submit">
                  <i class="bi bi-x-circle ms-1"></i> <?= t('tickets_closure_reject') ?>
                </button>
              </form>
            <?php endif; ?>
          </div>
          <?php endif; ?>


          <?php if ($canUpdateStatus && $displayStatusKey !== 'pending_closure'): ?>
          <!-- تغيير الحالة -->
          <div class="ticket-actions-section">
            <div class="ticket-actions-heading">
              <i class="bi bi-pencil-square text-primary"></i>
              <span><?= t('tickets_change_status') ?></span>
            </div>
            <form method="post" action="<?= h($updateUrl) ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
              <div class="mb-2">
                <label class="form-label fw-bold small" for="ticketStatusSelect"><?= t('tickets_change_status') ?></label>
                <select class="form-select select-soft" name="status" id="ticketStatusSelect" required>
                  <?php if ($status === 'Escalated'): ?>
                    <option value="Escalated" selected><?= h($dispLbl) ?> — <?= t('tickets_escalated_badge') ?></option>
                  <?php endif; ?>
                  <?php foreach ($statusOptions as $val => $lbl): ?>
                    <option value="<?= h($val) ?>" <?= $status === $val ? 'selected' : '' ?>>
                      <?= h($lbl) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-2" id="ticket-closure-solution">
                <label class="form-label fw-bold small" for="ticketClosureSolution"><?= t('tickets_closure_solution_label') ?></label>
                <?php $solutionTemplates = is_array($data['solution_templates'] ?? null) ? $data['solution_templates'] : []; ?>
                <?php if ($solutionTemplates !== []): ?>
                <select class="form-select select-soft mb-2" id="solutionTemplatePicker"
                        aria-label="<?= t('solution_templates_picker') ?>">
                  <option value=""><?= t('solution_templates_picker') ?></option>
                  <?php foreach ($solutionTemplates as $solutionTemplate): ?>
                  <option value="<?= (int)$solutionTemplate->id ?>"
                          data-body="<?= h((string)$solutionTemplate->body) ?>"><?= h((string)$solutionTemplate->name) ?></option>
                  <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <textarea class="form-control input-soft" id="ticketClosureSolution" name="closure_solution" rows="3"
                          placeholder="<?= t('tickets_closure_solution_placeholder') ?>"><?= $canInternal ? h((string)($ticket->closure_solution ?? '')) : '' ?></textarea>
                <div class="help"><?= t(!empty($data['is_closure_manager']) ? 'tickets_closure_solution_hint_manager' : 'tickets_closure_solution_hint_technician') ?></div>
                <?php if ($solutionTemplates !== []): ?>
                <script>
                (function () {
                  var picker = document.getElementById('solutionTemplatePicker');
                  var field = document.getElementById('ticketClosureSolution');
                  if (!picker || !field) return;
                  picker.addEventListener('change', function () {
                    var option = picker.options[picker.selectedIndex];
                    var body = option ? (option.getAttribute('data-body') || '') : '';
                    if (!body) return;
                    if (field.value.trim() !== '' && field.value.trim() !== body.trim()
                        && !window.confirm(<?= json_encode(t('solution_templates_replace_confirm'), JSON_UNESCAPED_UNICODE) ?>)) {
                      picker.value = '';
                      return;
                    }
                    field.value = body;
                    field.focus();
                  });
                })();
                </script>
                <?php endif; ?>

              </div>
              <div class="mb-2">
                <label class="form-label fw-bold small" for="ticketStatusComment"><?= t('tickets_comment_optional') ?></label>
                <textarea class="form-control input-soft" id="ticketStatusComment" name="comment" rows="3"
                          placeholder="<?= t('tickets_comment_placeholder') ?>"></textarea>
              </div>
              <?php if ($canInternal): ?>
              <div class="mb-3">
                <label class="form-label fw-bold small" for="ticketStatusVisibility"><?= t('tickets_visibility_label') ?></label>
                <select class="form-select select-soft" id="ticketStatusVisibility" name="visibility">
                  <option value="visible"><?= t('tickets_comment_visible') ?></option>
                  <option value="internal"><?= t('tickets_comment_internal') ?></option>
                </select>
              </div>
              <?php endif; ?>
              <button class="btn btn-primary btn-soft w-100" type="submit">
                <i class="bi bi-check2-circle ms-1"></i> <?= t('tickets_save_status') ?>
              </button>
            </form>
          </div>
          <?php endif; ?>

          <?php if ($canAssignTicket): ?>
          <!-- تغيير المسؤول -->
          <div class="ticket-actions-section">
            <div class="ticket-actions-heading">
              <i class="bi bi-person-gear text-primary"></i>
              <span><?= t('tickets_change_assignee') ?></span>
            </div>
            <form method="post" action="<?= h($updateUrl) ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
              <input type="hidden" name="status" value="<?= h($status !== '' ? $status : 'Open') ?>">
              <div class="mb-2">
                <label class="form-label fw-bold small" for="ticketAssigneeSelect"><?= t('tickets_assign_to_optional') ?></label>
                <select class="form-select select-soft" name="assigned_to" id="ticketAssigneeSelect">
                  <option value="" <?= empty($ticket->assigned_to) ? 'selected' : '' ?>><?= t('tickets_unassigned_opt') ?></option>
                  <?php $assignReports = array_values(array_filter($users, fn($u) => !empty($u->is_direct_report))); ?>
                  <?php $assignOthers = array_values(array_filter($users, fn($u) => empty($u->is_direct_report))); ?>
                  <?php if ($assignReports !== []): ?>
                  <optgroup label="<?= h(t('tickets_assign_my_team')) ?>">
                    <?php foreach ($assignReports as $u): ?>
                      <?php $uid = (int)($u->id ?? 0); $nm = (string)($u->name ?? ('ID ' . $uid)); ?>
                      <option value="<?= $uid ?>" <?= (int)($ticket->assigned_to ?? 0) === $uid ? 'selected' : '' ?>><?= h($nm) ?> — <?= h(t('tickets_assign_open_load', ['count' => (int)($u->open_load ?? 0)])) ?></option>
                    <?php endforeach; ?>
                  </optgroup>
                  <optgroup label="<?= h(t('tickets_assign_others')) ?>">
                  <?php endif; ?>
                  <?php foreach ($assignOthers as $u): ?>
                    <?php
                      $uid = (int)($u->id ?? 0);
                      $nm  = (string)($u->name ?? ('ID ' . $uid));
                      $sel = ((int)($ticket->assigned_to ?? 0) === $uid) ? 'selected' : '';
                    ?>
                    <option value="<?= $uid ?>" <?= $sel ?>><?= h($nm) ?></option>
                  <?php endforeach; ?>
                  <?php if ($assignReports !== []): ?></optgroup><?php endif; ?>
                </select>
              </div>
              <button class="btn btn-light border btn-soft w-100" type="submit">
                <i class="bi bi-person-check ms-1"></i> <?= t('tickets_save_assignee') ?>
              </button>
            </form>
          </div>
          <?php endif; ?>

          <?php if ($canChangePriority): ?>
          <!-- تغيير الأولوية -->
          <div class="ticket-actions-section">
            <div class="ticket-actions-heading">
              <i class="bi bi-flag-fill text-primary"></i>
              <span><?= t('tickets_change_priority') ?></span>
            </div>
            <form method="post" action="<?= h($updateUrl) ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
              <input type="hidden" name="status" value="<?= h($status !== '' ? $status : 'Open') ?>">
              <div class="mb-2">
                <label class="form-label fw-bold small" for="ticketPrioritySelect"><?= t('tickets_col_priority') ?></label>
                <select class="form-select select-soft" name="priority" id="ticketPrioritySelect" required>
                  <?php foreach ($priorityOptions as $val => $lbl): ?>
                    <option value="<?= h($val) ?>" <?= $priorityCanonical === $val ? 'selected' : '' ?>><?= h($lbl) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <button class="btn btn-light border btn-soft w-100" type="submit">
                <i class="bi bi-flag ms-1"></i> <?= t('tickets_save_priority') ?>
              </button>
            </form>
          </div>
          <?php endif; ?>

          <?php if ($canTransferDepartment): ?>
          <!-- تحويل القسم -->
          <div class="ticket-actions-section">
            <div class="ticket-actions-heading">
              <i class="bi bi-arrow-up-right-circle text-warning"></i>
              <span><?= t('tickets_escalate_title') ?></span>
            </div>
            <div class="help mb-2"><?= h(t('tickets_department_current', ['department' => ticketTeamLabel($team)])) ?></div>
            <form method="post" action="<?= h($escUrl) ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
              <div class="mb-2">
                <label class="form-label fw-bold small" for="ticketDepartmentSelect"><?= t('tickets_escalate_to_team') ?></label>
                <select class="form-select select-soft" name="team" id="ticketDepartmentSelect" required>
                  <option value=""><?= t('tickets_choose_team') ?></option>
                  <?php foreach ((function_exists('ticketDepartmentOptions') ? ticketDepartmentOptions() : []) as $deptCode => $deptLabel): ?>
                    <?php $isCurrentDept = mb_strtolower($team) === mb_strtolower((string)$deptCode)
                      || (function_exists('mapTicketDepartmentCode')
                        && mapTicketDepartmentCode($team) === (string)$deptCode); ?>
                    <option value="<?= h($deptCode) ?>" <?= $isCurrentDept && $escalatedBadge ? 'disabled' : '' ?>><?= h($deptLabel) ?><?= $isCurrentDept ? ' — ' . h(t('tickets_department_current_short')) : '' ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label fw-bold small" for="ticketEscalateReason"><?= t('tickets_escalate_reason') ?></label>
                <textarea class="form-control input-soft" id="ticketEscalateReason" name="comment" rows="3"
                          placeholder="<?= t('tickets_escalate_placeholder') ?>"></textarea>
              </div>
              <button class="btn btn-light border btn-soft w-100" type="submit">
                <i class="bi bi-arrow-up-right-circle ms-1"></i> <?= t('tickets_escalate_submit') ?>
              </button>
            </form>
          </div>
          <?php endif; ?>

          <!-- رفع مرفقات -->
          <div class="ticket-actions-section">
            <div class="ticket-actions-heading">
              <i class="bi bi-upload text-primary"></i>
              <span><?= t('tickets_upload_attachments') ?></span>
            </div>
            <form method="post" action="<?= h($uploadUrl) ?>" enctype="multipart/form-data">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">
              <div class="mb-2">
                <label class="form-label fw-bold small" for="ticketUploadFiles"><?= t('tickets_choose_files') ?></label>
                <input class="form-control input-soft" id="ticketUploadFiles" type="file" name="files[]" multiple required
                       accept="image/jpeg,image/png,image/webp,.pdf,.doc,.docx,.xls,.xlsx,.zip,.txt">
              </div>
              <?php if ($canInternal): ?>
              <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" id="ticketUploadInternal"
                       name="visibility" value="internal">
                <label class="form-check-label fw-bold small" for="ticketUploadInternal">
                  <i class="bi bi-lock-fill"></i> <?= t('tickets_upload_internal') ?>
                </label>
                <div class="help"><?= t('tickets_upload_internal_hint') ?></div>
              </div>
              <?php endif; ?>
              <div class="help mb-3">
                <?= t('tickets_upload_allowed') ?> — <?= h(t('tickets_composer_files_help', [
                  'count' => (int)($uploadLimits['max_photos'] ?? 10),
                  'limit' => (string)($uploadLimits['max_file_label'] ?? '5 MB'),
                ])) ?>
              </div>
              <button class="btn btn-light border btn-soft w-100" type="submit">
                <i class="bi bi-cloud-arrow-up ms-1"></i> <?= t('tickets_upload_submit') ?>
              </button>
            </form>
          </div>

        </div>
      </div>
    </aside>

  </div>

</div>

<script>
(function () {
  var hint = document.getElementById('ticketComposerHint');
  if (hint) {
    document.querySelectorAll('.ticket-composer input[name="visibility"]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        hint.textContent = radio.value === 'internal' ? hint.dataset.internal : hint.dataset.visible;
        hint.classList.toggle('is-internal', radio.value === 'internal');
      });
    });
  }
  var photo = document.getElementById('ticketComposerPhoto');
  var photoName = document.getElementById('ticketComposerPhotoName');
  if (photo && photoName) {
    photo.addEventListener('change', function () {
      var names = [];
      if (photo.files) {
        for (var i = 0; i < photo.files.length; i++) names.push(photo.files[i].name);
      }
      photoName.textContent = names.join('، ');
    });
  }
  // نموذج تعديل العنوان/الوصف يفتح من زر الرأس
  var editToggle = document.getElementById('ticketEditToggle');
  var editPanel = document.getElementById('ticketEditPanel');
  var editCancel = document.getElementById('ticketEditCancel');
  function setEditOpen(open) {
    if (!editPanel || !editToggle) return;
    editPanel.hidden = !open;
    editToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (open) {
      var subject = document.getElementById('ticketEditSubject');
      if (subject) subject.focus();
    }
  }
  if (editToggle && editPanel) {
    editToggle.addEventListener('click', function () { setEditOpen(editPanel.hidden); });
  }
  if (editCancel) {
    editCancel.addEventListener('click', function () { setEditOpen(false); });
  }
  // الشريط الجانبي بالجوال: زر طي/فتح قرب الرأس
  var actionsToggle = document.getElementById('ticketActionsToggle');
  var actionsAside = document.getElementById('ticketActionsAside');
  if (actionsToggle && actionsAside) {
    actionsToggle.addEventListener('click', function () {
      var open = actionsAside.classList.toggle('is-open');
      actionsToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      var label = actionsToggle.querySelector('span');
      if (label) {
        label.textContent = open
          ? actionsToggle.dataset.closeLabel
          : actionsToggle.dataset.openLabel;
      }
    });
  }
})();
</script>

<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}
