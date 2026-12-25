<?php
$filters         = $data['filters'] ?? [];
$summary         = $data['summary'] ?? ['total' => 0, 'open' => 0, 'progress' => 0, 'closed' => 0];
$rows            = $data['rows'] ?? [];
$currentUserName = $_SESSION['user_name'] ?? t('reports_system_user');
$reportRef       = 'UJ-TKT-' . date('Ymd');
$lang            = function_exists('currentLang') ? currentLang() : 'ar';
$dir             = function_exists('langDir') ? langDir() : 'rtl';

$periodLabel = t('reports_period_all');
if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
    $periodLabel = t('reports_period_range', ['from' => $filters['date_from'], 'to' => $filters['date_to']]);
} elseif (!empty($filters['date_from'])) {
    $periodLabel = t('reports_period_from', ['from' => $filters['date_from']]);
} elseif (!empty($filters['date_to'])) {
    $periodLabel = t('reports_period_to', ['to' => $filters['date_to']]);
}

$prioMap = ['عالية جداً' => 'reports_priority_critical', 'عالية جدا' => 'reports_priority_critical', 'very high' => 'reports_priority_critical', 'حرجة' => 'reports_priority_critical', 'عاجلة' => 'reports_priority_urgent', 'عالية' => 'reports_priority_high', 'متوسطة' => 'reports_priority_medium', 'منخفضة' => 'reports_priority_low', 'critical' => 'reports_priority_critical', 'urgent' => 'reports_priority_urgent', 'high' => 'reports_priority_high', 'medium' => 'reports_priority_medium', 'low' => 'reports_priority_low'];
$statMap = ['مفتوحة' => 'reports_status_open', 'جديدة' => 'reports_status_new', 'قيد المعالجة' => 'reports_status_progress', 'جاري الشغل عليها' => 'reports_status_progress', 'تم الحل' => 'reports_status_resolved', 'انحلّت' => 'reports_status_resolved', 'مغلقة' => 'reports_status_closed', 'مقفلة' => 'reports_status_closed', 'open' => 'reports_status_open', 'new' => 'reports_status_new', 'in progress' => 'reports_status_progress', 'in_progress' => 'reports_status_progress', 'resolved' => 'reports_status_resolved', 'closed' => 'reports_status_closed', 'escalated' => 'tickets_status_escalated', 'مصعّدة' => 'tickets_status_escalated', 'مصعّد لقسم ثاني' => 'tickets_status_escalated', 'مصعّد إلى قسم آخر' => 'tickets_status_escalated', 'مصعدة' => 'tickets_status_escalated', 'محال' => 'tickets_status_escalated', 'محالة' => 'tickets_status_escalated', 'محال إلى قسم آخر' => 'tickets_status_escalated'];

// قراءة حقل من صف (مصفوفة أو كائن) مع بدائل للأسماء القديمة
$rowField = function ($row, array $keys, $default = '') {
    foreach ($keys as $key) {
        $value = is_array($row) ? ($row[$key] ?? null)
            : (is_object($row) ? ($row->$key ?? null) : null);
        if ($value !== null && $value !== '') {
            return $value;
        }
    }
    return $default;
};
// اسم الفريق للعرض فقط: القيم المخزّنة ما تتغير
$departmentDisplay = function (string $code, string $label): string {
    $label = trim($label);
    if (($label === '' || $label === trim($code)) && function_exists('ticketDepartmentLabel')) {
        $label = ticketDepartmentLabel($code);
    }
    // الاسم المخصص يبقى؛ التبديل للافتراضي القديم بس
    if (function_exists('renamedTicketDepartmentLabel')) {
        return renamedTicketDepartmentLabel($code, $label, function_exists('currentLang') ? currentLang() : 'ar');
    }
    return $label;
};
?>
<!doctype html>
<html lang="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= htmlspecialchars($dir, ENT_QUOTES, 'UTF-8') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(t('reports_title'), ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars($reportRef, ENT_QUOTES, 'UTF-8') ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
  @page {
    size: A4;
    margin: 14mm 12mm 16mm;
    @bottom-center {
      content: "<?= htmlspecialchars($reportRef, ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars(t('reports_page'), ENT_QUOTES, 'UTF-8') ?> " counter(page) " <?= htmlspecialchars(t('reports_of'), ENT_QUOTES, 'UTF-8') ?> " counter(pages);
      font-family: 'Cairo', Tahoma, Arial, sans-serif;
      font-size: 9pt;
      color: #555;
    }
  }
  * { box-sizing: border-box; }
  html, body { background: #fff; color: #000; margin: 0; padding: 0; }
  body { font-family: 'Cairo', Tahoma, Arial, sans-serif; font-size: 11pt; line-height: 1.6; }
  .sheet { max-width: 210mm; margin: 0 auto; padding: 10mm 6mm; }
  .toolbar { display: flex; gap: 8px; justify-content: space-between; max-width: 210mm; margin: 12px auto 0; padding: 0 6mm; }
  .toolbar a, .toolbar button {
    font: inherit; font-size: 10pt; font-weight: 700; cursor: pointer;
    border: 1px solid #999; border-radius: 8px; padding: 6px 16px;
    background: #fff; color: #000; text-decoration: none;
  }
  .toolbar button { background: #1a5276; border-color: #1a5276; color: #fff; }
  .letterhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
    border-bottom: 3px double #000; padding-bottom: 12px; margin-bottom: 16px; }
  .letterhead .kingdom { font-size: 10pt; font-weight: 600; }
  .letterhead .university { font-size: 17pt; font-weight: 800; line-height: 1.3; }
  .letterhead .department { font-size: 10pt; }
  .letterhead .logo img { max-height: 64px; max-width: 160px; object-fit: contain; }
  .letterhead .meta { font-size: 10pt; white-space: nowrap; }
  .badge { display: inline-block; border: 1.5px solid #000; border-radius: 999px;
    padding: 2px 14px; font-weight: 800; font-size: 10.5pt; margin-bottom: 8px; }
  h1 { font-size: 15pt; font-weight: 800; text-align: center; margin: 4px 0 16px; }
  .stats { display: flex; gap: 10px; margin-bottom: 16px; }
  .stat { flex: 1; border: 1px solid #666; border-radius: 8px; text-align: center; padding: 8px 4px; }
  .stat .label { font-size: 10pt; }
  .stat .value { font-size: 16pt; font-weight: 800; line-height: 1.3; }
  table { width: 100%; border-collapse: collapse; font-size: 9.5pt; }
  thead { display: table-header-group; }
  tr { page-break-inside: avoid; }
  th, td { border: 1px solid #666; padding: 5px 7px; text-align: start; vertical-align: top; }
  th { background: #eee; font-weight: 800; }
  .empty { text-align: center; padding: 18px; }
  .signatures { display: flex; gap: 24px; text-align: center; margin-top: 42px;
    border-top: 1px solid #999; padding-top: 16px; page-break-inside: avoid; }
  .signatures > div { flex: 1; }
  .signatures .role { font-weight: 800; }
  .signatures .who { font-size: 10pt; color: #333; margin-bottom: 34px; }
  .signatures .line { border-top: 1px dotted #000; margin: 0 12px; }
  @media print {
    .no-print { display: none !important; }
    .sheet { max-width: none; margin: 0; padding: 0; }
    th { background: #eee !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }

  /* نموذج التقرير الفني: خلايا تسمية زرقاء فاتحة وحدود سوداء وعناوين رمادية */
  table{border-collapse:collapse}
  table th{background:#dcebf7 !important;-webkit-print-color-adjust:exact;print-color-adjust:exact}
  table th,table td{border:1px solid #000 !important}
  h2,h3{background:#d9d9d9;border:1.5px solid #000;padding:4px 18px;display:inline-block;-webkit-print-color-adjust:exact;print-color-adjust:exact}
</style>
</head>
<body>

<div class="toolbar no-print">
  <a href="<?= url('reports/index') ?>">&#8592; <?= htmlspecialchars(t('reports_back_reports'), ENT_QUOTES, 'UTF-8') ?></a>
  <button type="button" onclick="window.print()"><?= htmlspecialchars(t('reports_print_now'), ENT_QUOTES, 'UTF-8') ?></button>
</div>

<div class="sheet">
  <div class="letterhead">
    <?php $reportLogoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null; ?>
    <?php if ($reportLogoUrl) { ?>
      <div class="logo"><img src="<?= htmlspecialchars($reportLogoUrl, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars(function_exists('siteName') ? siteName() : '', ENT_QUOTES, 'UTF-8') ?>"></div>
    <?php } ?>
    <div>
      <div class="kingdom"><?= htmlspecialchars(t('reports_kingdom'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="university"><?= htmlspecialchars(t('reports_university'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="department"><?= htmlspecialchars(function_exists('orgName') ? orgName() : t('reports_department'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
    <div class="meta">
      <div class="badge"><?= htmlspecialchars(t('reports_official_badge'), ENT_QUOTES, 'UTF-8') ?></div>
      <div><strong><?= htmlspecialchars(t('reports_reference'), ENT_QUOTES, 'UTF-8') ?></strong> <?= htmlspecialchars($reportRef, ENT_QUOTES, 'UTF-8') ?></div>
      <div><strong><?= htmlspecialchars(t('reports_issue_date'), ENT_QUOTES, 'UTF-8') ?></strong> <?= date('Y-m-d H:i') ?></div>
      <div><strong><?= htmlspecialchars(t('reports_period'), ENT_QUOTES, 'UTF-8') ?></strong> <?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?></div>
      <div><strong><?= htmlspecialchars(t('reports_prepared_by_label'), ENT_QUOTES, 'UTF-8') ?></strong> <?= htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  </div>

  <h1><?= htmlspecialchars(t('reports_title'), ENT_QUOTES, 'UTF-8') ?></h1>

  <div class="stats">
    <div class="stat"><div class="label"><?= htmlspecialchars(t('reports_total'), ENT_QUOTES, 'UTF-8') ?></div><div class="value"><?= (int)$summary['total'] ?></div></div>
    <div class="stat"><div class="label"><?= htmlspecialchars(t('reports_open_tickets'), ENT_QUOTES, 'UTF-8') ?></div><div class="value"><?= (int)$summary['open'] ?></div></div>
    <div class="stat"><div class="label"><?= htmlspecialchars(t('reports_status_progress'), ENT_QUOTES, 'UTF-8') ?></div><div class="value"><?= (int)$summary['progress'] ?></div></div>
    <div class="stat"><div class="label"><?= htmlspecialchars(t('reports_resolved_closed'), ENT_QUOTES, 'UTF-8') ?></div><div class="value"><?= (int)$summary['closed'] ?></div></div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width: 72px;"><?= htmlspecialchars(t('reports_ticket_no'), ENT_QUOTES, 'UTF-8') ?></th>
        <th><?= htmlspecialchars(t('reports_subject'), ENT_QUOTES, 'UTF-8') ?></th>
        <th><?= htmlspecialchars(t('reports_location'), ENT_QUOTES, 'UTF-8') ?></th>
        <th><?= htmlspecialchars(t('reports_creator'), ENT_QUOTES, 'UTF-8') ?></th>
        <th><?= htmlspecialchars(t('reports_assignee'), ENT_QUOTES, 'UTF-8') ?></th>
        <th><?= htmlspecialchars(t('reports_department_col'), ENT_QUOTES, 'UTF-8') ?></th>
        <th style="width: 78px;"><?= htmlspecialchars(t('reports_priority'), ENT_QUOTES, 'UTF-8') ?></th>
        <th style="width: 92px;"><?= htmlspecialchars(t('reports_status'), ENT_QUOTES, 'UTF-8') ?></th>
        <th style="width: 92px;"><?= htmlspecialchars(t('reports_ticket_date'), ENT_QUOTES, 'UTF-8') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="9" class="empty"><?= htmlspecialchars(t('reports_empty'), ENT_QUOTES, 'UTF-8') ?></td></tr>
      <?php else: ?>
        <?php foreach ($rows as $r): ?>
          <?php
            $ticketId = (int)$rowField($r, ['ticket_id'], 0);
            $ticketNo = (string)$rowField($r, ['ticket_no', 'id'], $ticketId > 0 ? (string)$ticketId : '');
            $assigneeName = trim((string)$rowField($r, ['assignee'], ''));
            $deptCode = (string)$rowField($r, ['department'], '');
            $deptLabel = (string)$rowField($r, ['department_label'], $deptCode);
            $deptText = $departmentDisplay($deptCode, $deptLabel);
            $priorityRaw = (string)$rowField($r, ['priority_raw', 'priority'], '');
            $statusRaw = (string)$rowField($r, ['status_raw', 'status'], '');
            $prioKey = $prioMap[mb_strtolower(trim($priorityRaw))] ?? null;
            $statKey = $statMap[mb_strtolower(trim($statusRaw))] ?? null;
          ?>
          <tr>
            <td><strong><?= htmlspecialchars($ticketNo, ENT_QUOTES, 'UTF-8') ?></strong></td>
            <td><?= htmlspecialchars((string)$rowField($r, ['subject', 'title'], '—'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)$rowField($r, ['places_text', 'location'], '—'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)$rowField($r, ['creator'], '—'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($assigneeName !== '' ? $assigneeName : t('reports_unassigned'), ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($deptText !== '' ? $deptText : '—', ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($prioKey ? t($prioKey) : $priorityRaw, ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars($statKey ? t($statKey) : $statusRaw, ENT_QUOTES, 'UTF-8') ?></td>
            <td><?= htmlspecialchars((string)$rowField($r, ['date', 'created_at'], '—'), ENT_QUOTES, 'UTF-8') ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="signatures">
    <div>
      <div class="role"><?= htmlspecialchars(t('reports_prepared_by'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="who"><?= htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8') ?></div>
      <div class="line"></div>
    </div>
    <div>
      <div class="role"><?= htmlspecialchars(t('reports_supervisor'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="who"><?= htmlspecialchars(t('reports_support_dept'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="line"></div>
    </div>
    <div>
      <div class="role"><?= htmlspecialchars(t('reports_approval'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="who"><?= htmlspecialchars(t('reports_assets_admin'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="line"></div>
    </div>
  </div>
</div>

</body>
</html>
