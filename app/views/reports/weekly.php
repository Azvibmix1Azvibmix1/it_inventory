<?php require APPROOT . '/views/layouts/header.php'; ?>
<?php
$cur = $data['current']; $old = $data['previous'];
$sat = $data['satisfaction']['current']; $satOld = $data['satisfaction']['previous'];
$use = $data['usage']['current']; $useOld = $data['usage']['previous'];
$printMode = !empty($data['print_mode']);
$esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$delta = function ($now, $before, string $suffix = ''): string {
    if ($now === null || $before === null) return '—';
    $diff = round((float)$now - (float)$before, 1);
    if ($diff == 0) return '0' . $suffix;
    return ($diff > 0 ? '+' : '') . rtrim(rtrim(number_format($diff, 1, '.', ''), '0'), '.') . $suffix;
};
$cards = [
    ['weekly_report_opened', $cur['opened'], $old['opened'], '', 'bi-ticket-detailed'],
    ['weekly_report_closed', $cur['closed'], $old['closed'], '', 'bi-check2-circle'],
    ['weekly_report_delayed', $cur['delayed'], $old['delayed'], '', 'bi-clock-history'],
    ['weekly_report_sla_compliance', $cur['sla_compliance'], $old['sla_compliance'], '%', 'bi-speedometer2'],
    ['weekly_report_satisfaction_avg', $sat['avg'], $satOld['avg'], '', 'bi-star-half'],
    ['weekly_report_usage_confirmed', $use['confirmed'], $useOld['confirmed'], '', 'bi-calendar2-check'],
];
?>
<ul class="nav nav-pills gap-2 mb-3 no-print">
  <li class="nav-item"><a class="nav-link" href="<?= url('reports/index') ?>"><i class="bi bi-ticket-detailed ms-1"></i><?= t('official_tab_tickets') ?></a></li>
  <li class="nav-item"><a class="nav-link" href="<?= url('reports/official') ?>"><i class="bi bi-file-earmark-text ms-1"></i><?= t('official_tab_official') ?></a></li>
  <?php if (function_exists('can') && can('reports.weekly')): ?><li class="nav-item"><a class="nav-link active" href="<?= url('reports/weekly') ?>"><i class="bi bi-calendar-week ms-1"></i><?= t('weekly_report_title') ?></a></li><?php endif; ?>
  <li class="nav-item"><a class="nav-link" href="<?= url('reports/repeat_faults') ?>"><i class="bi bi-arrow-repeat ms-1"></i><?= t('repeat_fault_title') ?></a></li>
  <?php if (function_exists('can') && can('ratings.view')): ?><li class="nav-item"><a class="nav-link" href="<?= url('surveys/index') ?>"><i class="bi bi-star-half ms-1"></i><?= t('surveys_title') ?></a></li><?php endif; ?>
</ul>

<main class="weekly-report<?= $printMode ? ' is-print' : '' ?>">
  <?php officialPrintHeader(t('weekly_report_title'), 'UJ-WKL-' . str_replace('-', '', (string)$data['week_start']), [t('weekly_report_period') . ': ' . $data['week_start'] . ' – ' . $data['week_end'], t('weekly_report_generated', ['date' => $data['generated_at'], 'user' => $data['generated_by']]), t('weekly_report_as_of_now')], $printMode); ?>
  <header class="weekly-report-head no-print">
    <div>
      <h2><i class="bi bi-calendar-week"></i> <?= t('weekly_report_title') ?></h2>
      <p><?= t('weekly_report_subtitle') ?></p>
      <div class="weekly-report-period">
        <strong><?= t('weekly_report_period') ?>:</strong>
        <bdi><?= $esc($data['week_start']) ?></bdi> – <bdi><?= $esc($data['week_end']) ?></bdi>
        <span><?= t('weekly_report_previous_period') ?>: <bdi><?= $esc($data['prev_start']) ?></bdi> – <bdi><?= $esc($data['prev_end']) ?></bdi></span>
      </div>
      <div class="small text-muted"><?= $esc(t('weekly_report_generated', ['date' => $data['generated_at'], 'user' => $data['generated_by']])) ?></div>
      <div class="small text-muted"><?= t('weekly_report_as_of_now') ?></div>
    </div>
    <?php if (!$printMode): ?>
    <div class="weekly-report-actions no-print">
      <form method="GET" action="<?= url('reports/weekly') ?>" class="weekly-report-picker">
        <label for="weeklyStart"><?= t('weekly_report_week_start') ?></label>
        <input id="weeklyStart" type="date" name="week_start" value="<?= $esc($data['week_start']) ?>" class="form-control">
        <button class="btn btn-primary" type="submit"><?= t('weekly_report_show') ?></button>
      </form>
      <?php if (!empty($data['can_export'])): ?>
        <a class="btn btn-outline-primary" target="_blank" rel="noopener" href="<?= url('reports/weekly_print', ['week_start' => $data['week_start']]) ?>"><i class="bi bi-printer"></i> <?= t('weekly_report_print') ?></a>
        <a class="btn btn-outline-success" href="<?= url('reports/weekly_export', ['week_start' => $data['week_start']]) ?>"><i class="bi bi-file-earmark-excel"></i> <?= t('weekly_report_export') ?></a>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </header>

  <section class="weekly-report-cards" aria-label="<?= $esc(t('weekly_report_title')) ?>">
    <?php foreach ($cards as [$label, $now, $before, $suffix, $icon]): ?>
      <article class="weekly-report-card">
        <i class="bi <?= $icon ?>"></i>
        <span><?= t($label) ?></span>
        <strong><?= $now === null ? '—' : $esc($now . $suffix) ?></strong>
        <small><?= t('weekly_report_vs_previous') ?>: <bdi><?= $esc($delta($now, $before, $suffix)) ?></bdi></small>
      </article>
    <?php endforeach; ?>
  </section>

  <section class="weekly-report-section">
    <h3><?= t('weekly_report_metric') ?></h3>
    <div class="table-responsive"><table class="table weekly-report-table">
      <thead><tr><th><?= t('weekly_report_metric') ?></th><th><?= t('weekly_report_current') ?></th><th><?= t('weekly_report_previous') ?></th><th><?= t('weekly_report_vs_previous') ?></th></tr></thead>
      <tbody>
      <?php foreach ([
        ['weekly_report_opened', $cur['opened'], $old['opened'], ''],
        ['weekly_report_closed', $cur['closed'], $old['closed'], ''],
        ['weekly_report_delayed', $cur['delayed'], $old['delayed'], ''],
        ['weekly_report_open_at_end', $cur['open_at_end'], $old['open_at_end'], ''],
        ['weekly_report_sla_compliance', $cur['sla_compliance'], $old['sla_compliance'], '%'],
        ['weekly_report_avg_hours', $cur['avg_hours'], $old['avg_hours'], ''],
      ] as [$label, $now, $before, $suffix]): ?>
        <tr><td><?= t($label) ?></td><td><?= $now === null ? '—' : $esc($now . $suffix) ?></td><td><?= $before === null ? '—' : $esc($before . $suffix) ?></td><td><bdi><?= $esc($delta($now, $before, $suffix)) ?></bdi></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>

  <div class="weekly-report-grid">
    <section class="weekly-report-section">
      <h3><?= t('weekly_report_satisfaction') ?></h3>
      <dl class="weekly-report-list">
        <div><dt><?= t('weekly_report_satisfaction_avg') ?></dt><dd><?= $sat['avg'] === null ? '—' : $esc($sat['avg']) ?> <small>(<?= $esc($delta($sat['avg'], $satOld['avg'])) ?>)</small></dd></div>
        <div><dt><?= t('weekly_report_satisfaction_rate') ?></dt><dd><?= $sat['rate'] === null ? '—' : $esc($sat['rate'] . '%') ?> <small>(<?= $esc($delta($sat['rate'], $satOld['rate'], '%')) ?>)</small></dd></div>
        <div><dt><?= t('weekly_report_satisfaction_count') ?></dt><dd><?= (int)$sat['count'] ?></dd></div>
        <div><dt><?= t('weekly_report_satisfaction_low') ?></dt><dd><?= (int)$sat['low'] ?></dd></div>
      </dl>
    </section>
    <section class="weekly-report-section">
      <h3><?= t('weekly_report_usage') ?></h3>
      <dl class="weekly-report-list">
        <div><dt><?= t('weekly_report_usage_total') ?></dt><dd><?= (int)$use['total'] ?> <small>(<?= $esc($delta($use['total'], $useOld['total'])) ?>)</small></dd></div>
        <div><dt><?= t('weekly_report_usage_confirmed') ?></dt><dd><?= (int)$use['confirmed'] ?></dd></div>
        <div><dt><?= t('weekly_report_usage_pending') ?></dt><dd><?= (int)$use['pending'] ?></dd></div>
        <div><dt><?= t('weekly_report_usage_rejected') ?></dt><dd><?= (int)$use['rejected'] ?> / <?= t('weekly_report_usage_cancelled') ?> <?= (int)$use['cancelled'] ?></dd></div>
        <div><dt><?= t('weekly_report_usage_hours') ?></dt><dd><?= $esc($use['confirmed_hours']) ?></dd></div>
      </dl>
    </section>
    <section class="weekly-report-section">
      <h3><?= t('weekly_report_repeat') ?></h3>
      <dl class="weekly-report-list">
        <div><dt><?= t('weekly_report_repeat_active') ?></dt><dd><?= (int)$data['repeat']['active'] ?><?= !empty($data['repeat']['active_capped']) ? '+' : '' ?></dd></div>
        <div><dt><?= t('weekly_report_repeat_new') ?></dt><dd><?= (int)$data['repeat']['new_latest'] ?></dd></div>
      </dl>
      <?php if ($data['repeat']['groups'] === []): ?><p class="text-muted mb-0"><?= t('weekly_report_repeat_empty') ?></p>
      <?php else: ?><div class="table-responsive"><table class="table weekly-report-table"><thead><tr><th><?= t('weekly_report_repeat_place') ?></th><th><?= t('weekly_report_repeat_count') ?></th><th><?= t('weekly_report_repeat_open') ?></th><th><?= t('weekly_report_repeat_latest') ?></th></tr></thead><tbody>
        <?php foreach ($data['repeat']['groups'] as $group): ?><tr><td><?= $esc($group['name'] ?? '') ?></td><td><?= (int)($group['ticket_count'] ?? 0) ?></td><td><?= (int)($group['open_count'] ?? 0) ?></td><td><bdi><?= $esc(substr((string)($group['latest_at'] ?? ''), 0, 10)) ?></bdi></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </section>
  </div>

  <section class="weekly-report-section">
    <h3><?= t('weekly_report_teams') ?></h3>
    <?php if ($data['teams'] === []): ?><p class="text-muted mb-0"><?= t('weekly_report_teams_empty') ?></p>
    <?php else: ?><div class="table-responsive"><table class="table weekly-report-table">
      <thead><tr><th><?= t('weekly_report_team') ?></th><th><?= t('weekly_report_opened') ?></th><th><?= t('weekly_report_closed') ?></th><th><?= t('weekly_report_delayed') ?></th><th><?= t('weekly_report_sla_compliance') ?></th><th><?= t('weekly_report_avg_hours') ?></th></tr></thead>
      <tbody><?php foreach ($data['teams'] as $team): $c = $team['current']; ?>
        <tr><td><?= $esc($team['label']) ?></td><td><?= (int)$c['opened'] ?></td><td><?= (int)$c['closed'] ?></td><td><?= (int)$c['delayed'] ?></td><td><?= $c['sla_compliance'] === null ? '—' : $esc($c['sla_compliance'] . '%') ?></td><td><?= $c['avg_hours'] === null ? '—' : $esc($c['avg_hours']) ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>

  <section class="weekly-report-section">
    <h3><?= t('weekly_report_readiness') ?> — <?= $data['readiness']['readiness'] === null ? '—' : $esc($data['readiness']['readiness'] . '%') ?></h3>
    <?php if ($data['readiness']['buildings'] === []): ?><p class="text-muted mb-0"><?= t('weekly_report_buildings_empty') ?></p>
    <?php else: ?><div class="table-responsive"><table class="table weekly-report-table">
      <thead><tr><th><?= t('building_readiness_campus') ?></th><th><?= t('building_readiness_building') ?></th><th><?= t('building_readiness_percent') ?></th><th><?= t('building_readiness_state') ?></th><th><?= t('weekly_report_places') ?></th></tr></thead>
      <tbody><?php foreach ($data['readiness']['buildings'] as $building): ?>
        <tr><td><?= $esc($building['campus']) ?></td><td><?= $esc($building['building']) ?></td>
        <td><span class="building-readiness-badge is-<?= $esc($building['status']) ?>"><?= (int)$building['readiness'] ?>%</span></td>
        <td><?= t('building_readiness_status_' . $building['status']) ?></td><td><?= (int)$building['places'] ?></td></tr>
      <?php endforeach; ?></tbody></table></div><?php endif; ?>
  </section>

  <p class="weekly-report-method"><?= t('weekly_report_method') ?></p>
  <?php officialPrintFooter($printMode); ?>
</main>
<?php if ($printMode): ?><script>window.addEventListener('load',function(){setTimeout(function(){window.print();},250);});</script><?php endif; ?>
<?php require APPROOT . '/views/layouts/footer.php'; ?>
