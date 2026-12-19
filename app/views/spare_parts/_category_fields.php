<?php
// app/views/spare_parts/_category_fields.php
// تصنيف القطعة وحقول مواصفاته: اختيار التصنيف يبدّل الحقول الظاهرة.
// يستخدم بنموذجي الإضافة والتعديل، ويعتمد على $data و h() من الصفحة.

$spareCategory = class_exists('SparePart')
  ? SparePart::normalizeCategory($data['category'] ?? '') : '';
$spareSpecs = class_exists('SparePart')
  ? SparePart::decodeSpecs($data['specs'] ?? []) : [];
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
(function () {
  var select = document.getElementById('spareCategory');
  var wrap = document.getElementById('spareSpecsWrap');
  if (!select || !wrap) { return; }
  var sections = Array.prototype.slice.call(
    wrap.querySelectorAll('[data-spare-spec-section]')
  );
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
  select.addEventListener('change', apply);
  apply();
})();
</script>
