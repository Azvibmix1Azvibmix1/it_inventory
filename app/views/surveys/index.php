<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$surveys        = $data['surveys'] ?? [];
$totalSent      = (int)($data['total_sent'] ?? 0);
$totalSubmitted = (int)($data['total_submitted'] ?? 0);
$avgRating      = (float)($data['avg_rating'] ?? 0);
$satRate        = (int)($data['satisfaction_rate'] ?? 0);
$dist           = $data['distribution'] ?? [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div>
    <h3 class="fw-bold mb-1">
      <i class="bi bi-star-half text-warning ms-2"></i><?= t('surveys_title') ?>
    </h3>
    <p class="text-muted small mb-0"><?= t('surveys_subtitle') ?></p>
  </div>
</div>

<!-- بطاقات المؤشرات -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between">
      <div>
        <div class="small fw-bold text-warning mb-1"><?= t('surveys_avg_rating') ?></div>
        <div class="h2 fw-bold mb-0" dir="ltr"><?= number_format($avgRating, 1) ?> / 5.0</div>
      </div>
      <div class="icon-circle bg-warning-soft"><i class="bi bi-star-fill"></i></div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between">
      <div>
        <div class="small fw-bold text-success mb-1"><?= t('surveys_satisfaction_rate') ?></div>
        <div class="h2 fw-bold mb-0" dir="ltr"><?= $satRate ?>%</div>
      </div>
      <div class="icon-circle bg-success-subtle text-success"><i class="bi bi-emoji-smile"></i></div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between">
      <div>
        <div class="small fw-bold text-primary mb-1"><?= t('surveys_received_sent') ?></div>
        <div class="h2 fw-bold mb-0" dir="ltr"><?= $totalSubmitted ?> / <?= $totalSent ?></div>
      </div>
      <div class="icon-circle bg-primary-soft"><i class="bi bi-chat-square-quote"></i></div>
    </div>
  </div>
</div>

<!-- توزيع النجوم -->
<div class="cardx p-4 mb-4">
  <h6 class="fw-bold mb-3"><?= t('surveys_distribution') ?></h6>
  <?php for ($s = 5; $s >= 1; $s--) { ?>
    <?php
      $cnt = (int)($dist[$s] ?? 0);
      $pct = $totalSubmitted > 0 ? (int)round(($cnt / $totalSubmitted) * 100) : 0;
      $barColor = $s >= 4 ? 'bg-success' : ($s === 3 ? 'bg-warning' : 'bg-danger');
    ?>
    <div class="d-flex align-items-center gap-3 mb-2">
      <div class="fw-bold small text-nowrap" style="width: 75px;"><?= t('surveys_stars', ['count' => $s]) ?> <i class="bi bi-star-fill text-warning"></i></div>
      <div class="progress flex-grow-1" style="height: 8px;">
        <div class="progress-bar <?= $barColor ?>" style="width: <?= $pct ?>%;"></div>
      </div>
      <div class="small text-muted text-nowrap" style="width: 70px;" dir="ltr"><?= $cnt ?> (<?= $pct ?>%)</div>
    </div>
  <?php } ?>
</div>

<!-- جدول التقييمات -->
<div class="cardx">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-bold"><i class="bi bi-list-stars text-primary ms-1"></i> <?= t('surveys_log_title') ?></span>
    <span class="text-muted small"><?= t('surveys_count', ['count' => count($surveys)]) ?></span>
  </div>

  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0 small">
      <thead>
        <tr>
          <th><?= t('surveys_col_ticket') ?></th>
          <th><?= t('surveys_col_beneficiary') ?></th>
          <th><?= t('surveys_col_rating') ?></th>
          <th><?= t('surveys_col_notes') ?></th>
          <th><?= t('surveys_col_date') ?></th>
          <th class="text-center"><?= t('surveys_col_link') ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($surveys)) { ?>
          <tr>
            <td colspan="6" class="text-center py-5 text-muted">
              <i class="bi bi-star fs-1 d-block mb-2 opacity-50"></i>
              <?= t('surveys_empty') ?>
            </td>
          </tr>
        <?php } else { ?>
          <?php foreach ($surveys as $sv) { ?>
            <tr>
              <td>
                <a href="index.php?page=tickets/show&id=<?= (int)$sv->ticket_id ?>" class="fw-bold text-decoration-none">
                  #<?= (int)$sv->ticket_id ?> — <?= htmlspecialchars((string)($sv->ticket_subject ?? ''), ENT_QUOTES, 'UTF-8') ?>
                </a>
              </td>
              <td><?= htmlspecialchars((string)($sv->user_name ?: ($sv->recipient_email ?: t('surveys_beneficiary_fallback'))), ENT_QUOTES, 'UTF-8') ?></td>
              <td>
                <?php if ($sv->rating === null) { ?>
                  <span class="badge bg-secondary-subtle text-secondary border"><?= t('surveys_awaiting_reply') ?></span>
                <?php } else { ?>
                  <?php
                    $r = (int)$sv->rating;
                    $bCls = $r >= 4 ? 'bg-success' : ($r === 3 ? 'bg-warning text-dark' : 'bg-danger');
                  ?>
                  <span class="badge <?= $bCls ?> px-2 py-1" dir="ltr">
                    <?= $r ?> / 5 ★
                  </span>
                <?php } ?>
              </td>
              <td><?= htmlspecialchars((string)($sv->comment ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-muted" dir="ltr"><?= htmlspecialchars((string)($sv->submitted_at ?: $sv->sent_at), ENT_QUOTES, 'UTF-8') ?></td>
              <td class="text-center">
                <a href="index.php?page=surveys/rate&token=<?= urlencode((string)$sv->token) ?>"
                   target="_blank" class="btn btn-sm btn-light border" title="<?= t('surveys_open_rate_page') ?>">
                  <i class="bi bi-box-arrow-up-right"></i>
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