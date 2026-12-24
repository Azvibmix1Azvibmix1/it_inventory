<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$filters         = is_array($data['filters'] ?? null) ? $data['filters'] : [];
$summary         = $data['summary'] ?? ['total' => 0, 'open' => 0, 'progress' => 0, 'closed' => 0];
$rows            = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$locations       = is_array($data['locations'] ?? null) ? $data['locations'] : [];
$assignees       = is_array($data['assignees'] ?? null) ? $data['assignees'] : [];
$departments     = is_array($data['departments'] ?? null) ? $data['departments'] : [];
$currentUserName = $_SESSION['user_name'] ?? t('reports_system_user');
$reportRef       = 'UJ-TKT-' . date('Ymd');

$canExport = array_key_exists('canExport', $data)
    ? (bool)$data['canExport']
    : (function_exists('can') && can('reports.export'));
$canCreateOfficial = array_key_exists('canCreateOfficial', $data)
    ? (bool)$data['canCreateOfficial']
    : (function_exists('can') && can('reports.create'));

// الفلاتر المعروفة فقط: تُستخدم بالروابط وبحقول نموذج التقرير الرسمي المخفية
$filterKeys = ['location_id', 'status', 'priority', 'department', 'assigned_to', 'date_from', 'date_to', 'q'];
$filterValues = [];
foreach ($filterKeys as $filterKey) {
    $filterValues[$filterKey] = is_scalar($filters[$filterKey] ?? null)
        ? (string)$filters[$filterKey] : '';
}
$linkFilters = array_filter($filterValues, fn($v) => $v !== '');

// التحديد الأولي (من الرابط/الخادم): selectedIds أو filters[selected_ids]
$rawSelected = $data['selectedIds'] ?? ($filters['selected_ids'] ?? []);
if (is_string($rawSelected)) {
    $rawSelected = preg_split('/[,\s]+/', $rawSelected) ?: [];
}
$selectedIds = array_values(array_unique(array_filter(
    array_map('intval', (array)$rawSelected),
    fn($v) => $v > 0
)));

// الطباعة وExcel بـPOST: تحديد آلاف البلاغات بالرابط كان يفشل 414

$periodLabel = t('reports_period_all');
if ($filterValues['date_from'] !== '' && $filterValues['date_to'] !== '') {
    $periodLabel = t('reports_period_range', ['from' => $filterValues['date_from'], 'to' => $filterValues['date_to']]);
} elseif ($filterValues['date_from'] !== '') {
    $periodLabel = t('reports_period_from', ['from' => $filterValues['date_from']]);
} elseif ($filterValues['date_to'] !== '') {
    $periodLabel = t('reports_period_to', ['to' => $filterValues['date_to']]);
}

// قراءة حقل من صف (مصفوفة أو كائن) مع بدائل للأسماء القديمة
$rowField = function ($row, array $keys, $default = '') {
    foreach ($keys as $key) {
        $value = is_array($row) ? ($row[$key] ?? null)
            : (is_object($row) ? ($row->$key ?? null) : null);
        if ($value !== null && $value !== '') {
            return $value;
        }
    }
    return $default;
};

// اسم الفريق للعرض فقط: القيم المخزّنة ما تتغير، بس «قسم القاعات/المعامل»
// تنعرض «فريق القاعات/المعامل» حتى لو جت من إعدادات قديمة
$departmentDisplay = function (string $code, string $label): string {
    $label = trim($label);
    if (($label === '' || $label === trim($code)) && function_exists('ticketDepartmentLabel')) {
        $label = ticketDepartmentLabel($code);
    }
    // الاسم المخصص يبقى؛ التبديل للافتراضي القديم بس
    if (function_exists('renamedTicketDepartmentLabel')) {
        return renamedTicketDepartmentLabel($code, $label, function_exists('currentLang') ? currentLang() : 'ar');
    }
    return $label;
};

$prioMap = ['عالية جداً' => 'reports_priority_critical', 'عالية جدا' => 'reports_priority_critical', 'very high' => 'reports_priority_critical', 'حرجة' => 'reports_priority_critical', 'عاجلة' => 'reports_priority_urgent', 'عالية' => 'reports_priority_high', 'متوسطة' => 'reports_priority_medium', 'منخفضة' => 'reports_priority_low', 'critical' => 'reports_priority_critical', 'urgent' => 'reports_priority_urgent', 'high' => 'reports_priority_high', 'medium' => 'reports_priority_medium', 'normal' => 'reports_priority_medium', 'low' => 'reports_priority_low'];
$statMap = ['مفتوحة' => 'reports_status_open', 'جديدة' => 'reports_status_new', 'قيد المعالجة' => 'reports_status_progress', 'جاري الشغل عليها' => 'reports_status_progress', 'تم الحل' => 'reports_status_resolved', 'انحلّت' => 'reports_status_resolved', 'مغلقة' => 'reports_status_closed', 'مقفلة' => 'reports_status_closed', 'open' => 'reports_status_open', 'new' => 'reports_status_new', 'in progress' => 'reports_status_progress', 'in_progress' => 'reports_status_progress', 'resolved' => 'reports_status_resolved', 'closed' => 'reports_status_closed', 'escalated' => 'tickets_status_escalated', 'مصعّدة' => 'tickets_status_escalated', 'مصعّد لقسم ثاني' => 'tickets_status_escalated', 'مصعّد إلى قسم آخر' => 'tickets_status_escalated', 'مصعدة' => 'tickets_status_escalated', 'محال' => 'tickets_status_escalated', 'محالة' => 'tickets_status_escalated', 'محال إلى قسم آخر' => 'tickets_status_escalated'];

// سلة الحالة لحساب الملخص بالجافاسكربت: open تشمل قيد المعالجة والمصعّد
$statusBucket = function (string $status): string {
    $key = mb_strtolower(trim($status));
    if (in_array($key, ['closed', 'resolved', 'مقفلة', 'مغلقة', 'انحلّت', 'تم الحل'], true)) {
        return 'closed';
    }
    if (in_array($key, ['in progress', 'in_progress', 'progress', 'قيد المعالجة', 'جاري الشغل عليها'], true)) {
        return 'progress';
    }
    return 'open';
};

$moreFiltersActive = $filterValues['assigned_to'] !== ''
    || $filterValues['department'] !== ''
    || $filterValues['date_from'] !== ''
    || $filterValues['date_to'] !== '';
$esc = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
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
  .reports-table { min-width: 1020px; }
  .reports-check-col { width: 44px; text-align: center; }
  .reports-check-col .form-check-input { width: 1.15rem; height: 1.15rem; cursor: pointer; }
  .reports-selection-bar {
    position: sticky;
    bottom: 12px;
    z-index: 20;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.14);
  }
  .reports-more-filters > summary {
    cursor: pointer;
    font-weight: 700;
    font-size: 0.875rem;
    padding: 0.35rem 0;
  }
  @media (max-width: 767.98px) {
    .official-sheet { padding: 1rem; }
    .reports-selection-bar { bottom: 8px; }
    .reports-selection-bar .btn { flex: 1 1 100%; }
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
    .reports-table { min-width: 0; font-size: 10pt; }
    /* لو فيه تحديد، الطباعة من هالصفحة تعرض المحددة بس مثل الملخص */
    .official-sheet[data-has-selection="1"] tbody tr[data-report-row]:not(.is-selected) {
      display: none !important;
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
  <?php if (function_exists('can') && can('reports.weekly')): ?><li class="nav-item"><a class="nav-link" href="<?= url('reports/weekly') ?>"><i class="bi bi-calendar-week ms-1"></i><?= t('weekly_report_title') ?></a></li><?php endif; ?>
  <li class="nav-item">
    <a class="nav-link" href="<?= url('reports/repeat_faults') ?>">
      <i class="bi bi-arrow-repeat ms-1"></i> <?= t('repeat_fault_title') ?>
    </a>
  </li>
  <?php if (function_exists('can') && can('ratings.view')): ?><li class="nav-item">
    <a class="nav-link" href="<?= url('surveys/index') ?>">
      <i class="bi bi-star-half ms-1"></i> <?= t('surveys_title') ?>
    </a>
  </li><?php endif; ?>
</ul>

<div class="no-print"><?php if (function_exists('flash')) { flash('reports_msg'); flash('access_denied'); } ?></div>

<!-- شريط الأدوات (يختفي عند الطباعة) -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3 no-print">
  <div class="d-flex align-items-center gap-2">
    <a href="<?= url('tickets/index') ?>" class="btn btn-light border" style="border-radius: 12px;">
      <i class="bi bi-arrow-right me-1"></i> <?= t('reports_back_tickets') ?>
    </a>
    <h4 class="fw-bold mb-0"><?= t('reports_title') ?></h4>
  </div>

  <?php if ($canExport): ?>
  <div class="d-flex flex-wrap gap-2">
    <?php foreach ([
        ['reports/export', 'reportsExportForm', 'btn-outline-success', 'bi-file-earmark-excel', 'reports_export_excel', ''],
        ['reports/print', 'reportsPrintForm', 'btn-primary', 'bi-printer', 'reports_print', ' target="_blank" rel="noopener"'],
    ] as [$formAction, $formId, $formClass, $formIcon, $formLabel, $formTarget]): ?>
    <form method="POST" action="<?= url($formAction) ?>" id="<?= $formId ?>" class="m-0"<?= $formTarget ?>>
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <?php foreach ($filterKeys as $filterKey): ?>
        <input type="hidden" name="<?= $esc($filterKey) ?>" value="<?= $esc($filterValues[$filterKey]) ?>">
      <?php endforeach; ?>
      <input type="hidden" class="reports-selected-input" name="selected_ids"
             value="<?= $esc(implode(',', $selectedIds)) ?>">
      <button type="submit" class="btn <?= $formClass ?>" style="border-radius: 12px;">
        <i class="bi <?= $formIcon ?> me-1"></i> <?= t($formLabel) ?>
      </button>
    </form>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<!-- الفلاتر: الأساسي واضح، والباقي مطوي -->
<div class="cardx p-3 mb-3 no-print">
  <form method="GET" action="<?= url('reports/index') ?>">
    <div class="row g-2 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label small fw-bold" for="reportsFilterQ"><?= t('reports_search') ?></label>
        <input type="search" id="reportsFilterQ" name="q" class="form-control form-control-sm"
               value="<?= $esc($filterValues['q']) ?>"
               placeholder="<?= $esc(t('reports_search_placeholder')) ?>" autocomplete="off">
      </div>

      <div class="col-12 col-md-3">
        <label class="form-label small fw-bold" for="reportsFilterLocation"><?= t('reports_location') ?></label>
        <select id="reportsFilterLocation" name="location_id" class="form-select form-select-sm">
          <option value=""><?= t('reports_all_locations') ?></option>
          <?php foreach ($locations as $loc): ?>
            <?php $locId = (string)$rowField($loc, ['id']); $locLabel = (string)$rowField($loc, ['label', 'name', 'name_ar']); ?>
            <?php if ($locId === '') { continue; } ?>
            <option value="<?= $esc($locId) ?>" <?= $filterValues['location_id'] === $locId ? 'selected' : '' ?>>
              <?= $esc($locLabel) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-6 col-md-2">
        <label class="form-label small fw-bold" for="reportsFilterStatus"><?= t('reports_status') ?></label>
        <select id="reportsFilterStatus" name="status" class="form-select form-select-sm">
          <option value=""><?= t('reports_all') ?></option>
          <option value="open" <?= $filterValues['status'] === 'open' ? 'selected' : '' ?>><?= t('reports_status_open') ?></option>
          <option value="in_progress" <?= $filterValues['status'] === 'in_progress' ? 'selected' : '' ?>><?= t('reports_status_progress') ?></option>
          <option value="closed" <?= $filterValues['status'] === 'closed' ? 'selected' : '' ?>><?= t('reports_status_closed_filter') ?></option>
        </select>
      </div>

      <div class="col-6 col-md-3">
        <label class="form-label small fw-bold" for="reportsFilterPriority"><?= t('reports_priority') ?></label>
        <select id="reportsFilterPriority" name="priority" class="form-select form-select-sm">
          <option value=""><?= t('reports_all_priorities') ?></option>
          <?php foreach (['Critical' => 'reports_priority_critical', 'High' => 'reports_priority_high', 'Medium' => 'reports_priority_medium', 'Low' => 'reports_priority_low'] as $prioValue => $prioLabelKey): ?>
            <option value="<?= $esc($prioValue) ?>" <?= strcasecmp($filterValues['priority'], $prioValue) === 0 ? 'selected' : '' ?>><?= t($prioLabelKey) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <details class="reports-more-filters mt-2" <?= $moreFiltersActive ? 'open' : '' ?>>
      <summary><?= t('reports_more_filters') ?></summary>
      <div class="row g-2 align-items-end pt-1">
        <div class="col-12 col-md-3">
          <label class="form-label small fw-bold" for="reportsFilterAssignee"><?= t('reports_assignee') ?></label>
          <select id="reportsFilterAssignee" name="assigned_to" class="form-select form-select-sm">
            <option value=""><?= t('reports_all_assignees') ?></option>
            <?php foreach ($assignees as $assignee): ?>
              <?php $assigneeId = (string)$rowField($assignee, ['id']); $assigneeName = (string)$rowField($assignee, ['name', 'full_name']); ?>
              <?php if ($assigneeId === '') { continue; } ?>
              <option value="<?= $esc($assigneeId) ?>" <?= $filterValues['assigned_to'] === $assigneeId ? 'selected' : '' ?>>
                <?= $esc($assigneeName !== '' ? $assigneeName : $assigneeId) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-12 col-md-3">
          <label class="form-label small fw-bold" for="reportsFilterDepartment"><?= t('reports_department_col') ?></label>
          <select id="reportsFilterDepartment" name="department" class="form-select form-select-sm">
            <option value=""><?= t('reports_all_departments') ?></option>
            <?php foreach ($departments as $department): ?>
              <?php
                $deptCode = (string)$rowField($department, ['code', 'value', 'id']);
                $deptLabel = (string)$rowField($department, ['label', 'name', 'name_ar'], $deptCode);
                if ($deptCode === '') { continue; }
              ?>
              <option value="<?= $esc($deptCode) ?>" <?= $filterValues['department'] === $deptCode ? 'selected' : '' ?>>
                <?= $esc($departmentDisplay($deptCode, $deptLabel)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-6 col-md-3">
          <label class="form-label small fw-bold" for="reportsFilterFrom"><?= t('reports_date_from') ?></label>
          <input type="date" id="reportsFilterFrom" name="date_from" class="form-control form-control-sm" value="<?= $esc($filterValues['date_from']) ?>">
        </div>

        <div class="col-6 col-md-3">
          <label class="form-label small fw-bold" for="reportsFilterTo"><?= t('reports_date_to') ?></label>
          <input type="date" id="reportsFilterTo" name="date_to" class="form-control form-control-sm" value="<?= $esc($filterValues['date_to']) ?>">
        </div>
      </div>
    </details>

    <div class="d-flex flex-wrap gap-2 mt-3">
      <button type="submit" class="btn btn-sm btn-primary" style="border-radius: 10px;">
        <i class="bi bi-funnel me-1"></i> <?= t('reports_filter') ?>
      </button>
      <a href="<?= url('reports/index') ?>" class="btn btn-sm btn-light border" style="border-radius: 10px;"><?= t('reports_reset') ?></a>
    </div>
  </form>
</div>

<!-- شريط التحديد: العدد + زر التقرير الرسمي الوحيد -->
<div class="cardx p-3 mb-3 no-print reports-selection-bar" id="reportsSelectionBar">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div style="min-width: 0;">
      <div class="fw-bold" id="reportsSelectedCount" aria-live="polite"></div>
      <div class="small text-muted" id="reportsSelectionHint"></div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <button type="button" class="btn btn-sm btn-light border" id="reportsClearSelection" style="border-radius: 10px;" hidden>
        <?= t('reports_clear_selection') ?>
      </button>
      <?php if ($canCreateOfficial): ?>
      <form method="POST" action="<?= url('reports/official_from_tickets') ?>" id="reportsOfficialForm" class="m-0">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <?php foreach ($filterKeys as $filterKey): ?>
          <input type="hidden" name="<?= $esc($filterKey) ?>" value="<?= $esc($filterValues[$filterKey]) ?>">
        <?php endforeach; ?>
        <input type="hidden" id="reportsOfficialSelectedInputs" name="selected_ids"
               value="<?= $esc(implode(',', $selectedIds)) ?>">
        <button type="submit" class="btn btn-sm btn-success" id="reportsOfficialBtn" style="border-radius: 10px;">
          <i class="bi bi-file-earmark-text me-1"></i><span id="reportsOfficialBtnLabel"></span>
        </button>
      </form>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- ورقة التقرير الرسمي -->
<div class="cardx official-sheet" id="reportsSheet" data-has-selection="<?= $selectedIds !== [] ? '1' : '0' ?>">

  <!-- الترويسة الرسمية -->
  <div class="official-header">
    <div class="row align-items-center g-3">
      <div class="col-md-5">
        <?php $reportLogoUrl = function_exists('siteLogoUrl') ? siteLogoUrl() : null; ?>
        <?php if ($reportLogoUrl) { ?>
          <img src="<?= $esc($reportLogoUrl) ?>"
               alt="<?= $esc(function_exists('siteName') ? siteName() : '') ?>"
               style="max-height:56px;max-width:160px;object-fit:contain;" class="mb-2">
        <?php } ?>
        <div class="small text-muted fw-bold"><?= t('reports_kingdom') ?></div>
        <div class="fs-5 fw-black"><?= t('reports_university') ?></div>
        <div class="small text-muted"><?= $esc(function_exists('orgName') ? orgName() : t('reports_department')) ?></div>
      </div>

      <div class="col-md-3 text-md-center">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill">
          <?= t('reports_official_badge') ?>
        </span>
      </div>

      <div class="col-md-4 text-md-start small">
        <div><strong><?= t('reports_reference') ?></strong> <?= $esc($reportRef) ?></div>
        <div><strong><?= t('reports_issue_date') ?></strong> <?= date('Y-m-d H:i') ?></div>
        <div><strong><?= t('reports_period') ?></strong> <?= $esc($periodLabel) ?></div>
        <div><strong><?= t('reports_prepared_by_label') ?></strong> <?= $esc($currentUserName) ?></div>
      </div>
    </div>
  </div>

  <!-- ملخص إحصائيات البلاغات: يتحدث مع التحديد -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_total') ?></div>
        <div class="fs-4 fw-black mt-1" data-report-summary="total"><?= (int)($summary['total'] ?? 0) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_open_tickets') ?></div>
        <div class="fs-4 fw-black text-danger mt-1" data-report-summary="open"><?= (int)($summary['open'] ?? 0) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_status_progress') ?></div>
        <div class="fs-4 fw-black text-warning mt-1" data-report-summary="progress"><?= (int)($summary['progress'] ?? 0) ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted"><?= t('reports_resolved_closed') ?></div>
        <div class="fs-4 fw-black text-success mt-1" data-report-summary="closed"><?= (int)($summary['closed'] ?? 0) ?></div>
      </div>
    </div>
  </div>

  <!-- جدول البلاغات -->
  <div class="table-responsive">
    <table class="table table-bordered align-middle mb-0 reports-table">
      <thead>
        <tr>
          <th class="reports-check-col no-print">
            <input type="checkbox" class="form-check-input" id="reportsSelectAll"
                   aria-label="<?= $esc(t('reports_select_all_filtered')) ?>"
                   title="<?= $esc(t('reports_select_all_filtered')) ?>">
          </th>
          <th style="width: 90px;"><?= t('reports_ticket_no') ?></th>
          <th><?= t('reports_subject') ?></th>
          <th><?= t('reports_location') ?></th>
          <th><?= t('reports_creator') ?></th>
          <th><?= t('reports_assignee') ?></th>
          <th><?= t('reports_department_col') ?></th>
          <th style="width: 100px;"><?= t('reports_priority') ?></th>
          <th style="width: 120px;"><?= t('reports_status') ?></th>
          <th style="width: 120px;"><?= t('reports_ticket_date') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="10" class="text-center py-4 text-muted"><?= t('reports_empty') ?></td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <?php
              $ticketId = (int)preg_replace('/\D+/', '', (string)$rowField($r, ['ticket_id', 'id'], '0'));
              // الرقم القديم كان «#id»؛ الجديد ticket_no كما هو
              $ticketNo = (string)$rowField($r, ['ticket_no'], $ticketId > 0 ? (string)$ticketId : '');
              $subject = (string)$rowField($r, ['subject', 'title'], '—');
              $placeText = (string)$rowField($r, ['places_text', 'location'], '—');
              $creator = (string)$rowField($r, ['creator'], '—');
              $assigneeName = trim((string)$rowField($r, ['assignee'], ''));
              $deptCode = (string)$rowField($r, ['department'], '');
              $deptLabel = (string)$rowField($r, ['department_label'], $deptCode);
              $deptText = $departmentDisplay($deptCode, $deptLabel);
              $priorityRaw = (string)$rowField($r, ['priority_raw', 'priority'], '');
              $statusRaw = (string)$rowField($r, ['status_raw', 'status'], '');
              $prioKey = $prioMap[mb_strtolower(trim($priorityRaw))] ?? null;
              $statKey = $statMap[mb_strtolower(trim($statusRaw))] ?? null;
              $isChecked = $ticketId > 0 && in_array($ticketId, $selectedIds, true);
            ?>
            <tr data-report-row data-status-bucket="<?= $esc($statusBucket($statusRaw)) ?>"
                class="<?= $isChecked ? 'is-selected' : '' ?>">
              <td class="reports-check-col no-print">
                <?php if ($ticketId > 0): ?>
                <input type="checkbox" class="form-check-input report-ticket-check"
                       value="<?= $ticketId ?>" <?= $isChecked ? 'checked' : '' ?>
                       aria-label="<?= $esc(t('reports_select_ticket', ['no' => $ticketNo])) ?>">
                <?php endif; ?>
              </td>
              <td class="fw-bold"><?= $esc($ticketNo) ?></td>
              <td><?= $esc($subject) ?></td>
              <td><?= $esc($placeText) ?></td>
              <td><?= $esc($creator) ?></td>
              <td><?= $esc($assigneeName !== '' ? $assigneeName : t('reports_unassigned')) ?></td>
              <td><?= $esc($deptText !== '' ? $deptText : '—') ?></td>
              <td><?= $esc($prioKey ? t($prioKey) : $priorityRaw) ?></td>
              <td><?= $esc($statKey ? t($statKey) : $statusRaw) ?></td>
              <td><?= $esc($rowField($r, ['date', 'created_at'], '—')) ?></td>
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
      <div class="small text-muted mb-4"><?= $esc($currentUserName) ?></div>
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

<script>
(function () {
  var labels = {
    selectedCount: <?= json_encode(t('reports_selected_count'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
    noneHint: <?= json_encode(t('reports_none_selected_hint'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
    selectedHint: <?= json_encode(t('reports_selected_hint'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
    createSelected: <?= json_encode(t('reports_create_official_selected'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
    createFiltered: <?= json_encode(t('reports_create_official_filtered'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>
  };
  var boxes = Array.prototype.slice.call(document.querySelectorAll('.report-ticket-check'));
  var selectAll = document.getElementById('reportsSelectAll');
  var countEl = document.getElementById('reportsSelectedCount');
  var hintEl = document.getElementById('reportsSelectionHint');
  var clearBtn = document.getElementById('reportsClearSelection');
  var officialBtnLabel = document.getElementById('reportsOfficialBtnLabel');
  var officialInputs = document.getElementById('reportsOfficialSelectedInputs');
  var sheet = document.getElementById('reportsSheet');
  var selectedInputs = Array.prototype.slice.call(
    document.querySelectorAll('.reports-selected-input'));

  function fill(template, count) {
    return template.replace('{count}', String(count));
  }

  function refresh() {
    var selected = boxes.filter(function (box) { return box.checked; });
    var ids = selected.map(function (box) { return box.value; });
    var hasSelection = ids.length > 0;
    // الملخص عن المحددة، ولو ما فيه تحديد عن كل اللي طلع بالفلاتر
    var scopeBoxes = hasSelection ? selected : boxes;
    var counts = { total: scopeBoxes.length, open: 0, progress: 0, closed: 0 };
    scopeBoxes.forEach(function (box) {
      var row = box.closest('tr[data-report-row]');
      var bucket = row ? row.getAttribute('data-status-bucket') : 'open';
      if (bucket === 'closed') { counts.closed++; }
      else if (bucket === 'progress') { counts.progress++; }
    });
    counts.open = counts.total - counts.closed;
    Object.keys(counts).forEach(function (key) {
      var el = document.querySelector('[data-report-summary="' + key + '"]');
      if (el) { el.textContent = String(counts[key]); }
    });

    boxes.forEach(function (box) {
      var row = box.closest('tr[data-report-row]');
      if (row) { row.classList.toggle('is-selected', box.checked); }
    });
    if (sheet) { sheet.setAttribute('data-has-selection', hasSelection ? '1' : '0'); }
    if (selectAll) {
      selectAll.checked = boxes.length > 0 && ids.length === boxes.length;
      selectAll.indeterminate = hasSelection && ids.length < boxes.length;
      selectAll.disabled = boxes.length === 0;
    }
    if (countEl) { countEl.textContent = fill(labels.selectedCount, ids.length); }
    if (hintEl) {
      hintEl.textContent = hasSelection
        ? fill(labels.selectedHint, ids.length)
        : fill(labels.noneHint, boxes.length);
    }
    if (clearBtn) { clearBtn.hidden = !hasSelection; }
    if (officialBtnLabel) {
      officialBtnLabel.textContent = hasSelection
        ? fill(labels.createSelected, ids.length)
        : fill(labels.createFiltered, boxes.length);
    }
    // حقل CSV واحد: آلاف الحقول المنفصلة تتجاوز max_input_vars
    if (officialInputs) { officialInputs.value = ids.join(','); }
    selectedInputs.forEach(function (input) { input.value = ids.join(','); });
  }

  boxes.forEach(function (box) { box.addEventListener('change', refresh); });
  if (selectAll) {
    selectAll.addEventListener('change', function () {
      boxes.forEach(function (box) { box.checked = selectAll.checked; });
      refresh();
    });
  }
  if (clearBtn) {
    clearBtn.addEventListener('click', function () {
      boxes.forEach(function (box) { box.checked = false; });
      refresh();
    });
  }
  refresh();
})();
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
