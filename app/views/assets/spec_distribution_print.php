<?php
// app/views/assets/spec_distribution_print.php — طباعة رسمية لخريطة توزيع نوع/أنواع الأجهزة
if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
    require_once APPROOT . '/models/DeviceSpec.php';
}
$specs    = is_array($data['specs'] ?? null) ? $data['specs'] : [];
$bySpec   = is_array($data['by_spec'] ?? null) ? $data['by_spec'] : [];
$overview = is_array($data['overview'] ?? null) ? $data['overview'] : [];
$singleId = (int)($data['single_id'] ?? 0);
$alertText = is_callable($data['alert_text'] ?? null) ? $data['alert_text'] : fn($a) => '';
$currentUserName = $_SESSION['user_name'] ?? t('reports_system_user');
$reportRef = 'UJ-DST-' . ($singleId > 0 ? $singleId . '-' : '') . date('Ymd');
$lang = function_exists('currentLang') ? currentLang() : 'ar';
$dir  = function_exists('langDir') ? langDir() : 'rtl';
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$title = $singleId > 0 ? t('dist_print_title') : t('dist_print_all_title');
$backHref = $singleId > 0
    ? url('assets/spec_distribution', ['id' => '']) . $singleId
    : url('assets/index', ['view' => 'catalog']);
$cols = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];
?>
<!doctype html>
<html lang="<?= $h($lang) ?>" dir="<?= $h($dir) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h($title) ?> — <?= $h($reportRef) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
  @page {
    size: A4 portrait;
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
  .sheet { max-width: 210mm; margin: 0 auto; padding: 8mm 6mm; }
  .toolbar { display: flex; gap: 8px; justify-content: space-between; max-width: 210mm; margin: 12px auto 0; padding: 0 6mm; }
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
  h2 { font-size: 12pt; font-weight: 800; margin: 16px 0 6px; page-break-after: avoid; }
  .stats { display: flex; gap: 10px; margin-bottom: 14px; }
  .stat { flex: 1; border: 1px solid #666; border-radius: 8px; text-align: center; padding: 7px 4px; }
  .stat .label { font-size: 9.5pt; }
  .stat .value { font-size: 15pt; font-weight: 800; line-height: 1.3; }
  .alerts { border: 1px solid #999; border-radius: 8px; padding: 7px 12px; margin-bottom: 12px; font-size: 9.5pt; }
  .specs-line { font-size: 9.5pt; margin-bottom: 8px; }
  table { width: 100%; border-collapse: collapse; font-size: 9pt; margin-bottom: 10px; }
  thead { display: table-header-group; }
  tr { page-break-inside: avoid; }
  th, td { border: 1px solid #666; padding: 4px 5px; text-align: start; vertical-align: top; }
  th { background: #eee; font-weight: 800; }
  .empty { text-align: center; padding: 18px; }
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
  <a href="<?= $h($backHref) ?>">&#8592; <?= $h(t('dist_back_catalog')) ?></a>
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

  <h1><?= $h($title) ?></h1>
  <?php if ((int)($overview['duplicate_deduct'] ?? 0) > 0): ?>
    <div class="alerts"><?= $h(t('specs_duplicate_note', [
      'total' => (int)($overview['total'] ?? 0),
      'count' => (int)$overview['duplicate_deduct'],
    ])) ?></div>
  <?php endif; ?>

  <div class="stats">
    <div class="stat"><div class="label"><?= $h(t('dist_types_count')) ?></div><div class="value"><?= (int)($overview['types'] ?? count($specs)) ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('dist_total_devices')) ?></div><div class="value"><?= (int)($overview['total'] ?? 0) ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('dist_in_labs')) ?></div><div class="value"><?= (int)($overview['labs'] ?? 0) ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('dist_in_classrooms')) ?></div><div class="value"><?= (int)($overview['classrooms'] ?? 0) ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('dist_in_places')) ?></div><div class="value"><?= (int)($overview['places'] ?? 0) ?></div></div>
    <div class="stat"><div class="label"><?= $h(t('dist_in_assets')) ?></div><div class="value"><?= (int)($overview['assets'] ?? 0) ?></div></div>
  </div>

  <?php if ($singleId <= 0 && !empty($overview['campuses'])): ?>
  <h2><?= $h(t('dist_campus_compare')) ?></h2>
  <table>
    <thead><tr>
      <th><?= $h(t('specs_filter_campus_label')) ?></th>
      <th><?= $h(t('dist_in_labs')) ?></th>
      <th><?= $h(t('dist_in_classrooms')) ?></th>
      <th><?= $h(t('dist_in_places')) ?></th>
      <th><?= $h(t('dist_in_assets')) ?></th>
      <th><?= $h(t('dist_total_devices')) ?></th>
      <th><?= $h(t('dist_share')) ?></th>
    </tr></thead>
    <tbody>
      <?php foreach ($overview['campuses'] as $c): ?>
      <tr>
        <td><strong><?= $h(($c['name'] ?? '') !== '' ? $c['name'] : t('dist_no_campus')) ?></strong></td>
        <td><?= (int)$c['labs'] ?></td>
        <td><?= (int)$c['classrooms'] ?></td>
        <td><?= (int)($c['places'] ?? 0) ?></td>
        <td><?= (int)$c['assets'] ?></td>
        <td><strong><?= (int)$c['total'] ?></strong></td>
        <td><?= (int)($c['share'] ?? 0) ?>%</td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <?php foreach ($specs as $sp): ?>
    <?php
      $dist = $bySpec[(int)($sp->id ?? 0)] ?? null;
      if ($dist === null) continue;
      $tierKey = (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierFor'))
          ? DeviceSpec::tierFor($sp)['tier'] : 'unknown';
      $specBits = [];
      foreach ($cols as $col) {
          $v = trim((string)($sp->$col ?? ''));
          if ($v !== '') $specBits[] = t('specs_' . $col) . ': ' . $v;
      }
    ?>
    <h2><?= $h(($sp->name ?? '') !== '' ? $sp->name : '—') ?>
      — <?= $h(t('specs_tier_' . $tierKey)) ?>
      · <?= $h(t('dist_total_devices')) ?> <?= (int)$dist['totals']['total'] ?>
      (<?= $h(t('specs_usage_labs_short')) ?> <?= (int)$dist['totals']['labs'] ?> ·
       <?= $h(t('specs_usage_classrooms_short')) ?> <?= (int)$dist['totals']['classrooms'] ?> ·
       <?= $h(t('specs_usage_places_short')) ?> <?= (int)($dist['totals']['places'] ?? 0) ?> ·
       <?= $h(t('specs_usage_custody_short')) ?> <?= (int)$dist['totals']['assets'] ?>)
      <?php if ((int)($dist['duplicate_deduct'] ?? 0) > 0): ?>
        · <?= $h(t('specs_duplicate_note', [
          'total' => (int)$dist['totals']['total'],
          'count' => (int)$dist['duplicate_deduct'],
        ])) ?>
      <?php endif; ?>
    </h2>
    <?php if ($specBits !== []): ?>
      <div class="specs-line"><?= $h(implode(' • ', $specBits)) ?></div>
    <?php endif; ?>
    <?php if (!empty($dist['alerts'])): ?>
      <div class="alerts"><strong><?= $h(t('dist_type_alerts_title')) ?>:</strong>
        <?= $h(implode('؛ ', array_filter(array_map($alertText, $dist['alerts'])))) ?>
      </div>
    <?php endif; ?>
    <?php if (empty($dist['campuses'])): ?>
      <table><tbody><tr><td class="empty"><?= $h(t('dist_empty_places')) ?></td></tr></tbody></table>
    <?php else: ?>
    <table>
      <thead><tr>
        <th><?= $h(t('specs_filter_campus_label')) ?></th>
        <th><?= $h(t('dist_in_labs')) ?></th>
        <th><?= $h(t('dist_in_classrooms')) ?></th>
        <th><?= $h(t('dist_in_places')) ?></th>
        <th><?= $h(t('dist_in_assets')) ?></th>
        <th><?= $h(t('dist_total_devices')) ?></th>
        <th><?= $h(t('dist_share')) ?></th>
        <th><?= $h(t('dist_detail')) ?></th>
      </tr></thead>
      <tbody>
        <?php foreach ($dist['campuses'] as $c): ?>
          <?php
            $placeBits = [];
            foreach (($c['lab_rows'] ?? []) as $lab) {
                $placeBits[] = t('dist_kind_lab') . ' ' . $lab['name'] . ' (' . (int)$lab['devices'] . ')';
            }
            foreach (($c['room_rows'] ?? []) as $room) {
                $roomType = (string)($room['place_type'] ?? 'classroom');
                $kindLabel = in_array($roomType, ['warehouse', 'office'], true)
                    ? t('places_type_' . $roomType) : t('dist_kind_classroom');
                $placeBits[] = $kindLabel . ' ' . $room['name'] . ' (' . (int)$room['devices'] . ')';
            }
            foreach (($c['asset_rows'] ?? []) as $asset) {
                $placeBits[] = t('dist_kind_asset') . ' '
                    . ($asset['tag'] !== '' ? $asset['tag'] : ('#' . (int)$asset['id']));
            }
          ?>
          <tr>
            <td><strong><?= $h(($c['name'] ?? '') !== '' ? $c['name'] : t('dist_no_campus')) ?></strong></td>
            <td><?= (int)$c['labs'] ?></td>
            <td><?= (int)$c['classrooms'] ?></td>
            <td><?= (int)($c['places'] ?? 0) ?></td>
            <td><?= (int)$c['assets'] ?></td>
            <td><strong><?= (int)$c['total'] ?></strong></td>
            <td><?= (int)($c['share'] ?? 0) ?>%</td>
            <td><?= $h($placeBits !== [] ? implode('؛ ', $placeBits) : t('dist_outside_scope')) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if ((int)($dist['hidden']['total'] ?? 0) > 0): ?>
          <tr>
            <td colspan="8"><?= $h(t('dist_hidden_line', ['count' => (int)$dist['hidden']['total']])) ?></td>
          </tr>
        <?php endif; ?>
      </tbody>
    </table>
    <?php endif; ?>
  <?php endforeach; ?>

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
