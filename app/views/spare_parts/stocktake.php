<?php
// app/views/spare_parts/stocktake.php
// جرد مخزون قطع الغيار: بدء جلسة، عد فعلي، حفظ تقدم، إنهاء وتسوية، وسجل.

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('stocktakeCategoryLabel')) {
  function stocktakeCategoryLabel(string $key): string {
    return t('parts_cat_' . ($key !== '' ? $key : 'other'));
  }
}

if (!function_exists('stocktakeCategoryIcon')) {
  function stocktakeCategoryIcon(string $key): string {
    $map = [
      'memory' => 'bi-memory', 'storage' => 'bi-device-hdd', 'power' => 'bi-plug',
      'network' => 'bi-diagram-3', 'screen' => 'bi-display', 'cables' => 'bi-usb-plug',
      'accessories' => 'bi-mouse', 'internal' => 'bi-cpu',
      'consumable' => 'bi-droplet', 'other' => 'bi-box-seam',
    ];
    return $map[$key] ?? 'bi-box-seam';
  }
}

if (!function_exists('stocktakeStatusMeta')) {
  function stocktakeStatusMeta(string $status): array {
    return match ($status) {
      'completed' => ['ok', t('parts_stocktake_status_completed'), 'bi-check-circle'],
      'cancelled' => ['muted', t('parts_stocktake_status_cancelled'), 'bi-x-circle'],
      default => ['info', t('parts_stocktake_status_open'), 'bi-clipboard-check'],
    };
  }
}

if (!function_exists('stocktakeScopeLabel')) {
  function stocktakeScopeLabel($session): string {
    $parts = [];
    $category = trim((string)($session->category_filter ?? ''));
    $parts[] = $category !== ''
      ? stocktakeCategoryLabel($category)
      : t('parts_stocktake_all_categories');
    $locationId = (int)($session->location_id ?? 0);
    if ($locationId > 0) {
      $name = trim((string)($session->filter_location_name ?? ''));
      $parts[] = $name !== '' ? $name : t('parts_location_fallback', ['id' => $locationId]);
    } elseif ($locationId < 0) {
      $parts[] = t('parts_stocktake_no_location');
    } else {
      $parts[] = t('parts_all_locations');
    }
    return implode(' · ', $parts);
  }
}

$session = $data['session'] ?? null;
$items = is_array($data['items'] ?? null) ? $data['items'] : [];
$sessions = is_array($data['sessions'] ?? null) ? $data['sessions'] : [];
$locations = is_array($data['locations'] ?? null) ? $data['locations'] : [];
$categories = is_array($data['categories'] ?? null) ? $data['categories'] : [];
$canAdjust = !empty($data['can_adjust']);
$isOpen = $session && (string)($session->status ?? '') === 'open';
$canCount = $isOpen && $canAdjust;

// ملخص الجلسة المفتوحة من البنود المعروضة نفسها
$summary = ['total' => count($items), 'counted' => 0, 'uncounted' => 0,
            'matched' => 0, 'short' => 0, 'over' => 0];
foreach ($items as $item) {
  if (($item->actual_qty ?? null) === null) {
    $summary['uncounted']++;
    continue;
  }
  $diff = (int)$item->actual_qty - (int)($item->expected_qty ?? 0);
  $summary['counted']++;
  if ($diff === 0) $summary['matched']++;
  elseif ($diff < 0) $summary['short']++;
  else $summary['over']++;
}
$progressPct = $summary['total'] > 0
  ? (int)round($summary['counted'] / $summary['total'] * 100) : 0;
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-clipboard-check text-primary ms-2"></i> <?= t('parts_stocktake_title') ?>
      </h1>
      <div class="page-sub"><?= t('parts_stocktake_sub') ?></div>
    </div>
    <div class="page-actions no-print">
      <?php if ($session): ?>
        <a href="<?= url('spareparts/stocktake') ?>" class="btn btn-light border btn-soft">
          <i class="bi bi-clock-history ms-1"></i> <?= t('parts_stocktake_all_sessions') ?>
        </a>
      <?php endif; ?>
      <a href="<?= url('spareparts/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-return-right ms-1"></i> <?= t('parts_stocktake_back') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <?php if (!$session): ?>
    <?php if ($canAdjust): ?>
      <div class="cardx mb-3">
        <div class="cardx-body">
          <div class="cardx-title">
            <i class="bi bi-play-circle text-primary ms-1"></i> <?= t('parts_stocktake_start_title') ?>
          </div>
          <p class="td-muted"><?= t('parts_stocktake_start_sub') ?></p>
          <form method="post" action="<?= url('spareparts/stocktake_start') ?>" class="stocktake-start-form">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <div>
              <label class="form-label fw-bold" for="stocktakeCategory"><?= t('parts_category') ?></label>
              <select id="stocktakeCategory" name="category" class="form-select select-soft">
                <option value=""><?= t('parts_stocktake_all_categories') ?></option>
                <?php foreach ($categories as $category): ?>
                  <option value="<?= h($category) ?>"><?= h(stocktakeCategoryLabel((string)$category)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="form-label fw-bold" for="stocktakeLocation"><?= t('parts_location') ?></label>
              <select id="stocktakeLocation" name="location_id" class="form-select select-soft">
                <option value="0"><?= t('parts_all_locations') ?></option>
                <option value="-1"><?= t('parts_stocktake_no_location') ?></option>
                <?php foreach ($locations as $loc): ?>
                  <?php $lid = (int)($loc->id ?? 0); ?>
                  <option value="<?= $lid ?>">
                    <?= h((string)($loc->name_ar ?? $loc->name_en ?? t('parts_location_fallback', ['id' => $lid]))) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="stocktake-start-note">
              <label class="form-label fw-bold" for="stocktakeNote"><?= t('parts_stocktake_note_label') ?></label>
              <input id="stocktakeNote" name="note" class="form-control input-soft" maxlength="255"
                     placeholder="<?= h(t('parts_stocktake_note_ph')) ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-soft stocktake-start-btn">
              <i class="bi bi-clipboard-check ms-1"></i> <?= t('parts_stocktake_start_btn') ?>
            </button>
          </form>
        </div>
      </div>
    <?php else: ?>
      <div class="alert alert-info"><?= t('parts_stocktake_view_only') ?></div>
    <?php endif; ?>

    <div class="cardx">
      <div class="cardx-body">
        <div class="cardx-title">
          <i class="bi bi-clock-history text-primary ms-1"></i> <?= t('parts_stocktake_history') ?>
        </div>
        <?php if ($sessions === []): ?>
          <div class="text-center py-5 td-muted">
            <i class="bi bi-clipboard fs-1 d-block mb-2 opacity-50"></i>
            <?= t('parts_stocktake_history_empty') ?>
          </div>
        <?php else: ?>
          <div class="stocktake-history">
            <?php foreach ($sessions as $row): ?>
              <?php [$stCls, $stLbl, $stIcon] = stocktakeStatusMeta((string)($row->status ?? 'open')); ?>
              <article class="stocktake-history-row">
                <div class="min-w-0">
                  <div class="fw-bold">
                    <?= h(t('parts_stocktake_session_no', ['id' => (int)$row->id])) ?>
                    <span class="badgex <?= h($stCls) ?>"><i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?></span>
                  </div>
                  <div class="td-muted small">
                    <?= h(stocktakeScopeLabel($row)) ?>
                    · <span dir="ltr"><?= h(substr((string)($row->created_at ?? ''), 0, 16)) ?></span>
                    <?php if (trim((string)($row->creator_name ?? '')) !== ''): ?>
                      · <?= h(t('parts_stocktake_started_by', ['name' => (string)$row->creator_name])) ?>
                    <?php endif; ?>
                  </div>
                  <?php if (trim((string)($row->note ?? '')) !== ''): ?>
                    <div class="small"><?= h($row->note) ?></div>
                  <?php endif; ?>
                  <div class="stocktake-history-summary small">
                    <span><?= h(t('parts_stocktake_progress', [
                      'counted' => (int)($row->counted_items ?? 0),
                      'total' => (int)($row->total_items ?? 0),
                    ])) ?></span>
                    <span class="text-success fw-bold"><?= t('parts_stocktake_matched') ?>: <?= (int)($row->matched_items ?? 0) ?></span>
                    <span class="text-danger fw-bold"><?= t('parts_stocktake_short') ?>: <?= (int)($row->short_items ?? 0) ?></span>
                    <span class="text-warning fw-bold"><?= t('parts_stocktake_over') ?>: <?= (int)($row->over_items ?? 0) ?></span>
                  </div>
                </div>
                <a class="btn btn-light border btn-soft stocktake-open-btn"
                   href="<?= url('spareparts/stocktake', ['id' => (int)$row->id]) ?>">
                  <?= t('parts_stocktake_open_btn') ?>
                </a>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

  <?php else: ?>
    <?php [$stCls, $stLbl, $stIcon] = stocktakeStatusMeta((string)($session->status ?? 'open')); ?>
    <div class="cardx mb-3">
      <div class="cardx-body">
        <div class="d-flex align-items-start justify-content-between flex-wrap gap-2">
          <div>
            <div class="h4 fw-bold mb-1">
              <?= h(t('parts_stocktake_session_no', ['id' => (int)$session->id])) ?>
              <span class="badgex <?= h($stCls) ?>"><i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?></span>
            </div>
            <div class="td-muted">
              <strong><?= t('parts_stocktake_filter_label') ?>:</strong> <?= h(stocktakeScopeLabel($session)) ?>
              · <span dir="ltr"><?= h(substr((string)($session->created_at ?? ''), 0, 16)) ?></span>
              <?php if (trim((string)($session->creator_name ?? '')) !== ''): ?>
                · <?= h(t('parts_stocktake_started_by', ['name' => (string)$session->creator_name])) ?>
              <?php endif; ?>
              <?php if ((string)($session->status ?? '') !== 'open'
                        && trim((string)($session->completer_name ?? '')) !== ''): ?>
                · <?= h(t('parts_stocktake_completed_by', ['name' => (string)$session->completer_name])) ?>
              <?php endif; ?>
            </div>
            <?php if (trim((string)($session->note ?? '')) !== ''): ?>
              <div class="mt-1"><?= h($session->note) ?></div>
            <?php endif; ?>
          </div>
          <?php if ($canCount): ?>
            <form method="post" action="<?= url('spareparts/stocktake_cancel') ?>"
                  onsubmit="return confirm(<?= h(json_encode(t('parts_stocktake_cancel_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="session_id" value="<?= (int)$session->id ?>">
              <input type="hidden" name="version" value="<?= (int)($session->version ?? 1) ?>">
              <button type="submit" class="btn btn-outline-danger btn-soft stocktake-touch-btn">
                <i class="bi bi-x-circle ms-1"></i> <?= t('parts_stocktake_cancel_btn') ?>
              </button>
            </form>
          <?php endif; ?>
        </div>

        <div class="stocktake-summary mt-3" aria-live="polite">
          <div><strong id="stocktakeTotal" dir="ltr"><?= $summary['total'] ?></strong><span><?= t('parts_stocktake_total') ?></span></div>
          <div><strong id="stocktakeCounted" dir="ltr"><?= $summary['counted'] ?></strong><span><?= t('parts_stocktake_counted') ?></span></div>
          <div><strong id="stocktakeMatched" class="text-success" dir="ltr"><?= $summary['matched'] ?></strong><span><?= t('parts_stocktake_matched') ?></span></div>
          <div><strong id="stocktakeShort" class="text-danger" dir="ltr"><?= $summary['short'] ?></strong><span><?= t('parts_stocktake_short') ?></span></div>
          <div><strong id="stocktakeOver" class="text-warning" dir="ltr"><?= $summary['over'] ?></strong><span><?= t('parts_stocktake_over') ?></span></div>
          <div><strong id="stocktakeUncounted" dir="ltr"><?= $summary['uncounted'] ?></strong><span><?= t('parts_stocktake_uncounted') ?></span></div>
        </div>
        <div class="spare-stock-bar mt-3" role="progressbar" aria-valuemin="0" aria-valuemax="100"
             aria-valuenow="<?= $progressPct ?>" aria-label="<?= h(t('parts_stocktake_progress', [
               'counted' => $summary['counted'], 'total' => $summary['total'],
             ])) ?>">
          <span id="stocktakeProgressFill" class="spare-stock-fill" style="width: <?= $progressPct ?>%"></span>
        </div>
        <div id="stocktakeProgressText" class="small td-muted mt-1">
          <?= h(t('parts_stocktake_progress', ['counted' => $summary['counted'], 'total' => $summary['total']])) ?>
        </div>
      </div>
    </div>

    <div class="cardx mb-3 no-print">
      <div class="cardx-body stocktake-tools">
        <input id="stocktakeSearch" type="search" class="form-control input-soft"
               placeholder="<?= h(t('parts_stocktake_search_ph')) ?>" autocomplete="off">
        <div class="btn-group stocktake-filter-group" role="group" aria-label="<?= h(t('parts_stocktake_difference')) ?>">
          <button type="button" class="btn btn-light border active" data-stocktake-filter="all"><?= t('parts_stocktake_filter_all') ?></button>
          <button type="button" class="btn btn-light border" data-stocktake-filter="pending"><?= t('parts_stocktake_filter_pending') ?></button>
          <button type="button" class="btn btn-light border" data-stocktake-filter="diff"><?= t('parts_stocktake_filter_diff') ?></button>
          <button type="button" class="btn btn-light border" data-stocktake-filter="matched"><?= t('parts_stocktake_filter_matched') ?></button>
        </div>
      </div>
    </div>

    <form id="stocktakeForm" method="post" action="<?= url('spareparts/stocktake_save') ?>"
          data-finish-url="<?= url('spareparts/stocktake_finish') ?>">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="session_id" value="<?= (int)$session->id ?>">
      <input type="hidden" name="version" id="stocktakeVersion" value="<?= (int)($session->version ?? 1) ?>">
      <input type="hidden" name="expected_items" value="<?= count($items) ?>">

      <div class="cardx">
        <div class="cardx-body stocktake-items">
          <?php foreach ($items as $item): ?>
            <?php
              $partId = (int)($item->part_id ?? 0);
              $isCompleted = (string)($session->status ?? '') === 'completed';
              // المسجل هو لقطة بدء الجرد الثابتة، مو الرصيد الحالي
              $recorded = (int)($item->expected_qty ?? 0);
              $stockMoved = !$isCompleted
                && ($item->current_qty ?? null) !== null
                && (int)$item->current_qty !== $recorded;
              $actual = $item->actual_qty ?? null;
              $diff = $actual === null ? null : (int)$actual - $recorded;
              $state = (string)($item->status ?? 'pending');
              if ($actual === null) $state = 'pending';
              elseif ($state !== 'skipped') $state = $diff === 0 ? 'matched' : ($diff < 0 ? 'short' : 'over');
              $diffLabel = $actual === null
                ? t('parts_stocktake_not_counted')
                : ($diff === 0
                  ? t('parts_stocktake_diff_match')
                  : t($diff < 0 ? 'parts_stocktake_diff_short' : 'parts_stocktake_diff_over',
                      ['count' => abs($diff)]));
              $diffCls = $actual === null ? 'muted' : ($diff === 0 ? 'ok' : ($diff < 0 ? 'danger' : 'warn'));
              $locName = trim((string)($item->current_location_name ?? ''));
              if ($locName === '') $locName = trim((string)($item->location_name ?? ''));
              $searchText = mb_strtolower(trim(
                (string)($item->part_name ?? '') . ' ' . (string)($item->part_number ?? '') . ' ' . $locName
              ));
            ?>
            <article class="stocktake-row is-<?= h($state) ?>" data-stocktake-row
                     data-state="<?= h($state) ?>" data-search="<?= h($searchText) ?>">
              <div class="stocktake-part min-w-0">
                <div class="fw-bold">
                  <i class="bi <?= h(stocktakeCategoryIcon((string)$item->category_key)) ?> text-primary"></i>
                  <?php if (($item->current_part_id ?? null) !== null): ?>
                    <a class="text-decoration-none text-reset" href="<?= url('spareparts/show', ['id' => $partId]) ?>"><?= h($item->part_name ?? '—') ?></a>
                  <?php else: ?>
                    <?= h($item->part_name ?? '—') ?>
                  <?php endif; ?>
                </div>
                <div class="td-muted small">
                  <span dir="ltr"><?= h(($item->part_number ?? '') !== '' ? $item->part_number : '—') ?></span>
                  · <?= h(stocktakeCategoryLabel((string)$item->category_key)) ?>
                  · <i class="bi bi-geo-alt"></i> <?= h($locName !== '' ? $locName : t('parts_unspecified')) ?>
                </div>
                <?php if (($item->current_part_id ?? null) === null): ?>
                  <div class="small text-danger fw-bold"><?= t('parts_stocktake_deleted_part') ?></div>
                <?php elseif ($stockMoved): ?>
                  <div class="small text-warning fw-bold">
                    <?= h(t('parts_stocktake_stock_changed', ['current' => (int)$item->current_qty])) ?>
                  </div>
                <?php elseif ($isCompleted && (int)($item->applied_delta ?? 0) !== 0): ?>
                  <div class="small fw-bold">
                    <?= h(t('parts_stocktake_applied', [
                      'delta' => ((int)$item->applied_delta > 0 ? '+' : '') . (int)$item->applied_delta,
                    ])) ?>
                  </div>
                <?php endif; ?>
              </div>

              <div class="stocktake-recorded">
                <span class="td-muted small"><?= t('parts_stocktake_recorded') ?></span>
                <strong dir="ltr" data-recorded="<?= $recorded ?>"><?= $recorded ?></strong>
              </div>

              <div class="stocktake-actual">
                <label class="td-muted small" for="stocktakeActual<?= $partId ?>"><?= t('parts_stocktake_actual') ?></label>
                <input id="stocktakeActual<?= $partId ?>" class="form-control stocktake-actual-input"
                       type="text" inputmode="numeric" pattern="[0-9٠-٩]*" autocomplete="off"
                       name="actual[<?= $partId ?>]" data-part-id="<?= $partId ?>"
                       value="<?= $actual === null ? '' : (int)$actual ?>"
                       <?= $canCount ? '' : 'disabled' ?>
                       aria-label="<?= h(t('parts_stocktake_actual') . ' — ' . (string)($item->part_name ?? '')) ?>">
              </div>

              <div class="stocktake-diff">
                <span class="td-muted small"><?= t('parts_stocktake_difference') ?></span>
                <span class="badgex <?= h($diffCls) ?>" data-diff-label><?= h($diffLabel) ?></span>
              </div>
            </article>
          <?php endforeach; ?>
          <div id="stocktakeNoResults" class="text-center py-4 td-muted" hidden><?= t('parts_empty') ?></div>
        </div>
      </div>

      <?php if ($canCount): ?>
        <div class="stocktake-action-bar no-print">
          <div id="stocktakeSaveStatus" class="small fw-bold" aria-live="polite"></div>
          <button id="stocktakeSaveBtn" type="submit" class="btn btn-light border btn-soft stocktake-touch-btn">
            <i class="bi bi-save ms-1"></i> <?= t('parts_stocktake_save_btn') ?>
          </button>
          <button id="stocktakeFinishBtn" type="submit" formaction="<?= url('spareparts/stocktake_finish') ?>"
                  class="btn btn-primary btn-soft stocktake-touch-btn">
            <i class="bi bi-check2-circle ms-1"></i> <?= t('parts_stocktake_finish_btn') ?>
          </button>
        </div>
      <?php endif; ?>
    </form>
  <?php endif; ?>
</div>

<script>
(function () {
  var search = document.getElementById('stocktakeSearch');
  var rows = Array.prototype.slice.call(document.querySelectorAll('[data-stocktake-row]'));
  var filterButtons = Array.prototype.slice.call(document.querySelectorAll('[data-stocktake-filter]'));
  var activeFilter = 'all';

  function normalizeDigits(value) {
    return String(value || '').replace(/[٠-٩]/g, function (d) {
      return '٠١٢٣٤٥٦٧٨٩'.indexOf(d);
    }).trim();
  }

  function rowState(row) {
    var input = row.querySelector('.stocktake-actual-input');
    var recordedEl = row.querySelector('[data-recorded]');
    var label = row.querySelector('[data-diff-label]');
    if (!input || !recordedEl || !label) return 'pending';
    var raw = normalizeDigits(input.value);
    if (raw === '') {
      label.textContent = <?= json_encode(t('parts_stocktake_not_counted'), JSON_UNESCAPED_UNICODE) ?>;
      label.className = 'badgex muted';
      row.dataset.state = 'pending';
      row.className = row.className.replace(/\bis-(pending|matched|short|over|skipped)\b/g, 'is-pending');
      return 'pending';
    }
    if (!/^\d+$/.test(raw)) {
      label.textContent = <?= json_encode(t('parts_stocktake_invalid_qty'), JSON_UNESCAPED_UNICODE) ?>;
      label.className = 'badgex danger';
      row.dataset.state = 'invalid';
      return 'invalid';
    }
    var diff = parseInt(raw, 10) - parseInt(recordedEl.getAttribute('data-recorded') || '0', 10);
    var state = diff === 0 ? 'matched' : (diff < 0 ? 'short' : 'over');
    label.textContent = diff === 0
      ? <?= json_encode(t('parts_stocktake_diff_match'), JSON_UNESCAPED_UNICODE) ?>
      : (diff < 0
        ? <?= json_encode(t('parts_stocktake_diff_short'), JSON_UNESCAPED_UNICODE) ?>.replace('{count}', Math.abs(diff))
        : <?= json_encode(t('parts_stocktake_diff_over'), JSON_UNESCAPED_UNICODE) ?>.replace('{count}', diff));
    label.className = 'badgex ' + (diff === 0 ? 'ok' : (diff < 0 ? 'danger' : 'warn'));
    row.dataset.state = state;
    row.className = row.className.replace(/\bis-(pending|matched|short|over|skipped)\b/g, 'is-' + state);
    return state;
  }

  function updateSummary() {
    var counts = { total: rows.length, counted: 0, matched: 0, short: 0, over: 0, uncounted: 0 };
    rows.forEach(function (row) {
      var state = rowState(row);
      if (state === 'pending' || state === 'invalid') {
        counts.uncounted++;
      } else {
        counts.counted++;
        counts[state]++;
      }
    });
    var set = function (id, value) {
      var el = document.getElementById(id);
      if (el) el.textContent = value;
    };
    set('stocktakeTotal', counts.total);
    set('stocktakeCounted', counts.counted);
    set('stocktakeMatched', counts.matched);
    set('stocktakeShort', counts.short);
    set('stocktakeOver', counts.over);
    set('stocktakeUncounted', counts.uncounted);
    var pct = counts.total ? Math.round(counts.counted / counts.total * 100) : 0;
    var fill = document.getElementById('stocktakeProgressFill');
    if (fill) fill.style.width = pct + '%';
    var text = document.getElementById('stocktakeProgressText');
    if (text) {
      text.textContent = <?= json_encode(t('parts_stocktake_progress'), JSON_UNESCAPED_UNICODE) ?>
        .replace('{counted}', counts.counted).replace('{total}', counts.total);
    }
    return counts;
  }

  function applyFilters() {
    var q = search ? search.value.trim().toLowerCase() : '';
    var visible = 0;
    rows.forEach(function (row) {
      var state = row.dataset.state || 'pending';
      var matchesFilter = activeFilter === 'all'
        || (activeFilter === 'pending' && state === 'pending')
        || (activeFilter === 'diff' && (state === 'short' || state === 'over'))
        || (activeFilter === 'matched' && state === 'matched');
      var matchesSearch = q === '' || (row.dataset.search || '').indexOf(q) !== -1;
      row.hidden = !(matchesFilter && matchesSearch);
      if (!row.hidden) visible++;
    });
    var empty = document.getElementById('stocktakeNoResults');
    if (empty) empty.hidden = visible !== 0;
  }

  if (rows.length) {
    updateSummary();
    rows.forEach(function (row) {
      var input = row.querySelector('.stocktake-actual-input');
      if (input) input.addEventListener('input', function () {
        updateSummary();
        applyFilters();
      });
    });
  }
  if (search) search.addEventListener('input', applyFilters);
  filterButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      activeFilter = btn.getAttribute('data-stocktake-filter') || 'all';
      filterButtons.forEach(function (b) { b.classList.toggle('active', b === btn); });
      applyFilters();
    });
  });

  var form = document.getElementById('stocktakeForm');
  var saveBtn = document.getElementById('stocktakeSaveBtn');
  var finishBtn = document.getElementById('stocktakeFinishBtn');
  var statusEl = document.getElementById('stocktakeSaveStatus');
  if (!form || !saveBtn || !finishBtn) return;

  var dirty = false;
  form.addEventListener('input', function () { dirty = true; });
  window.addEventListener('beforeunload', function (event) {
    if (!dirty) return;
    event.preventDefault();
    event.returnValue = '';
  });

  function setBusy(busy, message) {
    saveBtn.disabled = busy;
    finishBtn.disabled = busy;
    if (statusEl && message) statusEl.textContent = message;
  }

  form.addEventListener('submit', function (event) {
    event.preventDefault();
    var finishing = event.submitter === finishBtn;
    var counts = updateSummary();
    var invalid = rows.some(function (row) { return row.dataset.state === 'invalid'; });
    if (invalid) {
      if (statusEl) statusEl.textContent = <?= json_encode(t('parts_stocktake_invalid_qty'), JSON_UNESCAPED_UNICODE) ?>;
      return;
    }
    if (finishing && counts.counted === 0) {
      if (statusEl) statusEl.textContent = <?= json_encode(t('parts_stocktake_none_counted'), JSON_UNESCAPED_UNICODE) ?>;
      return;
    }
    if (finishing && !window.confirm(<?= json_encode(t('parts_stocktake_finish_confirm'), JSON_UNESCAPED_UNICODE) ?>)) {
      return;
    }

    var inputs = Array.prototype.slice.call(form.querySelectorAll('.stocktake-actual-input'));
    var chunks = [];
    for (var i = 0; i < inputs.length; i += 100) chunks.push(inputs.slice(i, i + 100));
    if (!chunks.length) chunks.push([]);
    var csrf = form.querySelector('input[name="csrf_token"]');
    var sessionInput = form.querySelector('input[name="session_id"]');
    var versionInput = document.getElementById('stocktakeVersion');
    var currentVersion = versionInput ? versionInput.value : '';
    setBusy(true, '');

    var chain = Promise.resolve();
    chunks.forEach(function (chunk, index) {
      chain = chain.then(function () {
        if (statusEl) {
          statusEl.textContent = <?= json_encode(t('parts_stocktake_saving'), JSON_UNESCAPED_UNICODE) ?>
            .replace('{batch}', index + 1).replace('{total}', chunks.length);
        }
        var data = new FormData();
        data.append('csrf_token', csrf ? csrf.value : '');
        data.append('session_id', sessionInput ? sessionInput.value : '');
        data.append('version', currentVersion);
        data.append('ajax', '1');
        data.append('expected_items', String(chunk.length));
        chunk.forEach(function (input) {
          data.append('actual[' + input.getAttribute('data-part-id') + ']', normalizeDigits(input.value));
        });
        return fetch(form.action, {
          method: 'POST', body: data, credentials: 'same-origin',
          headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
          return response.json().catch(function () { return null; }).then(function (payload) {
            if (!response.ok || !payload || payload.ok !== true) {
              var error = new Error(payload && payload.message ? payload.message : 'save failed');
              error.batch = index + 1;
              throw error;
            }
            // كل دفعة ترفع نسخة الجلسة: الدفعة اللي بعدها تستخدم الجديدة
            if (payload.version) {
              currentVersion = String(payload.version);
              if (versionInput) versionInput.value = currentVersion;
            }
          });
        });
      });
    });

    chain.then(function () {
      dirty = false;
      if (!finishing) {
        setBusy(false, <?= json_encode(t('parts_stocktake_saved'), JSON_UNESCAPED_UNICODE) ?>);
        return;
      }
      var finishForm = document.createElement('form');
      finishForm.method = 'post';
      finishForm.action = form.getAttribute('data-finish-url') || form.action;
      [['csrf_token', csrf ? csrf.value : ''],
       ['session_id', sessionInput ? sessionInput.value : ''],
       ['version', currentVersion]].forEach(function (pair) {
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = pair[0];
        input.value = pair[1];
        finishForm.appendChild(input);
      });
      document.body.appendChild(finishForm);
      finishForm.submit();
    }).catch(function (error) {
      var message = error && error.message && error.message !== 'save failed'
        ? error.message
        : <?= json_encode(t('parts_stocktake_save_failed'), JSON_UNESCAPED_UNICODE) ?>
            .replace('{batch}', (error && error.batch) || 1);
      setBusy(false, message);
    });
  });
})();
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
