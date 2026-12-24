<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$bookings   = $data['bookings'] ?? [];
$weekDays   = $data['week_days'] ?? [];
$filters    = $data['filters'] ?? [];
$places     = $data['places'] ?? ['lab' => [], 'classroom' => []];
$campuses   = $data['campuses'] ?? [];
$editing    = $data['editing'] ?? null;
$editingApproverOnly = !empty($data['editing_approver_only']);
$canCreateLab       = !empty($data['can_create_lab']);
$canCreateClassroom = !empty($data['can_create_classroom']);
$canCreate = $canCreateLab || $canCreateClassroom;
$bookedFor = $data['booked_for'] ?? ['users' => [], 'beneficiaries' => []];
$maintenanceAttention = $data['maintenance_attention'] ?? [];
$today = (string)($data['today'] ?? date('Y-m-d'));
$buildings = $data['buildings'] ?? [];
$employeeOptions = $data['employee_options'] ?? [];
$quickCounts = $data['quick_counts'] ?? [];
$isWeekRange = !empty($data['is_week_range']);
$advancedFiltersOpen = !empty($data['advanced_filters_open']);
$isLecturer = !empty($data['is_lecturer']);
$canExportBookings = !empty($data['can_export_bookings']);
$placeUsage = is_array($data['place_usage'] ?? null) ? $data['place_usage'] : [];
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$placeValue = fn($type, $id) => $type . ':' . (int)$id;
// اسم المكان معزول اتجاهياً حتى لا تنعكس مقاطعه (مبنى/رقم/معمل)
$placeBdi = fn($value): string => '<bdi class="booking-place-bidi">'
    . $h($value) . '</bdi>';
$editPlace = $editing ? $placeValue($editing->place_type, $editing->place_id) : '';
$editFor = '';
if ($editing) {
    if ((int)($editing->booked_by_user_id ?? 0) > 0) {
        $editFor = 'user:' . (int)$editing->booked_by_user_id;
    } elseif ((int)($editing->beneficiary_id ?? 0) > 0) {
        $editFor = 'beneficiary:' . (int)$editing->beneficiary_id;
    }
}
$weekdayKeys = ['bookings_day_sun', 'bookings_day_mon', 'bookings_day_tue',
    'bookings_day_wed', 'bookings_day_thu', 'bookings_day_fri', 'bookings_day_sat'];
$dayName = function (string $date) use ($weekdayKeys): string {
    return t($weekdayKeys[(int)date('w', strtotime($date))]);
};
$statusBadge = function ($booking) {
    return match ((string)$booking->status) {
        'pending' => '<span class="badge bg-warning text-dark">' . t('bookings_status_pending') . '</span>',
        'rejected' => '<span class="badge bg-danger">' . t('bookings_status_rejected') . '</span>',
        'cancelled' => '<span class="badge bg-secondary">' . t('bookings_status_cancelled') . '</span>',
        default => '<span class="badge bg-success">' . t('bookings_status_confirmed') . '</span>',
    };
};
$approvalEnabled = !empty($data['approval_enabled']);
$typeLabel = fn($type) => t($type === 'lab' ? 'bookings_type_lab' : ($type === 'office' ? 'bookings_type_office' : 'bookings_type_classroom'));
$maintBadge = fn($booking) => !empty($booking->maintenance_tickets)
    ? ' <span class="badge booking-maint-badge"><i class="bi bi-tools"></i> ' . t('bookings_maint_badge') . '</span>' : '';
$placeWarning = function ($place): string {
    $parts = [];
    if ((int)($place['open_tickets'] ?? 0) > 0) {
        $parts[] = t('bookings_warn_open_tickets', ['count' => (int)$place['open_tickets']]);
    }
    if ((int)($place['readiness'] ?? 0) < 100) {
        $parts[] = t('bookings_warn_readiness', ['percent' => (int)$place['readiness']]);
    }
    return $parts === [] ? '' : t('bookings_warn_place', [
        'place' => (string)$place['name'], 'details' => implode(' ', $parts),
    ]) . ' ' . t('bookings_warn_allowed');
};
$equipmentLabels = function ($place): string {
    $labels = [];
    foreach ((array)($place['equipment'] ?? []) as $key => $value) {
        $labels[] = $value === true ? (string)$key : (string)$value;
    }
    return implode('، ', array_slice(array_unique($labels), 0, 6));
};
$oldInput = is_array($data['booking_old_input'] ?? null) ? $data['booking_old_input'] : [];
$prefill = is_array($data['booking_prefill'] ?? null) ? $data['booking_prefill'] : [];
$formOpen = !empty($data['booking_form_open']) || $editing || $oldInput !== [] || $prefill !== [];
$formValue = function (string $key, $default = '') use ($oldInput, $prefill) {
    if (array_key_exists($key, $oldInput)) {
        return (string)$oldInput[$key];
    }
    if (array_key_exists($key, $prefill) && (string)$prefill[$key] !== '') {
        return (string)$prefill[$key];
    }
    return (string)$default;
};
$selectedPlace = $formValue('place', $editPlace);
// نوع المكان أولاً: معامل وقاعات فقط. حجز مكتب قديم عند تعديله
// لا يظهر نوعه هنا؛ يجب اختيار معمل أو قاعة لحفظ التعديل
$bookingPlaceTypes = [];
foreach (['lab' => $canCreateLab, 'classroom' => $canCreateClassroom]
         as $placeType => $canCreateType) {
    if ($canCreateType || ($editing && $editing->place_type === $placeType)) {
        $bookingPlaceTypes[] = $placeType;
    }
}
$selectedPlaceType = '';
if (preg_match('/^(lab|classroom):\d+$/', $selectedPlace, $placeTypeMatch)
    && in_array($placeTypeMatch[1], $bookingPlaceTypes, true)) {
    $selectedPlaceType = $placeTypeMatch[1];
} elseif ($bookingPlaceTypes !== []) {
    $selectedPlaceType = $bookingPlaceTypes[0];
}
$bookingPlaceTypeLabels = [
    'lab' => t('bookings_type_labs'),
    'classroom' => t('bookings_type_classrooms'),
];
$bookingPlaceTypeCounts = [];
foreach ($bookingPlaceTypes as $placeType) {
    $bookingPlaceTypeCounts[$placeType] = 0;
    foreach (($places[$placeType] ?? []) as $campusPlaces) {
        $bookingPlaceTypeCounts[$placeType] += count((array)$campusPlaces);
    }
}
$selectedFor = $formValue('booked_for', $editFor);
$formBookedByName = $formValue('booked_by_name',
    $editing && $editFor === '' ? $editing->booked_by_name : '');
$formStatus = $formValue('status', $editing->status ?? 'confirmed');
$formDate = $formValue('booking_date', $editing->booking_date
    ?? (($filters['date_from'] ?? '') !== '' ? $filters['date_from'] : $today));
$repeatChecked = $formValue('repeat_weekly') !== '';
$repeatWeeks = max(2, min(16, (int)$formValue('repeat_weeks', '4')));
// أيام التكرار: من الإدخال السابق/المُعبأ مسبقاً (سلسلة مفصولة بفواصل)،
// وإلا يوم تاريخ الحجز نفسه. وجود المفتاح فارغاً في الإدخال السابق يعني
// أن المستخدم ألغى تحديد جميع الأيام، فلا يُستبدل بالافتراضي
$repeatDaysRaw = null;
if (array_key_exists('repeat_days', $oldInput)) {
    $repeatDaysRaw = $oldInput['repeat_days'];
} elseif (array_key_exists('repeat_days', $prefill)
    && (is_array($prefill['repeat_days'])
        ? $prefill['repeat_days'] !== []
        : (string)$prefill['repeat_days'] !== '')) {
    $repeatDaysRaw = $prefill['repeat_days'];
}
if ($repeatDaysRaw === null) {
    $anchorTime = strtotime($formDate) ?: strtotime($today);
    $anchorWeekday = (int)date('w', $anchorTime);
    // الجمعة والسبت غير متاحين للتكرار حالياً
    $repeatDays = $anchorWeekday <= 4 ? [$anchorWeekday] : [];
} else {
    $repeatDays = [];
    foreach ((array)(is_array($repeatDaysRaw)
        ? $repeatDaysRaw : explode(',', (string)$repeatDaysRaw)) as $day) {
        $day = trim((string)$day);
        if ($day !== '' && ctype_digit($day) && (int)$day <= 4) {
            $repeatDays[(int)$day] = (int)$day;
        }
    }
    $repeatDays = array_values($repeatDays);
    sort($repeatDays);
}
$repeatEndMode = $formValue('repeat_end_mode', 'weeks') === 'until' ? 'until' : 'weeks';
$repeatUntil = $formValue('repeat_until');
$repeatUntilMax = strtotime($formDate)
    ? date('Y-m-d', strtotime($formDate . ' +111 days')) : '';
$editingSeriesCount = (int)($data['editing_series_count'] ?? 0);
$editingInSeries = $editing && !empty($editing->recurrence_group)
    && $editingSeriesCount > 1;
$editScope = $formValue('edit_scope', 'single') === 'series' ? 'series' : 'single';
$attentionIds = [];
foreach ($maintenanceAttention as $attentionItem) {
    if (!empty($attentionItem['booking']->id)) {
        $attentionIds[(int)$attentionItem['booking']->id] = true;
    }
}

$filterBase = array_filter([
    'week' => (string)($data['week_start'] ?? $today),
    'view' => (string)($filters['view'] ?? 'week'),
    'campus' => (string)($filters['campus'] ?? ''),
    'building' => (string)($filters['building'] ?? ''),
    'place' => (string)($filters['place'] ?? ''),
    'place_type' => (string)($filters['place_type'] ?? ''),
    'date_from' => (string)($filters['date_from'] ?? ''),
    'date_to' => (string)($filters['date_to'] ?? ''),
    'status' => (string)($filters['status'] ?? ''),
    'employee' => (int)($filters['employee'] ?? 0),
    'condition' => (string)($filters['condition'] ?? ''),
    'preset' => (string)($filters['preset'] ?? ''),
    'quick' => (string)($filters['quick'] ?? ''),
    'mine' => !empty($filters['mine']) ? 1 : 0,
], fn($value) => $value !== '' && $value !== 0);
$queryWith = function (array $overrides = [], array $remove = []) use ($filterBase): array {
    $query = array_merge($filterBase, $overrides);
    foreach ($remove as $key) {
        unset($query[$key]);
    }
    return array_filter($query, fn($value) => $value !== '' && $value !== 0);
};
$weekQuery = fn(string $week): array => $queryWith(
    ['week' => $week, 'view' => 'week'],
    ['date_from', 'date_to', 'mine', 'preset', 'quick']
);
$monthLabel = fn(string $date): string => t('bookings_month_' . max(1, min(12, (int)date('n', strtotime($date)))));
// سمات منتقي المكان القابل للبحث: بيانات المكان الظاهر فقط،
// واستخدام المستخدم الحالي نفسه لترتيب الأكثر حجزاً لديه
$placeUsageRank = array_flip(array_keys($placeUsage));
$placeOptionAttrs = function ($place) use ($h, $typeLabel, $placeUsage, $placeUsageRank): string {
    $key = (string)$place['type'] . ':' . (int)$place['id'];
    return ' data-place-name="' . $h($place['name']) . '"'
        . ' data-place-type="' . $h($place['type']) . '"'
        . ' data-type-label="' . $h($typeLabel($place['type'])) . '"'
        . ' data-campus="' . $h($place['campus'] ?? '') . '"'
        . ' data-building="' . $h($place['building'] ?? '') . '"'
        . ' data-usage-count="' . (int)($placeUsage[$key]['count'] ?? 0) . '"'
        . ' data-usage-rank="' . (isset($placeUsageRank[$key]) ? (int)$placeUsageRank[$key] : 999) . '"';
};
$pickerAttrs = function (string $placeholder) use ($h): string {
    return ' data-place-picker="1"'
        . ' data-picker-placeholder="' . $h($placeholder) . '"'
        . ' data-picker-label="' . $h(t('bookings_place_search_label')) . '"'
        . ' data-picker-clear="' . $h(t('bookings_place_search_clear')) . '"'
        . ' data-picker-toggle="' . $h(t('bookings_place_search_toggle')) . '"'
        . ' data-picker-none="' . $h(t('bookings_place_search_none')) . '"'
        . ' data-picker-recent="' . $h(t('bookings_place_search_recent')) . '"'
        . ' data-picker-hint="' . $h(t('bookings_place_search_hint')) . '"'
        . ' data-picker-required="' . $h(t('bookings_place_search_required')) . '"'
        . ' data-picker-mismatch="' . $h(t('bookings_place_search_mismatch')) . '"';
};
// أزرار نسخ الحجز وإضافته إلى التقويم لبطاقة واحدة
$bookingExtraActions = function ($booking, string $btnClass = 'btn-sm') use ($h): string {
    ob_start();
    if (!empty($booking->can_copy)): ?>
      <a class="btn <?= $btnClass ?> btn-outline-primary"
         href="<?= $h(url('bookings/copy', ['id' => (int)$booking->id])) ?>">
        <i class="bi bi-copy" aria-hidden="true"></i> <?= t('bookings_copy') ?>
      </a>
    <?php endif;
    if (!empty($booking->can_calendar)): ?>
      <a class="btn <?= $btnClass ?> btn-outline-secondary"
         href="<?= $h(url('bookings/ics', ['id' => (int)$booking->id])) ?>">
        <i class="bi bi-calendar-plus" aria-hidden="true"></i> <?= t('bookings_calendar_ics') ?>
      </a>
      <?php if (!empty($booking->google_calendar_url)): ?>
        <a class="btn <?= $btnClass ?> btn-outline-secondary" target="_blank" rel="noopener noreferrer"
           href="<?= $h($booking->google_calendar_url) ?>">
          <i class="bi bi-google" aria-hidden="true"></i> <?= t('bookings_calendar_google') ?>
        </a>
      <?php endif;
    endif;
    return (string)ob_get_clean();
};
$bookingCard = function ($booking, bool $compact = false) use (
    $h, $dayName, $statusBadge, $maintBadge, $typeLabel, $attentionIds,
    $bookingExtraActions, $placeBdi
): string {
    $date = (string)$booking->booking_date;
    $placeMeta = [$typeLabel($booking->place_type)];
    foreach (['building', 'campus'] as $field) {
        $value = trim((string)($booking->$field ?? ''));
        if ($value !== '' && stripos((string)$booking->place_name, $value) === false) {
            $placeMeta[] = $value;
        }
    }
    ob_start();
    ?>
    <article class="booking-card<?= $compact ? ' booking-card--compact' : '' ?> h-100<?= in_array($booking->status, ['cancelled', 'rejected'], true) ? ' booking-card--cancelled' : '' ?><?= $booking->status === 'pending' ? ' booking-card--pending' : '' ?><?= !empty($booking->maintenance_tickets) ? ' booking-affected' : '' ?>">
      <div class="booking-card__head">
        <div class="booking-date-badge" aria-label="<?= $h($dayName($date) . ' ' . $date) ?>">
          <span><?= $h(t('bookings_month_' . max(1, min(12, (int)date('n', strtotime($date)))))) ?></span>
          <strong dir="ltr"><?= $h(date('j', strtotime($date))) ?></strong>
        </div>
        <div class="booking-card__heading">
          <h6 class="booking-card__title"><?= $h($booking->title) ?></h6>
          <div class="booking-card__time">
            <i class="bi bi-clock" aria-hidden="true"></i>
            <span><?= $h($dayName($date)) ?></span>
            <span dir="ltr"><?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?></span>
          </div>
        </div>
      </div>
      <div class="booking-card__badges">
        <?= $statusBadge($booking) ?><?= $maintBadge($booking) ?>
      </div>
      <dl class="booking-card__details">
        <div>
          <dt><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= t('bookings_place') ?></dt>
          <dd>
            <strong><?= $placeBdi($booking->place_name) ?></strong>
            <span><?= implode(' · ', array_map($placeBdi, $placeMeta)) ?></span>
          </dd>
        </div>
        <div>
          <dt><i class="bi bi-person" aria-hidden="true"></i> <?= t('bookings_booker') ?></dt>
          <dd><?= $h($booking->booked_by_name) ?></dd>
        </div>
        <?php if ((string)$booking->status === 'pending'): ?>
          <div>
            <dt><i class="bi bi-hourglass-split" aria-hidden="true"></i> <?= t((string)($booking->approval_stage ?? '') === 'direct_manager'
              ? 'bookings_approval_stage_direct' : 'bookings_approval_stage_section') ?></dt>
            <dd>
              <span><?= t('bookings_pending_hold') ?></span>
              <?php if (!empty($booking->can_see_private)
                  && trim((string)($booking->direct_manager_name ?? '')) !== ''): ?>
                <span><?= $h(t('bookings_approval_direct_manager', [
                  'name' => (string)$booking->direct_manager_name])) ?></span>
              <?php endif; ?>
              <?php if (!empty($booking->can_see_private)
                  && trim((string)($booking->direct_approval_by_name ?? '')) !== ''): ?>
                <span><?= $h(t('bookings_approval_direct_approved_by', [
                  'name' => (string)$booking->direct_approval_by_name])) ?></span>
              <?php endif; ?>
              <?php if (!empty($booking->can_see_private)
                  && trim((string)($booking->direct_approval_reason ?? '')) !== ''): ?>
                <span><?= $h(t('bookings_approval_direct_decision_reason', [
                  'reason' => (string)$booking->direct_approval_reason])) ?></span>
              <?php endif; ?>
            </dd>
          </div>
        <?php endif; ?>
        <?php if (!empty($booking->can_see_private)
            && trim((string)($booking->approval_reason ?? '')) !== ''
            && in_array((string)$booking->status, ['confirmed', 'rejected'], true)): ?>
          <div>
            <dt><i class="bi bi-clipboard-check" aria-hidden="true"></i> <?= t('bookings_status') ?></dt>
            <dd>
              <?php if (trim((string)($booking->approval_by_name ?? '')) !== ''): ?>
                <span><?= $h(t('bookings_approval_decided_by', [
                    'decision' => t((string)$booking->status === 'rejected'
                        ? 'bookings_status_rejected' : 'bookings_status_confirmed'),
                    'name' => (string)$booking->approval_by_name,
                ])) ?></span>
              <?php endif; ?>
              <span><?= $h(t('bookings_approval_reason', [
                  'reason' => (string)$booking->approval_reason])) ?></span>
            </dd>
          </div>
        <?php endif; ?>
        <?php if (!empty($booking->can_see_private)
            && trim((string)($booking->purpose ?? '')) !== ''): ?>
          <div>
            <dt><i class="bi bi-bullseye" aria-hidden="true"></i> <?= t('bookings_purpose') ?></dt>
            <dd><?= $h($booking->purpose) ?></dd>
          </div>
        <?php endif; ?>
        <?php if (!empty($booking->can_see_private)
            && trim((string)($booking->notes ?? '')) !== ''): ?>
          <div>
            <dt><i class="bi bi-sticky" aria-hidden="true"></i> <?= t('bookings_notes') ?></dt>
            <dd><?= $h($booking->notes) ?></dd>
          </div>
        <?php endif; ?>
      </dl>
      <div class="booking-card__actions no-print">
        <button type="button" class="btn btn-sm btn-outline-secondary booking-history-btn"
                data-booking-id="<?= (int)$booking->id ?>"
                data-bs-toggle="modal" data-bs-target="#booking-history-modal">
          <i class="bi bi-clock-history" aria-hidden="true"></i> <?= t('bookings_history') ?>
        </button>
        <?= $bookingExtraActions($booking) ?>
          <?php if (isset($attentionIds[(int)$booking->id])): ?>
            <a class="btn btn-sm btn-warning" href="#booking-maintenance-<?= (int)$booking->id ?>">
              <i class="bi bi-arrow-left-right"></i> <?= t('bookings_view_alternatives') ?>
            </a>
          <?php endif; ?>
          <?php if (!empty($booking->reminder_whatsapp_url)): ?>
            <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
               href="<?= $h($booking->reminder_whatsapp_url) ?>">
              <i class="bi bi-whatsapp"></i> <?= t('bookings_reminder_whatsapp') ?>
            </a>
          <?php endif; ?>
          <?php if (!empty($booking->can_approve)): ?>
            <form method="POST" action="<?= url('bookings/approve') ?>" class="booking-approval-form">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
              <?php if (!empty($booking->recurrence_group)): ?>
                <select class="form-select form-select-sm" name="approval_scope"
                        aria-label="<?= $h(t('bookings_approval_scope_label')) ?>">
                  <option value="single" selected><?= t('bookings_approval_scope_single') ?></option>
                  <option value="series"><?= t('bookings_approval_scope_series') ?></option>
                </select>
              <?php endif; ?>
              <button type="submit" class="btn btn-sm btn-success">
                <i class="bi bi-check2-circle"></i> <?= t('bookings_approve') ?>
              </button>
            </form>
            <form method="POST" action="<?= url('bookings/reject') ?>" class="booking-approval-form booking-reject-form">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
              <?php if (!empty($booking->recurrence_group)): ?>
                <select class="form-select form-select-sm" name="approval_scope"
                        aria-label="<?= $h(t('bookings_approval_scope_label')) ?>">
                  <option value="single" selected><?= t('bookings_approval_scope_single') ?></option>
                  <option value="series"><?= t('bookings_approval_scope_series') ?></option>
                </select>
              <?php endif; ?>
              <input type="text" class="form-control form-control-sm" name="approval_reason"
                     maxlength="500" required
                     placeholder="<?= $h(t('bookings_approval_reason_placeholder')) ?>"
                     aria-label="<?= $h(t('bookings_approval_reason_label')) ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger">
                <i class="bi bi-x-circle"></i> <?= t('bookings_reject') ?>
              </button>
            </form>
          <?php endif; ?>
          <?php if (!empty($booking->can_manage) || !empty($booking->can_approve)): ?>
            <a class="btn btn-sm btn-outline-primary"
               href="<?= url('bookings/index', ['edit' => (int)$booking->id]) ?>#booking-form-card">
              <i class="bi bi-pencil"></i> <?= t('bookings_edit') ?>
            </a>
            <?php if (!empty($booking->can_manage) && !in_array($booking->status, ['cancelled', 'rejected'], true)): ?>
              <?php if (!empty($booking->recurrence_group)): ?>
                <form method="POST" action="<?= url('bookings/cancel') ?>" class="booking-cancel-form"
                      onsubmit="return confirm(this.cancel_scope.value === 'series' ? <?= $h(json_encode(t('bookings_cancel_series_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?> : <?= $h(json_encode(t('bookings_cancel_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                  <select class="form-select form-select-sm booking-cancel-scope" name="cancel_scope"
                          aria-label="<?= $h(t('bookings_cancel_scope')) ?>">
                    <option value="single" selected><?= t('bookings_cancel_scope_single') ?></option>
                    <option value="series"><?= t('bookings_cancel_scope_series') ?></option>
                  </select>
                  <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-x-circle"></i> <?= t('bookings_cancel') ?>
                  </button>
                </form>
              <?php else: ?>
                <form method="POST" action="<?= url('bookings/cancel') ?>"
                      onsubmit="return confirm(<?= $h(json_encode(t('bookings_cancel_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-x-circle"></i> <?= t('bookings_cancel') ?>
                  </button>
                </form>
              <?php endif; ?>
            <?php endif; ?>
          <?php endif; ?>
      </div>
    </article>
    <?php
    return (string)ob_get_clean();
};
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-calendar-week text-primary"></i> <?= t('bookings_title') ?></h1>
      <div class="page-sub"><?= t('bookings_subtitle') ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <?php if (!empty($data['can_view_lab']) || !empty($data['can_view_classroom'])): ?>
      <a class="btn btn-outline-primary" href="<?= url('bookings/analytics') ?>">
        <i class="bi bi-bar-chart-line"></i> <?= t('bookings_analytics_open') ?>
      </a>
      <?php endif; ?>
      <?php if ($canExportBookings): ?>
        <a class="btn btn-outline-success"
           href="<?= $h(url('bookings/export', $filterBase)) ?>">
          <i class="bi bi-file-earmark-excel"></i> <?= t('bookings_export_excel') ?>
        </a>
      <?php endif; ?>
      <a class="btn btn-outline-primary" target="_blank" rel="noopener"
         href="<?= $h(url('bookings/print', $filterBase)) ?>">
        <i class="bi bi-printer"></i> <?= t('bookings_print_schedule') ?>
      </a>
      <a class="btn btn-light border" href="<?= url('bookings/index', $weekQuery((string)$data['prev_week'])) ?>">
        <i class="bi bi-chevron-right"></i> <?= t('bookings_prev_week') ?>
      </a>
      <a class="btn btn-light border" href="<?= url('bookings/index', $weekQuery($today)) ?>"><?= t('bookings_this_week') ?></a>
      <a class="btn btn-light border" href="<?= url('bookings/index', $weekQuery((string)$data['next_week'])) ?>">
        <?= t('bookings_next_week') ?> <i class="bi bi-chevron-left"></i>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('bookings_msg'); } ?>

  <?php $waitlistEntries = $data['waitlist_entries'] ?? []; ?>
  <?php if (!empty($waitlistEntries)): ?>
  <section class="cardx p-3 mb-4 booking-waitlist-panel" id="booking-waitlist">
    <h5 class="fw-bold mb-1">
      <i class="bi bi-hourglass-split"></i>
      <?= t('bookings_waitlist_panel_title', ['count' => count($waitlistEntries)]) ?>
    </h5>
    <div class="small text-muted mb-3"><?= t('bookings_waitlist_panel_hint') ?></div>
    <div class="row g-3">
      <?php foreach ($waitlistEntries as $entry): ?>
        <?php $isOffered = (string)$entry->status === 'offered'; ?>
        <div class="col-12 col-xl-6">
          <article class="booking-waitlist-card<?= $isOffered ? ' booking-waitlist-card--offered' : '' ?> p-3 h-100">
            <div class="booking-card__head">
              <div class="booking-date-badge">
                <span><?= $h($monthLabel((string)$entry->booking_date)) ?></span>
                <strong dir="ltr"><?= $h(date('j', strtotime((string)$entry->booking_date))) ?></strong>
              </div>
              <div class="booking-card__heading">
                <h6 class="booking-card__title"><?= $h($entry->title) ?></h6>
                <div class="booking-card__time">
                  <i class="bi bi-clock" aria-hidden="true"></i>
                  <span><?= $h($dayName((string)$entry->booking_date)) ?></span>
                  <span dir="ltr"><?= $h($entry->booking_date) ?> <?= $h(substr((string)$entry->start_time, 0, 5)) ?>–<?= $h(substr((string)$entry->end_time, 0, 5)) ?></span>
                </div>
                <div class="booking-card__badges">
                  <span class="badge <?= $isOffered ? 'bg-success' : 'bg-secondary' ?>">
                    <?= t($isOffered ? 'bookings_waitlist_offered' : 'bookings_waitlist_waiting') ?>
                  </span>
                </div>
              </div>
            </div>
            <div class="small text-muted mt-2">
              <?= $placeBdi($typeLabel($entry->place_type)) ?> · <?= $placeBdi($entry->place_name) ?>
              <?php if (trim((string)$entry->campus) !== ''): ?>· <?= $placeBdi($entry->campus) ?><?php endif; ?>
              <?php if (trim((string)$entry->building) !== ''): ?>· <?= $placeBdi($entry->building) ?><?php endif; ?>
            </div>
            <?php if ((string)$entry->place_type === 'office'): ?>
              <div class="small text-warning-emphasis mt-2"><?= t('bookings_waitlist_office_legacy_note') ?></div>
            <?php endif; ?>
            <?php if (!$isOffered): ?>
              <div class="fw-bold mt-2">
                <?= t('bookings_waitlist_position', ['position' => (int)($entry->position ?? 1)]) ?>
              </div>
            <?php elseif (!empty($entry->offer_expires_at)): ?>
              <div class="fw-bold mt-2">
                <?= t('bookings_waitlist_offer_expires', [
                    'datetime' => date('Y-m-d H:i', strtotime((string)$entry->offer_expires_at))]) ?>
              </div>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2 mt-3">
              <?php if ($isOffered && !empty($entry->can_claim)): ?>
                <form method="POST" action="<?= url('bookings/waitlist-claim') ?>">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <input type="hidden" name="id" value="<?= (int)$entry->id ?>">
                  <button type="submit" class="btn btn-success">
                    <i class="bi bi-calendar-check"></i> <?= t('bookings_waitlist_claim') ?>
                  </button>
                </form>
              <?php endif; ?>
              <form method="POST" action="<?= url('bookings/waitlist-leave') ?>"
                    onsubmit="return confirm(<?= $h(json_encode(t('bookings_waitlist_leave_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="id" value="<?= (int)$entry->id ?>">
                <button type="submit" class="btn btn-outline-danger">
                  <i class="bi bi-x-circle"></i> <?= t('bookings_waitlist_leave') ?>
                </button>
              </form>
            </div>
          </article>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if (!empty($maintenanceAttention)): ?>
  <div class="cardx p-3 mb-4 booking-maint-panel">
    <h5 class="fw-bold mb-1">
      <i class="bi bi-tools"></i>
      <?= t('bookings_maint_title', ['count' => count($maintenanceAttention)]) ?>
    </h5>
    <div class="small mb-3"><?= t('bookings_maint_hint') ?></div>
    <div class="row g-3">
      <?php foreach ($maintenanceAttention as $item): ?>
        <?php $booking = $item['booking']; ?>
        <div class="col-12 col-xl-6">
          <div class="booking-maint-card booking-card--attention p-3 h-100" id="booking-maintenance-<?= (int)$booking->id ?>">
            <div class="booking-card__head">
              <div class="booking-date-badge">
                <span><?= $h($monthLabel((string)$booking->booking_date)) ?></span>
                <strong dir="ltr"><?= $h(date('j', strtotime((string)$booking->booking_date))) ?></strong>
              </div>
              <div class="booking-card__heading">
                <h6 class="booking-card__title"><?= $h($booking->title) ?></h6>
                <div class="booking-card__time">
                  <i class="bi bi-clock" aria-hidden="true"></i>
                  <span><?= $h($dayName((string)$booking->booking_date)) ?></span>
                  <span dir="ltr"><?= $h($booking->booking_date) ?> <?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?></span>
                </div>
                <div class="booking-card__badges"><?= $statusBadge($booking) ?><?= $maintBadge($booking) ?></div>
              </div>
            </div>
            <div class="small text-muted mt-1">
              <?= $placeBdi($typeLabel($booking->place_type)) ?> · <?= $placeBdi($booking->place_name) ?>
              <?php if (trim((string)$booking->campus) !== ''): ?>· <?= $placeBdi($booking->campus) ?><?php endif; ?>
              <?php if (trim((string)$booking->building) !== ''): ?>· <?= $placeBdi($booking->building) ?><?php endif; ?>
              · <?= t('bookings_booker') ?>: <?= $h($booking->booked_by_name) ?>
            </div>
            <?php if (!empty($booking->can_see_private)
                && trim((string)($booking->purpose ?? '')) !== ''): ?>
              <div class="small mt-1"><span class="fw-bold"><?= t('bookings_purpose') ?>:</span> <?= $h($booking->purpose) ?></div>
            <?php endif; ?>
            <?php if (!empty($booking->can_see_private)
                && trim((string)($booking->notes ?? '')) !== ''): ?>
              <div class="small mt-1"><span class="fw-bold"><?= t('bookings_notes') ?>:</span> <?= $h($booking->notes) ?></div>
            <?php endif; ?>
            <?php if (!empty($item['tickets'])): ?>
              <div class="small mt-1">
                <?= t('bookings_maint_tickets', ['tickets' => implode('، ', array_map(fn($id) => '#' . (int)$id, $item['tickets']))]) ?>
              </div>
            <?php endif; ?>

            <div class="fw-bold mt-3 mb-2"><?= t('bookings_maint_alternatives') ?></div>
            <?php if (empty($item['alternatives'])): ?>
              <div class="small text-muted"><?= t('bookings_maint_no_alternatives') ?></div>
            <?php endif; ?>
            <?php foreach ($item['alternatives'] as $alt): ?>
              <div class="booking-alt d-flex flex-wrap align-items-center gap-2 p-2 mb-2">
                <div class="flex-grow-1" style="min-width:180px">
                  <div class="fw-bold">
                    <?= $placeBdi($alt['name']) ?>
                    <?php if (trim((string)$alt['building']) !== '' && trim((string)$alt['building']) === trim((string)$booking->building) && trim((string)$alt['campus']) === trim((string)$booking->campus)): ?>
                      <span class="badge booking-alt-chip"><?= t('bookings_maint_same_building') ?></span>
                    <?php elseif (trim((string)$alt['campus']) !== '' && trim((string)$alt['campus']) === trim((string)$booking->campus)): ?>
                      <span class="badge booking-alt-chip"><?= t('bookings_maint_same_campus') ?></span>
                    <?php endif; ?>
                  </div>
                  <div class="small text-muted">
                    <?= $placeBdi($typeLabel($alt['type'])) ?>
                    <?php if (trim((string)$alt['campus']) !== ''): ?>· <?= $placeBdi($alt['campus']) ?><?php endif; ?>
                    <?php if (trim((string)$alt['building']) !== ''): ?>· <?= $placeBdi($alt['building']) ?><?php endif; ?>
                    <?php if ((int)$alt['capacity'] > 0): ?>· <?= t('bookings_maint_capacity', ['count' => (int)$alt['capacity']]) ?><?php endif; ?>
                    · <?= t('bookings_maint_readiness', ['percent' => (int)$alt['readiness']]) ?>
                  </div>
                  <?php $eq = $equipmentLabels($alt); if ($eq !== ''): ?>
                    <div class="small text-muted"><?= $h($eq) ?></div>
                  <?php endif; ?>
                </div>
                <?php if (!empty($booking->can_manage)): ?>
                  <form method="POST" action="<?= url('bookings/move') ?>"
                        onsubmit="return confirm(<?= $h(json_encode(t('bookings_move_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                    <input type="hidden" name="place" value="<?= $h($alt['type'] . ':' . (int)$alt['id']) ?>">
                    <input type="hidden" name="booking_date" value="<?= $h($booking->booking_date) ?>">
                    <input type="hidden" name="start_time" value="<?= $h(substr((string)$booking->start_time, 0, 5)) ?>">
                    <input type="hidden" name="end_time" value="<?= $h(substr((string)$booking->end_time, 0, 5)) ?>">
                    <button type="submit" class="btn btn-primary">
                      <i class="bi bi-arrow-left-right"></i> <?= t('bookings_maint_move_here') ?>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>

            <?php if (!empty($item['nearest_times'])): ?>
              <div class="fw-bold mt-3 mb-2"><?= t('bookings_maint_nearest_times') ?></div>
              <?php foreach ($item['nearest_times'] as $slot): ?>
                <?php $alt = $slot['place']; ?>
                <div class="booking-alt d-flex flex-wrap align-items-center gap-2 p-2 mb-2">
                  <div class="flex-grow-1" style="min-width:180px">
                    <div class="fw-bold"><?= $placeBdi($alt['name']) ?></div>
                    <div class="small text-muted">
                      <span dir="ltr"><?= $h($slot['date']) ?> <?= $h($slot['start']) ?>–<?= $h($slot['end']) ?></span>
                      <?php if (trim((string)$alt['campus']) !== ''): ?>· <?= $placeBdi($alt['campus']) ?><?php endif; ?>
                      <?php if (trim((string)$alt['building']) !== ''): ?>· <?= $placeBdi($alt['building']) ?><?php endif; ?>
                      <?php if ((int)$alt['capacity'] > 0): ?>· <?= t('bookings_maint_capacity', ['count' => (int)$alt['capacity']]) ?><?php endif; ?>
                      · <?= t('bookings_maint_readiness', ['percent' => (int)$alt['readiness']]) ?>
                    </div>
                    <?php $eq = $equipmentLabels($alt); if ($eq !== ''): ?>
                      <div class="small text-muted"><?= $h($eq) ?></div>
                    <?php endif; ?>
                  </div>
                  <?php if (!empty($booking->can_manage)): ?>
                    <form method="POST" action="<?= url('bookings/move') ?>"
                          onsubmit="return confirm(<?= $h(json_encode(t('bookings_move_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                      <input type="hidden" name="place" value="<?= $h($alt['type'] . ':' . (int)$alt['id']) ?>">
                      <input type="hidden" name="booking_date" value="<?= $h($slot['date']) ?>">
                      <input type="hidden" name="start_time" value="<?= $h($slot['start']) ?>">
                      <input type="hidden" name="end_time" value="<?= $h($slot['end']) ?>">
                      <button type="submit" class="btn btn-outline-primary">
                        <i class="bi bi-clock"></i> <?= t('bookings_maint_move_here') ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            <?php endif; ?>

            <?php if (empty($booking->can_manage) && !empty($booking->is_mine)): ?>
              <div class="small text-muted mt-2"><?= t('bookings_maint_ask_staff') ?></div>
            <?php endif; ?>
            <div class="d-flex flex-wrap gap-2 mt-3">
              <button type="button" class="btn btn-outline-secondary booking-history-btn"
                      data-booking-id="<?= (int)$booking->id ?>"
                      data-bs-toggle="modal" data-bs-target="#booking-history-modal">
                <i class="bi bi-clock-history" aria-hidden="true"></i> <?= t('bookings_history') ?>
              </button>
              <?= $bookingExtraActions($booking, '') ?>
              <?php if (!empty($item['whatsapp_url'])): ?>
                <a class="btn btn-success" target="_blank" rel="noopener noreferrer"
                   href="<?= $h($item['whatsapp_url']) ?>">
                  <i class="bi bi-whatsapp"></i> <?= t('bookings_maint_whatsapp') ?>
                </a>
              <?php endif; ?>
              <?php if (!empty($booking->can_manage)): ?>
                <?php if (!empty($booking->recurrence_group)): ?>
                  <form method="POST" action="<?= url('bookings/cancel') ?>" class="booking-cancel-form"
                        onsubmit="return confirm(this.cancel_scope.value === 'series' ? <?= $h(json_encode(t('bookings_maint_cancel_series_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?> : <?= $h(json_encode(t('bookings_maint_cancel_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                    <select class="form-select booking-cancel-scope" name="cancel_scope"
                            aria-label="<?= $h(t('bookings_cancel_scope')) ?>">
                      <option value="single" selected><?= t('bookings_cancel_scope_single') ?></option>
                      <option value="series"><?= t('bookings_cancel_scope_series') ?></option>
                    </select>
                    <button type="submit" class="btn btn-outline-danger">
                      <i class="bi bi-x-circle"></i> <?= t('bookings_cancel') ?>
                    </button>
                  </form>
                <?php else: ?>
                  <form method="POST" action="<?= url('bookings/cancel') ?>"
                        onsubmit="return confirm(<?= $h(json_encode(t('bookings_maint_cancel_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="id" value="<?= (int)$booking->id ?>">
                    <button type="submit" class="btn btn-outline-danger">
                      <i class="bi bi-x-circle"></i> <?= t('bookings_cancel') ?>
                    </button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($canCreate || $editing): ?>
  <div class="cardx booking-form-shell mb-4 no-print" id="booking-form-card">
    <div class="booking-form-head">
      <div>
        <h5 class="fw-bold mb-1">
          <i class="bi bi-calendar-plus text-primary"></i>
          <?= $editing ? t('bookings_edit_title') : t('bookings_create_title') ?>
        </h5>
        <?php if (!$editing): ?>
          <div class="small text-muted"><?= t('bookings_create_hint') ?></div>
        <?php endif; ?>
        <?php if ($approvalEnabled): ?>
          <div class="small text-muted"><?= t('bookings_approval_rules_note') ?></div>
        <?php endif; ?>
        <?php if ($editing && (string)$editing->status === 'pending'): ?>
          <div class="small text-warning-emphasis"><?= t('bookings_form_pending_note') ?></div>
        <?php elseif ($editing && (string)$editing->status === 'rejected'): ?>
          <div class="small text-danger"><?= t('bookings_form_rejected_note') ?></div>
        <?php endif; ?>
        <?php if ($editing && (string)$editing->place_type === 'office'): ?>
          <div class="small text-warning-emphasis"><?= t('bookings_form_office_legacy_note') ?></div>
        <?php endif; ?>
      </div>
      <?php if (!$editing): ?>
        <button type="button" class="btn btn-primary booking-form-toggle" id="booking-form-toggle"
                data-bs-toggle="collapse" data-bs-target="#booking-form-collapse"
                aria-controls="booking-form-collapse" aria-expanded="<?= $formOpen ? 'true' : 'false' ?>"
                data-open-label="<?= $h(t('bookings_create_title')) ?>"
                data-close-label="<?= $h(t('bookings_close_form')) ?>">
          <i class="bi bi-<?= $formOpen ? 'x-lg' : 'plus-lg' ?>" aria-hidden="true"></i>
          <span><?= $formOpen ? t('bookings_close_form') : t('bookings_create_title') ?></span>
        </button>
      <?php endif; ?>
    </div>
    <div class="collapse<?= $formOpen ? ' show' : '' ?>" id="booking-form-collapse">
    <form method="POST" id="booking-form" class="booking-form-body"
          data-availability-url="<?= $h(url('bookings/availability')) ?>"
          data-exclude-id="<?= $editing ? (int)$editing->id : 0 ?>"
          action="<?= url($editing ? 'bookings/update' : 'bookings/create') ?>">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$editing->id ?>">
      <?php endif; ?>
      <section class="booking-form-section booking-form-section--place">
        <div class="booking-form-section__head">
          <span class="booking-form-section__icon"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>
          <h6><?= t('bookings_section_place_time') ?></h6>
          <span class="booking-form-summary booking-place-bidi" id="bk-form-summary" hidden></span>
        </div>
        <div class="row g-3">
        <div class="col-12 col-lg-7">
          <?php if ($bookingPlaceTypes !== []): ?>
            <fieldset class="booking-place-type-filter">
              <legend class="form-label fw-bold mb-2"><?= t('bookings_choose_place_type') ?></legend>
              <div class="booking-place-type-options" role="radiogroup"
                   aria-label="<?= $h(t('bookings_choose_place_type')) ?>">
                <?php foreach ($bookingPlaceTypes as $placeType): ?>
                  <label class="booking-place-type-option booking-place-type-option--<?= $h($placeType) ?>">
                    <input type="radio" name="booking_place_type" value="<?= $h($placeType) ?>"
                           data-placeholder="<?= $h(t('bookings_place_search_placeholder_type', [
                               'type' => mb_strtolower($bookingPlaceTypeLabels[$placeType]),
                           ])) ?>"
                           <?= $selectedPlaceType === $placeType ? 'checked' : '' ?>>
                    <span><?= $h($bookingPlaceTypeLabels[$placeType]) ?><?php if (($bookingPlaceTypeCounts[$placeType] ?? 0) > 0): ?><small><?= (int)$bookingPlaceTypeCounts[$placeType] ?></small><?php endif; ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </fieldset>
          <?php endif; ?>
          <label class="form-label fw-bold" for="bk-place"><?= t('bookings_place') ?></label>
          <select class="form-select form-select-lg booking-place-bidi-select" id="bk-place" name="place" required data-place-type-filter="booking_place_type"<?= $pickerAttrs(t('bookings_place_search_placeholder')) ?>>
            <option value=""><?= t('bookings_choose_place') ?></option>
            <?php foreach (['lab', 'classroom'] as $type): ?>
              <?php $canType = $type === 'lab' ? $canCreateLab : $canCreateClassroom; ?>
              <?php if (!$canType && !($editing && $editing->place_type === $type)) { continue; } ?>
              <?php foreach (($places[$type] ?? []) as $campus => $campusPlaces): ?>
                <optgroup label="<?= $h($typeLabel($type) . ' — ' . ($campus !== '' ? $campus : t('bookings_no_campus'))) ?>">
                  <?php foreach ($campusPlaces as $place): ?>
                    <?php $value = $placeValue($place['type'], $place['id']); ?>
                    <option value="<?= $h($value) ?>" data-warning="<?= $h($placeWarning($place)) ?>"<?= $placeOptionAttrs($place) ?>
                            <?= $selectedPlace === $value ? 'selected' : '' ?>>
                      <?= $h($place['name'] . ($place['building'] !== '' && $type !== 'lab'
                          && stripos((string)$place['name'], (string)$place['building']) === false
                          ? ' — ' . $place['building'] : '')) ?>
                    </option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-lg-5">
          <div class="row g-3">
        <div class="col-12">
          <label class="form-label fw-bold" for="bk-date"><?= t('bookings_date') ?></label>
          <input type="date" class="form-control form-control-lg" id="bk-date" name="booking_date" required
                 value="<?= $h($formDate) ?>">
        </div>
        <div class="col-6">
          <label class="form-label fw-bold" for="bk-start"><?= t('bookings_start') ?></label>
          <input type="time" class="form-control form-control-lg" id="bk-start" name="start_time" required
                 value="<?= $h($formValue('start_time', $editing ? substr((string)$editing->start_time, 0, 5) : '08:00')) ?>">
        </div>
        <div class="col-6">
          <label class="form-label fw-bold" for="bk-end"><?= t('bookings_end') ?></label>
          <input type="time" class="form-control form-control-lg" id="bk-end" name="end_time" required
                 value="<?= $h($formValue('end_time', $editing ? substr((string)$editing->end_time, 0, 5) : '10:00')) ?>">
        </div>
          </div>
        </div>
        <div class="col-12">
          <section class="booking-availability" id="bk-availability" aria-live="polite">
            <div class="booking-availability__empty" id="bk-availability-empty">
              <i class="bi bi-info-circle" aria-hidden="true"></i>
              <span><?= t('bookings_availability_choose') ?></span>
            </div>
            <div id="bk-availability-content" hidden>
              <div class="booking-place-info">
                <div class="booking-place-info__head">
                  <div>
                    <div class="booking-place-info__eyebrow"><?= t('bookings_place_info') ?></div>
                    <h6 id="bk-place-name" class="booking-place-bidi"></h6>
                    <div class="small text-muted" id="bk-place-type"></div>
                  </div>
                  <span class="badge booking-readiness-badge" id="bk-place-readiness"></span>
                </div>
                <dl class="booking-place-info__grid">
                  <div>
                    <dt id="bk-place-capacity-label"><i class="bi bi-people" aria-hidden="true"></i> <?= t('bookings_place_capacity') ?></dt>
                    <dd id="bk-place-capacity"></dd>
                  </div>
                  <div>
                    <dt><i class="bi bi-geo-alt" aria-hidden="true"></i> <?= t('bookings_place_location') ?></dt>
                    <dd id="bk-place-location" class="booking-place-bidi"></dd>
                  </div>
                  <div class="booking-place-info__equipment">
                    <dt><i class="bi bi-tools" aria-hidden="true"></i> <?= t('bookings_place_equipment') ?></dt>
                    <dd id="bk-place-equipment"></dd>
                  </div>
                </dl>
                <div class="alert alert-warning booking-place-warning" id="bk-place-warning" hidden></div>
              </div>

              <div class="booking-slots-head">
                <div>
                  <h6><?= t('bookings_availability_title') ?></h6>
                  <div class="small text-muted"><?= t('bookings_availability_hint') ?></div>
                  <div class="small text-muted" id="bk-repeat-hint" hidden><?= t('bookings_repeat_availability_hint') ?></div>
                </div>
                <div class="booking-slot-legend" aria-hidden="true">
                  <span><i class="booking-slot-dot booking-slot-dot--available"></i><?= t('bookings_slot_available') ?></span>
                  <span><i class="booking-slot-dot booking-slot-dot--booked"></i><?= t('bookings_slot_booked') ?></span>
                  <span><i class="booking-slot-dot booking-slot-dot--selected"></i><?= t('bookings_slot_selected') ?></span>
                </div>
              </div>
              <div class="booking-slots" id="bk-slots" role="group"
                   aria-label="<?= $h(t('bookings_availability_title')) ?>"></div>
              <div class="booking-busy-times small" id="bk-busy-times"></div>
              <div class="booking-time-feedback" id="bk-time-feedback" role="status"></div>
              <?php if (!$editing): ?>
                <div class="booking-waitlist-join" id="bk-waitlist-join" hidden>
                  <div class="small text-muted"><?= t('bookings_waitlist_join_hint') ?></div>
                  <button type="submit" class="btn btn-outline-primary"
                          formaction="<?= url('bookings/waitlist-join') ?>">
                    <i class="bi bi-hourglass-split"></i> <?= t('bookings_waitlist_join') ?>
                  </button>
                </div>
              <?php endif; ?>
            </div>
            <div class="booking-availability__status small" id="bk-availability-status" hidden></div>
          </section>
        </div>
        </div>
      </section>
      <section class="booking-form-section booking-form-section--details">
        <div class="booking-form-section__head">
          <span class="booking-form-section__icon"><i class="bi bi-card-text" aria-hidden="true"></i></span>
          <h6><?= t('bookings_section_details') ?></h6>
        </div>
        <div class="row g-3">
        <div class="col-12 col-md-6">
          <label class="form-label fw-bold" for="bk-title"><?= t('bookings_booking_title') ?></label>
          <input type="text" class="form-control form-control-lg" id="bk-title" name="title" required
                 maxlength="190" value="<?= $h($formValue('title', $editing->title ?? '')) ?>"
                 placeholder="<?= $h(t('bookings_booking_title_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label fw-bold" for="bk-purpose"><?= t('bookings_purpose') ?></label>
          <input type="text" class="form-control form-control-lg" id="bk-purpose" name="purpose"
                 maxlength="255" value="<?= $h($formValue('purpose', $editing->purpose ?? '')) ?>"
                 placeholder="<?= $h(t('bookings_purpose_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-5">
          <label class="form-label fw-bold" for="bk-for"><?= t('bookings_booked_for') ?></label>
          <select class="form-select form-select-lg" id="bk-for" name="booked_for">
            <option value=""><?= t('bookings_booked_for_me', ['name' => $data['current_user_name'] ?? '']) ?></option>
            <?php if (!empty($bookedFor['users'])): ?>
              <optgroup label="<?= $h(t('bookings_employees')) ?>">
                <?php foreach ($bookedFor['users'] as $user): ?>
                  <option value="user:<?= (int)$user['id'] ?>"
                    <?= $selectedFor === 'user:' . (int)$user['id'] ? 'selected' : '' ?>><?= $h($user['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
            <?php if (!empty($bookedFor['beneficiaries'])): ?>
              <optgroup label="<?= $h(t('bookings_beneficiaries')) ?>">
                <?php foreach ($bookedFor['beneficiaries'] as $beneficiary): ?>
                  <option value="beneficiary:<?= (int)$beneficiary['id'] ?>"
                    <?= $selectedFor === 'beneficiary:' . (int)$beneficiary['id'] ? 'selected' : '' ?>><?= $h($beneficiary['name']) ?></option>
                <?php endforeach; ?>
              </optgroup>
            <?php endif; ?>
          </select>
          <input type="text" class="form-control mt-2" name="booked_by_name" maxlength="190"
                 value="<?= $h($formBookedByName) ?>"
                 placeholder="<?= $h(t('bookings_booked_for_name_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-7">
          <label class="form-label fw-bold" for="bk-notes"><?= t('bookings_notes') ?></label>
          <input type="text" class="form-control form-control-lg" id="bk-notes" name="notes"
                 value="<?= $h($formValue('notes', $editing->notes ?? '')) ?>"
                 placeholder="<?= $h(t('bookings_notes_placeholder')) ?>">
        </div>
        </div>
      </section>
      <div class="row g-3">
        <?php if ($editing): ?>
          <?php if ($editingInSeries): ?>
            <div class="col-12">
              <fieldset class="booking-scope-panel">
                <legend class="form-label fw-bold mb-1"><?= t('bookings_edit_scope') ?></legend>
                <div class="small text-muted mb-2"><?= t('bookings_edit_series_hint') ?></div>
                <div class="booking-scope-options">
                  <label class="booking-scope-option">
                    <input class="form-check-input" type="radio" name="edit_scope" value="single"
                           <?= $editScope === 'single' ? 'checked' : '' ?>>
                    <span><?= t('bookings_edit_scope_single') ?></span>
                  </label>
                  <label class="booking-scope-option">
                    <input class="form-check-input" type="radio" name="edit_scope" value="series"
                           <?= $editScope === 'series' ? 'checked' : '' ?>>
                    <span><?= t('bookings_edit_scope_series') ?></span>
                  </label>
                </div>
                <div class="small text-muted mt-2" id="bk-edit-scope-hint"
                     data-single-hint="<?= $h(t('bookings_edit_one_hint')) ?>"
                     data-series-hint="<?= $h(t('bookings_edit_scope_hint_series')) ?>"><?= $editScope === 'series' ? t('bookings_edit_scope_hint_series') : t('bookings_edit_one_hint') ?></div>
              </fieldset>
            </div>
          <?php endif; ?>
          <div class="col-6 col-md-3">
            <label class="form-label fw-bold" for="bk-status"><?= t('bookings_status') ?></label>
            <select class="form-select form-select-lg" id="bk-status" name="status">
              <?php if ($formStatus === 'pending' || $editingApproverOnly): ?>
                <option value="pending" selected><?= t('bookings_status_pending') ?></option>
              <?php endif; ?>
              <?php if (!$editingApproverOnly): ?>
                <?php if ($formStatus === 'rejected'): ?>
                  <option value="rejected" selected><?= t('bookings_status_rejected') ?></option>
                <?php endif; ?>
                <option value="confirmed" <?= $formStatus === 'confirmed' ? 'selected' : '' ?>>
                  <?= t('bookings_status_confirmed') ?>
                </option>
                <option value="cancelled" <?= $formStatus === 'cancelled' ? 'selected' : '' ?>>
                  <?= t('bookings_status_cancelled') ?>
                </option>
              <?php endif; ?>
            </select>
          </div>
          <div class="col-12 col-md-9 d-flex booking-form-actions align-items-end gap-2">
            <button type="submit" class="btn btn-primary btn-lg" id="bk-submit">
              <i class="bi bi-check2"></i> <?= t('bookings_save') ?>
            </button>
            <a href="<?= url('bookings/index', ['week' => $editing->booking_date]) ?>"
               class="btn btn-light border btn-lg"><?= t('bookings_cancel_edit') ?></a>
          </div>
          <?php if (!$editingInSeries): ?>
            <div class="col-12 small text-muted"><?= t('bookings_edit_one_hint') ?></div>
          <?php endif; ?>
        <?php else: ?>
          <div class="col-12">
            <section class="booking-repeat-panel" id="bk-repeat-panel">
              <div class="booking-repeat-panel__head">
                <div class="form-check form-switch fs-6 mb-0">
                  <input class="form-check-input" type="checkbox" id="bk-repeat" name="repeat_weekly" value="1" <?= $repeatChecked ? 'checked' : '' ?>>
                  <label class="form-check-label fw-bold" for="bk-repeat"><?= t('bookings_repeat_weekly') ?></label>
                </div>
                <input type="hidden" name="repeat_days_present" value="1">
                <div class="small text-muted"><?= t('bookings_repeat_hint') ?></div>
              </div>
              <div class="booking-repeat-panel__details" id="bk-repeat-details" <?= $repeatChecked ? '' : 'hidden' ?>>
                <fieldset>
                  <legend class="form-label fw-bold mb-1"><?= t('bookings_repeat_days') ?></legend>
                  <div class="small text-muted mb-2"><?= t('bookings_repeat_days_hint') ?></div>
                  <div class="booking-repeat-days">
                    <?php foreach (array_slice($weekdayKeys, 0, 5, true) as $dayIndex => $dayKey): ?>
                      <label class="booking-day-chip">
                        <input type="checkbox" name="repeat_days[]" value="<?= $dayIndex ?>"
                               <?= in_array($dayIndex, $repeatDays, true) ? 'checked' : '' ?>>
                        <span><?= t($dayKey) ?></span>
                      </label>
                    <?php endforeach; ?>
                  </div>
                </fieldset>
                <fieldset class="mt-3">
                  <legend class="form-label fw-bold mb-2"><?= t('bookings_repeat_end') ?></legend>
                  <div class="booking-scope-options">
                    <label class="booking-scope-option">
                      <input class="form-check-input" type="radio" name="repeat_end_mode" value="weeks"
                             <?= $repeatEndMode === 'weeks' ? 'checked' : '' ?>>
                      <span><?= t('bookings_repeat_end_weeks') ?></span>
                    </label>
                    <label class="booking-scope-option">
                      <input class="form-check-input" type="radio" name="repeat_end_mode" value="until"
                             <?= $repeatEndMode === 'until' ? 'checked' : '' ?>>
                      <span><?= t('bookings_repeat_end_until') ?></span>
                    </label>
                  </div>
                </fieldset>
                <div class="booking-repeat-end-fields mt-3">
                  <div id="bk-repeat-weeks-wrap" <?= $repeatEndMode === 'weeks' ? '' : 'hidden' ?>>
                    <label class="form-label fw-bold mb-1" for="bk-weeks"><?= t('bookings_repeat_weeks') ?></label>
                    <input type="number" class="form-control booking-repeat-weeks" id="bk-weeks" name="repeat_weeks"
                           min="2" max="16" step="1" value="<?= $repeatWeeks ?>">
                  </div>
                  <div id="bk-repeat-until-wrap" <?= $repeatEndMode === 'until' ? '' : 'hidden' ?>>
                    <label class="form-label fw-bold mb-1" for="bk-repeat-until"><?= t('bookings_repeat_until') ?></label>
                    <input type="date" class="form-control booking-repeat-until" id="bk-repeat-until" name="repeat_until"
                           value="<?= $h($repeatUntil) ?>"
                           <?php if (strtotime($formDate)): ?>min="<?= $h($formDate) ?>" max="<?= $h($repeatUntilMax) ?>"<?php endif; ?>>
                    <div class="small text-muted mt-1"><?= t('bookings_repeat_until_hint') ?></div>
                  </div>
                </div>
                <div class="booking-repeat-preview" id="bk-repeat-preview" aria-live="polite">
                  <div class="booking-repeat-preview__head">
                    <span class="fw-bold"><?= t('bookings_repeat_preview') ?></span>
                    <span class="booking-repeat-preview__count" id="bk-repeat-preview-count"></span>
                  </div>
                  <div class="small text-muted"><?= t('bookings_repeat_preview_dates') ?></div>
                  <div class="booking-repeat-preview__dates" id="bk-repeat-preview-dates"></div>
                  <div class="booking-repeat-error" id="bk-repeat-error" role="alert" hidden></div>
                </div>
              </div>
            </section>
          </div>
          <div class="col-12 d-flex align-items-end gap-2 booking-form-actions">
            <button type="submit" class="btn btn-primary btn-lg flex-fill" id="bk-submit">
              <i class="bi bi-calendar-plus"></i> <?= t('bookings_create') ?>
            </button>
            <button type="button" class="btn btn-light border btn-lg" data-booking-form-close>
              <?= t('bookings_close_form') ?>
            </button>
          </div>
        <?php endif; ?>
      </div>
    </form>
    </div>
  </div>
  <?php endif; ?>

  <?php
  $quickFilters = [
      [
          'key' => 'mine', 'label' => t('bookings_mine'),
          'count' => (int)($quickCounts['mine'] ?? 0),
          'active' => !empty($filters['mine']),
          'url' => url('bookings/index', [
              'week' => (string)$data['week_start'], 'view' => 'list', 'mine' => 1]),
          'show' => true,
      ],
      [
          'key' => 'today', 'label' => t('bookings_today'),
          'count' => (int)($quickCounts['today'] ?? 0),
          'active' => ($filters['date_from'] ?? '') === $today
              && ($filters['date_to'] ?? '') === $today,
          'url' => url('bookings/index', [
              'week' => (string)$data['week_start'], 'view' => 'list',
              'date_from' => $today, 'date_to' => $today]),
          'show' => true,
      ],
      [
          'key' => 'attention', 'label' => t('bookings_attention_filter'),
          'count' => (int)($quickCounts['attention'] ?? 0),
          'active' => ($filters['preset'] ?? '') === 'attention',
          'url' => url('bookings/index', [
              'week' => (string)$data['week_start'], 'view' => 'list',
              'preset' => 'attention']),
          'show' => true,
      ],
      [
          'key' => 'pending', 'label' => t('bookings_filter_pending'),
          'count' => (int)($quickCounts['pending'] ?? 0),
          'active' => ($filters['quick'] ?? '') === 'pending',
          'url' => url('bookings/index', [
              'week' => (string)$data['week_start'], 'view' => 'list',
              'quick' => 'pending']),
          'show' => true,
      ],
      [
          'key' => 'labs', 'label' => t('bookings_labs_filter'),
          'count' => (int)($quickCounts['labs'] ?? 0),
          'active' => ($filters['place_type'] ?? '') === 'lab',
          'url' => url('bookings/index', [
              'week' => (string)$data['week_start'], 'view' => 'week',
              'place_type' => 'lab']),
          'show' => !empty($data['can_view_lab']),
      ],
      [
          'key' => 'classrooms', 'label' => t('bookings_classrooms_filter'),
          'count' => (int)($quickCounts['classrooms'] ?? 0),
          'active' => ($filters['place_type'] ?? '') === 'classroom',
          'url' => url('bookings/index', [
              'week' => (string)$data['week_start'], 'view' => 'week',
              'place_type' => 'classroom']),
          'show' => !empty($data['can_view_classroom']),
      ],
      [
          'key' => 'cancelled', 'label' => t('bookings_cancelled_filter'),
          'count' => (int)($quickCounts['cancelled'] ?? 0),
          'active' => ($filters['status'] ?? '') === 'cancelled',
          'url' => url('bookings/index', [
              'week' => (string)$data['week_start'], 'view' => 'week',
              'status' => 'cancelled']),
          'show' => true,
      ],
  ];
  $selectedPlaceLabel = '';
  foreach ($places as $byCampus) {
      foreach ($byCampus as $campusPlaces) {
          foreach ($campusPlaces as $place) {
              if ($placeValue($place['type'], $place['id']) === ($filters['place'] ?? '')) {
                  $selectedPlaceLabel = (string)$place['name'];
              }
          }
      }
  }
  $selectedEmployeeLabel = '';
  foreach ($employeeOptions as $option) {
      if ((int)$option['id'] === (int)($filters['employee'] ?? 0)) {
          $selectedEmployeeLabel = (string)$option['name'];
      }
  }
  $activeChips = [];
  $addChip = function (string $label, array $remove) use (&$activeChips, $queryWith): void {
      $activeChips[] = [
          'label' => $label,
          'url' => url('bookings/index', $queryWith([], $remove)),
      ];
  };
  if (!empty($filters['mine'])) {
      $addChip(t('bookings_mine'), ['mine']);
  }
  if (($filters['preset'] ?? '') === 'attention') {
      $addChip(t('bookings_attention_filter'), ['preset']);
  }
  if (($filters['campus'] ?? '') !== '') {
      $addChip(t('bookings_campus') . ': ' . $filters['campus'], ['campus']);
  }
  if (($filters['building'] ?? '') !== '') {
      $addChip(t('bookings_building') . ': ' . $filters['building'], ['building']);
  }
  if (($filters['place'] ?? '') !== '') {
      $addChip(t('bookings_place') . ': ' . ($selectedPlaceLabel !== ''
          ? $selectedPlaceLabel : $filters['place']), ['place', 'place_type']);
  } elseif (($filters['place_type'] ?? '') !== '') {
      $addChip(t('bookings_place_type') . ': ' . $typeLabel($filters['place_type']), ['place_type']);
  }
  if (($filters['status'] ?? '') !== '') {
      $addChip(t('bookings_status') . ': ' . t(match ($filters['status']) {
          'pending' => 'bookings_status_pending',
          'rejected' => 'bookings_status_rejected',
          'cancelled' => 'bookings_status_cancelled',
          default => 'bookings_status_confirmed',
      }), ['status', 'quick']);
  }
  if (!empty($filters['employee'])) {
      $addChip(t('bookings_employee') . ': ' . ($selectedEmployeeLabel !== ''
          ? $selectedEmployeeLabel : (string)$filters['employee']), ['employee']);
  }
  if (($filters['date_from'] ?? '') !== '') {
      $rangeLabel = $filters['date_from'] === ($filters['date_to'] ?? '')
          ? $filters['date_from']
          : $filters['date_from'] . ' – ' . $filters['date_to'];
      $addChip(t('bookings_date') . ': ' . $rangeLabel, ['date_from', 'date_to']);
  }
  if (($filters['condition'] ?? '') !== '') {
      $addChip(t('bookings_place_condition') . ': '
          . t('bookings_condition_' . $filters['condition']), ['condition']);
  }
  ?>
  <div class="cardx p-3 mb-4 no-print booking-filters">
    <div class="booking-filters__head">
      <div class="booking-quick-filters" role="group" aria-label="<?= $h(t('bookings_quick_filters')) ?>">
        <?php foreach ($quickFilters as $quick): ?>
          <?php if (!$quick['show']) { continue; } ?>
          <a class="booking-quick-chip<?= $quick['active'] ? ' is-active' : '' ?>"
             href="<?= $h($quick['url']) ?>"
             <?= $quick['active'] ? 'aria-current="true"' : '' ?>>
            <span><?= $h($quick['label']) ?></span>
            <span class="booking-quick-chip__count" dir="ltr"><?= (int)$quick['count'] ?></span>
          </a>
        <?php endforeach; ?>
      </div>
      <div class="booking-view-toggle" role="group" aria-label="<?= $h(t('bookings_view_week')) ?>">
        <a class="btn btn-sm <?= ($filters['view'] ?? 'week') === 'week' ? 'btn-primary' : 'btn-light border' ?>"
           href="<?= $h(url('bookings/index', $weekQuery((string)$data['week_start']))) ?>">
          <i class="bi bi-calendar-week"></i> <?= t('bookings_view_week') ?>
        </a>
        <a class="btn btn-sm <?= ($filters['view'] ?? 'week') === 'list' ? 'btn-primary' : 'btn-light border' ?>"
           href="<?= $h(url('bookings/index', $queryWith(['view' => 'list']))) ?>">
          <i class="bi bi-list-ul"></i> <?= t('bookings_view_list') ?>
        </a>
      </div>
    </div>

    <?php if ($activeChips !== []): ?>
      <div class="booking-active-filters" aria-label="<?= $h(t('bookings_active_filters')) ?>">
        <?php foreach ($activeChips as $chip): ?>
          <a class="booking-active-chip" href="<?= $h($chip['url']) ?>"
             aria-label="<?= $h(t('bookings_remove_filter', ['label' => $chip['label']])) ?>">
            <span><bdi class="booking-place-bidi"><?= $h($chip['label']) ?></bdi></span>
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </a>
        <?php endforeach; ?>
        <a class="booking-clear-filters"
           href="<?= $h(url('bookings/index', [
               'week' => (string)$data['week_start'],
               'view' => (string)($filters['view'] ?? 'week'),
           ])) ?>"><?= t('bookings_clear') ?></a>
      </div>
    <?php endif; ?>

    <button class="btn btn-light border booking-advanced-toggle" type="button"
            data-bs-toggle="collapse" data-bs-target="#booking-advanced-filters"
            aria-expanded="<?= $advancedFiltersOpen ? 'true' : 'false' ?>"
            aria-controls="booking-advanced-filters">
      <i class="bi bi-sliders"></i> <?= t('bookings_advanced_filters') ?>
      <i class="bi bi-chevron-down booking-advanced-toggle__icon"></i>
    </button>
    <div class="collapse<?= $advancedFiltersOpen ? ' show' : '' ?>" id="booking-advanced-filters">
      <form method="GET" action="<?= url('bookings/index') ?>" class="booking-advanced-form">
        <input type="hidden" name="week" value="<?= $h($data['week_start']) ?>">
        <input type="hidden" name="view" value="<?= $h($filters['view'] ?? 'week') ?>">
        <?php if (($filters['preset'] ?? '') !== ''): ?>
          <input type="hidden" name="preset" value="<?= $h($filters['preset']) ?>">
        <?php endif; ?>
        <?php if (($filters['quick'] ?? '') !== ''): ?>
          <input type="hidden" name="quick" value="<?= $h($filters['quick']) ?>">
        <?php endif; ?>
        <div class="row g-3 align-items-end">
          <div class="col-12 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-campus"><?= t('bookings_campus') ?></label>
            <select class="form-select booking-place-bidi-select" id="f-campus" name="campus">
              <option value=""><?= t('bookings_all_campuses') ?></option>
              <?php foreach ($campuses as $campus): ?>
                <option value="<?= $h($campus) ?>" <?= ($filters['campus'] ?? '') === $campus ? 'selected' : '' ?>>
                  <?= $h($campus) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-building"><?= t('bookings_building') ?></label>
            <select class="form-select booking-place-bidi-select" id="f-building" name="building">
              <option value=""><?= t('bookings_all_buildings') ?></option>
              <?php foreach ($buildings as $building): ?>
                <option value="<?= $h($building['name']) ?>"
                        data-campus="<?= $h($building['campus']) ?>"
                        <?= ($filters['building'] ?? '') === $building['name']
                            && (($filters['campus'] ?? '') === ''
                                || ($filters['campus'] ?? '') === $building['campus'])
                            ? 'selected' : '' ?>>
                  <?= $h($building['name'] . ($building['campus'] !== ''
                      ? ' — ' . $building['campus'] : '')) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-place-type"><?= t('bookings_place_type') ?></label>
            <select class="form-select" id="f-place-type" name="place_type">
              <option value=""><?= t('bookings_all_place_types') ?></option>
              <?php foreach (['lab', 'classroom'] as $type): ?>
                <?php if (empty($data['can_view_' . $type])) { continue; } ?>
                <option value="<?= $type ?>" <?= ($filters['place_type'] ?? '') === $type ? 'selected' : '' ?>>
                  <?= $h($typeLabel($type)) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-place"><?= t('bookings_place') ?></label>
            <select class="form-select booking-place-bidi-select" id="f-place" name="place"<?= $pickerAttrs(t('bookings_all_places')) ?>>
              <option value=""><?= t('bookings_all_places') ?></option>
              <?php foreach (['lab', 'classroom'] as $type): ?>
                <?php foreach (($places[$type] ?? []) as $campus => $campusPlaces): ?>
                  <optgroup label="<?= $h($typeLabel($type) . ' — ' . ($campus !== '' ? $campus : t('bookings_no_campus'))) ?>">
                    <?php foreach ($campusPlaces as $place): ?>
                      <?php $value = $placeValue($place['type'], $place['id']); ?>
                      <option value="<?= $h($value) ?>"<?= $placeOptionAttrs($place) ?> <?= ($filters['place'] ?? '') === $value ? 'selected' : '' ?>>
                        <?= $h($place['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </optgroup>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-6 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-status"><?= t('bookings_status') ?></label>
            <select class="form-select" id="f-status" name="status">
              <option value=""><?= t('bookings_all_statuses') ?></option>
              <option value="pending" <?= ($filters['status'] ?? '') === 'pending' ? 'selected' : '' ?>>
                <?= t('bookings_status_pending') ?>
              </option>
              <option value="confirmed" <?= ($filters['status'] ?? '') === 'confirmed' ? 'selected' : '' ?>>
                <?= t('bookings_status_confirmed') ?>
              </option>
              <option value="rejected" <?= ($filters['status'] ?? '') === 'rejected' ? 'selected' : '' ?>>
                <?= t('bookings_status_rejected') ?>
              </option>
              <option value="cancelled" <?= ($filters['status'] ?? '') === 'cancelled' ? 'selected' : '' ?>>
                <?= t('bookings_status_cancelled') ?>
              </option>
            </select>
          </div>
          <?php if (!$isLecturer): ?>
          <div class="col-12 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-employee"><?= t('bookings_employee') ?></label>
            <select class="form-select" id="f-employee" name="employee">
              <option value=""><?= t('bookings_all_employees') ?></option>
              <?php foreach ($employeeOptions as $option): ?>
                <option value="<?= (int)$option['id'] ?>"
                        <?= (int)($filters['employee'] ?? 0) === (int)$option['id'] ? 'selected' : '' ?>>
                  <?= $h($option['name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
          <div class="col-6 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-date-from"><?= t('bookings_date_from') ?></label>
            <input type="date" class="form-control" id="f-date-from" name="date_from"
                   value="<?= $h($filters['date_from'] ?? '') ?>">
          </div>
          <div class="col-6 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-date-to"><?= t('bookings_date_to') ?></label>
            <input type="date" class="form-control" id="f-date-to" name="date_to"
                   value="<?= $h($filters['date_to'] ?? '') ?>">
          </div>
          <div class="col-12 col-md-4 col-xl-3">
            <label class="form-label fw-bold" for="f-condition"><?= t('bookings_place_condition') ?></label>
            <select class="form-select" id="f-condition" name="condition">
              <option value=""><?= t('bookings_condition_all') ?></option>
              <?php foreach (['maintenance', 'incomplete', 'ready'] as $condition): ?>
                <option value="<?= $condition ?>"
                        <?= ($filters['condition'] ?? '') === $condition ? 'selected' : '' ?>>
                  <?= t('bookings_condition_' . $condition) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12 col-md-4 col-xl-3">
            <div class="form-check form-switch fs-6 mb-2">
              <input class="form-check-input" type="checkbox" id="f-mine" name="mine" value="1"
                     <?= !empty($filters['mine']) ? 'checked' : '' ?>>
              <label class="form-check-label fw-bold" for="f-mine"><?= t('bookings_mine') ?></label>
            </div>
            <div class="d-flex gap-2">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-funnel"></i> <?= t('bookings_apply') ?>
              </button>
              <a href="<?= $h(url('bookings/index', [
                    'week' => (string)$data['week_start'],
                    'view' => (string)($filters['view'] ?? 'week'),
                  ])) ?>" class="btn btn-light border"><?= t('bookings_clear') ?></a>
            </div>
          </div>
        </div>
      </form>
    </div>
  </div>

  <?php if (($filters['view'] ?? 'week') === 'week' && $isWeekRange): ?>
  <h5 class="fw-bold mb-3">
    <?= t('bookings_week_of', ['from' => $data['week_start'], 'to' => $data['week_end']]) ?>
  </h5>
  <div class="row g-3 mb-4">
    <?php foreach ($weekDays as $day): ?>
      <div class="col-12 col-md-6 col-xl" style="min-width:0">
        <div class="cardx p-3 h-100 <?= $day['date'] === $today ? 'border border-primary' : '' ?>">
          <div class="fw-bold mb-1"><?= $h($dayName($day['date'])) ?></div>
          <div class="small text-muted mb-3" dir="ltr"><?= $h($day['date']) ?></div>
          <?php if (empty($day['bookings'])): ?>
            <div class="small text-muted"><?= t('bookings_day_empty') ?></div>
          <?php endif; ?>
          <div class="booking-week-cards">
          <?php foreach ($day['bookings'] as $booking): ?>
            <?= $bookingCard($booking, true) ?>
          <?php endforeach; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <h5 class="fw-bold mb-3"><?= t('bookings_list_title', ['count' => count($bookings)]) ?></h5>
  <?php if (empty($bookings)): ?>
    <div class="cardx p-4 text-center text-muted"><?= t('bookings_empty') ?></div>
  <?php else: ?>
    <div class="booking-card-grid">
      <?php foreach ($bookings as $booking): ?>
        <?= $bookingCard($booking) ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<!-- سجل تعديلات الحجز: نافذة واحدة مشتركة لكل البطاقات -->
<div class="modal fade" id="booking-history-modal" tabindex="-1"
     aria-labelledby="booking-history-modal-title" aria-hidden="true"
     data-history-url="<?= $h(url('bookings/history')) ?>"
     data-loading-label="<?= $h(t('bookings_history_loading')) ?>"
     data-error-label="<?= $h(t('bookings_history_error')) ?>"
     data-empty-label="<?= $h(t('bookings_history_empty')) ?>">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content booking-history-modal">
      <div class="modal-header">
        <h5 class="modal-title" id="booking-history-modal-title">
          <i class="bi bi-clock-history" aria-hidden="true"></i>
          <?= t('bookings_history_title') ?>
          <span class="booking-history-subtitle" id="booking-history-subtitle"></span>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"
                aria-label="<?= $h(t('bookings_history_close')) ?>"></button>
      </div>
      <div class="modal-body" id="booking-history-body" aria-live="polite"></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">
          <?= t('bookings_history_close') ?>
        </button>
      </div>
    </div>
  </div>
</div>

<script>
// منتقي مكان قابل للبحث فوق قائمة الاختيار الأصلية: القائمة
// تبقى حقل النموذج الفعلي بقيمتها (lab:id مثلاً) وبديلاً عند
// غياب JavaScript، والمنتقي يزامنها ويطلق حدث change نفسه
// فتعمل معلومات التوفر كما هي. الأماكن المعروضة هي خيارات
// القائمة الظاهرة للمستخدم فقط، والأكثر حجزاً من حجوزاته هو.
(function () {
  var TYPE_WORDS = {
    lab: 'معمل معامل مختبر lab laboratory',
    classroom: 'قاعة قاعات فصل classroom room'
  };
  function normalize(text) {
    return String(text || '')
      .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 0x660); })
      .replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 0x6F0); })
      .replace(/[ً-ٰٟ]/g, '')
      .replace(/ـ/g, '')
      .replace(/[إأآ]/g, 'ا')
      .replace(/ة/g, 'ه')
      .replace(/ى/g, 'ي')
      .replace(/ؤ/g, 'و')
      .replace(/ئ/g, 'ي')
      .toLowerCase()
      .replace(/[^a-z0-9؀-ۿ]+/g, ' ')
      .replace(/\s+/g, ' ')
      .trim();
  }
  function enhance(select) {
    if (!select || select.dataset.pickerEnhanced) return;
    select.dataset.pickerEnhanced = '1';
    var items = [];
    Array.prototype.forEach.call(select.options, function (option) {
      if (!option.value) return;
      var item = {
        value: option.value,
        name: option.dataset.placeName || option.textContent.trim(),
        type: option.dataset.placeType || '',
        typeLabel: option.dataset.typeLabel || '',
        campus: option.dataset.campus || '',
        building: option.dataset.building || '',
        usage: parseInt(option.dataset.usageCount || '0', 10) || 0,
        rank: parseInt(option.dataset.usageRank || '999', 10)
      };
      item.meta = [item.typeLabel, item.campus, item.building]
        .filter(function (v, i, a) { return v && a.indexOf(v) === i; }).join(' · ');
      item.search = normalize([item.name, item.typeLabel, item.campus,
        item.building, TYPE_WORDS[item.type] || ''].join(' '));
      item.nameNorm = normalize(item.name);
      items.push(item);
    });
    var typeInputs = select.dataset.placeTypeFilter
      ? Array.prototype.slice.call(document.querySelectorAll(
          'input[name="' + select.dataset.placeTypeFilter + '"]'))
      : [];
    if (!items.length && !typeInputs.length) return;

    var wrap = document.createElement('div');
    wrap.className = 'booking-place-picker';
    select.parentNode.insertBefore(wrap, select);
    wrap.appendChild(select);
    select.classList.add('booking-place-picker__select');
    select.setAttribute('aria-hidden', 'true');
    select.tabIndex = -1;
    var wasRequired = select.required;
    select.required = false;

    var input = document.createElement('input');
    input.type = 'text';
    input.id = select.id + '-search';
    input.className = 'form-control booking-place-picker__input booking-place-bidi'
      + (select.classList.contains('form-select-lg') ? ' form-control-lg' : '');
    input.placeholder = select.dataset.pickerPlaceholder || '';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-controls', select.id + '-listbox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-label', select.dataset.pickerLabel || '');
    input.autocomplete = 'off';
    if (wasRequired) input.required = true;
    var label = document.querySelector('label[for="' + select.id + '"]');
    if (label) label.setAttribute('for', input.id);

    var clearBtn = document.createElement('button');
    clearBtn.type = 'button';
    clearBtn.className = 'booking-place-picker__clear';
    clearBtn.setAttribute('aria-label', select.dataset.pickerClear || '');
    clearBtn.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
    var toggleBtn = document.createElement('button');
    toggleBtn.type = 'button';
    toggleBtn.className = 'booking-place-picker__toggle';
    toggleBtn.setAttribute('aria-label', select.dataset.pickerToggle || '');
    toggleBtn.setAttribute('aria-expanded', 'false');
    toggleBtn.innerHTML = '<i class="bi bi-chevron-down" aria-hidden="true"></i>';

    var list = document.createElement('ul');
    list.className = 'booking-place-picker__list';
    list.id = select.id + '-listbox';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', select.dataset.pickerLabel || '');
    list.hidden = true;

    var hint = document.createElement('div');
    hint.className = 'form-text booking-place-picker__hint';
    hint.textContent = select.dataset.pickerHint || '';

    wrap.appendChild(input);
    wrap.appendChild(clearBtn);
    wrap.appendChild(toggleBtn);
    wrap.appendChild(list);
    wrap.parentNode.insertBefore(hint, wrap.nextSibling);

    var visible = [];
    var activeIndex = -1;
    var open = false;

    function selectedItem() {
      for (var i = 0; i < items.length; i++) {
        if (items[i].value === select.value) return items[i];
      }
      return null;
    }
    function syncInput() {
      var item = selectedItem();
      input.value = item ? item.name : '';
      clearBtn.hidden = !item && input.value === '';
      input.setCustomValidity('');
    }
    function setValue(value, fire) {
      select.value = value;
      syncInput();
      if (fire) {
        select.dispatchEvent(new Event('change', { bubbles: true }));
      }
    }
    function activeType() {
      var checked = typeInputs.filter(function (radio) {
        return radio.checked;
      })[0];
      return checked ? checked.value : '';
    }
    function filteredItems() {
      var type = activeType();
      return type ? items.filter(function (item) {
        return item.type === type;
      }) : items;
    }
    function syncTypeFilter() {
      var type = activeType();
      var checked = typeInputs.filter(function (radio) {
        return radio.checked;
      })[0];
      if (checked && checked.dataset.placeholder) {
        input.placeholder = checked.dataset.placeholder;
      }
      Array.prototype.forEach.call(select.options, function (option) {
        if (!option.value) return;
        var incompatible = !!type
          && option.dataset.placeType !== type;
        option.hidden = incompatible;
        option.disabled = incompatible;
      });
      Array.prototype.forEach.call(
        select.querySelectorAll('optgroup'),
        function (group) {
          group.hidden = !Array.prototype.some.call(
            group.querySelectorAll('option'),
            function (option) { return !option.hidden; });
        });
    }
    function groupLabel(item) {
      var parts = [item.campus, item.building]
        .filter(function (v, i, a) { return v && a.indexOf(v) === i; });
      return parts.join(' — ');
    }
    function score(item, tokens) {
      var total = 0;
      for (var i = 0; i < tokens.length; i++) {
        var token = tokens[i];
        if (item.nameNorm === token) total += 100;
        else if (item.nameNorm.indexOf(token) === 0) total += 60;
        else if (item.nameNorm.indexOf(token) !== -1) total += 40;
        else if (item.search.indexOf(token) !== -1) total += 15;
        else return -1;
      }
      return total;
    }
    function render() {
      var query = normalize(input.value);
      var selected = selectedItem();
      // عند عرض المكان المختار نفسه لا تُعامل تسميته كبحث
      if (selected && query === selected.nameNorm) query = '';
      list.innerHTML = '';
      visible = [];
      var groups = [];
      function addGroup(label, groupItems) {
        if (groupItems.length) groups.push({ label: label, items: groupItems });
      }
      var pool = filteredItems();
      if (query === '') {
        var recent = pool.filter(function (item) { return item.usage > 0; })
          .sort(function (a, b) { return a.rank - b.rank; }).slice(0, 8);
        var recentValues = {};
        recent.forEach(function (item) { recentValues[item.value] = true; });
        addGroup(select.dataset.pickerRecent || '', recent);
        var byGroup = {};
        pool.forEach(function (item) {
          if (recentValues[item.value]) return;
          var key = groupLabel(item);
          if (!byGroup[key]) byGroup[key] = [];
          byGroup[key].push(item);
        });
        Object.keys(byGroup).sort().forEach(function (key) {
          addGroup(key, byGroup[key]);
        });
      } else {
        var tokens = query.split(' ');
        var matched = [];
        pool.forEach(function (item) {
          var s = score(item, tokens);
          if (s >= 0) matched.push({ item: item, score: s });
        });
        matched.sort(function (a, b) {
          return (b.score - a.score)
            || (b.item.usage - a.item.usage)
            || (a.item.rank - b.item.rank)
            || a.item.name.localeCompare(b.item.name);
        });
        var grouped = {};
        matched.forEach(function (entry) {
          var key = groupLabel(entry.item);
          if (!grouped[key]) grouped[key] = [];
          grouped[key].push(entry.item);
        });
        Object.keys(grouped).forEach(function (key) {
          addGroup(key, grouped[key]);
        });
      }
      if (!groups.length) {
        var empty = document.createElement('li');
        empty.className = 'booking-place-picker__empty';
        empty.textContent = select.dataset.pickerNone || '';
        list.appendChild(empty);
      }
      groups.forEach(function (group) {
        if (group.label) {
          var head = document.createElement('li');
          head.className = 'booking-place-picker__group';
          head.setAttribute('role', 'presentation');
          var groupName = document.createElement('bdi');
          groupName.className = 'booking-place-bidi';
          groupName.textContent = group.label;
          head.appendChild(groupName);
          list.appendChild(head);
        }
        group.items.forEach(function (item) {
          var index = visible.length;
          visible.push(item);
          var li = document.createElement('li');
          li.className = 'booking-place-picker__option';
          li.id = select.id + '-option-' + index;
          li.setAttribute('role', 'option');
          li.setAttribute('aria-selected',
            select.value === item.value ? 'true' : 'false');
          if (select.value === item.value) li.classList.add('is-selected');
          var name = document.createElement('bdi');
          name.className = 'booking-place-picker__name booking-place-bidi';
          name.textContent = item.name;
          li.appendChild(name);
          if (item.meta) {
            var meta = document.createElement('bdi');
            meta.className = 'booking-place-picker__meta booking-place-bidi';
            meta.textContent = item.meta;
            li.appendChild(meta);
          }
          li.addEventListener('mousedown', function (event) {
            event.preventDefault();
          });
          li.addEventListener('click', function () {
            choose(index);
          });
          li.addEventListener('mousemove', function () {
            setActive(index, false);
          });
          list.appendChild(li);
        });
      });
      setActive(visible.length ? 0 : -1, false);
    }
    function setActive(index, scroll) {
      activeIndex = index;
      Array.prototype.forEach.call(
        list.querySelectorAll('.booking-place-picker__option'),
        function (li, i) {
          li.classList.toggle('is-active', i === index);
          if (i === index && scroll) li.scrollIntoView({ block: 'nearest' });
        });
      if (index >= 0) {
        input.setAttribute('aria-activedescendant',
          select.id + '-option-' + index);
      } else {
        input.removeAttribute('aria-activedescendant');
      }
    }
    function openList() {
      if (open) return;
      open = true;
      render();
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      toggleBtn.setAttribute('aria-expanded', 'true');
    }
    function closeList(restore) {
      if (!open) return;
      open = false;
      list.hidden = true;
      input.setAttribute('aria-expanded', 'false');
      toggleBtn.setAttribute('aria-expanded', 'false');
      input.removeAttribute('aria-activedescendant');
      if (restore) syncInput();
    }
    function choose(index) {
      var item = visible[index];
      if (!item) return;
      setValue(item.value, true);
      closeList(false);
      input.focus();
    }

    input.addEventListener('focus', function () {
      openList();
      input.select();
    });
    input.addEventListener('click', openList);
    input.addEventListener('input', function () {
      clearBtn.hidden = input.value === '' && !select.value;
      input.setCustomValidity('');
      open = true;
      render();
      list.hidden = false;
      input.setAttribute('aria-expanded', 'true');
      toggleBtn.setAttribute('aria-expanded', 'true');
    });
    input.addEventListener('keydown', function (event) {
      if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        if (!open) { openList(); return; }
        var next = activeIndex + (event.key === 'ArrowDown' ? 1 : -1);
        if (next < 0) next = visible.length - 1;
        if (next >= visible.length) next = 0;
        setActive(next, true);
      } else if (event.key === 'Home' && open) {
        event.preventDefault();
        setActive(0, true);
      } else if (event.key === 'End' && open) {
        event.preventDefault();
        setActive(visible.length - 1, true);
      } else if (event.key === 'Enter' && open && activeIndex >= 0) {
        event.preventDefault();
        choose(activeIndex);
      } else if (event.key === 'Escape' && open) {
        event.preventDefault();
        closeList(true);
      } else if (event.key === 'Tab') {
        closeList(true);
      }
    });
    input.addEventListener('blur', function () {
      window.setTimeout(function () {
        if (document.activeElement !== input) closeList(true);
      }, 120);
    });
    clearBtn.addEventListener('mousedown', function (event) {
      event.preventDefault();
    });
    clearBtn.addEventListener('click', function () {
      setValue('', true);
      input.focus();
      openList();
    });
    toggleBtn.addEventListener('mousedown', function (event) {
      event.preventDefault();
    });
    toggleBtn.addEventListener('click', function () {
      if (open) {
        closeList(true);
      } else {
        input.focus();
        openList();
      }
    });
    document.addEventListener('click', function (event) {
      if (open && !wrap.contains(event.target)) closeList(true);
    });
    typeInputs.forEach(function (radio) {
      radio.addEventListener('change', function () {
        if (!radio.checked) return;
        var selected = selectedItem();
        syncTypeFilter();
        if (selected && selected.type !== radio.value) {
          // مكان من نوع آخر لا يبقى مختاراً بصمت بعد تبديل النوع
          setValue('', true);
        } else {
          syncInput();
        }
        if (open) render();
      });
    });
    if (select.form) {
      select.form.addEventListener('reset', function () {
        window.setTimeout(function () {
          closeList(true);
          syncTypeFilter();
          syncInput();
        }, 0);
      });
      // نص بحث لا يطابق المكان المختار لا يحجز مكاناً مخفياً
      // مختلفاً عما هو مكتوب: في الفلاتر يُمسح الاختيار، وفي
      // نموذج الحجز الإلزامي يُمنع الإرسال برسالة واضحة
      select.form.addEventListener('submit', function (event) {
        var item = selectedItem();
        var mismatch = !!item && normalize(input.value) !== item.nameNorm;
        if (!wasRequired) {
          if (mismatch) select.value = '';
          return;
        }
        if (!select.value || mismatch) {
          event.preventDefault();
          event.stopPropagation();
          input.setCustomValidity(mismatch
            ? (select.dataset.pickerMismatch || '')
            : (select.dataset.pickerRequired || ''));
          input.focus();
          openList();
          if (input.reportValidity) input.reportValidity();
        }
      }, true);
    }
    var initialSelected = selectedItem();
    if (initialSelected && typeInputs.length
        && activeType() !== initialSelected.type) {
      typeInputs.forEach(function (radio) {
        radio.checked = radio.value === initialSelected.type;
      });
    }
    syncTypeFilter();
    syncInput();
  }
  document.querySelectorAll('select[data-place-picker]').forEach(enhance);
})();
</script>

<script>
(function () {
  var shell = document.getElementById('booking-form-card');
  var collapse = document.getElementById('booking-form-collapse');
  var toggle = document.getElementById('booking-form-toggle');
  var select = document.getElementById('bk-place');
  var warning = document.getElementById('bk-place-warning');
  var form = document.getElementById('booking-form');

  function setToggle(open) {
    if (!toggle) return;
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    var label = toggle.querySelector('span');
    var icon = toggle.querySelector('i');
    if (label) label.textContent = open ? toggle.dataset.closeLabel : toggle.dataset.openLabel;
    if (icon) icon.className = 'bi bi-' + (open ? 'x-lg' : 'plus-lg');
  }
  function isOpen() {
    return !!collapse && collapse.classList.contains('show');
  }
  function showForm(focus) {
    if (!collapse) return;
    if (window.bootstrap && window.bootstrap.Collapse) {
      window.bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false }).show();
    } else {
      collapse.classList.add('show');
    }
    setToggle(true);
    if (focus && select) {
      window.setTimeout(function () { (document.getElementById('bk-place-search') || select).focus({ preventScroll: true }); }, 180);
    }
  }
  function hideForm() {
    if (!collapse) return;
    if (window.bootstrap && window.bootstrap.Collapse) {
      window.bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false }).hide();
    } else {
      collapse.classList.remove('show');
    }
    setToggle(false);
  }

  if (collapse) {
    collapse.addEventListener('shown.bs.collapse', function () {
      setToggle(true);
      var pickerInput = document.getElementById('bk-place-search');
      if (pickerInput || select) (pickerInput || select).focus({ preventScroll: true });
    });
    collapse.addEventListener('hidden.bs.collapse', function () { setToggle(false); });
    setToggle(isOpen());
    if (isOpen() && shell && (window.location.hash === '#booking-form-card'
        || new URLSearchParams(window.location.search).has('edit')
        || new URLSearchParams(window.location.search).has('new'))) {
      window.setTimeout(function () {
        shell.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }, 60);
    }
  }
  document.querySelectorAll('[data-booking-form-close]').forEach(function (button) {
    button.addEventListener('click', function () {
      if (form) form.reset();
      hideForm();
      if (toggle) toggle.focus();
    });
  });

  var filterCampus = document.getElementById('f-campus');
  var filterBuilding = document.getElementById('f-building');
  function syncBuildingOptions() {
    if (!filterCampus || !filterBuilding) return;
    var campus = filterCampus.value;
    Array.prototype.forEach.call(filterBuilding.options, function (option) {
      if (!option.value) return;
      option.hidden = !!campus && option.dataset.campus !== campus;
      option.disabled = option.hidden;
    });
    if (filterBuilding.selectedOptions.length
        && filterBuilding.selectedOptions[0].hidden) {
      filterBuilding.value = '';
    }
  }
  if (filterCampus) filterCampus.addEventListener('change', syncBuildingOptions);
  syncBuildingOptions();

  var dateInput = document.getElementById('bk-date');
  var startInput = document.getElementById('bk-start');
  var endInput = document.getElementById('bk-end');
  var statusInput = document.getElementById('bk-status');
  var repeatInput = document.getElementById('bk-repeat');
  var weeksInput = document.getElementById('bk-weeks');
  var repeatDetails = document.getElementById('bk-repeat-details');
  var repeatDayInputs = Array.prototype.slice.call(
    document.querySelectorAll('input[name="repeat_days[]"]'));
  var repeatEndInputs = Array.prototype.slice.call(
    document.querySelectorAll('input[name="repeat_end_mode"]'));
  var repeatUntilInput = document.getElementById('bk-repeat-until');
  var repeatWeeksWrap = document.getElementById('bk-repeat-weeks-wrap');
  var repeatUntilWrap = document.getElementById('bk-repeat-until-wrap');
  var repeatPreviewCount = document.getElementById('bk-repeat-preview-count');
  var repeatPreviewDates = document.getElementById('bk-repeat-preview-dates');
  var repeatError = document.getElementById('bk-repeat-error');
  var editScopeInputs = Array.prototype.slice.call(
    document.querySelectorAll('input[name="edit_scope"]'));
  var editScopeHint = document.getElementById('bk-edit-scope-hint');
  var submitButton = document.getElementById('bk-submit');
  var availabilityEmpty = document.getElementById('bk-availability-empty');
  var availabilityContent = document.getElementById('bk-availability-content');
  var availabilityStatus = document.getElementById('bk-availability-status');
  var repeatHint = document.getElementById('bk-repeat-hint');
  var slotsBox = document.getElementById('bk-slots');
  var busyBox = document.getElementById('bk-busy-times');
  var feedback = document.getElementById('bk-time-feedback');
  var waitlistJoin = document.getElementById('bk-waitlist-join');
  var formSummary = document.getElementById('bk-form-summary');
  var placeSection = document.querySelector('.booking-form-section--place');
  var labels = {
    loading: <?= json_encode(t('bookings_availability_loading'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    error: <?= json_encode(t('bookings_availability_error'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    capacity: <?= json_encode(t('bookings_place_capacity_value'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    capacityLabel: <?= json_encode(t('bookings_place_capacity'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    devicesLabel: <?= json_encode(t('bookings_place_devices'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    devices: <?= json_encode(t('bookings_place_devices_value'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    capacityUnknown: <?= json_encode(t('bookings_place_capacity_unknown'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    equipmentNone: <?= json_encode(t('bookings_place_equipment_none'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    readiness: <?= json_encode(t('bookings_maint_readiness'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    available: <?= json_encode(t('bookings_slot_available'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    booked: <?= json_encode(t('bookings_slot_booked'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    selected: <?= json_encode(t('bookings_slot_selected'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    busyTimes: <?= json_encode(t('bookings_busy_times'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    busyTimesRepeat: <?= json_encode(t('bookings_busy_times_repeat'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    busyNone: <?= json_encode(t('bookings_busy_none'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    busyNoneRepeat: <?= json_encode(t('bookings_busy_none_repeat'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    timeOrder: <?= json_encode(t('bookings_err_time_order'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    conflict: <?= json_encode(t('bookings_time_conflict'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    waitlistJoin: <?= json_encode(t('bookings_waitlist_join'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    timeAvailable: <?= json_encode(t('bookings_time_available'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    warnConfirm: <?= json_encode(t('bookings_warn_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    repeatPreviewCount: <?= json_encode(t('bookings_repeat_preview_count'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    repeatPreviewDate: <?= json_encode(t('bookings_repeat_preview_date'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    errRepeatDays: <?= json_encode(t('bookings_err_repeat_days'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    errRepeatUntil: <?= json_encode(t('bookings_err_repeat_until'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    errRepeatCount: <?= json_encode(t('bookings_err_repeat_count'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
    dayNames: <?= json_encode(array_map(fn($key) => t($key), $weekdayKeys), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
  };
  var availability = null;
  var availabilityFailed = false;
  var availabilityStale = false;
  var requestSequence = 0;
  var fetchTimer = null;
  var repeatValid = true;
  var repeatErrorText = '';
  var previousAnchorWeekday = null;

  if (!select || !form || !dateInput || !startInput || !endInput) return;

  function fill(template, values) {
    return String(template || '').replace(/\{(\w+)\}/g, function (_, key) {
      return values && values[key] !== undefined ? String(values[key]) : '';
    });
  }
  function parseDate(value) {
    var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value || ''));
    if (!match) return null;
    var date = new Date(parseInt(match[1], 10),
      parseInt(match[2], 10) - 1, parseInt(match[3], 10));
    return date.getFullYear() === parseInt(match[1], 10)
      && date.getMonth() === parseInt(match[2], 10) - 1
      && date.getDate() === parseInt(match[3], 10) ? date : null;
  }
  function dateText(date) {
    return date.getFullYear() + '-'
      + String(date.getMonth() + 1).padStart(2, '0') + '-'
      + String(date.getDate()).padStart(2, '0');
  }
  function addDays(date, days) {
    var next = new Date(date.getFullYear(), date.getMonth(), date.getDate());
    next.setDate(next.getDate() + days);
    return next;
  }
  function selectedRepeatDays() {
    return repeatDayInputs.filter(function (input) { return input.checked; })
      .map(function (input) { return parseInt(input.value, 10); })
      .sort(function (a, b) { return a - b; });
  }
  function repeatEndMode() {
    var checked = repeatEndInputs.filter(function (input) {
      return input.checked;
    })[0];
    return checked && checked.value === 'until' ? 'until' : 'weeks';
  }
  function editScopeIsSeries() {
    return editScopeInputs.some(function (input) {
      return input.checked && input.value === 'series';
    });
  }
  function syncRepeatHint() {
    if (repeatHint) {
      repeatHint.hidden = !((repeatInput && repeatInput.checked)
        || editScopeIsSeries());
    }
  }
  // مواعيد التكرار: من تاريخ الحجز شاملاً، إما ضمن عدد الأسابيع
  // (أقل من البدء + الأسابيع × 7 أيام) أو حتى تاريخ الانتهاء شاملاً
  // وبحد أقصى البدء + 111 يوماً، ولا بد من موعدين على الأقل
  function repeatOccurrences() {
    var result = { dates: [], error: '' };
    if (!repeatInput || !repeatInput.checked) return result;
    var start = parseDate(dateInput.value);
    var days = selectedRepeatDays();
    if (!days.length) {
      result.error = labels.errRepeatDays;
      return result;
    }
    if (!start) {
      result.error = labels.errRepeatCount;
      return result;
    }
    var endExclusive = null;
    if (repeatEndMode() === 'until') {
      var until = parseDate(repeatUntilInput ? repeatUntilInput.value : '');
      if (!until || until < start || until > addDays(start, 111)) {
        result.error = labels.errRepeatUntil;
        return result;
      }
      endExclusive = addDays(until, 1);
    } else {
      var weeks = weeksInput ? parseInt(weeksInput.value, 10) : NaN;
      if (!weeks || weeks < 2 || weeks > 16
          || !/^\d+$/.test(String(weeksInput.value).trim())) {
        result.error = labels.errRepeatCount;
        return result;
      }
      endExclusive = addDays(start, weeks * 7);
    }
    for (var date = start; date < endExclusive; date = addDays(date, 1)) {
      if (days.indexOf(date.getDay()) !== -1) result.dates.push(date);
    }
    if (result.dates.length < 2) result.error = labels.errRepeatCount;
    return result;
  }
  function renderRepeatPreview() {
    var repeating = !!(repeatInput && repeatInput.checked);
    if (repeatDetails) repeatDetails.hidden = !repeating;
    var untilMode = repeatEndMode() === 'until';
    if (repeatWeeksWrap) repeatWeeksWrap.hidden = untilMode;
    if (repeatUntilWrap) repeatUntilWrap.hidden = !untilMode;
    var start = parseDate(dateInput.value);
    if (repeatUntilInput && start) {
      repeatUntilInput.min = dateText(start);
      repeatUntilInput.max = dateText(addDays(start, 111));
    }
    var occurrences = repeatOccurrences();
    repeatErrorText = occurrences.error;
    repeatValid = !repeating || !occurrences.error;
    if (repeatPreviewCount) {
      repeatPreviewCount.textContent = fill(labels.repeatPreviewCount, {
        count: occurrences.dates.length
      });
    }
    if (repeatPreviewDates) {
      repeatPreviewDates.innerHTML = '';
      occurrences.dates.forEach(function (date) {
        var chip = document.createElement('span');
        chip.className = 'booking-repeat-date-chip';
        chip.textContent = fill(labels.repeatPreviewDate, {
          day: labels.dayNames[date.getDay()], date: dateText(date)
        });
        repeatPreviewDates.appendChild(chip);
      });
    }
    if (repeatError) {
      repeatError.textContent = occurrences.error;
      repeatError.hidden = !occurrences.error;
    }
    syncRepeatHint();
    refreshFeedback();
    return repeatValid;
  }
  // تغيير تاريخ الحجز: إذا كان اليوم المختار الوحيد هو يوم التاريخ
  // السابق، ينتقل الاختيار إلى يوم التاريخ الجديد
  function shiftRepeatDayWithDate() {
    var start = parseDate(dateInput.value);
    if (!start) return;
    var weekday = start.getDay();
    if (weekday > 4) return;
    if (previousAnchorWeekday !== null && weekday !== previousAnchorWeekday) {
      var selected = selectedRepeatDays();
      if (selected.length === 1 && selected[0] === previousAnchorWeekday) {
        repeatDayInputs.forEach(function (input) {
          input.checked = parseInt(input.value, 10) === weekday;
        });
      }
    }
    previousAnchorWeekday = weekday;
  }
  function minutes(value) {
    var match = /^([01]\d|2[0-3]):([0-5]\d)$/.exec(String(value || ''));
    return match ? (parseInt(match[1], 10) * 60) + parseInt(match[2], 10) : null;
  }
  function timeText(total) {
    var hours = Math.floor(total / 60);
    var mins = total % 60;
    return String(hours).padStart(2, '0') + ':' + String(mins).padStart(2, '0');
  }
  function selectedDuration() {
    var start = minutes(startInput.value);
    var end = minutes(endInput.value);
    if (start === null || end === null || end <= start) return 120;
    return Math.max(30, Math.min(720, end - start));
  }
  function currentWarning() {
    if (!availabilityStale && availability && availability.place
        && availability.place.warning) {
      return availability.place.warning;
    }
    var option = select.options[select.selectedIndex];
    return option ? (option.getAttribute('data-warning') || '') : '';
  }
  function findConflict(start, end) {
    if (!availability || !availability.busy) return null;
    var dates = availability.dates || [];
    for (var i = 0; i < dates.length; i++) {
      var intervals = availability.busy[dates[i]] || [];
      for (var j = 0; j < intervals.length; j++) {
        var busyStart = minutes(intervals[j].start);
        var busyEnd = minutes(intervals[j].end);
        if (busyStart !== null && busyEnd !== null && start < busyEnd && end > busyStart) {
          return { date: dates[i], start: intervals[j].start, end: intervals[j].end };
        }
      }
    }
    return null;
  }
  function isCancelledEdit() {
    return statusInput && statusInput.value === 'cancelled';
  }
  function refreshFeedback() {
    if (!feedback) return null;
    feedback.className = 'booking-time-feedback';
    feedback.textContent = '';
    if (submitButton) submitButton.disabled = !repeatValid;
    if (waitlistJoin) waitlistJoin.hidden = true;
    startInput.classList.remove('is-invalid');
    endInput.classList.remove('is-invalid');
    if (!availability || availabilityFailed || availabilityStale) return null;

    var start = minutes(startInput.value);
    var end = minutes(endInput.value);
    if (start === null || end === null) return null;
    if (end <= start) {
      feedback.classList.add('booking-time-feedback--conflict');
      feedback.textContent = labels.timeOrder;
      startInput.classList.add('is-invalid');
      endInput.classList.add('is-invalid');
      if (submitButton) submitButton.disabled = true;
      return { timeOrder: true };
    }
    if (isCancelledEdit()) return null;
    var conflict = findConflict(start, end);
    if (conflict) {
      feedback.classList.add('booking-time-feedback--conflict');
      feedback.textContent = fill(labels.conflict, {
        date: conflict.date, from: conflict.start, to: conflict.end
      });
      startInput.classList.add('is-invalid');
      endInput.classList.add('is-invalid');
      if (submitButton) submitButton.disabled = true;
      if (waitlistJoin) waitlistJoin.hidden = false;
      return conflict;
    }
    feedback.classList.add('booking-time-feedback--available');
    feedback.textContent = labels.timeAvailable;
    return null;
  }
  function renderSlots() {
    if (!slotsBox || !availability || availabilityStale) return;
    slotsBox.innerHTML = '';
    var duration = selectedDuration();
    var selectedStart = minutes(startInput.value);
    var selectedEnd = minutes(endInput.value);
    for (var start = 7 * 60; start + duration <= 21 * 60; start += 60) {
      (function (slotStart) {
        var slotEnd = slotStart + duration;
        var conflict = findConflict(slotStart, slotEnd);
        var isSelected = selectedStart === slotStart && selectedEnd === slotEnd;
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'booking-slot'
          + (conflict ? ' booking-slot--booked' : ' booking-slot--available')
          + (isSelected ? ' booking-slot--selected' : '');
        button.disabled = isCancelledEdit();
        button.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
        button.setAttribute('aria-label', timeText(slotStart) + '–' + timeText(slotEnd)
          + ' ' + (conflict ? labels.booked + ' — ' + labels.waitlistJoin
            : (isSelected ? labels.selected : labels.available)));

        var time = document.createElement('span');
        time.className = 'booking-slot__time';
        time.dir = 'ltr';
        time.textContent = timeText(slotStart) + '–' + timeText(slotEnd);
        var state = document.createElement('span');
        state.className = 'booking-slot__state';
        state.textContent = conflict ? labels.booked : (isSelected ? labels.selected : labels.available);
        button.appendChild(time);
        button.appendChild(state);
        button.addEventListener('click', function () {
          startInput.value = timeText(slotStart);
          endInput.value = timeText(slotEnd);
          renderSlots();
          refreshFeedback();
        });
        slotsBox.appendChild(button);
      })(start);
    }

    if (busyBox) {
      var dates = availability.dates || [dateInput.value];
      var busyLines = [];
      dates.forEach(function (busyDate) {
        var intervals = (availability.busy && availability.busy[busyDate]) || [];
        if (intervals.length) {
          busyLines.push((dates.length > 1 ? busyDate + ': ' : '')
            + intervals.map(function (item) {
              return item.start + '–' + item.end;
            }).join(' · '));
        }
      });
      busyBox.innerHTML = '';
      var title = document.createElement('strong');
      title.textContent = (dates.length > 1 ? labels.busyTimesRepeat : labels.busyTimes) + ': ';
      busyBox.appendChild(title);
      var detail = document.createElement('span');
      detail.dir = busyLines.length ? 'ltr' : 'auto';
      detail.textContent = busyLines.length ? busyLines.join(' · ')
        : (dates.length > 1 ? labels.busyNoneRepeat : labels.busyNone);
      busyBox.appendChild(detail);
    }
  }
  function renderPlace(place) {
    document.getElementById('bk-place-name').textContent = place.name || '';
    document.getElementById('bk-place-type').textContent = place.type_label || '';
    var capacityLabel = document.getElementById('bk-place-capacity-label');
    if (capacityLabel) {
      capacityLabel.innerHTML = '<i class="bi bi-people" aria-hidden="true"></i> ';
      capacityLabel.appendChild(document.createTextNode(
        place.type === 'lab' ? labels.devicesLabel : labels.capacityLabel));
    }
    document.getElementById('bk-place-capacity').textContent = place.type === 'lab'
      ? fill(labels.devices, { count: place.capacity || 0 })
      : (place.capacity > 0
        ? fill(labels.capacity, { count: place.capacity })
        : labels.capacityUnknown);
    var locationParts = [];
    [place.campus, place.building].forEach(function (value) {
      var part = String(value || '').trim();
      if (part !== '' && locationParts.indexOf(part) === -1) {
        locationParts.push(part);
      }
    });
    document.getElementById('bk-place-location').textContent =
      locationParts.join(' · ') || '—';
    var readinessBadge = document.getElementById('bk-place-readiness');
    readinessBadge.textContent = fill(labels.readiness, { percent: place.readiness });
    readinessBadge.classList.toggle('booking-readiness-badge--low',
      Number(place.readiness) < 100);
    var equipmentBox = document.getElementById('bk-place-equipment');
    equipmentBox.innerHTML = '';
    if (place.equipment && place.equipment.length) {
      place.equipment.forEach(function (label) {
        var chip = document.createElement('span');
        chip.className = 'booking-equipment-chip';
        chip.textContent = label;
        equipmentBox.appendChild(chip);
      });
    } else {
      equipmentBox.textContent = labels.equipmentNone;
    }
    if (warning) {
      warning.textContent = '';
      var warningText = place.warning || '';
      var placeName = String(place.name || '');
      var warningAt = placeName ? warningText.indexOf(placeName) : -1;
      if (warningAt >= 0) {
        warning.appendChild(document.createTextNode(
          warningText.slice(0, warningAt)));
        var warningPlace = document.createElement('bdi');
        warningPlace.className = 'booking-place-bidi';
        warningPlace.textContent = placeName;
        warning.appendChild(warningPlace);
        warning.appendChild(document.createTextNode(
          warningText.slice(warningAt + placeName.length)));
      } else {
        warning.textContent = warningText;
      }
      warning.hidden = !warningText;
    }
  }
  function setStatus(text, isError) {
    if (!availabilityStatus) return;
    availabilityStatus.textContent = text || '';
    availabilityStatus.hidden = !text;
    availabilityStatus.classList.toggle('text-danger', !!isError);
    availabilityStatus.classList.toggle('text-muted', !isError);
  }
  function clearAvailability() {
    availability = null;
    availabilityFailed = false;
    availabilityStale = false;
    if (availabilityContent) availabilityContent.hidden = true;
    if (availabilityEmpty) availabilityEmpty.hidden = false;
    setStatus('', false);
    if (submitButton) submitButton.disabled = !repeatValid;
    if (feedback) {
      feedback.className = 'booking-time-feedback';
      feedback.textContent = '';
    }
    if (waitlistJoin) waitlistJoin.hidden = true;
    startInput.classList.remove('is-invalid');
    endInput.classList.remove('is-invalid');
  }
  function markAvailabilityStale() {
    // تغيير المكان/التاريخ/التكرار: التوفر المعروض صار لاختيار
    // سابق، فلا يعطّل الحفظ ولا يؤكده حتى يصل الرد الجديد،
    // وفحص الخادم عند الحفظ باقٍ كما هو
    availabilityStale = true;
    if (submitButton) submitButton.disabled = !repeatValid;
    if (feedback) {
      feedback.className = 'booking-time-feedback';
      feedback.textContent = '';
    }
    if (waitlistJoin) waitlistJoin.hidden = true;
    startInput.classList.remove('is-invalid');
    endInput.classList.remove('is-invalid');
    if (select.value && dateInput.value) {
      if (availabilityEmpty) availabilityEmpty.hidden = true;
      setStatus(labels.loading, false);
      syncRepeatHint();
    }
  }
  function loadAvailability() {
    window.clearTimeout(fetchTimer);
    if (!select.value || !dateInput.value) {
      requestSequence++;
      clearAvailability();
      return;
    }
    var sequence = ++requestSequence;
    availabilityFailed = false;
    markAvailabilityStale();

    var params = new URLSearchParams();
    params.set('place', select.value);
    params.set('date', dateInput.value);
    params.set('exclude_id', form.dataset.excludeId || '0');
    if (repeatInput && repeatInput.checked) {
      params.set('repeat_weekly', '1');
      params.set('repeat_days', selectedRepeatDays().join(','));
      params.set('repeat_end_mode', repeatEndMode());
      params.set('repeat_weeks', weeksInput ? weeksInput.value : '4');
      params.set('repeat_until', repeatUntilInput ? repeatUntilInput.value : '');
    }
    if (editScopeIsSeries()) {
      params.set('exclude_series', '1');
    }
    var separator = form.dataset.availabilityUrl.indexOf('?') === -1 ? '?' : '&';
    fetch(form.dataset.availabilityUrl + separator + params.toString(), {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    }).then(function (response) {
      return response.json().then(function (payload) {
        if (!response.ok || !payload.ok) {
          var serverError = new Error(payload.message || labels.error);
          serverError.fromServer = !!payload.message;
          throw serverError;
        }
        return payload;
      });
    }).then(function (payload) {
      if (sequence !== requestSequence) return;
      availability = payload;
      availabilityFailed = false;
      availabilityStale = false;
      renderPlace(payload.place || {});
      if (availabilityContent) availabilityContent.hidden = false;
      setStatus('', false);
      renderSlots();
      refreshFeedback();
    }).catch(function (error) {
      if (sequence !== requestSequence) return;
      availability = null;
      availabilityFailed = true;
      availabilityStale = false;
      if (availabilityContent) availabilityContent.hidden = true;
      if (feedback) {
        feedback.className = 'booking-time-feedback';
        feedback.textContent = '';
      }
      startInput.classList.remove('is-invalid');
      endInput.classList.remove('is-invalid');
      // رسالة الخادم وحدها تظهر؛ أخطاء الشبكة/JSON رسالتها
      // إنجليزية من المتصفح فتُستبدل بالرسالة العامة
      setStatus(error && error.fromServer ? error.message : labels.error, true);
      if (submitButton) submitButton.disabled = !repeatValid;
    });
  }
  function syncFormSummary() {
    var option = select.options[select.selectedIndex];
    var placeName = select.value && option ? option.textContent.trim() : '';
    var type = select.value ? String(select.value).split(':')[0] : '';
    if (!type) {
      var checkedType = form.querySelector('input[name="booking_place_type"]:checked');
      type = checkedType ? checkedType.value : '';
    }
    if (placeSection) placeSection.dataset.placeType = type || '';
    if (!formSummary) return;
    var parts = [];
    if (placeName) parts.push(placeName);
    if (dateInput.value) parts.push(dateInput.value);
    if (startInput.value && endInput.value) {
      parts.push(startInput.value + ' – ' + endInput.value);
    }
    formSummary.textContent = parts.join(' · ');
    formSummary.hidden = parts.length === 0;
  }
  function scheduleAvailability() {
    syncFormSummary();
    markAvailabilityStale();
    window.clearTimeout(fetchTimer);
    fetchTimer = window.setTimeout(loadAvailability, 180);
  }

  function onRepeatChange() {
    renderRepeatPreview();
    scheduleAvailability();
  }
  form.querySelectorAll('input[name="booking_place_type"]').forEach(function (input) {
    input.addEventListener('change', syncFormSummary);
  });
  select.addEventListener('change', scheduleAvailability);
  ['change', 'input'].forEach(function (eventName) {
    dateInput.addEventListener(eventName, function () {
      shiftRepeatDayWithDate();
      renderRepeatPreview();
      scheduleAvailability();
    });
  });
  if (repeatInput) repeatInput.addEventListener('change', onRepeatChange);
  repeatDayInputs.forEach(function (input) {
    input.addEventListener('change', onRepeatChange);
  });
  repeatEndInputs.forEach(function (input) {
    input.addEventListener('change', onRepeatChange);
  });
  if (repeatUntilInput) {
    repeatUntilInput.addEventListener('change', onRepeatChange);
    repeatUntilInput.addEventListener('input', onRepeatChange);
  }
  if (weeksInput) {
    weeksInput.addEventListener('change', onRepeatChange);
    weeksInput.addEventListener('input', onRepeatChange);
  }
  editScopeInputs.forEach(function (input) {
    input.addEventListener('change', function () {
      if (editScopeHint) {
        editScopeHint.textContent = editScopeIsSeries()
          ? editScopeHint.dataset.seriesHint
          : editScopeHint.dataset.singleHint;
      }
      syncRepeatHint();
      scheduleAvailability();
    });
  });
  [startInput, endInput].forEach(function (input) {
    ['change', 'input'].forEach(function (eventName) {
      input.addEventListener(eventName, function () {
        syncFormSummary();
        renderSlots();
        refreshFeedback();
      });
    });
  });
  if (statusInput) {
    statusInput.addEventListener('change', function () {
      renderSlots();
      refreshFeedback();
    });
  }
  if (collapse) {
    collapse.addEventListener('shown.bs.collapse', scheduleAvailability);
  }
  form.addEventListener('reset', function () {
    window.setTimeout(function () {
      previousAnchorWeekday = null;
      shiftRepeatDayWithDate();
      renderRepeatPreview();
      scheduleAvailability();
    }, 0);
  });
  shiftRepeatDayWithDate();
  renderRepeatPreview();
  syncFormSummary();
  loadAvailability();
  form.addEventListener('submit', function (event) {
    var isWaitlistJoin = event.submitter
      && String(event.submitter.formAction || '').indexOf('waitlist-join') !== -1;
    if (!renderRepeatPreview()) {
      event.preventDefault();
      if (repeatError) {
        repeatError.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      var focusTarget = repeatErrorText === labels.errRepeatUntil
        ? repeatUntilInput
        : (repeatDayInputs[0] || weeksInput);
      if (focusTarget) focusTarget.focus({ preventScroll: true });
      return;
    }
    if (refreshFeedback() && !isWaitlistJoin) {
      event.preventDefault();
      if (feedback) feedback.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    if (isWaitlistJoin) return;
    var text = currentWarning();
    if (text !== '' && !window.confirm(text + '\n' + labels.warnConfirm)) {
      event.preventDefault();
    }
  });
})();
</script>

<script>
// سجل تعديلات الحجز: جلب عند فتح النافذة وعرضه كخط زمني.
// كل النصوص القادمة من الخادم تُعرض بـ textContent فقط،
// فلا تُفسَّر عناوين الحجوزات أو أسماء الأشخاص كـ HTML أبداً.
(function () {
  var modal = document.getElementById('booking-history-modal');
  var body = document.getElementById('booking-history-body');
  var subtitle = document.getElementById('booking-history-subtitle');
  if (!modal || !body) return;
  var requestToken = 0;
  var icons = {
    created: 'bi-calendar-plus',
    edited: 'bi-pencil',
    moved: 'bi-arrow-left-right',
    cancelled: 'bi-x-circle',
    reconfirmed: 'bi-check-circle',
    waitlist_claimed: 'bi-hourglass-split'
  };

  function message(text, className) {
    body.textContent = '';
    var div = document.createElement('div');
    div.className = className;
    div.textContent = text;
    body.appendChild(div);
  }

  function render(data) {
    body.textContent = '';
    if (subtitle) {
      subtitle.textContent = '';
      if (data.title || data.place) {
        subtitle.appendChild(document.createTextNode(
          '— ' + (data.title || '')));
        if (data.place) {
          subtitle.appendChild(document.createTextNode(
            data.title ? ' · ' : ''));
          var subtitlePlace = document.createElement('bdi');
          subtitlePlace.className = 'booking-place-bidi';
          subtitlePlace.textContent = data.place;
          subtitle.appendChild(subtitlePlace);
        }
      }
    }
    var events = Array.isArray(data.events) ? data.events : [];
    if (!events.length) {
      message(modal.dataset.emptyLabel || '', 'text-muted text-center py-3');
      return;
    }
    var list = document.createElement('ol');
    list.className = 'booking-history-timeline';
    events.forEach(function (event) {
      var item = document.createElement('li');
      item.className = 'booking-history-event booking-history-event--'
        + (icons[event.event_type] ? event.event_type : 'edited');

      var head = document.createElement('div');
      head.className = 'booking-history-event__head';
      var icon = document.createElement('i');
      icon.className = 'bi ' + (icons[event.event_type] || icons.edited);
      icon.setAttribute('aria-hidden', 'true');
      var label = document.createElement('strong');
      label.textContent = event.label || '';
      head.appendChild(icon);
      head.appendChild(label);
      item.appendChild(head);

      if (event.meta) {
        var meta = document.createElement('div');
        meta.className = 'booking-history-event__meta';
        meta.textContent = event.meta;
        item.appendChild(meta);
      }

      var changes = Array.isArray(event.changes) ? event.changes : [];
      if (changes.length) {
        var changeList = document.createElement('ul');
        changeList.className = 'booking-history-changes';
        changes.forEach(function (change) {
          var row = document.createElement('li');
          var field = document.createElement('span');
          field.className = 'booking-history-changes__field';
          field.textContent = (change.label || '') + ': ';
          var text = document.createElement(
            change.key === 'place' ? 'bdi' : 'span');
          if (change.key === 'place') {
            text.className = 'booking-place-bidi';
          }
          text.textContent = change.text || '';
          row.appendChild(field);
          row.appendChild(text);
          changeList.appendChild(row);
        });
        item.appendChild(changeList);
      }

      if (event.legacy_note) {
        var note = document.createElement('div');
        note.className = 'booking-history-event__legacy';
        note.textContent = event.legacy_note;
        item.appendChild(note);
      }
      list.appendChild(item);
    });
    body.appendChild(list);
  }

  document.addEventListener('click', function (event) {
    var button = event.target.closest
      ? event.target.closest('.booking-history-btn') : null;
    if (!button) return;
    var bookingId = button.getAttribute('data-booking-id') || '';
    var token = ++requestToken;
    if (subtitle) subtitle.textContent = '';
    message(modal.dataset.loadingLabel || '', 'text-muted text-center py-3');
    var url = (modal.dataset.historyUrl || '')
      + '?id=' + encodeURIComponent(bookingId);
    fetch(url, {
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json' }
    }).then(function (response) {
      return response.json().then(function (data) {
        if (!response.ok || !data || data.ok !== true) {
          throw new Error('history');
        }
        return data;
      });
    }).then(function (data) {
      if (token === requestToken) render(data);
    }).catch(function () {
      if (token === requestToken) {
        message(modal.dataset.errorLabel || '',
          'alert alert-danger mb-0');
      }
    });
  });
})();
</script>
<?php require APPROOT . '/views/layouts/footer.php'; ?>
