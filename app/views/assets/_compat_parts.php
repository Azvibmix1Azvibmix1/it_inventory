<?php
// app/views/assets/_compat_parts.php
// قطع الغيار المتوافقة المؤكدة مع نوع الجهاز (يستخدمها الجهاز ونوعه).
// المتغيرات: $compatParts, $canSpareParts, $compatForType (bool), $compatHasType (bool)

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$compatParts = is_array($compatParts ?? null) ? $compatParts : [];
$canSpareParts = !empty($canSpareParts);
$compatHasType = !isset($compatHasType) || !empty($compatHasType);
if (!$canSpareParts) {
  return;
}
?>
<div class="cardx mt-3">
  <div class="card-header d-flex align-items-center gap-2">
    <i class="bi bi-tools text-primary"></i>
    <span><?= t(!empty($compatForType) ? 'parts_compat_for_type_title' : 'parts_compat_for_device_title') ?></span>
    <span class="badgex muted"><?= count($compatParts) ?></span>
  </div>
  <div class="cardx-body">
    <p class="td-muted small"><?= t('parts_compat_for_device_sub') ?></p>
    <?php if (!$compatHasType): ?>
      <div class="td-muted">
        <i class="bi bi-info-circle ms-1"></i> <?= t('parts_compat_no_type') ?>
      </div>
    <?php elseif ($compatParts === []): ?>
      <div class="td-muted">
        <i class="bi bi-link-45deg ms-1"></i> <?= t('parts_compat_none_device') ?>
      </div>
    <?php else: ?>
      <div class="compat-list">
        <?php foreach ($compatParts as $cp): ?>
          <?php
            $cpQty = (int)($cp->quantity ?? 0);
            $cpMin = (int)($cp->min_quantity ?? 0);
            if ($cpQty <= 0) {
              $cpCls = 'danger'; $cpLbl = t('parts_status_out_label');
            } elseif ($cpQty <= $cpMin) {
              $cpCls = 'warn'; $cpLbl = t('parts_status_low_label');
            } else {
              $cpCls = 'ok'; $cpLbl = t('parts_status_good');
            }
            $cpLoc = trim((string)($cp->location_name_ar ?? $cp->location_name_en ?? ''));
            $cpCat = (string)($cp->category_key ?? 'other');
          ?>
          <div class="compat-row">
            <div class="compat-main">
              <a class="fw-bold text-decoration-none"
                 href="<?= url('spareparts/show', ['id' => (int)$cp->id, 'tab' => 'links']) ?>">
                <?= h((string)($cp->name ?? '—')) ?>
              </a>
              <div class="td-muted small">
                <?php if (trim((string)($cp->part_number ?? '')) !== ''): ?>
                  <span dir="ltr"><?= h((string)$cp->part_number) ?></span> ·
                <?php endif; ?>
                <?= h(t('parts_cat_' . $cpCat)) ?>
                <?php if (!empty($cp->specs_summary)): ?>
                  · <span dir="auto"><?= h((string)$cp->specs_summary) ?></span>
                <?php endif; ?>
                <?php if ($cpLoc !== ''): ?>
                  · <?= h($cpLoc) ?>
                <?php endif; ?>
              </div>
              <?php if (trim((string)($cp->compat_note ?? '')) !== ''): ?>
                <div class="small"><i class="bi bi-sticky ms-1"></i><?= h((string)$cp->compat_note) ?></div>
              <?php endif; ?>
            </div>
            <div class="compat-side">
              <span class="badgex <?= h($cpCls) ?>">
                <?= h(t('parts_compat_in_stock', ['qty' => $cpQty])) ?> · <?= h($cpLbl) ?>
              </span>
              <a class="btn btn-sm btn-light border btn-soft compat-btn"
                 href="<?= url('spareparts/show', ['id' => (int)$cp->id, 'tab' => 'links']) ?>">
                <?= t('parts_compat_open_part') ?>
              </a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
