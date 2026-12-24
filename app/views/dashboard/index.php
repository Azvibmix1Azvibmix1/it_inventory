<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<?php
  $kpis          = $data['kpis'] ?? [];
  $actions       = $data['actions'] ?? [];
  $alerts        = $data['alerts'] ?? [];
  $recentTickets = $data['recent_tickets'] ?? [];
  $chartData     = $data['asset_chart_data'] ?? [];
  $side          = $data['side'] ?? null;
  $h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');

  // أعمدة متساوية حسب عدد البطاقات: 2 بالصف على الجوال دائماً
  $kpiCol = [
    1 => 'col-12',
    2 => 'col-6',
    3 => 'col-6 col-md-4',
    4 => 'col-6 col-lg-3',
    5 => 'col-6 col-md-4 col-xl',
    6 => 'col-6 col-md-4 col-xl-2',
  ][count($kpis)] ?? 'col-6 col-lg-3';
?>

<div class="page-wrap">

  <?php if (function_exists('flash')) { flash('access_denied'); } ?>

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-graph-up-arrow text-primary ms-2"></i> <?= t('dash_title') ?>
      </h1>
      <div class="page-sub"><?= t($data['subtitle_key'] ?? 'dash_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <?= function_exists('guidedTourHtml') ? guidedTourHtml('dashboard') : '' ?>
      <button type="button" class="btn btn-outline-secondary btn-soft btn-sm" onclick="window.print()">
        <i class="bi bi-printer ms-1"></i> <?= t('dash_print_report') ?>
      </button>
    </div>
  </div>

  <!-- بطاقات المؤشرات حسب الدور -->
  <?php if ($kpis !== []): ?>
  <div class="row g-3 mb-3" data-tour="dash-kpis">
    <?php foreach ($kpis as $kpi): ?>
      <div class="<?= $kpiCol ?>">
        <a href="<?= $h($kpi['url']) ?>" class="card kpi-stat kpi-accent-<?= $h($kpi['color']) ?> h-100 dash-kpi-link">
          <div class="card-body d-flex align-items-center justify-content-between gap-3">
            <div>
              <div class="small fw-bold text-<?= $h($kpi['color']) ?> mb-1"><?= t($kpi['label']) ?></div>
              <div class="h2 mb-0 fw-bold" dir="ltr"><?= $h($kpi['value']) ?></div>
              <?php if (!empty($kpi['sub'])): ?>
                <div class="small td-muted mt-1"><?= t($kpi['sub'], $kpi['sub_params'] ?? []) ?></div>
              <?php endif; ?>
            </div>
            <div class="icon-circle bg-<?= $h($kpi['color']) ?>-soft">
              <i class="bi <?= $h($kpi['icon']) ?>"></i>
            </div>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- إجراءات سريعة -->
  <?php if ($actions !== []): ?>
  <div class="d-flex flex-wrap gap-2 mb-4 no-print" data-tour="dash-actions">
    <?php foreach ($actions as $action): ?>
      <a href="<?= $h($action['url']) ?>"
         class="btn <?= !empty($action['primary']) ? 'btn-primary' : 'btn-outline-primary btn-soft' ?>">
        <i class="bi <?= $h($action['icon']) ?> ms-1"></i> <?= t($action['label']) ?>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- تنبيهات تحتاج متابعة -->
  <?php if ($alerts !== []): ?>
  <div class="row g-3 mb-4" data-tour="dash-alerts">
    <?php foreach ($alerts as $alert): ?>
      <div class="col-12 col-md-6">
        <a href="<?= $h($alert['url']) ?>" class="dash-alert dash-alert-<?= $h($alert['level']) ?> h-100">
          <i class="bi <?= $h($alert['icon']) ?>"></i>
          <span><?= t($alert['text'], $alert['params'] ?? []) ?></span>
          <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> ms-auto"></i>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
  <?php elseif ($kpis !== []): ?>
  <div class="dash-alert dash-alert-ok mb-4" data-tour="dash-alerts">
    <i class="bi bi-check2-circle"></i>
    <span><?= t('dash_alert_all_clear') ?></span>
  </div>
  <?php endif; ?>

  <!-- القائمة + البطاقة الجانبية -->
  <div class="row g-3">
    <?php if (!empty($data['show_tickets_list'])): ?>
    <div class="<?= $side ? 'col-lg-7' : 'col-12' ?>">
      <div class="card h-100" data-tour="dash-tickets">
        <div class="card-header d-flex justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-clock-history text-primary"></i>
            <span><?= t($data['list_title_key'] ?? 'dash_recent_tickets') ?></span>
          </div>
          <a href="<?= url('tickets/index') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
            <?= t('dash_view_all') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
          </a>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th class="ps-3">#</th>
                <th><?= t('dash_col_subject') ?></th>
                <th class="d-none d-md-table-cell"><?= t('dash_col_by') ?></th>
                <th><?= t('dash_col_status') ?></th>
                <th class="d-none d-md-table-cell"><?= t('dash_col_date') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($recentTickets)): ?>
                <?php foreach ($recentTickets as $ticket): ?>
                  <?php
                    $stRaw = mb_strtolower(trim((string)($ticket->status ?? '')));
                    if (in_array($stRaw, ['open', 'new', 'مفتوحة', 'جديدة'], true)) {
                      $stClass = 'danger';
                      $stLabel = t('dash_status_open');
                    } elseif (in_array($stRaw, ['in progress', 'in_progress', 'pending', 'processing', 'قيد المعالجة', 'جاري العمل'], true)) {
                      $stClass = 'warn';
                      $stLabel = t('dash_status_in_progress');
                    } elseif ($stRaw === 'resolved') {
                      $stClass = 'ok';
                      $stLabel = t('dash_status_resolved');
                    } else {
                      $stClass = 'muted';
                      $stLabel = t('dash_status_closed');
                    }
                  ?>
                  <tr>
                    <td class="ps-3 td-muted small" dir="ltr">#<?= (int)($ticket->id ?? 0) ?></td>
                    <td class="fw-bold">
                      <a href="<?= url('tickets/show', ['id' => (int)($ticket->id ?? 0)]) ?>" class="text-decoration-none">
                        <?= $h($ticket->subject ?? '') ?>
                      </a>
                      <?php if (!empty($ticket->dash_overdue)): ?>
                        <span class="badgex danger ms-1"><?= t('dash_badge_overdue') ?></span>
                      <?php endif; ?>
                    </td>
                    <td class="small td-muted d-none d-md-table-cell">
                      <i class="bi bi-person-circle ms-1"></i>
                      <?= $h($ticket->user_name ?? t('dash_unknown_user')) ?>
                    </td>
                    <td>
                      <span class="badgex <?= $stClass ?>"><?= $stLabel ?></span>
                    </td>
                    <td class="small td-muted d-none d-md-table-cell" dir="ltr">
                      <?= !empty($ticket->created_at) ? date('Y/m/d', strtotime((string)$ticket->created_at)) : '-' ?>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" class="text-center py-5 td-muted">
                    <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                    <?= t('dash_no_recent_tickets') ?>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($side && ($side['type'] ?? '') === 'chart'): ?>
    <div class="<?= !empty($data['show_tickets_list']) ? 'col-lg-5' : 'col-12' ?>">
      <div class="card h-100">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-pie-chart text-primary"></i>
          <span><?= t('dash_assets_by_type') ?></span>
        </div>
        <div class="card-body d-flex align-items-center justify-content-center">
          <div class="chart-container" style="position: relative; height: 260px; width: 100%;">
            <canvas id="myPieChart"></canvas>
          </div>
        </div>
      </div>
    </div>
    <?php elseif ($side && ($side['type'] ?? '') === 'tours'): ?>
    <?php $tours = $side['tours']; ?>
    <div class="<?= !empty($data['show_tickets_list']) ? 'col-lg-5' : 'col-12' ?>">
      <div class="card h-100">
        <div class="card-header d-flex justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-clipboard2-check text-primary"></i>
            <span><?= t('inspections_title') ?></span>
          </div>
          <a href="<?= url('inspections/index') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
            <?= t('dash_view_all') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
          </a>
        </div>
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
            <span class="td-muted"><?= t('dash_tours_in_progress') ?></span>
            <span class="fw-bold h5 mb-0" dir="ltr"><?= (int)$tours['in_progress'] ?></span>
          </div>
          <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
            <span class="td-muted"><?= t('dash_tours_last') ?></span>
            <span class="fw-bold">
              <?php if (!empty($tours['last_date'])): ?>
                <span dir="ltr"><?= $h($tours['last_date']) ?></span>
                <span class="badgex <?= ($tours['last_status'] ?? '') === 'completed' ? 'ok' : 'warn' ?> ms-1">
                  <?= t(($tours['last_status'] ?? '') === 'completed' ? 'dash_tour_completed' : 'dash_tour_in_progress') ?>
                </span>
              <?php else: ?>
                <?= t('dash_tours_none') ?>
              <?php endif; ?>
            </span>
          </div>
          <div class="d-flex justify-content-between align-items-center py-2">
            <span class="td-muted"><?= t('dash_tours_last_completed') ?></span>
            <span class="fw-bold" dir="ltr"><?= $h($tours['last_completed'] ?: '-') ?></span>
          </div>
        </div>
      </div>
    </div>
    <?php elseif ($side && ($side['type'] ?? '') === 'custody'): ?>
    <div class="<?= !empty($data['show_tickets_list']) ? 'col-lg-5' : 'col-12' ?>">
      <div class="card h-100">
        <div class="card-header d-flex justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-pc-display text-primary"></i>
            <span><?= t('dash_kpi_my_custody') ?></span>
          </div>
          <a href="<?= url('assets/my') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
            <?= t('dash_view_all') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
          </a>
        </div>
        <div class="card-body">
          <?php if (!empty($side['assets'])): ?>
            <?php foreach ($side['assets'] as $asset): ?>
              <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                <span class="fw-bold"><?= $h(trim(($asset->brand ?? '') . ' ' . ($asset->model ?? '')) ?: ($asset->type ?? '')) ?></span>
                <span class="small td-muted" dir="ltr"><?= $h($asset->asset_tag ?? '') ?></span>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="text-center py-4 td-muted">
              <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
              <?= t('dash_custody_empty') ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- توفر الفريق اليوم -->
  <?php if (isset($data['team_availability']) && is_array($data['team_availability'])): ?>
  <?php $teamAvailability = $data['team_availability']; ?>
  <div class="card mt-3 availability-dashboard-card">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-calendar2-check text-primary"></i>
        <span><?= t('availability_dashboard_title') ?></span>
        <span class="badgex danger"><?= t('availability_dashboard_leave_count', ['count' => count($teamAvailability['leave'] ?? [])]) ?></span>
        <span class="badgex ok"><?= t('availability_dashboard_shift_count', ['count' => count($teamAvailability['shift'] ?? [])]) ?></span>
      </div>
      <a href="<?= url('availability/index') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
        <?= t('availability_dashboard_open') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
      </a>
    </div>
    <div class="card-body">
      <?php if (empty($teamAvailability['leave']) && empty($teamAvailability['shift'])): ?>
        <div class="text-center py-3 td-muted"><?= t('availability_dashboard_empty') ?></div>
      <?php else: ?>
        <div class="availability-people">
          <?php foreach (array_merge($teamAvailability['leave'] ?? [], $teamAvailability['shift'] ?? []) as [$employee, $entry]): ?>
            <span class="availability-person <?= (string)$entry->type === 'leave' ? 'is-leave' : 'is-shift' ?>">
              <i class="bi <?= (string)$entry->type === 'leave' ? 'bi-calendar-x' : 'bi-calendar-check' ?>"></i>
              <strong><?= $h($employee->name ?? '') ?></strong>
              <span><?= t((string)$entry->type === 'leave' ? 'availability_leave' : 'availability_shift') ?></span>
              <span dir="ltr"><?= $h($entry->start_date) ?> – <?= $h($entry->end_date) ?></span>
            </span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- حجوزات اليوم -->
  <?php if (isset($data['today_bookings']) && is_array($data['today_bookings'])): ?>
  <div class="card mt-3">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-calendar-week text-primary"></i>
        <span><?= t('dash_bookings_today') ?></span>
      </div>
      <a href="<?= url('bookings/index') ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
        <?= t('dash_bookings_open') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
      </a>
    </div>
    <div class="card-body">
      <?php if (empty($data['today_bookings'])): ?>
        <div class="text-center py-3 td-muted"><?= t('dash_bookings_none') ?></div>
      <?php else: ?>
        <?php foreach ($data['today_bookings'] as $booking): ?>
          <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
            <div>
              <span class="fw-bold"><?= $h($booking->title) ?></span>
              <span class="small td-muted">· <bdi class="booking-place-bidi"><?= $h($booking->place_name) ?></bdi>
                <?php if (trim((string)$booking->campus) !== ''): ?>· <bdi class="booking-place-bidi"><?= $h($booking->campus) ?></bdi><?php endif; ?>
              </span>
            </div>
            <span class="fw-bold text-nowrap" dir="ltr">
              <?= $h(substr((string)$booking->start_time, 0, 5)) ?>–<?= $h(substr((string)$booking->end_time, 0, 5)) ?>
            </span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- سجل حركة النظام المصغر (لمن له صلاحية سجل الإجراءات فقط) -->
  <?php if (isset($data['recent_activity']) && is_array($data['recent_activity'])): ?>
  <div class="card mt-3" data-tour="dash-activity">
    <div class="card-header d-flex justify-content-between align-items-center gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-clock-history text-primary"></i>
        <span><?= t('activity_recent') ?></span>
      </div>
      <a href="<?= url('actions/index', ['view' => 'timeline']) ?>" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
        <?= t('dash_view_all') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
      </a>
    </div>
    <div class="card-body">
      <?php $timelineRows = $data['recent_activity']; $timelineCompact = true; require APPROOT . '/views/actions/_timeline_items.php'; ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php if ($side && ($side['type'] ?? '') === 'chart'): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
  const ctx = document.getElementById('myPieChart');
  if (!ctx || typeof Chart === 'undefined') return;

  function getThemeColors() {
    const cs = getComputedStyle(document.documentElement);
    const isDark = document.documentElement.getAttribute('data-theme') === 'dark' || document.body.classList.contains('theme-dark');
    return {
      text: cs.getPropertyValue('--text').trim() || (isDark ? '#F2F4F7' : '#0A0E15'),
      card: cs.getPropertyValue('--card').trim() || (isDark ? '#141A26' : '#FFFFFF')
    };
  }

  const colors = getThemeColors();

  const myPieChart = new Chart(ctx, {
    type: 'doughnut',
    data: {
      labels: <?= json_encode([t('dash_chart_laptop'), t('dash_chart_desktop'), t('dash_chart_monitor'), t('dash_chart_printer'), t('dash_chart_other')], JSON_UNESCAPED_UNICODE) ?>,
      datasets: [{
        data: [
          <?= (int)($chartData['Laptop'] ?? 0) ?>,
          <?= (int)($chartData['Desktop'] ?? 0) ?>,
          <?= (int)($chartData['Monitor'] ?? 0) ?>,
          <?= (int)($chartData['Printer'] ?? 0) ?>,
          <?= (int)($chartData['Other'] ?? 0) ?>
        ],
        backgroundColor: ['#8B7CFF', '#C4BAFF', '#FF7A1A', '#5E50D6', '#3A3A46'],
        hoverBackgroundColor: ['#7A6AF8', '#B1A4FF', '#F06A0A', '#4D3FC4', '#4B4B5A'],
        borderColor: colors.card,
        borderWidth: 2
      }]
    },
    options: {
      maintainAspectRatio: false,
      plugins: {
        legend: {
          position: 'bottom',
          labels: {
            color: colors.text,
            usePointStyle: true,
            padding: 18,
            font: {
              family: "'Cairo', sans-serif",
              size: 13,
              weight: '700'
            }
          }
        }
      },
      cutout: '72%'
    }
  });

  // تحديث ألوان الرسم البياني تلقائياً عند تبديل الوضع الليلي
  const observer = new MutationObserver(function () {
    const next = getThemeColors();
    myPieChart.data.datasets[0].borderColor = next.card;
    myPieChart.options.plugins.legend.labels.color = next.text;
    myPieChart.update();
  });

  observer.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
  observer.observe(document.body, { attributes: true, attributeFilter: ['class'] });
})();
</script>
<?php endif; ?>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
