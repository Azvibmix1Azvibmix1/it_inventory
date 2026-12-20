<?php
// خيارات موقع قطعة الغيار مجمعة مقر/مبنى.
// المتغيرات المتوقعة: $locations (من الكنترولر) و$selectedLoc.
$spareLocationGroups = [];
foreach ((array)($locations ?? []) as $spareLoc) {
  $spareGroup = trim((string)($spareLoc->picker_group ?? ''));
  if ($spareGroup === '') {
    $spareGroup = t('parts_location_group_other');
  }
  $spareLocationGroups[$spareGroup][] = $spareLoc;
}
foreach ($spareLocationGroups as $spareGroup => $spareGroupLocations):
?>
  <optgroup label="<?= h($spareGroup) ?>">
    <?php foreach ($spareGroupLocations as $spareLoc): ?>
      <?php $spareLocId = (int)($spareLoc->id ?? 0); ?>
      <option value="<?= $spareLocId ?>"
              <?= $spareLocId === (int)($selectedLoc ?? 0) ? 'selected' : '' ?>
              <?= !empty($spareLoc->picker_disabled) ? 'disabled' : '' ?>>
        <?= h((string)($spareLoc->picker_label
          ?? $spareLoc->name_ar
          ?? $spareLoc->name_en
          ?? t('parts_location_fallback', ['id' => $spareLocId])))
          . (isset($spareLoc->picker_count)
            ? ' ' . t('parts_filter_count', ['count' => (int)$spareLoc->picker_count]) : '') ?>
      </option>
    <?php endforeach; ?>
  </optgroup>
<?php endforeach; ?>
