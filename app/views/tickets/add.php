<?php
// app/views/tickets/add.php

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$urlRoot   = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
$canAssign = (function_exists('isSuperAdmin') && isSuperAdmin()) || (function_exists('isManager') && isManager());

$selectedReqFor   = (int)($data['requested_for_user_id'] ?? 0);
$selectedAssigned = (int)($data['assigned_to'] ?? 0);
$selectedTeam     = (string)($data['team'] ?? 'IT');
$selectedPriority = (string)($data['priority'] ?? 'Medium');
$selectedAsset    = (int)($data['asset_id'] ?? 0);

$teamOptions = [
  'IT'          => 'الدعم الميداني (IT)',
  'network'     => 'الشبكات',
  'security'    => 'الأمن السيبراني',
  'electricity' => 'الكهرباء',
];

$priorityOptions = [
  'Low'      => 'منخفضة',
  'Medium'   => 'متوسطة',
  'High'     => 'عالية',
  'Critical' => 'حرجة',
];
?>

<div class="page-shell">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-ticket-perforated text-primary ms-2"></i> فتح تذكرة دعم فني جديدة
      </h1>
      <div class="page-sub">أدخل تفاصيل المشكلة بدقة ليتم توجيه الطلب للقسم المختص ومعالجته بسرعة.</div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h($urlRoot . '/index.php?page=tickets/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> عودة لقائمة التذاكر
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="card-header d-flex align-items-center gap-2">
      <i class="bi bi-plus-circle text-primary"></i>
      <span>بيانات التذكرة</span>
    </div>

    <div class="cardx-body">
      <form action="<?= h($urlRoot . '/index.php?page=tickets/add') ?>" method="post" autocomplete="off">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3">

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold">تاريخ الطلب</label>
            <input type="text" class="form-control input-soft ltr-input"
                   value="<?= date('Y-m-d H:i') ?>" readonly>
          </div>

          <div class="col-12 col-md-8">
            <label class="form-label fw-bold">معلومات الاتصال <span class="text-danger">*</span></label>
            <input type="text"
                   name="contact_info"
                   class="form-control input-soft <?= !empty($data['contact_err']) ? 'is-invalid' : '' ?>"
                   placeholder="رقم الجوال أو التحويلة"
                   value="<?= h($data['contact_info'] ?? '') ?>"
                   required>
            <?php if (!empty($data['contact_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['contact_err']) ?></div>
            <?php else: ?>
              <div class="help">لسرعة التواصل معك في حال عدم تواجدك بالمكتب.</div>
            <?php endif; ?>
          </div>

          <?php if ($canAssign && !empty($data['users'])): ?>
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold">فتح التذكرة لـ (اختياري)</label>
              <select name="requested_for_user_id" class="form-select select-soft">
                <option value="">— لنفسي (افتراضي) —</option>
                <?php foreach ($data['users'] as $u): ?>
                  <?php
                    $uid   = (int)($u->id ?? 0);
                    $uname = (string)($u->name ?? ($u->username ?? $u->email ?? ''));
                  ?>
                  <option value="<?= $uid ?>" <?= $selectedReqFor === $uid ? 'selected' : '' ?>>
                    <?= h($uname) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="help">يمكن للمدير فتح تذكرة نيابةً عن أحد موظفي فريقه.</div>
            </div>

            <div class="col-12 col-md-6">
              <label class="form-label fw-bold">تعيين التذكرة لموظف (اختياري)</label>
              <select name="assigned_to" class="form-select select-soft">
                <option value="">— بدون تعيين الآن —</option>
                <?php foreach ($data['users'] as $u): ?>
                  <?php
                    $uid   = (int)($u->id ?? 0);
                    $uname = (string)($u->name ?? ($u->username ?? $u->email ?? ''));
                  ?>
                  <option value="<?= $uid ?>" <?= $selectedAssigned === $uid ? 'selected' : '' ?>>
                    <?= h($uname) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="help">لتحديد الفني أو المسؤول عن المعالجة مباشرة.</div>
            </div>
          <?php endif; ?>

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold">القسم / التصنيف</label>
            <select name="team" class="form-select select-soft">
              <?php foreach ($teamOptions as $val => $lbl): ?>
                <option value="<?= h($val) ?>" <?= $selectedTeam === $val ? 'selected' : '' ?>>
                  <?= h($lbl) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="help">اختر الأقرب للمشكلة (يمكن التصعيد لاحقاً).</div>
          </div>

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold">الأولوية / الأهمية</label>
            <select name="priority" class="form-select select-soft">
              <?php foreach ($priorityOptions as $val => $lbl): ?>
                <option value="<?= h($val) ?>" <?= $selectedPriority === $val ? 'selected' : '' ?>>
                  <?= h($lbl) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold">الجهاز المرتبط (اختياري)</label>
            <select name="asset_id" class="form-select select-soft">
              <option value="">— لا يوجد / مشكلة عامة —</option>
              <?php if (!empty($data['assets'])): ?>
                <?php foreach ($data['assets'] as $asset): ?>
                  <?php
                    $aid   = (int)($asset->id ?? 0);
                    $label = trim(($asset->asset_tag ?? '') . ' - ' . ($asset->brand ?? '') . ' ' . ($asset->model ?? ''));
                  ?>
                  <option value="<?= $aid ?>" <?= $selectedAsset === $aid ? 'selected' : '' ?>>
                    <?= h($label) ?>
                  </option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold">عنوان المشكلة <span class="text-danger">*</span></label>
            <input type="text"
                   name="subject"
                   class="form-control input-soft <?= !empty($data['subject_err']) ? 'is-invalid' : '' ?>"
                   placeholder="مثال: تعطل طابعة مكتب 204 أو انقطاع الشبكة في معمل 1"
                   value="<?= h($data['subject'] ?? '') ?>"
                   required>
            <?php if (!empty($data['subject_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['subject_err']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold">وصف المشكلة <span class="text-danger">*</span></label>
            <textarea name="description"
                      class="form-control input-soft <?= !empty($data['description_err']) ? 'is-invalid' : '' ?>"
                      rows="5"
                      placeholder="اشرح تفاصيل المشكلة ومتى بدأت وأي رسالة خطأ ظهرت..."
                      required><?= h($data['description'] ?? '') ?></textarea>
            <?php if (!empty($data['description_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['description_err']) ?></div>
            <?php endif; ?>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-send ms-1"></i> إرسال التذكرة
          </button>
          <a href="<?= h($urlRoot . '/index.php?page=tickets/index') ?>" class="btn btn-light border btn-soft">
            إلغاء
          </a>
        </div>

      </form>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>