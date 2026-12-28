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
$faultMap  = is_array($data['faultMap'] ?? null) ? $data['faultMap'] : [];
$faultDays = (int)($data['faultDays'] ?? 90);
$faultMax  = 0;
foreach ($faultMap as $faultRow) {
    $faultMax = max($faultMax, (int)($faultRow['ticket_count'] ?? 0));
}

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
    <a href="<?= url('reports/official_form') ?>" class="btn btn-primary" style="border-radius: 12px;">
      <i class="bi bi-plus-lg me-1"></i> <?= t('official_create') ?>
    </a>
  <?php endif; ?>
</div>

<!-- تبويبات: تقارير البلاغات | تقارير رسمية -->
<ul class="nav nav-pills gap-2 mb-3">
  <li class="nav-item">
    <a class="nav-link" href="<?= url('reports/index') ?>">
      <i class="bi bi-ticket-detailed ms-1"></i> <?= t('official_tab_tickets') ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link active" href="<?= url('reports/official') ?>">
      <i class="bi bi-file-earmark-text ms-1"></i> <?= t('official_tab_official') ?>
    </a>
  </li>
</ul>

<?php if (function_exists('flash')) { flash('official_msg'); flash('access_denied'); } ?>

<div class="cardx p-3 mb-4 no-print">
  <form method="GET" action="<?= url('reports/official') ?>" class="row g-2 align-items-end">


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
      <a href="<?= url('reports/official') ?>" class="btn btn-sm btn-light border" style="border-radius: 10px;"><?= t('reports_reset') ?></a>
    </div>
  </form>
</div>

<!-- خريطة الأعطال: أكثر المعامل والقاعات بلاغات -->
<div class="cardx p-3 mb-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h5 class="fw-bold mb-0">
      <i class="bi bi-bar-chart-line text-primary ms-1"></i> <?= t('official_fault_map_title') ?>
    </h5>
    <div class="d-flex flex-wrap gap-1" role="group" aria-label="<?= h(t('official_fault_map_title')) ?>">
      <?php foreach ([30, 90, 180, 365] as $daysOption): ?>
        <?php
          $faultParams = array_filter([
              'q' => $filters['q'] ?? '',
              'type' => $filters['type'] ?? '',
              'date_from' => $filters['date_from'] ?? '',
              'date_to' => $filters['date_to'] ?? '',
              'fault_days' => $daysOption,
          ], fn($v) => $v !== '' && $v !== null);
        ?>
        <a href="<?= h(url('reports/official', $faultParams)) ?>"
           class="btn btn-sm <?= $faultDays === $daysOption ? 'btn-primary' : 'btn-light border' ?>"
           style="border-radius: 10px;">
          <?= h(t('official_fault_map_days', ['days' => $daysOption])) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="form-text mb-3"><?= t('official_fault_map_hint') ?></div>
  <?php if (empty($faultMap)): ?>
    <div class="text-muted small"><?= t('official_fault_map_empty') ?></div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead>
          <tr>
            <th style="width: 3rem;">#</th>
            <th><?= t('official_fault_map_place') ?></th>
            <th><?= t('official_fault_map_campus') ?></th>
            <th style="min-width: 180px;"><?= t('official_fault_map_count') ?></th>
            <th><?= t('official_fault_map_last') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($faultMap as $faultIndex => $faultRow): ?>
            <?php
              $faultCount = (int)($faultRow['ticket_count'] ?? 0);
              $faultWidth = $faultMax > 0 ? max(4, (int)round($faultCount / $faultMax * 100)) : 0;
              $faultType = (string)($faultRow['place_type'] ?? '');
              $isLab = $faultType === 'lab';
              $faultIcon = $isLab ? 'bi-easel2' : ($faultType === 'office' ? 'bi-briefcase' : ($faultType === 'warehouse' ? 'bi-box-seam' : 'bi-door-open'));
              $faultLabelKey = $isLab ? 'official_fault_map_lab' : ($faultType === 'office' ? 'places_type_office' : ($faultType === 'warehouse' ? 'places_type_warehouse' : 'official_fault_map_classroom'));
            ?>
            <tr>
              <td class="text-muted"><?= $faultIndex + 1 ?></td>
              <td class="fw-bold">
                <i class="bi <?= $faultIcon ?> text-primary ms-1" aria-hidden="true"></i>
                <?= h($faultRow['name'] ?? '') ?>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">
                  <?= t($faultLabelKey) ?>
                </span>
              </td>
              <td><?= h(($faultRow['campus'] ?? '') !== '' ? $faultRow['campus'] : '—') ?></td>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <span class="fw-bold" dir="ltr"><?= $faultCount ?></span>
                  <div class="progress flex-grow-1" style="height: 8px;" role="progressbar"
                       aria-valuenow="<?= $faultCount ?>" aria-valuemin="0" aria-valuemax="<?= $faultMax ?>">
                    <div class="progress-bar" style="width: <?= $faultWidth ?>%;"></div>
                  </div>
                </div>
              </td>
              <td class="text-nowrap"><?= h(($faultRow['last_at'] ?? '') !== '' ? $faultRow['last_at'] : '—') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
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
          <th class="no-print"><?= t('official_actions') ?></th>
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
                <a href="<?= url('reports/official_print', ['id' => $reportId]) ?>" target="_blank" rel="noopener" class="fw-bold text-decoration-none">
                  <?= h(renamedTicketSubject((string)($r['subject'] ?? ''))) ?>
                </a>
                <?php if (!empty($r['created_at'])): ?>
                  <div class="small text-muted"><?= t('official_created_at') ?>: <?= h(substr((string)$r['created_at'], 0, 10)) ?></div>
                <?php endif; ?>
                <?php
                  $rowApprovalForm = is_array($r['form_data_list'] ?? null) ? $r['form_data_list'] : [];
                  $rowApprovalState = class_exists('OfficialReport')
                      ? OfficialReport::adminApprovalState($rowApprovalForm) : '';
                ?>
                <?php if ($rowApprovalState === 'pending' || $rowApprovalState === 'rejected'): ?>
                  <div class="small">
                    <span class="badge rounded-pill <?= $rowApprovalState === 'pending' ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger-emphasis' ?>">
                      <?= t($rowApprovalState === 'pending' ? 'signature_approval_pending' : 'signature_approval_rejected_state') ?>
                    </span>
                  </div>
                <?php endif; ?>
              </td>
              <td><span class="badge rounded-pill <?= h($badgeClass) ?>"><?= h($typeLabel) ?></span></td>
              <td><?= h(($r['semester'] ?? '') !== '' ? $r['semester'] : '—') ?></td>
              <td class="text-nowrap"><?= h($period) ?></td>
              <td class="text-center">
                <i class="bi bi-images text-muted ms-1"></i><?= (int)($r['photo_count'] ?? 0) ?>
              </td>
              <td><?= h(($r['creator_name'] ?? '') !== '' ? $r['creator_name'] : '—') ?></td>
              <td class="no-print">
                <div class="d-flex flex-wrap gap-1">
                  <a href="<?= url('reports/official_print', ['id' => $reportId]) ?>" target="_blank" rel="noopener"
                     class="btn btn-sm btn-outline-primary" style="border-radius: 8px;">
                    <i class="bi bi-printer me-1"></i><?= t('official_print') ?>
                  </a>
                  <?php if ($canCreate): ?>
                    <a href="<?= url('reports/official_form', ['id' => $reportId]) ?>"
                       class="btn btn-sm btn-light border" style="border-radius: 8px;">
                      <i class="bi bi-pencil me-1"></i><?= t('official_edit') ?>
                    </a>
                    <form method="POST" action="<?= url('reports/official_duplicate') ?>" class="d-inline">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= $reportId ?>">
                      <button type="submit" class="btn btn-sm btn-light border" style="border-radius: 8px;">
                        <i class="bi bi-files me-1"></i><?= t('official_duplicate') ?>
                      </button>
                    </form>
                    <form method="POST" action="<?= url('reports/official_delete') ?>" class="d-inline"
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
