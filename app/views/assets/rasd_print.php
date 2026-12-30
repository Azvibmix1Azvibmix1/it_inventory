<?php
// طباعة «رصد العهد العينية» بقالب تقرير الإدارة: ترويسة المملكة/
// جامعة جدة/وحدة مراقبة المخزون، وجدول م | رقم الصنف | أسماء
// الأعيان ومواصفاتها | الموقع | الرصيد، وترقيم صفحة X من Y.
// يتحمل تقارير طويلة: رأس الجدول يتكرر كل صفحة والصفوف لا تُقص.
$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];
$filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
$locationLabel = (string)($data['location_label'] ?? '');
$showDiff = !empty($data['show_diff']);
$employee = trim((string)($_SESSION['user_name'] ?? ''));
if (!empty($_SESSION['impersonator']['user_name'])) {
    $employee = trim((string)$_SESSION['impersonator']['user_name']);
}
$lang = function_exists('currentLang') ? currentLang() : 'ar';
$dir = function_exists('langDir') ? langDir() : 'rtl';
$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$backParams = array_filter([
    'q' => $filters['q'] ?? '', 'campus' => $filters['campus'] ?? '',
    'building' => $filters['building'] ?? '', 'place' => $filters['place'] ?? '',
], fn($v) => trim((string)$v) !== '');
?>
<!doctype html>
<html lang="<?= $h($lang) ?>" dir="<?= $h($dir) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $h(t('rasd_print_title')) ?></title>
<style>
  @page {
    size: A4 portrait;
    margin: 14mm 12mm 16mm;
    @bottom-center {
      content: "<?= $h(t('reports_page')) ?> " counter(page) " <?= $h(t('reports_of')) ?> " counter(pages);
      font-family: 'Rafd DIN', Tahoma, Arial, sans-serif;
      font-size: 10pt; color: #000;
    }
  }
  * { box-sizing: border-box; }
  html, body { background: #fff; color: #000; margin: 0; padding: 0; }
  body { font-family: 'Rafd DIN', Tahoma, Arial, sans-serif; font-size: 11pt; line-height: 1.6; }
  .sheet { max-width: 210mm; margin: 0 auto; padding: 8mm 6mm; }
  .toolbar { display: flex; gap: 8px; justify-content: space-between; max-width: 210mm; margin: 12px auto 0; padding: 0 6mm; }
  .toolbar a, .toolbar button { font: inherit; font-size: 10pt; font-weight: 700; cursor: pointer;
    border: 1px solid #999; border-radius: 8px; padding: 6px 16px; background: #fff; color: #000; text-decoration: none; }
  .toolbar button { background: #14506e; border-color: #14506e; color: #fff; }
  .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 18px; margin-bottom: 10px; }
  .head .kingdom { font-size: 12pt; font-weight: 700; }
  .head .university { font-size: 15pt; font-weight: 800; line-height: 1.35; }
  .head .unit { font-size: 12pt; font-weight: 700; }
  .head .title-box { text-align: center; flex: 1; }
  .head .title-box h1 { font-size: 16pt; font-weight: 800; margin: 6px 0 10px; }
  .meta { font-size: 11pt; line-height: 1.9; white-space: nowrap; }
  .meta .lbl { font-weight: 700; }
  table { width: 100%; border-collapse: collapse; font-size: 10.5pt; }
  thead { display: table-header-group; }
  tfoot { display: table-footer-group; }
  tr { page-break-inside: avoid; break-inside: avoid; }
  th, td { border: 1.2px solid #000; padding: 5px 7px; vertical-align: middle; }
  th { background: #d9d9d9; font-weight: 800; text-align: center; }
  td.num { text-align: center; white-space: nowrap; }
  td.item-name { text-align: start; }
  td.location { text-align: start; font-size: 10pt; }
  .total-row td { font-weight: 800; background: #eee; }
  .note { margin-top: 10px; font-size: 10pt; }
  @media print {
    .no-print { display: none !important; }
    .sheet { max-width: none; margin: 0; padding: 0; }
    th, .total-row td { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  }
</style>
<?= function_exists('reportFontsStyle') ? reportFontsStyle(true) : '' ?>
</head>
<body>
<div class="toolbar no-print">
  <a href="<?= h(url('reports/rasd', $backParams)) ?>"><?= $h(t('rasd_print_back')) ?></a>
  <button type="button" onclick="window.print()"><?= $h(t('rasd_print_now')) ?></button>
</div>
<div class="sheet">
  <div class="head">
    <div>
      <div class="kingdom"><?= $h(t('rasd_print_kingdom')) ?></div>
      <div class="university"><?= $h(t('rasd_print_university')) ?></div>
      <div class="unit"><?= $h(t('rasd_print_unit')) ?></div>
    </div>
    <div class="title-box">
      <h1><?= $h(t('rasd_print_title')) ?></h1>
    </div>
    <div class="meta">
      <div><span class="lbl"><?= $h(t('rasd_print_employee')) ?>:</span> <?= $h($employee) ?></div>
      <div><span class="lbl"><?= $h(t('rasd_print_entity')) ?>:</span> <?= $h(t('print_template_department')) ?></div>
      <div><span class="lbl"><?= $h(t('rasd_print_date')) ?>:</span> <bdi dir="ltr"><?= $h(date('Y-m-d')) ?></bdi></div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:7%"><?= $h(t('rasd_col_no')) ?></th>
        <th style="width:19%"><?= $h(t('rasd_item_number')) ?></th>
        <th><?= $h(t('rasd_col_items')) ?></th>
        <th style="width:24%"><?= $h(t('rasd_col_location')) ?></th>
        <th style="width:11%"><?= $h(t('rasd_balance')) ?></th>
        <?php if ($showDiff): ?>
          <th style="width:11%"><?= $h(t('rasd_official_balance')) ?></th>
          <th style="width:9%"><?= $h(t('rasd_diff')) ?></th>
        <?php endif; ?>
      </tr>
    </thead>
    <tbody>
      <?php $n = 0; foreach ($rows as $row): $n++; ?>
        <tr>
          <td class="num"><?= $n ?></td>
          <td class="num"><bdi dir="ltr"><?= $h($row['item_number']) ?></bdi></td>
          <td class="item-name"><?= $h($row['name']) ?></td>
          <td class="location"><?= $h($row['location'] !== '' && ($filters['campus'] ?? '') === '' && ($filters['building'] ?? '') === '' ? $row['location'] : $locationLabel) ?></td>
          <td class="num"><?= (int)$row['balance'] ?></td>
          <?php if ($showDiff): ?>
            <td class="num"><?= $row['official_balance'] === null ? '' : (int)$row['official_balance'] ?></td>
            <td class="num"><?= $row['diff'] === null ? '' : ((int)$row['diff'] > 0 ? '+' : '') . (int)$row['diff'] ?></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      <?php if ($rows === []): ?>
        <tr><td colspan="<?= $showDiff ? 7 : 5 ?>" class="num"><?= $h(t('rasd_no_items')) ?></td></tr>
      <?php endif; ?>
    </tbody>
    <?php if ($rows !== []): ?>
      <tfoot>
        <tr class="total-row">
          <td colspan="4"><?= $h(t('rasd_total')) ?></td>
          <td class="num"><?= (int)($totals['balance'] ?? 0) ?></td>
          <?php if ($showDiff): ?><td></td><td></td><?php endif; ?>
        </tr>
      </tfoot>
    <?php endif; ?>
  </table>

  <?php if ((int)($totals['hidden'] ?? 0) > 0): ?>
    <div class="note"><?= $h(t('rasd_hidden_note', ['count' => (int)$totals['hidden']])) ?></div>
  <?php endif; ?>
  <?php if ((int)($totals['unmatched_items'] ?? 0) > 0): ?>
    <div class="note"><?= $h(t('rasd_unmatched_items_note', ['count' => (int)$totals['unmatched_items']])) ?></div>
  <?php endif; ?>
  <?php $outsideCount = (int)($totals['unmatched_balance'] ?? 0)
      + (int)($data['extras']['monitors_total'] ?? 0)
      + (int)($data['extras']['unlinked_total'] ?? 0); ?>
  <?php if ($outsideCount > 0): ?>
    <div class="note"><?= $h(t('rasd_outside_balance_note', ['count' => $outsideCount])) ?></div>
  <?php endif; ?>
  <?php if (trim((string)($filters['q'] ?? '')) !== '' || trim((string)($filters['place'] ?? '')) !== ''): ?>
    <div class="note"><?= $h(t('rasd_filtered_note')) ?></div>
  <?php endif; ?>
</div>
</body>
</html>
