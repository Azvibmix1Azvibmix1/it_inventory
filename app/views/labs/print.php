<?php
// app/views/labs/print.php
// كشف طباعة كل المعامل المطابقة للفلاتر، مجمعة بالمقر (مستقل، A4 عرضي).
$byCampus = is_array($data['by_campus'] ?? null) ? $data['by_campus'] : [];
$totals   = is_array($data['totals'] ?? null) ? $data['totals'] : ['labs' => 0, 'devices' => 0, 'monitors' => 0, 'groups' => 0];

if (!function_exists('h')) {
    function h($v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}
// مفاتيح labs_print* تنضاف لملفات اللغة؛ لين تنضاف يظهر العربي
$labsPrintTitle = t('labs_print');
if ($labsPrintTitle === 'labs_print') {
    $labsPrintTitle = 'طباعة كشف المعامل';
}
$labsPrintCount = t('labs_print_count', ['count' => (int)($totals['labs'] ?? 0)]);
if (strpos($labsPrintCount, 'labs_print_count') === 0) {
    $labsPrintCount = 'عدد المعامل: ' . (int)($totals['labs'] ?? 0);
}
?>
<!doctype html>
<html lang="<?= h(currentLang()) ?>" dir="<?= h(langDir()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($labsPrintTitle) ?></title>
  <style>
    body { font-family: Arial, sans-serif; margin: 18px; color: #111; }
    .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; gap: 12px; }
    h2 { margin: 0; font-size: 18px; }
    h3 { margin: 18px 0 8px; font-size: 15px; }
    .no-print button { padding: 8px 12px; cursor: pointer; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #e5e7eb; padding: 6px; font-size: 12px; vertical-align: top; }
    th { background: #f3f4f6; font-weight: 800; }
    .muted { color: #6b7280; }
    .num { text-align: center; }
    @page { size: A4 landscape; margin: 10mm; }
    @media print {
      .no-print { display: none !important; }
      body { margin: 0; }
      thead { display: table-header-group; }
      tr { break-inside: avoid; page-break-inside: avoid; }
      h3 { break-after: avoid; page-break-after: avoid; }
      th, td { padding: 5px 6px; font-size: 10.5pt; overflow-wrap: anywhere; }
      th { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
  <?= function_exists('reportFontsStyle') ? reportFontsStyle(true) : '' ?>
</head>
<body>

  <?php officialPrintHeader($labsPrintTitle, 'UJ-LAB-' . date('Ymd'), [$labsPrintCount], true); ?>
  <div class="topbar no-print">
    <div>
      <h2><?= h(t('labs_title')) ?></h2>
      <div class="muted"><?= h($labsPrintCount) ?> · <?= h(t('labs_kpi_devices')) ?>: <?= (int)($totals['devices'] ?? 0) ?> · <?= h(t('labs_kpi_monitors')) ?>: <?= (int)($totals['monitors'] ?? 0) ?></div>
    </div>
    <div class="no-print">
      <button type="button" onclick="window.print()"><?= h(t('reports_print_now')) ?></button>
    </div>
  </div>

  <?php if ($byCampus === []): ?>
    <p class="muted" style="text-align:center;"><?= h(t('labs_empty')) ?></p>
  <?php else: ?>
    <?php foreach ($byCampus as $campusName => $block): ?>
      <h3><?= h((string)$campusName) ?> <span class="muted">(<?= count($block['labs'] ?? []) ?>)</span></h3>
      <table>
        <thead>
          <tr>
            <th style="width:36px;">#</th>
            <th><?= h(t('labs_col_lab')) ?></th>
            <th><?= h(t('labs_location')) ?></th>
            <th class="num"><?= h(t('labs_groups')) ?></th>
            <th class="num"><?= h(t('labs_kpi_devices')) ?></th>
            <th class="num"><?= h(t('labs_kpi_monitors')) ?></th>
          </tr>
        </thead>
        <tbody>
          <?php $i = 1; foreach (($block['labs'] ?? []) as $lab): ?>
            <tr>
              <td class="num"><?= $i++; ?></td>
              <td><?= h((string)($lab->name ?? '')) ?></td>
              <td><?= h(trim((string)($lab->location_name ?? '')) !== '' ? (string)$lab->location_name : '—') ?></td>
              <td class="num"><?= (int)($lab->groups_count ?? 0) ?></td>
              <td class="num"><?= (int)($lab->devices_total ?? 0) ?></td>
              <td class="num"><?= (int)($lab->monitors_total ?? 0) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endforeach; ?>
  <?php endif; ?>

  <?php officialPrintFooter(true); ?>
</body>
</html>
