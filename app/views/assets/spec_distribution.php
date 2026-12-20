<?php
// app/views/assets/spec_distribution.php — صفحة «أين يوجد؟» لنوع جهاز واحد
require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$spec = $data['spec'] ?? null;
$dist = is_array($data['dist'] ?? null) ? $data['dist'] : null;
$canLabs = !empty($data['can_labs']);
$canClassrooms = !empty($data['can_classrooms']);
$canPlaces = !empty($data['can_places']);
$canAssets = !empty($data['can_assets']);
$canExport = !empty($data['can_export']);
$specId = (int)($spec->id ?? 0);
$totals = $dist['totals'] ?? ['labs' => 0, 'classrooms' => 0, 'places' => 0, 'assets' => 0, 'total' => 0,
                              'labs_places' => 0, 'rooms_places' => 0, 'places_places' => 0];
$total = max(0, (int)$totals['total']);
$pct = fn($n) => $total > 0 ? (int)round(max(0, (int)$n) * 100 / $total) : 0;
$segs = [
  ['labs', t('dist_in_labs'), (int)$totals['labs'],
   (int)$totals['labs_places'] . ' ' . t('dist_labs_places')],
  ['classrooms', t('dist_in_classrooms'), (int)$totals['classrooms'],
   (int)$totals['rooms_places'] . ' ' . t('dist_rooms_places')],
  ['places', t('dist_in_places'), (int)($totals['places'] ?? 0),
   (int)($totals['places_places'] ?? 0) . ' ' . t('dist_places_places')],
  ['assets', t('dist_in_assets'), (int)$totals['assets'],
   (int)$totals['assets'] . ' ' . t('dist_assets_places')],
];
$campuses = is_array($dist['campuses'] ?? null) ? $dist['campuses'] : [];
$maxCampus = 1;
foreach ($campuses as $c) $maxCampus = max($maxCampus, (int)($c['total'] ?? 0));
$alerts = is_array($dist['alerts'] ?? null) ? $dist['alerts'] : [];
$alertText = function (array $alert): string {
  return match ($alert['kind'] ?? '') {
    'concentration' => t('dist_alert_concentration', [
      'share' => (int)($alert['share'] ?? 0),
      'campus' => (string)($alert['campus'] ?? ''),
      'count' => (int)($alert['count'] ?? 0),
    ]),
    'noloc' => t('dist_alert_noloc', ['count' => (int)($alert['count'] ?? 0)]),
    'override' => t('dist_alert_override', ['count' => (int)($alert['count'] ?? 0)]),
    'unused' => t('dist_alert_unused'),
    default => '',
  };
};
$specFields = ['brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-geo-alt text-primary ms-2"></i> <?= t('dist_where') ?>
        <?= h(($spec->name ?? '') !== '' ? $spec->name : '—') ?>
      </h1>
      <div class="page-sub">
        <?= t('dist_total_devices') ?>: <strong><?= $total ?></strong>
        <?php if ((int)($dist['duplicate_deduct'] ?? 0) > 0): ?>
          · <?= h(t('specs_duplicate_note', ['total' => $total, 'count' => (int)$dist['duplicate_deduct']])) ?>
        <?php endif; ?>
        <?php if (class_exists('DeviceSpec') && method_exists('DeviceSpec', 'tierBadgeHtml')): ?>
          · <?= DeviceSpec::tierBadgeHtml($spec) ?>
        <?php endif; ?>
        <?php if (!empty($dist['top_campus'])): ?>
          · <?= t('dist_top_campus') ?>: <strong><?= h($dist['top_campus']['name']) ?></strong>
          (<?= (int)$dist['top_campus']['share'] ?>%)
        <?php endif; ?>
      </div>
    </div>
    <div class="page-actions no-print">
      <a href="<?= url('assets/index', ['view' => 'catalog']) ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('dist_back_catalog') ?>
      </a>
      <a href="<?= url('assets/distribution_map', ['spec_id' => $specId]) ?>"
         class="btn btn-outline-primary btn-soft">
        <i class="bi bi-grid-3x3-gap ms-1"></i> <?= t('vmap_open_map') ?>
      </a>
      <?php if ($canExport): ?>
      <a href="<?= url('assets/spec_distribution_print', ['id' => $specId]) ?>" target="_blank" rel="noopener"
         class="btn btn-light border btn-soft">
        <i class="bi bi-printer ms-1"></i> <?= t('dist_print') ?>
      </a>
      <?php endif; ?>
      <?php if ($canExport): ?>
      <a href="<?= url('assets/spec_distribution_export', ['id' => $specId]) ?>"
         class="btn btn-success btn-soft">
        <i class="bi bi-file-earmark-excel ms-1"></i> <?= t('dist_export') ?>
      </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('asset_msg'); flash('access_denied'); } ?>

  <?php if (!empty($alerts)): ?>
  <div class="alert alert-warning no-print" role="alert">
    <strong><i class="bi bi-exclamation-triangle ms-1"></i><?= t('dist_type_alerts_title') ?></strong>
    <ul class="mb-0 mt-1">
      <?php foreach ($alerts as $alert): ?>
        <li><?= h($alertText($alert)) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>

  <!-- الإجماليات والنسب -->
  <div class="cardx mb-3">
    <div class="cardx-body">
      <div class="dist-kpis">
        <div class="dist-kpi">
          <div class="dist-kpi-label"><?= t('dist_total_devices') ?></div>
          <div class="dist-kpi-value"><?= $total ?></div>
          <div class="dist-kpi-sub"><?= count($campuses) ?> <?= t('specs_export_campuses') ?></div>
        </div>
        <?php foreach ($segs as [$segKey, $segLabel, $segCount, $segSub]): ?>
        <div class="dist-kpi">
          <div class="dist-kpi-label"><span class="dist-dot dist-seg-<?= $segKey ?>"></span><?= h($segLabel) ?></div>
          <div class="dist-kpi-value"><?= $segCount ?> <span class="fs-6 td-muted"><?= $pct($segCount) ?>%</span></div>
          <div class="dist-kpi-sub"><?= h($segSub) ?></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if ($total > 0): ?>
      <div class="dist-bar mt-3" role="img" aria-label="<?= h(t('dist_campus_table')) ?>">
        <?php foreach ($segs as [$segKey, $segLabel, $segCount, $segSub]): ?>
          <?php if ($segCount > 0): ?>
          <span class="dist-seg-<?= $segKey ?>" style="width:<?= max(1, $pct($segCount)) ?>%"
                title="<?= h($segLabel . ': ' . $segCount . ' (' . $pct($segCount) . '%)') ?>"></span>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="row g-2 mt-3 small">
        <div class="col-12 fw-bold"><i class="bi bi-cpu ms-1 text-primary"></i><?= t('dist_specs_title') ?></div>
        <?php foreach ($specFields as $f): ?>
          <?php $v = trim((string)($spec->$f ?? '')); if ($v === '') continue; ?>
          <div class="col-6 col-md-4 col-lg-3">
            <span class="td-muted"><?= t('specs_' . $f) ?>:</span> <strong><?= h($v) ?></strong>
          </div>
        <?php endforeach; ?>
        <?php if (!empty($spec->notes)): ?>
          <div class="col-12 td-muted"><?= h($spec->notes) ?></div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <?php if ($total === 0): ?>
  <div class="cardx mb-3"><div class="cardx-body text-center py-5 td-muted">
    <i class="bi bi-geo-alt fs-1 d-block mb-2 opacity-50"></i>
    <?= t('dist_empty_places') ?>
  </div></div>
  <?php else: ?>

  <!-- جدول المقرات + أشرطة المقارنة -->
  <div class="cardx mb-3">
    <div class="cardx-body">
      <div class="cardx-title"><i class="bi bi-bar-chart-steps text-primary ms-1"></i><?= t('dist_campus_table') ?></div>
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0">
          <thead>
            <tr>
              <th><?= t('specs_filter_campus_label') ?></th>
              <th><?= t('dist_in_labs') ?></th>
              <th><?= t('dist_in_classrooms') ?></th>
              <th><?= t('dist_in_places') ?></th>
              <th><?= t('dist_in_assets') ?></th>
              <th><?= t('dist_total_devices') ?></th>
              <th><?= t('dist_share') ?></th>
              <th style="min-width:140px"><?= t('dist_campus_compare') ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($campuses as $c): ?>
            <tr>
              <td class="fw-bold">
                <?php if (($c['name'] ?? '') !== ''): ?>
                  <a class="text-decoration-none"
                     href="<?= url('assets/index', ['view' => 'catalog', 'ccampus' => (string)$c['name']]) ?>"><?= h($c['name']) ?></a>
                <?php else: ?>
                  <?= t('dist_no_campus') ?>
                <?php endif; ?>
              </td>
              <td><?= (int)$c['labs'] ?> <span class="td-muted small">(<?= (int)$c['labs_places'] ?> <?= t('dist_labs_places') ?>)</span></td>
              <td><?= (int)$c['classrooms'] ?> <span class="td-muted small">(<?= (int)$c['rooms_places'] ?> <?= t('dist_rooms_places') ?>)</span></td>
              <td><?= (int)($c['places'] ?? 0) ?> <span class="td-muted small">(<?= (int)($c['places_places'] ?? 0) ?> <?= t('dist_places_places') ?>)</span></td>
              <td><?= (int)$c['assets'] ?></td>
              <td class="fw-bold"><?= (int)$c['total'] ?></td>
              <td><?= (int)($c['share'] ?? 0) ?>%</td>
              <td>
                <div style="width:<?= max(2, (int)round((int)$c['total'] * 100 / $maxCampus)) ?>%">
                  <div class="dist-bar" role="img"
                       aria-label="<?= h(($c['name'] !== '' ? $c['name'] : t('dist_no_campus')) . ': ' . (int)$c['total']) ?>">
                    <?php foreach (['labs', 'classrooms', 'places', 'assets'] as $segKey): ?>
                      <?php if ((int)($c[$segKey] ?? 0) > 0): ?>
                      <span class="dist-seg-<?= $segKey ?>"
                            style="width:<?= max(1, (int)round((int)$c[$segKey] * 100 / max(1, (int)$c['total']))) ?>%"
                            title="<?= h(t('dist_in_' . $segKey) . ': ' . (int)$c[$segKey]) ?>"></span>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="dist-legend mt-2">
        <?php foreach ($segs as [$segKey, $segLabel, $segCount, $segSub]): ?>
        <span><span class="dist-dot dist-seg-<?= $segKey ?>"></span><?= h($segLabel) ?></span>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- شجرة التوزيع -->
  <div class="cardx mb-3">
    <div class="cardx-body">
      <div class="cardx-title"><i class="bi bi-diagram-3 text-primary ms-1"></i><?= t('dist_tree_title') ?></div>
      <div class="td-muted small mb-2"><?= t('dist_tree_hint') ?></div>
      <div class="dist-tree">
        <?php foreach ($campuses as $ci => $c): ?>
        <details <?= $ci === 0 ? 'open' : '' ?>>
          <summary>
            <i class="bi bi-chevron-left dist-tree-chev ms-1"></i>
            <?= h(($c['name'] ?? '') !== '' ? $c['name'] : t('dist_no_campus')) ?>
            <span class="td-muted small fw-normal">
              — <?= (int)$c['total'] ?> <?= t('specs_usage_device_word') ?> (<?= (int)($c['share'] ?? 0) ?>%):
              <?= t('specs_usage_labs_short') ?> <?= (int)$c['labs'] ?> ·
              <?= t('specs_usage_classrooms_short') ?> <?= (int)$c['classrooms'] ?> ·
              <?= t('specs_usage_places_short') ?> <?= (int)($c['places'] ?? 0) ?> ·
              <?= t('specs_usage_custody_short') ?> <?= (int)$c['assets'] ?>
            </span>
          </summary>
          <div class="dist-tree-body">
            <?php if (!empty($c['lab_rows'])): ?>
              <div class="fw-bold small mt-1"><i class="bi bi-pc-display ms-1"></i><?= t('specs_usage_labs_title') ?></div>
              <?php foreach ($c['lab_rows'] as $lab): ?>
              <div class="dist-place">
                <span class="dist-place-main">
                  <?php if ($canLabs && (int)$lab['id'] > 0): ?>
                    <a class="text-decoration-none fw-bold" href="<?= url('labs/show', ['id' => (int)$lab['id']]) ?>"><?= h($lab['name']) ?></a>
                  <?php else: ?>
                    <strong><?= h($lab['name']) ?></strong>
                  <?php endif; ?>
                  <span class="td-muted small">· <?= t('dist_groups_count', ['count' => (int)$lab['groups']]) ?></span>
                </span>
                <span class="dist-place-side"><strong><?= (int)$lab['devices'] ?></strong> <?= t('specs_usage_device_word') ?></span>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>

            <?php $classroomRows = array_values(array_filter((array)($c['room_rows'] ?? []), fn($r) => !in_array((string)($r['place_type'] ?? 'classroom'), ['warehouse', 'office'], true))); ?>
            <?php $placeRows = array_values(array_filter((array)($c['room_rows'] ?? []), fn($r) => in_array((string)($r['place_type'] ?? ''), ['warehouse', 'office'], true))); ?>
            <?php if (!empty($classroomRows)): ?>
              <div class="fw-bold small mt-2"><i class="bi bi-door-open ms-1"></i><?= t('specs_usage_classrooms_title') ?></div>
              <?php foreach ($classroomRows as $room): ?>
              <div class="dist-place">
                <span class="dist-place-main">
                  <?php if ($canClassrooms && (int)$room['id'] > 0): ?>
                    <a class="text-decoration-none fw-bold" href="<?= url('classrooms/show', ['id' => (int)$room['id']]) ?>"><?= h($room['name']) ?></a>
                  <?php else: ?>
                    <strong><?= h($room['name']) ?></strong>
                  <?php endif; ?>
                  <?php if (($room['building'] ?? '') !== ''): ?>
                    <span class="td-muted small">· <?= h($room['building']) ?></span>
                  <?php endif; ?>
                  <?php foreach (($room['items'] ?? []) as $item): ?>
                    <span class="td-muted small d-block">
                      <?= h(class_exists('Classroom') ? Classroom::itemTypeLabel((string)$item['item_type']) : (string)$item['item_type']) ?>
                      ×<?= (int)$item['quantity'] ?>
                      <?php if (($item['brand_model'] ?? '') !== ''): ?>· <?= h($item['brand_model']) ?><?php endif; ?>
                      <?php if (($item['serial'] ?? '') !== ''): ?>· <bdi class="serial-bidi" dir="ltr"><?= h($item['serial']) ?></bdi><?php endif; ?>
                      <?php if (!empty($item['duplicate_deduct'])): ?>· <?= h(t('vmap_asset_duplicate_badge')) ?><?php endif; ?>
                    </span>
                  <?php endforeach; ?>
                </span>
                <span class="dist-place-side"><strong><?= (int)$room['devices'] ?></strong> <?= t('specs_usage_device_word') ?></span>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($placeRows)): ?>
              <div class="fw-bold small mt-2"><i class="bi bi-box-seam ms-1"></i><?= t('specs_usage_places_title') ?></div>
              <?php foreach ($placeRows as $room): ?>
              <div class="dist-place">
                <span class="dist-place-main">
                  <?php if ($canPlaces && (int)$room['id'] > 0): ?>
                    <a class="text-decoration-none fw-bold" href="<?= url('places/show', ['id' => (int)$room['id']]) ?>"><?= h($room['name']) ?></a>
                  <?php else: ?>
                    <strong><?= h($room['name']) ?></strong>
                  <?php endif; ?>
                  <span class="td-muted small">· <?= h(t('places_type_' . (string)$room['place_type'])) ?></span>
                  <?php if (($room['building'] ?? '') !== ''): ?>
                    <span class="td-muted small">· <?= h($room['building']) ?></span>
                  <?php endif; ?>
                  <?php foreach (($room['items'] ?? []) as $item): ?>
                    <span class="td-muted small d-block">
                      <?= h(class_exists('Classroom') ? Classroom::itemTypeLabel((string)$item['item_type']) : (string)$item['item_type']) ?>
                      ×<?= (int)$item['quantity'] ?>
                      <?php if (($item['brand_model'] ?? '') !== ''): ?>· <?= h($item['brand_model']) ?><?php endif; ?>
                      <?php if (($item['serial'] ?? '') !== ''): ?>· <bdi class="serial-bidi" dir="ltr"><?= h($item['serial']) ?></bdi><?php endif; ?>
                      <?php if (!empty($item['duplicate_deduct'])): ?>· <?= h(t('vmap_asset_duplicate_badge')) ?><?php endif; ?>
                    </span>
                  <?php endforeach; ?>
                </span>
                <span class="dist-place-side"><strong><?= (int)$room['devices'] ?></strong> <?= t('specs_usage_device_word') ?></span>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!empty($c['asset_rows'])): ?>
              <div class="fw-bold small mt-2"><i class="bi bi-person-badge ms-1"></i><?= t('specs_usage_individual') ?></div>
              <?php foreach ($c['asset_rows'] as $asset): ?>
              <div class="dist-place">
                <span class="dist-place-main">
                  <?php if ($canAssets): ?>
                    <a class="text-decoration-none fw-bold" href="<?= url('assets/show', ['id' => (int)$asset['id']]) ?>"><?= h($asset['tag'] !== '' ? $asset['tag'] : ('#' . (int)$asset['id'])) ?></a>
                  <?php else: ?>
                    <strong><?= h($asset['tag'] !== '' ? $asset['tag'] : ('#' . (int)$asset['id'])) ?></strong>
                  <?php endif; ?>
                  <?php if (($asset['serial'] ?? '') !== ''): ?>
                    <span class="td-muted small">· <bdi class="serial-bidi" dir="ltr"><?= h($asset['serial']) ?></bdi></span>
                  <?php endif; ?>
                  <?php if (!empty($asset['is_duplicate_deducted'])): ?>
                    <span class="badgex warn"><?= h(t('vmap_asset_duplicate_badge')) ?></span>
                  <?php endif; ?>
                  <?php if (!empty($asset['has_override'])): ?>
                    <span class="badgex warn"><i class="bi bi-exclamation-triangle"></i> <?= t('dist_override_flag') ?></span>
                  <?php endif; ?>
                  <span class="td-muted small d-block">
                    <?= t('dist_location') ?>: <?= h(($asset['location'] ?? '') !== '' ? $asset['location'] : t('dist_no_location_place')) ?>
                    <?php if (($asset['assigned'] ?? '') !== ''): ?>
                      · <?= t('dist_custody') ?>: <?= h($asset['assigned']) ?>
                    <?php endif; ?>
                    <?php if (($asset['status'] ?? '') !== ''): ?>
                      · <?= h($asset['status']) ?>
                    <?php endif; ?>
                  </span>
                </span>
                <span class="dist-place-side"><strong>1</strong> <?= t('specs_usage_device_word') ?></span>
              </div>
              <?php endforeach; ?>
            <?php endif; ?>

            <?php if (empty($c['lab_rows']) && empty($c['room_rows']) && empty($c['asset_rows'])): ?>
              <div class="td-muted small py-2"><?= t('dist_outside_scope_hint') ?></div>
            <?php endif; ?>
          </div>
        </details>
        <?php endforeach; ?>
      </div>
      <?php if ((int)($dist['hidden']['total'] ?? 0) > 0): ?>
      <div class="td-muted small mt-2">
        <i class="bi bi-eye-slash ms-1"></i>
        <?= t('dist_hidden_line', ['count' => (int)$dist['hidden']['total']]) ?>
        (<?= t('specs_usage_labs_short') ?> <?= (int)($dist['hidden']['labs'] ?? 0) ?> ·
         <?= t('specs_usage_classrooms_short') ?> <?= (int)($dist['hidden']['classrooms'] ?? 0) ?> ·
         <?= t('specs_usage_places_short') ?> <?= (int)($dist['hidden']['places'] ?? 0) ?> ·
         <?= t('specs_usage_custody_short') ?> <?= (int)($dist['hidden']['assets'] ?? 0) ?>)
      </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!empty($dist['override_assets'])): ?>
  <!-- أصول بمواصفات فردية مختلفة -->
  <div class="cardx mb-3">
    <div class="cardx-body">
      <div class="cardx-title"><i class="bi bi-exclamation-triangle text-warning ms-1"></i><?= t('dist_override_title') ?></div>
      <div class="td-muted small mb-2"><?= t('dist_override_hint') ?></div>
      <?php foreach ($dist['override_assets'] as $oa): ?>
      <div class="dist-place">
        <span class="dist-place-main">
          <?php if ($canAssets): ?>
            <a class="text-decoration-none fw-bold" href="<?= url('assets/show', ['id' => (int)$oa['id']]) ?>"><?= h($oa['tag'] !== '' ? $oa['tag'] : ('#' . (int)$oa['id'])) ?></a>
          <?php else: ?>
            <strong><?= h($oa['tag'] !== '' ? $oa['tag'] : ('#' . (int)$oa['id'])) ?></strong>
          <?php endif; ?>
          <?php if (($oa['serial'] ?? '') !== ''): ?>
            <span class="td-muted small">· <bdi class="serial-bidi" dir="ltr"><?= h($oa['serial']) ?></bdi></span>
          <?php endif; ?>
          <?php foreach (($oa['diffs'] ?? []) as $diff): ?>
            <span class="small d-block">
              <?= t('specs_' . $diff['field']) ?>: <strong><?= h($diff['own']) ?></strong>
              <span class="td-muted">(<?= t('dist_override_type_value', ['value' => ($diff['type'] !== '' ? $diff['type'] : '—')]) ?>)</span>
            </span>
          <?php endforeach; ?>
        </span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php
    $compatParts = is_array($data['compat_parts'] ?? null) ? $data['compat_parts'] : [];
    $canSpareParts = !empty($data['can_spare_parts']);
    $compatForType = true;
    $compatHasType = true;
    require APPROOT . '/views/assets/_compat_parts.php';
  ?>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
