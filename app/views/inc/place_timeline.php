<?php
// الخط الزمني للمكان داخل صفحته: بلاغات وجولات وطلبات استخدام
// وتجهيزات بسجل واحد. المتغيرات: $timelinePlaceType, $timelinePlaceId
$timelineEvents = [];
try {
    if (!class_exists('PlaceTimeline') && defined('APPROOT')
        && is_file(APPROOT . '/models/PlaceTimeline.php')) {
        require_once APPROOT . '/models/PlaceTimeline.php';
    }
    if (class_exists('PlaceTimeline')) {
        $timelineEvents = (new PlaceTimeline())->events(
            (string)($timelinePlaceType ?? 'classroom'),
            (int)($timelinePlaceId ?? 0), 50);
    }
} catch (Throwable $e) {
    $timelineEvents = [];
}
$timelineKindLabels = [
    'ticket' => t('place_timeline_kind_ticket'),
    'tour' => t('place_timeline_kind_tour'),
    'booking' => t('place_timeline_kind_booking'),
    'equipment' => t('place_timeline_kind_equipment'),
];
?>
<div class="cardx mt-3 no-print">
  <div class="card-header d-flex align-items-center gap-2">
    <i class="bi bi-clock-history text-primary"></i>
    <span><?= t('place_timeline_title') ?></span>
    <span class="badge bg-secondary-subtle text-secondary border"><?= count($timelineEvents) ?></span>
  </div>
  <div class="cardx-body">
    <div class="small text-muted mb-3"><?= t('place_timeline_hint') ?></div>
    <?php if ($timelineEvents === []): ?>
      <div class="text-muted py-2"><?= t('place_timeline_empty') ?></div>
    <?php else: ?>
      <ul class="list-unstyled mb-0">
        <?php foreach ($timelineEvents as $event): ?>
          <li class="d-flex gap-3 py-2 border-bottom">
            <span class="text-primary fs-5"><i class="bi <?= htmlspecialchars((string)$event['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></span>
            <div class="flex-grow-1">
              <div>
                <span class="badge bg-light text-dark border"><?= htmlspecialchars($timelineKindLabels[$event['kind']] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                <?php if (!empty($event['url'])): ?>
                  <a href="<?= htmlspecialchars((string)$event['url'], ENT_QUOTES, 'UTF-8') ?>" class="fw-bold text-decoration-none"><?= htmlspecialchars((string)$event['title'], ENT_QUOTES, 'UTF-8') ?></a>
                <?php else: ?>
                  <span class="fw-bold"><?= htmlspecialchars((string)$event['title'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
              </div>
              <?php if (trim((string)($event['detail'] ?? '')) !== ''): ?>
                <div class="small text-muted"><?= htmlspecialchars((string)$event['detail'], ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
            </div>
            <span class="small text-muted text-nowrap" dir="ltr"><?= htmlspecialchars(substr((string)$event['at'], 0, 16), ENT_QUOTES, 'UTF-8') ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</div>
