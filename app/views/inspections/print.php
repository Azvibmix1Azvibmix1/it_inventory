<?php
// نموذج طباعة الجولة: عربي RTL دائماً مثل ملف الجولة الأصلي
$tour = $data['tour'];
$classroomGroups = $data['classroom_groups'] ?? [];
$labPlaces = $data['lab_places'] ?? [];
$warehousePlaces = $data['warehouse_places'] ?? [];
$officePlaces = $data['office_places'] ?? [];
$day = (string)($data['day'] ?? '');
$time = (string)($data['time'] ?? '');
$statusWord = $data['status_word'];
$itemLabels = $data['item_labels'] ?? ['classroom' => [], 'lab' => [], 'warehouse' => [], 'office' => []];
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$reportRef = 'UJ-INSP-' . (int)$tour->id;
// باركود الورقة يفتح إدخال نفس الجولة بعد تسجيل الدخول والصلاحيات
$entryUrl = absoluteUrl('inspections/show', ['id' => (int)$tour->id, 'entry' => 1]);

$placeCells = function (array $place, array $labels) use ($statusWord): array {
    $byKey = [];
    $notes = [];
    foreach ($place['items'] as $item) {
        $byKey[(string)$item->item_key] = $item;
        if (trim((string)($item->notes ?? '')) !== '') {
            $notes[] = ($labels[(string)$item->item_key] ?? (string)$item->item_key)
                . ': ' . trim((string)$item->notes);
        }
    }
    $cells = [];
    foreach (array_keys($labels) as $key) {
        $cells[] = isset($byKey[$key]) ? $statusWord($key, (string)$byKey[$key]->status) : '';
    }
    $cells[] = implode('؛ ', $notes);
    return $cells;
};
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>الجولة الميدانية لمشرف الوسائل التعليمية — <?= $h($reportRef) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
  @page {
    size: A4 landscape;
    margin: 12mm 10mm 14mm;
    @bottom-center {
      content: "<?= $h($reportRef) ?> — صفحة " counter(page) " من " counter(pages);
      font-family: 'Cairo', Tahoma, Arial, sans-serif;
      font-size: 9pt;
      color: #555;
    }
  }
  * { box-sizing: border-box; }
  html, body { background: #fff; color: #000; margin: 0; padding: 0; }
  body { font-family: 'Cairo', Tahoma, Arial, sans-serif; font-size: 11pt; line-height: 1.6; }
  .sheet { max-width: 297mm; margin: 0 auto; padding: 8mm 6mm; }
  .toolbar { display: flex; gap: 8px; justify-content: space-between; max-width: 297mm; margin: 12px auto 0; padding: 0 6mm; }
  .toolbar a, .toolbar button {
    font: inherit; font-size: 10pt; font-weight: 700; cursor: pointer;
    border: 1px solid #999; border-radius: 8px; padding: 6px 16px;
    background: #fff; color: #000; text-decoration: none;
  }
  .toolbar button { background: #1a5276; border-color: #1a5276; color: #fff; }
  .letterhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
    border-bottom: 3px double #000; padding-bottom: 10px; margin-bottom: 12px; }
  .letterhead .kingdom { font-size: 10pt; font-weight: 600; }
  .letterhead .university { font-size: 17pt; font-weight: 800; line-height: 1.3; }
  .letterhead .department { font-size: 10pt; }
  .letterhead .logo img { max-height: 64px; max-width: 160px; object-fit: contain; }
  .letterhead .meta { font-size: 10pt; white-space: nowrap; }
  h1 { font-size: 16pt; font-weight: 800; text-align: center; margin: 4px 0 14px; }
  h2 { font-size: 12.5pt; font-weight: 800; margin: 16px 0 8px; border-bottom: 1.5px solid #000; padding-bottom: 4px; }
  .tour-meta { display: flex; flex-wrap: wrap; gap: 8px 28px; border: 1px solid #666;
    border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; font-size: 11pt; }
  .entry-qr { display: flex; align-items: center; gap: 14px; border: 1.5px solid #000;
    border-radius: 8px; padding: 8px 12px; margin-bottom: 14px; page-break-inside: avoid; }
  .entry-qr .qr { width: 92px; height: 92px; flex: 0 0 auto; }
  .entry-qr .qr svg { width: 92px; height: 92px; display: block; }
  .entry-qr .entry-title { font-weight: 800; font-size: 12pt; }
  .tour-meta strong { font-weight: 800; }
  table { width: 100%; border-collapse: collapse; font-size: 10pt; margin-bottom: 10px; }
  thead { display: table-header-group; }
  tr { page-break-inside: avoid; }
  th, td { border: 1px solid #666; padding: 5px 7px; text-align: center; vertical-align: top; }
  th { background: #eee; font-weight: 800; }
  td.place, td.notes { text-align: start; }
  .empty { text-align: center; padding: 18px; }
  .tour-notes { border: 1px solid #999; border-radius: 8px; padding: 10px 14px; margin: 12px 0; }
  .signatures { display: flex; gap: 24px; text-align: center; margin-top: 40px;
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
  <a href="<?= url('inspections/show', ['id' => (int)$tour->id]) ?>">&#8592; العودة إلى الجولة</a>
  <button type="button" onclick="window.print()">طباعة</button>
</div>
<div class="no-print" style="max-width:297mm;margin:0 auto;padding:0 6mm"><?= localQrWarningHtml($entryUrl) ?></div>

<div class="sheet">
  <div class="letterhead">
    <?php $reportLogoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null; ?>
    <?php if ($reportLogoUrl) { ?>
      <div class="logo"><img src="<?= $h($reportLogoUrl) ?>" alt="<?= $h(function_exists('siteName') ? siteName() : '') ?>"></div>
    <?php } ?>
    <div>
      <div class="kingdom">المملكة العربية السعودية</div>
      <div class="university">جامعة جدة</div>
      <div class="department"><?= $h(function_exists('orgName') ? orgName() : 'إدارة تقنية المعلومات') ?></div>
    </div>
    <div class="meta">
      <div><strong>المرجع:</strong> <?= $h($reportRef) ?></div>
      <div><strong>الحالة:</strong> <?= (string)$tour->status === 'completed' ? 'مكتملة' : 'قيد التنفيذ' ?></div>
    </div>
  </div>

  <h1>الجولة الميدانية لمشرف الوسائل التعليمية</h1>

  <div class="tour-meta">
    <span><strong>اسم المشرف:</strong> <?= $h($tour->supervisor_name) ?></span>
    <span><strong>المقر:</strong> <?= $h($tour->campus) ?></span>
    <?php if (trim((string)$tour->building) !== ''): ?>
      <span><strong>المبنى:</strong> <?= $h($tour->building) ?></span>
    <?php endif; ?>
    <span><strong>اليوم:</strong> <?= $h($day) ?></span>
    <span><strong>التاريخ:</strong> <?= $h($tour->tour_date) ?></span>
    <?php if ($time !== ''): ?>
      <span><strong>الوقت:</strong> <span dir="ltr"><?= $h($time) ?></span></span>
    <?php endif; ?>
  </div>

  <div class="entry-qr">
    <div class="qr" data-qr-url="<?= $h($entryUrl) ?>"></div>
    <div>
      <div class="entry-title">بعد إتمام الجولة: مسح رمز الاستجابة السريعة وإدخال النتائج في الموقع</div>
      <div>سيُفتح رابط الجولة نفسها للإدخال السريع بعد تسجيل الدخول.</div>
    </div>
  </div>

  <?php if (empty($classroomGroups) && empty($labPlaces) && empty($warehousePlaces) && empty($officePlaces)): ?>
    <p class="empty">لا توجد أماكن في هذه الجولة يمكنك عرضها.</p>
  <?php endif; ?>

  <?php foreach ($classroomGroups as $building => $places): ?>
    <h2>القاعات الدراسية — <?= $h($building) ?></h2>
    <table>
      <thead><tr>
        <th>رقم القاعة</th>
        <?php foreach ($itemLabels['classroom'] as $label): ?>
          <th><?= $h($label) ?></th>
        <?php endforeach; ?>
        <th>الملاحظات</th>
      </tr></thead>
      <tbody>
        <?php foreach ($places as $place): $cells = $placeCells($place, $itemLabels['classroom']); ?>
          <tr>
            <td class="place"><strong><?= $h($place['place_name']) ?></strong></td>
            <?php foreach ($cells as $i => $cell): ?>
              <td class="<?= $i === count($cells) - 1 ? 'notes' : '' ?>"><?= $h($cell !== '' ? $cell : '—') ?></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endforeach; ?>

  <?php if (!empty($labPlaces)): ?>
    <h2>المعامل<?= trim((string)$tour->building) !== '' ? ' — ' . $h($tour->building) : '' ?></h2>
    <table>
      <thead><tr>
        <th>اسم المعمل</th>
        <?php foreach ($itemLabels['lab'] as $label): ?>
          <th><?= $h($label) ?></th>
        <?php endforeach; ?>
        <th>الملاحظات</th>
      </tr></thead>
      <tbody>
        <?php foreach ($labPlaces as $place): $cells = $placeCells($place, $itemLabels['lab']); ?>
          <tr>
            <td class="place"><strong><?= $h($place['place_name']) ?></strong></td>
            <?php foreach ($cells as $i => $cell): ?>
              <td class="<?= $i === count($cells) - 1 ? 'notes' : '' ?>"><?= $h($cell !== '' ? $cell : '—') ?></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>

  <?php foreach (['warehouse' => ['المستودعات', $warehousePlaces], 'office' => ['المكاتب', $officePlaces]] as $woType => [$woTitle, $woPlaces]): ?>
    <?php if (!empty($woPlaces)): ?>
    <h2><?= $h($woTitle) ?><?= trim((string)$tour->building) !== '' ? ' — ' . $h($tour->building) : '' ?></h2>
    <table>
      <thead><tr>
        <th>اسم المكان</th>
        <th>المبنى</th>
        <?php foreach (($itemLabels[$woType] ?? []) as $label): ?>
          <th><?= $h($label) ?></th>
        <?php endforeach; ?>
        <th>الملاحظات</th>
      </tr></thead>
      <tbody>
        <?php foreach ($woPlaces as $place): $cells = $placeCells($place, $itemLabels[$woType] ?? []); ?>
          <tr>
            <td class="place"><strong><?= $h($place['place_name']) ?></strong></td>
            <td><?= $h(trim((string)($place['building'] ?? '')) !== '' ? $place['building'] : '—') ?></td>
            <?php foreach ($cells as $i => $cell): ?>
              <td class="<?= $i === count($cells) - 1 ? 'notes' : '' ?>"><?= $h($cell !== '' ? $cell : '—') ?></td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  <?php endforeach; ?>

  <?php if (trim((string)($tour->notes ?? '')) !== ''): ?>
    <div class="tour-notes"><strong>ملاحظات الجولة:</strong> <?= nl2br($h($tour->notes)) ?></div>
  <?php endif; ?>

  <div class="signatures">
    <div>
      <div class="role">مشرف الوسائل التعليمية</div>
      <div class="who"><?= $h($tour->supervisor_name) ?></div>
      <div class="line"></div>
    </div>
    <div>
      <div class="role">اعتماد المنسق</div>
      <div class="who">
        <?= $h(trim((string)($tour->coordinator_name ?? '')) !== '' ? $tour->coordinator_name : '—') ?>
        <?= !empty($tour->coordinator_approved) ? '(معتمد)' : '' ?>
      </div>
      <div class="line"></div>
    </div>
    <div>
      <div class="role">اعتماد رئيس القسم</div>
      <div class="who">&nbsp;</div>
      <div class="line"></div>
    </div>
  </div>
</div>

<script src="<?= $h(function_exists('assetUrl') ? assetUrl('js/qr-local.js') : 'js/qr-local.js') ?>"></script>
<script>
  document.querySelectorAll('[data-qr-url]').forEach(function (el) {
    if (window.QrLocal) {
      QrLocal.draw(el, el.getAttribute('data-qr-url'), 92);
    }
  });
</script>
</body>
</html>
