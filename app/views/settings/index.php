<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$s           = $data['settings'] ?? [];
$alertsCount = (int)($data['alerts_count'] ?? 0);
$isEnabled   = (($s['notifications_enabled'] ?? '1') === '1');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-gear-wide-connected text-primary ms-2"></i>إعدادات النظام والتنبيهات
    </h3>
    <p class="text-muted small mb-0">التحكم في تشغيل وإطفاء مركز الإشعارات، وضبط تنبيهات الضمان والمخزون ووقت SLA.</p>
  </div>

  <div>
    <?php if ($isEnabled) { ?>
      <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill">
        <i class="bi bi-bell-fill ms-1"></i> مركز الإشعارات مفعّل (<?= $alertsCount ?> تنبيه نشط)
      </span>
    <?php } else { ?>
      <span class="badge bg-secondary-subtle text-secondary border px-3 py-2 rounded-pill">
        <i class="bi bi-bell-slash ms-1"></i> مركز الإشعارات مطفأ حالياً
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
        <h5 class="fw-bold mb-1">تفعيل مركز الإشعارات والتنبيهات</h5>
        <div class="text-muted small">عند إطفاء هذا الخيار ستتوقف جميع التنبيهات الداخلية وأيقونة الجرس في الشريط العلوي.</div>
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
            <h6 class="fw-bold mb-0">انتهاء ضمان الأجهزة</h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_warranty" value="1"
                   <?= (($s['notify_warranty'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted">ينبّهك بالأجهزة اللي انتهى ضمانها أو قرب ينتهي.</p>
        <label class="form-label small fw-bold">التنبيه قبل الانتهاء بـ (يوم):</label>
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
            <h6 class="fw-bold mb-0">نقص مخزون قطع الغيار</h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_low_stock" value="1"
                   <?= (($s['notify_low_stock'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted">ينبّهك تلقائياً أول ما تنزل كمية أي قطعة غيار عن الحد الأدنى المحدد لها (min_quantity) أو تنفد.</p>
        <div class="small text-muted border rounded p-2 mt-auto">
          <i class="bi bi-info-circle ms-1"></i> يعتمد على الحد الأدنى المسجل لكل قطعة.
        </div>
      </div>
    </div>

    <!-- 3. تجاوز وقت SLA للتذاكر -->
    <div class="col-md-4">
      <div class="cardx p-4 h-100">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-alarm fs-4 text-primary"></i>
            <h6 class="fw-bold mb-0">تجاوز وقت SLA للتذاكر</h6>
          </div>
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" name="notify_sla" value="1"
                   <?= (($s['notify_sla'] ?? '1') === '1') ? 'checked' : '' ?>>
          </div>
        </div>
        <p class="small text-muted">ينبّهك عند اقتراب أو تجاوز التذاكر المفتوحة للمدة الزمنية المحددة.</p>
        <label class="form-label small fw-bold">مدة SLA المسموحة (بالساعات):</label>
        <input type="number" name="sla_hours" class="form-control" min="1" max="720"
               value="<?= (int)($s['sla_hours'] ?? 24) ?>">
      </div>
    </div>

  </div>

  <!-- بطاقة الإرسال عبر البريد الإلكتروني -->
  <div class="cardx p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <h6 class="fw-bold mb-1"><i class="bi bi-envelope-at text-primary ms-2"></i>إرسال ملخص التنبيهات بالبريد الإلكتروني</h6>
        <div class="text-muted small">إرسال جدول بالتنبيهات النشطة يومياً لبريد الإدارة باستخدام إعدادات البريد في النظام.</div>
      </div>
      <div class="form-check form-switch fs-5">
        <input class="form-check-input" type="checkbox" role="switch" name="notify_email_enabled" value="1"
               <?= (($s['notify_email_enabled'] ?? '0') === '1') ? 'checked' : '' ?>>
      </div>
    </div>

    <div class="row g-3 align-items-end">
      <div class="col-md-6">
        <label class="form-label small fw-bold">البريد الإلكتروني المستلم للتنبيهات</label>
        <input type="email" name="notify_email_to" class="form-control" dir="ltr"
               placeholder="admin@uj.edu.sa"
               value="<?= htmlspecialchars((string)($s['notify_email_to'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      </div>
      <div class="col-md-6 d-flex flex-wrap gap-2">
        <button type="submit" class="btn btn-primary px-4" style="border-radius: 12px;">
          <i class="bi bi-check2-circle ms-1"></i> حفظ الإعدادات
        </button>

        <button type="submit" formaction="index.php?page=settings/test_email" class="btn btn-outline-secondary" style="border-radius: 12px;">
          <i class="bi bi-send ms-1"></i> إرسال ملخص التنبيهات الآن للإيميل
        </button>
      </div>
    </div>
  </div>
</form>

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