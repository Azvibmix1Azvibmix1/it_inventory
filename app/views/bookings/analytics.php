<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$filters = $data['filters'] ?? [];
$analytics = $data['analytics'] ?? [];
$summary = $analytics['summary'] ?? [];
$places = $data['places'] ?? [];
$campuses = $data['campuses'] ?? [];
$buildings = $data['buildings'] ?? [];
$canExport = !empty($data['can_export']);
$printMode = !empty($data['print_mode']);
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$num = fn($v) => number_format((float)$v, ((float)$v == (int)$v ? 0 : 1));
$typeLabel = fn($type) => t($type === 'lab' ? 'bookings_type_lab' : 'bookings_type_classroom');
$weekdayKeys = ['bookings_day_sun', 'bookings_day_mon', 'bookings_day_tue',
    'bookings_day_wed', 'bookings_day_thu', 'bookings_day_fri', 'bookings_day_sat'];
$query = array_filter([
    'range' => (string)($filters['range'] ?? '30'),
    'date_from' => (string)($filters['date_from'] ?? ''),
    'date_to' => (string)($filters['date_to'] ?? ''),
    'campus' => (string)($filters['campus'] ?? ''),
    'building' => (string)($filters['building'] ?? ''),
    'place_type' => (string)($filters['place_type'] ?? ''),
    'place' => (string)($filters['place'] ?? ''),
], fn($value) => $value !== '');
$rangeQuery = function (string $range) use ($query): array {
    $next = $query;
    $next['range'] = $range;
    if ($range !== 'custom') {
        unset($next['date_from'], $next['date_to']);
    }
    return $next;
};
$barWidth = function ($value, $max): float {
    return $max > 0 ? max(2, min(100, ((float)$value / (float)$max) * 100)) : 0;
};
$statusRows = [
    ['confirmed', (int)($summary['confirmed'] ?? 0), 'confirmed'],
    ['pending', (int)($summary['pending'] ?? 0), 'pending'],
    ['rejected', (int)($summary['rejected'] ?? 0), 'rejected'],
    ['cancelled', (int)($summary['cancelled'] ?? 0), 'cancelled'],
];
$maxStatus = max(1, ...array_map(fn($row) => $row[1], $statusRows));
$maxWeekdayHours = max(1, ...array_map(
    fn($row) => (float)($row['confirmed_hours'] ?? 0), $analytics['weekdays'] ?? [[]]));
$maxHourMinutes = max(1, ...array_map(
    fn($row) => (int)($row['confirmed_minutes'] ?? 0), $analytics['hours'] ?? [[]]));
$topPlaces = array_slice($analytics['places'] ?? [], 0, 20);
?>

<div class="page-wrap booking-analytics<?= $printMode ? ' booking-analytics--print' : '' ?>">
  <?php officialPrintHeader(t('bookings_analytics_title'), 'UJ-USE-' . date('Ymd'), [t('bookings_analytics_period_value', ['from' => (string)($filters['date_from'] ?? ''), 'to' => (string)($filters['date_to'] ?? ''), 'days' => (int)($analytics['days'] ?? 0)])], $printMode); ?>
  <div class="page-head no-print">
    <div>
      <h1 class="page-title">
        <i class="bi bi-bar-chart-line text-primary"></i> <?= t('bookings_analytics_title') ?>
      </h1>
      <div class="page-sub"><?= t('bookings_analytics_subtitle') ?></div>
      <div class="small text-muted mt-1">
        <?= $h(t('bookings_analytics_period_value', [
            'from' => (string)($filters['date_from'] ?? ''),
            'to' => (string)($filters['date_to'] ?? ''),
            'days' => (int)($analytics['days'] ?? 0),
        ])) ?>
        · <?= $h(t('bookings_analytics_generated_at')) ?>: <?= $h($data['generated_at'] ?? '') ?>
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2 no-print">
      <a class="btn btn-light border" href="<?= url('bookings/index') ?>">
        <i class="bi bi-arrow-right"></i> <?= t('bookings_analytics_back') ?>
      </a>
      <?php if ($canExport): ?>
        <a class="btn btn-outline-success" href="<?= url('bookings/analytics-export', $query) ?>">
          <i class="bi bi-file-earmark-excel"></i> <?= t('bookings_analytics_export_excel') ?>
        </a>
        <a class="btn btn-outline-primary" target="_blank" rel="noopener"
           href="<?= url('bookings/analytics-print', $query) ?>">
          <i class="bi bi-printer"></i> <?= t('bookings_analytics_print') ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('bookings_msg'); } ?>

  <section class="cardx p-3 mb-4 no-print" aria-label="<?= $h(t('bookings_analytics_filters')) ?>">
    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="<?= $h(t('bookings_analytics_range')) ?>">
      <?php foreach ([7, 30, 90, 365] as $days): ?>
        <a class="btn btn-sm <?= (string)($filters['range'] ?? '') === (string)$days ? 'btn-primary' : 'btn-light border' ?>"
           href="<?= url('bookings/analytics', $rangeQuery((string)$days)) ?>">
          <?= $h(t('bookings_analytics_last_days', ['days' => $days])) ?>
        </a>
      <?php endforeach; ?>
    </div>
    <form method="GET" action="<?= url('bookings/analytics') ?>" class="row g-3 align-items-end">
      <input type="hidden" name="range" value="custom">
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ba-from"><?= t('bookings_date_from') ?></label>
        <input class="form-control" type="date" id="ba-from" name="date_from"
               value="<?= $h($filters['date_from'] ?? '') ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ba-to"><?= t('bookings_date_to') ?></label>
        <input class="form-control" type="date" id="ba-to" name="date_to"
               value="<?= $h($filters['date_to'] ?? '') ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ba-campus"><?= t('bookings_campus') ?></label>
        <select class="form-select booking-place-bidi-select" id="ba-campus" name="campus">
          <option value=""><?= t('bookings_all_campuses') ?></option>
          <?php foreach ($campuses as $campus): ?>
            <option value="<?= $h($campus) ?>" <?= ($filters['campus'] ?? '') === $campus ? 'selected' : '' ?>>
              <?= $h($campus) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ba-building"><?= t('bookings_building') ?></label>
        <select class="form-select booking-place-bidi-select" id="ba-building" name="building">
          <option value=""><?= t('bookings_all_buildings') ?></option>
          <?php foreach ($buildings as $building): ?>
            <option value="<?= $h($building['name']) ?>" data-campus="<?= $h($building['campus']) ?>"
                    <?= ($filters['building'] ?? '') === $building['name'] ? 'selected' : '' ?>>
              <?= $h($building['name'] . ($building['campus'] !== '' ? ' — ' . $building['campus'] : '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ba-type"><?= t('bookings_place_type') ?></label>
        <select class="form-select" id="ba-type" name="place_type">
          <option value=""><?= t('bookings_all_place_types') ?></option>
          <?php foreach (['lab', 'classroom'] as $type): ?>
            <?php if (array_filter($places, fn($place) => ($place['type'] ?? '') === $type) === []) continue; ?>
            <option value="<?= $h($type) ?>" <?= ($filters['place_type'] ?? '') === $type ? 'selected' : '' ?>>
              <?= $h($typeLabel($type)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 col-md-2">
        <label class="form-label fw-bold" for="ba-place"><?= t('bookings_place') ?></label>
        <select class="form-select booking-place-bidi-select" id="ba-place" name="place">
          <option value=""><?= t('bookings_all_places') ?></option>
          <?php foreach ($places as $key => $place): ?>
            <option value="<?= $h($key) ?>" <?= ($filters['place'] ?? '') === $key ? 'selected' : '' ?>>
              <?= $h($typeLabel($place['type']) . ' — ' . $place['name']
                  . (($place['campus'] ?? '') !== '' ? ' — ' . $place['campus'] : '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-12 d-flex flex-wrap gap-2">
        <button class="btn btn-primary" type="submit">
          <i class="bi bi-funnel"></i> <?= t('bookings_apply') ?>
        </button>
        <a class="btn btn-light border" href="<?= url('bookings/analytics') ?>"><?= t('bookings_clear') ?></a>
      </div>
    </form>
  </section>

  <div class="alert alert-light border booking-analytics__note">
    <i class="bi bi-info-circle"></i>
    <?= t(!empty($analytics['is_lecturer_scope'])
        ? 'bookings_analytics_lecturer_note' : 'bookings_analytics_scope_note') ?>
    <?= t('bookings_analytics_occupancy_note') ?>
    <?php if (!empty($analytics['truncated'])): ?>
      <strong><?= t('bookings_analytics_truncated') ?></strong>
    <?php endif; ?>
  </div>

  <section class="row g-3 mb-4" aria-label="<?= $h(t('bookings_analytics_summary')) ?>">
    <?php
    $kpis = [
        ['bookings_analytics_total', (int)($summary['total'] ?? 0), 'bi-calendar-check'],
        ['bookings_status_confirmed', (int)($summary['confirmed'] ?? 0), 'bi-check-circle'],
        ['bookings_status_pending', (int)($summary['pending'] ?? 0), 'bi-hourglass-split'],
        ['bookings_analytics_occupancy', $num($summary['occupancy'] ?? 0) . '٪', 'bi-pie-chart'],
        ['bookings_analytics_confirmed_hours', $num($summary['confirmed_hours'] ?? 0), 'bi-clock'],
        ['bookings_analytics_places_count', (int)($summary['places_count'] ?? 0), 'bi-geo-alt'],
    ];
    foreach ($kpis as [$label, $value, $icon]):
    ?>
      <div class="col-6 col-lg-2">
        <article class="cardx booking-analytics-kpi h-100">
          <i class="bi <?= $h($icon) ?>" aria-hidden="true"></i>
          <strong dir="ltr"><?= $h($value) ?></strong>
          <span><?= t($label) ?></span>
        </article>
      </div>
    <?php endforeach; ?>
  </section>

  <div class="row g-4">
    <div class="col-12 col-xl-4">
      <section class="cardx p-3 h-100">
        <h5 class="fw-bold"><?= t('bookings_analytics_status_breakdown') ?></h5>
        <div class="booking-analytics-bars">
          <?php foreach ($statusRows as [$status, $count, $class]): ?>
            <div class="booking-analytics-bar-row">
              <span><?= t('bookings_status_' . $status) ?></span>
              <span class="booking-analytics-track" aria-hidden="true">
                <span class="booking-analytics-fill booking-analytics-fill--<?= $h($class) ?>"
                      style="width: <?= $h($barWidth($count, $maxStatus)) ?>%"></span>
              </span>
              <strong dir="ltr"><?= $h($count) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="small text-muted mt-3">
          <?= $h(t('bookings_analytics_pending_hours_value', [
              'hours' => $num($summary['pending_hours'] ?? 0)])) ?>
        </div>
      </section>
    </div>

    <div class="col-12 col-xl-4">
      <section class="cardx p-3 h-100">
        <h5 class="fw-bold"><?= t('bookings_analytics_busiest_days') ?></h5>
        <div class="booking-analytics-bars">
          <?php foreach (($analytics['weekdays'] ?? []) as $row): ?>
            <div class="booking-analytics-bar-row">
              <span><?= t($weekdayKeys[(int)$row['weekday']]) ?></span>
              <span class="booking-analytics-track" aria-hidden="true">
                <span class="booking-analytics-fill" style="width: <?= $h($barWidth($row['confirmed_hours'], $maxWeekdayHours)) ?>%"></span>
              </span>
              <strong dir="ltr"><?= $h($num($row['confirmed_hours'])) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="small text-muted mt-3"><?= t('bookings_analytics_hours_unit') ?></div>
      </section>
    </div>

    <div class="col-12 col-xl-4">
      <section class="cardx p-3 h-100">
        <h5 class="fw-bold"><?= t('bookings_analytics_busiest_hours') ?></h5>
        <div class="booking-analytics-hours" role="img"
             aria-label="<?= $h(t('bookings_analytics_busiest_hours')) ?>">
          <?php foreach (($analytics['hours'] ?? []) as $row): ?>
            <div class="booking-analytics-hour" title="<?= $h(sprintf('%02d:00–%02d:00', $row['hour'], $row['hour'] + 1)
                . ' · ' . $num($row['confirmed_hours'])) ?>">
              <span class="booking-analytics-hour__bar"
                    style="height: <?= $h($barWidth($row['confirmed_minutes'], $maxHourMinutes)) ?>%"></span>
              <small dir="ltr"><?= $h($row['hour']) ?></small>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="small text-muted mt-2"><?= t('bookings_analytics_hours_unit') ?></div>
      </section>
    </div>
  </div>

  <section class="cardx p-3 mt-4">
    <div class="d-flex flex-wrap justify-content-between gap-2">
      <h5 class="fw-bold mb-1"><?= t('bookings_analytics_most_used_places') ?></h5>
      <span class="small text-muted">
        <?= $h(t('bookings_analytics_top_places_note', ['count' => count($topPlaces)])) ?>
      </span>
    </div>
    <?php if ($topPlaces === []): ?>
      <p class="text-muted mb-0"><?= t('bookings_analytics_no_data') ?></p>
    <?php else: ?>
      <div class="table-responsive">
        <table class="table align-middle booking-analytics-table">
          <thead><tr>
            <th><?= t('bookings_place') ?></th>
            <th><?= t('bookings_campus') ?></th>
            <th><?= t('bookings_building') ?></th>
            <th><?= t('bookings_place_capacity') ?></th>
            <th><?= t('bookings_status_confirmed') ?></th>
            <th><?= t('bookings_status_pending') ?></th>
            <th><?= t('bookings_analytics_confirmed_hours') ?></th>
            <th><?= t('bookings_analytics_occupancy') ?></th>
          </tr></thead>
          <tbody>
          <?php foreach ($topPlaces as $place): ?>
            <tr>
              <td><strong><bdi class="booking-place-bidi"><?= $h($place['name']) ?></bdi></strong>
                <span class="small text-muted d-block"><?= $h($typeLabel($place['type'])) ?></span></td>
              <td><bdi class="booking-place-bidi"><?= $h($place['campus'] !== '' ? $place['campus'] : t('bookings_no_campus')) ?></bdi></td>
              <td><bdi class="booking-place-bidi"><?= $h($place['building'] !== '' ? $place['building'] : t('bookings_analytics_no_building')) ?></bdi></td>
              <td dir="ltr"><?= $h($place['capacity']) ?></td>
              <td dir="ltr"><?= $h($place['confirmed']) ?></td>
              <td dir="ltr"><?= $h($place['pending']) ?></td>
              <td dir="ltr"><?= $h($num($place['confirmed_hours'])) ?></td>
              <td>
                <span dir="ltr"><?= $h($num($place['occupancy'])) ?>٪</span>
                <span class="booking-analytics-track booking-analytics-track--small" aria-hidden="true">
                  <span class="booking-analytics-fill" style="width: <?= $h(min(100, (float)$place['occupancy'])) ?>%"></span>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <?php
  $groupSections = [
      ['bookings_analytics_by_campus', $analytics['campuses'] ?? [],
          fn($row) => $row['campus'] !== '' ? $row['campus'] : t('bookings_no_campus')],
      ['bookings_analytics_by_building', $analytics['buildings'] ?? [],
          fn($row) => ($row['building'] !== '' ? $row['building'] : t('bookings_analytics_no_building'))
              . (($row['campus'] ?? '') !== '' ? ' — ' . $row['campus'] : '')],
      ['bookings_analytics_by_type', $analytics['types'] ?? [],
          fn($row) => $typeLabel($row['type'])],
  ];
  ?>
  <div class="row g-4 mt-1">
    <?php foreach ($groupSections as [$title, $rows, $label]): ?>
      <div class="col-12 col-xl-4">
        <section class="cardx p-3 h-100">
          <h5 class="fw-bold"><?= t($title) ?></h5>
          <?php if ($rows === []): ?>
            <p class="text-muted mb-0"><?= t('bookings_analytics_no_data') ?></p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle booking-analytics-table">
                <thead><tr>
                  <th><?= t('bookings_analytics_scope') ?></th>
                  <th><?= t('bookings_analytics_places_count') ?></th>
                  <th><?= t('bookings_status_confirmed') ?></th>
                  <th><?= t('bookings_analytics_occupancy') ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $row): ?>
                  <tr>
                    <td><bdi class="booking-place-bidi"><?= $h($label($row)) ?></bdi></td>
                    <td dir="ltr"><?= $h($row['places_count']) ?></td>
                    <td dir="ltr"><?= $h($row['confirmed']) ?></td>
                    <td dir="ltr"><?= $h($num($row['occupancy'])) ?>٪</td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="row g-4 mt-1">
    <div class="col-12 col-xl-6">
      <section class="cardx p-3 h-100">
        <h5 class="fw-bold"><?= t('bookings_analytics_weekday_table') ?></h5>
        <div class="table-responsive">
          <table class="table table-sm align-middle booking-analytics-table">
            <thead><tr>
              <th><?= t('bookings_analytics_weekday') ?></th>
              <th><?= t('bookings_analytics_occurrences') ?></th>
              <th><?= t('bookings_status_confirmed') ?></th>
              <th><?= t('bookings_analytics_average_confirmed') ?></th>
              <th><?= t('bookings_analytics_confirmed_hours') ?></th>
            </tr></thead>
            <tbody>
            <?php foreach (($analytics['weekdays'] ?? []) as $row): ?>
              <tr>
                <td><?= t($weekdayKeys[(int)$row['weekday']]) ?></td>
                <td dir="ltr"><?= $h($row['occurrences']) ?></td>
                <td dir="ltr"><?= $h($row['confirmed']) ?></td>
                <td dir="ltr"><?= $h($num($row['average_confirmed'])) ?></td>
                <td dir="ltr"><?= $h($num($row['confirmed_hours'])) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </section>
    </div>
    <div class="col-12 col-xl-6">
      <section class="cardx p-3 h-100">
        <h5 class="fw-bold"><?= t('bookings_analytics_busiest_dates') ?></h5>
        <?php if (($analytics['busiest_dates'] ?? []) === []): ?>
          <p class="text-muted mb-0"><?= t('bookings_analytics_no_data') ?></p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-sm align-middle booking-analytics-table">
              <thead><tr>
                <th><?= t('bookings_date') ?></th>
                <th><?= t('bookings_analytics_total') ?></th>
                <th><?= t('bookings_status_confirmed') ?></th>
                <th><?= t('bookings_analytics_confirmed_hours') ?></th>
              </tr></thead>
              <tbody>
              <?php foreach ($analytics['busiest_dates'] as $row): ?>
                <tr>
                  <td dir="ltr"><?= $h($row['date']) ?></td>
                  <td dir="ltr"><?= $h($row['total']) ?></td>
                  <td dir="ltr"><?= $h($row['confirmed']) ?></td>
                  <td dir="ltr"><?= $h($num($row['confirmed_hours'])) ?></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</div>

<script>
(function () {
  var campus = document.getElementById('ba-campus');
  var building = document.getElementById('ba-building');
  if (campus && building) {
    var narrowBuildings = function () {
      Array.prototype.forEach.call(building.options, function (option) {
        if (!option.value) return;
        option.hidden = !!campus.value && option.dataset.campus !== campus.value;
      });
      var selected = building.options[building.selectedIndex];
      if (selected && selected.hidden) building.value = '';
    };
    campus.addEventListener('change', narrowBuildings);
    narrowBuildings();
  }
  <?php if ($printMode): ?>
  window.addEventListener('load', function () { window.print(); });
  <?php endif; ?>
})();
</script>
<?php officialPrintFooter($printMode); ?>
<?php require APPROOT . '/views/layouts/footer.php'; ?>
