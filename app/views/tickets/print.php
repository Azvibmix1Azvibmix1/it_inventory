<?php
// طباعة ورقية للتذكرة: ورقة A4 واحدة واضحة بخط كبير تنعطى للموظف باليد.
// صفحة مستقلة بدون قائمة جانبية ولا أزرار ولا أيقونات، أسود على أبيض،
// وتتبع لغة الواجهة الحالية (عربي RTL أو إنجليزي LTR).
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$ticket      = $data['ticket'] ?? null;
$places      = is_array($data['places'] ?? null) ? $data['places'] : [];
$updates     = is_array($data['updates'] ?? null) ? $data['updates'] : [];
$attachments = is_array($data['attachments'] ?? null) ? $data['attachments'] : [];
$reporterName = trim((string)($data['reporter_name'] ?? ''));
// جوال/بريد/تواصل المبلّغ للطاقم بس؛ الكنترولر يحجبها أصلاً
// عن غيرهم، وهذي بوابة عرض ثانية بالورقة نفسها
$canSeeReporterContact = !empty($data['can_see_reporter_contact']);
// وصف الحل لمن يرى الداخلي فقط؛ الكنترولر مسحه عن غيرهم أصلاً
$canSeeSolution = !empty($data['can_see_solution']);
$solution = $canSeeSolution ? trim((string)($data['solution'] ?? '')) : '';
$assigneePhone = $canSeeReporterContact
    ? trim((string)($data['assignee_phone'] ?? '')) : '';
$preparedBy = trim((string)($data['prepared_by'] ?? ''));
$displayStatusKey = (string)($data['display_status_key'] ?? '');
$escalatedBadge = !empty($data['escalated_badge']);

$lang = function_exists('currentLang') ? currentLang() : 'ar';
$dir  = function_exists('langDir') ? langDir() : 'rtl';

$ticketId = (int)($ticket->id ?? 0);
$ticketNo = (string)($ticket->ticket_no ?? ('TCK-' . str_pad((string)$ticketId, 6, '0', STR_PAD_LEFT)));

$statusLabels = [
    'Open'        => t('tickets_status_open'),
    'In Progress' => t('tickets_status_in_progress'),
    'On Hold'     => t('tickets_status_on_hold'),
    'Resolved'    => t('tickets_status_closed'),
    'Closed'      => t('tickets_status_closed'),
    'Escalated'   => t('tickets_status_in_progress'),
];
$displayStatusLabels = [
    'open' => t('tickets_status_open'),
    'in_progress' => t('tickets_status_in_progress'),
    'on_hold' => t('tickets_status_on_hold'),
    'pending_closure' => t('tickets_status_pending_closure'),
    'closure_rejected' => t('tickets_status_closure_rejected'),
    'closed' => t('tickets_status_closed'),
];
$priorityLabels = [
    'Critical' => t('tickets_priority_critical'),
    'High'     => t('tickets_priority_high'),
    'Medium'   => t('tickets_priority_medium'),
    'Low'      => t('tickets_priority_low'),
];
$statusRaw   = trim((string)($ticket->status ?? ''));
$statusLegacyMap = [
    'مفتوح' => 'Open', 'مفتوحة' => 'Open', 'جديدة' => 'Open',
    'قيد المعالجة' => 'In Progress', 'جاري الشغل عليه' => 'In Progress',
    'جاري الشغل عليها' => 'In Progress', 'جاري العمل' => 'In Progress',
    'تم الحل' => 'Resolved', 'انحل' => 'Resolved', 'محلولة' => 'Resolved',
    'مغلق' => 'Closed', 'مغلقة' => 'Closed', 'مقفل' => 'Closed',
    'معلّق' => 'On Hold', 'معلق' => 'On Hold', 'معلقة' => 'On Hold',
    'مصعّد' => 'Escalated', 'مصعد' => 'Escalated',
    'مصعّدة' => 'Escalated', 'مصعدة' => 'Escalated',
      'محال' => 'Escalated', 'محالة' => 'Escalated',
      'محال إلى قسم آخر' => 'Escalated',
];
$statusRaw = $statusLegacyMap[mb_strtolower($statusRaw)] ?? $statusRaw;
$priorityRaw = trim((string)($ticket->priority ?? ''));
$priorityRaw = ['حرجة' => 'Critical', 'عالية جداً' => 'Critical',
    'عالية جدا' => 'Critical', 'عاجلة' => 'Critical',
    'عالية' => 'High', 'متوسطة' => 'Medium',
    'منخفضة' => 'Low'][$priorityRaw] ?? $priorityRaw;
$statusLabel   = $displayStatusLabels[$displayStatusKey]
    ?? ($statusLabels[$statusRaw] ?? ($statusRaw !== '' ? $statusRaw : '—'));
if ($escalatedBadge) {
    $statusLabel .= ' — ' . t('tickets_print_escalated');
}
$priorityLabel = $priorityLabels[$priorityRaw] ?? ($priorityRaw !== '' ? $priorityRaw : '—');
$priorityUrgent = in_array($priorityRaw, ['Critical', 'High'], true);

$team = trim((string)($ticket->team ?? ''));
$departmentLabel = $team === '' ? '—'
    : (function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel($team) : $team);

$fmtDt = function ($v): string {
    if (!$v) return '—';
    $ts = strtotime((string)$v);
    return $ts ? date('Y-m-d H:i', $ts) : (string)$v;
};

// المُبلّغ: الاسم من المستفيدين (بلاغات الباركود) أو صاحب الحساب،
// والجوال/الواتساب والبريد من حقول التذكرة نفسها
$reporterEmail = $canSeeReporterContact ? trim((string)($ticket->reporter_email ?? '')) : '';
$reporterPhone = $canSeeReporterContact ? trim((string)($ticket->reporter_phone ?? '')) : '';
$contactInfo   = $canSeeReporterContact ? trim((string)($ticket->contact_info ?? '')) : '';
if ($reporterName === '') {
    $candidateName = trim((string)($ticket->user_name ?? ''));
    // الاسم ما يكون بريداً/جوالاً لغير الطاقم أبداً
    $reporterName = ($candidateName !== '' && !str_contains($candidateName, '@')
        && preg_match('/^[+0-9][0-9\s\-()]{6,}$/', $candidateName) !== 1)
        ? $candidateName
        : ($canSeeReporterContact && $candidateName !== ''
            ? $candidateName : t('tickets_activity_reporter'));
}
$requestedFor = trim((string)($ticket->requested_for_name ?? ''));
$assignee = trim((string)($ticket->assigned_to_name ?? ''));

$assetLine = trim((string)($ticket->asset_tag ?? ''));
$assetDesc = trim(trim((string)($ticket->brand ?? '')) . ' ' . trim((string)($ticket->model ?? '')));
if ($assetDesc !== '') {
    $assetLine = $assetLine !== '' ? $assetLine . ' — ' . $assetDesc : $assetDesc;
}

// مدة المعالجة حتى الآن أو الإغلاق، مطروحاً زمن التعليق
$durationLabel = '—';
$createdTs = !empty($ticket->created_at) ? strtotime((string)$ticket->created_at) : false;
if ($createdTs !== false) {
    $endTs = time();
    if (in_array($statusRaw, ['Resolved', 'Closed'], true)) {
        $closedTs = !empty($ticket->closed_at)
            ? strtotime((string)$ticket->closed_at) : false;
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
    $formatDuration = static function (int $seconds): string {
        if ($seconds < 60) return t('tickets_duration_under_minute');
        if ($seconds < 3600) {
            return t('tickets_duration_minutes', ['count' => intdiv($seconds, 60)]);
        }
        if ($seconds < 86400) {
            $h = intdiv($seconds, 3600);
            $m = intdiv($seconds % 3600, 60);
            return $m > 0
                ? t('tickets_duration_hours_minutes', ['hours' => $h, 'minutes' => $m])
                : t('tickets_duration_hours', ['count' => $h]);
        }
        $d = intdiv($seconds, 86400);
        $h = intdiv($seconds % 86400, 3600);
        return $h > 0
            ? t('tickets_duration_days_hours', ['days' => $d, 'hours' => $h])
            : t('tickets_duration_days', ['count' => $d]);
    };
    $durationLabel = $formatDuration(max(0, ($endTs - $createdTs) - $holdSeconds));
    if ($holdSeconds > 0) {
        $durationLabel .= ' (' . t('tickets_duration_hold_note', [
            'hold' => $formatDuration($holdSeconds)]) . ')';
    }
}

$placesTotal = count($places);
$placesDone  = count(array_filter($places, fn($p) => ($p->status ?? '') === 'done'));

// آخر التحديثات العامة بس: الداخلية حجبها النموذج أصلاً،
// وسطر حركة بلا نص يظهر بحدثه، والفارغ تماماً يُتخطى
$publicUpdates = array_values(array_filter($updates, static function ($u) {
    if (!empty($u->is_internal)) return false;
    $comment = trim((string)($u->comment ?? ''));
    $old = trim((string)($u->old_status ?? ''));
    $new = trim((string)($u->new_status ?? ($u->status ?? '')));
    $assigneeChanged = (int)($u->old_assignee_id ?? 0)
        !== (int)($u->new_assignee_id ?? 0);
    $priorityChanged = trim((string)($u->old_priority ?? ''))
        !== trim((string)($u->new_priority ?? ''))
        && trim((string)($u->new_priority ?? '')) !== '';
    return $comment !== '' || ($new !== '' && $new !== $old)
        || $assigneeChanged || $priorityChanged;
}));
$latestUpdates = array_slice($publicUpdates, 0, 4);
$olderUpdates  = max(0, count($publicUpdates) - count($latestUpdates));

$attachmentNames = [];
foreach ($attachments as $a) {
    $name = trim((string)($a->original_name ?? basename((string)($a->file_path ?? ''))));
    if ($name !== '') {
        $attachmentNames[] = $name;
    }
}

$ticketUrl = absoluteUrl('tickets/show', ['id' => $ticketId]);
$backUrl = function_exists('url')
    ? url('tickets/show', ['id' => $ticketId])
    : url('tickets/show', ['id' => $ticketId]);

// الشعار المرفوع أولاً، وإلا شعار رِفد الأساسي، وإلا نص رسمي
$logoUrl  = function_exists('brandLogoUrl') ? brandLogoUrl()
    : (function_exists('siteLogoUrl') ? siteLogoUrl() : null);
$siteName = function_exists('siteName') ? trim((string)siteName()) : '';
$orgName  = function_exists('orgName') ? trim((string)orgName()) : '';
$universityName = t('print_template_university');
$universityAlt = t('print_template_university_alt');
$departmentName = t('print_template_department');
$departmentAlt = t('print_template_department_alt');
?>
<!doctype html>
<html lang="<?= h($lang) ?>" dir="<?= h($dir) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h(t('tickets_print_sheet_title')) ?> — <?= h($ticketNo) ?></title>
<style>
  @page {
    size: A4 portrait;
    margin: 12mm 12mm 14mm;
    @bottom-center {
      content: "<?= h($ticketNo) ?> — " counter(page) " / " counter(pages);
      font-family: 'Cairo', Tahoma, Arial, sans-serif;
      font-size: 9pt;
      color: #444;
    }
  }
  * { box-sizing: border-box; }
  html, body { background: #fff; color: #000; margin: 0; padding: 0; }
  body { font-family: 'Cairo', Tahoma, Arial, sans-serif; font-size: 12.5pt; line-height: 1.55; }
  .sheet { max-width: 186mm; margin: 0 auto; padding: 6mm 2mm 10mm; }
  .toolbar { max-width: 186mm; margin: 14px auto 0; padding: 0 2mm; }
  .toolbar .row { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
  .toolbar a, .toolbar button {
    font: inherit; font-size: 12pt; font-weight: 700; cursor: pointer;
    border: 1.5px solid #000; border-radius: 8px; padding: 8px 22px;
    background: #fff; color: #000; text-decoration: none;
  }
  .toolbar button { background: #000; color: #fff; }
  .toolbar .hint { font-size: 11pt; color: #333; margin-top: 8px; }

  .letterhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
    border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 12px; }
  .letterhead .logo img { max-height: 58px; max-width: 150px; object-fit: contain; }
  .letterhead .site { font-size: 17pt; font-weight: 800; line-height: 1.3; }
  .letterhead .org { font-size: 11.5pt; font-weight: 600; }
  .letterhead .org-alt { font-size: 9.5pt; color: #333; text-align: start; }
  .letterhead .ticket-no .qr { width: 72px; height: 72px; margin: 6px auto 0; }
  .letterhead .ticket-no .qr svg { width: 72px; height: 72px; display: block; }
  .letterhead .ticket-no { text-align: center; border: 2px solid #000; border-radius: 8px;
    padding: 6px 18px; white-space: nowrap; }
  .letterhead .ticket-no .label { font-size: 10.5pt; font-weight: 700; }
  .letterhead .ticket-no .no { font-size: 20pt; font-weight: 800; line-height: 1.25; direction: ltr; }

  h1 { font-size: 16pt; font-weight: 800; text-align: center; margin: 2px 0 12px; }
  h2 { font-size: 13pt; font-weight: 800; margin: 14px 0 6px;
    border-bottom: 1.5px solid #000; padding-bottom: 3px; page-break-after: avoid; }
  .section { page-break-inside: avoid; }
  .section-flow { page-break-inside: auto; }

  table.facts { width: 100%; border-collapse: collapse; }
  table.facts th, table.facts td { border: 1px solid #555; padding: 6px 10px; vertical-align: top; }
  table.facts th { width: 22%; text-align: start; font-weight: 800; background: #eee; }
  table.facts td { width: 28%; font-weight: 600; }
  .urgent { border: 2px solid #000; border-radius: 6px; padding: 0 10px; font-weight: 800; }

  .subject { font-size: 15pt; font-weight: 800; line-height: 1.5; margin: 2px 0 6px; }
  .description { border: 1.5px solid #000; border-radius: 8px; padding: 10px 14px;
    font-size: 13pt; line-height: 1.75; white-space: pre-wrap; word-break: break-word; }

  table.places { width: 100%; border-collapse: collapse; }
  table.places thead { display: table-header-group; }
  table.places tr { page-break-inside: avoid; }
  table.places th, table.places td { border: 1px solid #555; padding: 6px 10px; vertical-align: middle; }
  table.places th { background: #eee; font-weight: 800; text-align: start; }
  table.places td.box-cell { width: 34px; text-align: center; }
  .check-box { display: inline-block; width: 20px; height: 20px; border: 2px solid #000;
    border-radius: 4px; font-size: 15pt; font-weight: 800; line-height: 18px; text-align: center; }
  .place-name { font-weight: 800; }
  .progress-line { font-weight: 700; margin-top: 6px; }

  .update { border-bottom: 1px dotted #777; padding: 5px 0; page-break-inside: avoid; }
  .update:last-child { border-bottom: 0; }
  .update .meta { font-weight: 700; }
  .update .comment { white-space: pre-wrap; word-break: break-word; }
  .more { font-weight: 600; margin-top: 4px; }

  .attachments { font-weight: 600; word-break: break-word; }
  .attachments .fname { direction: ltr; unicode-bidi: embed; }

  .hand-lines { margin-top: 4px; }
  .hand-lines div { height: 10mm; border-bottom: 1px dotted #555; }

  .signatures { display: flex; gap: 28px; text-align: center; margin-top: 18px;
    page-break-inside: avoid; }
  .signatures > div { flex: 1; }
  .signatures .role { font-weight: 800; font-size: 13pt; }
  .signatures .who { font-size: 10.5pt; color: #222; margin-bottom: 30px; }
  .signatures .line { border-top: 1.5px dotted #000; margin: 0 8px; }

  .sheet-footer { display: flex; align-items: center; gap: 16px; margin-top: 18px;
    border-top: 1.5px solid #000; padding-top: 10px; page-break-inside: avoid; }
  .sheet-footer .qr { width: 84px; height: 84px; flex: 0 0 auto; }
  .sheet-footer .qr svg { width: 84px; height: 84px; display: block; }
  .sheet-footer .link-label { font-weight: 800; }
  .sheet-footer .link { direction: ltr; text-align: start; font-size: 10.5pt; word-break: break-all; }
  .sheet-footer .printed { font-size: 10.5pt; color: #222; }

  @media print {
    .no-print { display: none !important; }
    .sheet { max-width: none; margin: 0; padding: 0; }
    table.facts th, table.places th {
      background: #eee !important;
      -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
  }

  /* نموذج التقرير الفني: خلايا تسمية زرقاء فاتحة وحدود سوداء وعناوين رمادية */
  table{border-collapse:collapse}
  table th{background:#dcebf7 !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  table th,table td{border:1px solid #000 !important}
  h2,h3{background:#d9d9d9;border:1.5px solid #000;padding:4px 18px;display:inline-block;-webkit-print-color-adjust:exact;print-color-adjust:exact}
</style>
<?= function_exists('reportFontsStyle') ? reportFontsStyle(true) : '' ?>
</head>
<body>

<div class="toolbar no-print">
  <div class="row">
    <button type="button" onclick="window.print()"><?= h(t('tickets_print')) ?></button>
    <a href="<?= h($backUrl) ?>"><?= h(t('tickets_print_back')) ?></a>
  </div>
  <div class="hint"><?= h(t('tickets_print_hint')) ?></div>
  <?= localQrWarningHtml($ticketUrl) ?>
</div>

<div class="sheet">

  <div class="letterhead">
    <div style="display:flex; align-items:center; gap:14px;">
      <?php if ($logoUrl): ?>
        <div class="logo"><img src="<?= h($logoUrl) ?>" alt="<?= h($siteName !== '' ? $siteName : $universityName) ?>"></div>
      <?php endif; ?>
      <div>
        <div class="site"><?= h($universityName) ?></div>
        <div class="org"><?= h($departmentName) ?></div>
        <div class="org-alt" dir="<?= $lang === 'ar' ? 'ltr' : 'rtl' ?>"><?= h($universityAlt) ?> — <?= h($departmentAlt) ?></div>
        <?php if ($siteName !== ''): ?><div class="org"><?= h($siteName) ?></div><?php endif; ?>
      </div>
    </div>
    <div class="ticket-no">
      <div class="label"><?= h(t('tickets_col_number')) ?></div>
      <div class="no"><?= h($ticketNo) ?></div>
      <div class="qr" data-qr-url="<?= h($ticketUrl) ?>"></div>
    </div>
  </div>

  <h1><?= h(t('tickets_print_sheet_title')) ?></h1>

  <div class="section">
    <table class="facts">
      <tr>
        <th><?= h(t('tickets_col_status')) ?></th>
        <td><?= h($statusLabel) ?></td>
        <th><?= h(t('tickets_col_priority')) ?></th>
        <td><?php if ($priorityUrgent): ?><span class="urgent"><?= h($priorityLabel) ?></span><?php else: ?><?= h($priorityLabel) ?><?php endif; ?></td>
      </tr>
      <tr>
        <th><?= h(t('tickets_col_team')) ?></th>
        <td><?= h($departmentLabel) ?></td>
        <th><?= h(t('tickets_created_at')) ?></th>
        <td><span dir="ltr"><?= h($fmtDt($ticket->created_at ?? null)) ?></span></td>
      </tr>
      <tr>
        <th><?= h(t('tickets_col_assignee')) ?></th>
        <td><?= h($assignee !== '' ? $assignee : t('tickets_unassigned')) ?><?php if ($assigneePhone !== ''): ?><br><span dir="ltr"><?= h($assigneePhone) ?></span><?php endif; ?></td>
        <th><?= h(t('tickets_related_asset')) ?></th>
        <td><?= h($assetLine !== '' ? $assetLine : '—') ?></td>
      </tr>
      <tr>
        <th><?= h(t('tickets_print_duration')) ?></th>
        <td><?= h($durationLabel) ?></td>
        <th><?= h(t('tickets_print_closed_at')) ?></th>
        <td><?php if (!empty($ticket->closed_at)): ?><span dir="ltr"><?= h($fmtDt($ticket->closed_at)) ?></span><?php else: ?>—<?php endif; ?></td>
      </tr>
    </table>
  </div>

  <div class="section-flow">
    <h2><?= h(t('tickets_col_subject')) ?></h2>
    <div class="subject"><?= h(trim((string)($ticket->subject ?? '')) !== '' ? renamedTicketSubject((string)$ticket->subject) : '—') ?></div>
    <h2><?= h(t('tickets_description_label')) ?></h2>
    <div class="description"><?= h(trim((string)($ticket->description ?? '')) !== '' ? (string)$ticket->description : '—') ?></div>
    <?php if ($canSeeSolution && $solution !== ''): ?>
      <h2><?= h(t('tickets_print_solution')) ?></h2>
      <div class="description"><?= h($solution) ?></div>
    <?php endif; ?>
  </div>

  <div class="section">
    <h2><?= h(t('tickets_reporter')) ?></h2>
    <table class="facts">
      <tr>
        <th><?= h(t('tickets_reporter')) ?></th>
        <td><?= h($reporterName !== '' ? $reporterName : '—') ?></td>
        <th><?= h(t('tickets_reporter_phone')) ?></th>
        <td><?php if ($canSeeReporterContact && $reporterPhone !== ''): ?><span dir="ltr"><?= h($reporterPhone) ?></span><?php else: ?>—<?php endif; ?></td>
      </tr>
      <?php if ($canSeeReporterContact && ($reporterEmail !== '' || ($contactInfo !== '' && $contactInfo !== $reporterPhone && $contactInfo !== $reporterEmail))): ?>
      <tr>
        <th><?= h(t('tickets_reporter_email')) ?></th>
        <td><?php if ($reporterEmail !== ''): ?><span dir="ltr"><?= h($reporterEmail) ?></span><?php else: ?>—<?php endif; ?></td>
        <th><?= h(t('tickets_contact_label')) ?></th>
        <td><?php if ($contactInfo !== '' && $contactInfo !== $reporterPhone && $contactInfo !== $reporterEmail): ?><span dir="ltr"><?= h($contactInfo) ?></span><?php else: ?>—<?php endif; ?></td>
      </tr>
      <?php endif; ?>
      <?php if ($requestedFor !== '' && $requestedFor !== $reporterName): ?>
      <tr>
        <th><?= h(t('tickets_col_requested_for')) ?></th>
        <td colspan="3"><?= h($requestedFor) ?></td>
      </tr>
      <?php endif; ?>
    </table>
  </div>

  <?php if ($placesTotal > 0): ?>
  <div class="section-flow">
    <h2><?= h(t('tickets_places_title')) ?></h2>
    <table class="places">
      <thead><tr>
        <th></th>
        <th><?= h(t('tickets_print_place_type')) ?></th>
        <th><?= h(t('tickets_print_campus')) ?></th>
        <th><?= h(t('tickets_print_building')) ?></th>
        <th><?= h(t('tickets_print_room')) ?></th>
        <th><?= h(t('tickets_col_status')) ?></th>
      </tr></thead>
      <tbody>
      <?php foreach ($places as $place): ?>
        <?php
          $isDone = ($place->status ?? '') === 'done';
          $placeType = (string)($place->place_type ?? '');
          $placeName = trim((string)($place->name ?? ''));
          if ($placeName === '') {
              $placeName = trim((string)($place->label ?? ('#' . (int)($place->place_id ?? 0))));
          }
        ?>
        <tr>
          <td class="box-cell"><span class="check-box"><?= $isDone ? '&#10003;' : '' ?></span></td>
          <td><?= h($placeType === 'lab' ? t('tickets_place_lab') : (in_array($placeType, ['warehouse', 'office'], true) ? t('places_type_' . $placeType) : t('tickets_place_classroom'))) ?></td>
          <td><?= h(trim((string)($place->campus ?? '')) !== '' ? (string)$place->campus : '—') ?></td>
          <td><?= h(trim((string)($place->building ?? '')) !== '' ? (string)$place->building : '—') ?></td>
          <td class="place-name"><?= h($placeName) ?></td>
          <td><?= h($isDone ? t('tickets_place_done') : t('tickets_place_pending')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    <div class="progress-line"><?= h(t('tickets_places_progress', ['done' => $placesDone, 'total' => $placesTotal])) ?></div>
  </div>
  <?php endif; ?>

  <div class="section-flow">
    <h2><?= h(t('tickets_print_latest_updates')) ?></h2>
    <?php if ($latestUpdates === []): ?>
      <div><?= h(t('tickets_no_updates')) ?></div>
    <?php else: ?>
      <?php foreach ($latestUpdates as $u): ?>
        <?php
          $uStatusRaw = trim((string)($u->new_status ?? ($u->status ?? '')));
          $uStatusRaw = $statusLegacyMap[mb_strtolower($uStatusRaw)] ?? $uStatusRaw;
          $uStatus = $statusLabels[$uStatusRaw] ?? $uStatusRaw;
          if ($uStatusRaw === 'Escalated') {
              $uStatus .= ' — ' . t('tickets_print_escalated');
          }
          $uWho = trim((string)($u->user_name ?? ''));
          $uComment = trim((string)($u->comment ?? ''));
          $uEvents = [];
          $uOldStatus = trim((string)($u->old_status ?? ''));
          if ($uStatusRaw !== '' && $uStatusRaw !== $uOldStatus) {
              $uEvents[] = $uStatus;
          }
          if ((int)($u->old_assignee_id ?? 0) !== (int)($u->new_assignee_id ?? 0)
              && trim((string)($u->new_assignee_name ?? '')) !== '') {
              $uEvents[] = t('tickets_journey_assigned', [
                  'name' => trim((string)$u->new_assignee_name)]);
          }
          $uOldPrio = trim((string)($u->old_priority ?? ''));
          $uNewPrio = trim((string)($u->new_priority ?? ''));
          if ($uNewPrio !== '' && $uNewPrio !== $uOldPrio) {
              $uEvents[] = t('tickets_priority_changed_note', [
                  'old' => $priorityLabels[$uOldPrio] ?? $uOldPrio,
                  'new' => $priorityLabels[$uNewPrio] ?? $uNewPrio]);
          }
        ?>
        <div class="update">
          <span class="meta"><span dir="ltr"><?= h($fmtDt($u->created_at ?? null)) ?></span><?php if ($uWho !== ''): ?> — <?= h($uWho) ?><?php endif; ?><?php foreach ($uEvents as $uEvent): ?> — <?= h($uEvent) ?><?php endforeach; ?></span>
          <?php if ($uComment !== ''): ?><div class="comment"><?= h($uComment) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($olderUpdates > 0): ?>
        <div class="more"><?= h(t('tickets_print_more_updates', ['count' => $olderUpdates])) ?></div>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="section">
    <h2><?= h(t('tickets_attachments')) ?> (<?= h(t('tickets_files_count', ['count' => count($attachmentNames)])) ?>)</h2>
    <?php if ($attachmentNames === []): ?>
      <div><?= h(t('tickets_print_no_attachments_short')) ?></div>
    <?php else: ?>
      <div class="attachments">
        <?php foreach ($attachmentNames as $i => $name): ?><?= $i > 0 ? ' ، ' : '' ?><span class="fname"><?= h($name) ?></span><?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="section">
    <h2><?= h(t('tickets_print_tech_notes')) ?></h2>
    <div class="hand-lines"><div></div><div></div><div></div></div>
  </div>

  <div class="signatures">
    <div>
      <div class="role"><?= h(t('tickets_print_prepared')) ?></div>
      <div class="who"><?= h($preparedBy !== '' ? $preparedBy : t('tickets_print_sign_name')) ?></div>
      <div class="line"></div>
      <div class="who"><?= h(t('tickets_print_sign_date')) ?>: <span dir="ltr"><?= h(date('Y-m-d')) ?></span></div>
    </div>
    <div>
      <div class="role"><?= h(t('tickets_print_technician_signature')) ?></div>
      <div class="who"><?= h($assignee !== '' && $assignee !== t('tickets_assignee_generic') ? $assignee : t('tickets_print_sign_name')) ?></div>
      <div class="line"></div>
      <div class="who"><?= h(t('tickets_print_sign_date')) ?>:</div>
    </div>
    <div>
      <div class="role"><?= h(t('tickets_print_admin_approval')) ?></div>
      <div class="who"><?= h(t('tickets_print_sign_name')) ?></div>
      <div class="line"></div>
      <div class="who"><?= h(t('tickets_print_sign_date')) ?>:</div>
    </div>
  </div>

  <div class="sheet-footer">
    <div class="qr" data-qr-url="<?= h($ticketUrl) ?>"></div>
    <div>
      <div class="link-label"><?= h(t('tickets_print_open_link')) ?></div>
      <div class="link"><?= h($ticketUrl) ?></div>
      <div class="printed"><?= h(t('tickets_print_printed_at', ['date' => date('Y-m-d H:i')])) ?></div>
    </div>
  </div>

</div>

<script src="<?= h(function_exists('assetUrl') ? assetUrl('js/qr-local.js') : 'js/qr-local.js') ?>"></script>
<script>
  document.querySelectorAll('[data-qr-url]').forEach(function (el) {
    if (window.QrLocal) {
      QrLocal.draw(el, el.getAttribute('data-qr-url'), 84);
    }
  });
</script>
</body>
</html>
