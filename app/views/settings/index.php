<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$s           = $data['settings'] ?? [];
$alertsCount = (int)($data['alerts_count'] ?? 0);
$backups     = $data['backups'] ?? [];
$lastBackup  = $backups[0] ?? null;
$canEditSettings = !function_exists('can') || can('settings.edit');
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

<form method="POST" action="index.php?page=settings/save">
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

  <!-- بطاقات أنواع التنبيهات الثلاثة -->
  <div class="row g-3 mb-4" id="alertsSubSettings">

    <!-- 1. ضمان الأجهزة -->
    <div class="col-md-4">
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
    <div class="col-md-4">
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
    <div class="col-md-4">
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
        <label class="form-label small fw-bold"><?= t('settings_sla_hours') ?></label>
        <input type="number" name="sla_hours" class="form-control" min="1" max="720"
               value="<?= (int)($s['sla_hours'] ?? 24) ?>">
      </div>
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

        <button type="submit" formaction="index.php?page=settings/test_email" class="btn btn-outline-secondary" style="border-radius: 12px;">
          <i class="bi bi-send ms-1"></i> <?= t('settings_send_now') ?>
        </button>
      </div>
    </div>
  </div>
</form>

<!-- بطاقة النسخ الاحتياطي لقاعدة البيانات -->
<div class="cardx p-4 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
      <h6 class="fw-bold mb-1"><i class="bi bi-database-down text-primary ms-2"></i><?= t('settings_backup_title') ?></h6>
      <div class="text-muted small"><?= t('settings_backup_desc') ?></div>
    </div>
    <?php if ($canEditSettings) { ?>
      <form method="POST" action="index.php?page=settings/backup_create" class="m-0">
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

  <?php if ($canEditSettings) { ?>
  <form method="POST" action="index.php?page=settings/backup_save" class="row g-3 align-items-end mb-3">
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
          <?php if ($canEditSettings) { ?><th class="text-end"><?= t('settings_backup_actions') ?></th><?php } ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($backups as $b) { ?>
        <tr>
          <td dir="ltr" class="text-start"><?= htmlspecialchars((string)$b['name'], ENT_QUOTES, 'UTF-8') ?></td>
          <td dir="ltr" class="text-start"><?= date('Y-m-d H:i', (int)$b['mtime']) ?></td>
          <td dir="ltr" class="text-start"><?= $fmtSize((int)$b['size']) ?></td>
          <?php if ($canEditSettings) { ?>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-success" style="border-radius: 10px;"
               href="index.php?page=settings/backup_download&file=<?= urlencode((string)$b['name']) ?>">
              <i class="bi bi-download ms-1"></i> <?= t('settings_backup_download') ?>
            </a>
            <form method="POST" action="index.php?page=settings/backup_delete" class="d-inline m-0"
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
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>