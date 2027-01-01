<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$s           = $data['settings'] ?? [];
$alertsCount = (int)($data['alerts_count'] ?? 0);
$backups     = $data['backups'] ?? [];
$lastBackup  = $backups[0] ?? null;
$canViewSettings = !empty($data['can_view_settings']);
$canEditSettings = $canViewSettings && (!function_exists('can') || can('settings.edit'));
$canManageTemplates = function_exists('can') && can('tickets.templates');
$canBackupSettings = !function_exists('can') || can('settings.backup');
$fmtSize = function (int $bytes): string {
    if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
    if ($bytes >= 1024) return number_format($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
};
$isEnabled   = (($s['notifications_enabled'] ?? '1') === '1');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-gear-wide-connected text-primary ms-2"></i><?= t('settings_title') ?>
    </h3>
    <p class="text-muted small mb-0"><?= t('settings_subtitle') ?></p>
  </div>

  <div>
    <?php if ($isEnabled) { ?>
      <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
        <i class="bi bi-bell-fill ms-1"></i> <?= t('settings_center_on', ['count' => $alertsCount]) ?>
      </span>
    <?php } else { ?>
      <span class="badge bg-secondary-subtle text-secondary border px-3 py-2 rounded-pill">
        <i class="bi bi-bell-slash ms-1"></i> <?= t('settings_center_off') ?>
      </span>
    <?php } ?>
  </div>
</div>

<?php if (function_exists('flash')) { flash('settings_msg'); } ?>
<?php if ($canViewSettings): ?>

<form method="POST" action="<?= url('settings/save') ?>">
  <?= function_exists('csrf_field') ? csrf_field() : '' ?>

  <!-- بطاقة التشغيل العام -->
  <div class="cardx p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center">
      <div>
        <h5 class="fw-bold mb-1"><?= t('settings_master_title') ?></h5>
        <div class="text-muted small"><?= t('settings_master_desc') ?></div>
      </div>
      <div class="form-check form-switch fs-4">
        <input class="form-check-input" type="checkbox" role="switch" id="masterSwitch"
               name="notifications_enabled" value="1" <?= $isEnabled ? 'checked' : '' ?>>
      </div>
    </div>
  </div>

  <!-- بطاقات أنواع التنبيهات -->
  <div class="row g-3 mb-4" id="alertsSubSettings">

    <!-- 1. ضمان الأجهزة -->
    <div class="col-md-6 col-xl-3">
      <div class="cardx p-4 h-100">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-shield-exclamation fs-4 text-warning"></i>
            <h6 class="fw-bold mb-0"><?= t('settings_warranty_title') ?></h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_warranty" value="1"
                   <?= (($s['notify_warranty'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted"><?= t('settings_warranty_desc') ?></p>
        <label class="form-label small fw-bold"><?= t('settings_warranty_days') ?></label>
        <input type="number" name="warranty_days" class="form-control" min="1" max="365"
               value="<?= (int)($s['warranty_days'] ?? 30) ?>">
      </div>
    </div>

    <!-- 2. نقص قطع الغيار -->
    <div class="col-md-6 col-xl-3">
      <div class="cardx p-4 h-100">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-tools fs-4 text-danger"></i>
            <h6 class="fw-bold mb-0"><?= t('settings_low_stock_title') ?></h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_low_stock" value="1"
                   <?= (($s['notify_low_stock'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted"><?= t('settings_low_stock_desc') ?></p>
        <div class="small text-muted border rounded p-2 mt-auto">
          <i class="bi bi-info-circle ms-1"></i> <?= t('settings_low_stock_note') ?>
        </div>
      </div>
    </div>

    <!-- 3. تجاوز وقت SLA للتذاكر -->
    <div class="col-md-6 col-xl-3">
      <div class="cardx p-4 h-100">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-alarm fs-4 text-primary"></i>
            <h6 class="fw-bold mb-0"><?= t('settings_sla_title') ?></h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_sla" value="1"
                   <?= (($s['notify_sla'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted"><?= t('settings_sla_desc') ?></p>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-bold"><?= t('settings_sla_critical') ?></label>
            <input type="number" name="sla_hours_critical" class="form-control" min="1" max="2160"
                   value="<?= (int)($s['sla_hours_critical'] ?? 4) ?>">
          </div>
          <div class="col-6">
            <label class="form-label small fw-bold"><?= t('settings_sla_high') ?></label>
            <input type="number" name="sla_hours_high" class="form-control" min="1" max="2160"
                   value="<?= (int)($s['sla_hours_high'] ?? ($s['sla_hours'] ?? 24)) ?>">
          </div>
          <div class="col-6">
            <label class="form-label small fw-bold"><?= t('settings_sla_medium') ?></label>
            <input type="number" name="sla_hours_medium" class="form-control" min="1" max="2160"
                   value="<?= (int)($s['sla_hours_medium'] ?? 72) ?>">
          </div>
          <div class="col-6">
            <label class="form-label small fw-bold"><?= t('settings_sla_low') ?></label>
            <input type="number" name="sla_hours_low" class="form-control" min="1" max="2160"
                   value="<?= (int)($s['sla_hours_low'] ?? 168) ?>">
          </div>
        </div>
      </div>
    </div>

    <!-- 4. متابعة البلاغات الراكدة -->
    <div class="col-md-6 col-xl-3">
      <div class="cardx p-4 h-100">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-hourglass-split fs-4 text-danger"></i>
            <h6 class="fw-bold mb-0"><?= t('settings_followup_title') ?></h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_followup" value="1"
                   <?= (($s['notify_followup'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted"><?= t('settings_followup_desc') ?></p>
        <label class="form-label small fw-bold"><?= t('settings_followup_days') ?></label>
        <input type="number" name="followup_days" class="form-control" min="1" max="90"
               value="<?= function_exists('followupAlertDays') ? followupAlertDays($s) : max(1, min(90, (int)($s['followup_days'] ?? 3))) ?>">
      </div>
    </div>

    <!-- 5. العطل المتكرر -->
    <div class="col-md-6 col-xl-3">
      <div class="cardx p-4 h-100 repeat-fault-settings">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-arrow-repeat fs-4 text-warning"></i>
            <h6 class="fw-bold mb-0"><?= t('settings_repeat_fault_title') ?></h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_repeat_fault" value="1"
                   <?= (($s['notify_repeat_fault'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted"><?= t('settings_repeat_fault_desc') ?></p>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-bold"><?= t('settings_repeat_fault_threshold') ?></label>
            <input type="number" name="repeat_fault_threshold" class="form-control" min="2" max="20"
                   value="<?= max(2, min(20, (int)($s['repeat_fault_threshold'] ?? 3))) ?>">
          </div>
          <div class="col-6">
            <label class="form-label small fw-bold"><?= t('settings_repeat_fault_window') ?></label>
            <input type="number" name="repeat_fault_window_days" class="form-control" min="7" max="365"
                   value="<?= max(7, min(365, (int)($s['repeat_fault_window_days'] ?? 90))) ?>">
          </div>
        </div>
      </div>
    </div>

  </div>

  <!-- مصفوفة SLA لكل قسم×أولوية (اختيارية، فارغ = العام) -->
  <div class="cardx p-4 mb-4">
    <h6 class="fw-bold mb-1"><i class="bi bi-alarm text-primary ms-2"></i><?= t('settings_sla_dept_title') ?></h6>
    <p class="small text-muted"><?= t('settings_sla_dept_desc') ?></p>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead>
          <tr>
            <th><?= t('settings_sla_department') ?></th>
            <th><?= t('settings_sla_critical') ?></th>
            <th><?= t('settings_sla_high') ?></th>
            <th><?= t('settings_sla_medium') ?></th>
            <th><?= t('settings_sla_low') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php
          $slaDepts = function_exists('ticketDepartments') ? ticketDepartments() : [];
          $slaGeneral = [
              'critical' => (int)($s['sla_hours_critical'] ?? 4),
              'high' => (int)($s['sla_hours_high'] ?? ($s['sla_hours'] ?? 24)),
              'medium' => (int)($s['sla_hours_medium'] ?? 72),
              'low' => (int)($s['sla_hours_low'] ?? 168),
          ];
          foreach ($slaDepts as $slaDept):
              $slaCode = (string)($slaDept['code'] ?? '');
              if ($slaCode === '') continue;
          ?>
          <tr>
            <th class="fw-bold"><?= htmlspecialchars(function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel($slaCode) : $slaCode, ENT_QUOTES, 'UTF-8') ?></th>
            <?php foreach (['critical', 'high', 'medium', 'low'] as $slaPrio):
                $slaKey = 'sla_hours_' . $slaCode . '_' . $slaPrio;
                $slaVal = trim((string)($s[$slaKey] ?? ''));
            ?>
            <td>
              <input type="number" name="<?= htmlspecialchars($slaKey, ENT_QUOTES, 'UTF-8') ?>"
                     class="form-control" min="1" max="2160"
                     placeholder="<?= htmlspecialchars(t('settings_sla_optional_placeholder') . ' (' . $slaGeneral[$slaPrio] . ')', ENT_QUOTES, 'UTF-8') ?>"
                     value="<?= $slaVal !== '' ? (int)$slaVal : '' ?>">
            </td>
            <?php endforeach; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- بطاقة الإرسال عبر البريد الإلكتروني -->
  <div class="cardx p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <h6 class="fw-bold mb-1"><i class="bi bi-envelope-at text-primary ms-2"></i><?= t('settings_email_title') ?></h6>
        <div class="text-muted small"><?= t('settings_email_desc') ?></div>
      </div>
      <div class="form-check form-switch fs-5">
        <input class="form-check-input" type="checkbox" role="switch" name="notify_email_enabled" value="1"
               <?= (($s['notify_email_enabled'] ?? '0') === '1') ? 'checked' : '' ?>>
      </div>
    </div>

    <div class="row g-3 align-items-end">
      <div class="col-md-6">
        <label class="form-label small fw-bold"><?= t('settings_email_to') ?></label>
        <input type="email" name="notify_email_to" class="form-control" dir="ltr"
               placeholder="admin@uj.edu.sa"
               value="<?= htmlspecialchars((string)($s['notify_email_to'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="col-md-6 d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
          <i class="bi bi-check2-circle ms-1"></i> <?= t('settings_save') ?>
        </button>

        <button type="submit" formaction="<?= url('settings/test_email') ?>" class="btn btn-outline-secondary" style="border-radius: 12px;">
          <i class="bi bi-send ms-1"></i> <?= t('settings_send_now') ?>
        </button>
      </div>
    </div>
  </div>
</form>


<!-- بطاقة التشغيل والأمان: الصيانة / الجلسة / القفل / الإعلان -->
<div class="cardx p-4 mb-4">
  <div class="mb-3">
    <h6 class="fw-bold mb-1"><i class="bi bi-shield-lock text-primary ms-2"></i><?= t('settings_suite_title') ?></h6>
    <div class="text-muted small"><?= t('settings_suite_desc') ?></div>
  </div>

  <?php if ($canEditSettings) { ?>
  <form method="POST" action="<?= url('settings/suite_save') ?>">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>

    <!-- وضع الصيانة -->
    <div class="border rounded p-3 mb-3">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <div>
          <div class="fw-bold small"><i class="bi bi-tools text-warning ms-1"></i><?= t('settings_maintenance_title') ?></div>
          <div class="text-muted small"><?= t('settings_maintenance_desc') ?></div>
        </div>
        <div class="form-check form-switch fs-5">
          <input class="form-check-input" type="checkbox" role="switch" name="maintenance_enabled" value="1"
                 <?= (($s['maintenance_enabled'] ?? '0') === '1') ? 'checked' : '' ?>>
        </div>
      </div>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label small fw-bold"><?= t('settings_maintenance_message_ar') ?></label>
          <textarea name="maintenance_message_ar" class="form-control" rows="2" maxlength="1000"
                    placeholder="<?= htmlspecialchars(t('maintenance_default_message'), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)($s['maintenance_message_ar'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-bold"><?= t('settings_maintenance_message_en') ?></label>
          <textarea name="maintenance_message_en" class="form-control" rows="2" maxlength="1000" dir="ltr"
                    placeholder="<?= htmlspecialchars(langStrings('en')['maintenance_default_message'] ?? '', ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string)($s['maintenance_message_en'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>
      </div>
    </div>

    <div class="row g-3 mb-3">
      <!-- مدة الجلسة -->
      <div class="col-md-6">
        <div class="border rounded p-3 h-100">
          <div class="fw-bold small mb-1"><i class="bi bi-hourglass-split text-primary ms-1"></i><?= t('settings_session_title') ?></div>
          <div class="text-muted small mb-2"><?= t('settings_session_desc') ?></div>
          <label class="form-label small fw-bold"><?= t('settings_session_minutes') ?></label>
          <input type="number" name="session_idle_minutes" class="form-control" min="0" max="1440"
                 value="<?= max(0, min(1440, (int)($s['session_idle_minutes'] ?? 0))) ?>">
        </div>
      </div>
      <!-- قفل الحساب -->
      <div class="col-md-6">
        <div class="border rounded p-3 h-100">
          <div class="fw-bold small mb-1"><i class="bi bi-person-lock text-danger ms-1"></i><?= t('settings_lockout_title') ?></div>
          <div class="text-muted small mb-2"><?= t('settings_lockout_desc') ?></div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small fw-bold"><?= t('settings_lockout_max') ?></label>
              <input type="number" name="lockout_max_attempts" class="form-control" min="0" max="50"
                     value="<?= max(0, min(50, (int)($s['lockout_max_attempts'] ?? 5))) ?>">
            </div>
            <div class="col-6">
              <label class="form-label small fw-bold"><?= t('settings_lockout_minutes') ?></label>
              <input type="number" name="lockout_minutes" class="form-control" min="1" max="1440"
                     value="<?= max(1, min(1440, (int)($s['lockout_minutes'] ?? 15))) ?>">
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- الإعلان العام -->
    <div class="border rounded p-3 mb-3">
      <div class="d-flex justify-content-between align-items-start mb-2">
        <div>
          <div class="fw-bold small"><i class="bi bi-megaphone text-info ms-1"></i><?= t('settings_announcement_title') ?></div>
          <div class="text-muted small"><?= t('settings_announcement_desc') ?></div>
        </div>
        <div class="form-check form-switch fs-5">
          <input class="form-check-input" type="checkbox" role="switch" name="announcement_enabled" value="1"
                 <?= (($s['announcement_enabled'] ?? '0') === '1') ? 'checked' : '' ?>>
        </div>
      </div>
      <div class="row g-3">
        <div class="col-md-5">
          <label class="form-label small fw-bold"><?= t('settings_announcement_text_ar') ?></label>
          <input type="text" name="announcement_text_ar" class="form-control" maxlength="500"
                 value="<?= htmlspecialchars((string)($s['announcement_text_ar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="col-md-5">
          <label class="form-label small fw-bold"><?= t('settings_announcement_text_en') ?></label>
          <input type="text" name="announcement_text_en" class="form-control" maxlength="500" dir="ltr"
                 value="<?= htmlspecialchars((string)($s['announcement_text_en'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label small fw-bold"><?= t('settings_announcement_until') ?></label>
          <input type="date" name="announcement_until" class="form-control"
                 value="<?= htmlspecialchars((string)($s['announcement_until'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        </div>
      </div>
    </div>

    <!-- بلاغات القاعات بالباركود -->
    <div class="border rounded p-3 mb-3">
      <div class="fw-bold small mb-1"><i class="bi bi-qr-code text-primary ms-1"></i><?= t('settings_qr_title') ?></div>
      <div class="text-muted small mb-2"><?= t('settings_qr_desc') ?></div>
      <label class="form-label small fw-bold"><?= t('settings_qr_mode') ?></label>
      <?php $qrMode = (string)($s['qr_verification_mode'] ?? 'whatsapp_demo'); ?>
      <div class="mb-2">
        <label class="d-block small mb-1"><input type="radio" name="qr_verification_mode" value="whatsapp_demo" <?= $qrMode === 'whatsapp_demo' ? 'checked' : '' ?>> <?= t('settings_qr_mode_whatsapp_demo') ?></label>
        <label class="d-block small mb-1"><input type="radio" name="qr_verification_mode" value="email" <?= $qrMode === 'email' ? 'checked' : '' ?>> <?= t('settings_qr_mode_email') ?></label>
        <label class="d-block small"><input type="radio" name="qr_verification_mode" value="whatsapp_official" <?= $qrMode === 'whatsapp_official' ? 'checked' : '' ?>> <?= t('settings_qr_mode_whatsapp_official') ?></label>
      </div>
      <label class="form-label small fw-bold"><?= t('settings_qr_domains') ?></label>
      <input type="text" name="qr_allowed_email_domains" class="form-control" dir="ltr"
             value="<?= htmlspecialchars((string)($s['qr_allowed_email_domains'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
             placeholder="<?= htmlspecialchars(t('settings_qr_domains_placeholder'), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
      <i class="bi bi-check2-circle ms-1"></i> <?= t('settings_suite_save') ?>
    </button>
  </form>
  <?php } else { ?>
  <div class="small text-muted">
    <?= t('settings_maintenance_title') ?>: <?= (($s['maintenance_enabled'] ?? '0') === '1') ? '✓' : '—' ?> ·
    <?= t('settings_session_title') ?>: <?= (int)($s['session_idle_minutes'] ?? 0) ?> ·
    <?= t('settings_announcement_title') ?>: <?= (($s['announcement_enabled'] ?? '0') === '1') ? '✓' : '—' ?>
  </div>
  <?php } ?>
</div>

<!-- بطاقة موافقة الحجوزات -->
<div class="cardx p-4 mb-4">
  <div class="mb-3">
    <h6 class="fw-bold mb-1"><i class="bi bi-calendar-check text-primary ms-2"></i><?= t('settings_booking_approval_title') ?></h6>
    <div class="text-muted small"><?= t('settings_booking_approval_desc') ?></div>
  </div>
  <?php if (!empty($data['can_booking_approval_settings'])) { ?>
  <?php $approvalTypes = array_filter(array_map('trim', explode(',', (string)($s['booking_approval_place_types'] ?? '')))); ?>
  <form method="POST" action="<?= url('settings/booking_approval_save') ?>">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <div class="border rounded p-3 mb-3">
      <div class="d-flex justify-content-between align-items-start mb-3">
        <div>
          <div class="fw-bold small"><?= t('settings_booking_approval_enabled') ?></div>
          <div class="text-muted small"><?= t('settings_booking_approval_hold') ?></div>
        </div>
        <div class="form-check form-switch fs-5">
          <input class="form-check-input" type="checkbox" role="switch" name="booking_approval_enabled" value="1"
                 <?= (($s['booking_approval_enabled'] ?? '1') === '1') ? 'checked' : '' ?>>
        </div>
      </div>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="d-block small mb-2"><input type="checkbox" name="booking_approval_lecturer" value="1" <?= (($s['booking_approval_lecturer'] ?? '1') === '1') ? 'checked' : '' ?>> <?= t('settings_booking_approval_lecturer') ?></label>
          <label class="d-block small mb-2"><input type="checkbox" name="booking_approval_weekend" value="1" <?= (($s['booking_approval_weekend'] ?? '1') === '1') ? 'checked' : '' ?>> <?= t('settings_booking_approval_weekend') ?></label>
          <label class="d-block small"><input type="checkbox" name="booking_approval_evening" value="1" <?= (($s['booking_approval_evening'] ?? '1') === '1') ? 'checked' : '' ?>> <?= t('settings_booking_approval_evening') ?></label>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-bold"><?= t('settings_booking_approval_evening_hour') ?></label>
          <input type="number" name="booking_approval_evening_hour" class="form-control mb-3" min="0" max="23"
                 value="<?= max(0, min(23, (int)($s['booking_approval_evening_hour'] ?? 17))) ?>">
          <div class="form-label small fw-bold"><?= t('settings_booking_approval_place_types') ?></div>
          <?php foreach (['lab' => 'bookings_type_lab', 'classroom' => 'bookings_type_classroom'] as $type => $labelKey) { ?>
            <label class="d-inline-block small me-3"><input type="checkbox" name="booking_approval_place_types[]" value="<?= $type ?>" <?= in_array($type, $approvalTypes, true) ? 'checked' : '' ?>> <?= t($labelKey) ?></label>
          <?php } ?>
        </div>
      </div>
    </div>
    <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
      <i class="bi bi-check2-circle ms-1"></i> <?= t('settings_booking_approval_save') ?>
    </button>
  </form>
  <?php } else { ?>
  <div class="small text-muted"><?= t('settings_booking_approval_title') ?>: <?= (($s['booking_approval_enabled'] ?? '1') === '1') ? '✓' : '—' ?></div>
  <?php } ?>
</div>

<?php endif; ?>

<!-- بطاقة قوالب البلاغات السريعة -->
<div class="cardx p-4 mb-4" id="ticket-templates">
  <div class="mb-3">
    <h6 class="fw-bold mb-1"><i class="bi bi-lightning-charge text-warning ms-2"></i><?= t('ticket_templates_title') ?></h6>
    <div class="text-muted small"><?= t('ticket_templates_desc') ?></div>
  </div>
  <?php
    $ticketTemplates = is_array($data['ticket_templates'] ?? null) ? $data['ticket_templates'] : [];
    $templateEdit = $data['ticket_template_edit'] ?? null;
    $templateDepartments = function_exists('ticketDepartmentOptions') ? ticketDepartmentOptions() : [];
    if ($templateEdit && !isset($templateDepartments[(string)$templateEdit->department])) {
        $templateDepartments[(string)$templateEdit->department] = function_exists('ticketDepartmentLabel')
            ? ticketDepartmentLabel((string)$templateEdit->department) : (string)$templateEdit->department;
    }
    $templatePriorities = [
        'Low' => t('tickets_priority_low'), 'Medium' => t('tickets_priority_medium'),
        'High' => t('tickets_priority_high'), 'Critical' => t('tickets_priority_critical'),
    ];
    $templateIcons = class_exists('TicketTemplate') ? TicketTemplate::ICONS : ['bi-tools'];
  ?>
  <?php if ($ticketTemplates === []): ?>
    <div class="small text-muted border rounded p-3 mb-3"><?= t('ticket_templates_empty') ?></div>
  <?php else: ?>
  <div class="table-responsive mb-3">
    <table class="table table-hover align-middle mb-0 small ticket-template-table">
      <thead><tr>
        <th><?= t('ticket_templates_title') ?></th>
        <th><?= t('ticket_templates_priority') ?></th>
        <th><?= t('ticket_templates_department') ?></th>
        <th><?= t('ticket_templates_status') ?></th>
        <?php if ($canManageTemplates): ?><th class="text-end"><?= t('ticket_templates_actions') ?></th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($ticketTemplates as $template): ?>
        <tr>
          <td><i class="bi <?= htmlspecialchars((string)$template->icon, ENT_QUOTES, 'UTF-8') ?> ms-1"></i>
            <span class="fw-bold"><?= htmlspecialchars((string)$template->name, ENT_QUOTES, 'UTF-8') ?></span>
            <div class="text-muted"><?= htmlspecialchars(renamedTicketSubject((string)$template->subject), ENT_QUOTES, 'UTF-8') ?></div></td>
          <td><?= htmlspecialchars($templatePriorities[(string)$template->priority] ?? (string)$template->priority, ENT_QUOTES, 'UTF-8') ?></td>
          <td><?= htmlspecialchars((string)$template->department === '' ? t('ticket_templates_department_general') : (function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel((string)$template->department) : (string)$template->department), ENT_QUOTES, 'UTF-8') ?></td>
          <td><span class="badge <?= !empty($template->is_enabled) ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary border' ?>">
            <?= t(!empty($template->is_enabled) ? 'ticket_templates_enabled' : 'ticket_templates_disabled') ?></span></td>
          <?php if ($canManageTemplates): ?>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= url('settings/index', ['template_edit' => (int)$template->id]) ?>#ticket-templates">
              <i class="bi bi-pencil ms-1"></i><?= t('ticket_templates_edit') ?></a>
            <form method="POST" action="<?= url('settings/ticket_template_toggle') ?>" class="d-inline m-0">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="template_id" value="<?= (int)$template->id ?>">
              <input type="hidden" name="enabled" value="<?= !empty($template->is_enabled) ? '0' : '1' ?>">
              <button type="submit" class="btn btn-sm <?= !empty($template->is_enabled) ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                <?= t(!empty($template->is_enabled) ? 'ticket_templates_disable' : 'ticket_templates_enable') ?></button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($canManageTemplates): ?>
  <form method="POST" action="<?= url('settings/ticket_template_save') ?>" class="border rounded p-3">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="template_id" value="<?= $templateEdit ? (int)$templateEdit->id : 0 ?>">
    <div class="fw-bold small mb-3"><?= t($templateEdit ? 'ticket_templates_edit' : 'ticket_templates_add') ?></div>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_name_ar') ?></label>
        <input type="text" name="name_ar" class="form-control" maxlength="120" required
               value="<?= htmlspecialchars((string)($templateEdit->name_ar ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_name_en') ?></label>
        <input type="text" name="name_en" class="form-control" maxlength="120" dir="ltr"
               value="<?= htmlspecialchars((string)($templateEdit->name_en ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_subject_ar') ?></label>
        <input type="text" name="subject_ar" class="form-control" maxlength="190" required
               value="<?= htmlspecialchars((string)($templateEdit->subject_ar ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_subject_en') ?></label>
        <input type="text" name="subject_en" class="form-control" maxlength="190" dir="ltr"
               value="<?= htmlspecialchars((string)($templateEdit->subject_en ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_description_ar') ?></label>
        <textarea name="description_ar" class="form-control" rows="3" maxlength="2000" required><?= htmlspecialchars((string)($templateEdit->description_ar ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_description_en') ?></label>
        <textarea name="description_en" class="form-control" rows="3" maxlength="2000" dir="ltr"><?= htmlspecialchars((string)($templateEdit->description_en ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></div>
      <div class="col-md-3"><label class="form-label small fw-bold"><?= t('ticket_templates_priority') ?></label>
        <select name="priority" class="form-select">
          <?php foreach ($templatePriorities as $value => $label): ?>
          <option value="<?= $value ?>" <?= (string)($templateEdit->priority ?? 'Medium') === $value ? 'selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="col-md-3"><label class="form-label small fw-bold"><?= t('ticket_templates_department') ?></label>
        <select name="department" class="form-select">
          <option value="" <?= (string)($templateEdit->department ?? '') === '' && $templateEdit ? 'selected' : '' ?>><?= t('ticket_templates_department_general') ?></option>
          <?php foreach ($templateDepartments as $value => $label): ?>
          <option value="<?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?>" <?= (string)($templateEdit->department ?? '') === (string)$value ? 'selected' : '' ?>><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="col-md-6"><label class="form-label small fw-bold d-block"><?= t('ticket_templates_icon') ?></label>
        <div class="icon-picker" role="radiogroup" aria-label="<?= t('ticket_templates_icon') ?>">
          <?php foreach ($templateIcons as $icon): $iconKey = 'ticket_template_icon_' . str_replace('-', '_', substr($icon, 3)); ?>
          <label class="icon-picker-item">
            <input type="radio" name="icon" value="<?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>" <?= (string)($templateEdit->icon ?? 'bi-tools') === $icon ? 'checked' : '' ?>>
            <i class="bi <?= htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') ?>" aria-hidden="true"></i>
            <span><?= t($iconKey) ?></span>
          </label>
          <?php endforeach; ?>
        </div></div>
      <div class="col-md-3"><label class="form-label small fw-bold"><?= t('ticket_templates_sort') ?></label>
        <input type="number" name="sort_order" class="form-control" min="-9999" max="9999"
               value="<?= (int)($templateEdit->sort_order ?? (($ticketTemplates ? max(array_map(fn($x) => (int)($x->sort_order ?? 0), $ticketTemplates)) : 0) + 10)) ?>"></div>
      <div class="col-md-6">
        <label class="d-block small mb-2"><input type="checkbox" name="is_enabled" value="1"
          <?= !$templateEdit || !empty($templateEdit->is_enabled) ? 'checked' : '' ?>> <?= t('ticket_templates_enabled') ?></label>
        <label class="d-block small"><input type="checkbox" name="show_in_qr" value="1"
          <?= !$templateEdit || !empty($templateEdit->show_in_qr) ? 'checked' : '' ?>> <?= t('ticket_templates_show_qr') ?></label>
      </div>
      <div class="col-md-6 d-flex flex-wrap gap-2 align-items-end justify-content-end">
        <?php if ($templateEdit): ?>
        <a class="btn btn-outline-secondary" href="<?= url('settings/index') ?>#ticket-templates"><?= t('ticket_templates_cancel_edit') ?></a>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-check2-circle ms-1"></i><?= t('ticket_templates_save') ?></button>
      </div>
    </div>
  </form>
  <?php endif; ?>
</div>


<!-- بطاقة قوالب وصف الحل -->
<div class="cardx p-4 mb-4" id="solution-templates">
  <div class="mb-3">
    <h6 class="fw-bold mb-1"><i class="bi bi-tools text-success ms-2"></i><?= t('solution_templates_title') ?></h6>
    <div class="text-muted small"><?= t('solution_templates_desc') ?></div>
  </div>
  <?php
    $solutionTemplates = is_array($data['solution_templates'] ?? null) ? $data['solution_templates'] : [];
    $solutionEdit = $data['solution_template_edit'] ?? null;
    $solutionDepartments = function_exists('ticketDepartmentOptions') ? ticketDepartmentOptions() : [];
  ?>
  <?php if ($solutionTemplates === []): ?>
    <div class="small text-muted border rounded p-3 mb-3"><?= t('solution_templates_empty') ?></div>
  <?php else: ?>
  <div class="table-responsive mb-3">
    <table class="table table-hover align-middle mb-0 small">
      <thead><tr>
        <th><?= t('solution_templates_title') ?></th>
        <th><?= t('ticket_templates_department') ?></th>
        <th><?= t('ticket_templates_status') ?></th>
        <?php if ($canManageTemplates): ?><th class="text-end"><?= t('ticket_templates_actions') ?></th><?php endif; ?>
      </tr></thead>
      <tbody>
      <?php foreach ($solutionTemplates as $template): ?>
        <tr>
          <td><span class="fw-bold"><?= htmlspecialchars((string)$template->name, ENT_QUOTES, 'UTF-8') ?></span>
            <div class="text-muted"><?= htmlspecialchars(mb_substr((string)$template->body, 0, 110), ENT_QUOTES, 'UTF-8') ?>…</div></td>
          <td><?= htmlspecialchars((string)$template->department === '' ? t('ticket_templates_department_general') : (function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel((string)$template->department) : (string)$template->department), ENT_QUOTES, 'UTF-8') ?></td>
          <td><span class="badge <?= !empty($template->is_enabled) ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary-subtle text-secondary border' ?>">
            <?= t(!empty($template->is_enabled) ? 'ticket_templates_enabled' : 'ticket_templates_disabled') ?></span></td>
          <?php if ($canManageTemplates): ?>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-primary" href="<?= url('settings/index', ['solution_template_edit' => (int)$template->id]) ?>#solution-templates">
              <i class="bi bi-pencil ms-1"></i><?= t('ticket_templates_edit') ?></a>
            <form method="POST" action="<?= url('settings/solution_template_toggle') ?>" class="d-inline m-0">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="template_id" value="<?= (int)$template->id ?>">
              <input type="hidden" name="enabled" value="<?= !empty($template->is_enabled) ? '0' : '1' ?>">
              <button type="submit" class="btn btn-sm <?= !empty($template->is_enabled) ? 'btn-outline-secondary' : 'btn-outline-success' ?>">
                <?= t(!empty($template->is_enabled) ? 'ticket_templates_disable' : 'ticket_templates_enable') ?></button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php if ($canManageTemplates): ?>
  <form method="POST" action="<?= url('settings/solution_template_save') ?>" class="border rounded p-3">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="template_id" value="<?= $solutionEdit ? (int)$solutionEdit->id : 0 ?>">
    <div class="fw-bold small mb-3"><?= t($solutionEdit ? 'solution_templates_edit' : 'solution_templates_add') ?></div>
    <div class="row g-3">
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_name_ar') ?></label>
        <input type="text" name="name_ar" class="form-control" maxlength="120" required
               value="<?= htmlspecialchars((string)($solutionEdit->name_ar ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('ticket_templates_name_en') ?></label>
        <input type="text" name="name_en" class="form-control" maxlength="120" dir="ltr"
               value="<?= htmlspecialchars((string)($solutionEdit->name_en ?? ''), ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('solution_templates_body_ar') ?></label>
        <textarea name="body_ar" class="form-control" rows="3" maxlength="2000" required><?= htmlspecialchars((string)($solutionEdit->body_ar ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></div>
      <div class="col-md-6"><label class="form-label small fw-bold"><?= t('solution_templates_body_en') ?></label>
        <textarea name="body_en" class="form-control" rows="3" maxlength="2000" dir="ltr"><?= htmlspecialchars((string)($solutionEdit->body_en ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea></div>
      <div class="col-md-3"><label class="form-label small fw-bold"><?= t('ticket_templates_department') ?></label>
        <select name="department" class="form-select">
          <option value="" <?= (string)($solutionEdit->department ?? '') === '' ? 'selected' : '' ?>><?= t('ticket_templates_department_general') ?></option>
          <?php foreach ($solutionDepartments as $value => $label): ?>
          <option value="<?= htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8') ?>" <?= (string)($solutionEdit->department ?? '') === (string)$value ? 'selected' : '' ?>><?= htmlspecialchars((string)$label, ENT_QUOTES, 'UTF-8') ?></option>
          <?php endforeach; ?>
        </select></div>
      <div class="col-md-3"><label class="form-label small fw-bold"><?= t('ticket_templates_sort') ?></label>
        <input type="number" name="sort_order" class="form-control" min="-9999" max="9999"
               value="<?= (int)($solutionEdit->sort_order ?? (($solutionTemplates ? max(array_map(fn($x) => (int)($x->sort_order ?? 0), $solutionTemplates)) : 0) + 10)) ?>"></div>
      <div class="col-md-3">
        <label class="d-block small mb-2"><input type="checkbox" name="is_enabled" value="1"
          <?= !$solutionEdit || !empty($solutionEdit->is_enabled) ? 'checked' : '' ?>> <?= t('ticket_templates_enabled') ?></label>
      </div>
      <div class="col-md-3 d-flex flex-wrap gap-2 align-items-end justify-content-end">
        <?php if ($solutionEdit): ?>
        <a class="btn btn-outline-secondary" href="<?= url('settings/index') ?>#solution-templates"><?= t('ticket_templates_cancel_edit') ?></a>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary px-4">
          <i class="bi bi-check2-circle ms-1"></i><?= t('ticket_templates_save') ?></button>
      </div>
    </div>
  </form>
  <?php endif; ?>
</div>

<?php if ($canViewSettings): ?>
<!-- بطاقة أقسام التذاكر -->
<div class="cardx p-4 mb-4">
  <div class="mb-3">
    <h6 class="fw-bold mb-1"><i class="bi bi-diagram-3 text-primary ms-2"></i><?= t('settings_departments_title') ?></h6>
    <div class="text-muted small"><?= t('settings_departments_desc') ?></div>
  </div>

  <?php $ticketDepts = function_exists('ticketDepartments') ? ticketDepartments() : []; ?>
  <?php if ($canEditSettings) { ?>
  <form method="POST" action="<?= url('settings/departments_save') ?>">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <div class="table-responsive mb-3">
      <table class="table align-middle mb-0 small">
        <thead>
          <tr>
            <th style="width: 18%;"><?= t('settings_departments_code') ?></th>
            <th><?= t('settings_departments_name_ar') ?></th>
            <th><?= t('settings_departments_name_en') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($ticketDepts as $di => $dept) { ?>
          <tr>
            <td>
              <input type="text" name="dept_code[]" class="form-control form-control-sm" dir="ltr" readonly
                     value="<?= htmlspecialchars((string)$dept['code'], ENT_QUOTES, 'UTF-8') ?>">
            </td>
            <td>
              <input type="text" name="dept_ar[]" class="form-control form-control-sm" maxlength="120" readonly
                     value="<?= htmlspecialchars(function_exists('renamedTicketDepartmentLabel') ? renamedTicketDepartmentLabel((string)$dept['code'], (string)$dept['ar'], 'ar') : (string)$dept['ar'], ENT_QUOTES, 'UTF-8') ?>">
            </td>
            <td>
              <input type="text" name="dept_en[]" class="form-control form-control-sm" maxlength="120" dir="ltr" readonly
                     value="<?= htmlspecialchars(function_exists('renamedTicketDepartmentLabel') ? renamedTicketDepartmentLabel((string)$dept['code'], (string)$dept['en'], 'en') : (string)$dept['en'], ENT_QUOTES, 'UTF-8') ?>">
            </td>
          </tr>
          <?php } ?>
        </tbody>
      </table>
    </div>

    <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
      <i class="bi bi-check2-circle ms-1"></i> <?= t('settings_departments_save') ?>
    </button>
  </form>
  <?php } else { ?>
  <div class="d-flex flex-wrap gap-2">
    <?php foreach ($ticketDepts as $dept) { ?>
      <span class="badge bg-secondary-subtle text-body border">
        <?= htmlspecialchars(function_exists('renamedTicketDepartmentLabel') ? renamedTicketDepartmentLabel((string)$dept['code'], (string)(currentLang() === 'en' ? $dept['en'] : $dept['ar']), currentLang()) : (string)(currentLang() === 'en' ? $dept['en'] : $dept['ar']), ENT_QUOTES, 'UTF-8') ?>
        <span class="text-muted" dir="ltr">(<?= htmlspecialchars((string)$dept['code'], ENT_QUOTES, 'UTF-8') ?>)</span>
      </span>
    <?php } ?>
  </div>
  <?php } ?>
</div>

<!-- بطاقة هوية الموقع -->
<div class="cardx p-4 mb-4">
  <div class="mb-3">
    <h6 class="fw-bold mb-1"><i class="bi bi-palette text-primary ms-2"></i><?= t('settings_identity_title') ?></h6>
    <div class="text-muted small"><?= t('settings_identity_desc') ?></div>
  </div>

  <?php $identityLogoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null; ?>
  <div class="d-flex align-items-center gap-3 mb-3">
    <?php if ($identityLogoUrl) { ?>
      <img src="<?= htmlspecialchars($identityLogoUrl, ENT_QUOTES, 'UTF-8') ?>"
           alt="<?= htmlspecialchars(t('settings_identity_logo_current'), ENT_QUOTES, 'UTF-8') ?>"
           style="max-height:64px;max-width:180px;object-fit:contain;border:1px solid var(--border,#e2e8f0);border-radius:12px;padding:6px;background:#fff;">
      <div>
        <div class="small fw-bold"><?= t('settings_identity_logo_current') ?></div>
        <?php if ($canEditSettings) { ?>
        <form method="POST" action="<?= url('settings/identity_delete_logo') ?>" class="m-0 mt-1"
              onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('settings_identity_logo_delete_confirm')), ENT_QUOTES, 'UTF-8') ?>);">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius: 10px;">
            <i class="bi bi-trash ms-1"></i> <?= t('settings_identity_logo_delete') ?>
          </button>
        </form>
        <?php } ?>
      </div>
    <?php } else { ?>
      <?php $defaultLogoUrl = function_exists('defaultSiteLogoUrl') ? defaultSiteLogoUrl() : null; ?>
      <?php if ($defaultLogoUrl) { ?>
        <img src="<?= htmlspecialchars($defaultLogoUrl, ENT_QUOTES, 'UTF-8') ?>"
             alt="<?= htmlspecialchars(t('settings_identity_logo_none'), ENT_QUOTES, 'UTF-8') ?>"
             style="width:64px;height:64px;object-fit:cover;border-radius:14px;display:block;">
      <?php } ?>
      <div class="small text-muted border rounded p-2">
        <i class="bi bi-image ms-1"></i> <?= t('settings_identity_logo_none') ?>
      </div>
    <?php } ?>
  </div>

  <?php if ($canEditSettings) { ?>
  <form method="POST" action="<?= url('settings/identity_save') ?>" enctype="multipart/form-data">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <div class="row g-3">
      <div class="col-md-6">
        <label class="form-label small fw-bold"><?= t('settings_identity_name_ar') ?></label>
        <input type="text" name="site_name_ar" class="form-control" maxlength="120"
               placeholder="رِفد"
               value="<?= htmlspecialchars((string)($s['site_name_ar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-bold"><?= t('settings_identity_name_en') ?></label>
        <input type="text" name="site_name_en" class="form-control" maxlength="120" dir="ltr"
               placeholder="Rafd"
               value="<?= htmlspecialchars((string)($s['site_name_en'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-bold"><?= t('settings_identity_org_ar') ?></label>
        <input type="text" name="org_name_ar" class="form-control" maxlength="190"
               placeholder="<?= htmlspecialchars(langStrings('ar')['reports_department'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
               value="<?= htmlspecialchars((string)($s['org_name_ar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label small fw-bold"><?= t('settings_identity_org_en') ?></label>
        <input type="text" name="org_name_en" class="form-control" maxlength="190" dir="ltr"
               placeholder="<?= htmlspecialchars(langStrings('en')['reports_department'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
               value="<?= htmlspecialchars((string)($s['org_name_en'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="col-md-8">
        <label class="form-label small fw-bold"><?= t('settings_identity_logo') ?></label>
        <input type="file" name="site_logo" class="form-control" accept="image/png,image/jpeg,image/webp">
        <div class="text-muted small mt-1"><?= t('settings_identity_logo_hint') ?></div>
      </div>
      <div class="col-md-4 d-flex align-items-end">
        <button type="submit" class="btn btn-primary w-100" style="border-radius: 12px;">
          <i class="bi bi-check2-circle ms-1"></i> <?= t('settings_identity_save') ?>
        </button>
      </div>
    </div>
  </form>
  <?php } else { ?>
  <div class="row g-3 small">
    <div class="col-md-6"><span class="fw-bold"><?= t('settings_identity_name_ar') ?>:</span>
      <?= htmlspecialchars((string)($s['site_name_ar'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
    <div class="col-md-6"><span class="fw-bold"><?= t('settings_identity_name_en') ?>:</span>
      <?= htmlspecialchars((string)($s['site_name_en'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
    <div class="col-md-6"><span class="fw-bold"><?= t('settings_identity_org_ar') ?>:</span>
      <?= htmlspecialchars((string)($s['org_name_ar'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
    <div class="col-md-6"><span class="fw-bold"><?= t('settings_identity_org_en') ?>:</span>
      <?= htmlspecialchars((string)($s['org_name_en'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
  </div>
  <?php } ?>
</div>

<?php if (!empty($data['can_mgmt_link'])) { ?>
<!-- بطاقة لوحة الإدارة بالرابط السري -->
<div class="cardx p-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
    <div>
      <h6 class="fw-bold mb-1"><i class="bi bi-speedometer2 text-primary ms-2"></i><?= t('settings_mgmt_title') ?></h6>
      <div class="text-muted small"><?= t('settings_mgmt_desc') ?></div>
    </div>
    <?php $mgmtEnabled = (($s['mgmt_link_enabled'] ?? '0') === '1'); ?>
    <?php $mgmtHasToken = trim((string)($s['mgmt_link_token_hash'] ?? '')) !== ''; ?>
    <?php if ($mgmtEnabled && $mgmtHasToken) { ?>
      <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill"><?= t('settings_mgmt_status_on') ?></span>
    <?php } elseif ($mgmtHasToken) { ?>
      <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-2 rounded-pill"><?= t('settings_mgmt_status_off') ?></span>
    <?php } else { ?>
      <span class="badge bg-secondary-subtle text-secondary border px-3 py-2 rounded-pill"><?= t('settings_mgmt_status_none') ?></span>
    <?php } ?>
  </div>

  <?php if (!empty($data['mgmt_link_once'])) { ?>
  <div class="alert alert-success">
    <div class="fw-bold small mb-2"><?= t('settings_mgmt_once_title') ?></div>
    <div class="input-group">
      <input type="text" id="mgmtLinkOnce" class="form-control" dir="ltr" readonly
             value="<?= htmlspecialchars((string)$data['mgmt_link_once'], ENT_QUOTES, 'UTF-8') ?>">
      <button type="button" class="btn btn-outline-success" id="mgmtLinkCopy"
              data-copied="<?= htmlspecialchars(t('settings_mgmt_copied'), ENT_QUOTES, 'UTF-8') ?>"
              data-copy-failed="<?= htmlspecialchars(t('settings_mgmt_copy_failed'), ENT_QUOTES, 'UTF-8') ?>">
        <i class="bi bi-clipboard ms-1"></i> <?= t('settings_mgmt_copy') ?>
      </button>
    </div>
    <div class="small mt-2"><?= t('settings_mgmt_once_note') ?></div>
  </div>
  <?php } ?>

  <div class="small text-muted border rounded p-2 mb-3">
    <i class="bi bi-eye-slash ms-1"></i> <?= t('settings_mgmt_privacy_note') ?>
  </div>

  <div class="d-flex flex-wrap gap-2">
    <form method="POST" action="<?= url('settings/mgmt_link') ?>" class="m-0"
          <?php if ($mgmtHasToken) { ?>onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('settings_mgmt_regenerate_confirm')), ENT_QUOTES, 'UTF-8') ?>);"<?php } ?>>
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="mgmt_action" value="generate">
      <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
        <i class="bi bi-link-45deg ms-1"></i> <?= t($mgmtHasToken ? 'settings_mgmt_regenerate' : 'settings_mgmt_generate') ?>
      </button>
    </form>
    <?php if ($mgmtHasToken && !$mgmtEnabled) { ?>
    <form method="POST" action="<?= url('settings/mgmt_link') ?>" class="m-0">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="mgmt_action" value="enable">
      <button type="submit" class="btn btn-outline-success px-4" style="border-radius: 12px;">
        <i class="bi bi-play-circle ms-1"></i> <?= t('settings_mgmt_enable') ?>
      </button>
    </form>
    <?php } ?>
    <?php if ($mgmtHasToken && $mgmtEnabled) { ?>
    <form method="POST" action="<?= url('settings/mgmt_link') ?>" class="m-0">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="mgmt_action" value="disable">
      <button type="submit" class="btn btn-outline-warning px-4" style="border-radius: 12px;">
        <i class="bi bi-pause-circle ms-1"></i> <?= t('settings_mgmt_disable') ?>
      </button>
    </form>
    <?php } ?>
    <?php if ($mgmtHasToken) { ?>
    <form method="POST" action="<?= url('settings/mgmt_link') ?>" class="m-0"
          onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('settings_mgmt_revoke_confirm')), ENT_QUOTES, 'UTF-8') ?>);">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="mgmt_action" value="revoke">
      <button type="submit" class="btn btn-outline-danger px-4" style="border-radius: 12px;">
        <i class="bi bi-x-octagon ms-1"></i> <?= t('settings_mgmt_revoke') ?>
      </button>
    </form>
    <?php } ?>
  </div>
</div>
<?php } ?>

<!-- بطاقة النسخ الاحتياطي لقاعدة البيانات -->
<div class="cardx p-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
      <h6 class="fw-bold mb-1"><i class="bi bi-database-down text-primary ms-2"></i><?= t('settings_backup_title') ?></h6>
      <div class="text-muted small"><?= t('settings_backup_desc') ?></div>
    </div>
    <?php if ($canBackupSettings) { ?>
      <form method="POST" action="<?= url('settings/backup_create') ?>" class="m-0">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
          <i class="bi bi-plus-circle ms-1"></i> <?= t('settings_backup_create_now') ?>
        </button>
      </form>
    <?php } ?>
  </div>

  <div class="small text-muted border rounded p-2 mb-3">
    <i class="bi bi-clock-history ms-1"></i>
    <?php if ($lastBackup) { ?>
      <?= t('settings_backup_last', [
        'date' => date('Y-m-d H:i', (int)$lastBackup['mtime']),
        'size' => $fmtSize((int)$lastBackup['size']),
      ]) ?>
    <?php } else { ?>
      <?= t('settings_backup_none') ?>
    <?php } ?>
  </div>

  <?php if ($canBackupSettings) { ?>
  <form method="POST" action="<?= url('settings/backup_save') ?>" class="row g-3 align-items-end mb-3">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <div class="col-md-5">
      <div class="form-check form-switch fs-6">
        <input class="form-check-input" type="checkbox" role="switch" id="backupAutoSwitch"
               name="backup_auto" value="1" <?= (($s['backup_auto'] ?? '1') === '1') ? 'checked' : '' ?>>
        <label class="form-check-label fw-bold small" for="backupAutoSwitch"><?= t('settings_backup_auto') ?></label>
      </div>
      <div class="text-muted small"><?= t('settings_backup_auto_desc') ?></div>
    </div>
    <div class="col-md-4">
      <label class="form-label small fw-bold"><?= t('settings_backup_keep') ?></label>
      <input type="number" name="backup_keep" class="form-control" min="1" max="30"
             value="<?= max(1, min(30, (int)($s['backup_keep'] ?? 7))) ?>">
    </div>
    <div class="col-md-3">
      <button type="submit" class="btn btn-outline-primary w-100" style="border-radius: 12px;">
        <i class="bi bi-check2-circle ms-1"></i> <?= t('settings_backup_save') ?>
      </button>
    </div>
  </form>
  <?php } ?>

  <?php if (!empty($backups)) { ?>
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead>
        <tr>
          <th><?= t('settings_backup_file') ?></th>
          <th><?= t('settings_backup_date') ?></th>
          <th><?= t('settings_backup_size') ?></th>
          <?php if ($canBackupSettings) { ?><th class="text-end"><?= t('settings_backup_actions') ?></th><?php } ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($backups as $b) { ?>
        <tr>
          <td dir="ltr" class="text-start"><?= htmlspecialchars((string)$b['name'], ENT_QUOTES, 'UTF-8') ?></td>
          <td dir="ltr" class="text-start"><?= date('Y-m-d H:i', (int)$b['mtime']) ?></td>
          <td dir="ltr" class="text-start"><?= $fmtSize((int)$b['size']) ?></td>
          <?php if ($canBackupSettings) { ?>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-success" style="border-radius: 10px;"
               href="<?= url('settings/backup_download', ['file' => (string)$b['name']]) ?>">
              <i class="bi bi-download ms-1"></i> <?= t('settings_backup_download') ?>
            </a>
            <form method="POST" action="<?= url('settings/backup_delete') ?>" class="d-inline m-0"
                  onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('settings_backup_delete_confirm')), ENT_QUOTES, 'UTF-8') ?>);">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="file" value="<?= htmlspecialchars((string)$b['name'], ENT_QUOTES, 'UTF-8') ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius: 10px;">
                <i class="bi bi-trash ms-1"></i> <?= t('settings_backup_delete') ?>
              </button>
            </form>
          </td>
          <?php } ?>
        </tr>
        <?php } ?>
      </tbody>
    </table>
  </div>
  <?php } ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const master = document.getElementById('masterSwitch');
  const box    = document.getElementById('alertsSubSettings');
  if (!master || !box) return;

  function syncState() {
    box.style.opacity = master.checked ? '1' : '0.55';
  }
  master.addEventListener('change', syncState);
  syncState();
});

document.addEventListener('DOMContentLoaded', function () {
  const input = document.getElementById('mgmtLinkOnce');
  const button = document.getElementById('mgmtLinkCopy');
  if (!input || !button) return;
  const originalHtml = button.innerHTML;
  let revertTimer = null;
  function showResult(ok) {
    button.innerHTML = ok
      ? '<i class="bi bi-check2 ms-1"></i> ' + (button.dataset.copied || '')
      : '<i class="bi bi-exclamation-triangle ms-1"></i> ' + (button.dataset.copyFailed || '');
    button.classList.toggle('btn-success', ok);
    button.classList.toggle('btn-outline-success', !ok);
    if (revertTimer) clearTimeout(revertTimer);
    revertTimer = setTimeout(function () {
      button.innerHTML = originalHtml;
      button.classList.remove('btn-success');
      button.classList.add('btn-outline-success');
    }, 2500);
  }
  button.addEventListener('click', function () {
    input.select();
    input.setSelectionRange(0, input.value.length);
    function fallbackCopy() {
      let ok = false;
      try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
      showResult(ok);
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(input.value)
        .then(function () { showResult(true); })
        .catch(fallbackCopy);
    } else {
      fallbackCopy();
    }
  });
});
</script>

<?php endif; ?>
<?php require APPROOT . '/views/layouts/footer.php'; ?>