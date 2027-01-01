<?php require_once APPROOT . '/views/layouts/header.php'; ?>
<?php
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$byCampus = $data['by_campus'] ?? [];
$totals = $data['totals'] ?? [];
$visibleTypes = $data['visible_types'] ?? [];
$filterParams = array_filter([
    'campus' => $data['campus'] ?? '',
    'type' => ($data['type'] ?? 'all') !== 'all' ? $data['type'] : '',
    'status' => ($data['status'] ?? 'all') !== 'all' ? $data['status'] : '',
], fn($v) => $v !== '');
?>
<div class="page-wrap building-readiness-page">
  <?php if (function_exists('flash')) { flash('access_denied'); } ?>
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-buildings text-primary ms-2"></i><?= t('building_readiness_title') ?></h1>
      <div class="page-sub"><?= t('building_readiness_subtitle') ?></div>
    </div>
    <?php if (!empty($data['can_export'])): ?>
    <div class="page-actions no-print d-flex flex-wrap gap-2">
      <a class="btn btn-outline-primary" href="<?= url('building-readiness/print', $filterParams) ?>">
        <i class="bi bi-printer ms-1"></i><?= t('building_readiness_print') ?>
      </a>
      <a class="btn btn-primary" href="<?= url('building-readiness/export', $filterParams) ?>">
        <i class="bi bi-file-earmark-excel ms-1"></i><?= t('building_readiness_export') ?>
      </a>
    </div>
    <?php endif; ?>
  </div>

  <div class="building-readiness-legend" aria-label="<?= $h(t('building_readiness_legend')) ?>">
    <span><i class="building-readiness-dot is-ready"></i><?= t('building_readiness_status_ready') ?> · 90%+</span>
    <span><i class="building-readiness-dot is-attention"></i><?= t('building_readiness_status_attention') ?> · 60–89%</span>
    <span><i class="building-readiness-dot is-critical"></i><?= t('building_readiness_status_critical') ?> · &lt;60%</span>
  </div>

  <form method="get" action="<?= url('building-readiness/index') ?>" class="card building-readiness-filters no-print">
    <div class="card-body row g-3 align-items-end">
      <div class="col-md-4">
        <label class="form-label" for="readinessCampus"><?= t('building_readiness_campus') ?></label>
        <select class="form-select" id="readinessCampus" name="campus">
          <option value=""><?= t('building_readiness_all_campuses') ?></option>
          <?php foreach (($data['campuses'] ?? []) as $campus): ?>
          <option value="<?= $h($campus) ?>" <?= ($data['campus'] ?? '') === $campus ? 'selected' : '' ?>><?= $h($campus) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if (count($visibleTypes) > 1): ?>
      <div class="col-md-3">
        <label class="form-label" for="readinessType"><?= t('building_readiness_type') ?></label>
        <select class="form-select" id="readinessType" name="type">
          <option value="all" <?= ($data['type'] ?? 'all') === 'all' ? 'selected' : '' ?>><?= t('building_readiness_all_types') ?></option>
          <?php if (in_array('lab', $visibleTypes, true)): ?>
          <option value="lab" <?= ($data['type'] ?? '') === 'lab' ? 'selected' : '' ?>><?= t('building_readiness_type_lab') ?></option>
          <?php endif; ?>
          <?php if (in_array('classroom', $visibleTypes, true)): ?>
          <option value="classroom" <?= ($data['type'] ?? '') === 'classroom' ? 'selected' : '' ?>><?= t('building_readiness_type_classroom') ?></option>
          <?php endif; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="col-md-3">
        <label class="form-label" for="readinessStatus"><?= t('building_readiness_state') ?></label>
        <select class="form-select" id="readinessStatus" name="status">
          <option value="all" <?= ($data['status'] ?? 'all') === 'all' ? 'selected' : '' ?>><?= t('building_readiness_all_states') ?></option>
          <?php foreach (['ready', 'attention', 'critical'] as $status): ?>
          <option value="<?= $status ?>" <?= ($data['status'] ?? '') === $status ? 'selected' : '' ?>><?= t('building_readiness_status_' . $status) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2 d-grid">
        <button class="btn btn-primary" type="submit"><i class="bi bi-funnel ms-1"></i><?= t('building_readiness_apply') ?></button>
      </div>
    </div>
  </form>

  <div class="row g-3 my-1 building-readiness-summary">
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= t('building_readiness_overall') ?></div>
      <div class="h2 fw-bold mb-0" dir="ltr"><?= (int)($totals['readiness'] ?? 0) ?>%</div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= t('building_readiness_buildings') ?></div>
      <div class="h2 fw-bold mb-0" dir="ltr"><?= (int)($totals['buildings'] ?? 0) ?></div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= t('building_readiness_places') ?></div>
      <div class="h2 fw-bold mb-0" dir="ltr"><?= (int)($totals['places'] ?? 0) ?></div>
      <div class="small text-muted"><?= t('building_readiness_places_detail', ['labs' => (int)($totals['labs'] ?? 0), 'classrooms' => (int)($totals['classrooms'] ?? 0)]) ?></div>
    </div></div></div>
    <div class="col-6 col-lg-3"><div class="card h-100"><div class="card-body">
      <div class="small text-muted"><?= !empty($data['show_tickets']) ? t('building_readiness_open_tickets') : t('building_readiness_attention_places') ?></div>
      <div class="h2 fw-bold mb-0" dir="ltr"><?= !empty($data['show_tickets']) ? (int)($totals['open_tickets'] ?? 0) : (int)($totals['attention_places'] ?? 0) ?></div>
    </div></div></div>
  </div>

  <?php if ($byCampus === []): ?>
    <div class="card"><div class="card-body text-center py-5">
      <i class="bi bi-buildings fs-1 d-block mb-2 text-muted"></i>
      <div class="fw-bold"><?= t('building_readiness_empty') ?></div>
    </div></div>
  <?php else: ?>
    <div class="d-flex justify-content-end gap-2 my-3 no-print">
      <button type="button" class="btn btn-sm btn-outline-secondary" id="readinessExpandAll"><?= t('building_readiness_expand_all') ?></button>
      <button type="button" class="btn btn-sm btn-outline-secondary" id="readinessCollapseAll"><?= t('building_readiness_collapse_all') ?></button>
    </div>
    <?php foreach ($byCampus as $campusBlock): ?>
    <section class="building-readiness-campus">
      <div class="building-readiness-campus-head">
        <h2><i class="bi bi-geo-alt"></i> <bdi class="booking-place-bidi"><?= $h($campusBlock['name']) ?></bdi></h2>
        <span class="building-readiness-badge is-<?= $h($campusBlock['status']) ?>">
          <?= t('building_readiness_campus_summary', ['percent' => (int)$campusBlock['readiness'], 'count' => (int)$campusBlock['places']]) ?>
        </span>
      </div>
      <div class="building-readiness-grid">
      <?php foreach ($campusBlock['buildings'] as $building): ?>
        <details class="building-readiness-card is-<?= $h($building['status']) ?>">
          <summary>
            <span class="building-readiness-card-top">
              <span class="building-readiness-building"><i class="bi bi-building"></i> <bdi class="booking-place-bidi"><?= $h($building['name']) ?></bdi></span>
              <span class="building-readiness-percent" dir="ltr"><?= (int)$building['readiness'] ?>%</span>
            </span>
            <span class="building-readiness-meter" role="img" aria-label="<?= $h(t('building_readiness_percent')) ?> <?= (int)$building['readiness'] ?>%">
              <span style="width:<?= max(0, min(100, (int)$building['readiness'])) ?>%"></span>
            </span>
            <span class="building-readiness-meta">
              <span><?= t('building_readiness_status_' . $building['status']) ?></span>
              <?php if (in_array('lab', $visibleTypes, true)): ?><span><?= t('building_readiness_labs_count', ['count' => (int)$building['labs']]) ?></span><?php endif; ?>
              <?php if (in_array('classroom', $visibleTypes, true)): ?><span><?= t('building_readiness_classrooms_count', ['count' => (int)$building['classrooms']]) ?></span><?php endif; ?>
              <span><?= t('building_readiness_ready_count', ['count' => (int)$building['ready_places']]) ?></span>
              <?php if (!empty($data['show_tickets'])): ?>
              <span class="<?= (int)$building['open_tickets'] > 0 ? 'is-alert' : '' ?>"><?= t('building_readiness_tickets_count', ['count' => (int)$building['open_tickets']]) ?></span>
              <?php endif; ?>
            </span>
            <span class="building-readiness-drill"><?= t('building_readiness_drill') ?> <i class="bi bi-chevron-down"></i></span>
          </summary>
          <div class="building-readiness-places">
            <?php foreach ($building['places'] as $place): ?>
            <a class="building-readiness-place is-<?= $h($place['status']) ?>" href="<?= $h($place['url']) ?>">
              <span class="building-readiness-place-main">
                <span class="building-readiness-place-name">
                  <i class="bi <?= $place['type'] === 'lab' ? 'bi-easel2' : 'bi-door-open' ?>"></i>
                  <bdi class="booking-place-bidi"><?= $h($place['name']) ?></bdi>
                </span>
                <span class="building-readiness-place-meta">
                  <?= t('building_readiness_type_' . $place['type']) ?>
                  <?php if ($place['type'] === 'lab'): ?>
                    · <?= t('building_readiness_devices_count', ['count' => (int)$place['devices']]) ?>
                    <?php if (!empty($place['no_tour'])): ?>
                      · <?= t('readiness_no_tour') ?>
                    <?php elseif (!empty($place['tour_date'])): ?>
                      · <?= t('readiness_last_tour', ['date' => (string)$place['tour_date']]) ?>
                    <?php endif; ?>
                  <?php else: ?>
                    · <?= t('building_readiness_items_count', ['working' => (int)$place['items_working'], 'total' => (int)$place['items_total']]) ?>
                  <?php endif; ?>
                  <?php if (!empty($data['show_tickets']) && (int)$place['open_tickets'] > 0): ?>
                    · <span class="is-alert"><?= t('building_readiness_tickets_count', ['count' => (int)$place['open_tickets']]) ?></span>
                  <?php endif; ?>
                </span>
              </span>
              <span class="building-readiness-place-score" dir="ltr"><?= (int)$place['readiness'] ?>%</span>
            </a>
            <?php endforeach; ?>
          </div>
        </details>
      <?php endforeach; ?>
      </div>
    </section>
    <?php endforeach; ?>
  <?php endif; ?>
  <p class="small text-muted mt-3"><?= t('building_readiness_method') ?></p>
</div>
<script>
(function () {
  var cards = document.querySelectorAll('.building-readiness-card');
  var expand = document.getElementById('readinessExpandAll');
  var collapse = document.getElementById('readinessCollapseAll');
  if (expand) expand.addEventListener('click', function () {
    cards.forEach(function (card) { card.open = true; });
  });
  if (collapse) collapse.addEventListener('click', function () {
    cards.forEach(function (card) { card.open = false; });
  });
})();
</script>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
