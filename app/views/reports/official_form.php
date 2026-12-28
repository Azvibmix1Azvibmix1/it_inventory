<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$report    = $data['report'] ?? null;
$isEdit    = !empty($report);
$photos    = $data['photos'] ?? [];
$campuses  = $data['campuses'] ?? [];
$labs      = $data['labs'] ?? [];
$classrooms = $data['classrooms'] ?? [];
$places = $data['places'] ?? [];
$users     = $data['users'] ?? [];
$types     = $data['types'] ?? [];
$templates = $data['templates'] ?? [];
$oldInput  = is_array($data['oldInput'] ?? null) ? $data['oldInput'] : [];
$hasOldInput = !empty($oldInput);
$uploadLimits = is_array($data['uploadLimits'] ?? null) ? $data['uploadLimits'] : [];
$clearDraft = !empty($data['clearDraft']);

$field = function ($name, $default = '') use ($report) {
    if (!$report) {
        return $default;
    }
    $value = is_array($report) ? ($report[$name] ?? null) : ($report->$name ?? null);
    return ($value === null || $value === '') ? $default : $value;
};

// عند خطأ خادم: المدخلات المرسلة تتقدم على المحفوظة حتى لا يضيع تعب المستخدم
if ($hasOldInput) {
    $reportField = $field;
    $field = function ($name, $default = '') use ($oldInput, $reportField) {
        $oldKey = $name === 'labs' ? (array_key_exists('work_details', $oldInput) ? 'work_details' : 'labs') : $name;
        if (array_key_exists($oldKey, $oldInput) && !is_array($oldInput[$oldKey])) {
            return $oldInput[$oldKey];
        }
        return $reportField($name, $default);
    };
}

$selectedCampuses = $field('campuses_list', []);
$selectedCampuses = is_array($selectedCampuses) ? array_map('strval', $selectedCampuses) : [];
$campusNames      = array_map('strval', (array)$campuses);
$extraCampuses    = array_values(array_diff($selectedCampuses, $campusNames));
$campusesExtraValue = implode('، ', $extraCampuses);
if ($hasOldInput) {
    $selectedCampuses = array_map('strval', (array)($oldInput['campuses'] ?? []));
    $campusesExtraValue = (string)($oldInput['campuses_extra'] ?? '');
}
$manualCampuses = [];
if ($hasOldInput && isset($oldInput['manual_campuses_json'])) {
    $decodedManual = json_decode((string)$oldInput['manual_campuses_json'], true);
    $manualCampuses = is_array($decodedManual) ? array_values(array_map('strval', $decodedManual)) : [];
}

// المعامل المسجلة مجمعة بالمقر + لقطة المحفوظة بالتقرير (للتحديد المسبق عند التعديل)
$selectedLabs = $field('selected_labs_list', []);
$selectedLabs = is_array($selectedLabs) ? $selectedLabs : [];
$selectedLabIds = [];
foreach ($selectedLabs as $snapshotLab) {
    $snapshotLab = (array)$snapshotLab;
    if ((int)($snapshotLab['id'] ?? 0) > 0) {
        $selectedLabIds[] = (int)$snapshotLab['id'];
    }
}
if ($hasOldInput && array_key_exists('selected_lab_ids', $oldInput)) {
    $selectedLabIds = array_values(array_unique(array_filter(
        array_map('intval', (array)$oldInput['selected_lab_ids']),
        fn($labId) => $labId > 0
    )));
}
$labsByCampus = [];
$knownLabIds = [];
foreach ((array)$labs as $lab) {
    $lab = (array)$lab;
    $labId = (int)($lab['id'] ?? 0);
    $labName = trim((string)($lab['name'] ?? ''));
    if ($labId <= 0 || $labName === '') {
        continue;
    }
    $knownLabIds[] = $labId;
    $labsByCampus[trim((string)($lab['campus'] ?? ''))][] = [
        'id' => $labId,
        'name' => $labName,
        'campus' => trim((string)($lab['campus'] ?? '')),
        'devices_total' => max(0, (int)($lab['devices_total'] ?? 0)),
        'missing' => false,
    ];
}
// معمل محفوظ بالتقرير ولم يعد موجوداً: يظهر من اللقطة حتى لا يضيع عند الحفظ
foreach ($selectedLabs as $snapshotLab) {
    $snapshotLab = (array)$snapshotLab;
    $snapshotId = (int)($snapshotLab['id'] ?? 0);
    $snapshotName = trim((string)($snapshotLab['name'] ?? ''));
    if ($snapshotId <= 0 || $snapshotName === '' || in_array($snapshotId, $knownLabIds, true)) {
        continue;
    }
    $snapshotCampus = trim((string)($snapshotLab['campus'] ?? ''));
    $labsByCampus[$snapshotCampus][] = [
        'id' => $snapshotId,
        'name' => $snapshotName,
        'campus' => $snapshotCampus,
        'devices_total' => max(0, (int)($snapshotLab['devices_total'] ?? 0)),
        'missing' => true,
    ];
}

// القاعات المسجلة مجمعة بالمقر + لقطة المحفوظة بالتقرير (للتحديد المسبق عند التعديل)
$selectedClassrooms = $field('selected_classrooms_list', []);
$selectedClassrooms = is_array($selectedClassrooms) ? $selectedClassrooms : [];
$selectedClassroomIds = [];
foreach ($selectedClassrooms as $snapshotRoom) {
    $snapshotRoom = (array)$snapshotRoom;
    if ((int)($snapshotRoom['id'] ?? 0) > 0) {
        $selectedClassroomIds[] = (int)$snapshotRoom['id'];
    }
}
if ($hasOldInput && array_key_exists('selected_classroom_ids', $oldInput)) {
    $selectedClassroomIds = array_values(array_unique(array_filter(
        array_map('intval', (array)$oldInput['selected_classroom_ids']),
        fn($classroomId) => $classroomId > 0
    )));
}
$classroomsByCampus = [];
$knownClassroomIds = [];
foreach ((array)$classrooms as $room) {
    $room = (array)$room;
    $roomId = (int)($room['id'] ?? 0);
    $roomName = trim((string)($room['name'] ?? ''));
    if ($roomId <= 0 || $roomName === '') {
        continue;
    }
    $knownClassroomIds[] = $roomId;
    $classroomsByCampus[trim((string)($room['campus'] ?? ''))][] = [
        'id' => $roomId,
        'name' => $roomName,
        'campus' => trim((string)($room['campus'] ?? '')),
        'building' => trim((string)($room['building'] ?? '')),
        'capacity' => max(0, (int)($room['capacity'] ?? 0)),
        'readiness' => isset($room['readiness']) && is_numeric($room['readiness'])
            ? max(0, min(100, (int)$room['readiness'])) : null,
        'missing' => false,
    ];
}
// قاعة محفوظة بالتقرير ولم تعد موجودة/بالنطاق: تظهر من اللقطة حتى لا تضيع عند الحفظ
foreach ($selectedClassrooms as $snapshotRoom) {
    $snapshotRoom = (array)$snapshotRoom;
    $snapshotId = (int)($snapshotRoom['id'] ?? 0);
    $snapshotName = trim((string)($snapshotRoom['name'] ?? ''));
    if ($snapshotId <= 0 || $snapshotName === '' || in_array($snapshotId, $knownClassroomIds, true)) {
        continue;
    }
    $snapshotCampus = trim((string)($snapshotRoom['campus'] ?? ''));
    $classroomsByCampus[$snapshotCampus][] = [
        'id' => $snapshotId,
        'name' => $snapshotName,
        'campus' => $snapshotCampus,
        'building' => trim((string)($snapshotRoom['building'] ?? '')),
        'capacity' => max(0, (int)($snapshotRoom['capacity'] ?? 0)),
        'readiness' => isset($snapshotRoom['readiness']) && is_numeric($snapshotRoom['readiness'])
            ? max(0, min(100, (int)$snapshotRoom['readiness'])) : null,
        'missing' => true,
    ];
}

// المستودعات والمكاتب المختارة + لقطتها (نفس نمط القاعات، بدون جاهزية)
$selectedPlaces = $field('selected_warehouses_offices_list', []);
$selectedPlaces = is_array($selectedPlaces) ? $selectedPlaces : [];
$selectedPlaceIds = [];
foreach ($selectedPlaces as $snapshotPlace) {
    $snapshotPlace = (array)$snapshotPlace;
    if ((int)($snapshotPlace['id'] ?? 0) > 0) {
        $selectedPlaceIds[] = (int)$snapshotPlace['id'];
    }
}
if ($hasOldInput && array_key_exists('selected_warehouse_office_ids', $oldInput)) {
    $selectedPlaceIds = array_values(array_unique(array_filter(
        array_map('intval', (array)$oldInput['selected_warehouse_office_ids']),
        fn($placeId) => $placeId > 0
    )));
}
$placesByCampus = [];
$knownPlaceIds = [];
foreach ((array)$places as $place) {
    $place = (array)$place;
    $placeId = (int)($place['id'] ?? 0);
    $placeName = trim((string)($place['name'] ?? ''));
    $placeType = (string)($place['place_type'] ?? '');
    if ($placeId <= 0 || $placeName === '' || !in_array($placeType, ['warehouse', 'office'], true)) {
        continue;
    }
    $knownPlaceIds[] = $placeId;
    $placesByCampus[trim((string)($place['campus'] ?? ''))][] = [
        'id' => $placeId, 'name' => $placeName,
        'campus' => trim((string)($place['campus'] ?? '')),
        'building' => trim((string)($place['building'] ?? '')),
        'place_type' => $placeType,
        'capacity' => max(0, (int)($place['capacity'] ?? 0)),
        'items_total' => max(0, (int)($place['items_total'] ?? 0)),
        'missing' => false,
    ];
}
foreach ($selectedPlaces as $snapshotPlace) {
    $snapshotPlace = (array)$snapshotPlace;
    $snapshotId = (int)($snapshotPlace['id'] ?? 0);
    $snapshotName = trim((string)($snapshotPlace['name'] ?? ''));
    $snapshotType = (string)($snapshotPlace['place_type'] ?? $snapshotPlace['type'] ?? '');
    if ($snapshotId <= 0 || $snapshotName === '' || in_array($snapshotId, $knownPlaceIds, true)
        || !in_array($snapshotType, ['warehouse', 'office'], true)) {
        continue;
    }
    $snapshotCampus = trim((string)($snapshotPlace['campus'] ?? ''));
    $placesByCampus[$snapshotCampus][] = [
        'id' => $snapshotId, 'name' => $snapshotName, 'campus' => $snapshotCampus,
        'building' => trim((string)($snapshotPlace['building'] ?? '')),
        'place_type' => $snapshotType,
        'capacity' => max(0, (int)($snapshotPlace['capacity'] ?? 0)),
        'items_total' => max(0, (int)($snapshotPlace['items_total'] ?? 0)),
        'missing' => true,
    ];
}

$teamList  = $field('team_list', []);
$teamList  = is_array($teamList) ? array_map('strval', $teamList) : [];
$userNames = [];
foreach ((array)$users as $u) {
    $uArr = (array)$u;
    $userNames[] = (string)($uArr['name'] ?? '');
}
$extraTeam = array_values(array_diff($teamList, $userNames));
if ($hasOldInput) {
    $oldTeamUserIds = array_map('intval', (array)($oldInput['team_users'] ?? []));
    $teamList = [];
    foreach ((array)$users as $u) {
        $uArr = (array)$u;
        if (in_array((int)($uArr['id'] ?? 0), $oldTeamUserIds, true)) {
            $teamList[] = (string)($uArr['name'] ?? '');
        }
    }
    $extraTeam = array_values(array_filter(array_map(
        'trim',
        preg_split('/\r\n|\r|\n/', (string)($oldInput['team_extra'] ?? '')) ?: []
    ), fn($name) => $name !== ''));
    $teamList = array_values(array_unique(array_merge($teamList, $extraTeam)));
}
$oldPhotoCaptions = $hasOldInput ? array_values((array)($oldInput['photo_captions'] ?? [])) : [];
$oldExistingCaptions = $hasOldInput ? (array)($oldInput['caption'] ?? []) : [];
$oldExistingOrders = $hasOldInput ? (array)($oldInput['photo_order'] ?? []) : [];
$oldDeletePhotoIds = $hasOldInput ? array_map('intval', (array)($oldInput['delete_photo'] ?? [])) : [];

// البلاغات القابلة للسحب (اللي خلصت) + اللي حدّدها من صفحة التقارير
// (ممكن تكون لسه مفتوحة) + تعبئة التحويل من قائمة البلاغات
$completedTickets = is_array($data['completedTickets'] ?? null) ? $data['completedTickets'] : [];
$extraSelectedTickets = [];
foreach (['selectedTickets', 'prefillTickets', 'ticketRows'] as $extraKey) {
    if (is_array($data[$extraKey] ?? null)) {
        $extraSelectedTickets = array_merge($extraSelectedTickets, $data[$extraKey]);
    }
}
$prefill = (!$isEdit && !$hasOldInput && is_array($data['prefill'] ?? null)) ? $data['prefill'] : [];
$hasPrefill = !empty($prefill);
$formData = $field('form_data_list', []);
$formData = is_array($formData) ? $formData : [];
if ($hasOldInput) {
    // خطأ خادم: حقول النموذج المرسلة ترجع كما كتبها المستخدم
    $oldType = (string)($oldInput['type'] ?? '');
    foreach (['building','lab','request_no','manufacturer','model','quantity',
              'device_status','recommendation','description','exam_semester',
              'exam_type','exam_start','exam_end','branch','inspection_date','findings'] as $oldFormKey) {
        if (array_key_exists('form_' . $oldFormKey, $oldInput)) {
            $formData[$oldFormKey] = (string)$oldInput['form_' . $oldFormKey];
        }
    }
    $formData['entity'] = (string)($oldInput[$oldType === 'exams' ? 'form_entity_exams' : 'form_entity'] ?? ($formData['entity'] ?? ''));
    $formData['technician_name'] = (string)($oldInput[$oldType === 'exams' ? 'form_technician_name_exams' : 'form_technician_name'] ?? ($formData['technician_name'] ?? ''));
    $formData['admin_name'] = (string)($oldInput[$oldType === 'exams' ? 'form_admin_name_exams' : 'form_admin_name'] ?? ($formData['admin_name'] ?? ''));
    if (array_key_exists('signature_mode', $oldInput)) {
        $formData['signature_mode'] = (string)$oldInput['signature_mode'];
    }
    if (array_key_exists('signature_admin_user_id', $oldInput)) {
        $formData['signature_admin_user_id'] = (int)$oldInput['signature_admin_user_id'];
    }
    if (!empty($oldInput['signature_drawn_data']) && function_exists('signatureValidateDataUri')) {
        // الرسم المرسل قبل خطأ الخادم يرجع مع النموذج، ما يضيع
        $oldDrawn = signatureValidateDataUri((string)$oldInput['signature_drawn_data']);
        if ($oldDrawn !== '') {
            $formData['signature_drawn_data'] = $oldDrawn;
        }
    }
    if (array_key_exists('form_device_rows', $oldInput)) {
        $formData['device_rows'] = [];
        foreach (preg_split('/\r\n|\r|\n/', (string)$oldInput['form_device_rows']) ?: [] as $oldRowLine) {
            $oldRowParts = array_map('trim', explode('|', $oldRowLine));
            if (implode('', $oldRowParts) === '') continue;
            $formData['device_rows'][] = ['lab' => $oldRowParts[0] ?? '', 'quantity' => $oldRowParts[1] ?? '', 'model' => $oldRowParts[2] ?? ''];
        }
    }
}
$savedTickets = $field('selected_tickets_list', []);
$savedTickets = is_array($savedTickets) ? $savedTickets : [];
if ($hasOldInput && array_key_exists('selected_ticket_ids', $oldInput)) {
    $selectedTicketIds = array_values(array_unique(array_filter(
        array_map('intval', (array)$oldInput['selected_ticket_ids']),
        fn($ticketId) => $ticketId > 0
    )));
} elseif ($hasPrefill) {
    $selectedTicketIds = array_map('intval', (array)($prefill['ticket_ids'] ?? []));
} else {
    $selectedTicketIds = [];
    foreach ($savedTickets as $savedTicket) {
        $savedTicket = (array)$savedTicket;
        if ((int)($savedTicket['id'] ?? 0) > 0) {
            $selectedTicketIds[] = (int)$savedTicket['id'];
        }
    }
}
if ($hasPrefill) {
    $selectedCampuses = array_values(array_unique(array_merge(
        $selectedCampuses,
        array_map('strval', (array)($prefill['campuses'] ?? []))
    )));
    $extraCampuses = array_values(array_diff($selectedCampuses, $campusNames));
    $campusesExtraValue = implode('، ', $extraCampuses);
    $selectedLabIds = array_values(array_unique(array_merge(
        $selectedLabIds,
        array_map('intval', (array)($prefill['lab_ids'] ?? []))
    )));
    $selectedClassroomIds = array_values(array_unique(array_merge(
        $selectedClassroomIds,
        array_map('intval', (array)($prefill['classroom_ids'] ?? []))
    )));
    $selectedPlaceIds = array_values(array_unique(array_merge(
        $selectedPlaceIds,
        array_map('intval', (array)($prefill['warehouse_office_ids'] ?? []))
    )));
    $teamList = array_values(array_unique(array_merge(
        $teamList,
        array_map('strval', (array)($prefill['team'] ?? []))
    )));
    $extraTeam = array_values(array_diff($teamList, $userNames));
}
// صفوف عرض البلاغات: اللي خلصت + المحددة من التقارير + لقطة محفوظة لم تعد بالقائمة
$ticketRows = [];
$ticketStatusLabel = function (string $status, string $closedAt): string {
    $statMap = ['مفتوحة' => 'reports_status_open', 'جديدة' => 'reports_status_new', 'قيد المعالجة' => 'reports_status_progress', 'جاري الشغل عليها' => 'reports_status_progress', 'تم الحل' => 'reports_status_resolved', 'انحلّت' => 'reports_status_resolved', 'مغلقة' => 'reports_status_closed', 'مقفلة' => 'reports_status_closed', 'open' => 'reports_status_open', 'new' => 'reports_status_new', 'in progress' => 'reports_status_progress', 'in_progress' => 'reports_status_progress', 'resolved' => 'reports_status_resolved', 'closed' => 'reports_status_closed', 'escalated' => 'tickets_status_escalated', 'مصعّدة' => 'tickets_status_escalated', 'مصعّد لقسم ثاني' => 'tickets_status_escalated', 'مصعّد إلى قسم آخر' => 'tickets_status_escalated', 'مصعدة' => 'tickets_status_escalated', 'محال' => 'tickets_status_escalated', 'محالة' => 'tickets_status_escalated', 'محال إلى قسم آخر' => 'tickets_status_escalated'];
    $key = $statMap[mb_strtolower(trim($status))] ?? null;
    if ($key !== null) {
        return t($key);
    }
    if (trim($status) !== '') {
        return trim($status);
    }
    // قائمة اللي خلصت القديمة ما فيها حالة: تاريخ الإغلاق يكفي
    return $closedAt !== '' ? t('reports_status_closed_filter') : '';
};
$knownTicketIds = [];
$formatTicketPlaces = function ($places): string {
    $labels = [];
    foreach ((array)$places as $place) {
        $place = (array)$place;
        $placeName = trim((string)($place['name'] ?? ''));
        $placeCampus = trim((string)($place['campus'] ?? ''));
        if ($placeName !== '') {
            $labels[] = $placeCampus !== '' ? $placeCampus . ' — ' . $placeName : $placeName;
        }
    }
    return implode('، ', $labels);
};
foreach (array_merge($completedTickets, $extraSelectedTickets) as $ticketRow) {
    $ticketRow = (array)$ticketRow;
    $ticketId = (int)($ticketRow['ticket_id'] ?? $ticketRow['id'] ?? 0);
    if ($ticketId <= 0 || in_array($ticketId, $knownTicketIds, true)
        || trim((string)($ticketRow['subject'] ?? '')) === '') {
        continue;
    }
    $knownTicketIds[] = $ticketId;
    $closedAt = (string)($ticketRow['closed_at'] ?? '');
    $statusRaw = (string)($ticketRow['status_raw'] ?? $ticketRow['status'] ?? '');
    $ticketRows[] = [
        'id' => $ticketId,
        'ticket_no' => (string)($ticketRow['ticket_no'] ?? ''),
        'subject' => renamedTicketSubject((string)$ticketRow['subject']),
        'status' => $statusRaw,
        'status_label' => $ticketStatusLabel($statusRaw, $closedAt),
        'created_at' => (string)($ticketRow['created_at'] ?? $ticketRow['date'] ?? ''),
        'closed_at' => $closedAt,
        'places_text' => trim((string)($ticketRow['places_text'] ?? '')) !== ''
            ? (string)$ticketRow['places_text']
            : $formatTicketPlaces($ticketRow['places'] ?? []),
        'assignee' => (string)($ticketRow['assignee'] ?? ''),
        'attachment_count' => (int)($ticketRow['attachment_count'] ?? 0),
        'snapshot' => false,
    ];
}
foreach ($savedTickets as $savedTicket) {
    $savedTicket = (array)$savedTicket;
    $ticketId = (int)($savedTicket['id'] ?? 0);
    if ($ticketId <= 0 || in_array($ticketId, $knownTicketIds, true)
        || trim((string)($savedTicket['subject'] ?? '')) === '') {
        continue;
    }
    $knownTicketIds[] = $ticketId;
    $savedClosedAt = (string)($savedTicket['closed_at'] ?? '');
    $savedStatusRaw = (string)($savedTicket['status_raw'] ?? $savedTicket['status'] ?? '');
    $ticketRows[] = [
        'id' => $ticketId,
        'ticket_no' => (string)($savedTicket['ticket_no'] ?? ''),
        'subject' => renamedTicketSubject((string)$savedTicket['subject']),
        'status' => $savedStatusRaw,
        'status_label' => $ticketStatusLabel($savedStatusRaw, $savedClosedAt),
        'created_at' => (string)($savedTicket['created_at'] ?? $savedTicket['date'] ?? ''),
        'closed_at' => $savedClosedAt,
        'places_text' => trim((string)($savedTicket['places_text'] ?? '')) !== ''
            ? (string)$savedTicket['places_text']
            : $formatTicketPlaces($savedTicket['places'] ?? []),
        'assignee' => (string)($savedTicket['assignee'] ?? ''),
        'attachment_count' => 0,
        'snapshot' => true,
    ];
}

// تحديد محفوظ/راجع من خطأ وما ظهر بالقائمة: صف قابل لإلغاء التحديد
// حتى ما يضيع بصمت ولا يعلق المستخدم فوق حد 500 بدون طريقة تقليل
foreach ($selectedTicketIds as $selectedTicketId) {
    $selectedTicketId = (int)$selectedTicketId;
    if ($selectedTicketId <= 0 || in_array($selectedTicketId, $knownTicketIds, true)) continue;
    $knownTicketIds[] = $selectedTicketId;
    $ticketRows[] = [
        'id' => $selectedTicketId, 'ticket_no' => '', 'subject' => '#' . $selectedTicketId,
        'status' => '', 'status_label' => '', 'created_at' => '', 'closed_at' => '',
        'places_text' => '', 'assignee' => '', 'attachment_count' => 0, 'snapshot' => true,
    ];
}

$wizardSteps = [
    1 => ['label' => t('official_wizard_step_basic'), 'icon' => 'bi-info-circle'],
    2 => ['label' => t('official_wizard_step_scope'), 'icon' => 'bi-geo-alt'],
    3 => ['label' => t('official_wizard_step_body'), 'icon' => 'bi-pencil-square'],
    4 => ['label' => t('official_wizard_step_photos_team'), 'icon' => 'bi-images'],
    5 => ['label' => t('official_wizard_step_preview'), 'icon' => 'bi-eye'],
];
$previewLogoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null;
$previewSiteName = function_exists('siteName') ? trim((string)siteName()) : '';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
  <h4 class="fw-bold mb-0">
    <i class="bi bi-file-earmark-text text-primary ms-1"></i>
    <?= $isEdit ? t('official_edit_title') : t('official_create') ?>
  </h4>
  <a href="<?= url('reports/official') ?>" class="btn btn-light border" style="border-radius: 12px;">
    <i class="bi bi-arrow-right me-1"></i> <?= t('official_back') ?>
  </a>
</div>

<?php if (function_exists('flash')) { flash('official_msg'); flash('access_denied'); } ?>
<?php if ($hasOldInput): ?>
  <div class="alert alert-warning" role="alert"><?= h(t('official_old_input_restored')) ?></div>
<?php endif; ?>
<?php if ($hasPrefill): ?>
  <div class="alert alert-info" role="alert"><?= h(t('official_tickets_prefill_notice', ['count' => count($selectedTicketIds)])) ?></div>
<?php endif; ?>

<?php
  $approvalState = '';
  $approvalApproverId = (int)($formData['signature_admin_user_id'] ?? 0);
  if ($isEdit && $approvalApproverId > 0) {
      $approvalState = class_exists('OfficialReport')
          ? OfficialReport::adminApprovalState($formData)
          : (string)($formData['signature_admin_status'] ?? '');
  }
  $approvalName = trim((string)($formData['signature_admin_name'] ?? ''));
  if ($approvalName === '' && $approvalApproverId > 0) {
      foreach ((array)$users as $approvalUser) {
          $approvalUserArr = (array)$approvalUser;
          if ((int)($approvalUserArr['id'] ?? 0) === $approvalApproverId) {
              $approvalName = (string)($approvalUserArr['name'] ?? '');
              break;
          }
      }
  }
  $approvalDecidedDate = substr((string)($formData['signature_admin_decided_at'] ?? ''), 0, 10);
  $approvalMine = $approvalState === 'pending'
      && $approvalApproverId === (int)($_SESSION['user_id'] ?? 0)
      && empty($_SESSION['impersonator']);
?>
<?php if ($approvalState !== ''): ?>
  <div class="alert <?= $approvalState === 'approved' ? 'alert-success' : ($approvalState === 'rejected' ? 'alert-danger' : 'alert-warning') ?>" role="alert">
    <div class="fw-bold">
      <i class="bi <?= $approvalState === 'approved' ? 'bi-patch-check' : ($approvalState === 'rejected' ? 'bi-x-octagon' : 'bi-hourglass-split') ?> ms-1"></i>
      <?= t('signature_approval_' . ($approvalState === 'approved' ? 'approved_state' : ($approvalState === 'rejected' ? 'rejected_state' : 'pending'))) ?>
    </div>
    <div class="small mt-1">
      <?php if ($approvalState === 'pending'): ?>
        <?= h(t('signature_approval_pending_hint', ['name' => $approvalName])) ?>
      <?php elseif ($approvalState === 'approved'): ?>
        <?= h(t('signature_approval_approved_hint', ['name' => $approvalName, 'date' => $approvalDecidedDate])) ?>
      <?php else: ?>
        <?= h(t('signature_approval_rejected_hint', [
            'name' => $approvalName,
            'date' => $approvalDecidedDate,
            'reason' => (string)($formData['signature_admin_reject_reason'] ?? ''),
        ])) ?>
      <?php endif; ?>
    </div>
    <?php if ($approvalMine): ?>
      <div class="small mt-2"><?= t('signature_approval_yours') ?></div>
      <form method="POST" action="<?= url('reports/official_approval_decision') ?>" class="mt-3">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" value="<?= (int)$field('id', 0) ?>">
        <div class="row g-2 align-items-end">
          <div class="col-md-6">
            <label class="form-label small fw-bold" for="officialApprovalRejectReason"><?= t('signature_approval_reject_reason') ?></label>
            <input type="text" name="reject_reason" id="officialApprovalRejectReason" class="form-control" maxlength="500">
          </div>
          <div class="col-md-6 d-flex flex-wrap gap-2">
            <button type="submit" name="decision" value="approve" class="btn btn-success"
                    onclick="return confirm(<?= h(json_encode(t('signature_approval_approve_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
              <i class="bi bi-patch-check ms-1"></i><?= t('signature_approval_approve') ?>
            </button>
            <button type="submit" name="decision" value="reject" class="btn btn-outline-danger">
              <i class="bi bi-x-octagon ms-1"></i><?= t('signature_approval_reject') ?>
            </button>
          </div>
        </div>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<form method="POST" action="<?= url('reports/official_save') ?>" enctype="multipart/form-data"
      id="officialReportForm" class="official-wizard" novalidate
      data-is-edit="<?= $isEdit ? '1' : '0' ?>"
      data-has-old-input="<?= $hasOldInput ? '1' : '0' ?>"
      data-has-prefill="<?= $hasPrefill ? '1' : '0' ?>"
      data-clear-draft="<?= $clearDraft ? '1' : '0' ?>"
      data-manual-campuses="<?= h(json_encode($manualCampuses, JSON_UNESCAPED_UNICODE)) ?>"
      data-max-photo-bytes="<?= (int)($uploadLimits['max_file_bytes'] ?? 5 * 1024 * 1024) ?>"
      data-max-photo-label="<?= h($uploadLimits['max_file_label'] ?? '5 MB') ?>"
      data-max-total-photo-bytes="<?= (int)($uploadLimits['max_total_photo_bytes'] ?? 0) ?>"
      data-max-total-label="<?= h($uploadLimits['max_total_label'] ?? '') ?>"
      data-max-photos="<?= (int)($uploadLimits['max_photos'] ?? 20) ?>"
      data-max-file-uploads="<?= (int)($uploadLimits['max_file_uploads'] ?? 0) ?>">
  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
  <input type="hidden" name="id" value="<?= (int)($report ? (is_array($report) ? ($report['id'] ?? 0) : ($report->id ?? 0)) : 0) ?>">
  <input type="hidden" name="manual_campuses_json" id="officialManualCampuses" value="<?= h(json_encode($manualCampuses, JSON_UNESCAPED_UNICODE)) ?>">
  <noscript>
    <style>
      .official-wizard-head, #officialWizardPrevious, #officialWizardNext { display: none !important; }
      .official-wizard-panel[hidden] { display: block !important; }
      #officialWizardSave[hidden] { display: inline-flex !important; }
    </style>
  </noscript>

  <div class="cardx official-wizard-head p-3 p-md-4 mb-3">
    <ol class="official-wizard-steps" aria-label="<?= h(t('official_title')) ?>">
      <?php foreach ($wizardSteps as $stepNumber => $step): ?>
        <li>
          <button type="button" class="official-wizard-step<?= $stepNumber === 1 ? ' is-active' : '' ?>"
                  data-wizard-step="<?= $stepNumber ?>"
                  aria-current="<?= $stepNumber === 1 ? 'step' : 'false' ?>"
                  aria-label="<?= h($step['label']) ?>">
            <span class="official-wizard-step-number" aria-hidden="true">
              <span class="official-wizard-step-digit"><?= $stepNumber ?></span>
              <i class="bi bi-check-lg official-wizard-step-check"></i>
            </span>
            <span class="official-wizard-step-icon" aria-hidden="true"><i class="bi <?= h($step['icon']) ?>"></i></span>
            <span class="official-wizard-step-label"><?= h($step['label']) ?></span>
          </button>
        </li>
      <?php endforeach; ?>
    </ol>
    <div class="official-wizard-progress-row">
      <span id="officialWizardProgressText" class="official-wizard-progress-text"></span>
      <div class="official-wizard-progress" role="progressbar" aria-valuemin="1" aria-valuemax="5"
           aria-valuenow="1" id="officialWizardProgress">
        <span id="officialWizardProgressBar"></span>
      </div>
    </div>
    <div id="officialWizardDraftNotice" class="alert alert-info official-wizard-notice" hidden>
      <span><?= t('official_wizard_draft_restored') ?></span>
      <button type="button" id="officialWizardDiscardDraft" class="btn btn-sm btn-outline-primary">
        <?= t('official_wizard_draft_discard') ?>
      </button>
    </div>
    <div id="officialWizardAlert" class="alert official-wizard-notice" role="alert" hidden></div>
  </div>

  <!-- البيانات الأساسية -->
  <div class="cardx p-4 mb-3 official-wizard-panel" data-wizard-panel="1">
    <h5 class="fw-bold mb-3"><i class="bi bi-info-circle text-primary ms-1"></i> <?= t('official_section_basic') ?></h5>
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialType"><?= t('official_type') ?></label>
        <select name="type" id="officialType" class="form-select">
          <?php foreach ($types as $typeKey => $typeLangKey): ?>
            <option value="<?= h($typeKey) ?>" <?= ((string)$field('type', (string)($prefill['type'] ?? 'software')) === (string)$typeKey) ? 'selected' : '' ?>>
              <?= h(t($typeLangKey)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-8">
        <label class="form-label small fw-bold" for="officialSubject"><?= t('official_subject') ?> <span class="text-danger">*</span></label>
        <input type="text" name="subject" id="officialSubject" class="form-control" required
               placeholder="<?= h(t('official_subject_placeholder')) ?>"
               value="<?= h($field('subject', (string)($prefill['subject'] ?? ''))) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialSemester"><?= t('official_semester') ?></label>
        <input type="text" name="semester" id="officialSemester" class="form-control"
               placeholder="<?= h(t('official_semester_placeholder')) ?>"
               value="<?= h($field('semester')) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialDateFrom"><?= t('reports_date_from') ?></label>
        <input type="date" name="date_from" id="officialDateFrom" class="form-control" value="<?= h($field('date_from', (string)($prefill['date_from'] ?? ''))) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialDateTo"><?= t('reports_date_to') ?></label>
        <input type="date" name="date_to" id="officialDateTo" class="form-control" value="<?= h($field('date_to', (string)($prefill['date_to'] ?? ''))) ?>">
      </div>

      <div class="col-12">
        <label class="form-label small fw-bold" for="officialOrgLine"><?= t('official_org_line') ?></label>
        <input type="text" name="org_line" id="officialOrgLine" class="form-control"
               value="<?= h($field('org_line', 'إدارة المعامل والوسائل التعليمية')) ?>">
      </div>
    </div>
  </div>

  <!-- نطاق العمل -->
  <div class="cardx p-4 mb-3 official-wizard-panel" data-wizard-panel="2" hidden>
    <h5 class="fw-bold mb-3"><i class="bi bi-geo-alt text-primary ms-1"></i> <?= t('official_section_scope') ?></h5>

    <label class="form-label small fw-bold"><?= t('official_campuses') ?></label>
    <?php if (empty($campusNames)): ?>
      <div class="text-muted small mb-3"><?= t('official_no_campuses') ?></div>
    <?php else: ?>
      <div class="row g-2 mb-3" style="max-height: 180px; overflow-y: auto;">
        <?php foreach ($campusNames as $index => $campusName): ?>
          <div class="col-md-4 col-sm-6">
            <div class="form-check">
              <input class="form-check-input campus-check" type="checkbox" name="campuses[]"
                     id="campusCheck<?= (int)$index ?>" value="<?= h($campusName) ?>"
                     <?= in_array($campusName, $selectedCampuses, true) ? 'checked' : '' ?>>
              <label class="form-check-label" for="campusCheck<?= (int)$index ?>"><?= h($campusName) ?></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="row g-3">
      <div class="col-12">
        <label class="form-label small fw-bold" for="officialCampusesExtra"><?= t('official_campuses_extra') ?></label>
        <input type="text" name="campuses_extra" id="officialCampusesExtra" class="form-control"
               placeholder="<?= h(t('official_campuses_extra_placeholder')) ?>"
               value="<?= h($campusesExtraValue) ?>">
      </div>

      <div class="col-12">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <label class="form-label small fw-bold mb-0" for="officialLabsSearch"><?= t('official_labs') ?></label>
          <span class="badge bg-primary-subtle text-primary-emphasis" id="officialLabsCount"></span>
        </div>
        <div class="form-text mb-2"><?= t('official_labs_hint') ?></div>
        <?php if (empty($labsByCampus)): ?>
          <div class="text-muted small mb-3"><?= t('official_no_labs') ?></div>
        <?php else: ?>
          <div class="labs-picker" id="officialLabsPickerWrap">
            <div class="labs-picker-search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input type="search" id="officialLabsSearch" class="form-control"
                     placeholder="<?= h(t('official_labs_placeholder')) ?>" autocomplete="off">
            </div>
            <div class="labs-picker-summary" id="officialLabsSummary">
              <div class="labs-picker-summary-main">
                <span class="labs-picker-summary-text" id="officialLabsSummaryText"></span>
                <div id="officialLabsChips" class="labs-picker-chips"></div>
              </div>
              <button type="button" class="btn btn-sm btn-outline-secondary labs-picker-clear" id="officialLabsClear">
                <i class="bi bi-x-lg" aria-hidden="true"></i> <?= t('official_labs_clear_all') ?>
              </button>
            </div>
            <div id="officialLabsPicker" class="labs-picker-list">
            <?php $campusIndex = 0; ?>
            <?php foreach ($labsByCampus as $campusName => $campusLabs): ?>
              <?php
                $campusIndex++;
                $campusSelected = 0;
                foreach ($campusLabs as $cl) {
                    if (in_array((int)$cl['id'], $selectedLabIds, true)) { $campusSelected++; }
                }
                $campusOpen = $campusSelected > 0;
              ?>
              <section class="official-lab-campus labs-campus<?= $campusOpen ? ' is-open' : '' ?>" data-campus="<?= h($campusName) ?>">
                <div class="labs-campus-head">
                  <button type="button" class="labs-campus-toggle" aria-expanded="<?= $campusOpen ? 'true' : 'false' ?>"
                          aria-controls="labsCampusBody<?= $campusIndex ?>">
                    <i class="bi bi-chevron-down labs-campus-chevron" aria-hidden="true"></i>
                    <i class="bi bi-building labs-campus-icon" aria-hidden="true"></i>
                    <span class="labs-campus-name"><?= h($campusName !== '' ? $campusName : '—') ?></span>
                    <span class="labs-campus-count"><?= h(str_replace('{count}', (string)count($campusLabs), t('official_labs_campus_count'))) ?></span>
                    <span class="labs-campus-selected" data-selected-badge<?= $campusSelected ? '' : ' hidden' ?>><?= h(str_replace('{count}', (string)$campusSelected, t('official_labs_campus_selected'))) ?></span>
                  </button>
                  <label class="labs-select-all">
                    <input class="form-check-input official-lab-select-all" type="checkbox">
                    <span><?= t('official_labs_select_all') ?></span>
                  </label>
                </div>
                <div class="labs-campus-body" id="labsCampusBody<?= $campusIndex ?>"<?= $campusOpen ? '' : ' hidden' ?>>
                  <div class="labs-grid">
                  <?php foreach ($campusLabs as $lab): ?>
                    <?php $labChecked = in_array((int)$lab['id'], $selectedLabIds, true); ?>
                    <label class="official-lab-item lab-card<?= $labChecked ? ' is-selected' : '' ?>"
                           data-search="<?= h(mb_strtolower($lab['campus'] . ' ' . $lab['name'])) ?>">
                      <input class="form-check-input official-lab-check" type="checkbox" name="selected_lab_ids[]"
                             id="officialLab<?= (int)$lab['id'] ?>" value="<?= (int)$lab['id'] ?>"
                             data-name="<?= h($lab['name']) ?>" data-campus="<?= h($lab['campus']) ?>"
                             data-devices="<?= (int)$lab['devices_total'] ?>"
                             <?= $labChecked ? 'checked' : '' ?>>
                      <span class="lab-card-main">
                        <span class="lab-card-name"><?= h($lab['name']) ?></span>
                        <span class="lab-card-meta">
                          <i class="bi bi-pc-display" aria-hidden="true"></i>
                          <?= h(str_replace('{count}', (string)(int)$lab['devices_total'], t('official_lab_devices'))) ?>
                          <?php if (!empty($lab['missing'])): ?>
                            <span class="lab-card-snapshot"><?= t('official_lab_saved_snapshot') ?></span>
                          <?php endif; ?>
                        </span>
                      </span>
                      <span class="lab-card-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
                    </label>
                  <?php endforeach; ?>
                  </div>
                </div>
              </section>
            <?php endforeach; ?>
            <div id="officialLabsNoMatch" class="labs-picker-empty" hidden>
              <i class="bi bi-search" aria-hidden="true"></i>
              <span><?= t('official_no_matching_labs') ?></span>
            </div>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div class="col-12">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <label class="form-label small fw-bold mb-0" for="officialClassroomsSearch"><?= t('official_classrooms') ?></label>
          <span class="badge bg-primary-subtle text-primary-emphasis" id="officialClassroomsCount"></span>
        </div>
        <div class="form-text mb-2"><?= t('official_classrooms_hint') ?></div>
        <?php if (empty($classroomsByCampus)): ?>
          <div class="text-muted small mb-3"><?= t('official_no_classrooms') ?></div>
        <?php else: ?>
          <div class="labs-picker" id="officialClassroomsPickerWrap">
            <div class="labs-picker-search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input type="search" id="officialClassroomsSearch" class="form-control"
                     placeholder="<?= h(t('official_classrooms_placeholder')) ?>" autocomplete="off">
            </div>
            <div class="labs-picker-summary" id="officialClassroomsSummary">
              <div class="labs-picker-summary-main">
                <span class="labs-picker-summary-text" id="officialClassroomsSummaryText"></span>
                <div id="officialClassroomsChips" class="labs-picker-chips"></div>
              </div>
              <button type="button" class="btn btn-sm btn-outline-secondary labs-picker-clear" id="officialClassroomsClear">
                <i class="bi bi-x-lg" aria-hidden="true"></i> <?= t('official_labs_clear_all') ?>
              </button>
            </div>
            <div id="officialClassroomsPicker" class="labs-picker-list">
            <?php $roomCampusIndex = 0; ?>
            <?php foreach ($classroomsByCampus as $campusName => $campusRooms): ?>
              <?php
                $roomCampusIndex++;
                $roomCampusSelected = 0;
                foreach ($campusRooms as $cr) {
                    if (in_array((int)$cr['id'], $selectedClassroomIds, true)) { $roomCampusSelected++; }
                }
                $roomCampusOpen = $roomCampusSelected > 0;
              ?>
              <section class="official-classroom-campus labs-campus<?= $roomCampusOpen ? ' is-open' : '' ?>" data-campus="<?= h($campusName) ?>">
                <div class="labs-campus-head">
                  <button type="button" class="labs-campus-toggle" aria-expanded="<?= $roomCampusOpen ? 'true' : 'false' ?>"
                          aria-controls="classroomsCampusBody<?= $roomCampusIndex ?>">
                    <i class="bi bi-chevron-down labs-campus-chevron" aria-hidden="true"></i>
                    <i class="bi bi-door-open labs-campus-icon" aria-hidden="true"></i>
                    <span class="labs-campus-name"><?= h($campusName !== '' ? $campusName : '—') ?></span>
                    <span class="labs-campus-count"><?= h(str_replace('{count}', (string)count($campusRooms), t('official_classrooms_campus_count'))) ?></span>
                    <span class="labs-campus-selected" data-selected-badge<?= $roomCampusSelected ? '' : ' hidden' ?>><?= h(str_replace('{count}', (string)$roomCampusSelected, t('official_labs_campus_selected'))) ?></span>
                  </button>
                  <label class="labs-select-all">
                    <input class="form-check-input official-classroom-select-all" type="checkbox">
                    <span><?= t('official_labs_select_all') ?></span>
                  </label>
                </div>
                <div class="labs-campus-body" id="classroomsCampusBody<?= $roomCampusIndex ?>"<?= $roomCampusOpen ? '' : ' hidden' ?>>
                  <div class="labs-grid">
                  <?php foreach ($campusRooms as $room): ?>
                    <?php $roomChecked = in_array((int)$room['id'], $selectedClassroomIds, true); ?>
                    <label class="official-classroom-item lab-card<?= $roomChecked ? ' is-selected' : '' ?>"
                           data-search="<?= h(mb_strtolower($room['campus'] . ' ' . $room['building'] . ' ' . $room['name'])) ?>">
                      <input class="form-check-input official-classroom-check" type="checkbox" name="selected_classroom_ids[]"
                             id="officialClassroom<?= (int)$room['id'] ?>" value="<?= (int)$room['id'] ?>"
                             data-name="<?= h($room['name']) ?>" data-campus="<?= h($room['campus']) ?>"
                             data-building="<?= h($room['building']) ?>"
                             data-capacity="<?= (int)$room['capacity'] ?>"
                             data-readiness="<?= $room['readiness'] === null ? '' : (int)$room['readiness'] ?>"
                             <?= $roomChecked ? 'checked' : '' ?>>
                      <span class="lab-card-main">
                        <span class="lab-card-name"><?= h($room['building'] !== '' ? $room['building'] . ' - ' . $room['name'] : $room['name']) ?></span>
                        <span class="lab-card-meta">
                          <?php if ((int)$room['capacity'] > 0): ?>
                            <i class="bi bi-people" aria-hidden="true"></i>
                            <?= h(str_replace('{count}', (string)(int)$room['capacity'], t('classrooms_capacity_value'))) ?>
                          <?php endif; ?>
                          <?php if ($room['readiness'] !== null): ?>
                            <span><?= h(t('classrooms_readiness')) ?> <?= (int)$room['readiness'] ?>%</span>
                          <?php endif; ?>
                          <?php if (!empty($room['missing'])): ?>
                            <span class="lab-card-snapshot"><?= t('official_lab_saved_snapshot') ?></span>
                          <?php endif; ?>
                        </span>
                      </span>
                      <span class="lab-card-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
                    </label>
                  <?php endforeach; ?>
                  </div>
                </div>
              </section>
            <?php endforeach; ?>
            <div id="officialClassroomsNoMatch" class="labs-picker-empty" hidden>
              <i class="bi bi-search" aria-hidden="true"></i>
              <span><?= t('official_no_matching_classrooms') ?></span>
            </div>
            </div>
          </div>
        <?php endif; ?>
      </div>
      <div class="col-12">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <label class="form-label small fw-bold mb-0" for="officialPlacesSearch"><?= t('official_places') ?></label>
          <span class="badge bg-primary-subtle text-primary-emphasis" id="officialPlacesCount"></span>
        </div>
        <div class="form-text mb-2"><?= t('official_places_hint') ?></div>
        <?php if (empty($placesByCampus)): ?>
          <div class="text-muted small mb-3"><?= t('official_no_places') ?></div>
        <?php else: ?>
          <div class="labs-picker" id="officialPlacesPickerWrap">
            <div class="labs-picker-search">
              <i class="bi bi-search" aria-hidden="true"></i>
              <input type="search" id="officialPlacesSearch" class="form-control"
                     placeholder="<?= h(t('official_places_placeholder')) ?>" autocomplete="off">
            </div>
            <div class="labs-picker-summary" id="officialPlacesSummary">
              <div class="labs-picker-summary-main">
                <span class="labs-picker-summary-text" id="officialPlacesSummaryText"></span>
                <div id="officialPlacesChips" class="labs-picker-chips"></div>
              </div>
              <button type="button" class="btn btn-sm btn-outline-secondary labs-picker-clear" id="officialPlacesClear">
                <i class="bi bi-x-lg" aria-hidden="true"></i> <?= t('official_labs_clear_all') ?>
              </button>
            </div>
            <div id="officialPlacesPicker" class="labs-picker-list">
            <?php $placeCampusIndex = 0; ?>
            <?php foreach ($placesByCampus as $campusName => $campusPlaces): ?>
              <?php
                $placeCampusIndex++;
                $placeCampusSelected = 0;
                foreach ($campusPlaces as $pl) {
                    if (in_array((int)$pl['id'], $selectedPlaceIds, true)) { $placeCampusSelected++; }
                }
                $placeCampusOpen = $placeCampusSelected > 0;
              ?>
              <section class="official-place-campus labs-campus<?= $placeCampusOpen ? ' is-open' : '' ?>" data-campus="<?= h($campusName) ?>">
                <div class="labs-campus-head">
                  <button type="button" class="labs-campus-toggle" aria-expanded="<?= $placeCampusOpen ? 'true' : 'false' ?>"
                          aria-controls="placesCampusBody<?= $placeCampusIndex ?>">
                    <i class="bi bi-chevron-down labs-campus-chevron" aria-hidden="true"></i>
                    <i class="bi bi-box-seam labs-campus-icon" aria-hidden="true"></i>
                    <span class="labs-campus-name"><?= h($campusName !== '' ? $campusName : '—') ?></span>
                    <span class="labs-campus-count"><?= h(str_replace('{count}', (string)count($campusPlaces), t('official_places_campus_count'))) ?></span>
                    <span class="labs-campus-selected" data-selected-badge<?= $placeCampusSelected ? '' : ' hidden' ?>><?= h(str_replace('{count}', (string)$placeCampusSelected, t('official_labs_campus_selected'))) ?></span>
                  </button>
                  <label class="labs-select-all">
                    <input class="form-check-input official-place-select-all" type="checkbox">
                    <span><?= t('official_labs_select_all') ?></span>
                  </label>
                </div>
                <div class="labs-campus-body" id="placesCampusBody<?= $placeCampusIndex ?>"<?= $placeCampusOpen ? '' : ' hidden' ?>>
                  <div class="labs-grid">
                  <?php foreach ($campusPlaces as $place): ?>
                    <?php $placeChecked = in_array((int)$place['id'], $selectedPlaceIds, true); ?>
                    <label class="official-place-item lab-card<?= $placeChecked ? ' is-selected' : '' ?>"
                           data-search="<?= h(mb_strtolower($place['campus'] . ' ' . $place['building'] . ' ' . $place['name'] . ' ' . t('places_type_' . $place['place_type']))) ?>">
                      <input class="form-check-input official-place-check" type="checkbox" name="selected_warehouse_office_ids[]"
                             id="officialPlace<?= (int)$place['id'] ?>" value="<?= (int)$place['id'] ?>"
                             data-name="<?= h($place['name']) ?>" data-campus="<?= h($place['campus']) ?>"
                             data-building="<?= h($place['building']) ?>"
                             data-place-type="<?= h($place['place_type']) ?>"
                             data-type-label="<?= h(t('places_type_' . $place['place_type'])) ?>"
                             data-items="<?= (int)$place['items_total'] ?>"
                             <?= $placeChecked ? 'checked' : '' ?>>
                      <span class="lab-card-main">
                        <span class="lab-card-name"><?= h($place['building'] !== '' ? $place['building'] . ' - ' . $place['name'] : $place['name']) ?></span>
                        <span class="lab-card-meta">
                          <i class="bi <?= $place['place_type'] === 'office' ? 'bi-briefcase' : 'bi-box-seam' ?>" aria-hidden="true"></i>
                          <?= h(t('places_type_' . $place['place_type'])) ?>
                          <?php if (!empty($place['missing'])): ?>
                            <span class="lab-card-snapshot"><?= t('official_lab_saved_snapshot') ?></span>
                          <?php endif; ?>
                        </span>
                      </span>
                      <span class="lab-card-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
                    </label>
                  <?php endforeach; ?>
                  </div>
                </div>
              </section>
            <?php endforeach; ?>
            <div id="officialPlacesNoMatch" class="labs-picker-empty" hidden>
              <i class="bi bi-search" aria-hidden="true"></i>
              <span><?= t('official_no_matching_places') ?></span>
            </div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="official-wizard-panel" data-wizard-panel="3" hidden>

  <!-- البلاغات المسحوبة للتقرير -->
  <div class="cardx p-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
      <h5 class="fw-bold mb-0"><i class="bi bi-ticket-detailed text-primary ms-1"></i> <?= t('official_tickets_title') ?></h5>
      <span class="badge bg-primary-subtle text-primary-emphasis" id="officialTicketsCount"></span>
    </div>
    <div class="form-text mb-3"><?= t('official_tickets_hint') ?></div>

    <div class="row g-2 align-items-end mb-3">
      <div class="col-md-5">
        <label class="form-label small fw-bold" for="officialTicketsSearch"><?= t('official_tickets_search') ?></label>
        <input type="search" id="officialTicketsSearch" class="form-control"
               placeholder="<?= h(t('official_tickets_search_placeholder')) ?>" autocomplete="off">
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-bold" for="officialTicketsFrom"><?= t('reports_date_from') ?></label>
        <input type="date" id="officialTicketsFrom" class="form-control"
               value="<?= h($field('date_from', (string)($prefill['date_from'] ?? ''))) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label small fw-bold" for="officialTicketsTo"><?= t('reports_date_to') ?></label>
        <input type="date" id="officialTicketsTo" class="form-control"
               value="<?= h($field('date_to', (string)($prefill['date_to'] ?? ''))) ?>">
      </div>
      <div class="col-md-3 d-flex flex-wrap gap-2">
        <button type="button" id="officialTicketsPeriodBtn" class="btn btn-sm btn-outline-secondary">
          <?= t('official_tickets_period_report') ?>
        </button>
      </div>
    </div>

    <?php if (empty($ticketRows)): ?>
      <div class="text-muted small"><?= t('official_tickets_empty') ?></div>
    <?php else: ?>
      <div id="officialTicketsList" style="max-height: 340px; overflow-y: auto;">
        <?php foreach ($ticketRows as $ticketRow): ?>
          <?php
            $ticketChecked = in_array((int)$ticketRow['id'], $selectedTicketIds, true);
            $ticketDate = $ticketRow['closed_at'] !== '' ? $ticketRow['closed_at'] : $ticketRow['created_at'];
            $ticketDateLabel = $ticketRow['closed_at'] !== ''
                ? t('official_tickets_closed_at', ['date' => $ticketRow['closed_at']])
                : ($ticketRow['created_at'] !== ''
                    ? t('official_tickets_created_at', ['date' => $ticketRow['created_at']]) : '');
            $ticketSearch = mb_strtolower(trim(
                $ticketRow['ticket_no'] . ' ' . $ticketRow['subject'] . ' '
                . $ticketRow['places_text'] . ' ' . $ticketRow['assignee'] . ' '
                . $ticketRow['status'] . ' ' . $ticketRow['status_label'] . ' '
                . $ticketRow['created_at'] . ' ' . $ticketRow['closed_at']
            ));
          ?>
          <label class="d-flex gap-2 align-items-start border rounded-3 p-2 mb-2 official-ticket-item"
                 data-search="<?= h($ticketSearch) ?>">
            <input class="form-check-input official-ticket-check mt-1" type="checkbox"
                   name="selected_ticket_ids[]" value="<?= (int)$ticketRow['id'] ?>"
                   data-subject="<?= h($ticketRow['subject']) ?>"
                   data-places="<?= h($ticketRow['places_text']) ?>"
                   data-closed="<?= h($ticketDate) ?>"
                   data-status-label="<?= h($ticketRow['status_label']) ?>"
                   data-date-label="<?= h($ticketDateLabel) ?>"
                   data-assignee="<?= h($ticketRow['assignee']) ?>"
                   data-attachment-count="<?= (int)$ticketRow['attachment_count'] ?>"
                   <?= $ticketChecked ? 'checked' : '' ?>>
            <span class="flex-grow-1" style="min-width: 0;">
              <span class="fw-bold d-block"><?= h($ticketRow['subject']) ?></span>
              <span class="small text-muted d-block">
                <?php if ($ticketRow['ticket_no'] !== ''): ?><span dir="ltr"><?= h($ticketRow['ticket_no']) ?></span> · <?php endif; ?>
                <?php if ($ticketRow['status_label'] !== ''): ?><span class="badge bg-secondary-subtle text-secondary-emphasis"><?= h($ticketRow['status_label']) ?></span> · <?php endif; ?>
                <?php if ($ticketDateLabel !== ''): ?><?= h($ticketDateLabel) ?> · <?php endif; ?>
                <?php if ($ticketRow['places_text'] !== ''): ?><?= h($ticketRow['places_text']) ?> · <?php endif; ?>
                <?= h($ticketRow['assignee'] !== '' ? $ticketRow['assignee'] : t('official_tickets_unassigned')) ?>
                <?php if ((int)$ticketRow['attachment_count'] > 0): ?>
                  · <i class="bi bi-paperclip" aria-hidden="true"></i><?= (int)$ticketRow['attachment_count'] ?>
                <?php endif; ?>
                <?php if (!empty($ticketRow['snapshot'])): ?>
                  <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= t('official_tickets_snapshot') ?></span>
                <?php endif; ?>
              </span>
            </span>
          </label>
        <?php endforeach; ?>
        <div id="officialTicketsNoMatch" class="text-muted small py-2" hidden><?= t('official_tickets_no_match') ?></div>
      </div>
    <?php endif; ?>
  </div>

  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-clipboard-check text-primary ms-1"></i> <?= t('official_work_details') ?></h5>
    <div class="row g-3">
      <div class="col-12">
        <label class="visually-hidden" for="officialWorkDetails"><?= t('official_work_details') ?></label>
        <textarea name="work_details" id="officialWorkDetails" class="form-control" rows="3"
                  placeholder="<?= h(t('official_work_details_placeholder')) ?>"><?= h($field('labs', (string)($prefill['work_details'] ?? ''))) ?></textarea>
      </div>
    </div>
  </div>

  <!-- نموذج التقرير الفني -->
  <div class="cardx p-4 mb-3" id="officialTechnicalSection">
    <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-text text-primary ms-1"></i> <?= t('official_form_section') ?></h5>
    <div class="row g-3">
      <?php foreach ([
        ['form_entity','official_form_entity'],['form_building','official_form_building'],
        ['form_lab','official_form_lab'],['form_request_no','official_form_request_no'],
        ['form_manufacturer','official_form_manufacturer'],['form_model','official_form_model'],
        ['form_quantity','official_form_quantity'],['form_device_status','official_form_device_status'],
      ] as [$inputName,$labelKey]): $formKey = substr($inputName,5); ?>
      <div class="col-md-3 col-6">
        <label class="form-label small fw-bold" for="official<?= h($inputName) ?>"><?= t($labelKey) ?></label>
        <input type="text" name="<?= h($inputName) ?>" id="official<?= h($inputName) ?>" class="form-control"
               value="<?= h($formData[$formKey] ?? '') ?>">
      </div>
      <?php endforeach; ?>
      <div class="col-12">
        <label class="form-label small fw-bold d-block"><?= t('official_form_recommendation') ?></label>
        <?php foreach (['none'=>'official_form_rec_none','repair'=>'official_form_rec_repair','software'=>'official_form_rec_software','replace'=>'official_form_rec_replace'] as $recValue=>$recKey): ?>
        <label class="form-check form-check-inline">
          <input class="form-check-input" type="radio" name="form_recommendation" value="<?= h($recValue) ?>"
                 <?= (($formData['recommendation'] ?? '') === $recValue) ? 'checked' : '' ?>>
          <span class="form-check-label"><?= t($recKey) ?></span>
        </label>
        <?php endforeach; ?>
      </div>
      <div class="col-12">
        <label class="form-label small fw-bold" for="officialFormDeviceRows"><?= t('official_form_device_rows') ?></label>
        <textarea name="form_device_rows" id="officialFormDeviceRows" class="form-control" rows="2" placeholder="101 | 28 | Pro Desk"><?= h(implode("\n", array_map(fn($r) => trim(($r['lab'] ?? '') . ' | ' . ($r['quantity'] ?? '') . ' | ' . ($r['model'] ?? '')), (array)($formData['device_rows'] ?? [])))) ?></textarea>
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-bold" for="officialFormTechnicianName"><?= t('official_form_technician_name') ?></label>
        <input type="text" name="form_technician_name" id="officialFormTechnicianName" class="form-control" value="<?= h($formData['technician_name'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-bold" for="officialFormAdminName"><?= t('official_form_admin_name') ?></label>
        <input type="text" name="form_admin_name" id="officialFormAdminName" class="form-control" value="<?= h($formData['admin_name'] ?? '') ?>">
      </div>
      <div class="col-12">
        <label class="form-label small fw-bold" for="officialFormDescription"><?= t('official_form_description') ?></label>
        <textarea name="form_description" id="officialFormDescription" class="form-control" rows="3"><?= h($formData['description'] ?? '') ?></textarea>
      </div>
    </div>
  </div>


  <!-- نموذج تقرير سير الاختبارات -->
  <div class="cardx p-4 mb-3" id="officialExamsSection" hidden>
    <h5 class="fw-bold mb-3"><i class="bi bi-file-earmark-text text-primary ms-1"></i> <?= t('official_exams_section') ?></h5>
    <div class="row g-3">
      <div class="col-md-3 col-6">
        <label class="form-label small fw-bold" for="officialFormEntityExams"><?= t('official_form_entity') ?></label>
        <input type="text" name="form_entity_exams" id="officialFormEntityExams" class="form-control" value="<?= h($formData['entity'] ?? '') ?>">
      </div>
      <div class="col-md-3 col-6">
        <label class="form-label small fw-bold" for="officialExamSemester"><?= t('official_exams_semester') ?></label>
        <select name="form_exam_semester" id="officialExamSemester" class="form-select">
          <option value=""></option>
          <?php foreach (['first','second','summer'] as $sem): ?>
          <option value="<?= $sem ?>" <?= (($formData['exam_semester'] ?? '') === $sem) ? 'selected' : '' ?>><?= t('official_exams_semester_' . $sem) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3 col-6">
        <label class="form-label small fw-bold" for="officialExamStart"><?= t('official_exams_start') ?></label>
        <input type="date" name="form_exam_start" id="officialExamStart" class="form-control" value="<?= h($formData['exam_start'] ?? '') ?>">
      </div>
      <div class="col-md-3 col-6">
        <label class="form-label small fw-bold" for="officialExamEnd"><?= t('official_exams_end') ?></label>
        <input type="date" name="form_exam_end" id="officialExamEnd" class="form-control" value="<?= h($formData['exam_end'] ?? '') ?>">
      </div>
      <div class="col-12">
        <label class="form-label small fw-bold d-block"><?= t('official_exams_type') ?></label>
        <?php foreach (['periodic','midterm','final','alternative'] as $examType): ?>
        <label class="form-check form-check-inline">
          <input class="form-check-input" type="radio" name="form_exam_type" value="<?= $examType ?>" <?= (($formData['exam_type'] ?? '') === $examType) ? 'checked' : '' ?>>
          <span class="form-check-label"><?= t('official_exams_type_' . $examType) ?></span>
        </label>
        <?php endforeach; ?>
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-bold" for="officialExamTechnicianName"><?= t('official_form_technician_name') ?></label>
        <input type="text" name="form_technician_name_exams" id="officialExamTechnicianName" class="form-control" value="<?= h($formData['technician_name'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-bold" for="officialExamAdminName"><?= t('official_form_admin_name') ?></label>
        <input type="text" name="form_admin_name_exams" id="officialExamAdminName" class="form-control" value="<?= h($formData['admin_name'] ?? '') ?>">
      </div>
    </div>
  </div>

  <!-- تقرير فحص معمل -->
  <div class="cardx p-4 mb-3" id="officialInspectionSection" hidden>
    <h5 class="fw-bold mb-3"><i class="bi bi-clipboard-check text-primary ms-1"></i> <?= t('official_inspection_section') ?></h5>
    <div class="row g-3">
      <div class="col-md-4 col-6">
        <label class="form-label small fw-bold" for="officialFormBranch"><?= t('official_inspection_branch') ?></label>
        <input type="text" name="form_branch" id="officialFormBranch" class="form-control" value="<?= h($formData['branch'] ?? '') ?>">
      </div>
      <div class="col-md-4 col-6">
        <label class="form-label small fw-bold" for="officialInspectionDate"><?= t('official_inspection_date') ?></label>
        <input type="date" name="form_inspection_date" id="officialInspectionDate" class="form-control" value="<?= h($formData['inspection_date'] ?? '') ?>">
      </div>
      <div class="col-12">
        <label class="form-label small fw-bold" for="officialFormFindings"><?= t('official_inspection_findings') ?></label>
        <textarea name="form_findings" id="officialFormFindings" class="form-control" rows="4"><?= h($formData['findings'] ?? '') ?></textarea>
      </div>
    </div>
  </div>

  <!-- نص الخطاب -->
  <div class="cardx p-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h5 class="fw-bold mb-0"><i class="bi bi-pencil-square text-primary ms-1"></i> <?= t('official_section_body') ?></h5>
      <button type="button" id="officialGenerateBtn" class="btn btn-sm btn-outline-primary" style="border-radius: 10px;">
        <i class="bi bi-magic me-1"></i> <?= t('official_generate') ?>
      </button>
    </div>
    <textarea name="body" id="officialBody" class="form-control" rows="12"
              placeholder="<?= h(t('official_body_placeholder')) ?>"><?= h($field('body')) ?></textarea>
    <div class="form-text"><?= t('official_generate_hint') ?></div>
  </div>
  </div>

  <div class="official-wizard-panel" data-wizard-panel="4" hidden>
  <!-- الصور المرفقة -->
  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-images text-primary ms-1"></i> <?= t('official_section_photos') ?></h5>

    <?php if (!empty($photos)): ?>
      <label class="form-label small fw-bold"><?= t('official_photos_existing') ?></label>
      <div class="row g-3 mb-4">
        <?php foreach ((array)$photos as $photo): ?>
          <?php
            $p = (array)$photo;
            $photoId = (int)($p['id'] ?? 0);
            $photoUrl = url('reports/official_photo', ['id' => $photoId]);
            $photoCaption = array_key_exists($photoId, $oldExistingCaptions) ? (string)$oldExistingCaptions[$photoId] : (string)($p['caption'] ?? '');
            $photoOrder = array_key_exists($photoId, $oldExistingOrders) ? (int)$oldExistingOrders[$photoId] : (int)($p['sort_order'] ?? 0);
            $photoDeleted = in_array($photoId, $oldDeletePhotoIds, true);
          ?>
          <div class="col-md-3 col-sm-6">
            <div class="border rounded-3 p-2 h-100 existing-photo" data-photo-src="<?= h($photoUrl) ?>"<?= $photoDeleted ? ' style="opacity: 0.45;"' : '' ?>>
              <img src="<?= h($photoUrl) ?>" alt="<?= h($photoCaption) ?>"
                   class="img-fluid rounded mb-2" style="width: 100%; height: 140px; object-fit: cover;">
              <label class="form-label small fw-bold mb-1"><?= t('official_photo_caption') ?></label>
              <input type="text" name="caption[<?= $photoId ?>]" class="form-control form-control-sm mb-2 existing-photo-caption"
                     value="<?= h($photoCaption) ?>">
              <div class="d-flex align-items-end gap-2">
                <div class="flex-grow-1">
                  <label class="form-label small fw-bold mb-1"><?= t('official_photo_order') ?></label>
                  <input type="number" name="photo_order[<?= $photoId ?>]" class="form-control form-control-sm existing-photo-order"
                         value="<?= $photoOrder ?>">
                </div>
                <div class="form-check mb-1">
                  <input class="form-check-input photo-delete-check" type="checkbox" name="delete_photo[]"
                         id="deletePhoto<?= $photoId ?>" value="<?= $photoId ?>"<?= $photoDeleted ? ' checked' : '' ?>>
                  <label class="form-check-label small text-danger" for="deletePhoto<?= $photoId ?>"><?= t('official_photo_delete') ?></label>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <label class="form-label small fw-bold" for="officialPhotos"><?= t('official_photos_new') ?></label>
    <input type="file" name="photos[]" id="officialPhotos" class="form-control" multiple
           accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
    <div class="form-text mb-2"><?= h(t('official_photos_hint', [
        'count' => (int)($uploadLimits['max_photos'] ?? 20),
        'max_file' => (string)($uploadLimits['max_file_label'] ?? '5 MB'),
        'max_total' => (string)($uploadLimits['max_total_label'] ?? ''),
    ])) ?></div>
    <div id="officialPhotoAlert" class="alert alert-danger" role="alert" hidden></div>
    <div id="officialPhotoCaptions" class="row g-2"></div>
  </div>

  <!-- فريق العمل -->
  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-people text-primary ms-1"></i> <?= t('official_section_team') ?></h5>

    <label class="form-label small fw-bold"><?= t('official_team_users') ?></label>
    <?php if (empty($users)): ?>
      <div class="text-muted small mb-3"><?= t('official_no_users') ?></div>
    <?php else: ?>
      <div class="row g-2 mb-3" style="max-height: 200px; overflow-y: auto;">
        <?php foreach ((array)$users as $u): ?>
          <?php $uArr = (array)$u; $userId = (int)($uArr['id'] ?? 0); $userName = (string)($uArr['name'] ?? ''); ?>
          <div class="col-md-4 col-sm-6">
            <div class="form-check">
              <input class="form-check-input team-user-check" type="checkbox" name="team_users[]" data-name="<?= h($userName) ?>"
                     id="teamUser<?= $userId ?>" value="<?= $userId ?>"
                     <?= in_array($userName, $teamList, true) ? 'checked' : '' ?>>
              <label class="form-check-label" for="teamUser<?= $userId ?>"><?= h($userName) ?></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <label class="form-label small fw-bold" for="officialTeamExtra"><?= t('official_team_extra') ?></label>
    <textarea name="team_extra" id="officialTeamExtra" class="form-control" rows="3"
              placeholder="<?= h(t('official_team_extra_placeholder')) ?>"><?= h(implode("\n", $extraTeam)) ?></textarea>
  </div>

  <!-- التوقيع على التقرير -->
  <?php
    $mySignature = function_exists('signatureDataUri') ? signatureDataUri((int)($_SESSION['user_id'] ?? 0)) : '';
    // تقرير قائم بلا وضع محفوظ يبقى بلا توقيع؛ الافتراضي «محفوظ» للجديد فقط
    $signatureMode = (string)($formData['signature_mode'] ?? ((!$isEdit && $mySignature !== '') ? 'saved' : 'none'));
    $reportCreatorId = $isEdit ? (int)$field('created_by', 0) : (int)($_SESSION['user_id'] ?? 0);
    $editingOthersReport = $isEdit && $reportCreatorId > 0
        && $reportCreatorId !== (int)($_SESSION['user_id'] ?? 0);
    if (!in_array($signatureMode, ['saved', 'drawn', 'none'], true)) $signatureMode = 'none';
    $existingDrawn = (string)($formData['signature_drawn_data']
        ?? ($formData['signature_tech_data'] ?? ''));
    $savedAdminSignerId = (int)($formData['signature_admin_user_id'] ?? 0);
  ?>
  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-pen text-primary ms-1"></i> <?= t('signature_section') ?></h5>
    <div class="d-flex flex-wrap gap-3 mb-3">
      <?php foreach (['saved' => 'signature_mode_saved', 'drawn' => 'signature_mode_drawn', 'none' => 'signature_mode_none'] as $modeValue => $modeKey): ?>
      <label class="form-check form-check-inline">
        <input class="form-check-input signature-mode-radio" type="radio" name="signature_mode" value="<?= $modeValue ?>"
               <?= $signatureMode === $modeValue ? 'checked' : '' ?>>
        <span class="form-check-label"><?= t($modeKey) ?></span>
      </label>
      <?php endforeach; ?>
    </div>
    <div id="signatureSavedBox" <?= $signatureMode === 'saved' ? '' : 'hidden' ?>>
      <?php if ($editingOthersReport && $existingDrawn !== '' && function_exists('signatureImgHtml')): ?>
        <div class="border rounded p-2 d-inline-block" style="background:#fff"><?= signatureImgHtml($existingDrawn) ?></div>
      <?php elseif (!$editingOthersReport && $mySignature !== ''): ?>
        <div class="border rounded p-2 d-inline-block" style="background:#fff">
          <img src="<?= h($mySignature) ?>" alt="" style="max-height:56px;max-width:260px;object-fit:contain">
        </div>
      <?php else: ?>
        <div class="help"><?= t('signature_no_saved_hint') ?></div>
      <?php endif; ?>
    </div>
    <div id="signatureDrawBox" <?= $signatureMode === 'drawn' ? '' : 'hidden' ?>>
      <?php if ($existingDrawn !== '' && function_exists('signatureImgHtml')): ?>
        <div id="reportSignatureExisting" class="border rounded p-2 d-inline-block mb-2" style="background:#fff"><?= signatureImgHtml($existingDrawn) ?></div>
      <?php endif; ?>
      <div class="help mb-2"><?= t('signature_draw_hint') ?></div>
      <canvas id="reportSignatureCanvas" width="640" height="200" class="border rounded w-100"
              style="background:#fff;touch-action:none;max-width:640px"></canvas>
      <input type="hidden" name="signature_drawn_data" id="reportSignatureData"
             value="<?= h($formData['signature_drawn_data'] ?? '') ?>">
      <input type="hidden" name="signature_drawn_cleared" id="reportSignatureCleared" value="0">
      <div class="mt-2 d-flex flex-wrap gap-3 align-items-center">
        <button type="button" id="reportSignatureClear" class="btn btn-light border btn-soft"><?= t('signature_clear') ?></button>
        <label class="form-check">
          <input class="form-check-input" type="checkbox" name="signature_save_as_mine" value="1">
          <span class="form-check-label"><?= t('signature_save_as_mine') ?></span>
        </label>
      </div>
    </div>
    <div class="row g-3 mt-2">
      <div class="col-md-6">
        <label class="form-label small fw-bold" for="officialSignatureAdminUser"><?= t('signature_admin_user') ?></label>
        <select name="signature_admin_user_id" id="officialSignatureAdminUser" class="form-select">
          <option value="0"></option>
          <?php foreach ((array)$users as $u): $uArr = (array)$u;
            $isSavedSigner = $savedAdminSignerId > 0
                && (int)($uArr['id'] ?? 0) === $savedAdminSignerId;
            if (!$isSavedSigner
                && (!in_array((string)($uArr['role'] ?? ''), ['super_admin', 'superadmin', 'admin', 'manager', 'labs_manager', 'classrooms_manager', 'warehouses_offices_manager'], true)
                || (int)($uArr['is_active'] ?? 0) !== 1)) continue; ?>
          <option value="<?= (int)($uArr['id'] ?? 0) ?>"
            <?= (int)($formData['signature_admin_user_id'] ?? 0) === (int)($uArr['id'] ?? 0) ? 'selected' : '' ?>>
            <?= h($uArr['name'] ?? '') ?>
          </option>
          <?php endforeach; ?>
        </select>
        <div class="form-text"><?= t('signature_admin_hint') ?></div>
      </div>
    </div>
  </div>
  </div>

  <!-- المعاينة والحفظ -->
  <div class="official-wizard-panel" data-wizard-panel="5" hidden>
    <div class="cardx p-4 mb-3">
      <h5 class="fw-bold mb-2"><i class="bi bi-eye text-primary ms-1"></i> <?= t('official_wizard_preview_title') ?></h5>
      <p class="text-muted small mb-4"><?= t('official_wizard_preview_hint') ?></p>

      <article class="official-preview-letter" dir="rtl" lang="ar" aria-live="polite">
        <header class="official-preview-letterhead">
          <div>
            <div class="official-preview-kingdom">المملكة العربية السعودية — وزارة التعليم</div>
            <div class="official-preview-university">جامعة جدة</div>
            <div class="official-preview-org" id="officialPreviewOrg"></div>
          </div>
          <?php if ($previewLogoUrl): ?>
            <img src="<?= h($previewLogoUrl) ?>" alt="<?= h($previewSiteName) ?>" class="official-preview-logo">
          <?php endif; ?>
          <div class="official-preview-english" dir="ltr">
            <div>Kingdom of Saudi Arabia — Ministry of Education</div>
            <div class="official-preview-university-en">University of Jeddah</div>
            <div>Administration of Labs &amp; Educational Media</div>
          </div>
        </header>

        <div class="official-preview-meta" id="officialPreviewMeta"></div>
        <div class="official-preview-subject">
          <?= t('official_wizard_preview_subject') ?>: <span id="officialPreviewSubject"></span>
        </div>
        <div class="official-preview-greeting">السلام عليكم ورحمة الله وبركاته</div>
        <div class="official-preview-body" id="officialPreviewBody"></div>

        <section class="official-preview-section" id="officialPreviewPlacesSection">
          <h6><?= t('official_wizard_preview_places_all') ?>:</h6>
          <div id="officialPreviewPlaces"></div>
        </section>

        <section class="official-preview-section" id="officialPreviewWorkSection">
          <h6><?= t('official_wizard_preview_work_details') ?>:</h6>
          <div id="officialPreviewWorkDetails"></div>
        </section>

        <section class="official-preview-section" id="officialPreviewTicketsSection">
          <h6><?= t('official_tickets_preview_title') ?>:</h6>
          <ul id="officialPreviewTickets"></ul>
        </section>

        <section class="official-preview-section">
          <h6><?= t('official_wizard_preview_photos') ?>:</h6>
          <div id="officialPreviewPhotos" class="official-preview-photos"></div>
          <p id="officialPreviewNoPhotos" class="official-preview-empty"><?= t('official_wizard_preview_no_photos') ?></p>
        </section>

        <section class="official-preview-section" id="officialPreviewTeamSection">
          <h6><?= t('official_wizard_preview_team') ?>:</h6>
          <ul id="officialPreviewTeam" class="official-preview-team"></ul>
        </section>

        <footer class="official-preview-footer">
          جامعة جدة — <span id="officialPreviewFooterOrg"></span><?php if ($previewSiteName !== ''): ?> | <?= h($previewSiteName) ?><?php endif; ?>
        </footer>
      </article>
    </div>
  </div>

  <div class="official-wizard-actions mb-4">
    <a href="<?= url('reports/official') ?>" class="btn btn-light border official-wizard-cancel">
      <?= t('official_cancel') ?>
    </a>
    <div class="official-wizard-nav-buttons">
      <button type="button" id="officialWizardPrevious" class="btn btn-outline-secondary" hidden>
        <i class="bi bi-arrow-right official-wizard-prev-icon" aria-hidden="true"></i>
        <?= t('official_wizard_previous') ?>
      </button>
      <button type="button" id="officialWizardNext" class="btn btn-primary">
        <span id="officialWizardNextLabel"><?= t('official_wizard_next') ?></span>
        <i class="bi bi-arrow-left official-wizard-next-icon" aria-hidden="true"></i>
      </button>
      <button type="submit" id="officialWizardSave" class="btn btn-primary" hidden>
        <i class="bi bi-check-lg me-1" aria-hidden="true"></i> <?= t('official_save') ?>
      </button>
    </div>
  </div>
</form>

<script>
(function () {
  var templates = <?= json_encode((object)$templates, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  var typeSelect = document.getElementById('officialType');
  var bodyInput = document.getElementById('officialBody');

  function fieldValue(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }

  function selectedLabBoxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.official-lab-check:checked'));
  }

  function selectedClassroomBoxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.official-classroom-check:checked'));
  }

  function selectedPlaceBoxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.official-place-check:checked'));
  }

  function placeLabel(box) {
    var building = (box.getAttribute('data-building') || '').trim();
    var name = box.getAttribute('data-name') || '';
    var typeLabel = (box.getAttribute('data-type-label') || '').trim();
    var label = building ? building + ' - ' + name : name;
    return typeLabel ? label + ' (' + typeLabel + ')' : label;
  }

  function classroomLabel(box) {
    var building = (box.getAttribute('data-building') || '').trim();
    var name = box.getAttribute('data-name') || '';
    return building ? building + ' - ' + name : name;
  }

  function campusesValue() {
    var names = [];
    function addName(name) {
      name = (name || '').trim();
      if (name && names.indexOf(name) === -1) {
        names.push(name);
      }
    }
    document.querySelectorAll('.campus-check:checked').forEach(function (box) {
      addName(box.value);
    });
    // مقرات المعامل والقاعات المختارة تدخل تلقائياً
    selectedLabBoxes().forEach(function (box) {
      addName(box.getAttribute('data-campus'));
    });
    selectedClassroomBoxes().forEach(function (box) {
      addName(box.getAttribute('data-campus'));
    });
    selectedPlaceBoxes().forEach(function (box) {
      addName(box.getAttribute('data-campus'));
    });
    fieldValue('officialCampusesExtra').split(/[,،;؛\n]+/).forEach(addName);
    return names.join('، ');
  }

  // المعامل المختارة مجمعة بالمقر لعنصر {labs} في القالب
  function labsValue() {
    var groups = [];
    var byCampus = {};
    selectedLabBoxes().forEach(function (box) {
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (!byCampus[campus]) {
        byCampus[campus] = [];
        groups.push(campus);
      }
      byCampus[campus].push(box.getAttribute('data-name') || '');
    });
    return groups.map(function (campus) {
      var names = byCampus[campus].join('، ');
      return campus ? campus + ': ' + names : names;
    }).join('؛ ');
  }

  // القاعات المختارة مجمعة بالمقر لعنصر {classrooms} في القالب
  function classroomsValue() {
    var groups = [];
    var byCampus = {};
    selectedClassroomBoxes().forEach(function (box) {
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (!byCampus[campus]) {
        byCampus[campus] = [];
        groups.push(campus);
      }
      byCampus[campus].push(classroomLabel(box));
    });
    return groups.map(function (campus) {
      var names = byCampus[campus].join('، ');
      return campus ? campus + ': ' + names : names;
    }).join('؛ ');
  }

  function placesValue() {
    var groups = [];
    var byCampus = {};
    selectedPlaceBoxes().forEach(function (box) {
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (!byCampus[campus]) {
        byCampus[campus] = [];
        groups.push(campus);
      }
      byCampus[campus].push(placeLabel(box));
    });
    return groups.map(function (campus) {
      var names = byCampus[campus].join('، ');
      return campus ? campus + ': ' + names : names;
    }).join('؛ ');
  }

  // ---- منتقي المعامل: أكورديون مقرات + بحث + ملخص ثابت + شرائح ----
  var labsCountLabel = <?= json_encode(t('official_labs_selected'), JSON_UNESCAPED_UNICODE) ?>;
  var labsSummaryLabel = <?= json_encode(t('official_labs_summary'), JSON_UNESCAPED_UNICODE) ?>;
  var labsNoneLabel = <?= json_encode(t('official_labs_none_selected'), JSON_UNESCAPED_UNICODE) ?>;
  var campusSelectedLabel = <?= json_encode(t('official_labs_campus_selected'), JSON_UNESCAPED_UNICODE) ?>;
  var classroomsCountLabel = <?= json_encode(t('official_classrooms_selected'), JSON_UNESCAPED_UNICODE) ?>;
  var classroomsSummaryLabel = <?= json_encode(t('official_classrooms_summary'), JSON_UNESCAPED_UNICODE) ?>;
  var classroomsNoneLabel = <?= json_encode(t('official_classrooms_none_selected'), JSON_UNESCAPED_UNICODE) ?>;
  var placesCountLabel = <?= json_encode(t('official_places_selected'), JSON_UNESCAPED_UNICODE) ?>;
  var placesSummaryLabel = <?= json_encode(t('official_places_summary'), JSON_UNESCAPED_UNICODE) ?>;
  var placesNoneLabel = <?= json_encode(t('official_places_none_selected'), JSON_UNESCAPED_UNICODE) ?>;

  // المقرات المعلّمة يدوياً تُتتبع لوحدها: إلغاء آخر معمل بمقر لا يلغي
  // تعليماً يدوياً، واختيار معمل يعلّم مقره تلقائياً دون أن يصبح يدوياً.
  var officialFormEl = document.getElementById('officialReportForm');
  var manualCampusNames = new Set();
  try {
    JSON.parse((officialFormEl && officialFormEl.getAttribute('data-manual-campuses')) || '[]')
      .forEach(function (name) { if (name) { manualCampusNames.add(String(name)); } });
  } catch (error) {}
  if (manualCampusNames.size === 0) {
    // تقارير/مسودات قديمة بلا تتبع: مقر معلّم ولا معامل/قاعات محددة فيه = يدوي
    document.querySelectorAll('.campus-check:checked').forEach(function (box) {
      var hasSelectedPlace = selectedLabBoxes().concat(selectedClassroomBoxes()).concat(selectedPlaceBoxes()).some(function (placeBox) {
        return (placeBox.getAttribute('data-campus') || '') === box.value;
      });
      if (!hasSelectedPlace) { manualCampusNames.add(box.value); }
    });
  }

  function syncManualCampusesField() {
    var field = document.getElementById('officialManualCampuses');
    if (field) { field.value = JSON.stringify(Array.from(manualCampusNames)); }
  }

  function syncCampusCheckbox(campus) {
    if (!campus) {
      return;
    }
    var anySelected = selectedLabBoxes().concat(selectedClassroomBoxes()).concat(selectedPlaceBoxes()).some(function (box) {
      return (box.getAttribute('data-campus') || '') === campus;
    });
    document.querySelectorAll('.campus-check').forEach(function (box) {
      if (box.value === campus) {
        box.checked = manualCampusNames.has(campus) || anySelected;
      }
    });
    syncManualCampusesField();
  }

  function syncAllCampusCheckboxes() {
    var campuses = new Set(manualCampusNames);
    document.querySelectorAll('.campus-check').forEach(function (box) { campuses.add(box.value); });
    selectedLabBoxes().concat(selectedClassroomBoxes()).concat(selectedPlaceBoxes()).forEach(function (box) {
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (campus) { campuses.add(campus); }
    });
    campuses.forEach(syncCampusCheckbox);
  }

  document.querySelectorAll('.campus-check').forEach(function (box) {
    box.addEventListener('change', function () {
      if (box.checked) {
        manualCampusNames.add(box.value);
      } else {
        manualCampusNames.delete(box.value);
        // إلغاء المقر يدوياً يبقى ملغياً حتى لو فيه معامل/قاعات محددة؟ لا:
        // الأماكن المختارة تفرض مقرها، فيرجع التعليم ما دام فيها تحديد.
        syncCampusCheckbox(box.value);
      }
      syncManualCampusesField();
    });
  });

  function setCampusOpen(group, open) {
    group.classList.toggle('is-open', open);
    var body = group.querySelector('.labs-campus-body');
    var toggle = group.querySelector('.labs-campus-toggle');
    if (body) { body.hidden = !open; }
    if (toggle) { toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); }
  }

  function visibleLabBoxes(group) {
    return Array.prototype.slice.call(
      group.querySelectorAll('.official-lab-item:not(.is-hidden) .official-lab-check')
    );
  }

  function refreshLabsPicker() {
    var selected = selectedLabBoxes();
    var countEl = document.getElementById('officialLabsCount');
    if (countEl) {
      countEl.textContent = labsCountLabel.replace('{count}', selected.length);
    }
    // ملخص: معامل + أجهزة + مقرات
    var devices = 0;
    var campuses = [];
    selected.forEach(function (box) {
      devices += parseInt(box.getAttribute('data-devices') || '0', 10) || 0;
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (campus && campuses.indexOf(campus) === -1) { campuses.push(campus); }
    });
    var summaryText = document.getElementById('officialLabsSummaryText');
    if (summaryText) {
      summaryText.textContent = selected.length === 0 ? labsNoneLabel : labsSummaryLabel
        .replace('{labs}', selected.length)
        .replace('{devices}', devices)
        .replace('{campuses}', campuses.length);
    }
    var clearBtn = document.getElementById('officialLabsClear');
    if (clearBtn) { clearBtn.disabled = selected.length === 0; }
    var summary = document.getElementById('officialLabsSummary');
    if (summary) { summary.classList.toggle('has-selection', selected.length > 0); }

    var chips = document.getElementById('officialLabsChips');
    if (chips) {
      chips.innerHTML = '';
      selected.forEach(function (box) {
        var chip = document.createElement('span');
        chip.className = 'labs-chip';
        var campus = (box.getAttribute('data-campus') || '').trim();
        var text = document.createElement('span');
        text.textContent = (campus ? campus + ' — ' : '') + (box.getAttribute('data-name') || '');
        chip.appendChild(text);
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'labs-chip-remove';
        remove.setAttribute('aria-label', '×');
        remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        remove.addEventListener('click', function () {
          box.checked = false;
          syncCampusCheckbox(campus);
          refreshLabsPicker();
          saveDraft();
        });
        chip.appendChild(remove);
        chips.appendChild(chip);
      });
    }

    document.querySelectorAll('.official-lab-check').forEach(function (box) {
      var card = box.closest('.lab-card');
      if (card) { card.classList.toggle('is-selected', box.checked); }
    });

    document.querySelectorAll('.official-lab-campus').forEach(function (group) {
      var allBoxes = Array.prototype.slice.call(group.querySelectorAll('.official-lab-check'));
      var selectedInCampus = allBoxes.filter(function (box) { return box.checked; }).length;
      var badge = group.querySelector('[data-selected-badge]');
      if (badge) {
        badge.hidden = selectedInCampus === 0;
        badge.textContent = campusSelectedLabel.replace('{count}', selectedInCampus);
      }
      group.classList.toggle('has-selection', selectedInCampus > 0);
      var all = group.querySelector('.official-lab-select-all');
      if (!all) { return; }
      var visible = visibleLabBoxes(group);
      var checkedVisible = visible.filter(function (box) { return box.checked; }).length;
      all.checked = visible.length > 0 && checkedVisible === visible.length;
      all.indeterminate = checkedVisible > 0 && checkedVisible < visible.length;
    });
  }

  document.querySelectorAll('.official-lab-check').forEach(function (box) {
    box.addEventListener('change', function () {
      syncCampusCheckbox((box.getAttribute('data-campus') || '').trim());
      refreshLabsPicker();
    });
  });

  document.querySelectorAll('.official-lab-campus').forEach(function (group) {
    var toggle = group.querySelector('.labs-campus-toggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        setCampusOpen(group, !group.classList.contains('is-open'));
      });
    }
    var all = group.querySelector('.official-lab-select-all');
    if (all) {
      all.addEventListener('change', function () {
        visibleLabBoxes(group).forEach(function (box) { box.checked = all.checked; });
        syncCampusCheckbox((group.getAttribute('data-campus') || '').trim());
        if (all.checked) { setCampusOpen(group, true); }
        refreshLabsPicker();
        saveDraft();
      });
    }
  });

  var labsClear = document.getElementById('officialLabsClear');
  if (labsClear) {
    labsClear.addEventListener('click', function () {
      var affected = [];
      selectedLabBoxes().forEach(function (box) {
        var campus = (box.getAttribute('data-campus') || '').trim();
        if (campus && affected.indexOf(campus) === -1) { affected.push(campus); }
        box.checked = false;
      });
      affected.forEach(syncCampusCheckbox);
      refreshLabsPicker();
      saveDraft();
    });
  }

  var labsSearch = document.getElementById('officialLabsSearch');
  if (labsSearch) {
    labsSearch.addEventListener('input', function () {
      var query = labsSearch.value.trim().toLowerCase();
      var anyVisible = false;
      document.querySelectorAll('.official-lab-campus').forEach(function (group) {
        var groupVisible = false;
        group.querySelectorAll('.official-lab-item').forEach(function (item) {
          var match = query === '' || (item.getAttribute('data-search') || '').indexOf(query) !== -1;
          item.classList.toggle('is-hidden', !match);
          groupVisible = groupVisible || match;
        });
        group.classList.toggle('is-hidden', !groupVisible);
        if (query !== '') {
          // البحث يفتح المقرات المطابقة تلقائياً
          if (groupVisible) { setCampusOpen(group, true); }
        } else {
          // مسح البحث: ارجع لفتح مقرات فيها تحديد فقط
          setCampusOpen(group, group.classList.contains('has-selection'));
        }
        anyVisible = anyVisible || groupVisible;
      });
      var noMatch = document.getElementById('officialLabsNoMatch');
      if (noMatch) { noMatch.hidden = anyVisible; }
      refreshLabsPicker();
    });
  }

  // ---- منتقي القاعات: نفس نمط منتقي المعامل ----
  function visibleClassroomBoxes(group) {
    return Array.prototype.slice.call(
      group.querySelectorAll('.official-classroom-item:not(.is-hidden) .official-classroom-check')
    );
  }

  function refreshClassroomsPicker() {
    var selected = selectedClassroomBoxes();
    var countEl = document.getElementById('officialClassroomsCount');
    if (countEl) {
      countEl.textContent = classroomsCountLabel.replace('{count}', selected.length);
    }
    // ملخص: قاعات + سعة إجمالية + مقرات
    var capacity = 0;
    var campuses = [];
    selected.forEach(function (box) {
      capacity += parseInt(box.getAttribute('data-capacity') || '0', 10) || 0;
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (campus && campuses.indexOf(campus) === -1) { campuses.push(campus); }
    });
    var summaryText = document.getElementById('officialClassroomsSummaryText');
    if (summaryText) {
      summaryText.textContent = selected.length === 0 ? classroomsNoneLabel : classroomsSummaryLabel
        .replace('{classrooms}', selected.length)
        .replace('{capacity}', capacity)
        .replace('{campuses}', campuses.length);
    }
    var clearBtn = document.getElementById('officialClassroomsClear');
    if (clearBtn) { clearBtn.disabled = selected.length === 0; }
    var summary = document.getElementById('officialClassroomsSummary');
    if (summary) { summary.classList.toggle('has-selection', selected.length > 0); }

    var chips = document.getElementById('officialClassroomsChips');
    if (chips) {
      chips.innerHTML = '';
      selected.forEach(function (box) {
        var chip = document.createElement('span');
        chip.className = 'labs-chip';
        var campus = (box.getAttribute('data-campus') || '').trim();
        var text = document.createElement('span');
        text.textContent = (campus ? campus + ' — ' : '') + classroomLabel(box);
        chip.appendChild(text);
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'labs-chip-remove';
        remove.setAttribute('aria-label', '×');
        remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        remove.addEventListener('click', function () {
          box.checked = false;
          syncCampusCheckbox(campus);
          refreshClassroomsPicker();
          saveDraft();
        });
        chip.appendChild(remove);
        chips.appendChild(chip);
      });
    }

    document.querySelectorAll('.official-classroom-check').forEach(function (box) {
      var card = box.closest('.lab-card');
      if (card) { card.classList.toggle('is-selected', box.checked); }
    });

    document.querySelectorAll('.official-classroom-campus').forEach(function (group) {
      var allBoxes = Array.prototype.slice.call(group.querySelectorAll('.official-classroom-check'));
      var selectedInCampus = allBoxes.filter(function (box) { return box.checked; }).length;
      var badge = group.querySelector('[data-selected-badge]');
      if (badge) {
        badge.hidden = selectedInCampus === 0;
        badge.textContent = campusSelectedLabel.replace('{count}', selectedInCampus);
      }
      group.classList.toggle('has-selection', selectedInCampus > 0);
      var all = group.querySelector('.official-classroom-select-all');
      if (!all) { return; }
      var visible = visibleClassroomBoxes(group);
      var checkedVisible = visible.filter(function (box) { return box.checked; }).length;
      all.checked = visible.length > 0 && checkedVisible === visible.length;
      all.indeterminate = checkedVisible > 0 && checkedVisible < visible.length;
    });
  }

  document.querySelectorAll('.official-classroom-check').forEach(function (box) {
    box.addEventListener('change', function () {
      syncCampusCheckbox((box.getAttribute('data-campus') || '').trim());
      refreshClassroomsPicker();
    });
  });

  document.querySelectorAll('.official-classroom-campus').forEach(function (group) {
    var toggle = group.querySelector('.labs-campus-toggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        setCampusOpen(group, !group.classList.contains('is-open'));
      });
    }
    var all = group.querySelector('.official-classroom-select-all');
    if (all) {
      all.addEventListener('change', function () {
        visibleClassroomBoxes(group).forEach(function (box) { box.checked = all.checked; });
        syncCampusCheckbox((group.getAttribute('data-campus') || '').trim());
        if (all.checked) { setCampusOpen(group, true); }
        refreshClassroomsPicker();
        saveDraft();
      });
    }
  });

  var classroomsClear = document.getElementById('officialClassroomsClear');
  if (classroomsClear) {
    classroomsClear.addEventListener('click', function () {
      var affected = [];
      selectedClassroomBoxes().forEach(function (box) {
        var campus = (box.getAttribute('data-campus') || '').trim();
        if (campus && affected.indexOf(campus) === -1) { affected.push(campus); }
        box.checked = false;
      });
      affected.forEach(syncCampusCheckbox);
      refreshClassroomsPicker();
      saveDraft();
    });
  }

  var classroomsSearch = document.getElementById('officialClassroomsSearch');
  if (classroomsSearch) {
    classroomsSearch.addEventListener('input', function () {
      var query = classroomsSearch.value.trim().toLowerCase();
      var anyVisible = false;
      document.querySelectorAll('.official-classroom-campus').forEach(function (group) {
        var groupVisible = false;
        group.querySelectorAll('.official-classroom-item').forEach(function (item) {
          var match = query === '' || (item.getAttribute('data-search') || '').indexOf(query) !== -1;
          item.classList.toggle('is-hidden', !match);
          groupVisible = groupVisible || match;
        });
        group.classList.toggle('is-hidden', !groupVisible);
        if (query !== '') {
          if (groupVisible) { setCampusOpen(group, true); }
        } else {
          setCampusOpen(group, group.classList.contains('has-selection'));
        }
        anyVisible = anyVisible || groupVisible;
      });
      var noMatch = document.getElementById('officialClassroomsNoMatch');
      if (noMatch) { noMatch.hidden = anyVisible; }
      refreshClassroomsPicker();
    });
  }


  // ---- منتقي المستودعات والمكاتب: نفس نمط القاعات ----
  function visiblePlaceBoxes(group) {
    return Array.prototype.slice.call(
      group.querySelectorAll('.official-place-item:not(.is-hidden) .official-place-check')
    );
  }

  function refreshPlacesPicker() {
    var selected = selectedPlaceBoxes();
    var countEl = document.getElementById('officialPlacesCount');
    if (countEl) {
      countEl.textContent = placesCountLabel.replace('{count}', selected.length);
    }
    var campuses = [];
    selected.forEach(function (box) {
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (campus && campuses.indexOf(campus) === -1) { campuses.push(campus); }
    });
    var summaryText = document.getElementById('officialPlacesSummaryText');
    if (summaryText) {
      summaryText.textContent = selected.length === 0 ? placesNoneLabel : placesSummaryLabel
        .replace('{places}', selected.length)
        .replace('{campuses}', campuses.length);
    }
    var clearBtn = document.getElementById('officialPlacesClear');
    if (clearBtn) { clearBtn.disabled = selected.length === 0; }
    var summary = document.getElementById('officialPlacesSummary');
    if (summary) { summary.classList.toggle('has-selection', selected.length > 0); }
    var chips = document.getElementById('officialPlacesChips');
    if (chips) {
      chips.innerHTML = '';
      selected.forEach(function (box) {
        var chip = document.createElement('span');
        chip.className = 'labs-chip';
        var campus = (box.getAttribute('data-campus') || '').trim();
        var text = document.createElement('span');
        text.textContent = (campus ? campus + ' — ' : '') + placeLabel(box);
        chip.appendChild(text);
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'labs-chip-remove';
        remove.setAttribute('aria-label', '×');
        remove.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        remove.addEventListener('click', function () {
          box.checked = false;
          syncCampusCheckbox(campus);
          refreshPlacesPicker();
          saveDraft();
        });
        chip.appendChild(remove);
        chips.appendChild(chip);
      });
    }
    document.querySelectorAll('.official-place-check').forEach(function (box) {
      var card = box.closest('.lab-card');
      if (card) { card.classList.toggle('is-selected', box.checked); }
    });
    document.querySelectorAll('.official-place-campus').forEach(function (group) {
      var allBoxes = Array.prototype.slice.call(group.querySelectorAll('.official-place-check'));
      var selectedInCampus = allBoxes.filter(function (box) { return box.checked; }).length;
      var badge = group.querySelector('[data-selected-badge]');
      if (badge) {
        badge.hidden = selectedInCampus === 0;
        badge.textContent = campusSelectedLabel.replace('{count}', selectedInCampus);
      }
      group.classList.toggle('has-selection', selectedInCampus > 0);
      var all = group.querySelector('.official-place-select-all');
      if (!all) { return; }
      var visible = visiblePlaceBoxes(group);
      var checkedVisible = visible.filter(function (box) { return box.checked; }).length;
      all.checked = visible.length > 0 && checkedVisible === visible.length;
      all.indeterminate = checkedVisible > 0 && checkedVisible < visible.length;
    });
  }

  document.querySelectorAll('.official-place-check').forEach(function (box) {
    box.addEventListener('change', function () {
      syncCampusCheckbox((box.getAttribute('data-campus') || '').trim());
      refreshPlacesPicker();
    });
  });

  document.querySelectorAll('.official-place-campus').forEach(function (group) {
    var toggle = group.querySelector('.labs-campus-toggle');
    if (toggle) {
      toggle.addEventListener('click', function () {
        setCampusOpen(group, !group.classList.contains('is-open'));
      });
    }
    var all = group.querySelector('.official-place-select-all');
    if (all) {
      all.addEventListener('change', function () {
        visiblePlaceBoxes(group).forEach(function (box) { box.checked = all.checked; });
        syncCampusCheckbox((group.getAttribute('data-campus') || '').trim());
        if (all.checked) { setCampusOpen(group, true); }
        refreshPlacesPicker();
        saveDraft();
      });
    }
  });

  var placesClear = document.getElementById('officialPlacesClear');
  if (placesClear) {
    placesClear.addEventListener('click', function () {
      var affected = [];
      selectedPlaceBoxes().forEach(function (box) {
        var campus = (box.getAttribute('data-campus') || '').trim();
        if (campus && affected.indexOf(campus) === -1) { affected.push(campus); }
        box.checked = false;
      });
      affected.forEach(syncCampusCheckbox);
      refreshPlacesPicker();
      saveDraft();
    });
  }

  var placesSearch = document.getElementById('officialPlacesSearch');
  if (placesSearch) {
    placesSearch.addEventListener('input', function () {
      var query = placesSearch.value.trim().toLowerCase();
      var anyVisible = false;
      document.querySelectorAll('.official-place-campus').forEach(function (group) {
        var groupVisible = false;
        group.querySelectorAll('.official-place-item').forEach(function (item) {
          var match = query === '' || (item.getAttribute('data-search') || '').indexOf(query) !== -1;
          item.classList.toggle('is-hidden', !match);
          groupVisible = groupVisible || match;
        });
        group.classList.toggle('is-hidden', !groupVisible);
        if (query !== '') {
          if (groupVisible) { setCampusOpen(group, true); }
        } else {
          setCampusOpen(group, group.classList.contains('has-selection'));
        }
        anyVisible = anyVisible || groupVisible;
      });
      var noMatch = document.getElementById('officialPlacesNoMatch');
      if (noMatch) { noMatch.hidden = anyVisible; }
      refreshPlacesPicker();
    });
  }

  // عند الفتح: المقرات = اليدوية + مقرات الأماكن المحددة
  syncAllCampusCheckboxes();
  refreshLabsPicker();
  refreshClassroomsPicker();
  refreshPlacesPicker();

  // ---- منتقي البلاغات: بحث + فترة + عدّاد ----
  var ticketsCountLabel = <?= json_encode(t('official_tickets_selected'), JSON_UNESCAPED_UNICODE) ?>;

  function selectedTicketBoxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.official-ticket-check:checked'));
  }

  function refreshTicketsCount() {
    var countEl = document.getElementById('officialTicketsCount');
    if (countEl) {
      countEl.textContent = ticketsCountLabel.replace('{count}', selectedTicketBoxes().length);
    }
  }

  function ticketWorkLine(box) {
    var line = '- ' + (box.getAttribute('data-subject') || '');
    var scopeNames = selectedScopePlaces().reduce(function (names, place) {
      if (place.label) { names.push(place.label); }
      if (place.name) { names.push(place.name); }
      return names;
    }, []);
    var places = (box.getAttribute('data-places') || '').split('،').map(function (part) {
      return part.trim();
    }).filter(function (part) {
      return part && !scopeNames.some(function (name) { return name && part.indexOf(name) !== -1; });
    }).join('، ');
    var statusLabel = (box.getAttribute('data-status-label') || '').trim();
    var dateLabel = (box.getAttribute('data-date-label') || '').trim();
    if (places) { line += ' (' + places + ')'; }
    if (statusLabel) { line += ' — ' + statusLabel; }
    if (dateLabel) { line += ' — ' + dateLabel; }
    return line;
  }

  function filterTickets() {
    var search = document.getElementById('officialTicketsSearch');
    var from = document.getElementById('officialTicketsFrom');
    var to = document.getElementById('officialTicketsTo');
    var query = search ? search.value.trim().toLowerCase() : '';
    var fromValue = from ? from.value : '';
    var toValue = to ? to.value : '';
    var anyVisible = false;
    document.querySelectorAll('.official-ticket-item').forEach(function (item) {
      var box = item.querySelector('.official-ticket-check');
      var closed = box ? (box.getAttribute('data-closed') || '') : '';
      var matchSearch = query === '' || (item.getAttribute('data-search') || '').indexOf(query) !== -1;
      // المحددة تبقى ظاهرة رغم الفترة حتى لا تختفي عن المستخدم
      var matchPeriod = (box && box.checked)
        || ((!fromValue || (closed && closed >= fromValue))
            && (!toValue || (closed && closed <= toValue)));
      var visible = matchSearch && matchPeriod;
      item.style.display = visible ? '' : 'none';
      anyVisible = anyVisible || visible;
    });
    var noMatch = document.getElementById('officialTicketsNoMatch');
    if (noMatch) { noMatch.hidden = anyVisible; }
  }

  ['officialTicketsSearch', 'officialTicketsFrom', 'officialTicketsTo'].forEach(function (id) {
    var element = document.getElementById(id);
    if (!element) { return; }
    element.addEventListener('input', function () {
      if (id !== 'officialTicketsSearch') { element.setAttribute('data-touched', '1'); }
      filterTickets();
    });
  });

  var ticketsPeriodBtn = document.getElementById('officialTicketsPeriodBtn');
  if (ticketsPeriodBtn) {
    ticketsPeriodBtn.addEventListener('click', function () {
      var from = document.getElementById('officialTicketsFrom');
      var to = document.getElementById('officialTicketsTo');
      if (from) { from.value = fieldValue('officialDateFrom'); from.removeAttribute('data-touched'); }
      if (to) { to.value = fieldValue('officialDateTo'); to.removeAttribute('data-touched'); }
      filterTickets();
    });
  }

  document.querySelectorAll('.official-ticket-check').forEach(function (box) {
    box.addEventListener('change', function () {
      refreshTicketsCount();
      filterTickets();
    });
  });
  refreshTicketsCount();
  filterTickets();

  function buildFromTemplate() {
    var template = templates[typeSelect.value] || '';
    if (!template) {
      return '';
    }
    // القالب يشير إلى النطاق والفترة فقط؛ الأماكن والبلاغات تظهر
    // مرة واحدة في أقسامها المستقلة، فلا تُسرد داخل متن الخطاب.
    var values = {
      '{semester}': fieldValue('officialSemester') ? 'الفصل الدراسي الموضح أعلاه' : '[الفصل الدراسي]',
      '{campuses}': campusesValue() ? 'المقرات المشمولة بهذا التقرير' : '[المقرات]',
      '{labs}': selectedLabBoxes().length ? 'الأماكن المشمولة بهذا التقرير' : '[المعامل]',
      '{classrooms}': selectedClassroomBoxes().length ? 'الأماكن المشمولة بهذا التقرير' : '[القاعات]',
      '{warehouses_offices}': selectedPlaceBoxes().length ? 'الأماكن المشمولة بهذا التقرير' : '[المستودعات والمكاتب]',
      '{date_from}': fieldValue('officialDateFrom') || '[تاريخ البداية]',
      '{date_to}': fieldValue('officialDateTo') || '[تاريخ النهاية]'
    };
    Object.keys(values).forEach(function (placeholder) {
      template = template.split(placeholder).join(values[placeholder]);
    });
    return template;
  }

  document.getElementById('officialGenerateBtn').addEventListener('click', function () {
    if (bodyInput.value.trim() !== '' && !confirm(<?= json_encode(t('official_body_replace_confirm'), JSON_UNESCAPED_UNICODE) ?>)) {
      return;
    }
    bodyInput.value = buildFromTemplate();
    saveDraft();
    bodyInput.focus();
  });

  function syncReportTypeSections(fromChange) {
    var exams = document.getElementById('officialExamsSection');
    var inspection = document.getElementById('officialInspectionSection');
    var technical = document.getElementById('officialTechnicalSection');
    if (exams) { exams.hidden = typeSelect.value !== 'exams'; }
    if (inspection) { inspection.hidden = typeSelect.value !== 'lab_inspection'; }
    if (technical) { technical.hidden = typeSelect.value === 'exams' || typeSelect.value === 'lab_inspection'; }
    var subjectInput = document.getElementById('officialSubject');
    if (subjectInput) {
      var autoSubjects = ['نموذج تقرير عن سير الاختبارات', 'تقرير عن فحص معمل'];
      var currentSubject = subjectInput.value.trim();
      if (currentSubject === '' || (fromChange && autoSubjects.indexOf(currentSubject) !== -1)) {
        if (typeSelect.value === 'exams') { subjectInput.value = autoSubjects[0]; }
        else if (typeSelect.value === 'lab_inspection') { subjectInput.value = autoSubjects[1]; }
        else if (currentSubject !== '') { subjectInput.value = ''; }
      }
    }
  }
  syncReportTypeSections();
  typeSelect.addEventListener('change', function () {
    syncReportTypeSections(true);
    if (bodyInput.value.trim() === '') {
      bodyInput.value = buildFromTemplate();
      saveDraft();
    }
  });

  // ---- تحقق الصور بالمتصفح قبل الإرسال (نوع/حجم/عدد/مجموع) ----
  var photoInput = document.getElementById('officialPhotos');
  var photoLabels = <?= json_encode([
      'invalid' => t('official_photo_invalid_file'),
      'tooLarge' => t('official_photo_too_large_file'),
      'totalTooLarge' => t('official_photo_total_too_large'),
      'countLimit' => t('official_photo_count_limit'),
      'uploadCountLimit' => t('official_photo_upload_count_limit'),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  var oldPhotoCaptions = <?= json_encode(array_map('strval', $oldPhotoCaptions), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

  function photoLimit(name, fallback) {
    var value = officialFormEl ? parseInt(officialFormEl.getAttribute(name) || '', 10) : NaN;
    return isNaN(value) ? fallback : value;
  }

  function validatePhotos(showAlert) {
    if (!photoInput || !photoInput.files) { return true; }
    var files = Array.prototype.slice.call(photoInput.files);
    var maxFileBytes = photoLimit('data-max-photo-bytes', 5 * 1024 * 1024);
    var maxFileLabel = (officialFormEl && officialFormEl.getAttribute('data-max-photo-label')) || '5 MB';
    var maxTotalBytes = photoLimit('data-max-total-photo-bytes', 0);
    var maxTotalLabel = (officialFormEl && officialFormEl.getAttribute('data-max-total-label')) || maxFileLabel;
    var maxPhotos = photoLimit('data-max-photos', 20);
    var maxFileUploads = photoLimit('data-max-file-uploads', 0);
    var existingRemaining = 0;
    document.querySelectorAll('.existing-photo').forEach(function (card) {
      var deleteBox = card.querySelector('.photo-delete-check');
      if (!deleteBox || !deleteBox.checked) { existingRemaining++; }
    });

    var message = '';
    if (existingRemaining + files.length > maxPhotos) {
      message = photoLabels.countLimit.replace('{count}', maxPhotos);
    } else if (maxFileUploads > 0 && files.length > maxFileUploads) {
      message = photoLabels.uploadCountLimit.replace('{count}', maxFileUploads);
    } else {
      var totalBytes = 0;
      var largest = null;
      for (var i = 0; i < files.length; i++) {
        var file = files[i];
        var type = (file.type || '').toLowerCase();
        var extensionOk = /\.(jpe?g|png|webp)$/i.test(file.name || '');
        var typeOk = ['image/jpeg', 'image/png', 'image/webp'].indexOf(type) !== -1
          || (type === '' && extensionOk);
        if (!typeOk) {
          message = photoLabels.invalid.replace('{file}', file.name);
          break;
        }
        if (file.size > maxFileBytes) {
          message = photoLabels.tooLarge
            .replace('{file}', file.name)
            .replace('{limit}', maxFileLabel);
          break;
        }
        totalBytes += file.size;
        if (!largest || file.size > largest.size) { largest = file; }
      }
      if (!message && maxTotalBytes > 0 && totalBytes > maxTotalBytes) {
        message = photoLabels.totalTooLarge
          .replace('{file}', largest ? largest.name : '')
          .replace('{limit}', maxTotalLabel);
      }
    }

    photoInput.classList.toggle('is-invalid', message !== '');
    var inlineAlert = document.getElementById('officialPhotoAlert');
    if (message) {
      photoInput.setAttribute('aria-invalid', 'true');
      if (inlineAlert) {
        inlineAlert.textContent = message;
        inlineAlert.hidden = false;
      }
      if (showAlert !== false) { wizardAlert(message, 'danger'); }
      return false;
    }
    photoInput.removeAttribute('aria-invalid');
    if (inlineAlert) {
      inlineAlert.hidden = true;
      inlineAlert.textContent = '';
    }
    return true;
  }

  // شرح لكل صورة جديدة مختارة، بنفس ترتيب الملفات
  var captionsBox = document.getElementById('officialPhotoCaptions');
  photoInput.addEventListener('change', function () {
    var previousCaptions = Array.prototype.map.call(
      captionsBox.querySelectorAll('.new-photo-caption'),
      function (input) { return input.value; }
    );
    captionsBox.innerHTML = '';
    Array.prototype.forEach.call(photoInput.files, function (file, fileIndex) {
      var col = document.createElement('div');
      col.className = 'col-md-6';
      var label = document.createElement('label');
      label.className = 'form-label small fw-bold mb-1';
      label.textContent = file.name;
      var input = document.createElement('input');
      input.type = 'text';
      input.name = 'photo_captions[]';
      input.className = 'form-control form-control-sm new-photo-caption';
      input.placeholder = <?= json_encode(t('official_photo_caption_placeholder'), JSON_UNESCAPED_UNICODE) ?>;
      input.value = previousCaptions[fileIndex] || oldPhotoCaptions[fileIndex] || '';
      col.appendChild(label);
      col.appendChild(input);
      captionsBox.appendChild(col);
    });
    if (validatePhotos(true)) { wizardAlert(''); }
  });

  // تعتيم الصورة الحالية عند تعليمها للحذف
  document.querySelectorAll('.photo-delete-check').forEach(function (box) {
    box.addEventListener('change', function () {
      var card = box.closest('.existing-photo');
      if (card) {
        card.style.opacity = box.checked ? '0.45' : '';
      }
      if (validatePhotos(false)) { wizardAlert(''); }
    });
  });

  // ---- معالج الخطوات: تنقل + تحقق + مسودة محلية + معاينة ----
  var wizardForm = document.getElementById('officialReportForm');
  var wizardLabels = <?= json_encode([
      'progress' => t('official_wizard_progress'),
      'next' => t('official_wizard_next'),
      'continueAnyway' => t('official_wizard_continue_anyway'),
      'noLabsWarning' => t('official_wizard_no_places_warning'),
      'subjectRequired' => t('official_wizard_subject_required'),
      'typeRequired' => t('official_wizard_type_required'),
      'datesInvalid' => t('official_wizard_dates_invalid'),
      'stepLocked' => t('official_wizard_step_locked'),
      'semester' => t('official_wizard_preview_semester'),
      'period' => t('official_wizard_preview_period'),
      'campuses' => t('official_wizard_preview_campuses'),
      'empty' => t('official_wizard_preview_empty'),
      'labDevices' => t('official_lab_devices'),
      'classroomCapacity' => t('classrooms_capacity_value'),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  var isEditMode = wizardForm && wizardForm.getAttribute('data-is-edit') === '1';
  var currentStep = 1;
  var maxReachedStep = isEditMode ? 5 : 1;
  var noLabsWarned = false;
  var previewObjectUrls = [];
  var draftKey = 'uj_official_report_draft_v1';
  var draftTimer = null;

  function wizardAlert(message, type) {
    var alertBox = document.getElementById('officialWizardAlert');
    if (!alertBox) { return; }
    if (!message) {
      alertBox.hidden = true;
      alertBox.textContent = '';
      return;
    }
    alertBox.className = 'alert official-wizard-notice alert-' + (type || 'warning');
    alertBox.textContent = message;
    alertBox.hidden = false;
  }

  function markInvalid(element, invalid) {
    if (!element) { return; }
    element.classList.toggle('is-invalid', !!invalid);
    if (invalid) {
      element.setAttribute('aria-invalid', 'true');
    } else {
      element.removeAttribute('aria-invalid');
    }
  }

  function validateStep(step, shouldFocus) {
    if (step === 4) {
      if (!validatePhotos(true)) {
        if (shouldFocus && photoInput) { photoInput.focus(); }
        return false;
      }
      wizardAlert('');
      return true;
    }
    if (step !== 1) {
      return true;
    }
    var subject = document.getElementById('officialSubject');
    var dateFrom = document.getElementById('officialDateFrom');
    var dateTo = document.getElementById('officialDateTo');
    var typeInvalid = !typeSelect || typeSelect.value.trim() === '';
    var subjectInvalid = !subject || subject.value.trim() === '';
    var datesInvalid = !!(dateFrom && dateTo && dateFrom.value && dateTo.value && dateTo.value < dateFrom.value);
    markInvalid(typeSelect, typeInvalid);
    markInvalid(subject, subjectInvalid);
    markInvalid(dateFrom, datesInvalid);
    markInvalid(dateTo, datesInvalid);
    if (typeInvalid || subjectInvalid || datesInvalid) {
      wizardAlert(typeInvalid ? wizardLabels.typeRequired : (subjectInvalid ? wizardLabels.subjectRequired : wizardLabels.datesInvalid), 'danger');
      if (shouldFocus) {
        var target = typeInvalid ? typeSelect : (subjectInvalid ? subject : dateTo);
        if (target) { target.focus(); }
      }
      return false;
    }
    wizardAlert('');
    return true;
  }

  function previewTextKey(value) {
    return String(value || '')
      .replace(/[٠-٩]/g, function (digit) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(digit); })
      .replace(/[ً-ٰٟـ]/g, '')
      .toLowerCase()
      .replace(/[^\p{L}\p{N}]+/gu, ' ')
      .trim()
      .replace(/\s+/g, ' ');
  }

  function selectedScopePlaces() {
    var items = [];
    var seen = {};
    function add(item) {
      var building = (item.building || '').trim();
      var core = item.name || '';
      if (building && core.indexOf(building) === 0) {
        core = core.slice(building.length).replace(/^\s*[-–—:]\s*/, '');
      }
      core = core.replace(/^مبنى\s+[^-–—:]+\s*[-–—:]\s*/, '')
        .replace(/^(?:معمل|قاعة|مكتب|مستودع)\s*(?:رقم\s*)?/, '');
      var family = (item.type === 'lab' || item.type === 'classroom') ? 'learning' : item.type;
      var key = previewTextKey(item.campus) + '|' + family + '|' + previewTextKey(building) + '|' + previewTextKey(core);
      if (seen[key]) {
        var existing = items[seen[key] - 1];
        if (!existing.meta && item.meta) { existing.meta = item.meta; }
        else if (item.meta && existing.meta.indexOf(item.meta) === -1) { existing.meta += '، ' + item.meta; }
        return;
      }
      seen[key] = items.length + 1;
      items.push(item);
    }
    selectedLabBoxes().forEach(function (box) {
      var devices = parseInt(box.getAttribute('data-devices') || '0', 10) || 0;
      add({
        campus: (box.getAttribute('data-campus') || '').trim(),
        building: '',
        name: box.getAttribute('data-name') || '',
        label: box.getAttribute('data-name') || '',
        meta: devices > 0 ? wizardLabels.labDevices.replace('{count}', devices) : '',
        type: 'lab'
      });
    });
    selectedClassroomBoxes().forEach(function (box) {
      var capacity = parseInt(box.getAttribute('data-capacity') || '0', 10) || 0;
      add({
        campus: (box.getAttribute('data-campus') || '').trim(),
        building: (box.getAttribute('data-building') || '').trim(),
        name: box.getAttribute('data-name') || '',
        label: classroomLabel(box),
        meta: capacity > 0 ? wizardLabels.classroomCapacity.replace('{count}', capacity) : '',
        type: 'classroom'
      });
    });
    selectedPlaceBoxes().forEach(function (box) {
      add({
        campus: (box.getAttribute('data-campus') || '').trim(),
        building: (box.getAttribute('data-building') || '').trim(),
        name: box.getAttribute('data-name') || '',
        label: placeLabel(box),
        meta: '',
        type: box.getAttribute('data-place-type') || ''
      });
    });
    return items;
  }

  function cleanPreviewText(text, seenParagraphs) {
    seenParagraphs = seenParagraphs || {};
    var ticketSubjects = selectedTicketBoxes().map(function (box) {
      return (box.getAttribute('data-subject') || '').trim();
    }).filter(Boolean);
    var placeNames = selectedScopePlaces().reduce(function (names, place) {
      if (place.label) { names.push(place.label); }
      if (place.name) { names.push(place.name); }
      return names;
    }, []);
    var subject = fieldValue('officialSubject');
    var isTicketReport = ticketSubjects.length > 0 && /^(?:تقرير\s+بلاغات|أعمال\s+منجزة\s+من\s+(?:التذاكر|بلاغات))/.test(subject);
    var seenLines = {};
    var out = [];
    String(text || '').trim().split(/\n\s*\n/).forEach(function (paragraph) {
      var kept = [];
      paragraph.split('\n').forEach(function (rawLine) {
        var line = rawLine.trim();
        if (!line) { return; }
        if (/^(?:وقد\s+)?(?:شملت|شمل)\s+(?:البلاغات(?:\s+المختارة)?|الأعمال\s+المنجزة\s+من\s+التذاكر|التقرير\s+البلاغات\s+التالية(?:\s+بحالاتها\s+الموضحة)?)\s*(?:ما\s+يلي)?[:：]?$/.test(line)
          || /^(?:البلاغات\s+المشمولة\s+بالتقرير|أعمال\s+منجزة\s+من\s+التذاكر|المعامل\s+المشمولة|القاعات\s+المشمولة|المستودعات\s+والمكاتب\s+المشمولة|الأماكن\s+المشمولة|تفاصيل\s+العمل)[:：]?$/.test(line)) {
          return;
        }
        var bare = line.replace(/^[-•*]\s*/, '');
        var isTicketLine = ticketSubjects.some(function (ticketSubject) {
          if (bare === ticketSubject) { return true; }
          if (bare.indexOf(ticketSubject) !== 0) { return false; }
          var rest = bare.slice(ticketSubject.length).trim();
          return rest === '' || /^(?:\(|—|–|-|:|\||الحالة\b|تاريخ\b)/.test(rest);
        });
        if (isTicketLine) { return; }
        var placeHits = placeNames.filter(function (name) { return name && line.indexOf(name) !== -1; }).length;
        if (placeHits >= 2 && (line.indexOf('،') !== -1 || line.indexOf('؛') !== -1)
          && !/^(?:نفيد|نرفع|وقد|شاكرين)/.test(line) && line.indexOf('.') === -1) {
          return;
        }
        if (subject && previewTextKey(line) === previewTextKey(subject)) { return; }
        var lineKey = previewTextKey(line);
        if (lineKey && seenLines[lineKey]) { return; }
        seenLines[lineKey] = true;
        kept.push(line);
      });
      if (!kept.length) { return; }
      var cleanParagraph = kept.join('\n');
      if (isTicketReport) {
        cleanParagraph = cleanParagraph.split(/(?<=[.؟!])\s+/).map(function (sentence) {
          sentence = sentence.trim()
            .replace(/\s*(?:وقد\s+)?(?:شملت|شمل)\s+(?:البلاغات(?:\s+المختارة)?|الأعمال\s+المنجزة\s+من\s+التذاكر|التقرير\s+البلاغات\s+التالية(?:\s+بحالاتها\s+الموضحة)?)\s*(?:ما\s+يلي)?[:：]?\s*$/, '');
          if (/^نفيد\s+سعادتكم/.test(sentence)
            && /(?:تنزيل\s+وتثبيت\s+البرامج|تطوير\s+أنظمة\s+أجهزة|تطوير\s+قطع\s+أجهزة)/.test(sentence)) {
            return 'نرفع إلى سعادتكم تقرير البلاغات المشمولة بهذا التقرير، وذلك خلال الفترة الموضحة أعلاه.';
          }
          if (/^وقد\s+شمل\s+العمل\s+(?:حصر\s+البرامج|تحديث\s+أنظمة\s+التشغيل|ترقية\s+واستبدال\s+القطع)/.test(sentence)) {
            return 'وتوضح قائمة البلاغات حالة كل بلاغ والمكان المرتبط به والمسؤول عنه، بما يتيح متابعة ما تم إنجازه وما لا يزال قيد المعالجة.';
          }
          if (/^ومرفق\s+لكم\s+صور\s+توثيقية\s+من\s+المعامل\s+بعد\s+الانتهاء\s+من\s+أعمال\s+(?:تنزيل\s+البرامج|تطوير\s+الأنظمة|تطوير\s+القطع)/.test(sentence)) {
            return 'ومرفق لكم الصور التوثيقية المرتبطة بهذا التقرير.';
          }
          return sentence;
        }).filter(Boolean).join(' ');
      }
      if (selectedScopePlaces().length) {
        cleanParagraph = cleanParagraph
          .replace(/(على\s+أجهزة\s+|في\s+|أجهزة\s+)?(?:معامل|قاعات|مستودعات\s+ومكاتب)\s+.+?\s+بمقرات\s+.+?(?=،\s*(?:وذلك|في\s+الفترة)|\.|$)/u, '$1الأماكن المشمولة بهذا التقرير')
          .replace(/بمقرات\s+.+?(?=،\s*(?:وذلك|في\s+الفترة)|\.|$)/u, 'بالمقرات المشمولة بهذا التقرير');
      }
      var paragraphKey = previewTextKey(cleanParagraph);
      if (paragraphKey && seenParagraphs[paragraphKey]) { return; }
      seenParagraphs[paragraphKey] = true;
      out.push(cleanParagraph);
    });
    return { text: out.join('\n\n'), seenParagraphs: seenParagraphs };
  }

  function renderPreview() {
    var org = fieldValue('officialOrgLine') || 'إدارة المعامل والوسائل التعليمية';
    var orgEl = document.getElementById('officialPreviewOrg');
    var footerOrgEl = document.getElementById('officialPreviewFooterOrg');
    if (orgEl) { orgEl.textContent = org; }
    if (footerOrgEl) { footerOrgEl.textContent = org; }

    var subjectEl = document.getElementById('officialPreviewSubject');
    if (subjectEl) { subjectEl.textContent = fieldValue('officialSubject') || wizardLabels.empty; }

    var metaParts = [];
    if (fieldValue('officialSemester')) {
      metaParts.push(wizardLabels.semester + ': ' + fieldValue('officialSemester'));
    }
    if (fieldValue('officialDateFrom') && fieldValue('officialDateFrom') === fieldValue('officialDateTo')) {
      metaParts.push(fieldValue('officialDateFrom'));
    } else if (fieldValue('officialDateFrom') || fieldValue('officialDateTo')) {
      metaParts.push(wizardLabels.period + ': ' + [fieldValue('officialDateFrom'), fieldValue('officialDateTo')].filter(Boolean).join(' — '));
    }
    if (campusesValue() && selectedScopePlaces().length === 0) {
      metaParts.push(wizardLabels.campuses + ': ' + campusesValue());
    }
    var metaEl = document.getElementById('officialPreviewMeta');
    if (metaEl) {
      metaEl.textContent = metaParts.join(' | ');
      metaEl.hidden = metaParts.length === 0;
    }

    function fillParagraphs(element, text) {
      if (!element) { return; }
      element.innerHTML = '';
      String(text || '').trim().split(/\n\s*\n/).filter(function (part) {
        return part.trim() !== '';
      }).forEach(function (part) {
        var paragraph = document.createElement('p');
        part.trim().split('\n').forEach(function (line, index) {
          if (index > 0) { paragraph.appendChild(document.createElement('br')); }
          paragraph.appendChild(document.createTextNode(line));
        });
        element.appendChild(paragraph);
      });
    }

    var rawBodyText = bodyInput && bodyInput.value.trim() !== '' ? bodyInput.value : buildFromTemplate();
    var hasReportPhotos = Array.prototype.some.call(
      document.querySelectorAll('.existing-photo'),
      function (card) {
        var deleteBox = card.querySelector('.photo-delete-check');
        return !(deleteBox && deleteBox.checked);
      }
    ) || !!(photoInput && photoInput.files && photoInput.files.length)
      || selectedTicketBoxes().some(function (box) {
        return (parseInt(box.getAttribute('data-attachment-count') || '0', 10) || 0) > 0;
      });
    if (!hasReportPhotos) {
      rawBodyText = rawBodyText.replace(
        /\s*ومرفق لكم (?:الصور التوثيقية المرتبطة بهذا التقرير|صور توثيقية من المعامل بعد الانتهاء من أعمال (?:تنزيل البرامج وتجهيز الأجهزة|تطوير الأنظمة|تطوير القطع))\./g,
        ''
      );
    }
    var cleanedBody = cleanPreviewText(rawBodyText, {});
    fillParagraphs(document.getElementById('officialPreviewBody'), cleanedBody.text || wizardLabels.empty);

    var placesSection = document.getElementById('officialPreviewPlacesSection');
    var placesBox = document.getElementById('officialPreviewPlaces');
    if (placesBox) {
      placesBox.innerHTML = '';
      var placeGroups = [];
      var placesByCampusJs = {};
      selectedScopePlaces().forEach(function (place) {
        if (!placesByCampusJs[place.campus]) {
          placesByCampusJs[place.campus] = [];
          placeGroups.push(place.campus);
        }
        placesByCampusJs[place.campus].push(place);
      });
      placeGroups.forEach(function (campus) {
        if (campus) {
          var campusTitle = document.createElement('div');
          campusTitle.className = 'official-preview-campus';
          campusTitle.textContent = campus + ':';
          placesBox.appendChild(campusTitle);
        }
        var list = document.createElement('ul');
        placesByCampusJs[campus].forEach(function (place) {
          var item = document.createElement('li');
          item.textContent = place.label + (place.meta ? ' (' + place.meta + ')' : '');
          list.appendChild(item);
        });
        placesBox.appendChild(list);
      });
      if (placesSection) { placesSection.hidden = placeGroups.length === 0; }
    }

    var workDetails = cleanPreviewText(fieldValue('officialWorkDetails'), cleanedBody.seenParagraphs).text;
    var workSection = document.getElementById('officialPreviewWorkSection');
    if (workSection) { workSection.hidden = workDetails === ''; }
    fillParagraphs(document.getElementById('officialPreviewWorkDetails'), workDetails);

    var ticketsSection = document.getElementById('officialPreviewTicketsSection');
    var ticketsListEl = document.getElementById('officialPreviewTickets');
    var previewTicketBoxes = selectedTicketBoxes();
    if (ticketsListEl) {
      ticketsListEl.innerHTML = '';
      previewTicketBoxes.forEach(function (box) {
        var item = document.createElement('li');
        item.textContent = ticketWorkLine(box).replace(/^- /, '');
        ticketsListEl.appendChild(item);
      });
    }
    if (ticketsSection) { ticketsSection.hidden = previewTicketBoxes.length === 0; }

    var teamNames = [];
    var seenTeamNames = {};
    function addTeamName(name) {
      name = (name || '').trim();
      var key = previewTextKey(name);
      if (name && key && !seenTeamNames[key]) {
        seenTeamNames[key] = true;
        teamNames.push(name);
      }
    }
    document.querySelectorAll('.team-user-check:checked').forEach(function (box) {
      addTeamName(box.getAttribute('data-name'));
    });
    fieldValue('officialTeamExtra').split('\n').forEach(addTeamName);
    var teamSection = document.getElementById('officialPreviewTeamSection');
    var teamListEl = document.getElementById('officialPreviewTeam');
    if (teamListEl) {
      teamListEl.innerHTML = '';
      teamNames.forEach(function (name) {
        var item = document.createElement('li');
        item.textContent = '* ' + name;
        teamListEl.appendChild(item);
      });
    }
    if (teamSection) { teamSection.hidden = teamNames.length === 0; }

    previewObjectUrls.forEach(function (url) {
      if (window.URL && URL.revokeObjectURL) { URL.revokeObjectURL(url); }
    });
    previewObjectUrls = [];
    var previewPhotos = [];
    document.querySelectorAll('.existing-photo').forEach(function (card) {
      var deleteBox = card.querySelector('.photo-delete-check');
      if (deleteBox && deleteBox.checked) { return; }
      var captionInput = card.querySelector('.existing-photo-caption');
      var orderInput = card.querySelector('.existing-photo-order');
      previewPhotos.push({
        src: card.getAttribute('data-photo-src') || '',
        caption: captionInput ? captionInput.value.trim() : '',
        order: orderInput ? (parseInt(orderInput.value, 10) || 0) : 0
      });
    });
    previewPhotos.sort(function (a, b) { return a.order - b.order; });
    if (photoInput && photoInput.files && window.URL && URL.createObjectURL) {
      var newCaptions = document.querySelectorAll('.new-photo-caption');
      Array.prototype.forEach.call(photoInput.files, function (file, index) {
        var objectUrl = URL.createObjectURL(file);
        previewObjectUrls.push(objectUrl);
        previewPhotos.push({
          src: objectUrl,
          caption: newCaptions[index] ? newCaptions[index].value.trim() : '',
          order: 0
        });
      });
    }
    var ticketCaptionKeys = {};
    selectedTicketBoxes().forEach(function (box) {
      ticketCaptionKeys[previewTextKey(box.getAttribute('data-subject'))] = true;
    });
    var seenPhotoCaptions = {};
    var seenPhotoSources = {};
    previewPhotos = previewPhotos.filter(function (photo) {
      if (photo.src && seenPhotoSources[photo.src]) { return false; }
      if (photo.src) { seenPhotoSources[photo.src] = true; }
      var captionKey = previewTextKey(photo.caption);
      if (!captionKey || ticketCaptionKeys[captionKey] || seenPhotoCaptions[captionKey]) {
        photo.caption = '';
      } else {
        seenPhotoCaptions[captionKey] = true;
      }
      return true;
    });

    var photosBox = document.getElementById('officialPreviewPhotos');
    var noPhotos = document.getElementById('officialPreviewNoPhotos');
    if (photosBox) {
      photosBox.innerHTML = '';
      photosBox.classList.toggle('is-single', previewPhotos.length === 1);
      previewPhotos.forEach(function (photo) {
        if (!photo.src) { return; }
        var figure = document.createElement('figure');
        var image = document.createElement('img');
        image.src = photo.src;
        image.alt = photo.caption;
        figure.appendChild(image);
        if (photo.caption) {
          var caption = document.createElement('figcaption');
          caption.textContent = photo.caption;
          figure.appendChild(caption);
        }
        photosBox.appendChild(figure);
      });
    }
    if (noPhotos) { noPhotos.hidden = previewPhotos.length > 0; }
  }

  function showStep(step, options) {
    options = options || {};
    currentStep = Math.max(1, Math.min(5, step));
    document.querySelectorAll('[data-wizard-panel]').forEach(function (panel) {
      var isCurrent = parseInt(panel.getAttribute('data-wizard-panel'), 10) === currentStep;
      panel.hidden = !isCurrent;
      panel.classList.toggle('is-active', isCurrent);
      if (!panel.hasAttribute('tabindex')) { panel.setAttribute('tabindex', '-1'); }
    });
    document.querySelectorAll('[data-wizard-step]').forEach(function (button) {
      var number = parseInt(button.getAttribute('data-wizard-step'), 10);
      var available = isEditMode || number <= maxReachedStep;
      button.classList.toggle('is-active', number === currentStep);
      button.classList.toggle('is-complete', number < currentStep);
      button.classList.toggle('is-available', available);
      button.classList.toggle('is-locked', !available);
      button.setAttribute('aria-current', number === currentStep ? 'step' : 'false');
      button.setAttribute('aria-disabled', available ? 'false' : 'true');
    });
    var progressText = document.getElementById('officialWizardProgressText');
    if (progressText) {
      progressText.textContent = wizardLabels.progress
        .replace('{current}', currentStep)
        .replace('{total}', 5);
    }
    var progress = document.getElementById('officialWizardProgress');
    var progressBar = document.getElementById('officialWizardProgressBar');
    if (progress) { progress.setAttribute('aria-valuenow', currentStep); }
    if (progressBar) { progressBar.style.width = (currentStep / 5 * 100) + '%'; }

    var previousButton = document.getElementById('officialWizardPrevious');
    var nextButton = document.getElementById('officialWizardNext');
    var nextLabel = document.getElementById('officialWizardNextLabel');
    var saveButton = document.getElementById('officialWizardSave');
    if (previousButton) { previousButton.hidden = currentStep === 1; }
    if (nextButton) { nextButton.hidden = currentStep === 5; }
    if (saveButton) { saveButton.hidden = currentStep !== 5; }
    if (nextLabel && !(currentStep === 2 && noLabsWarned)) {
      nextLabel.textContent = wizardLabels.next;
    }
    if (currentStep === 3) {
      var ticketsFrom = document.getElementById('officialTicketsFrom');
      var ticketsTo = document.getElementById('officialTicketsTo');
      var periodChanged = false;
      if (ticketsFrom && !ticketsFrom.hasAttribute('data-touched')
          && ticketsFrom.value !== fieldValue('officialDateFrom')) {
        ticketsFrom.value = fieldValue('officialDateFrom');
        periodChanged = true;
      }
      if (ticketsTo && !ticketsTo.hasAttribute('data-touched')
          && ticketsTo.value !== fieldValue('officialDateTo')) {
        ticketsTo.value = fieldValue('officialDateTo');
        periodChanged = true;
      }
      if (periodChanged) { filterTickets(); }
    }
    if (currentStep === 5) { renderPreview(); }
    if (options.scroll !== false) {
      var head = document.querySelector('.official-wizard-head');
      if (head && head.scrollIntoView) {
        head.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }
    if (options.focus) {
      var activePanel = document.querySelector('[data-wizard-panel="' + currentStep + '"]');
      if (activePanel) { activePanel.focus({ preventScroll: true }); }
    }
  }

  function goToStep(step) {
    if (!isEditMode && step > maxReachedStep) {
      wizardAlert(wizardLabels.stepLocked, 'warning');
      validateStep(currentStep, true);
      return;
    }
    if (step > currentStep) {
      for (var checkStep = currentStep; checkStep < step; checkStep++) {
        if (!validateStep(checkStep, false)) {
          showStep(checkStep, { focus: true });
          validateStep(checkStep, true);
          return;
        }
      }
    }
    wizardAlert('');
    showStep(step, { focus: true });
  }

  document.querySelectorAll('[data-wizard-step]').forEach(function (button) {
    button.addEventListener('click', function () {
      goToStep(parseInt(button.getAttribute('data-wizard-step'), 10));
    });
  });

  var wizardNextButton = document.getElementById('officialWizardNext');
  if (wizardNextButton) {
    wizardNextButton.addEventListener('click', function () {
      if (!validateStep(currentStep, true)) { return; }
      if (currentStep === 2 && selectedLabBoxes().length === 0 && selectedClassroomBoxes().length === 0 && selectedPlaceBoxes().length === 0 && !noLabsWarned) {
        noLabsWarned = true;
        wizardAlert(wizardLabels.noLabsWarning, 'warning');
        var nextLabel = document.getElementById('officialWizardNextLabel');
        if (nextLabel) { nextLabel.textContent = wizardLabels.continueAnyway; }
        return;
      }
      wizardAlert('');
      maxReachedStep = Math.max(maxReachedStep, Math.min(5, currentStep + 1));
      showStep(currentStep + 1, { focus: true });
    });
  }
  var wizardPreviousButton = document.getElementById('officialWizardPrevious');
  if (wizardPreviousButton) {
    wizardPreviousButton.addEventListener('click', function () {
      wizardAlert('');
      showStep(currentStep - 1, { focus: true });
    });
  }

  function checkedValues(selector) {
    return Array.prototype.map.call(document.querySelectorAll(selector + ':checked'), function (box) {
      return box.value;
    });
  }

  function saveDraft() {
    if (isEditMode || !window.localStorage) { return; }
    var values = {};
    ['officialType', 'officialSubject', 'officialSemester', 'officialDateFrom', 'officialDateTo',
     'officialOrgLine', 'officialCampusesExtra', 'officialWorkDetails', 'officialBody', 'officialTeamExtra',
     'officialform_entity', 'officialform_building', 'officialform_lab', 'officialform_request_no',
     'officialform_manufacturer', 'officialform_model', 'officialform_quantity', 'officialform_device_status',
     'officialFormDeviceRows', 'officialFormTechnicianName', 'officialFormAdminName', 'officialFormDescription',
     'officialFormEntityExams', 'officialExamSemester', 'officialExamStart', 'officialExamEnd',
     'officialExamTechnicianName', 'officialExamAdminName',
     'officialFormBranch', 'officialInspectionDate', 'officialFormFindings']
      .forEach(function (id) {
        var element = document.getElementById(id);
        if (element) { values[id] = element.value; }
      });
    try {
      localStorage.setItem(draftKey, JSON.stringify({
        values: values,
        campuses: checkedValues('.campus-check'),
        manualCampuses: Array.from(manualCampusNames),
        labs: checkedValues('.official-lab-check'),
        classrooms: checkedValues('.official-classroom-check'),
        places: checkedValues('.official-place-check'),
        tickets: checkedValues('.official-ticket-check'),
        teamUsers: checkedValues('.team-user-check'),
        recommendation: checkedValues('input[name="form_recommendation"]'),
        examType: checkedValues('input[name="form_exam_type"]'),
        savedAt: new Date().toISOString()
      }));
    } catch (error) {
      // التخزين المحلي قد يكون معطلاً؛ النموذج يكمل بدون مسودة.
    }
  }

  function scheduleDraftSave() {
    if (isEditMode) { return; }
    window.clearTimeout(draftTimer);
    draftTimer = window.setTimeout(saveDraft, 350);
  }

  function restoreDraft() {
    // المسودة تُحذف فقط بعد نجاح الحفظ على الخادم (علم من الجلسة)،
    // لا عند مجرد الإرسال، حتى لا تضيع لو رفض الخادم الصور.
    if (wizardForm && wizardForm.getAttribute('data-clear-draft') === '1') {
      try { localStorage.removeItem(draftKey); } catch (error) {}
      return;
    }
    if (isEditMode || !window.localStorage) { return; }
    if (wizardForm && (wizardForm.getAttribute('data-has-old-input') === '1'
        || wizardForm.getAttribute('data-has-prefill') === '1')) {
      // مدخلات الخادم المستعادة/تعبئة التحويل أحدث من المسودة: لا نطمسها
      syncAllCampusCheckboxes();
      refreshLabsPicker();
      refreshClassroomsPicker();
      refreshPlacesPicker();
      refreshTicketsCount();
      filterTickets();
      saveDraft();
      return;
    }
    var rawDraft = null;
    try { rawDraft = localStorage.getItem(draftKey); } catch (error) { return; }
    if (!rawDraft) { return; }
    var draft;
    try { draft = JSON.parse(rawDraft); } catch (error) {
      try { localStorage.removeItem(draftKey); } catch (removeError) {}
      return;
    }
    if (!draft || typeof draft !== 'object') { return; }
    Object.keys(draft.values || {}).forEach(function (id) {
      var element = document.getElementById(id);
      if (element && typeof draft.values[id] === 'string') {
        element.value = draft.values[id];
      }
    });
    function restoreChecks(selector, values) {
      var allowed = Array.isArray(values) ? values.map(String) : [];
      document.querySelectorAll(selector).forEach(function (box) {
        box.checked = allowed.indexOf(String(box.value)) !== -1;
      });
    }
    restoreChecks('.campus-check', draft.campuses);
    restoreChecks('.official-lab-check', draft.labs);
    // مسودات قديمة بلا مفتاح قاعات: اترك التحديد الحالي كما هو
    if (Array.isArray(draft.classrooms)) {
      restoreChecks('.official-classroom-check', draft.classrooms);
    }
    if (Array.isArray(draft.places)) {
      restoreChecks('.official-place-check', draft.places);
    }
    restoreChecks('.official-ticket-check', draft.tickets);
    restoreChecks('.team-user-check', draft.teamUsers);
    if (Array.isArray(draft.recommendation)) {
      restoreChecks('input[name="form_recommendation"]', draft.recommendation);
    }
    if (Array.isArray(draft.examType)) {
      restoreChecks('input[name="form_exam_type"]', draft.examType);
    }
    manualCampusNames = new Set(
      Array.isArray(draft.manualCampuses)
        ? draft.manualCampuses.map(String)
        : Array.prototype.filter.call(
            document.querySelectorAll('.campus-check:checked'),
            function (box) {
              return !selectedLabBoxes().concat(selectedClassroomBoxes()).concat(selectedPlaceBoxes()).some(function (placeBox) {
                return (placeBox.getAttribute('data-campus') || '') === box.value;
              });
            }
          ).map(function (box) { return box.value; })
    );
    syncAllCampusCheckboxes();
    document.querySelectorAll('.official-lab-campus').forEach(function (group) {
      var hasSelected = !!group.querySelector('.official-lab-check:checked');
      if (hasSelected) { setCampusOpen(group, true); }
    });
    document.querySelectorAll('.official-classroom-campus').forEach(function (group) {
      var hasSelected = !!group.querySelector('.official-classroom-check:checked');
      if (hasSelected) { setCampusOpen(group, true); }
    });
    document.querySelectorAll('.official-place-campus').forEach(function (group) {
      var hasSelected = !!group.querySelector('.official-place-check:checked');
      if (hasSelected) { setCampusOpen(group, true); }
    });
    refreshLabsPicker();
    refreshClassroomsPicker();
    refreshPlacesPicker();
    refreshTicketsCount();
    filterTickets();
    var notice = document.getElementById('officialWizardDraftNotice');
    if (notice) { notice.hidden = false; }
  }

  var discardDraftButton = document.getElementById('officialWizardDiscardDraft');
  if (discardDraftButton) {
    discardDraftButton.addEventListener('click', function () {
      try { localStorage.removeItem(draftKey); } catch (error) {}
      window.location.reload();
    });
  }

  if (wizardForm) {
    wizardForm.addEventListener('input', function (event) {
      if (event.target && event.target.id !== 'officialLabsSearch'
          && event.target.id !== 'officialClassroomsSearch'
          && event.target.id !== 'officialTicketsSearch'
          && event.target.id !== 'officialTicketsFrom'
          && event.target.id !== 'officialTicketsTo') {
        scheduleDraftSave();
      }
      if (event.target && event.target.classList) {
        event.target.classList.remove('is-invalid');
      }
      if (currentStep === 5) { renderPreview(); }
    });
    wizardForm.addEventListener('change', function (event) {
      if (event.target && event.target.classList
          && (event.target.classList.contains('official-lab-check')
              || event.target.classList.contains('official-classroom-check'))) {
        noLabsWarned = false;
        var nextLabel = document.getElementById('officialWizardNextLabel');
        if (nextLabel && currentStep === 2) { nextLabel.textContent = wizardLabels.next; }
        if (selectedLabBoxes().length > 0 || selectedClassroomBoxes().length > 0 || selectedPlaceBoxes().length > 0) { wizardAlert(''); }
      }
      if (!event.target || event.target.type !== 'file') {
        scheduleDraftSave();
      }
      if (currentStep === 5) { renderPreview(); }
    });
    wizardForm.addEventListener('submit', function (event) {
      if (currentStep !== 5) {
        event.preventDefault();
        if (wizardNextButton) { wizardNextButton.click(); }
        return;
      }
      if (!validateStep(1, false)) {
        event.preventDefault();
        showStep(1, { focus: true });
        validateStep(1, true);
        return;
      }
      if (!validatePhotos(true)) {
        event.preventDefault();
        showStep(4, { focus: true });
        validatePhotos(true);
        if (photoInput) { photoInput.focus(); }
        return;
      }
      // لا حذف للمسودة هنا: الخادم قد يرفض، والحذف بعد نجاحه فقط
      saveDraft();
    });
  }

  // التوقيع: تبديل الخيار + لوحة رسم بالماوس/اللمس
  (function () {
    var canvas = document.getElementById('reportSignatureCanvas');
    var savedBox = document.getElementById('signatureSavedBox');
    var drawBox = document.getElementById('signatureDrawBox');
    document.querySelectorAll('.signature-mode-radio').forEach(function (radio) {
      radio.addEventListener('change', function () {
        if (savedBox) savedBox.hidden = radio.value !== 'saved';
        if (drawBox) drawBox.hidden = radio.value !== 'drawn';
      });
    });
    if (!canvas) return;
    var ctx = canvas.getContext('2d');
    ctx.lineWidth = 2.5; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#123';
    var drawing = false, dirty = false, last = null;
    function pos(e) {
      var r = canvas.getBoundingClientRect();
      return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height };
    }
    canvas.addEventListener('pointerdown', function (e) { drawing = true; last = pos(e); var cl = document.getElementById('reportSignatureCleared'); if (cl) cl.value = '0'; ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(last.x + 0.1, last.y + 0.1); ctx.stroke(); dirty = true; canvas.setPointerCapture(e.pointerId); e.preventDefault(); });
    canvas.addEventListener('pointermove', function (e) {
      if (!drawing) return;
      var p = pos(e);
      ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
      last = p; dirty = true; e.preventDefault();
    });
    ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
      canvas.addEventListener(ev, function () { drawing = false; });
    });
    var clear = document.getElementById('reportSignatureClear');
    if (clear) clear.addEventListener('click', function () {
      ctx.clearRect(0, 0, canvas.width, canvas.height); dirty = false;
      var hidden = document.getElementById('reportSignatureData');
      if (hidden) hidden.value = '';
      var cl = document.getElementById('reportSignatureCleared');
      if (cl) cl.value = '1';
      var existing = document.getElementById('reportSignatureExisting');
      if (existing) existing.hidden = true;
    });
    if (wizardForm) wizardForm.addEventListener('submit', function () {
      var hidden = document.getElementById('reportSignatureData');
      // رسم جديد يغلب؛ وبدونه تبقى قيمة مرجعة من خطأ خادم كما هي
      if (hidden && dirty) hidden.value = canvas.toDataURL('image/png');
    });
  })();

  restoreDraft();
  // المسودة قد ترجع نوع التقرير بعد إظهار الأقسام: وازِن الأقسام مع النوع المستعاد
  syncReportTypeSections();
  showStep(1, { scroll: false, focus: false });

})();
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
