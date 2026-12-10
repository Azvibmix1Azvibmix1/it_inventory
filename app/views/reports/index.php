<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$filters         = $data['filters'] ?? [];
$summary         = $data['summary'] ?? ['total' => 0, 'open' => 0, 'progress' => 0, 'closed' => 0];
$rows            = $data['rows'] ?? [];
$locations       = $data['locations'] ?? [];
$currentUserName = $_SESSION['user_name'] ?? 'مستخدم النظام';
$reportRef       = 'UJ-TKT-' . date('Ymd');

$exportQuery = http_build_query(array_merge(['page' => 'reports/export'], array_filter($filters)));

$periodLabel = 'جميع الفترات';
if (!empty($filters['date_from']) && !empty($filters['date_to'])) {
    $periodLabel = 'من ' . $filters['date_from'] . ' إلى ' . $filters['date_to'];
} elseif (!empty($filters['date_from'])) {
    $periodLabel = 'من تاريخ ' . $filters['date_from'];
} elseif (!empty($filters['date_to'])) {
    $periodLabel = 'حتى تاريخ ' . $filters['date_to'];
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

<!-- شريط الأدوات والفلاتر (يختفي عند الطباعة) -->
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3 no-print">
  <div class="d-flex align-items-center gap-2">
    <a href="index.php?page=tickets/index" class="btn btn-light border" style="border-radius: 12px;">
      <i class="bi bi-arrow-right me-1"></i> العودة للتذاكر
    </a>
    <h4 class="fw-bold mb-0">التقرير الرسمي للتذاكر والدعم الفني</h4>
  </div>

  <div class="d-flex flex-wrap gap-2">
    <a href="index.php?<?= htmlspecialchars($exportQuery, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline-success" style="border-radius: 12px;">
      <i class="bi bi-file-earmark-excel me-1"></i> تصدير Excel
    </a>
    <button type="button" onclick="window.print()" class="btn btn-primary" style="border-radius: 12px;">
      <i class="bi bi-printer me-1"></i> طباعة التقرير الرسمي
    </button>
  </div>
</div>

<div class="cardx p-3 mb-4 no-print">
  <form method="GET" action="index.php" class="row g-2 align-items-end">
    <input type="hidden" name="page" value="reports/index">

    <div class="col-md-3">
      <label class="form-label small fw-bold">الموقع / المعمل</label>
      <select name="location_id" class="form-select form-select-sm">
        <option value="">جميع المواقع</option>
        <?php foreach ($locations as $loc): ?>
          <option value="<?= (int)$loc->id ?>" <?= ((string)($filters['location_id'] ?? '') === (string)$loc->id) ? 'selected' : '' ?>>
            <?= htmlspecialchars((string)$loc->label, ENT_QUOTES, 'UTF-8') ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">الحالة</label>
      <select name="status" class="form-select form-select-sm">
        <option value="">الكل</option>
        <option value="open" <?= (($filters['status'] ?? '') === 'open') ? 'selected' : '' ?>>مفتوحة</option>
        <option value="in_progress" <?= (($filters['status'] ?? '') === 'in_progress') ? 'selected' : '' ?>>قيد المعالجة</option>
        <option value="closed" <?= (($filters['status'] ?? '') === 'closed') ? 'selected' : '' ?>>مغلقة / محلولة</option>
      </select>
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">من تاريخ</label>
      <input type="date" name="date_from" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($filters['date_from'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-2">
      <label class="form-label small fw-bold">إلى تاريخ</label>
      <input type="date" name="date_to" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($filters['date_to'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
    </div>

    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-sm btn-primary flex-grow-1" style="border-radius: 10px;">
        <i class="bi bi-funnel me-1"></i> تصفية
      </button>
      <a href="index.php?page=reports/index" class="btn btn-sm btn-light border" style="border-radius: 10px;">إعادة ضبط</a>
    </div>
  </form>
</div>

<!-- ورقة التقرير الرسمي -->
<div class="cardx official-sheet">

  <!-- الترويسة الرسمية -->
  <div class="official-header">
    <div class="row align-items-center g-3">
      <div class="col-md-5">
        <div class="small text-muted fw-bold">المملكة العربية السعودية — وزارة التعليم</div>
        <div class="fs-5 fw-black">جامعة جدة</div>
        <div class="small text-muted">إدارة العهد والأصول التقنية — قسم الدعم الفني</div>
      </div>

      <div class="col-md-3 text-md-center">
        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 rounded-pill">
          تقرير تذاكر رسمي
        </span>
      </div>

      <div class="col-md-4 text-md-start small">
        <div><strong>الرقم المرجعي:</strong> <?= htmlspecialchars($reportRef, ENT_QUOTES, 'UTF-8') ?></div>
        <div><strong>تاريخ الإصدار:</strong> <?= date('Y-m-d H:i') ?></div>
        <div><strong>الفترة:</strong> <?= htmlspecialchars($periodLabel, ENT_QUOTES, 'UTF-8') ?></div>
        <div><strong>مُعدّ التقرير:</strong> <?= htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </div>
  </div>

  <!-- ملخص إحصائيات التذاكر -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted">إجمالي البلاغات</div>
        <div class="fs-4 fw-black mt-1"><?= (int)$summary['total'] ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted">تذاكر مفتوحة</div>
        <div class="fs-4 fw-black text-danger mt-1"><?= (int)$summary['open'] ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted">قيد المعالجة</div>
        <div class="fs-4 fw-black text-warning mt-1"><?= (int)$summary['progress'] ?></div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="official-stat-box">
        <div class="small text-muted">تم الحل / مغلقة</div>
        <div class="fs-4 fw-black text-success mt-1"><?= (int)$summary['closed'] ?></div>
      </div>
    </div>
  </div>

  <!-- الجدول الرسمي للتذاكر -->
  <div class="table-responsive">
    <table class="table table-bordered align-middle mb-0">
      <thead>
        <tr>
          <th style="width: 90px;">رقم التذكرة</th>
          <th>موضوع البلاغ</th>
          <th>الموقع / المعمل</th>
          <th>مقدم البلاغ</th>
          <th style="width: 100px;">الأولوية</th>
          <th style="width: 120px;">الحالة</th>
          <th style="width: 120px;">تاريخ البلاغ</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($rows)): ?>
          <tr>
            <td colspan="7" class="text-center py-4 text-muted">لا توجد تذاكر مسجلة ضمن معايير البحث المحددة.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td class="fw-bold"><?= htmlspecialchars((string)$r['id'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['subject'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['location'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['creator'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['priority'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars((string)$r['status'], ENT_QUOTES, 'UTF-8') ?></td>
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
      <div class="fw-bold mb-1">مُعدّ التقرير</div>
      <div class="small text-muted mb-4"><?= htmlspecialchars($currentUserName, ENT_QUOTES, 'UTF-8') ?></div>
      <div>....................................</div>
    </div>
    <div class="col-4">
      <div class="fw-bold mb-1">المشرف الفني</div>
      <div class="small text-muted mb-4">قسم الدعم الفني</div>
      <div>....................................</div>
    </div>
    <div class="col-4">
      <div class="fw-bold mb-1">اعتماد مدير الإدارة</div>
      <div class="small text-muted mb-4">إدارة العهد والأصول التقنية</div>
      <div>....................................</div>
    </div>
  </div>

</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>