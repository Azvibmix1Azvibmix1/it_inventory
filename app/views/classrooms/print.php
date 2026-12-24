<?php
$byCampus = $data['by_campus'] ?? [];
$isPlaces = ($data['mode'] ?? 'classrooms') === 'places';
$base     = (string)($data['route_base'] ?? 'classrooms');
$totals   = $data['totals'] ?? ['rooms' => 0, 'items' => 0, 'working' => 0,
                                'attention' => 0, 'readiness' => 0];
$filters  = $data['filters'] ?? [];
$currentUserName = $_SESSION['user_name'] ?? t('reports_system_user');
$reportRef = ($isPlaces ? 'UJ-WOF-' : 'UJ-CLS-') . date('Ymd');
$lang = function_exists('currentLang') ? currentLang() : 'ar';
$dir  = function_exists('langDir') ? langDir() : 'rtl';
$filterParts = [];
if (!empty($filters['campus'])) {
    $filterParts[] = t('classrooms_campus') . ': ' . $filters['campus'];
}
if (!empty($filters['readiness'])) {
    $filterParts[] = t('classrooms_readiness_' . $filters['readiness']);
}
if (!empty($filters['q'])) {
    $filterParts[] = t('classrooms_search') . ': ' . $filters['q'];
}
$filterLabel = $filterParts ? implode(' · ', $filterParts) : t($isPlaces ? 'places_print_all' : 'classrooms_print_all');
?>
<!doctype html>
<html lang="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= htmlspecialchars($dir, ENT_QUOTES, 'UTF-8') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(t($isPlaces ? 'places_print_title' : 'classrooms_print_title'), ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars($reportRef, ENT_QUOTES, 'UTF-8') ?></title>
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
  h2 { font-size: 12.5pt; font-weight: 800; margin: 18px 0 8px; border-bottom: 1.5px solid #000; padding-bottom: 4px; }
  h3 { font-size: 11pt; font-weight: 800; margin: 12px 0 6px; }
  .stats { display: flex; gap: 10px; margin-bottom: 16px; }
  .stat { flex: 1; border: 1px solid #666; border-radius: 8px; text-align: center; padding: 8px 4px; }
  .stat .label { font-size: 10pt; }
  .stat .value { font-size: 16pt; font-weight: 800; line-height: 1.3; }
  table { width: 100%; border-collapse: collapse; font-size: 10pt; margin-bottom: 8px; }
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
  <a href="<?= url($base . '/index') ?>">&#8592; <?= htmlspecialchars(t($isPlaces ? 'places_back' : 'classrooms_back'), ENT_QUOTES, 'UTF-8') ?></a>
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
      <div><strong><?= htmlspecialchars(t('classrooms_print_scope'), ENT_QUOTES, 'UTF-8') ?></strong> <?= htmlspecialchars($filterLabel, ENT_QUOTES, 'UTF-8') ?></div>
      <div><strong><?= htmlspecialchars(t('reports_prepared_by_label'), ENT_QUOTES, 'UTF-8') ?></strong> <?= htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  </div>

  <h1><?= htmlspecialchars(t($isPlaces ? 'places_print_title' : 'classrooms_print_title'), ENT_QUOTES, 'UTF-8') ?></h1>

  <div class="stats">
    <div class="stat"><div class="label"><?= htmlspecialchars(t($isPlaces ? 'places_kpi_rooms' : 'classrooms_kpi_rooms'), ENT_QUOTES, 'UTF-8') ?></div><div class="value"><?= (int)$totals['rooms'] ?></div></div>
    <div class="stat"><div class="label"><?= htmlspecialchars(t('classrooms_kpi_ready'), ENT_QUOTES, 'UTF-8') ?></div><div class="value" dir="ltr"><?= (int)$totals['readiness'] ?>%</div></div>
    <div class="stat"><div class="label"><?= htmlspecialchars(t('classrooms_items'), ENT_QUOTES, 'UTF-8') ?></div><div class="value"><?= (int)$totals['items'] ?></div></div>
    <div class="stat"><div class="label"><?= htmlspecialchars(t($isPlaces ? 'places_print_attention_rooms' : 'classrooms_print_attention_rooms'), ENT_QUOTES, 'UTF-8') ?></div><div class="value"><?= (int)$totals['attention'] ?></div></div>
  </div>

  <?php if (empty($byCampus)): ?>
    <p class="empty"><?= htmlspecialchars(t($isPlaces ? 'places_empty' : 'classrooms_empty'), ENT_QUOTES, 'UTF-8') ?></p>
  <?php else: ?>
    <?php foreach ($byCampus as $campusName => $block): ?>
      <h2><?= htmlspecialchars((string)$campusName, ENT_QUOTES, 'UTF-8') ?></h2>
      <?php foreach (($block['rooms'] ?? []) as $room): ?>
        <h3>
          <?= htmlspecialchars(trim(($room['building'] !== '' ? $room['building'] . ' - ' : '') . $room['name']), ENT_QUOTES, 'UTF-8') ?>
          <?php if ($isPlaces): ?>· <?= htmlspecialchars(Classroom::placeTypeLabel((string)($room['place_type'] ?? 'classroom')), ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
          <?php if ((int)$room['capacity'] > 0): ?>
            · <?= htmlspecialchars(t($isPlaces ? 'places_capacity_value' : 'classrooms_capacity_value', ['count' => (int)$room['capacity']]), ENT_QUOTES, 'UTF-8') ?>
          <?php endif; ?>
          · <?= htmlspecialchars(t('classrooms_readiness'), ENT_QUOTES, 'UTF-8') ?>
          <span dir="ltr"><?= (int)$room['readiness'] ?>%</span>
        </h3>
        <table>
          <thead><tr>
            <th><?= htmlspecialchars(t('classrooms_item'), ENT_QUOTES, 'UTF-8') ?></th>
            <th style="width:70px"><?= htmlspecialchars(t('classrooms_quantity'), ENT_QUOTES, 'UTF-8') ?></th>
            <th style="width:120px"><?= htmlspecialchars(t('classrooms_status'), ENT_QUOTES, 'UTF-8') ?></th>
            <th><?= htmlspecialchars(t('classrooms_brand_model'), ENT_QUOTES, 'UTF-8') ?></th>
            <th><?= htmlspecialchars(t('classrooms_serial'), ENT_QUOTES, 'UTF-8') ?></th>
            <th><?= htmlspecialchars(t('classrooms_notes'), ENT_QUOTES, 'UTF-8') ?></th>
          </tr></thead>
          <tbody>
            <?php if (empty($room['items'])): ?>
              <tr><td colspan="6" class="empty"><?= htmlspecialchars(t($isPlaces ? 'places_items_empty' : 'classrooms_items_empty'), ENT_QUOTES, 'UTF-8') ?></td></tr>
            <?php else: ?>
              <?php foreach ($room['items'] as $item): ?>
                <tr>
                  <td><strong><?= htmlspecialchars(Classroom::itemTypeLabel((string)$item->item_type), ENT_QUOTES, 'UTF-8') ?></strong></td>
                  <td><?= (int)$item->quantity ?></td>
                  <td><?= htmlspecialchars(Classroom::statusLabel((string)$item->status), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= htmlspecialchars((string)($item->brand_model ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                  <td><bdi dir="ltr"><?= htmlspecialchars((string)($item->serial ?: '-'), ENT_QUOTES, 'UTF-8') ?></bdi></td>
                  <td><?= htmlspecialchars((string)($item->notes ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      <?php endforeach; ?>
    <?php endforeach; ?>
  <?php endif; ?>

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
