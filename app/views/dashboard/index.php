<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<?php
  $assetsCount   = (int)($data['assets_count'] ?? 0);
  $ticketsCount  = (int)($data['tickets_count'] ?? 0);
  $lowStock      = (int)($data['low_stock'] ?? 0);
  $usersCount    = (int)($data['users_count'] ?? 0);
  $recentTickets = $data['recent_tickets'] ?? [];
  $chartData     = $data['asset_chart_data'] ?? [];
?>

<div class="page-wrap">
  <?php if (function_exists('flash')) { flash('access_denied'); } ?>

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-graph-up-arrow text-primary ms-2"></i> <?= t('dash_title') ?>
      </h1>
      <div class="page-sub"><?= t('dash_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <button type="button" class="btn btn-outline-secondary btn-soft btn-sm" onclick="window.print()">
        <i class="bi bi-printer ms-1"></i> <?= t('dash_print_report') ?>
      </button>
    </div>
  </div>

  <!-- بطاقات المؤشرات (KPI) -->
  <div class="row g-3 mb-4">

    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-primary h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-primary mb-1"><?= t('dash_total_assets') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $assetsCount ?></div>
          </div>
          <div class="icon-circle bg-primary-soft">
            <i class="bi bi-pc-display"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-danger h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-danger mb-1"><?= t('dash_open_tickets') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $ticketsCount ?></div>
          </div>
          <div class="icon-circle bg-danger-soft">
            <i class="bi bi-ticket-perforated"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-warning h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-warning mb-1"><?= t('dash_stock_alerts') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $lowStock ?></div>
          </div>
          <div class="icon-circle bg-warning-soft">
            <i class="bi bi-exclamation-triangle"></i>
          </div>
        </div>
      </div>
    </div>

    <div class="col-xl-3 col-md-6">
      <div class="card kpi-stat kpi-accent-success h-100">
        <div class="card-body d-flex align-items-center justify-content-between gap-3">
          <div>
            <div class="small fw-bold text-success mb-1"><?= t('dash_registered_employees') ?></div>
            <div class="h2 mb-0 fw-bold" dir="ltr"><?= $usersCount ?></div>
          </div>
          <div class="icon-circle bg-success-soft">
            <i class="bi bi-people"></i>
          </div>
        </div>
      </div>
    </div>

  </div>

  <!-- الرسم البياني + آخر التذاكر -->
  <div class="row g-3">

    <div class="col-lg-5">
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

    <div class="col-lg-7">
      <div class="card h-100">
        <div class="card-header d-flex justify-content-between align-items-center gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-clock-history text-primary"></i>
            <span><?= t('dash_recent_tickets') ?></span>
          </div>
          <a href="<?= URLROOT ?>/index.php?page=tickets/index" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
            <?= t('dash_view_all') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?> me-1"></i>
          </a>
        </div>

        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th class="ps-3">#</th>
                <th><?= t('dash_col_subject') ?></th>
                <th><?= t('dash_col_by') ?></th>
                <th><?= t('dash_col_status') ?></th>
                <th><?= t('dash_col_date') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($recentTickets)): ?>
                <?php foreach ($recentTickets as $ticket): ?>
                  <?php
                    $stRaw = strtolower(trim((string)($ticket->status ?? '')));
                    if ($stRaw === 'open' || $stRaw === 'new') {
                      $stClass = 'danger';
                      $stLabel = t('dash_status_open');
                    } elseif ($stRaw === 'in progress' || $stRaw === 'in_progress' || $stRaw === 'pending') {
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
                    <td class="fw-bold"><?= htmlspecialchars((string)($ticket->subject ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="small td-muted">
                      <i class="bi bi-person-circle ms-1"></i>
                      <?= htmlspecialchars((string)($ticket->user_name ?? t('dash_unknown_user')), ENT_QUOTES, 'UTF-8') ?>
                    </td>
                    <td>
                      <span class="badgex <?= $stClass ?>"><?= $stLabel ?></span>
                    </td>
                    <td class="small td-muted" dir="ltr">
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

  </div>

</div>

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

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>