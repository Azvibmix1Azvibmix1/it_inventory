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
    $metaParts[] = 'التاريخ: ' . $dateFrom;
} elseif ($dateFrom !== '' && $dateTo !== '') {
    $metaParts[] = 'الفترة: من ' . $dateFrom . ' إلى ' . $dateTo;
} elseif ($dateFrom !== '') {
    $metaParts[] = 'الفترة: من ' . $dateFrom;
} elseif ($dateTo !== '') {
    $metaParts[] = 'الفترة: حتى ' . $dateTo;
}
?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($subject !== '' ? $subject : 'تقرير رسمي') ?> — <?= h($reportRef) ?></title>
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<style>
  @page {
    size: A4;
    margin: 14mm 12mm 16mm;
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
  .scope { margin-top: 20px; }
  .scope .scope-title { font-weight: 800; margin-bottom: 6px; }
  .scope .campus-name { font-weight: 700; margin-top: 8px; }
  .scope ul { margin: 2px 0 8px; padding-inline-start: 22px; }
  .scope li { margin-bottom: 2px; }
  .scope p { text-align: justify; margin: 0 0 8px; }
  .team { margin-top: 22px; page-break-inside: avoid; break-inside: avoid; }
  .team .team-title { font-weight: 800; margin-bottom: 6px; }
  .team ul { list-style: none; margin: 0; padding: 0; }
  .team li { margin-bottom: 2px; }
  .sheet-footer { border-top: 1px solid #999; margin-top: 36px; padding-top: 10px;
    text-align: center; font-size: 10pt; color: #333; }
  @media print {
    .no-print { display: none !important; }
    .sheet { max-width: none; margin: 0; padding: 0; }
  }
</style>
</head>
<body>

<div class="toolbar no-print">
  <a href="<?= url('reports/official') ?>">&#8592; العودة إلى التقارير الرسمية</a>
  <button type="button" onclick="window.print()">طباعة / حفظ PDF</button>
</div>

<div class="sheet">
  <div class="letterhead">
    <div>
      <div class="kingdom">المملكة العربية السعودية — وزارة التعليم</div>
      <div class="university">جامعة جدة</div>
      <div class="department"><?= h($orgLine) ?></div>
    </div>
    <?php if ($logoUrl) { ?>
      <div class="logo"><img src="<?= h($logoUrl) ?>" alt="<?= h($siteName) ?>"></div>
    <?php } ?>
    <div class="english">
      <div>Kingdom of Saudi Arabia — Ministry of Education</div>
      <div class="university-en">University of Jeddah</div>
      <div>Administration of Labs &amp; Educational Media</div>
    </div>
  </div>

  <div class="ref-line">
    <div><strong>الرقم المرجعي:</strong> <span dir="ltr"><?= h($reportRef) ?></span></div>
    <div><strong>التاريخ:</strong> <?= h($issueDate) ?></div>
  </div>

  <?php if ($subject !== ''): ?>
    <div class="subject">الموضوع: <span><?= h($subject) ?></span></div>
  <?php endif; ?>

  <?php if (!empty($metaParts)): ?>
    <div class="meta-line"><?= implode(' &nbsp;|&nbsp; ', array_map('h', $metaParts)) ?></div>
  <?php endif; ?>

  <div class="greeting">السلام عليكم ورحمة الله وبركاته</div>

  <div class="body">
    <?php foreach ($paragraphs as $paragraph): ?>
      <p><?= nl2br(h(trim($paragraph))) ?></p>
    <?php endforeach; ?>
  </div>

  <?php if (!empty($placesByCampus)): ?>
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

  <?php if ($workDetails !== ''): ?>
    <div class="scope">
      <div class="scope-title">تفاصيل العمل:</div>
      <p><?= nl2br(h($workDetails)) ?></p>
    </div>
  <?php endif; ?>

  <?php if (!empty($selectedTickets)): ?>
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
          <li><?= h($snapshotTicket['subject'] ?? '') ?><?php if (!empty($ticketMeta)): ?> (<?= h(implode(' — ', $ticketMeta)) ?>)<?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <?php if (!empty($photos)): ?>
    <div class="photos<?= count((array)$photos) === 1 ? ' single' : '' ?>">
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

  <?php if (!empty($teamList)): ?>
    <div class="team">
      <div class="team-title">فريق العمل:</div>
      <ul>
        <?php foreach ($teamList as $memberName): ?>
          <li>* <?= h($memberName) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <div class="sheet-footer">
    جامعة جدة — إدارة المعامل والوسائل التعليمية<?php if ($siteName !== ''): ?> &nbsp;|&nbsp; <?= h($siteName) ?><?php endif; ?>
  </div>
</div>

</body>
</html>
