<?php
// صفحة طباعة الخطاب الرسمي — عربية RTL دائماً بغض النظر عن لغة الواجهة،
// والنص يظهر كما كتبه المستخدم تماماً.
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$report = $data['report'] ?? null;
$photos = $data['photos'] ?? [];

$field = function ($name, $default = '') use ($report) {
    if (!$report) {
        return $default;
    }
    $value = is_array($report) ? ($report[$name] ?? null) : ($report->$name ?? null);
    return ($value === null || $value === '') ? $default : $value;
};

$reportId   = (int)$field('id', 0);
$subject    = (string)$field('subject');
$semester   = (string)$field('semester');
$dateFrom   = (string)$field('date_from');
$dateTo     = (string)$field('date_to');
$orgLine    = (string)$field('org_line', 'إدارة المعامل والوسائل التعليمية');
$body       = trim((string)$field('body'));
$createdAt  = (string)$field('created_at');
$issueDate  = $createdAt !== '' ? substr($createdAt, 0, 10) : date('Y-m-d');
$reportRef  = 'UJ-REP-' . $reportId . '-' . str_replace('-', '', $issueDate);
$logoUrl    = function_exists('siteLogoUrl') ? siteLogoUrl() : null;
$siteName   = function_exists('siteName') ? trim((string)siteName()) : '';

$teamList = $field('team_list', []);
$teamList = is_array($teamList) ? array_values(array_filter(array_map('strval', $teamList))) : [];
$seenTeam = [];
$teamList = array_values(array_filter($teamList, function ($name) use (&$seenTeam) {
    $key = class_exists('OfficialReport') ? OfficialReport::reportTextKey($name) : mb_strtolower(trim($name));
    if ($key === '' || isset($seenTeam[$key])) {
        return false;
    }
    $seenTeam[$key] = true;
    return true;
}));

// قسم أماكن واحد: كل معمل/قاعة/مستودع/مكتب مرة واحدة
$selectedLabs = $field('selected_labs_list', []);
$selectedClassrooms = $field('selected_classrooms_list', []);
$selectedPlaces = $field('selected_warehouses_offices_list', []);
$placesByCampus = class_exists('OfficialReport')
    ? OfficialReport::combinedSelectedPlaces($selectedLabs, $selectedClassrooms, $selectedPlaces)
    : [];
$combinedPlaces = [];
foreach ($placesByCampus as $campusPlaces) {
    $combinedPlaces = array_merge($combinedPlaces, $campusPlaces);
}
$scopePlaceKeys = [];
foreach ($combinedPlaces as $scopePlace) {
    $scopePlaceKeys[OfficialReport::reportTextKey(
        ($scopePlace['campus'] ?? '') . ' ' . ($scopePlace['building'] ?? '') . ' ' . ($scopePlace['name'] ?? '')
    )] = true;
    $scopePlaceKeys[OfficialReport::reportTextKey((string)($scopePlace['label'] ?? ''))] = true;
    $scopePlaceKeys[OfficialReport::reportTextKey((string)($scopePlace['name'] ?? ''))] = true;
}

// تفاصيل العمل نص حر مختلف فقط (عمود labs للتوافق مع التقارير القديمة)
$workDetails = trim((string)$field('labs'));

// لقطة البلاغات المختارة (تبقى حتى لو حُذف البلاغ لاحقاً)
$selectedTickets = $field('selected_tickets_list', []);
$selectedTickets = is_array($selectedTickets)
    ? OfficialReport::normalizeSelectedTickets($selectedTickets)
    : [];
$allSelectedTicketsClosed = $selectedTickets !== [];
foreach ($selectedTickets as $snapshotTicket) {
    $status = trim((string)($snapshotTicket['status'] ?? ''));
    $closed = class_exists('Ticket')
        ? Ticket::isClosedStatus($status)
        : in_array($status, ['Closed', 'Resolved', 'مغلقة', 'مغلق', 'مقفلة', 'تم الحل', 'انحلّت'], true);
    if (!$closed) { $allSelectedTicketsClosed = false; break; }
}

if ($selectedTickets !== [] && !$allSelectedTicketsClosed) {
    if ($subject === 'أعمال منجزة من التذاكر') {
        $subject = 'تقرير بلاغات';
    } elseif (str_starts_with($subject, 'أعمال منجزة من بلاغات ')) {
        $subject = 'تقرير بلاغات ' . substr($subject, strlen('أعمال منجزة من بلاغات '));
    }
}

// تقارير قديمة: إزالة قوائم البلاغات/الأماكن المولّدة من المتن وتفاصيل العمل
[$body, $workDetails] = OfficialReport::cleanReportNarrative(
    $body,
    $workDetails,
    $selectedTickets,
    $combinedPlaces,
    [
        'subject' => $subject,
        'type' => (string)$field('type'),
        'has_meta' => $semester !== '' || $dateFrom !== '' || $dateTo !== '',
    ]
);

// الصور مرة واحدة، وشرحها لا يعيد موضوع بلاغ ولا شرحاً سابقاً
$ticketCaptionKeys = [];
foreach ($selectedTickets as $snapshotTicket) {
    $ticketCaptionKeys[OfficialReport::reportTextKey((string)$snapshotTicket['subject'])] = true;
}
$seenPhotos = [];
$seenCaptions = [];
$cleanPhotos = [];
foreach ((array)$photos as $photo) {
    $photo = (array)$photo;
    $photoKey = (int)($photo['id'] ?? 0) > 0
        ? 'id:' . (int)$photo['id']
        : 'path:' . trim((string)($photo['file_path'] ?? $photo['path'] ?? ''));
    if ($photoKey !== 'path:' && isset($seenPhotos[$photoKey])) {
        continue;
    }
    $seenPhotos[$photoKey] = true;
    $caption = trim((string)($photo['caption'] ?? ''));
    $captionKey = OfficialReport::reportTextKey($caption);
    if ($captionKey === '' || isset($ticketCaptionKeys[$captionKey]) || isset($seenCaptions[$captionKey])) {
        $caption = '';
    } else {
        $seenCaptions[$captionKey] = true;
    }
    $photo['caption'] = $caption;
    $cleanPhotos[] = $photo;
}
$photos = $cleanPhotos;

// لا يُذكر إرفاق صور إذا لم توجد صور فعلاً في التقرير
if ($photos === []) {
    $body = preg_replace(
        '/\s*ومرفق لكم (?:الصور التوثيقية المرتبطة بهذا التقرير|صور توثيقية من المعامل بعد الانتهاء من أعمال (?:تنزيل البرامج وتجهيز الأجهزة|تطوير الأنظمة|تطوير القطع))\./u',
        '',
        $body
    ) ?? $body;
    $body = trim(preg_replace("/\n{3,}/", "\n\n", $body) ?? $body);
}

$paragraphs = $body === '' ? [] : preg_split('/\R{2,}/', $body);

$metaParts = [];
if ($combinedPlaces === []) {
    $campusesList = $field('campuses_list', []);
    $campusesList = is_array($campusesList) ? array_values(array_filter(array_map('strval', $campusesList))) : [];
    if ($campusesList !== []) {
        $metaParts[] = 'المقرات: ' . implode('، ', $campusesList);
    }
}
if ($semester !== '') {
    $metaParts[] = 'الفصل الدراسي: ' . $semester;
}
if ($dateFrom !== '' && $dateTo !== '' && $dateFrom === $dateTo) {
    // لا نكرر تاريخاً واحداً ظهر أصلاً في خانة التاريخ أعلى النموذج
    if (strtotime($dateFrom) === false || date('Y-m-d', strtotime($dateFrom)) !== $issueDate) {
        $metaParts[] = 'التاريخ: ' . $dateFrom;
    }
} elseif ($dateFrom !== '' && $dateTo !== '') {
    $metaParts[] = 'الفترة: من ' . $dateFrom . ' إلى ' . $dateTo;
} elseif ($dateFrom !== '') {
    $metaParts[] = 'الفترة: من ' . $dateFrom;
} elseif ($dateTo !== '') {
    $metaParts[] = 'الفترة: حتى ' . $dateTo;
}
$formData = $field('form_data_list', []);
$formData = is_array($formData) ? $formData : [];
$formVal = fn($k) => trim((string)($formData[$k] ?? ''));
$firstPlace = $combinedPlaces[0] ?? [];
$entityVal = $formVal('entity') !== '' ? $formVal('entity') : implode('، ', (array)$field('campuses_list', []));
$buildingVal = $formVal('building') !== '' ? $formVal('building') : (string)($firstPlace['building'] ?? '');
$labVal = $formVal('lab') !== '' ? $formVal('lab') : (string)($firstPlace['name'] ?? '');
$requestVal = $formVal('request_no') !== '' ? $formVal('request_no') : $reportRef;
$hasDevice = $formVal('manufacturer') !== '' || $formVal('model') !== '' || $formVal('quantity') !== '' || $formVal('device_status') !== '' || !empty($formData['device_rows']);
$recommendation = $formVal('recommendation');
$reportType = (string)$field('type');
$deviceRows = is_array($formData['device_rows'] ?? null) ? $formData['device_rows'] : [];
$examSemesterLabels = ['first' => 'الأول', 'second' => 'الثاني', 'summer' => 'الصيفي'];
$examTypeLabels = ['periodic' => 'دوري', 'midterm' => 'نصفي', 'final' => 'نهائي', 'alternative' => 'بديل'];
$findingsList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $formVal('findings')) ?: []), fn($line) => $line !== ''));
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($subject !== '' ? $subject : 'تقرير رسمي') ?> — <?= h($reportRef) ?></title>
<style>
  @page {
    size: A4;
    margin: 14mm 12mm 24mm;
    @bottom-center {
      content: "<?= h($reportRef) ?> — صفحة " counter(page) " من " counter(pages);
      font-family: 'Cairo', Tahoma, Arial, sans-serif;
      font-size: 9pt;
      color: #555;
    }
  }
  * { box-sizing: border-box; }
  html, body { background: #fff; color: #000; margin: 0; padding: 0; }
  body { font-family: 'Cairo', Tahoma, Arial, sans-serif; font-size: 12pt; line-height: 1.9; }
  .sheet { max-width: 210mm; margin: 0 auto; padding: 10mm 6mm; }
  .toolbar { display: flex; gap: 8px; justify-content: space-between; max-width: 210mm; margin: 12px auto 0; padding: 0 6mm; }
  .toolbar a, .toolbar button {
    font: inherit; font-size: 10pt; font-weight: 700; cursor: pointer;
    border: 1px solid #999; border-radius: 8px; padding: 6px 16px;
    background: #fff; color: #000; text-decoration: none;
  }
  .toolbar button { background: #1a5276; border-color: #1a5276; color: #fff; }
  .letterhead { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
    border-bottom: 3px double #000; padding-bottom: 12px; margin-bottom: 10px; }
  .letterhead .kingdom { font-size: 10.5pt; font-weight: 600; }
  .letterhead .university { font-size: 17pt; font-weight: 800; line-height: 1.3; }
  .letterhead .department { font-size: 11pt; font-weight: 700; }
  .letterhead .logo { text-align: center; }
  .letterhead .logo img { max-height: 72px; max-width: 170px; object-fit: contain; }
  .letterhead .english { direction: ltr; text-align: left; font-size: 9.5pt; line-height: 1.5; }
  .letterhead .english .university-en { font-size: 13pt; font-weight: 800; }
  .ref-line { display: flex; justify-content: space-between; font-size: 10pt; margin-bottom: 18px; }
  .subject { font-size: 13pt; font-weight: 800; margin-bottom: 4px; }
  .subject span { text-decoration: underline; text-underline-offset: 5px; }
  .meta-line { font-size: 10.5pt; color: #333; margin-bottom: 14px; }
  .greeting { text-align: center; font-weight: 800; font-size: 12.5pt; margin: 10px 0 14px; }
  .body p { text-align: justify; margin: 0 0 12px; }
  .photos { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin: 18px 0; }
  .photos.single { grid-template-columns: 1fr; max-width: 82%; margin-inline: auto; }
  .photo { page-break-inside: avoid; break-inside: avoid; text-align: center; }
  .photo img { width: 100%; border: 1px solid #bbb; border-radius: 6px; }
  .photo .caption { font-size: 10pt; color: #333; margin-top: 4px; line-height: 1.6; }
  .scope { margin-top: 14px; line-height: 1.55; }
  .scope .scope-title { font-weight: 800; margin-bottom: 6px; }
  .scope .campus-name { font-weight: 700; margin-top: 5px; }
  .scope ul { margin: 1px 0 5px; padding-inline-start: 20px; }
  .scope li { margin-bottom: 0; }
  .scope p { text-align: justify; margin: 0 0 8px; }
  .team { margin-top: 22px; page-break-inside: avoid; break-inside: avoid; }
  .team .team-title { font-weight: 800; margin-bottom: 6px; }
  .team ul { list-style: none; margin: 0; padding: 0; }
  .team li { margin-bottom: 2px; }
  .sheet-footer { border-top: 1px solid #999; margin-top: 36px; padding-top: 10px;
    text-align: center; font-size: 10pt; color: #333; }
  .form-title { text-align:center; font-size:16pt; font-weight:700; margin:14px 0 12px; }
  .form-table { width:100%; border-collapse:collapse; font-size:11.5pt; margin-bottom:6px; }
  .form-table td { border:1.5px solid #000; padding:7px 10px; }
  .form-label { background:#dcebf7; font-weight:600; white-space:nowrap; width:16%; }
  .form-section { display:inline-block; background:#d9d9d9; border:1.5px solid #000; font-size:13pt; font-weight:700; padding:4px 42px; margin:16px 0 0; }
  .rec-box { border:1.5px solid #000; padding:16px 18px 28px; min-height:150px; }
  .rec-options { display:flex; gap:34px; flex-wrap:wrap; margin-bottom:22px; }
  .rec-check { display:inline-block; width:15px; height:15px; border:1.5px solid #000; vertical-align:-2px; margin-inline-end:6px; text-align:center; line-height:13px; font-weight:800; }
  .desc-line { border-bottom:1.5px dotted #000; padding-bottom:4px; }
  .photos { grid-template-columns:1fr 1fr 1fr; }
  .photo { border:1.5px solid #000; min-height:150px; display:flex; flex-direction:column; justify-content:center; }
  .photo img { border:0; border-radius:0; }
  .sign-table { width:100%; border-collapse:collapse; margin-top:22px; font-size:11pt; }
  .sign-table td { border:1.5px solid #000; padding:8px 10px; vertical-align:middle; height:34px; }
  .sign-table .form-label { width:auto; }
  .sign-table col.c-name-label{width:24%} .sign-table col.c-name{width:26%} .sign-table col.c-sign-label{width:12%} .sign-table col.c-sign{width:18%} .sign-table col.c-date-label{width:10%} .sign-table col.c-date{width:10%}
  .blue-footer { background:#0d3d5c; color:#fff; padding:10px 14px; margin-top:14px; display:flex; justify-content:space-between; gap:16px; flex-wrap:wrap; font-size:9.5pt; line-height:1.6; }
  .blue-footer .contact { direction:ltr; text-align:left; }
  .letterhead { border-bottom:0; }
  .letterhead .dept-side { color:#14506e; border-inline-start:2px solid #7fc4e8; padding-inline-start:12px; margin-top:10px; }
  .letterhead .dept-side .dept-ar { font-size:13pt; font-weight:800; }
  .letterhead .dept-side .dept-en { font-size:9.5pt; direction:ltr; text-align:left; }
  .letterhead .logo .uni { font-size:16pt; font-weight:800; color:#14506e; line-height:1.25; }
  .letterhead .logo .uni-en { font-size:9.5pt; color:#14506e; direction:ltr; }
  @media print { .form-label,.form-section,.blue-footer { -webkit-print-color-adjust:exact; print-color-adjust:exact; } }
  @media print {
    .no-print { display: none !important; }
    .sheet { max-width: none; margin: 0; padding: 0; }
    /* الشريط الأزرق بنهاية المستند لا ثابتاً أسفل الصفحة، حتى لا يغطي
       محتوى الصفحات الوسطى في التقارير متعددة الصفحات */
    .blue-footer { position: static; margin-top: 14px; page-break-inside: avoid; break-inside: avoid; }
    .sign-table { page-break-inside: avoid; break-inside: avoid; }
  }
</style>
<?= function_exists('reportFontsStyle') ? reportFontsStyle(true) : '' ?>
</head>
<body>

<div class="toolbar no-print">
  <a href="<?= url('reports/official') ?>">&#8592; العودة إلى التقارير الرسمية</a>
  <button type="button" onclick="window.print()">طباعة / حفظ PDF</button>
</div>

<div class="sheet">
  <div class="letterhead">
    <div class="logo">
      <?php if ($logoUrl) { ?><img src="<?= h($logoUrl) ?>" alt="<?= h($siteName) ?>"><?php } ?>
      <div class="uni">جامعة جدة</div>
      <div class="uni-en">University of Jeddah</div>
    </div>
    <div class="dept-side">
      <div class="dept-ar"><?= h($orgLine) ?></div>
      <div class="dept-en">Administration of Labs &amp; Educational Media</div>
    </div>
  </div>

  <div class="form-title"><?= h($subject !== '' ? $subject : 'نموذج تقرير فني لأجهزة الحاسب الآلي') ?></div>

  <?php if ($reportType === 'exams'): ?>
  <table class="form-table">
    <tr>
      <td class="form-label">الجهة:</td><td><?= h($entityVal) ?></td>
      <td class="form-label">الفصل الدراسي:</td><td><?= h($examSemesterLabels[$formVal('exam_semester')] ?? $semester) ?></td>
    </tr>
    <tr>
      <td class="form-label">تاريخ بداية الاختبار:</td><td><?= h($formVal('exam_start')) ?></td>
      <td class="form-label">تاريخ نهاية الاختبار:</td><td><?= h($formVal('exam_end')) ?></td>
    </tr>
  </table>
  <?php elseif ($reportType === 'lab_inspection'): ?>
  <table class="form-table">
    <tr>
      <td class="form-label">المعمل:</td><td><?= h($labVal) ?></td>
      <td class="form-label">المبنى:</td><td><?= h($buildingVal) ?></td>
      <td class="form-label">الفرع / المقر:</td><td><?= h($formVal('branch') !== '' ? $formVal('branch') : $entityVal) ?></td>
    </tr>
    <tr>
      <td class="form-label">تاريخ الفحص:</td><td colspan="2"><?= h($formVal('inspection_date') !== '' ? $formVal('inspection_date') : $issueDate) ?></td>
      <td class="form-label">رقم الطلب:</td><td colspan="2"><span dir="ltr"><?= h($requestVal) ?></span></td>
    </tr>
  </table>
  <?php else: ?>
  <table class="form-table">
    <tr>
      <td class="form-label">الجهة:</td><td><?= h($entityVal) ?></td>
      <td class="form-label">المبنى:</td><td><?= h($buildingVal) ?></td>
      <td class="form-label">المعمل:</td><td><?= h($labVal) ?></td>
    </tr>
    <tr>
      <td class="form-label">التاريخ:</td><td colspan="2"><?= h($issueDate) ?></td>
      <td class="form-label">رقم الطلب:</td><td colspan="2"><span dir="ltr"><?= h($requestVal) ?></span></td>
    </tr>
    <?php if (!empty($metaParts)): ?>
    <tr><td class="form-label">البيانات:</td><td colspan="5"><?= implode(' &nbsp;|&nbsp; ', array_map('h', $metaParts)) ?></td></tr>
    <?php endif; ?>
  </table>
  <?php endif; ?>

  <?php if ($hasDevice && $reportType !== 'exams' && $reportType !== 'lab_inspection'): ?>
  <div class="form-section">بيانات الجهاز</div>
  <table class="form-table">
    <?php if ($formVal('manufacturer') !== '' || $formVal('model') !== ''): ?>
    <tr>
      <td class="form-label">الشركة المصنعة:</td><td><?= h($formVal('manufacturer')) ?></td>
      <td class="form-label">الموديل:</td><td><?= h($formVal('model')) ?></td>
    </tr>
    <?php endif; ?>
    <?php if ($formVal('quantity') !== '' || $formVal('device_status') !== ''): ?>
    <tr>
      <td class="form-label">العدد:</td><td><?= h($formVal('quantity')) ?></td>
      <td class="form-label">حالة الجهاز:</td><td><?= h($formVal('device_status')) ?></td>
    </tr>
    <?php endif; ?>
    <?php foreach ($deviceRows as $deviceRow): ?>
    <tr>
      <td class="form-label">المعمل:</td><td><?= h($deviceRow['lab'] ?? '') ?></td>
      <td class="form-label">العدد:</td><td><?= h($deviceRow['quantity'] ?? '') ?></td>
    </tr>
    <?php if (trim((string)($deviceRow['model'] ?? '')) !== ''): ?>
    <tr><td class="form-label">الموديل:</td><td colspan="3"><?= h($deviceRow['model']) ?></td></tr>
    <?php endif; ?>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <?php if (($recommendation !== '' || $formVal('description') !== '') && $reportType !== 'exams' && $reportType !== 'lab_inspection'): ?>
  <div class="form-section">التوصية</div>
  <div class="rec-box">
    <div class="rec-options">
      <?php foreach (['none'=>'لا يوجد','repair'=>'إصلاح الجهاز','software'=>'تنزيل البرامج','replace'=>'استبدال الجهاز بسبب'] as $recValue=>$recLabel): ?>
      <span><span class="rec-check"><?= $recommendation === $recValue ? '✓' : '' ?></span><?= h($recLabel) ?></span>
      <?php endforeach; ?>
    </div>
    <div class="desc-line">الوصف: <?= h($formVal('description')) ?></div>
  </div>
  <?php endif; ?>

  <?php if ($reportType === 'exams'): ?>
  <div class="form-section">الوصف</div>
  <div class="rec-box">
    <div class="rec-options">
      <?php foreach ($examTypeLabels as $examTypeValue => $examTypeLabel): ?>
      <span><span class="rec-check"><?= $formVal('exam_type') === $examTypeValue ? '✓' : '' ?></span><?= h($examTypeLabel) ?></span>
      <?php endforeach; ?>
    </div>
    <div class="body">
      <?php foreach ($paragraphs as $paragraph): ?>
        <p><?= nl2br(h(trim($paragraph))) ?></p>
      <?php endforeach; ?>
      <?php if ($formVal('description') !== ''): ?><p><?= nl2br(h($formVal('description'))) ?></p><?php endif; ?>
    </div>
  </div>
  <?php elseif ($reportType === 'lab_inspection'): ?>
  <div class="greeting">السلام عليكم ورحمة الله وبركاته</div>
  <div class="body">
    <?php foreach ($paragraphs as $paragraph): ?>
      <p><?= nl2br(h(trim($paragraph))) ?></p>
    <?php endforeach; ?>
  </div>
  <?php if (!empty($findingsList)): ?>
  <div class="scope">
    <div class="scope-title">نتائج الفحص:</div>
    <ul>
      <?php foreach ($findingsList as $finding): ?><li><?= h($finding) ?></li><?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
  <?php else: ?>
  <div class="body">
    <?php foreach ($paragraphs as $paragraph): ?>
      <p><?= nl2br(h(trim($paragraph))) ?></p>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if (!empty($placesByCampus) && $reportType !== 'exams' && $reportType !== 'lab_inspection'): ?>
    <div class="scope">
      <div class="scope-title">الأماكن المشمولة:</div>
      <?php foreach ($placesByCampus as $campusName => $campusPlaces): ?>
        <?php if ($campusName !== ''): ?>
          <div class="campus-name"><?= h($campusName) ?>:</div>
        <?php endif; ?>
        <ul>
          <?php foreach ($campusPlaces as $place): ?>
            <li><?= h($place['label']) ?><?php if (($place['meta'] ?? '') !== ''): ?> (<?= h($place['meta']) ?>)<?php endif; ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($workDetails !== '' && $reportType !== 'exams' && $reportType !== 'lab_inspection'): ?>
    <div class="scope">
      <div class="scope-title">تفاصيل العمل:</div>
      <p><?= nl2br(h($workDetails)) ?></p>
    </div>
  <?php endif; ?>

  <?php if (!empty($selectedTickets) && $reportType !== 'exams' && $reportType !== 'lab_inspection'): ?>
    <div class="scope">
      <div class="scope-title"><?= $allSelectedTicketsClosed ? 'أعمال منجزة من التذاكر:' : 'البلاغات المشمولة بالتقرير:' ?></div>
      <ul>
        <?php foreach ($selectedTickets as $snapshotTicket): ?>
          <?php
            $snapshotTicket = (array)$snapshotTicket;
            $ticketPlaces = [];
            foreach ((array)($snapshotTicket['places'] ?? []) as $ticketPlace) {
                $ticketPlace = (array)$ticketPlace;
                $placeName = trim((string)($ticketPlace['name'] ?? ''));
                $placeCampus = trim((string)($ticketPlace['campus'] ?? ''));
                $placeBuilding = trim((string)($ticketPlace['building'] ?? ''));
                $placeKeys = [
                    OfficialReport::reportTextKey($placeCampus . ' ' . $placeBuilding . ' ' . $placeName),
                    OfficialReport::reportTextKey($placeName),
                ];
                $alreadyInScope = false;
                foreach ($placeKeys as $placeKey) {
                    if ($placeKey !== '' && isset($scopePlaceKeys[$placeKey])) {
                        $alreadyInScope = true;
                        break;
                    }
                }
                if ($placeName !== '' && !$alreadyInScope) {
                    $ticketPlaces[] = $placeCampus !== '' ? $placeCampus . ' — ' . $placeName : $placeName;
                }
            }
            $ticketStatus = trim((string)($snapshotTicket['status'] ?? ''));
            $ticketClosed = class_exists('Ticket')
                ? Ticket::isClosedStatus($ticketStatus)
                : in_array($ticketStatus, ['Closed', 'Resolved', 'مغلقة', 'مغلق', 'مقفلة', 'تم الحل', 'انحلّت'], true);
            $ticketAssignee = trim((string)($snapshotTicket['assignee'] ?? ''));
            if ($ticketAssignee !== '' && isset($seenTeam[OfficialReport::reportTextKey($ticketAssignee)])) {
                $ticketAssignee = '';
            }
            $statusLabelsAr = [
                'open' => 'مفتوح', 'new' => 'جديد', 'in progress' => 'قيد المعالجة',
                'in_progress' => 'قيد المعالجة', 'resolved' => 'تم الحل', 'closed' => 'مغلق',
                'escalated' => 'محال إلى قسم آخر', 'مفتوحة' => 'مفتوح', 'جديدة' => 'جديد',
                'مغلقة' => 'مغلق', 'مقفلة' => 'مغلق', 'انحلّت' => 'تم الحل',
                'مصعّدة' => 'محال إلى قسم آخر', 'مصعّد إلى قسم آخر' => 'محال إلى قسم آخر',
                'محالة' => 'محال إلى قسم آخر',
            ];
            $ticketStatusAr = $statusLabelsAr[mb_strtolower($ticketStatus)] ?? $ticketStatus;
            $ticketMeta = array_filter([
                implode('، ', array_values(array_unique($ticketPlaces))),
                $ticketClosed ? trim((string)($snapshotTicket['closed_at'] ?? '')) : ($ticketStatusAr !== '' ? 'الحالة: ' . $ticketStatusAr : ''),
                $ticketAssignee,
            ], fn($part) => $part !== '');
          ?>
          <li><?= h(renamedTicketSubject((string)($snapshotTicket['subject'] ?? ''))) ?><?php if (!empty($ticketMeta)): ?> (<?= h(implode(' — ', $ticketMeta)) ?>)<?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if (!empty($photos)): ?>
    <div class="form-section">الصور الداعمة</div>
    <div class="photos">
      <?php foreach ((array)$photos as $photo): ?>
        <?php $p = (array)$photo; ?>
        <figure class="photo" style="margin: 0;">
          <img src="<?= url('reports/official_photo', ['id' => (int)($p['id'] ?? 0)]) ?>" alt="<?= h($p['caption'] ?? '') ?>">
          <?php if (!empty($p['caption'])): ?>
            <figcaption class="caption"><?= h($p['caption']) ?></figcaption>
          <?php endif; ?>
        </figure>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>


  <?php if ($reportType === 'lab_inspection' && !empty($teamList)): ?>
  <div class="team">
    <div class="team-title">فريق العمل:</div>
    <ul>
      <?php foreach ($teamList as $teamMember): ?><li>* <?= h($teamMember) ?></li><?php endforeach; ?>
    </ul>
    <?php if (strpos($body, 'والله ولي التوفيق') === false): ?><p>والله ولي التوفيق.</p><?php endif; ?>
  </div>
  <?php endif; ?>

  <table class="sign-table">
    <colgroup><col class="c-name-label"><col class="c-name"><col class="c-sign-label"><col class="c-sign"><col class="c-date-label"><col class="c-date"></colgroup>
    <tr>
      <td class="form-label">اسم الفني المختص:</td><td><?= h($formVal('technician_name') !== '' ? $formVal('technician_name') : implode('، ', $teamList)) ?></td>
      <td class="form-label">التوقيع:</td><td><?= function_exists('signatureImgHtml') ? signatureImgHtml($formVal('signature_tech_data')) : '' ?></td>
      <td class="form-label">التاريخ:</td><td></td>
    </tr>
    <?php
      $printApprovalState = class_exists('OfficialReport')
          ? OfficialReport::adminApprovalState($formData) : '';
      // مع حالة اعتماد، الاسم المطبوع اسم المسؤول نفسه لا نص حر آخر
      $printAdminName = $printApprovalState !== '' && $formVal('signature_admin_name') !== ''
          ? $formVal('signature_admin_name') : $formVal('admin_name');
    ?>
    <tr>
      <td class="form-label">إدارة المعامل والوسائل التعليمية:</td><td><?= h($printAdminName) ?></td>
      <td class="form-label">التوقيع:</td><td><?php if ($printApprovalState === 'pending'): ?>بانتظار اعتماد الإدارة<?php elseif ($printApprovalState === 'approved'): ?><?= function_exists('signatureImgHtml') ? signatureImgHtml($formVal('signature_admin_data')) : '' ?><?php elseif ($printApprovalState === 'rejected'): ?>مرفوض من الإدارة<?php endif; ?></td>
      <td class="form-label">التاريخ:</td><td><?= h($printApprovalState === 'approved' ? substr($formVal('signature_admin_decided_at'), 0, 10) : '') ?></td>
    </tr>
  </table>
  <div class="blue-footer">
    <div><strong>المملكة العربية السعودية - وزارة التعليم</strong><br><span dir="ltr">Kingdom of Saudi Arabia - Ministry of Education</span></div>
    <div class="contact">www.uj.edu.sa &nbsp;|&nbsp; info@uj.edu.sa &nbsp;|&nbsp; +966 12 2334444 &nbsp;|&nbsp; @uofjeddah</div>
  </div>
</div>

</body>
</html>
