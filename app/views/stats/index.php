<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
// إحصائيات الاستخدام: عدّادات مجمعة بس، بدون أسماء أو عناوين.
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$summary       = $data['summary'] ?? [];
$days          = (int)($summary['days'] ?? 7);
$logins        = (int)($summary['logins'] ?? 0);
$visits        = (int)($summary['visits'] ?? 0);
$sections      = is_array($summary['sections'] ?? null) ? $summary['sections'] : [];
$daily         = is_array($summary['daily'] ?? null) ? $summary['daily'] : [];
$loggedInToday = (int)($data['logged_in_today'] ?? 0);
$topSection    = $sections !== [] ? (string)array_key_first($sections) : '';
$maxSection    = $sections !== [] ? max(1, (int)max($sections)) : 1;
$maxDaily      = 1;
foreach ($daily as $d) {
  $maxDaily = max($maxDaily, (int)($d['visits'] ?? 0) + (int)($d['logins'] ?? 0));
}

$sectionLabels = [
  'dashboard'     => 'nav.dashboard',
  'tickets'       => 'nav.tickets',
  'labs'          => 'nav.labs',
  'classrooms'    => 'nav.classrooms',
  'assets'        => 'nav.assets',
  'spare_parts'   => 'nav.spare_parts',
  'reports'       => 'nav.reports',
  'bookings'      => 'nav.bookings',
  'inspections'   => 'nav.inspections',
  'users'         => 'nav.users',
  'roles'         => 'nav.roles',
  'settings'      => 'nav.settings',
  'actions'       => 'nav.actions',
  'locations'     => 'nav.locations',
  'import'        => 'nav.import',
  'beneficiaries' => 'nav.beneficiaries',
  'help'          => 'nav.help',
  'surveys'       => 'surveys_title',
  'licenses'      => 'nav.licenses',
  'stocktake'     => 'nav.stocktake',
  'archive'       => 'nav.archive',
];
$sectionLabel = function (string $key) use ($sectionLabels): string {
  return isset($sectionLabels[$key]) ? t($sectionLabels[$key]) : $key;
};
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-graph-up text-primary ms-2"></i><?= h(t('stats_title')) ?>
    </h3>
    <p class="text-muted small mb-0"><?= h(t('stats_subtitle')) ?></p>
  </div>
  <div class="btn-group no-print" role="group" aria-label="<?= h(t('stats_period')) ?>">
    <?php foreach ([1 => 'stats_today', 7 => 'stats_7_days', 30 => 'stats_30_days'] as $d => $labelKey): ?>
      <a href="<?= h(url('stats/index', ['days' => $d])) ?>"
         class="btn btn-sm <?= $days === $d ? 'btn-primary' : 'btn-light border' ?>">
        <?= h(t($labelKey)) ?>
      </a>
    <?php endforeach; ?>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="cardx p-3 h-100">
      <div class="td-muted small fw-bold"><i class="bi bi-box-arrow-in-right ms-1"></i><?= h(t('stats_logins')) ?></div>
      <div class="fs-3 fw-bold"><?= h(number_format($logins)) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="cardx p-3 h-100">
      <div class="td-muted small fw-bold"><i class="bi bi-eye ms-1"></i><?= h(t('stats_visits')) ?></div>
      <div class="fs-3 fw-bold"><?= h(number_format($visits)) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="cardx p-3 h-100">
      <div class="td-muted small fw-bold"><i class="bi bi-people ms-1"></i><?= h(t('stats_logged_in_today')) ?></div>
      <div class="fs-3 fw-bold"><?= h(number_format($loggedInToday)) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="cardx p-3 h-100">
      <div class="td-muted small fw-bold"><i class="bi bi-trophy ms-1"></i><?= h(t('stats_top_section')) ?></div>
      <div class="fs-5 fw-bold"><?= $topSection !== '' ? h($sectionLabel($topSection)) : '—' ?></div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-lg-6">
    <div class="cardx h-100">
      <div class="card-header fw-bold">
        <i class="bi bi-bar-chart-line text-primary ms-1"></i><?= h(t('stats_sections')) ?>
      </div>
      <div class="cardx-body">
        <?php if ($sections === []): ?>
          <p class="td-muted text-center py-4 mb-0"><?= h(t('stats_empty')) ?></p>
        <?php else: ?>
          <?php foreach ($sections as $key => $hits): ?>
            <?php $pct = (int)round(((int)$hits / $maxSection) * 100); ?>
            <div class="d-flex align-items-center gap-2 mb-2">
              <span class="small fw-bold" style="min-width:9rem;"><?= h($sectionLabel((string)$key)) ?></span>
              <span class="flex-grow-1 rounded" style="background:rgba(127,127,127,.18);height:.7rem;">
                <span class="d-block rounded bg-primary" style="width:<?= $pct ?>%;height:.7rem;"></span>
              </span>
              <span class="small td-muted" dir="ltr"><?= h(number_format((int)$hits)) ?></span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="cardx h-100">
      <div class="card-header fw-bold">
        <i class="bi bi-calendar3 text-primary ms-1"></i><?= h(t('stats_daily')) ?>
      </div>
      <div class="cardx-body">
        <?php if ($logins === 0 && $visits === 0): ?>
          <p class="td-muted text-center py-4 mb-0"><?= h(t('stats_empty')) ?></p>
        <?php else: ?>
          <?php foreach ($daily as $d): ?>
            <?php
              $dLogins = (int)($d['logins'] ?? 0);
              $dVisits = (int)($d['visits'] ?? 0);
              $pct = (int)round((($dLogins + $dVisits) / $maxDaily) * 100);
            ?>
            <div class="d-flex align-items-center gap-2 mb-2">
              <span class="small td-muted" dir="ltr" style="min-width:6.5rem;"><?= h((string)($d['date'] ?? '')) ?></span>
              <span class="flex-grow-1 rounded" style="background:rgba(127,127,127,.18);height:.7rem;">
                <span class="d-block rounded bg-success" style="width:<?= $pct ?>%;height:.7rem;"></span>
              </span>
              <span class="small td-muted text-nowrap">
                <?= h(t('stats_daily_counts', ['logins' => $dLogins, 'visits' => $dVisits])) ?>
              </span>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<p class="td-muted small mt-3 mb-0">
  <i class="bi bi-shield-check ms-1"></i><?= h(t('stats_privacy_note')) ?>
</p>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
