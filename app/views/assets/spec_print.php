<?php
if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
    require_once APPROOT . '/models/DeviceSpec.php';
}
$specs   = is_array($data['specs'] ?? null) ? $data['specs'] : [];
$filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
$currentUserName = $_SESSION['user_name'] ?? t('reports_system_user');
$reportRef = 'UJ-SPC-' . date('Ymd');
$lang = function_exists('currentLang') ? currentLang() : 'ar';
$dir  = function_exists('langDir') ? langDir() : 'rtl';
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

$filterLabels = [
    'q' => t('specs_search_placeholder'), 'ram' => t('specs_ram'),
    'os' => t('specs_os'), 'cpu' => t('specs_cpu'), 'gpu' => t('specs_gpu'),
    'campus' => t('specs_filter_campus_label'),
];
$usageLabels = [
    'labs' => t('specs_usage_labs_only'), 'assets' => t('specs_usage_assets_only'),
    'classrooms' => t('specs_usage_classrooms_only'),
    'unused' => t('specs_usage_unused'),
];
$summaryParts = [];
foreach ($filterLabels as $k => $label) {
    if (!empty($filters[$k])) $summaryParts[] = $label . ': ' . $filters[$k];
}
if (!empty($filters['usage']) && isset($usageLabels[$filters['usage']])) {
    $summaryParts[] = t('specs_usage') . ': ' . $usageLabels[$filters['usage']];
}
if (!empty($filters['tier']) && in_array($filters['tier'], ['modern', 'mid', 'old', 'unknown'], true)) {
    $summaryParts[] = t('specs_tier') . ': ' . t('specs_tier_' . $filters['tier']);
}
if (!empty($filters['storage']) && in_array($filters['storage'], ['ssd', 'hdd', 'nvme'], true)) {
    $summaryParts[] = t('specs_storage') . ': '
        . ['ssd' => 'SSD', 'hdd' => 'HDD', 'nvme' => 'NVMe'][$filters['storage']];
}
if (!empty($filters['alert']) && in_array($filters['alert'], ['concentration', 'noloc', 'override', 'unused'], true)) {
    $summaryParts[] = t('dist_alerts') . ': ' . t('dist_alert_chip_' . $filters['alert']);
}
if (!empty($filters['sort']) && in_array($filters['sort'], ['tier', 'usage', 'ram'], true)) {
    $summaryParts[] = t('specs_filter_sort') . ': ' . t('specs_sort_' . $filters['sort']);
}
// رابط الرجوع يحافظ على كل الفلاتر
$backParams = [];
foreach (['cq' => 'q', 'cram' => 'ram', 'cos' => 'os', 'ccpu' => 'cpu',
          'cgpu' => 'gpu', 'cstorage' => 'storage', 'ccampus' => 'campus', 'cusage' => 'usage',
          'ctier' => 'tier', 'csort' => 'sort', 'calert' => 'alert'] as $param => $key) {
    $v = (string)($filters[$key] ?? '');
    if ($v !== '' && !($key === 'sort' && $v === 'name')) $backParams[$param] = $v;
}
$backHref = url('assets/index', array_merge(['view' => 'catalog'], $backParams));
$filterSummary = $summaryParts ? implode(' • ', $summaryParts) : t('specs_filter_none');

$totalAssets = $totalGroups = $totalDevices = $totalClassroomDevices = $totalDuplicates = 0;
foreach ($specs as $sp) {
    $totalAssets  += (int)($sp->assets_count ?? 0);
    $totalGroups  += (int)($sp->groups_count ?? 0);
    $totalDevices += (int)($sp->devices_count ?? 0);
    $totalClassroomDevices += (int)($sp->classroom_devices ?? 0);
    $totalDuplicates += (int)($sp->duplicate_deduct ?? 0);
}
$cols = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];
?>
<!doctype html>
<html lang="<?= $h($lang) ?>" dir="<?= $h($dir) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h(t('specs_print_title')) ?> — <?= $h($reportRef) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
  @page {
    size: A4 landscape;
    margin: 12mm 10mm 14mm;
    @bottom-center {
      content: "<?= $h($reportRef) ?> — <?= $h(t('reports_page')) ?> " counter(page) " <?= $h(t('reports_of')) ?> " counter(pages);
      font-family: 'Cairo', Tahoma, Arial, sans-serif;
      font-size: 9pt; color: #555;
    }
  }
  * { box-sizing: border-box; }
  html, body { background: #fff; color: #000; margin: 0; padding: 0; }
  body { font-family: 'Cairo', Tahoma, Arial, sans-serif; font-size: 10pt; line-height: 1.5; }
  .sheet { max-width: 297mm; margin: 0 auto; padding: 8mm 6mm; }
  .toolbar { display: flex; gap: 8px; justify-content: space-between; max-width: 297mm; margin: 12px auto 0; padding: 0 6mm; }
  .toolbar a, .toolbar button { font: inherit; font-size: 10pt; font-weight: 700; cursor: pointer;
    border: 1px solid #999; border-radius: 8px; padding: 6px 16px; background: #fff; color: #000; text-decoration: none; }
  .toolbar button { background: #1a5276; border-color: #1a5276; color: #fff; }
  .letterhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
    border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 14px; }
  .letterhead .kingdom { font-size: 10pt; font-weight: 600; }
  .letterhead .university { font-size: 16pt; font-weight: 800; line-height: 1.3; }
  .letterhead .department { font-size: 10pt; }
  .letterhead .logo img { max-height: 60px; max-width: 150px; object-fit: contain; }
  .letterhead .meta { font-size: 9.5pt; white-space: nowrap; }
  .badge { display: inline-block; border: 1.5px solid #000; border-radius: 999px;
    padding: 2px 14px; font-weight: 800; font-size: 10pt; margin-bottom: 8px; }
  h1 { font-size: 15pt; font-weight: 800; text-align: center; margin: 4px 0 10px; }
  .filters { border: 1px solid #999; border-radius: 8px; padding: 7px 12px; margin-bottom: 12px; font-size: 9.5pt; }
  .stats { display: flex; gap: 10px; margin-bottom: 14px; }
  .stat { flex: 1; border: 1px solid #666; border-radius: 8px; text-align: center; padding: 7px 4px; }
  .stat .label { font-size: 9.5pt; }
  .stat .value { font-size: 15pt; font-weight: 800; line-height: 1.3; }
  table { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
  thead { display: table-header-group; }
  tr { page-break-inside: avoid; }
  th, td { border: 1px solid #666; padding: 4px 5px; text-align: start; vertical-align: top; }
  th { background: #eee; font-weight: 800; }
  .empty { text-align: center; padding: 18px; }
  .usage-cell { min-width: 132px; }
  .signatures { display: flex; gap: 24px; text-align: center; margin-top: 38px;
    border-top: 1px solid #999; padding-top: 14px; page-break-inside: avoid; }
  .signatures > div { flex: 1; }
  .signatures .role { font-weight: 800; }
  .signatures .who { font-size: 9.5pt; color: #333; margin-bottom: 32px; }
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
  <a href="<?= $h($backHref) ?>">&#8592; <?= $h(t('specs_back_catalog')) ?></a>
  <button type="button" onclick="window.print()"><?= $h(t('reports_print_now')) ?></button>
</div>

<div class="sheet">
  <div class="letterhead">
    <?php $logoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null; ?>
    <?php if ($logoUrl) { ?>
      <div class="logo"><img src="<?= $h($logoUrl) ?>" alt="<?= $h(function_exists('siteName') ? siteName() : '') ?>"></div>
    <?php } ?>
    <div>
      <div class="kingdom"><?= $h(t('reports_kingdom')) ?></div>
      <div class="university"><?= $h(t('reports_university')) ?></div>
      <div class="department"><?= $h(function_exists('orgName') ? orgName() : t('reports_department')) ?></div>
    </div>
    <div class="meta">
      <div class="badge"><?= $h(t('reports_official_badge')) ?></div>
      <div><strong><?= $h(t('reports_reference')) ?></strong> <?= $h($reportRef) ?></div>
      <div><strong><?= $h(t('reports_issue_date')) ?></strong> <?= date('Y-m-d H:i') ?></div>
      <div><strong><?= $h(t('reports_prepared_by_label')) ?></strong> <?= $h($currentUserName) ?></div>
    </div>
  </div>

  <h1><?= $h(t('specs_print_title')) ?></h1>

  <div class="filters"><strong><?= $h(t('specs_filter_summary')) ?>:</strong> <?= $h($filterSummary) ?></div>
  <?php if ($totalDuplicates > 0): ?>
  <div class="filters"><?= $h(t('specs_duplicate_note', [
    'total' => $totalDevices + $totalAssets + $totalClassroomDevices,
    'count' => $totalDuplicates,
  ])) ?></div>
  <?php endif; ?>

  <div class="stats">
    <div class="stat"><div class="label"><?= $h(t('specs_total_cards')) ?></div><div class="value"><?= count($specs) ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('specs_total_assets')) ?></div><div class="value"><?= $totalAssets ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('specs_total_groups')) ?></div><div class="value"><?= $totalGroups ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('specs_total_devices')) ?></div><div class="value"><?= $totalDevices ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('specs_total_classroom_devices')) ?></div><div class="value"><?= $totalClassroomDevices ?></div></div>
  </div>
  <?php if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierSummary')): ?>
  <?php $tierSummary = DeviceSpec::tierSummary($specs); ?>
  <div class="filters"><strong><?= $h(t('specs_tier_distribution')) ?>:</strong>
    <?php $tierParts = []; foreach (['modern', 'mid', 'old', 'unknown'] as $tk) {
        $tierParts[] = t('specs_tier_' . $tk) . ': ' . (int)($tierSummary[$tk]['cards'] ?? 0)
            . ' ' . t('specs_results') . ' · ' . (int)($tierSummary[$tk]['devices'] ?? 0)
            . ' ' . t('specs_usage_devices');
    } echo $h(implode(' • ', $tierParts)); ?>
  </div>
  <?php endif; ?>

  <table>
    <thead>
      <tr>
        <th><?= $h(t('specs_name')) ?></th>
        <th><?= $h(t('specs_tier')) ?></th>
        <?php foreach ($cols as $col): ?><th><?= $h(t('specs_' . $col)) ?></th><?php endforeach; ?>
        <th><?= $h(t('specs_usage')) ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($specs)): ?>
        <tr><td colspan="10" class="empty"><?= $h(t('specs_print_empty')) ?></td></tr>
      <?php else: ?>
        <?php foreach ($specs as $sp): ?>
          <tr>
            <td><strong><?= $h(($sp->name ?? '') !== '' ? $sp->name : '—') ?></strong></td>
            <td><?php
              $tierKey = (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierFor'))
                  ? DeviceSpec::tierFor($sp)['tier'] : 'unknown';
              echo $h(t('specs_tier_' . $tierKey));
            ?></td>
            <?php foreach ($cols as $col): ?>
              <td><?= $h((($sp->$col ?? '') !== '' && ($sp->$col ?? null) !== null) ? $sp->$col : '—') ?></td>
            <?php endforeach; ?>
            <?php
              $usageLabs = max(0, (int)($sp->devices_count ?? 0));
              $usageCustody = max(0, (int)($sp->assets_count ?? 0));
              $usageRooms = max(0, (int)($sp->classroom_devices ?? 0));
              $usageTotal = $usageLabs + $usageCustody + $usageRooms;
            ?>
            <td class="usage-cell"><?php if ($usageTotal === 0): ?><?= $h(t('specs_usage_unused')) ?><?php else: ?><strong><?= $h(t('specs_usage_total')) ?> <?= $usageTotal ?></strong><?php if ((int)($sp->duplicate_deduct ?? 0) > 0): ?><br><?= $h(t('specs_duplicate_note', ['total' => $usageTotal, 'count' => (int)$sp->duplicate_deduct])) ?><?php endif; ?><br><?= $h(t('specs_usage_labs_short')) ?> <?= $usageLabs ?> · <?= $h(t('specs_usage_custody_short')) ?> <?= $usageCustody ?> · <?= $h(t('specs_usage_classrooms_short')) ?> <?= $usageRooms ?><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <div class="signatures">
    <div>
      <div class="role"><?= $h(t('reports_prepared_by')) ?></div>
      <div class="who"><?= $h($currentUserName) ?></div>
      <div class="line"></div>
    </div>
    <div>
      <div class="role"><?= $h(t('reports_supervisor')) ?></div>
      <div class="who"><?= $h(t('reports_support_dept')) ?></div>
      <div class="line"></div>
    </div>
    <div>
      <div class="role"><?= $h(t('reports_approval')) ?></div>
      <div class="who"><?= $h(t('reports_assets_admin')) ?></div>
      <div class="line"></div>
    </div>
  </div>
</div>

</body>
</html>
