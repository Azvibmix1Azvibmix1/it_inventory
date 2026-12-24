<?php require APPROOT . '/views/layouts/header.php'; ?>
<?php
$groups = is_array($data['groups'] ?? null) ? $data['groups'] : [];
$threshold = (int)($data['threshold'] ?? 3);
$windowDays = (int)($data['window_days'] ?? 90);
$typeLabels = [
    'lab' => t('repeat_fault_type_lab'),
    'classroom' => t('repeat_fault_type_classroom'),
    'warehouse' => t('repeat_fault_type_warehouse'),
    'office' => t('repeat_fault_type_office'),
    'asset' => t('repeat_fault_type_asset'),
];
?>
<ul class="nav nav-pills gap-2 mb-3 no-print">
  <li class="nav-item"><a class="nav-link" href="<?= url('reports/index') ?>"><i class="bi bi-ticket-detailed ms-1"></i><?= t('official_tab_tickets') ?></a></li>
  <li class="nav-item"><a class="nav-link" href="<?= url('reports/official') ?>"><i class="bi bi-file-earmark-text ms-1"></i><?= t('official_tab_official') ?></a></li>
  <?php if (function_exists('can') && can('reports.weekly')): ?><li class="nav-item"><a class="nav-link" href="<?= url('reports/weekly') ?>"><i class="bi bi-calendar-week ms-1"></i><?= t('weekly_report_title') ?></a></li><?php endif; ?>
  <li class="nav-item"><a class="nav-link active" href="<?= url('reports/repeat_faults') ?>"><i class="bi bi-arrow-repeat ms-1"></i><?= t('repeat_fault_title') ?></a></li>
  <?php if (function_exists('can') && can('ratings.view')): ?><li class="nav-item"><a class="nav-link" href="<?= url('surveys/index') ?>"><i class="bi bi-star-half ms-1"></i><?= t('surveys_title') ?></a></li><?php endif; ?>
</ul>

<?php officialPrintHeader(t('repeat_fault_title'), 'UJ-RPT-' . date('Ymd'), [t('repeat_fault_subtitle', ['count' => $threshold, 'days' => $windowDays]), t('repeat_fault_groups_count', ['count' => count($groups)])]); ?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4 no-print">
  <div>
    <h3 class="fw-bold mb-1"><i class="bi bi-arrow-repeat text-warning ms-2"></i><?= t('repeat_fault_title') ?></h3>
    <p class="text-muted small mb-0"><?= t('repeat_fault_subtitle', ['count' => $threshold, 'days' => $windowDays]) ?></p>
  </div>
  <span class="d-flex gap-2 align-items-center"><span class="badgex warn"><i class="bi bi-exclamation-triangle"></i><?= t('repeat_fault_groups_count', ['count' => count($groups)]) ?></span>
  <button type="button" class="btn btn-outline-primary btn-sm" onclick="window.print()"><i class="bi bi-printer ms-1"></i><?= t('official_print') ?></button></span>
</div>

<?php if ($groups === []): ?>
  <div class="cardx p-5 text-center text-muted">
    <i class="bi bi-check2-circle fs-1 d-block mb-2 text-success"></i>
    <?= t('repeat_fault_empty') ?>
  </div>
<?php else: ?>
  <div class="row g-3 repeat-fault-grid">
    <?php foreach ($groups as $group): ?>
      <div class="col-md-6 col-xl-4">
        <article class="cardx p-3 h-100 repeat-fault-card">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
            <span class="badgex warn"><i class="bi bi-arrow-repeat"></i><?= htmlspecialchars($typeLabels[$group['entity_type']] ?? $group['entity_type'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="badgex danger"><?= t('repeat_fault_count_badge', ['count' => (int)$group['ticket_count'], 'days' => $windowDays]) ?></span>
          </div>
          <h5 class="fw-bold mb-2">
            <?php if (!empty($group['url'])): ?>
              <a href="<?= htmlspecialchars($group['url'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($group['name'], ENT_QUOTES, 'UTF-8') ?></a>
            <?php else: ?>
              <?= htmlspecialchars($group['name'], ENT_QUOTES, 'UTF-8') ?>
            <?php endif; ?>
          </h5>
          <div class="small text-muted mb-3">
            <?= t('repeat_fault_open_latest', [
                'open' => (int)$group['open_count'],
                'date' => substr((string)$group['latest_at'], 0, 10),
            ]) ?>
          </div>
          <div class="d-flex flex-wrap gap-1">
            <?php foreach (array_slice($group['ticket_ids'], 0, 12) as $ticketId): ?>
              <a class="btn btn-sm btn-light border" href="<?= url('tickets/show', ['id' => (int)$ticketId]) ?>">
                #<?= (int)$ticketId ?>
              </a>
            <?php endforeach; ?>
          </div>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php officialPrintFooter(); ?>
<?php require APPROOT . '/views/layouts/footer.php'; ?>
