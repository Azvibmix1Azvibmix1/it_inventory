<?php require_once APPROOT . '/views/layouts/header.php'; ?>
<?php
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$byCampus = $data['by_campus'] ?? [];
$totals = $data['totals'] ?? [];
$filterType = (string)($data['type'] ?? 'all');
$filterCampus = (string)($data['campus'] ?? '');
$filterStatus = (string)($data['status'] ?? 'all');
$filterSummary = t('building_readiness_print_filters', [
    'type' => $filterType === 'all' ? t('building_readiness_all_types') : t('building_readiness_type_' . $filterType),
    'campus' => $filterCampus !== '' ? $filterCampus : t('building_readiness_all_campuses'),
    'status' => $filterStatus === 'all' ? t('building_readiness_all_states') : t('building_readiness_status_' . $filterStatus),
]);
$backParams = array_filter([
    'type' => $filterType !== 'all' ? $filterType : '',
    'campus' => $filterCampus,
    'status' => $filterStatus !== 'all' ? $filterStatus : '',
]);
?>
<div class="page-wrap building-readiness-page building-readiness-print">
  <?php officialPrintHeader(t('building_readiness_title'), 'UJ-RDY-' . date('Ymd'), [t('building_readiness_print_subtitle', ['date' => date('Y-m-d'), 'percent' => (int)($totals['readiness'] ?? 0), 'count' => (int)($totals['buildings'] ?? 0)]), $filterSummary]); ?>
  <div class="page-head no-print">
    <div>
      <h1 class="page-title"><i class="bi bi-buildings text-primary ms-2"></i><?= t('building_readiness_title') ?></h1>
      <div class="page-sub"><?= t('building_readiness_print_subtitle', ['date' => date('Y-m-d'), 'percent' => (int)($totals['readiness'] ?? 0), 'count' => (int)($totals['buildings'] ?? 0)]) ?></div>
      <div class="page-sub"><?= $h($filterSummary) ?></div>
    </div>
    <div class="page-actions no-print d-flex gap-2">
      <a class="btn btn-outline-secondary" href="<?= $h(url('building-readiness/index', $backParams)) ?>"><?= t('building_readiness_back') ?></a>
      <button class="btn btn-primary" type="button" onclick="window.print()"><i class="bi bi-printer ms-1"></i><?= t('building_readiness_print') ?></button>
    </div>
  </div>
  <?php if ($byCampus === []): ?>
    <div class="card"><div class="card-body text-center py-5 fw-bold"><?= t('building_readiness_empty') ?></div></div>
  <?php endif; ?>
  <?php foreach ($byCampus as $campusBlock): ?>
  <section class="building-readiness-campus">
    <div class="building-readiness-campus-head">
      <h2><bdi class="booking-place-bidi"><?= $h($campusBlock['name']) ?></bdi></h2>
      <span class="building-readiness-badge is-<?= $h($campusBlock['status']) ?>"><?= (int)$campusBlock['readiness'] ?>%</span>
    </div>
    <div class="table-responsive">
      <table class="table table-sm align-middle building-readiness-table">
        <thead><tr>
          <th><?= t('building_readiness_building') ?></th>
          <th><?= t('building_readiness_percent') ?></th>
          <th><?= t('building_readiness_state') ?></th>
          <th><?= t('building_readiness_labs') ?></th>
          <th><?= t('building_readiness_classrooms') ?></th>
          <th><?= t('building_readiness_ready_places') ?></th>
          <th><?= t('building_readiness_attention_places') ?></th>
          <?php if (!empty($data['show_tickets'])): ?><th><?= t('building_readiness_open_tickets') ?></th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($campusBlock['buildings'] as $building): ?>
          <tr>
            <td><bdi class="booking-place-bidi"><?= $h($building['name']) ?></bdi></td>
            <td dir="ltr"><?= (int)$building['readiness'] ?>%</td>
            <td><span class="building-readiness-badge is-<?= $h($building['status']) ?>"><?= t('building_readiness_status_' . $building['status']) ?></span></td>
            <td dir="ltr"><?= (int)$building['labs'] ?></td>
            <td dir="ltr"><?= (int)$building['classrooms'] ?></td>
            <td dir="ltr"><?= (int)$building['ready_places'] ?></td>
            <td dir="ltr"><?= (int)$building['attention_places'] ?></td>
            <?php if (!empty($data['show_tickets'])): ?><td dir="ltr"><?= (int)$building['open_tickets'] ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>
  <?php endforeach; ?>
  <p class="small text-muted"><?= t('building_readiness_method') ?></p>
  <?php officialPrintFooter(); ?>
</div>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
