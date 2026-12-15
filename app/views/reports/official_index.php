<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$reports   = $data['reports'] ?? [];
$filters   = $data['filters'] ?? [];
$types     = $data['types'] ?? [];
$canCreate = !empty($data['canCreate']);

$typeBadgeClass = [
    'software' => 'bg-primary-subtle text-primary border border-primary-subtle',
    'systems'  => 'bg-success-subtle text-success border border-success-subtle',
    'parts'    => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
    'custom'   => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
  <h4 class="fw-bold mb-0">
    <i class="bi bi-file-earmark-text text-primary ms-1"></i> <?= t('official_title') ?>
  </h4>
  <?php if ($canCreate): ?>
    <a href="index.php?page=reports/official_form" class="btn btn-primary" style="border-radius: 12px;">
      <i class="bi bi-plus-lg me-1"></i> <?= t('official_create') ?>
    </a>
  <?php endif; ?>
</div>

<!-- تبويبات: تقارير البلاغات | تقارير رسمية -->
<ul class="nav nav-pills gap-2 mb-3">
  <li class="nav-item">
    <a class="nav-link" href="index.php?page=reports/index">
      <i class="bi bi-ticket-detailed ms-1"></i> <?= t('official_tab_tickets') ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link active" href="index.php?page=reports/official">
      <i class="bi bi-file-earmark-text ms-1"></i> <?= t('official_tab_official') ?>
    </a>
  </li>
</ul>

<?php if (function_exists('flash')) { flash('official_msg'); flash('access_denied'); } ?>

<div class="cardx p-3 mb-4">
  <form method="GET" action="index.php" class="row g-2 align-items-end">
    <input type="hidden" name="page" value="reports/official">

    <div class="col-md-3">
      <label class="form-label small fw-bold"><?= t('official_subject') ?></label>
      <input type="text" name="q" class="form-control form-control-sm"
             placeholder="<?= h(t('official_search_placeholder')) ?>"
             value="<?= h($filters['q'] ?? '') ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold"><?= t('official_type') ?></label>
      <select name="type" class="form-select form-select-sm">
        <option value=""><?= t('official_all_types') ?></option>
        <?php foreach ($types as $typeKey => $typeLangKey): ?>
          <option value="<?= h($typeKey) ?>" <?= (($filters['type'] ?? '') === $typeKey) ? 'selected' : '' ?>>
            <?= h(t($typeLangKey)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold"><?= t('reports_date_from') ?></label>
      <input type="date" name="date_from" class="form-control form-control-sm" value="<?= h($filters['date_from'] ?? '') ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold"><?= t('reports_date_to') ?></label>
      <input type="date" name="date_to" class="form-control form-control-sm" value="<?= h($filters['date_to'] ?? '') ?>">
    </div>

    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-primary flex-grow-1" style="border-radius: 10px;">
        <i class="bi bi-funnel me-1"></i> <?= t('reports_filter') ?>
      </button>
      <a href="index.php?page=reports/official" class="btn btn-sm btn-light border" style="border-radius: 10px;"><?= t('reports_reset') ?></a>
    </div>
  </form>
</div>

<div class="cardx p-0 overflow-hidden">
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead>
        <tr>
          <th><?= t('official_subject') ?></th>
          <th><?= t('official_type') ?></th>
          <th><?= t('official_semester') ?></th>
          <th><?= t('official_period') ?></th>
          <th class="text-center"><?= t('official_photos') ?></th>
          <th><?= t('official_creator') ?></th>
          <th><?= t('official_actions') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($reports)): ?>
          <tr>
            <td colspan="7" class="text-center py-5 text-muted">
              <i class="bi bi-file-earmark-text fs-2 d-block mb-2"></i>
              <?= t('official_empty') ?>
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($reports as $reportRow): ?>
            <?php
              $r = (array)$reportRow;
              $reportId = (int)($r['id'] ?? 0);
              $typeKey = (string)($r['type'] ?? '');
              $typeLabel = isset($types[$typeKey]) ? t($types[$typeKey]) : $typeKey;
              $badgeClass = $typeBadgeClass[$typeKey] ?? $typeBadgeClass['custom'];
              $period = '—';
              if (!empty($r['date_from']) && !empty($r['date_to'])) {
                  $period = $r['date_from'] . ' — ' . $r['date_to'];
              } elseif (!empty($r['date_from'])) {
                  $period = (string)$r['date_from'];
              } elseif (!empty($r['date_to'])) {
                  $period = (string)$r['date_to'];
              }
            ?>
            <tr>
              <td>
                <a href="index.php?page=reports/official_print&id=<?= $reportId ?>" target="_blank" rel="noopener" class="fw-bold text-decoration-none">
                  <?= h($r['subject'] ?? '') ?>
                </a>
                <?php if (!empty($r['created_at'])): ?>
                  <div class="small text-muted"><?= t('official_created_at') ?>: <?= h(substr((string)$r['created_at'], 0, 10)) ?></div>
                <?php endif; ?>
              </td>
              <td><span class="badge rounded-pill <?= h($badgeClass) ?>"><?= h($typeLabel) ?></span></td>
              <td><?= h(($r['semester'] ?? '') !== '' ? $r['semester'] : '—') ?></td>
              <td class="text-nowrap"><?= h($period) ?></td>
              <td class="text-center">
                <i class="bi bi-images text-muted ms-1"></i><?= (int)($r['photo_count'] ?? 0) ?>
              </td>
              <td><?= h(($r['creator_name'] ?? '') !== '' ? $r['creator_name'] : '—') ?></td>
              <td>
                <div class="d-flex flex-wrap gap-1">
                  <a href="index.php?page=reports/official_print&id=<?= $reportId ?>" target="_blank" rel="noopener"
                     class="btn btn-sm btn-outline-primary" style="border-radius: 8px;">
                    <i class="bi bi-printer me-1"></i><?= t('official_print') ?>
                  </a>
                  <?php if ($canCreate): ?>
                    <a href="index.php?page=reports/official_form&id=<?= $reportId ?>"
                       class="btn btn-sm btn-light border" style="border-radius: 8px;">
                      <i class="bi bi-pencil me-1"></i><?= t('official_edit') ?>
                    </a>
                    <form method="POST" action="index.php?page=reports/official_duplicate" class="d-inline">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= $reportId ?>">
                      <button type="submit" class="btn btn-sm btn-light border" style="border-radius: 8px;">
                        <i class="bi bi-files me-1"></i><?= t('official_duplicate') ?>
                      </button>
                    </form>
                    <form method="POST" action="index.php?page=reports/official_delete" class="d-inline"
                          onsubmit="return confirm(<?= h(json_encode(t('official_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= $reportId ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger" style="border-radius: 8px;">
                        <i class="bi bi-trash me-1"></i><?= t('official_delete') ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
