<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$lic         = $data['license'];
$assignments = $data['assignments'] ?? [];
$availAssets = $data['available_assets'] ?? [];

$used      = (int)($lic->used_seats ?? 0);
$total     = max(1, (int)($lic->total_seats ?? 1));
$remaining = max(0, $total - $used);
$rawKey    = (string)($lic->license_key ?? '');
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div class="d-flex align-items-center gap-2">
    <a href="index.php?page=licenses/index" class="btn btn-light border" style="border-radius: 12px;">
      <i class="bi bi-arrow-right"></i>
    </a>
    <div>
      <h3 class="fw-bold mb-0"><?= htmlspecialchars((string)$lic->name, ENT_QUOTES, 'UTF-8') ?></h3>
      <div class="text-muted small">الشركة: <?= htmlspecialchars((string)($lic->vendor ?: 'غير محدد'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  </div>

  <div class="d-flex gap-2">
    <a href="index.php?page=licenses/edit&id=<?= (int)$lic->id ?>" class="btn btn-outline-primary" style="border-radius: 12px;">
      <i class="bi bi-pencil ms-1"></i> تعديل
    </a>
    <form method="POST" action="index.php?page=licenses/delete" onsubmit="return confirm('متأكد تبغى تحذف هذا الترخيص بالكامل؟');">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="id" value="<?= (int)$lic->id ?>">
      <button type="submit" class="btn btn-outline-danger" style="border-radius: 12px;">
        <i class="bi bi-trash ms-1"></i> حذف
      </button>
    </form>
  </div>
</div>

<?php if (function_exists('flash')) { flash('license_msg'); } ?>

<!-- تفاصيل الترخيص والمفتاح -->
<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="cardx p-4 h-100">
      <h6 class="fw-bold mb-3"><i class="bi bi-info-circle text-primary ms-1"></i> بيانات الترخيص</h6>

      <div class="mb-3">
        <div class="small text-muted fw-bold mb-1">مفتاح الترخيص (License Key)</div>
        <?php if ($rawKey === '') { ?>
          <span class="text-muted small">لا يوجد مفتاح مسجل (ترخيص سحابي / حساب)</span>
        <?php } else { ?>
          <div class="input-group" style="max-width: 440px;" dir="ltr">
            <input type="password" id="licKeyField" class="form-control fw-bold" value="<?= htmlspecialchars($rawKey, ENT_QUOTES, 'UTF-8') ?>" readonly>
            <button type="button" class="btn btn-outline-secondary" id="toggleKeyBtn" title="إظهار / إخفاء">
              <i class="bi bi-eye"></i>
            </button>
            <button type="button" class="btn btn-outline-primary" id="copyKeyBtn" title="نسخ المفتاح">
              <i class="bi bi-clipboard"></i>
            </button>
          </div>
        <?php } ?>
      </div>

      <div class="row g-2 small">
        <div class="col-6">
          <span class="text-muted">تاريخ الشراء:</span>
          <strong dir="ltr"><?= htmlspecialchars((string)($lic->purchase_date ?: '-')) ?></strong>
        </div>
        <div class="col-6">
          <span class="text-muted">تاريخ الانتهاء:</span>
          <strong dir="ltr"><?= htmlspecialchars((string)($lic->expiry_date ?: 'دائم')) ?></strong>
        </div>
        <?php if (!empty($lic->notes)) { ?>
          <div class="col-12 mt-2 pt-2 border-top text-muted">
            <strong>ملاحظات:</strong> <?= htmlspecialchars((string)$lic->notes, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php } ?>
      </div>
    </div>
  </div>

  <!-- ربط الترخيص بجهاز -->
  <div class="col-lg-5">
    <div class="cardx p-4 h-100">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0"><i class="bi bi-pc-display text-success ms-1"></i> تفعيل مقعد على جهاز</h6>
        <span class="badge bg-primary rounded-pill">متبقي <?= $remaining ?> من <?= $total ?></span>
      </div>

      <?php if ($remaining <= 0) { ?>
        <div class="alert alert-warning small mb-0">
          <i class="bi bi-exclamation-triangle ms-1"></i> اكتملت جميع المقاعد المتاحة لهذا الترخيص. قم بفك مقعد من الجدول أدناه لتفعيله على جهاز جديد.
        </div>
      <?php } else { ?>
        <form method="POST" action="index.php?page=licenses/assign">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="license_id" value="<?= (int)$lic->id ?>">

          <label class="form-label small fw-bold">اختر الجهاز المستهدف</label>
          <select name="asset_id" class="form-select mb-3" required>
            <option value="">-- اختر جهاز من القائمة --</option>
            <?php foreach ($availAssets as $a) { ?>
              <?php
                $aName = trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: ($a->type ?? 'جهاز');
                $aTag  = !empty($a->asset_tag) ? "[{$a->asset_tag}] " : '';
                $aLoc  = !empty($a->location_name) ? " — {$a->location_name}" : '';
              ?>
              <option value="<?= (int)$a->id ?>">
                <?= htmlspecialchars($aTag . $aName . $aLoc, ENT_QUOTES, 'UTF-8') ?>
              </option>
            <?php } ?>
          </select>

          <button type="submit" class="btn btn-success w-100" style="border-radius: 12px;">
            <i class="bi bi-plus-circle ms-1"></i> ربط وتفعيل المقعد
          </button>
        </form>
      <?php } ?>
    </div>
  </div>
</div>

<!-- جدول الأجهزة المفعّل عليها الترخيص -->
<div class="cardx">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-bold"><i class="bi bi-hdd-stack text-primary ms-1"></i> الأجهزة المربوطة بهذا الترخيص</span>
    <span class="text-muted small">العدد: <?= count($assignments) ?></span>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th>Tag</th>
          <th>الجهاز</th>
          <th>Serial</th>
          <th>الموقع</th>
          <th>تاريخ التفعيل</th>
          <th class="text-center">إجراء</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($assignments)) { ?>
          <tr>
            <td colspan="6" class="text-center py-4 text-muted">لم يتم تفعيل هذا الترخيص على أي جهاز بعد.</td>
          </tr>
        <?php } else { ?>
          <?php foreach ($assignments as $as) { ?>
            <?php $gName = trim(($as->brand ?? '') . ' ' . ($as->model ?? '')) ?: ($as->type ?? 'جهاز'); ?>
            <tr>
              <td class="fw-bold" dir="ltr">
                <a href="index.php?page=assets/show&id=<?= (int)$as->asset_id ?>" class="text-decoration-none">
                  <?= htmlspecialchars((string)($as->asset_tag ?: ('#' . $as->asset_id)), ENT_QUOTES, 'UTF-8') ?>
                </a>
              </td>
              <td><?= htmlspecialchars($gName, ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-muted" dir="ltr"><?= htmlspecialchars((string)($as->serial_no ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)($as->location_name ?: 'غير محدد'), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-muted small" dir="ltr"><?= htmlspecialchars((string)($as->assigned_at ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-center">
                <form method="POST" action="index.php?page=licenses/unassign" class="d-inline"
                      onsubmit="return confirm('فك ارتباط الترخيص من هذا الجهاز واستعادة المقعد؟');">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <input type="hidden" name="assignment_id" value="<?= (int)$as->assignment_id ?>">
                  <input type="hidden" name="license_id" value="<?= (int)$lic->id ?>">
                  <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius: 10px;">
                    <i class="bi bi-x-circle ms-1"></i> سحب المقعد
                  </button>
                </form>
              </td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const keyField  = document.getElementById('licKeyField');
  const toggleBtn = document.getElementById('toggleKeyBtn');
  const copyBtn   = document.getElementById('copyKeyBtn');

  if (keyField && toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      const isPass = keyField.type === 'password';
      keyField.type = isPass ? 'text' : 'password';
      toggleBtn.innerHTML = isPass ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-eye"></i>';
    });
  }

  if (keyField && copyBtn) {
    copyBtn.addEventListener('click', async function () {
      try {
        await navigator.clipboard.writeText(keyField.value);
        copyBtn.innerHTML = '<i class="bi bi-check2 text-success"></i>';
        setTimeout(() => { copyBtn.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
      } catch (e) {}
    });
  }
});
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>