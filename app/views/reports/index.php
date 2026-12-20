<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$filters         = $data['filters'] ?? [];
$summary         = $data['summary'] ?? ['total' => 0, 'open' => 0, 'progress' => 0, 'closed' => 0];
$rows            = $data['rows'] ?? [];
$locations       = $data['locations'] ?? [];
$currentUserName = $_SESSION['user_name'] ?? t('reports_system_user');
$reportRef       = 'UJ-TKT-' . date('Ymd');

$exportUrl = url('reports/export', array_filter($filters));
$printUrl  = url('reports/print', array_filter($filters, fn($v) => is_scalar($v) && $v !== ''));

$periodLabel = t('reports_period_all');
if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
    $periodLabel = t('reports_period_range', ['from' => $filters['date_from'], 'to' => $filters['date_to']]);
} elseif (!empty($filters['date_from'])) {
    $periodLabel = t('reports_period_from', ['from' => $filters['date_from']]);
} elseif (!empty($filters['date_to'])) {
    $periodLabel = t('reports_period_to', ['to' => $filters['date_to']]);
}
?>

<style>
  .official-sheet {
    border-radius: 18px;
    padding: 2rem;
  }
  .official-header {
    border-bottom: 2px solid var(--border, #cbd5e1);
    padding-bottom: 1.25rem;
    margin-bottom: 1.5rem;
  }
  .official-stat-box {
    border: 1px solid var(--border, #e2e8f0);
    border-radius: 12px;
    padding: 0.9rem 1rem;
    text-align: center;
    background: var(--surface-sub, rgba(255,255,255,0.03));
  }
  @media print {
    html, html[data-theme="dark"], body {
      background: #ffffff !important;
      color: #000000 !important;
    }
    .app-rail, .app-panel, .app-topbar, .app-footer, .topbar-user-chip, .no-print {
      display: none !important;
    }
    .app-content {
      margin: 0 !important;
      padding: 0 !important;
    }
    .official-sheet {
      border: none !important;
      box-shadow: none !important;
      padding: 0 !important;
      background: #ffffff !important;
      color: #000000 !important;
    }
    .official-stat-box {
      border: 1px solid #999999 !important;
      background: #f8fafc !important;
      color: #000000 !important;
    }
    .table, .table th, .table td {
      color: #000000 !important;
      border-color: #999999 !important;
      background: #ffffff !important;
    }
  }
</style>

<!-- تبويبات: تقارير البلاغات | تقارير رسمية -->
<ul class="nav nav-pills gap-2 mb-3 no-print">
  <li class="nav-item">
    <a class="nav-link active" href="<?= url('reports/index') ?>">
      <i class="bi bi-ticket-detailed ms-1"></i> <?= t('official_tab_tickets') ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link" href="<?= url('reports/official') ?>">
      <i class="bi bi-file-earmark-text ms-1"></i> <?= t('official_tab_official') ?>
    </a>
  </li>
</ul>

<!-- شريط الأدوات والفلاتر (يختفي عند الطباعة) -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3 no-print">
  <div class="d-flex align-items-center gap-2">
    <a href="<?= url('tickets/index') ?>" class="btn btn-light border" style="border-radius: 12px;">
      <i class="bi bi-arrow-right me-1"></i> <?= t('reports_back_tickets') ?>
    </a>
    <h4 class="fw-bold mb-0"><?= t('reports_title') ?></h4>
  </div>

  <div class="d-flex flex-wrap gap-2">
    <?php if (function_exists('can') && can('reports.export')): ?>
    <a href="<?= htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-success" style="border-radius: 12px;">
      <i class="bi bi-file-earmark-excel me-1"></i> <?= t('reports_export_excel') ?>
    </a>
    <a href="<?= htmlspecialchars($printUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-primary" style="border-radius: 12px;">
      <i class="bi bi-printer me-1"></i> <?= t('reports_print') ?>
    </a>
    <?php endif; ?>
  </div>
</div>

<div class="cardx p-3 mb-4 no-print">
  <form method="GET" action="<?= url('reports/index') ?>" class="row g-2 align-items-end">


    <div class="col-md-3">
      <label class="form-label small fw-bold"><?= t('reports_location') ?></label>
      <select name="location_id" class="form-select form-select-sm">
        <option value=""><?= t('reports_all_locations') ?></option>
        <?php foreach ($locations as $loc): ?>
          <option value="<?= (int)$loc->id ?>" <?= ((string)($filters['location_id'] ?? '') === (string)$loc->id) ? 'selected' : '' ?>>
            <?= htmlspecialchars((string)$loc->label, ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold"><?= t('reports_status') ?></label>
      <select name="status" class="form-select form-select-sm">
        <option value=""><?= t('reports_all') ?></option>
        <option value="open" <?= (($filters['status'] ?? '') === 'open') ? 'selected' : '' ?>><?= t('reports_status_open') ?></option>
        <option value="in_progress" <?= (($filters['status'] ?? '') === 'in_progress') ? 'selected' : '' ?>><?= t('reports_status_progress') ?></option>
        <option value="closed" <?= (($filters['status'] ?? '') === 'closed') ? 'selected' : '' ?>><?= t('reports_status_closed_filter') ?></option>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold"><?= t('reports_date_from') ?></label>
      <input type="date" name="date_from" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($filters['date_from'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold"><?= t('reports_date_to') ?></label>
      <input type="date" name="date_to" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($filters['date_to'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-primary flex-grow-1" style="border-radius: 10px;">
        <i class="bi bi-funnel me-1"></i> <?= t('reports_filter') ?>
      </button>
      <a href="<?= url('reports/index') ?>" class="btn btn-sm btn-light border" style="border-radius: 10px;"><?= t('reports_reset') ?></a>
    </div>
  </form>
</div>

<!-- ورقة التقرير الرسمي -->
<div class="cardx official-sheet">

  <!-- الترويسة الرسمية -->
  <div class="official-header">
    <div class="row align-items-center g-3">
      <div class="col-md-5">
        <?php $reportLogoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null; ?>
        <?php if ($reportLogoUrl) { ?>
          <img src="<?= htmlspecialchars($reportLogoUrl, ENT_QUOTES, 'UTF-8') ?>"
               alt="<?= htmlspecialchars(function_exists('siteName') ? siteName() : '', ENT_QUOTES, 'UTF-8') ?>"
               style="max-height:56px;max-width:160px;object-fit:contain;" class="mb-2">
        <?php } ?>
        <div class="small text-muted fw-bold"><?= t('reports_kingdom') ?></div>
        <div class="fs-5 fw-black"><?= t('reports_university') ?></div>
        <div class="small text-muted"><?= htmlspecialchars(function_exists('orgName') ? orgName() : t('reports_department'), ENT_QUOTES, 'UTF-8') ?></div>
      </div>

      <div class="col-md-3 text-md-center">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill">
          <?= t('reports_official_badge') ?>
        </span>
      </div>

      <div class="col-md-4 text-md-start small">
        <div><strong><?= t('reports_reference') ?></strong> <?= htmlspecialchars($reportRef, ENT_QUOTES, 'UTF-8') ?></div>
        <div><strong><?= t('reports_issue_date') ?></strong> <?= date('Y-m-d H:i') ?></div>
        <div><strong><?= t('reports_period') ?></strong> <?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?></div>
        <div><strong><?= t('reports_prepared_by_label') ?></strong> <?= htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </div>
  </div>

  <!-- ملخص إحصائيات التذاكر -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_total') ?></div>
        <div class="fs-4 fw-black mt-1"><?= (int)$summary['total'] ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_open_tickets') ?></div>
        <div class="fs-4 fw-black text-danger mt-1"><?= (int)$summary['open'] ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_status_progress') ?></div>
        <div class="fs-4 fw-black text-warning mt-1"><?= (int)$summary['progress'] ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_resolved_closed') ?></div>
        <div class="fs-4 fw-black text-success mt-1"><?= (int)$summary['closed'] ?></div>
      </div>
    </div>
  </div>

  <!-- الجدول الرسمي للتذاكر -->
  <div class="table-responsive">
    <table class="table table-bordered align-middle mb-0">
      <thead>
        <tr>
          <th style="width: 90px;"><?= t('reports_ticket_no') ?></th>
          <th><?= t('reports_subject') ?></th>
          <th><?= t('reports_location') ?></th>
          <th><?= t('reports_creator') ?></th>
          <th style="width: 100px;"><?= t('reports_priority') ?></th>
          <th style="width: 120px;"><?= t('reports_status') ?></th>
          <th style="width: 120px;"><?= t('reports_ticket_date') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="7" class="text-center py-4 text-muted"><?= t('reports_empty') ?></td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-bold"><?= htmlspecialchars((string)$r['id'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['subject'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['location'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['creator'], ENT_QUOTES, 'UTF-8') ?></td>
              <?php
                $prioMap = ['حرجة' => 'reports_priority_critical', 'عاجلة' => 'reports_priority_urgent', 'عالية' => 'reports_priority_high', 'متوسطة' => 'reports_priority_medium', 'منخفضة' => 'reports_priority_low', 'critical' => 'reports_priority_critical', 'urgent' => 'reports_priority_urgent', 'high' => 'reports_priority_high', 'medium' => 'reports_priority_medium', 'low' => 'reports_priority_low'];
                $statMap = ['مفتوحة' => 'reports_status_open', 'جديدة' => 'reports_status_new', 'قيد المعالجة' => 'reports_status_progress', 'جاري الشغل عليها' => 'reports_status_progress', 'تم الحل' => 'reports_status_resolved', 'انحلّت' => 'reports_status_resolved', 'مغلقة' => 'reports_status_closed', 'مقفلة' => 'reports_status_closed', 'open' => 'reports_status_open', 'new' => 'reports_status_new', 'in progress' => 'reports_status_progress', 'in_progress' => 'reports_status_progress', 'resolved' => 'reports_status_resolved', 'closed' => 'reports_status_closed', 'escalated' => 'tickets_status_escalated', 'مصعّدة' => 'tickets_status_escalated', 'مصعّد لقسم ثاني' => 'tickets_status_escalated', 'مصعدة' => 'tickets_status_escalated'];
                $prioKey = $prioMap[mb_strtolower(trim((string)$r['priority']))] ?? null;
                $statKey = $statMap[mb_strtolower(trim((string)$r['status']))] ?? null;
              ?>
              <td><?= htmlspecialchars($prioKey ? t($prioKey) : (string)$r['priority'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($statKey ? t($statKey) : (string)$r['status'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['date'], ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- تذييل الاعتماد والتوقيعات الرسمية -->
  <div class="row text-center mt-5 pt-4 border-top">
    <div class="col-4">
      <div class="fw-bold mb-1"><?= t('reports_prepared_by') ?></div>
      <div class="small text-muted mb-4"><?= htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8') ?></div>
      <div>....................................</div>
    </div>
    <div class="col-4">
      <div class="fw-bold mb-1"><?= t('reports_supervisor') ?></div>
      <div class="small text-muted mb-4"><?= t('reports_support_dept') ?></div>
      <div>....................................</div>
    </div>
    <div class="col-4">
      <div class="fw-bold mb-1"><?= t('reports_approval') ?></div>
      <div class="small text-muted mb-4"><?= t('reports_assets_admin') ?></div>
      <div>....................................</div>
    </div>
  </div>

</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>