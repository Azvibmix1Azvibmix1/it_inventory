<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$licenses   = $data['licenses'] ?? [];
$q          = (string)($data['q'] ?? '');
$status     = (string)($data['status'] ?? '');
$totalSeats = (int)($data['total_seats'] ?? 0);
$usedSeats  = (int)($data['used_seats'] ?? 0);
$expiring   = (int)($data['expiring'] ?? 0);
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-patch-check text-primary ms-2"></i><?= t('licenses_index_title') ?>
    </h3>
    <p class="text-muted small mb-0"><?= t('licenses_index_subtitle') ?></p>
  </div>

  <a href="index.php?page=licenses/add" class="btn btn-primary px-4" style="border-radius: 12px;">
    <i class="bi bi-plus-lg ms-1"></i> <?= t('licenses_add_new') ?>
  </a>
</div>

<?php if (function_exists('flash')) { flash('license_msg'); } ?>

<!-- بطاقات المؤشرات -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between">
      <div>
        <div class="small fw-bold text-primary mb-1"><?= t('licenses_kpi_total') ?></div>
        <div class="h2 fw-bold mb-0" dir="ltr"><?= count($licenses) ?></div>
      </div>
      <div class="icon-circle bg-primary-soft"><i class="bi bi-key"></i></div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between">
      <div>
        <div class="small fw-bold text-success mb-1"><?= t('licenses_kpi_seats') ?></div>
        <div class="h2 fw-bold mb-0" dir="ltr"><?= $usedSeats ?> / <?= $totalSeats ?></div>
      </div>
      <div class="icon-circle bg-success-subtle text-success"><i class="bi bi-pc-display"></i></div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between">
      <div>
        <div class="small fw-bold text-warning mb-1"><?= t('licenses_kpi_expiring') ?></div>
        <div class="h2 fw-bold mb-0" dir="ltr"><?= $expiring ?></div>
      </div>
      <div class="icon-circle bg-warning-soft"><i class="bi bi-calendar-x"></i></div>
    </div>
  </div>
</div>

<!-- الفلترة -->
<div class="cardx p-3 mb-4">
  <form method="GET" action="index.php" class="row g-2 align-items-center">
    <input type="hidden" name="page" value="licenses/index">

    <div class="col-md-5">
      <input type="text" name="q" class="form-control"
             value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
             placeholder="<?= t('licenses_search_placeholder') ?>">
    </div>

    <div class="col-md-4">
      <select name="status" class="form-select">
        <option value="" <?= $status === '' ? 'selected' : '' ?>><?= t('licenses_all_statuses') ?></option>
        <option value="available" <?= $status === 'available' ? 'selected' : '' ?>><?= t('licenses_status_available') ?></option>
        <option value="full" <?= $status === 'full' ? 'selected' : '' ?>><?= t('licenses_status_full') ?></option>
        <option value="soon" <?= $status === 'soon' ? 'selected' : '' ?>><?= t('licenses_status_soon') ?></option>
        <option value="expired" <?= $status === 'expired' ? 'selected' : '' ?>><?= t('licenses_status_expired') ?></option>
      </select>
    </div>

    <div class="col-md-3 d-flex gap-2">
      <button type="submit" class="btn btn-primary flex-grow-1"><?= t('licenses_apply') ?></button>
      <a href="index.php?page=licenses/index" class="btn btn-light border"><?= t('licenses_clear') ?></a>
    </div>
  </form>
</div>

<!-- جدول التراخيص -->
<div class="cardx">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead>
        <tr>
          <th><?= t('licenses_col_program') ?></th>
          <th><?= t('licenses_col_vendor') ?></th>
          <th><?= t('licenses_col_seats_usage') ?></th>
          <th><?= t('licenses_col_expiry') ?></th>
          <th class="text-center"><?= t('licenses_col_actions') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($licenses)) { ?>
          <tr>
            <td colspan="5" class="text-center py-5 text-muted">
              <i class="bi bi-patch-check fs-1 d-block mb-2 opacity-50"></i>
              <?= t('licenses_empty') ?>
            </td>
          </tr>
        <?php } else { ?>
          <?php foreach ($licenses as $lic) { ?>
            <?php
              $used  = (int)($lic->used_seats ?? 0);
              $total = max(1, (int)($lic->total_seats ?? 1));
              $pct   = min(100, (int)round(($used / $total) * 100));
              $barCls = $pct >= 100 ? 'bg-danger' : ($pct >= 80 ? 'bg-warning' : 'bg-success');

              $days = $lic->days_left !== null ? (int)$lic->days_left : null;
            ?>
            <tr>
              <td>
                <a href="index.php?page=licenses/show&id=<?= (int)$lic->id ?>" class="fw-bold text-decoration-none">
                  <?= htmlspecialchars((string)$lic->name, ENT_QUOTES, 'UTF-8') ?>
                </a>
              </td>
              <td class="text-muted"><?= htmlspecialchars((string)($lic->vendor ?: '-'), ENT_QUOTES, 'UTF-8') ?></td>
              <td style="min-width: 190px;">
                <div class="d-flex justify-content-between small fw-bold mb-1">
                  <span dir="ltr"><?= t('licenses_seats_count', ['used' => $used, 'total' => $total]) ?></span>
                  <span class="text-muted"><?= t('licenses_remaining', ['count' => max(0, $total - $used)]) ?></span>
                </div>
                <div class="progress" style="height: 6px;">
                  <div class="progress-bar <?= $barCls ?>" style="width: <?= $pct ?>%;"></div>
                </div>
              </td>
              <td>
                <?php if (empty($lic->expiry_date)) { ?>
                  <span class="badge bg-info-subtle text-info border"><?= t('licenses_perpetual') ?></span>
                <?php } elseif ($days < 0) { ?>
                  <span class="badge bg-danger"><?= t('licenses_expired_on', ['date' => htmlspecialchars($lic->expiry_date)]) ?></span>
                <?php } elseif ($days <= 30) { ?>
                  <span class="badge bg-warning text-dark"><?= t('licenses_days_left', ['days' => $days, 'date' => htmlspecialchars($lic->expiry_date)]) ?></span>
                <?php } else { ?>
                  <span class="text-muted small" dir="ltr"><?= htmlspecialchars($lic->expiry_date) ?></span>
                <?php } ?>
              </td>
              <td class="text-center text-nowrap">
                <a href="index.php?page=licenses/show&id=<?= (int)$lic->id ?>" class="btn btn-sm btn-outline-primary" style="border-radius: 10px;">
                  <i class="bi bi-pc-display ms-1"></i> <?= t('licenses_manage_seats') ?>
                </a>
                <a href="index.php?page=licenses/edit&id=<?= (int)$lic->id ?>" class="btn btn-sm btn-light border" title="<?= t('licenses_edit') ?>">
                  <i class="bi bi-pencil"></i>
                </a>
              </td>
            </tr>
          <?php } ?>
        <?php } ?>
      </tbody>
    </table>
  </div>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>