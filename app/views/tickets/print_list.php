<?php
// app/views/tickets/print_list.php
// كشف طباعة كل البلاغات المطابقة للفلاتر (مستقل، A4 عرضي).
// طباعة بلاغ واحد الورقية في tickets/print.php وما تتأثر بهذي.
$tickets = is_array($data['tickets'] ?? null) ? $data['tickets'] : [];
$total   = (int)($data['total'] ?? count($tickets));
$shown   = (int)($data['shown'] ?? count($tickets));
$capped  = $total > $shown;

if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}
// مفاتيح tickets_print_list_* تنضاف لملفات اللغة؛ لين تنضاف يظهر العربي
$printListTitle = t('tickets_print_list_title');
if ($printListTitle === 'tickets_print_list_title') {
    $printListTitle = 'كشف البلاغات';
}
$printListCount = t('tickets_print_list_count', ['count' => $total]);
if (strpos($printListCount, 'tickets_print_list_count') === 0) {
    $printListCount = 'عدد البلاغات: ' . $total;
}
// حالة العرض الست (display_status_key من الكنترولر)، والإحالة شارة منفصلة
$statusLabels = [
    'open'             => t('tickets_status_open'),
    'in_progress'      => t('tickets_status_in_progress'),
    'on_hold'          => t('tickets_status_on_hold'),
    'pending_closure'  => t('tickets_status_pending_closure'),
    'closure_rejected' => t('tickets_status_closure_rejected'),
    'closed'           => t('tickets_status_closed'),
];
if (!function_exists('printTicketAgeLabel')) {
    function printTicketAgeLabel($ticket): string
    {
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
$priorityLabels = [
    'Critical' => t('tickets_priority_critical'),
    'High'     => t('tickets_priority_high'),
    'Medium'   => t('tickets_priority_medium'),
    'Low'      => t('tickets_priority_low'),
];
?>
<!doctype html>
<html lang="<?= h(currentLang()) ?>" dir="<?= h(langDir()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($printListTitle) ?></title>
  <style>
    body { font-family: Arial, sans-serif; margin: 18px; color: #111; }
    .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 12px; }
    h2 { margin: 0; font-size: 18px; }
    .no-print button { padding: 8px 12px; cursor: pointer; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #e5e7eb; padding: 6px; font-size: 12px; vertical-align: top; }
    th { background: #f3f4f6; font-weight: 800; }
    .ltr { direction: ltr; unicode-bidi: plaintext; text-align: left; white-space: nowrap; }
    .muted { color: #6b7280; }
    .capped { background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412;
              border-radius: 8px; padding: 8px 12px; margin-bottom: 12px; font-size: 13px; }
    .places { color: #374151; font-size: 11px; margin-top: 2px; }
    @page { size: A4 landscape; margin: 10mm; }
    @media print {
      .no-print { display: none !important; }
      body { margin: 0; }
      table { width: 100%; }
      thead { display: table-header-group; }
      tr { break-inside: avoid; page-break-inside: avoid; }
      th, td { padding: 5px 6px; font-size: 10pt; overflow-wrap: anywhere; }
      .ltr { white-space: normal; }
      th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
  <?= function_exists('reportFontsStyle') ? reportFontsStyle(true) : '' ?>
</head>
<body>

  <?php officialPrintHeader($printListTitle, 'UJ-TKT-' . date('Ymd'), [$printListCount], true); ?>
  <div class="topbar no-print">
    <div>
      <h2><?= h($printListTitle) ?></h2>
      <div class="muted"><?= h($printListCount) ?></div>
    </div>
    <div class="no-print">
      <button type="button" onclick="window.print()"><?= h(t('reports_print_now')) ?></button>
    </div>
  </div>

  <?php if ($capped): ?>
    <?php
      $cappedText = t('tickets_print_list_capped', ['shown' => $shown, 'total' => $total]);
      if (strpos($cappedText, 'tickets_print_list_capped') === 0) {
          $cappedText = 'يُعرض أول ' . $shown . ' بلاغ من أصل ' . $total . ' بلاغًا تجنبًا لإثقال الطباعة. يُرجى تضييق عوامل التصفية لعرض البقية.';
      }
    ?>
    <div class="capped"><?= h($cappedText) ?></div>
  <?php endif; ?>

  <table>
    <thead>
      <tr>
        <th style="width:36px;">#</th>
        <th><?= h(t('tickets_col_number')) ?></th>
        <th><?= h(t('tickets_col_subject')) ?></th>
        <th><?= h(t('tickets_col_place')) ?></th>
        <th><?= h(t('tickets_col_requester')) ?></th>
        <th><?= h(t('tickets_col_assignee')) ?></th>
        <th><?= h(t('tickets_col_team')) ?></th>
        <th><?= h(t('tickets_col_status')) ?></th>
        <th><?= h(t('tickets_col_priority')) ?></th>
        <th><?= h(t('tickets_col_age')) ?></th>
        <th><?= h(t('tickets_col_last_update')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if ($tickets === []): ?>
        <tr><td colspan="11" style="text-align:center;" class="muted"><?= h(t('tickets_empty')) ?></td></tr>
      <?php else: ?>
        <?php $i = 1; foreach ($tickets as $ticket): ?>
          <?php
            $id = (int)($ticket->id ?? 0);
            $ticketNo = (string)($ticket->ticket_number ?? ($ticket->ticket_no ?? ('TCK-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT))));
            $places = [];
            foreach (is_array($ticket->places ?? null) ? $ticket->places : [] as $place) {
                $label = trim((string)($place->label ?? ''));
                if ($label !== '') $places[] = $label;
            }
            if ($places === [] && !empty($ticket->lab_name)) {
                $places[] = trim(trim((string)($ticket->lab_campus ?? '')) . ' - ' . trim((string)$ticket->lab_name), ' -');
            }
            if ($places === [] && !empty($ticket->classroom_name)) {
                $places[] = trim(trim((string)($ticket->classroom_campus ?? '')) . ' - '
                    . trim((string)($ticket->classroom_building ?? '')) . ' - '
                    . trim((string)$ticket->classroom_name), ' -');
            }
            $dept = (string)($ticket->department ?? ($ticket->team ?? ''));
            $deptLabel = function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel($dept) : $dept;
            $statusKey = (string)($ticket->display_status_key ?? 'open');
            $statusLabel = $statusLabels[$statusKey] ?? (string)($ticket->status ?? '—');
            if (!empty($ticket->escalated_badge)) {
                $statusLabel .= ' — ' . t('tickets_escalated_badge');
            }
            if (!empty($ticket->is_repeat_fault)) {
                $statusLabel .= ' — ' . t('repeat_fault_badge');
            }
            $priorityRaw = (string)($ticket->priority ?? '');
            $priority = class_exists('Ticket')
                ? (Ticket::normalizePriority($priorityRaw) ?? $priorityRaw)
                : $priorityRaw;
          ?>
          <tr>
            <td><?= $i++; ?></td>
            <td class="ltr"><?= h($ticketNo) ?></td>
            <td><?= h(trim((string)($ticket->subject ?? '')) !== '' ? renamedTicketSubject((string)$ticket->subject) : '—') ?></td>
            <td><?= h($places !== [] ? implode('، ', $places) : '—') ?></td>
            <td><?= h((string)($ticket->user_name ?? $ticket->requester_name ?? '—')) ?></td>
            <td><?= h((string)($ticket->assigned_to_name ?? t('tickets_unassigned'))) ?></td>
            <td><?= h($deptLabel !== '' ? $deptLabel : '—') ?></td>
            <td><?= h($statusLabel) ?></td>
            <td><?= h($priorityLabels[$priority] ?? ($priority !== '' ? $priority : '—')) ?></td>
            <td><?= h(printTicketAgeLabel($ticket)) ?></td>
            <td class="ltr"><?= h((string)($ticket->updated_at ?? ($ticket->created_at ?? '—'))) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php officialPrintFooter(true); ?>
</body>
</html>
