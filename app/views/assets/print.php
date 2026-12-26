<?php
// app/views/assets/print.php
$assets = $data['assets'] ?? [];

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!doctype html>
<html lang="<?= currentLang() ?>" dir="<?= langDir() ?>">
<head>
  <meta charset="utf-8">
  <title><?= t('assets_print_title') ?></title>
  <style>
    body{ font-family: Arial, sans-serif; margin: 18px; color:#111; }
    .topbar{ display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; }
    h2{ margin:0; font-size:18px; }
    .no-print button{ padding:8px 12px; cursor:pointer; }
    table{ width:100%; border-collapse: collapse; }
    th, td{ border:1px solid #e5e7eb; padding:8px; font-size:12px; vertical-align:middle; }
    th{ background:#f3f4f6; font-weight:800; }
    .ltr{ direction:ltr; unicode-bidi: plaintext; text-align:left; font-family: Consolas, monospace; white-space:nowrap; }
    .muted{ color:#6b7280; }
    @page{ size: A4 landscape; margin: 10mm; }
    @media print{
      .no-print{ display:none !important; }
      body{ margin: 0; }
      table{ width:100%; table-layout:fixed; }
      thead{ display: table-header-group; }
      tr{ break-inside: avoid; page-break-inside: avoid; }
      th, td{ padding:5px 6px; font-size:10.5pt; overflow-wrap:anywhere; }
      .ltr{ white-space:normal; }
      th{ -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
  </style>
  <?= function_exists('reportFontsStyle') ? reportFontsStyle(true) : '' ?>
</head>
<body>

  <?php officialPrintHeader(t('assets_print_heading'), 'UJ-AST-' . date('Ymd'), [t('assets_print_count', ['count' => (int)count($assets)])], true); ?>
  <div class="topbar no-print">
    <div>
      <h2><?= t('assets_print_heading') ?></h2>
      <div class="muted"><?= t('assets_print_count', ['count' => (int)count($assets)]) ?></div>
    </div>
    <div class="no-print">
      <button onclick="window.print()"><?= t('assets_print') ?></button>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th style="width:40px;">#</th>
        <th class="ltr">Tag</th>
        <th class="ltr">Host Name</th>
        <th class="ltr">MAC</th>
        <th class="ltr">Serial</th>
        <th><?= t('assets_col_type') ?></th>
        <th><?= t('assets_col_brand_model') ?></th>
        <th><?= t('assets_col_status') ?></th>
        <th><?= t('assets_col_location') ?></th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($assets)): ?>
        <tr><td colspan="9" style="text-align:center;" class="muted"><?= t('assets_print_empty') ?></td></tr>
      <?php else: ?>
        <?php $i=1; foreach($assets as $a): ?>
          <?php
            $loc = $a->location_path ?? ($a->location_name ?? ($a->location_ar ?? '—'));
            $brand = trim((string)($a->brand ?? ''));
            $model = trim((string)($a->model ?? ''));
            $bm = trim($brand . ($brand && $model ? ' / ' : '') . $model);
          ?>
          <tr>
            <td><?= $i++; ?></td>
            <td class="ltr"><?= h($a->asset_tag ?? '-'); ?></td>
            <td class="ltr"><?= h($a->host_name ?? '-'); ?></td>
            <td class="ltr"><?= h($a->mac_address ?? '-'); ?></td>
            <td class="ltr"><?= h($a->serial_no ?? '-'); ?></td>
            <td><?= h($a->type ?? '-'); ?></td>
            <td><?= h($bm ?: '-'); ?></td>
            <td><?= h($a->status ?? '-'); ?></td>
            <td><?= h($loc); ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <?php officialPrintFooter(true); ?>
</body>
</html>
