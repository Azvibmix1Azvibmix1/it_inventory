<?php
// app/views/locations/merge.php — معاينة دمج موقعين قبل التأكيد
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/header.php';
} else {
  require_once __DIR__ . '/../layouts/header.php';
}
if (!function_exists('h')) {
  function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
$preview = $data['preview'] ?? [];
$source = $preview['source'] ?? null;
$target = $preview['target'] ?? null;
$counts = $preview['counts'] ?? [];
$sourceName = trim((string)($source->name_ar ?? ''));
$targetName = trim((string)($target->name_ar ?? ''));
$countKeys = [
  'direct_children', 'subtree_locations', 'deduped_locations', 'moved_locations',
  'assets', 'labs', 'classrooms', 'tickets', 'spare_parts', 'bookings',
  'tours', 'reports', 'scope_users', 'scope_roles', 'other_refs',
  'duplicate_labs', 'duplicate_classrooms', 'booking_conflicts', 'import_mappings',
];
?>
<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-intersect text-primary ms-2"></i> <?= t('locations_merge_preview_title') ?></h1>
      <div class="page-sub"><?= t('locations_merge_preview_desc', [
        'source' => h($sourceName),
        'target' => h($targetName),
      ]) ?></div>
    </div>
  </div>

  <div class="cardx mb-3">
    <div class="cardx-body">
      <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <span class="badgex warn"><?= h($sourceName) ?> · <span dir="ltr">ID: <?= (int)($source->id ?? 0) ?></span></span>
        <i class="bi bi-arrow-left" aria-hidden="true"></i>
        <span class="badgex ok"><?= h($targetName) ?> · <span dir="ltr">ID: <?= (int)($target->id ?? 0) ?></span></span>
      </div>
      <div class="row g-2">
        <?php foreach ($countKeys as $key): ?>
          <div class="col-6 col-md-4 col-lg-3">
            <div class="border rounded-3 p-2 h-100">
              <div class="td-muted small"><?= t('locations_merge_count_' . $key) ?></div>
              <div class="fw-bold fs-5" dir="ltr"><?= (int)($counts[$key] ?? 0) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <?php if (!empty($preview['deduped'])): ?>
        <h2 class="h6 fw-bold mt-4"><?= t('locations_merge_deduped_title') ?></h2>
        <ul class="small mb-0">
          <?php foreach ($preview['deduped'] as $pair): ?>
            <li><?= t('locations_merge_deduped_line', [
              'source' => h(trim((string)($pair['source']->name_ar ?? ''))),
              'target' => h(trim((string)($pair['target']->name_ar ?? ''))),
            ]) ?></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <?php if ((int)($counts['duplicate_labs'] ?? 0) > 0 || (int)($counts['duplicate_classrooms'] ?? 0) > 0): ?>
        <div class="alert alert-warning small mt-3 mb-0" role="alert">
          <i class="bi bi-exclamation-triangle"></i>
          <?= t('locations_merge_warning_entities', [
            'labs' => (int)($counts['duplicate_labs'] ?? 0),
            'classrooms' => (int)($counts['duplicate_classrooms'] ?? 0),
          ]) ?>
        </div>
      <?php endif; ?>
      <?php $widening = $preview['scope_widening'] ?? []; ?>
      <?php if ((int)($widening['users'] ?? 0) > 0 || (int)($widening['roles'] ?? 0) > 0): ?>
        <div class="alert alert-danger small mt-3 mb-0" role="alert">
          <i class="bi bi-shield-exclamation"></i>
          <?= t('locations_merge_warning_scope', [
            'users' => (int)($widening['users'] ?? 0),
            'roles' => (int)($widening['roles'] ?? 0),
            'target' => h($targetName),
          ]) ?>
        </div>
      <?php endif; ?>
      <?php if ((int)($counts['booking_conflicts'] ?? 0) > 0): ?>
        <div class="alert alert-warning small mt-3 mb-0" role="alert">
          <i class="bi bi-calendar-x"></i>
          <?= t('locations_merge_warning_bookings', ['count' => (int)$counts['booking_conflicts']]) ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <div class="d-flex flex-wrap gap-2 no-print">
    <form method="post" action="<?= h(url('locations/merge_confirm')) ?>"
          onsubmit="return confirm(<?= json_encode(t('locations_merge_preview_desc', ['source' => $sourceName, 'target' => $targetName]), JSON_UNESCAPED_UNICODE) ?>);">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="source_id" value="<?= (int)($data['source_id'] ?? 0) ?>">
      <input type="hidden" name="target_id" value="<?= (int)($data['target_id'] ?? 0) ?>">
      <input type="hidden" name="fingerprint" value="<?= h($preview['fingerprint'] ?? '') ?>">
      <?php if ((int)($widening['users'] ?? 0) > 0 || (int)($widening['roles'] ?? 0) > 0): ?>
        <label class="form-check-label small d-flex align-items-center gap-2">
          <input type="checkbox" class="form-check-input" name="scope_widening_ack" value="1" required>
          <?= t('locations_merge_scope_ack') ?>
        </label>
      <?php endif; ?>
      <button type="submit" class="btn btn-warning">
        <i class="bi bi-intersect"></i> <?= t('locations_merge_confirm_btn') ?>
      </button>
    </form>
    <a href="<?= h(url('locations/index')) ?>#mergeLocations" class="btn btn-light border">
      <?= t('locations_merge_cancel') ?>
    </a>
  </div>
</div>
<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}
