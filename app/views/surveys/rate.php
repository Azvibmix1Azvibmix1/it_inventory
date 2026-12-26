<!doctype html>
<html lang="<?= currentLang() ?>" dir="<?= langDir() ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= t('surveys_rate_title') ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap<?= currentLang() === 'ar' ? '.rtl' : '' ?>.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    body {
      background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      font-family: Tahoma, Arial, sans-serif;
      padding: 16px;
    }
    .survey-card {
      background: #fff;
      border-radius: 22px;
      box-shadow: 0 20px 45px rgba(15, 23, 42, 0.08);
      max-width: 520px;
      width: 100%;
      padding: 32px;
    }
    .star-btn {
      background: #f8fafc;
      border: 2px solid #e2e8f0;
      border-radius: 14px;
      width: 64px;
      height: 64px;
      font-size: 1.7rem;
      color: #94a3b8;
      cursor: pointer;
      transition: all 0.18s ease;
    }
    .star-btn:hover,
    .star-btn.active {
      background: #fef9c3;
      border-color: #facc15;
      color: #eab308;
      transform: translateY(-3px);
    }
    @media (prefers-color-scheme: dark) {
      body { background: linear-gradient(135deg, #020617 0%, #111827 100%); color: #f2f4f7; }
      .survey-card { background: #111827; box-shadow: 0 20px 45px rgba(0,0,0,.45); }
      .text-muted { color: #cbd5e1 !important; }
      .star-btn { background: #0f172a; border-color: #475569; color: #94a3b8; }
      .star-btn:hover, .star-btn.active { background: #422006; border-color: #eab308; color: #facc15; }
      .form-control { background: #0f172a; border-color: #475569; color: #f8fafc; }
      .form-control::placeholder { color: #94a3b8; }
    }
    @media (max-width: 420px) { .survey-card { padding: 22px 16px; } .star-btn { width: 52px; height: 52px; } }
  </style>
</head>
<body>

<?php
$invalid = !empty($data['invalid']);
$survey  = $data['survey'] ?? null;
$saved   = !empty($data['saved']);
$error   = (string)($data['error'] ?? '');
$currentRating = $survey && $survey->rating !== null ? (int)$survey->rating : (int)($data['preselected'] ?? 0);
?>

<div class="survey-card text-center">
  <?php if ($invalid) { ?>
    <div class="text-danger fs-1 mb-2"><i class="bi bi-exclamation-octagon"></i></div>
    <h4 class="fw-bold mb-2"><?= t('surveys_rate_invalid_title') ?></h4>
    <p class="text-muted small mb-4"><?= t('surveys_rate_invalid_text') ?></p>
    <a href="<?= url('dashboard/index') ?>" class="btn btn-primary px-4" style="border-radius: 12px;"><?= t('surveys_rate_back') ?></a>
  <?php } else { ?>
    <div class="mb-3">
      <span class="badge bg-primary-subtle text-primary border px-3 py-2 rounded-pill">
        <i class="bi bi-ticket-perforated ms-1"></i> <?= t('surveys_rate_ticket_no', ['id' => (int)$survey->ticket_id]) ?>
      </span>
    </div>

    <h4 class="fw-bold mb-1"><?= t('surveys_rate_question') ?></h4>
    <p class="text-muted small mb-4">
      <?= t('surveys_rate_about') ?> <strong><?= htmlspecialchars(renamedTicketSubject((string)($survey->ticket_subject ?? '')), ENT_QUOTES, 'UTF-8') ?></strong>
    </p>

    <?php if ($saved) { ?>
      <div class="alert alert-success rounded-4 py-3 mb-4">
        <i class="bi bi-check-circle-fill fs-3 d-block mb-1"></i>
        <strong><?= t('surveys_rate_saved_title') ?></strong>
        <div class="small mt-1"><?= t('surveys_rate_saved_text') ?></div>
      </div>
    <?php } elseif ($survey->rating !== null) { ?>
      <div class="alert alert-info rounded-4 py-2 small mb-3">
        <i class="bi bi-star-fill text-warning ms-1"></i> <?= t('surveys_rate_recorded') ?> <strong><?= t('surveys_rate_of_5', ['rating' => (int)$survey->rating]) ?></strong>
      </div>
    <?php } ?>

    <?php if ($error !== '') { ?>
      <div class="alert alert-danger small"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    <?php } ?>

    <?php if (($survey->status ?? 'active') === 'active' && $survey->rating === null) { ?>
    <form method="POST" action="<?= url('surveys/submit') ?>">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="token" value="<?= htmlspecialchars((string)($data['token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="rating" id="ratingInput" value="<?= $currentRating ?>">

      <div class="d-flex justify-content-center gap-2 mb-2" dir="ltr" id="starsGroup">
        <?php for ($i = 1; $i <= 5; $i++) { ?>
          <button type="button"
                  class="star-btn <?= $i <= $currentRating ? 'active' : '' ?>"
                  data-val="<?= $i ?>">
            <i class="bi bi-star-fill"></i>
          </button>
        <?php } ?>
      </div>

      <div class="small fw-bold text-primary mb-4" id="ratingText" style="min-height: 20px;"></div>

      <div class="text-end mb-4">
        <label class="form-label small fw-bold"><?= t('surveys_rate_notes_label') ?></label>
        <textarea name="comment" class="form-control" rows="3" style="border-radius: 12px;"
                  placeholder="<?= t('surveys_rate_notes_placeholder') ?>"><?= htmlspecialchars((string)($survey->comment ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
      </div>

      <button type="submit" class="btn btn-primary w-100 py-2 fw-bold" style="border-radius: 12px;">
        <i class="bi bi-send-check ms-1"></i> <?= t('surveys_rate_submit') ?>
      </button>
    </form>
    <?php } elseif (($survey->status ?? '') !== 'active' && $survey->rating === null) { ?>
      <div class="alert alert-warning rounded-4 py-3 mb-0"><?= t('surveys_rate_reopened') ?></div>
    <?php } ?>
  <?php } ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  const btns  = document.querySelectorAll('.star-btn');
  const input = document.getElementById('ratingInput');
  const label = document.getElementById('ratingText');
  if (!btns.length || !input) return;

  const names = {
    1: <?= json_encode(t('surveys_rate_1'), JSON_UNESCAPED_UNICODE) ?>,
    2: <?= json_encode(t('surveys_rate_2'), JSON_UNESCAPED_UNICODE) ?>,
    3: <?= json_encode(t('surveys_rate_3'), JSON_UNESCAPED_UNICODE) ?>,
    4: <?= json_encode(t('surveys_rate_4'), JSON_UNESCAPED_UNICODE) ?>,
    5: <?= json_encode(t('surveys_rate_5'), JSON_UNESCAPED_UNICODE) ?>
  };

  function render(val) {
    btns.forEach(b => {
      const v = parseInt(b.getAttribute('data-val'), 10);
      b.classList.toggle('active', v <= val);
    });
    if (label) label.textContent = names[val] || <?= json_encode(t('surveys_rate_choose'), JSON_UNESCAPED_UNICODE) ?>;
  }

  btns.forEach(b => {
    b.addEventListener('click', function () {
      const val = parseInt(this.getAttribute('data-val'), 10);
      input.value = val;
      render(val);
    });
  });

  render(parseInt(input.value || '0', 10));
});
</script>
</body>
</html>