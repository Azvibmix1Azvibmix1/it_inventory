<?php
// app/views/assets/distribution_map.php — خريطة التوزيع البصرية بالمربعات
// نظرة عامة ← أنواع الأجهزة ← المقرات ← تفاصيل التوزيع (بالضغط فقط)
require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$map = is_array($data['map'] ?? null) ? $data['map'] : [];
$selected = $data['selected'] ?? null;
$selectedId = (int)($selected->id ?? 0);
$typeOptions = is_array($data['type_options'] ?? null) ? $data['type_options'] : [];
$openCampus = trim((string)($data['open_campus'] ?? ''));
$canLabs = !empty($data['can_labs']);
$canClassrooms = !empty($data['can_classrooms']);
$canPlaces = !empty($data['can_places']);
$canAssets = !empty($data['can_assets']);
$campuses = is_array($map['campuses'] ?? null) ? $map['campuses'] : [];
$netTotal = max(0, (int)($map['net_total'] ?? 0));
$oldClass = function (int $pct): string {
  if ($pct >= 50) return 'is-old-high';
  if ($pct >= 20) return 'is-old-mid';
  return 'is-old-low';
};
$placeSquare = function (array $place, string $kind, string $campusKey, int $idx) use ($oldClass, $canLabs, $canClassrooms, $canPlaces) {
  $panelId = 'vmap-place-' . $kind . '-' . $idx;
  $isPlace = in_array($kind, ['warehouse', 'office'], true);
  $icon = $kind === 'lab' ? 'bi-pc-display' : ($kind === 'office' ? 'bi-briefcase' : ($kind === 'warehouse' ? 'bi-box-seam' : 'bi-door-open'));
  $href = $kind === 'lab'
    ? url('labs/show', ['id' => '']) . (int)$place['id']
    : ($isPlace ? url('places/show', ['id' => '']) . (int)$place['id']
       : url('classrooms/show', ['id' => '']) . (int)$place['id']);
  $canOpen = $kind === 'lab' ? $canLabs : ($isPlace ? $canPlaces : $canClassrooms);
  $kindLabel = $kind === 'lab' ? t('dist_kind_lab') : ($isPlace ? t('places_type_' . $kind) : t('dist_kind_classroom'));
  ?>
  <div class="vmap-place-wrap">
    <button type="button" class="vmap-square vmap-place <?= $oldClass((int)$place['old_pct']) ?>"
            data-vmap-place="<?= h($panelId) ?>" aria-expanded="false" aria-controls="<?= h($panelId) ?>">
      <span class="vmap-square-kind"><i class="bi <?= $icon ?> ms-1"></i><?= h($kindLabel) ?></span>
      <span class="vmap-square-name"><?= h($place['name'] !== '' ? $place['name'] : '—') ?></span>
      <?php if (($place['building'] ?? '') !== ''): ?>
        <span class="vmap-square-sub"><?= h($place['building']) ?></span>
      <?php endif; ?>
      <span class="vmap-square-total"><?= (int)$place['total'] ?> <small><?= t('specs_usage_device_word') ?></small></span>
      <span class="vmap-old-badge"><?= t('vmap_old_pct', ['pct' => (int)$place['old_pct']]) ?></span>
    </button>
    <div class="vmap-place-detail" id="<?= h($panelId) ?>" hidden>
      <div class="fw-bold small mb-1"><?= t('vmap_types_inside') ?></div>
      <?php if (empty($place['types'])): ?>
        <div class="td-muted small"><?= t('vmap_no_types') ?></div>
      <?php endif; ?>
      <?php foreach (($place['types'] ?? []) as $tp): ?>
      <div class="vmap-type-row">
        <a class="text-decoration-none fw-bold" href="<?= url('assets/distribution_map', ['spec_id' => (int)$tp['id']]) ?>"><?= h($tp['name'] !== '' ? $tp['name'] : '—') ?></a>
        <span class="td-muted small"><?= t('specs_tier_' . $tp['tier']) ?></span>
        <strong><?= (int)$tp['devices'] ?></strong>
      </div>
      <?php endforeach; ?>
      <?php if ($canOpen && (int)$place['id'] > 0): ?>
      <a class="btn btn-light border btn-sm btn-soft mt-2" href="<?= h($href) ?>">
        <i class="bi bi-box-arrow-up-left ms-1"></i><?= t('vmap_open_place') ?>
      </a>
      <?php endif; ?>
    </div>
  </div>
  <?php
};
?>

<div class="page-wrap">
  <nav aria-label="breadcrumb" class="no-print">
    <ol class="breadcrumb vmap-breadcrumb">
      <li class="breadcrumb-item"><a href="<?= url('assets/distribution_map') ?>"><?= t('vmap_crumb_overview') ?></a></li>
      <li class="breadcrumb-item"><a href="<?= url('assets/index', ['view' => 'catalog']) ?>"><?= t('vmap_crumb_types') ?></a></li>
      <?php if ($selected !== null): ?>
      <li class="breadcrumb-item"><a href="<?= url('assets/spec_distribution', ['id' => $selectedId]) ?>"><?= h($selected->name ?? '') ?></a></li>
      <?php endif; ?>
      <li class="breadcrumb-item"><a href="<?= url('assets/distribution_map', $selectedId > 0 ? ['spec_id' => $selectedId] : []) ?>"><?= t('vmap_crumb_campuses') ?></a></li>
      <li class="breadcrumb-item active" aria-current="page" id="vmapCrumbDetail"><?= t('vmap_crumb_detail') ?></li>
    </ol>
  </nav>

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-grid-3x3-gap text-primary ms-2"></i> <?= t('vmap_title') ?>
        <?php if ($selected !== null): ?>— <?= h($selected->name ?? '') ?><?php endif; ?>
      </h1>
      <div class="page-sub">
        <?= $selected !== null ? t('vmap_sub_filtered') : t('vmap_sub_all') ?>
        · <?= t('vmap_hint_click') ?>
      </div>
    </div>
    <div class="page-actions no-print">
      <a href="<?= url('assets/index', ['view' => 'catalog']) ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-collection ms-1"></i> <?= t('dist_back_catalog') ?>
      </a>
      <?php if ($selected !== null): ?>
      <a href="<?= url('assets/distribution_map') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-x-circle ms-1"></i> <?= t('vmap_clear_filter') ?>
      </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('asset_msg'); flash('access_denied'); } ?>

  <!-- اختيار نوع لتظليل أماكنه -->
  <form method="get" action="<?= url('assets/distribution_map') ?>" class="cardx mb-3 no-print">

    <div class="cardx-body d-flex flex-wrap gap-2 align-items-center">
      <label class="fw-bold" for="vmapSpecSelect"><i class="bi bi-funnel ms-1 text-primary"></i><?= t('vmap_pick_type') ?></label>
      <select id="vmapSpecSelect" name="spec_id" class="form-select select-soft" style="flex:1;min-width:220px"
              onchange="this.form.submit()">
        <option value="0"><?= t('vmap_all_types') ?></option>
        <?php foreach ($typeOptions as $opt): ?>
        <option value="<?= (int)$opt['id'] ?>" <?= (int)$opt['id'] === $selectedId ? 'selected' : '' ?>>
          <?= h($opt['name'] !== '' ? $opt['name'] : '—') ?> (<?= (int)$opt['total'] ?>)
        </option>
        <?php endforeach; ?>
      </select>
      <span class="td-muted small">
        <?= t('vmap_net_total') ?>: <strong><?= $netTotal ?></strong>
        · <?= (int)($map['types_count'] ?? 0) ?> <?= t('dist_types_count') ?>
        · <?= count($campuses) ?> <?= t('specs_export_campuses') ?>
        · <?= t('vmap_old_pct', ['pct' => (int)($map['old_pct'] ?? 0)]) ?>
      </span>
    </div>
  </form>

  <!-- طريقة العدّ ومنع التكرار -->
  <details class="cardx mb-3 no-print">
    <summary class="cardx-body fw-bold" style="cursor:pointer">
      <i class="bi bi-calculator ms-1 text-primary"></i><?= t('vmap_counting_title') ?>
      <?php if ((int)($map['deduct_total'] ?? 0) > 0): ?>
        <span class="badgex warn"><?= t('vmap_deducted', ['count' => (int)$map['deduct_total']]) ?></span>
      <?php endif; ?>
    </summary>
    <div class="cardx-body pt-0 small">
      <?php
        $countLabs = 0; $countRooms = 0; $countPlaces = 0; $countAssets = 0;
        foreach ($campuses as $c) {
          $countLabs += (int)($c['labs'] ?? 0);
          $countRooms += (int)($c['classrooms'] ?? 0);
          $countPlaces += (int)($c['places'] ?? 0);
          $countAssets += (int)($c['assets'] ?? 0);
        }
        $deductTotal = (int)($map['deduct_total'] ?? 0);
      ?>
      <ul class="mb-1">
        <li><?= t('vmap_count_total_line', ['net' => $netTotal]) ?></li>
        <li><?= t('vmap_count_from_line', ['labs' => $countLabs, 'classrooms' => $countRooms, 'places' => $countPlaces, 'assets' => $countAssets]) ?></li>
        <li><?= $deductTotal > 0
          ? t('vmap_count_dup', ['deduct' => $deductTotal, 'net' => $netTotal])
          : t('vmap_count_no_dup', ['net' => $netTotal]) ?></li>
      </ul>
      <?php if (!empty($map['duplicates'])): ?>
      <div class="fw-bold mt-2"><i class="bi bi-exclamation-triangle text-warning ms-1"></i><?= t('vmap_dup_confirmed') ?></div>
      <ul class="mb-1">
        <?php foreach (array_slice($map['duplicates'], 0, 20) as $dup): ?>
        <li>
          <bdi class="serial-bidi fw-bold" dir="ltr"><?= h($dup['serial']) ?></bdi> —
          <?php foreach ($dup['sources'] as $si => $src): ?>
            <?= $si > 0 ? ' + ' : '' ?><?= t(($src['kind'] ?? '') === 'asset' ? 'dist_kind_asset' : ((($src['kind'] ?? '') === 'place') ? 'dist_in_places' : 'dist_kind_classroom')) ?>: <?= !empty($src['visible']) ? h($src['label']) : t('vmap_dup_hidden_place') ?><?= !empty($src['visible']) && trim((string)($src['campus'] ?? '')) !== '' ? ' (' . h($src['campus']) . ')' : '' ?>
          <?php endforeach; ?>
          (<?= t('vmap_dup_extra', ['count' => (int)$dup['extra']]) ?>)
        </li>
        <?php endforeach; ?>
        <?php if (count($map['duplicates']) > 20): ?>
        <li><?= h(t('vmap_dup_more', ['count' => count($map['duplicates']) - 20])) ?></li>
        <?php endif; ?>
      </ul>
      <?php endif; ?>
      <?php if (!empty($map['possible_duplicates'])): ?>
      <div class="fw-bold mt-2"><i class="bi bi-question-circle text-warning ms-1"></i><?= t('vmap_dup_possible') ?></div>
      <ul class="mb-0">
        <?php foreach ($map['possible_duplicates'] as $pd): ?>
        <li><bdi class="serial-bidi" dir="ltr"><?= h($pd['tag']) ?></bdi><?= $pd['serial'] !== '' ? ' · <bdi class="serial-bidi" dir="ltr">' . h($pd['serial']) . '</bdi>' : '' ?>
          — <?= h($pd['spec_name']) ?> · <?= t('dist_kind_lab') ?>: <?= h($pd['lab']) ?>
          <?= $pd['campus'] !== '' ? '(' . h($pd['campus']) . ')' : '' ?></li>
        <?php endforeach; ?>
      </ul>
      <div class="td-muted"><?= t('vmap_dup_possible_hint') ?></div>
      <?php endif; ?>
      <?php if ((int)($map['hidden_total'] ?? 0) > 0): ?>
      <div class="td-muted mt-2"><i class="bi bi-eye-slash ms-1"></i><?= t('dist_hidden_line', ['count' => (int)$map['hidden_total']]) ?></div>
      <?php endif; ?>
    </div>
  </details>

  <div class="dist-legend mb-2 no-print">
    <span><span class="dist-dot dist-seg-labs"></span><?= t('dist_in_labs') ?></span>
    <span><span class="dist-dot dist-seg-classrooms"></span><?= t('dist_in_classrooms') ?></span>
    <span><span class="dist-dot dist-seg-places"></span><?= t('dist_in_places') ?></span>
    <span><span class="dist-dot dist-seg-assets"></span><?= t('dist_in_assets') ?></span>
    <span class="td-muted"><?= t('vmap_old_legend') ?></span>
  </div>

  <?php if ($campuses === [] || $netTotal === 0): ?>
  <div class="cardx mb-3"><div class="cardx-body text-center py-5 td-muted">
    <i class="bi bi-grid-3x3-gap fs-1 d-block mb-2 opacity-50"></i>
    <?= t('vmap_empty') ?>
  </div></div>
  <?php else: ?>

  <!-- مربعات المقرات -->
  <div class="vmap-grid" id="vmapCampusGrid">
    <?php foreach ($campuses as $ci => $campus): ?>
    <?php
      $campusName = ($campus['name'] ?? '') !== '' ? $campus['name'] : t('dist_no_campus');
      $share = $netTotal > 0 ? (int)round((int)$campus['total'] * 100 / $netTotal) : 0;
      $isOpen = $openCampus !== '' && mb_strtolower($openCampus) === (string)$campus['key'];
    ?>
    <button type="button" class="vmap-square vmap-campus <?= $oldClass((int)$campus['old_pct']) ?>"
            data-vmap-campus="vmap-campus-<?= $ci ?>" data-campus-name="<?= h($campusName) ?>"
            aria-expanded="<?= $isOpen ? 'true' : 'false' ?>" aria-controls="vmap-campus-<?= $ci ?>">
      <span class="vmap-square-kind"><i class="bi bi-building ms-1"></i><?= t('specs_filter_campus_label') ?></span>
      <span class="vmap-square-name"><?= h($campusName) ?></span>
      <span class="vmap-square-total"><?= (int)$campus['total'] ?> <small><?= t('specs_usage_device_word') ?> · <?= $share ?>%</small></span>
      <span class="vmap-square-break">
        <span><span class="dist-dot dist-seg-labs"></span><?= t('specs_usage_labs_short') ?> <?= (int)$campus['labs'] ?></span>
        <span><span class="dist-dot dist-seg-classrooms"></span><?= t('specs_usage_classrooms_short') ?> <?= (int)$campus['classrooms'] ?></span>
        <span><span class="dist-dot dist-seg-places"></span><?= t('specs_usage_places_short') ?> <?= (int)($campus['places'] ?? 0) ?></span>
        <span><span class="dist-dot dist-seg-assets"></span><?= t('specs_usage_custody_short') ?> <?= (int)$campus['assets'] ?></span>
      </span>
      <span class="vmap-square-sub">
        <?= count($campus['lab_place_ids'] ?? $campus['lab_places']) ?> <?= t('dist_labs_places') ?> ·
        <?= count($campus['room_place_ids'] ?? $campus['room_places']) ?> <?= t('dist_rooms_places') ?> ·
        <?= count($campus['place_place_ids'] ?? ($campus['place_places'] ?? [])) ?> <?= t('dist_places_places') ?> ·
        <?= (int)$campus['types_count'] ?> <?= t('dist_types_count') ?>
      </span>
      <span class="vmap-old-badge"><?= t('vmap_old_pct', ['pct' => (int)$campus['old_pct']]) ?></span>
    </button>
    <?php endforeach; ?>
  </div>

  <!-- تفاصيل كل مقر: تظهر بالضغط فقط -->
  <?php foreach ($campuses as $ci => $campus): ?>
  <?php
    $campusName = ($campus['name'] ?? '') !== '' ? $campus['name'] : t('dist_no_campus');
    $isOpen = $openCampus !== '' && mb_strtolower($openCampus) === (string)$campus['key'];
  ?>
  <section class="cardx mb-3 vmap-campus-panel" id="vmap-campus-<?= $ci ?>" <?= $isOpen ? '' : 'hidden' ?>>
    <div class="cardx-body">
      <div class="cardx-title">
        <i class="bi bi-building text-primary ms-1"></i><?= h($campusName) ?>
        <span class="td-muted small fw-normal">— <?= (int)$campus['total'] ?> <?= t('specs_usage_device_word') ?> · <?= t('vmap_hint_place') ?></span>
      </div>
      <?php if ((int)($campus['hidden_detail'] ?? 0) > 0): ?>
      <div class="td-muted small mt-1"><i class="bi bi-eye-slash ms-1"></i><?= t('vmap_campus_hidden_line', [
        'visible' => (int)($campus['visible_detail'] ?? 0),
        'hidden' => (int)$campus['hidden_detail'],
        'total' => (int)$campus['total'],
      ]) ?></div>
      <?php endif; ?>

      <?php if (!empty($campus['lab_places'])): ?>
      <div class="fw-bold small mt-2 mb-1"><i class="bi bi-pc-display ms-1"></i><?= t('specs_usage_labs_title') ?></div>
      <div class="vmap-grid vmap-grid-places">
        <?php foreach ($campus['lab_places'] as $pi => $place): ?>
          <?php $placeSquare($place, 'lab', (string)$campus['key'], $ci * 10000 + $pi); ?>
        <?php endforeach; ?>
      </div>
      <?php elseif ((int)$campus['labs'] > 0): ?>
      <div class="td-muted small mt-2"><i class="bi bi-eye-slash ms-1"></i><?= h(t('specs_hidden_details', ['count' => (int)$campus['labs']])) ?> (<?= t('specs_usage_labs_short') ?>)</div>
      <?php endif; ?>

      <?php if (!empty($campus['room_places'])): ?>
      <div class="fw-bold small mt-3 mb-1"><i class="bi bi-door-open ms-1"></i><?= t('specs_usage_classrooms_title') ?></div>
      <div class="vmap-grid vmap-grid-places">
        <?php foreach ($campus['room_places'] as $pi => $place): ?>
          <?php $placeSquare($place, 'classroom', (string)$campus['key'], $ci * 10000 + 5000 + $pi); ?>
        <?php endforeach; ?>
      </div>
      <?php elseif ((int)$campus['classrooms'] > 0): ?>
      <div class="td-muted small mt-2"><i class="bi bi-eye-slash ms-1"></i><?= h(t('specs_hidden_details', ['count' => (int)$campus['classrooms']])) ?> (<?= t('specs_usage_classrooms_short') ?>)</div>
      <?php endif; ?>

      <?php if (!empty($campus['place_places'])): ?>
      <div class="fw-bold small mt-3 mb-1"><i class="bi bi-box-seam ms-1"></i><?= t('specs_usage_places_title') ?></div>
      <div class="vmap-grid vmap-grid-places">
        <?php foreach ($campus['place_places'] as $pi => $place): ?>
          <?php $placeSquare($place, in_array((string)($place['place_type'] ?? ''), ['warehouse', 'office'], true) ? (string)$place['place_type'] : 'warehouse', (string)$campus['key'], $ci * 10000 + 7000 + $pi); ?>
        <?php endforeach; ?>
      </div>
      <?php elseif ((int)($campus['places'] ?? 0) > 0): ?>
      <div class="td-muted small mt-2"><i class="bi bi-eye-slash ms-1"></i><?= h(t('specs_hidden_details', ['count' => (int)$campus['places']])) ?> (<?= t('specs_usage_places_short') ?>)</div>
      <?php endif; ?>

      <?php if ((int)$campus['assets'] > 0 || !empty($campus['asset_rows'])): ?>
      <div class="fw-bold small mt-3 mb-1"><i class="bi bi-person-badge ms-1"></i><?= t('specs_usage_individual') ?></div>
      <div class="vmap-grid vmap-grid-places">
        <div class="vmap-place-wrap">
          <button type="button" class="vmap-square vmap-place"
                  data-vmap-place="vmap-assets-<?= $ci ?>" aria-expanded="false" aria-controls="vmap-assets-<?= $ci ?>">
            <span class="vmap-square-kind"><i class="bi bi-person-badge ms-1"></i><?= t('dist_in_assets') ?></span>
            <span class="vmap-square-name"><?= h($campusName) ?></span>
            <span class="vmap-square-total"><?= (int)$campus['assets'] ?> <small><?= t('dist_assets_places') ?></small></span>
          </button>
          <div class="vmap-place-detail" id="vmap-assets-<?= $ci ?>" hidden>
            <?php if (empty($campus['asset_rows'])): ?>
              <div class="td-muted small"><?= t('dist_outside_scope_hint') ?></div>
            <?php endif; ?>
            <?php foreach (array_slice($campus['asset_rows'], 0, 50) as $asset): ?>
            <div class="vmap-type-row">
              <?php if ($canAssets): ?>
                <a class="text-decoration-none fw-bold" href="<?= url('assets/show', ['id' => (int)$asset['id']]) ?>"><?= h(($asset['tag'] ?? '') !== '' ? $asset['tag'] : ('#' . (int)$asset['id'])) ?></a>
              <?php else: ?>
                <strong><?= h(($asset['tag'] ?? '') !== '' ? $asset['tag'] : ('#' . (int)$asset['id'])) ?></strong>
              <?php endif; ?>
              <span class="td-muted small">
                <?= h($asset['spec_name'] ?? '') ?>
                <?php if (($asset['serial'] ?? '') !== ''): ?>· <bdi class="serial-bidi" dir="ltr"><?= h($asset['serial']) ?></bdi><?php endif; ?>
                <?= ($asset['assigned'] ?? '') !== '' ? '· ' . t('dist_custody') . ': ' . h($asset['assigned']) : '' ?>
                <?= ($asset['location'] ?? '') !== '' ? '· ' . h($asset['location']) : '' ?>
              </span>
              <?php if (!empty($asset['is_duplicate_deducted'])): ?>
              <span class="badgex warn"><?= t('vmap_asset_duplicate_badge') ?></span>
              <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (count($campus['asset_rows']) > 50): ?>
              <div class="td-muted small py-1"><?= str_replace('%d', (string)(count($campus['asset_rows']) - 50), t('specs_usage_more')) ?></div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <?php if (empty($campus['lab_places']) && empty($campus['room_places']) && empty($campus['place_places']) && (int)$campus['assets'] === 0): ?>
        <div class="td-muted small py-2"><?= t('vmap_no_places') ?></div>
      <?php endif; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <?php endif; ?>
</div>

<script>
(function () {
  var crumb = document.getElementById('vmapCrumbDetail');
  var crumbDefault = crumb ? crumb.textContent : '';
  function toggle(btn, panel, groupSelector) {
    var willOpen = panel.hidden;
    document.querySelectorAll(groupSelector).forEach(function (other) {
      if (other !== panel) other.hidden = true;
    });
    document.querySelectorAll('[aria-controls]').forEach(function (b) {
      var target = document.getElementById(b.getAttribute('aria-controls'));
      if (target && target.matches(groupSelector)) b.setAttribute('aria-expanded', 'false');
    });
    panel.hidden = !willOpen;
    btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
    btn.classList.toggle('is-active', willOpen);
    return willOpen;
  }
  document.querySelectorAll('[data-vmap-campus]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var panel = document.getElementById(btn.getAttribute('data-vmap-campus'));
      if (!panel) return;
      var opened = toggle(btn, panel, '.vmap-campus-panel');
      document.querySelectorAll('[data-vmap-campus]').forEach(function (b) {
        if (b !== btn) b.classList.remove('is-active');
      });
      if (crumb) crumb.textContent = opened
        ? btn.getAttribute('data-campus-name') : crumbDefault;
      if (opened) panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    });
    if (btn.getAttribute('aria-expanded') === 'true') {
      btn.classList.add('is-active');
      if (crumb) crumb.textContent = btn.getAttribute('data-campus-name');
    }
  });
  document.querySelectorAll('[data-vmap-place]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var panel = document.getElementById(btn.getAttribute('data-vmap-place'));
      if (!panel) return;
      var section = btn.closest('.vmap-campus-panel');
      var willOpen = panel.hidden;
      if (section) {
        section.querySelectorAll('.vmap-place-detail').forEach(function (other) {
          if (other !== panel) other.hidden = true;
        });
        section.querySelectorAll('[data-vmap-place]').forEach(function (b) {
          if (b !== btn) { b.setAttribute('aria-expanded', 'false'); b.classList.remove('is-active'); }
        });
      }
      panel.hidden = !willOpen;
      btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
      btn.classList.toggle('is-active', willOpen);
    });
  });
})();
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
