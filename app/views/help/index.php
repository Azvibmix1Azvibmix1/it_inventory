<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<?php
  $help    = $data['help'] ?? [];
  $profile = $help['profile'] ?? 'general';
  $h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
  $link = function (array $item, array $extra = []) use ($h): string {
      $params = array_merge($item['params'] ?? [], $extra);
      $url = 'index.php?page=' . ($item['route'] ?? 'dashboard/index');
      if ($params !== []) {
          $url .= '&' . http_build_query($params);
      }
      return $h($url);
  };
?>

<div class="page-wrap help-page">
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-question-circle text-primary ms-2"></i> <?= t('help_title') ?>
      </h1>
      <div class="page-sub"><?= t('help_sub_' . $profile) ?></div>
    </div>
  </div>

  <!-- بحث بالمساعدة -->
  <div class="cardx mb-3">
    <div class="cardx-body">
      <div class="input-group">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" id="helpSearch" class="form-control" autocomplete="off"
               placeholder="<?= $h(t('help_search_placeholder')) ?>"
               aria-label="<?= $h(t('help_search_placeholder')) ?>">
      </div>
    </div>
  </div>

  <div id="helpNoResults" class="alert alert-warning d-none"><?= t('help_no_results') ?></div>

  <!-- أقسامك بالنظام -->
  <?php if (!empty($help['sections'])): ?>
  <section class="help-group mb-4">
    <h2 class="help-group-title"><i class="bi bi-grid ms-1"></i> <?= t('help_sections_title') ?></h2>
    <div class="row g-3">
      <?php foreach ($help['sections'] as $sec): ?>
      <div class="col-12 col-md-6 col-xl-4 help-item"
           data-search="<?= $h(t('help_sec_' . $sec['id'] . '_title') . ' ' . t('help_sec_' . $sec['id'] . '_body')) ?>">
        <div class="cardx h-100">
          <div class="cardx-body d-flex flex-column">
            <div class="d-flex align-items-center gap-2 mb-2">
              <span class="help-icon"><i class="bi <?= $h($sec['icon']) ?>"></i></span>
              <div class="fw-bold"><?= t('help_sec_' . $sec['id'] . '_title') ?></div>
            </div>
            <p class="small td-muted flex-grow-1 mb-3"><?= t('help_sec_' . $sec['id'] . '_body') ?></p>
            <div>
              <a class="btn btn-outline-primary btn-soft btn-sm" href="<?= $link($sec) ?>">
                <?= t('help_go') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?>"></i>
              </a>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- أهم مهامك خطوة بخطوة -->
  <?php if (!empty($help['tasks'])): ?>
  <section class="help-group mb-4">
    <h2 class="help-group-title"><i class="bi bi-list-check ms-1"></i> <?= t('help_tasks_title') ?></h2>
    <div class="cardx">
      <?php foreach ($help['tasks'] as $i => $task): ?>
      <details class="help-details help-item" <?= $i === 0 ? 'open' : '' ?>
               data-search="<?= $h(t('help_task_' . $task['id'] . '_title') . ' ' . t('help_task_' . $task['id'] . '_steps')) ?>">
        <summary>
          <span class="help-step-num"><?= $i + 1 ?></span>
          <span class="fw-bold"><?= t('help_task_' . $task['id'] . '_title') ?></span>
          <i class="bi bi-chevron-down help-chevron"></i>
        </summary>
        <div class="help-details-body">
          <ol class="help-steps">
            <?php foreach (explode("\n", t('help_task_' . $task['id'] . '_steps')) as $step): ?>
              <?php if (trim($step) !== ''): ?><li><?= $h(trim($step)) ?></li><?php endif; ?>
            <?php endforeach; ?>
          </ol>
          <a class="btn btn-outline-primary btn-soft btn-sm" href="<?= $link($task) ?>">
            <?= t('help_go') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?>"></i>
          </a>
        </div>
      </details>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- أسئلة تتكرر كثير -->
  <?php if (!empty($help['faqs'])): ?>
  <section class="help-group mb-4">
    <h2 class="help-group-title"><i class="bi bi-patch-question ms-1"></i> <?= t('help_faq_title') ?></h2>
    <div class="cardx">
      <?php foreach ($help['faqs'] as $faq): ?>
      <details class="help-details help-item"
               data-search="<?= $h(t('help_faq_' . $faq['id'] . '_q') . ' ' . t('help_faq_' . $faq['id'] . '_a')) ?>">
        <summary>
          <span class="fw-bold"><?= t('help_faq_' . $faq['id'] . '_q') ?></span>
          <i class="bi bi-chevron-down help-chevron"></i>
        </summary>
        <div class="help-details-body">
          <p class="small td-muted mb-3"><?= t('help_faq_' . $faq['id'] . '_a') ?></p>
          <a class="btn btn-outline-primary btn-soft btn-sm" href="<?= $link($faq) ?>">
            <?= t('help_go') ?> <i class="bi bi-arrow-<?= currentLang() === 'ar' ? 'left' : 'right' ?>"></i>
          </a>
        </div>
      </details>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- الجولة التعريفية + التواصل -->
  <div class="row g-3 mb-4">
    <?php if (!empty($help['tours'])): ?>
    <div class="col-12 col-lg-7">
      <div class="cardx h-100">
        <div class="cardx-body">
          <div class="fw-bold mb-1"><i class="bi bi-compass text-primary ms-1"></i> <?= t('help_tours_title') ?></div>
          <p class="small td-muted mb-3"><?= t('help_tours_body') ?></p>
          <div class="d-flex flex-wrap gap-2">
            <?php foreach ($help['tours'] as $tour): ?>
            <a class="btn btn-light border btn-soft btn-sm" href="<?= $link($tour, ['tour' => '1']) ?>">
              <i class="bi bi-play-circle ms-1"></i> <?= t('help_tour_' . $tour['id']) ?>
            </a>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <div class="col-12 <?= !empty($help['tours']) ? 'col-lg-5' : '' ?>">
      <div class="cardx h-100">
        <div class="cardx-body">
          <div class="fw-bold mb-1"><i class="bi bi-headset text-primary ms-1"></i> <?= t('help_contact_title') ?></div>
          <p class="small td-muted mb-3">
            <?= t('help_contact_body') ?>
            <?php if (!empty($help['contact']['org'])): ?>
              <span class="d-block mt-1 fw-bold"><?= $h($help['contact']['org']) ?></span>
            <?php endif; ?>
          </p>
          <div class="d-flex flex-wrap gap-2">
            <?php if (!empty($help['contact']['email'])): ?>
            <a class="btn btn-outline-primary btn-soft btn-sm" href="mailto:<?= $h($help['contact']['email']) ?>">
              <i class="bi bi-envelope ms-1"></i> <?= t('help_contact_email') ?>
            </a>
            <?php endif; ?>
            <?php if (!empty($help['can_open_ticket'])): ?>
            <a class="btn btn-primary btn-soft btn-sm" href="index.php?page=tickets/add">
              <i class="bi bi-ticket-perforated ms-1"></i> <?= t('help_contact_ticket') ?>
            </a>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
// بحث المساعدة: يفلتر الأقسام والمهام والأسئلة بنفس الصفحة،
// مع تطبيع عربي بسيط (همزات، ة/ه، ي/ى، تشكيل) عشان البحث يلقى بسرعة
(function () {
  var input = document.getElementById('helpSearch');
  if (!input) return;
  var items = Array.prototype.slice.call(document.querySelectorAll('.help-item'));
  var groups = Array.prototype.slice.call(document.querySelectorAll('.help-group'));
  var noResults = document.getElementById('helpNoResults');

  function norm(s) {
    return (s || '').toLowerCase()
      .replace(/[ً-ٰٟ]/g, '')
      .replace(/[إأآا]/g, 'ا')
      .replace(/ة/g, 'ه')
      .replace(/ى/g, 'ي')
      .replace(/ؤ/g, 'و')
      .replace(/ئ/g, 'ي');
  }
  items.forEach(function (el) { el._helpText = norm(el.getAttribute('data-search') || ''); });

  input.addEventListener('input', function () {
    var q = norm(input.value.trim());
    var words = q.split(/\s+/).filter(Boolean);
    var visible = 0;
    items.forEach(function (el) {
      var show = words.every(function (w) { return el._helpText.indexOf(w) !== -1; });
      el.classList.toggle('d-none', !show);
      if (show) {
        visible++;
        if (q && el.tagName === 'DETAILS') el.open = true;
      }
    });
    groups.forEach(function (g) {
      var any = g.querySelector('.help-item:not(.d-none)');
      g.classList.toggle('d-none', !any);
    });
    if (noResults) noResults.classList.toggle('d-none', visible !== 0);
  });
})();
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
