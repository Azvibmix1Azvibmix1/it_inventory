<?php
// app/views/spare_parts/_category_fields.php
// تصنيف القطعة وحقول مواصفاته: اختيار التصنيف يبدّل الحقول الظاهرة.
// يستخدم بنموذجي الإضافة والتعديل، ويعتمد على $data و h() من الصفحة.

$spareCategory = class_exists('SparePart')
  ? SparePart::normalizeCategory($data['category'] ?? '') : '';
$spareSpecs = class_exists('SparePart')
  ? SparePart::decodeSpecs($data['specs'] ?? []) : [];
// بعد خطأ تحقق وإعادة عرض: مواصفات التصنيف السابق المحفوظة
// ترجع لحقولها، وحقل التصنيف الحالي الممسوح عمداً يبقى فاضي.
if (class_exists('SparePart') && !empty($data['preserved_specs'])) {
  $spareSpecs = array_merge(
    SparePart::knownSpecs($data['preserved_specs']), $spareSpecs
  );
  foreach ((array)($data['specs'] ?? []) as $field => $value) {
    if (is_scalar($value) && trim((string)$value) === '') {
      unset($spareSpecs[$field]);
    }
  }
}
$spareCategories = class_exists('SparePart') ? SparePart::CATEGORIES : ['other'];
$spareSpecFields = class_exists('SparePart') ? SparePart::SPEC_FIELDS : [];
?>

<div class="col-12 col-md-6">
  <label class="form-label fw-bold" for="spareCategory"><?= t('parts_category') ?></label>
  <select name="category" id="spareCategory" class="form-select select-soft">
    <option value=""><?= t('parts_category_choose') ?></option>
    <?php foreach ($spareCategories as $cat): ?>
      <option value="<?= h($cat) ?>" <?= $spareCategory === $cat ? 'selected' : '' ?>>
        <?= h(t('parts_cat_' . $cat)) ?>
      </option>
    <?php endforeach; ?>
  </select>
  <div class="help">
    <?= !empty($data['category_guessed']) ? t('parts_category_guessed_hint') : t('parts_category_hint') ?>
  </div>
</div>

<input type="hidden" name="specs_preserved" id="spareSpecsPreserved" value="">

<div class="col-12" id="spareSpecsWrap" <?= $spareCategory === '' ? 'hidden' : '' ?>>
  <div class="spare-spec-fields">
    <div class="fw-bold mb-1">
      <i class="bi bi-sliders text-primary ms-1"></i> <?= t('parts_specs_title') ?>
    </div>
    <div class="help mb-3"><?= t('parts_specs_hint') ?></div>

    <?php foreach ($spareSpecFields as $cat => $fields): ?>
      <div class="row g-3" data-spare-spec-section="<?= h($cat) ?>"
           <?= $spareCategory === $cat ? '' : 'hidden' ?>>
        <?php foreach ($fields as $field => $meta): ?>
          <?php $listId = 'spareSpecList_' . $cat . '_' . $field; ?>
          <div class="col-12 col-md-4">
            <label class="form-label fw-bold" for="spareSpec_<?= h($cat . '_' . $field) ?>">
              <?= h(t($meta['label'])) ?>
            </label>
            <input type="text" name="specs[<?= h($field) ?>]"
                   id="spareSpec_<?= h($cat . '_' . $field) ?>"
                   class="form-control input-soft <?= $field === 'detail' || $field === 'accessory_type' ? '' : 'ltr-input' ?>"
                   value="<?= h($spareSpecs[$field] ?? '') ?>"
                   placeholder="<?= h($meta['placeholder'] ?? '') ?>"
                   maxlength="100" autocomplete="off"
                   <?= !empty($meta['options']) ? 'list="' . h($listId) . '"' : '' ?>
                   <?= $spareCategory === $cat ? '' : 'disabled' ?>>
            <?php if (!empty($meta['options'])): ?>
              <datalist id="<?= h($listId) ?>">
                <?php foreach ($meta['options'] as $option): ?>
                  <option value="<?= h($option) ?>"></option>
                <?php endforeach; ?>
              </datalist>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<script>
// تبديل حقول مواصفات قطعة الغيار حسب التصنيف المختار:
// القسم الظاهر بس هو المفعّل، والباقي معطّل فما ينرسل مع النموذج.
// مواصفات التصنيف السابق ما تنمسح: تنجمع بحقل مخفي وتندمج
// بالخادم تحت حقول التصنيف الجديد، مع تنبيه تأكيد قبل التبديل.
(function () {
  var select = document.getElementById('spareCategory');
  var wrap = document.getElementById('spareSpecsWrap');
  var preservedInput = document.getElementById('spareSpecsPreserved');
  if (!select || !wrap) { return; }
  var sections = Array.prototype.slice.call(
    wrap.querySelectorAll('[data-spare-spec-section]')
  );
  var previousCategory = select.value || '';

  function apply() {
    var category = select.value || '';
    wrap.hidden = category === '';
    sections.forEach(function (section) {
      var active = section.getAttribute('data-spare-spec-section') === category;
      section.hidden = !active;
      Array.prototype.forEach.call(
        section.querySelectorAll('input'),
        function (input) { input.disabled = !active; }
      );
    });
  }

  function hasSpecs() {
    return Array.prototype.some.call(
      wrap.querySelectorAll('input'),
      function (input) { return input.value.trim() !== ''; }
    );
  }

  // مواصفات الأقسام غير الظاهرة (تصنيف سابق) تنحفظ بالحقل المخفي.
  // الحقل المشترك بين تصنيفين (مثل السعة) قيمته الظاهرة تنرسل
  // عادي وتفوز بالخادم على المحفوظة.
  function syncPreserved() {
    if (!preservedInput) { return; }
    var category = select.value || '';
    var preserved = {};
    sections.forEach(function (section) {
      if (section.getAttribute('data-spare-spec-section') === category) { return; }
      Array.prototype.forEach.call(
        section.querySelectorAll('input'),
        function (input) {
          var match = /^specs\[([a-z][a-z0-9_]*)\]$/.exec(input.name || '');
          var value = input.value.trim();
          if (match && value !== '' && !(match[1] in preserved)) {
            preserved[match[1]] = value;
          }
        }
      );
    });
    preservedInput.value = JSON.stringify(preserved);
  }

  select.addEventListener('change', function () {
    var category = select.value || '';
    if (category !== previousCategory && previousCategory !== '' && hasSpecs()) {
      var ok = window.confirm(
        <?= json_encode(t('parts_category_change_specs_confirm'), JSON_UNESCAPED_UNICODE) ?>
      );
      if (!ok) {
        select.value = previousCategory;
        apply();
        syncPreserved();
        return;
      }
    }
    previousCategory = category;
    apply();
    syncPreserved();
  });
  var form = select.closest ? select.closest('form') : null;
  if (form) {
    form.addEventListener('submit', syncPreserved);
  }
  apply();
  syncPreserved();
})();
</script>
