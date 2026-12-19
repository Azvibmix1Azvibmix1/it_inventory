<?php
// app/views/spare_parts/show.php

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('spareCategoryLabel')) {
  function spareCategoryLabel(string $key): string {
    $map = [
      'memory'      => 'parts_cat_memory',
      'storage'     => 'parts_cat_storage',
      'power'       => 'parts_cat_power',
      'network'     => 'parts_cat_network',
      'screen'      => 'parts_cat_screen',
      'cables'      => 'parts_cat_cables',
      'accessories' => 'parts_cat_accessories',
      'internal'    => 'parts_cat_internal',
      'consumable'  => 'parts_cat_consumable',
      'peripherals' => 'parts_cat_accessories',
      'components'  => 'parts_cat_internal',
      'consumables' => 'parts_cat_consumable',
      'other'       => 'parts_cat_other',
    ];
    return t($map[$key] ?? 'parts_cat_other');
  }
}

if (!function_exists('spareCategoryIcon')) {
  function spareCategoryIcon(string $key): string {
    $map = [
      'memory' => 'bi-memory', 'storage' => 'bi-device-hdd', 'power' => 'bi-plug',
      'network' => 'bi-diagram-3', 'screen' => 'bi-display', 'cables' => 'bi-usb-plug',
      'accessories' => 'bi-mouse', 'internal' => 'bi-cpu',
      'consumable' => 'bi-droplet', 'other' => 'bi-box-seam',
      'peripherals' => 'bi-mouse', 'components' => 'bi-cpu',
      'consumables' => 'bi-droplet',
    ];
    return $map[$key] ?? 'bi-box-seam';
  }
}

if (!function_exists('spareShowDate')) {
  function spareShowDate($value): string {
    $ts = $value ? strtotime((string)$value) : false;
    return $ts ? date('Y-m-d H:i', $ts) : '';
  }
}

$part      = $data['part'] ?? null;
$tab       = (string)($data['tab'] ?? 'overview');
$movements = is_array($data['movements'] ?? null) ? $data['movements'] : [];
$monthly   = is_array($data['monthly'] ?? null) ? $data['monthly'] : [];
$lastInAt  = (string)($data['last_in_at'] ?? '');
$lastOutAt = (string)($data['last_out_at'] ?? '');

$pid     = (int)($part->id ?? 0);
$qty     = (int)($part->quantity ?? 0);
$min     = (int)($part->min_quantity ?? 0);
$monthlyOut = (int)($part->monthly_out ?? 0);
$catKey  = (string)($part->category_key ?? 'other');
$locName = trim((string)($part->location_name ?? ''));
$pn      = trim((string)($part->part_number ?? ''));
$desc    = trim((string)($part->description ?? ''));
$maker   = trim((string)($part->manufacturer ?? $part->brand ?? ''));
$specsArray   = is_array($part->specs_array ?? null) ? $part->specs_array : [];
$specsSummary = (string)($part->specs_summary ?? '');
$specFieldDefs = class_exists('SparePart') ? (SparePart::SPEC_FIELDS[$catKey] ?? []) : [];

if ($qty <= 0) {
  $stCls = 'danger'; $stLbl = t('parts_status_out_label'); $stIcon = 'bi-x-circle';
  $reCls = 'danger'; $reLbl = t('parts_reorder_now');
} elseif ($qty <= $min) {
  $stCls = 'warn'; $stLbl = t('parts_status_low_label'); $stIcon = 'bi-exclamation-triangle';
  $reCls = 'warn'; $reLbl = t('parts_reorder_needed');
} else {
  $stCls = 'ok'; $stLbl = t('parts_status_good'); $stIcon = 'bi-check-circle';
  if ($monthlyOut > 0 && $qty <= $min + $monthlyOut) {
    $reCls = 'info'; $reLbl = t('parts_reorder_soon');
  } else {
    $reCls = 'muted'; $reLbl = t('parts_reorder_ok');
  }
}
$scale    = max(1, $min * 2, $qty);
$barPct   = (int)round(min(100, max(0, $qty / $scale * 100)));
$minPct   = $min > 0 ? (int)round(min(100, $min / $scale * 100)) : 0;
$levelLbl = $qty < $min ? t('parts_below_min') : ($qty === $min && $min > 0 ? t('parts_at_min') : t('parts_above_min'));

$canEditParts   = !function_exists('can') || can('spare_parts.edit');
$canDeleteParts = !function_exists('can') || can('spare_parts.delete');
$canAdjustParts = !function_exists('can') || can('spare_parts.adjust');
$showUrl = url('spareparts/show', ['id' => $pid]);

$tabs = [
  'overview'    => ['parts_tab_overview', 'bi-grid-1x2'],
  'movements'   => ['parts_tab_movements', 'bi-clock-history'],
  'consumption' => ['parts_tab_consumption', 'bi-bar-chart'],
  'links'       => ['parts_tab_links', 'bi-link-45deg'],
];

$totalIn6  = 0;
$totalOut6 = 0;
$chartMax  = 1;
foreach ($monthly as $row) {
  $totalIn6  += (int)($row['in'] ?? 0);
  $totalOut6 += (int)($row['out'] ?? 0);
  $chartMax   = max($chartMax, (int)($row['in'] ?? 0), (int)($row['out'] ?? 0));
}
$avgMonthly = $monthly ? round($totalOut6 / count($monthly), 1) : 0;
?>

<div class="page-wrap">

  <div class="page-head">
    <div>
      <a href="<?= url('spareparts/index') ?>" class="btn btn-light border btn-soft btn-sm mb-2">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('parts_back_to_list') ?>
      </a>
      <h1 class="page-title">
        <i class="bi <?= h(spareCategoryIcon($catKey)) ?> text-primary ms-2"></i>
        <?= h($part->name ?? '—') ?>
      </h1>
      <div class="page-sub">
        <span dir="ltr"><?= h($pn !== '' ? $pn : '—') ?></span>
        · <?= h(spareCategoryLabel($catKey)) ?>
        <?php if ($specsSummary !== ''): ?>
          <span class="spare-spec-summary" dir="auto">· <?= h($specsSummary) ?></span>
        <?php endif; ?>
      </div>
    </div>

    <div class="page-actions no-print">
      <?php if ($canEditParts): ?>
        <a href="<?= url('spareparts/edit', ['id' => $pid]) ?>" class="btn btn-light border btn-soft">
          <i class="bi bi-pencil ms-1"></i> <?= t('parts_edit') ?>
        </a>
      <?php endif; ?>
      <?php if ($canDeleteParts): ?>
        <form method="post" action="<?= url('spareparts/delete') ?>" class="d-inline"
              onsubmit="return confirm(<?= h(json_encode(t('parts_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $pid ?>">
          <input type="hidden" name="return_to" value="<?= h(url('spareparts/index')) ?>">
          <button type="submit" class="btn btn-outline-danger btn-soft">
            <i class="bi bi-trash ms-1"></i> <?= t('parts_delete') ?>
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('part_message'); flash('access_denied'); } ?>

  <!-- ملخص القطعة -->
  <div class="cardx mb-3">
    <div class="cardx-body">
      <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <span class="badgex <?= h($stCls) ?>">
          <i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?>
        </span>
        <span class="badgex <?= h($reCls) ?>"><?= h($reLbl) ?></span>
      </div>

      <div class="spare-card-nums">
        <div>
          <div class="spare-num" dir="ltr"><?= $qty ?></div>
          <div class="td-muted small"><?= t('parts_in_stock') ?></div>
        </div>
        <div>
          <div class="spare-num" dir="ltr"><?= $min ?></div>
          <div class="td-muted small"><?= t('parts_min_level') ?></div>
        </div>
        <div>
          <div class="spare-num" dir="ltr"><?= $monthlyOut ?></div>
          <div class="td-muted small"><?= t('parts_monthly_use') ?></div>
        </div>
      </div>

      <div class="spare-stock mt-3">
        <div class="d-flex justify-content-between small mb-1">
          <span class="fw-bold"><?= t('parts_stock_level') ?></span>
          <span class="<?= $qty <= $min ? 'text-warning fw-bold' : 'td-muted' ?>"><?= h($levelLbl) ?></span>
        </div>
        <div class="spare-stock-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100"
             aria-valuenow="<?= $barPct ?>" aria-label="<?= h(t('parts_stock_level')) ?>">
          <span class="spare-stock-fill is-<?= h($stCls) ?>" style="width: <?= $barPct ?>%"></span>
          <?php if ($min > 0): ?>
            <span class="spare-stock-min" style="inset-inline-start: <?= $minPct ?>%"></span>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>

  <?php if ($canAdjustParts): ?>
    <!-- توريد / صرف -->
    <div class="cardx mb-3 no-print">
      <div class="cardx-body">
        <div class="cardx-title">
          <i class="bi bi-plus-slash-minus text-primary ms-1"></i> <?= t('parts_detail_actions') ?>
        </div>
        <form method="post" action="<?= url('spareparts/adjust') ?>" id="spareShowAdjustForm" class="row g-2 align-items-end">
          <?= function_exists('csrf_field') ? csrf_field() : '' ?>
          <input type="hidden" name="id" value="<?= $pid ?>">
          <input type="hidden" name="delta" id="spareShowDelta" value="">
          <input type="hidden" name="location_id" value="<?= (int)($part->location_id ?? 0) ?>">
          <input type="hidden" name="return_to" value="<?= h($showUrl) ?>">
          <div class="col-6 col-md-3">
            <label class="form-label small fw-bold" for="spareShowOp"><?= t('parts_movement_type') ?></label>
            <select id="spareShowOp" class="form-select">
              <option value="in"><?= t('parts_supply') ?> (+)</option>
              <option value="out"><?= t('parts_dispense') ?> (-)</option>
            </select>
          </div>
          <div class="col-6 col-md-3">
            <label class="form-label small fw-bold" for="spareShowAmount"><?= t('parts_qty') ?></label>
            <input type="number" id="spareShowAmount" class="form-control" min="1" value="1" required>
          </div>
          <div class="col-12 col-md-4">
            <label class="form-label small fw-bold" for="spareShowNote"><?= t('parts_note_reason') ?></label>
            <input type="text" name="note" id="spareShowNote" class="form-control"
                   placeholder="<?= h(t('parts_note_placeholder')) ?>">
          </div>
          <div class="col-12 col-md-2">
            <button type="submit" class="btn btn-primary btn-soft w-100">
              <i class="bi bi-check-lg ms-1"></i> <?= t('parts_confirm_movement') ?>
            </button>
          </div>
        </form>
      </div>
    </div>
    <script>
    (function () {
      var form = document.getElementById('spareShowAdjustForm');
      if (!form) { return; }
      var stock = <?= $qty ?>;
      form.addEventListener('submit', function (e) {
        var op = document.getElementById('spareShowOp').value;
        var amt = Math.abs(parseInt(document.getElementById('spareShowAmount').value || '0', 10));
        if (amt <= 0) { e.preventDefault(); return; }
        if (op === 'out' && amt > stock) {
          alert(<?= json_encode(t('parts_out_exceeds'), JSON_UNESCAPED_UNICODE) ?>.replace('{amt}', amt).replace('{stock}', stock));
          e.preventDefault();
          return;
        }
        document.getElementById('spareShowDelta').value = (op === 'out') ? -amt : amt;
      });
    })();
    </script>
  <?php endif; ?>

  <!-- التبويبات -->
  <ul class="nav nav-pills spare-detail-tabs mb-3 no-print">
    <?php foreach ($tabs as $key => $meta): ?>
      <li class="nav-item">
        <a class="nav-link <?= $tab === $key ? 'active' : '' ?>"
           href="<?= url('spareparts/show', ['id' => $pid, 'tab' => $key]) ?>"
           <?= $tab === $key ? 'aria-current="page"' : '' ?>>
          <i class="bi <?= h($meta[1]) ?> ms-1"></i> <?= t($meta[0]) ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>

  <?php if ($tab === 'overview'): ?>
    <div class="cardx">
      <div class="cardx-body">
        <div class="cardx-title">
          <i class="bi bi-info-circle text-primary ms-1"></i> <?= t('parts_info_title') ?>
        </div>
        <dl class="spare-info-grid">
          <div>
            <dt><?= t('parts_pn') ?></dt>
            <dd dir="ltr"><?= h($pn !== '' ? $pn : '—') ?></dd>
          </div>
          <?php if ($maker !== ''): ?>
            <div>
              <dt><?= t('parts_manufacturer') ?></dt>
              <dd><?= h($maker) ?></dd>
            </div>
          <?php endif; ?>
          <div>
            <dt><?= t('parts_category') ?></dt>
            <dd>
              <i class="bi <?= h(spareCategoryIcon($catKey)) ?> text-primary"></i>
              <?= h(spareCategoryLabel($catKey)) ?>
            </dd>
          </div>
          <div>
            <dt><?= t('parts_storage_location') ?></dt>
            <dd><?= h($locName !== '' ? $locName : t('parts_unspecified')) ?></dd>
          </div>
          <div>
            <dt><?= t('parts_last_in') ?></dt>
            <dd dir="ltr"><?= h(spareShowDate($lastInAt) ?: t('parts_no_record')) ?></dd>
          </div>
          <div>
            <dt><?= t('parts_last_out') ?></dt>
            <dd dir="ltr"><?= h(spareShowDate($lastOutAt) ?: t('parts_no_record')) ?></dd>
          </div>
          <div>
            <dt><?= t('parts_added_at') ?></dt>
            <dd dir="ltr"><?= h(spareShowDate($part->created_at ?? '') ?: '—') ?></dd>
          </div>
          <div>
            <dt><?= t('parts_reorder') ?></dt>
            <dd><span class="badgex <?= h($reCls) ?>"><?= h($reLbl) ?></span></dd>
          </div>
        </dl>

        <div class="fw-bold mt-4 mb-2">
          <i class="bi bi-sliders text-primary ms-1"></i> <?= t('parts_specs_title') ?>
        </div>
        <?php if ($specsArray !== []): ?>
          <dl class="spare-info-grid">
            <?php foreach ($specsArray as $specField => $specValue): ?>
              <div>
                <dt><?= h(isset($specFieldDefs[$specField]) ? t($specFieldDefs[$specField]['label']) : $specField) ?></dt>
                <dd dir="auto"><?= h($specValue) ?></dd>
              </div>
            <?php endforeach; ?>
          </dl>
        <?php else: ?>
          <p class="td-muted mb-0"><?= t('parts_specs_empty') ?></p>
        <?php endif; ?>

        <div class="fw-bold mt-4 mb-2"><?= t('parts_specs_notes') ?></div>
        <?php if ($desc !== ''): ?>
          <p class="mb-0" style="white-space: pre-line;"><?= h($desc) ?></p>
        <?php else: ?>
          <p class="td-muted mb-0"><?= t('parts_no_description') ?></p>
        <?php endif; ?>
      </div>
    </div>

  <?php elseif ($tab === 'movements'): ?>
    <div class="cardx">
      <div class="cardx-body p-0">
        <div class="table-responsive">
          <table class="table table-hover tablex mb-0">
            <thead>
              <tr>
                <th class="text-nowrap"><?= t('parts_date') ?></th>
                <th class="text-nowrap"><?= t('parts_movement') ?></th>
                <th class="text-nowrap"><?= t('parts_location') ?></th>
                <th class="text-nowrap"><?= t('parts_user') ?></th>
                <th><?= t('parts_note') ?></th>
              </tr>
            </thead>
            <tbody>
              <?php if (!empty($movements)): ?>
                <?php foreach ($movements as $m): ?>
                  <?php
                    $delta = (int)($m->delta ?? 0);
                    $moveLbl = $delta > 0
                      ? t('msg_part_move_in', ['delta' => $delta])
                      : ($delta < 0 ? t('msg_part_move_out', ['delta' => $delta]) : t('msg_part_move_adjust'));
                    $moveCls = $delta > 0 ? 'ok' : ($delta < 0 ? 'warn' : 'muted');
                  ?>
                  <tr>
                    <td class="text-nowrap" dir="ltr"><?= h(spareShowDate($m->created_at ?? '') ?: '—') ?></td>
                    <td class="text-nowrap"><span class="badgex <?= h($moveCls) ?>"><?= h($moveLbl) ?></span></td>
                    <td class="td-muted text-nowrap"><?= h((string)($m->location_name ?? '—')) ?></td>
                    <td class="td-muted text-nowrap"><?= h((string)($m->user_name ?? '—')) ?></td>
                    <td><?= h(trim((string)($m->note ?? '')) !== '' ? (string)$m->note : '—') ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php else: ?>
                <tr>
                  <td colspan="5" class="text-center py-5 td-muted">
                    <i class="bi bi-clock-history fs-1 d-block mb-2 opacity-50"></i>
                    <?= t('parts_no_moves') ?>
                  </td>
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

  <?php elseif ($tab === 'consumption'): ?>
    <div class="cardx">
      <div class="cardx-body">
        <div class="cardx-title">
          <i class="bi bi-bar-chart text-primary ms-1"></i> <?= t('parts_consumption_title') ?>
        </div>
        <p class="td-muted small"><?= t('parts_consumption_sub') ?></p>

        <div class="spare-card-nums mb-4">
          <div>
            <div class="spare-num" dir="ltr"><?= $totalOut6 ?></div>
            <div class="td-muted small"><?= t('parts_total_out_6m') ?></div>
          </div>
          <div>
            <div class="spare-num" dir="ltr"><?= $totalIn6 ?></div>
            <div class="td-muted small"><?= t('parts_total_in_6m') ?></div>
          </div>
          <div>
            <div class="spare-num" dir="ltr"><?= h(rtrim(rtrim(number_format($avgMonthly, 1), '0'), '.')) ?></div>
            <div class="td-muted small"><?= t('parts_avg_monthly') ?></div>
          </div>
        </div>

        <?php if ($totalIn6 === 0 && $totalOut6 === 0): ?>
          <div class="text-center py-4 td-muted">
            <i class="bi bi-bar-chart fs-1 d-block mb-2 opacity-50"></i>
            <?= t('parts_consumption_empty') ?>
          </div>
        <?php else: ?>
          <div class="spare-chart-legend small mb-3">
            <span><span class="spare-chart-dot is-out"></span> <?= t('parts_chart_out') ?></span>
            <span><span class="spare-chart-dot is-in"></span> <?= t('parts_chart_in') ?></span>
          </div>
          <div class="spare-chart">
            <?php foreach ($monthly as $row): ?>
              <?php
                $inV  = (int)($row['in'] ?? 0);
                $outV = (int)($row['out'] ?? 0);
              ?>
              <div class="spare-chart-row">
                <span class="spare-chart-month" dir="ltr"><?= h((string)($row['ym'] ?? '')) ?></span>
                <span class="spare-chart-bars">
                  <span class="spare-chart-bar is-out" style="width: <?= (int)round($outV / $chartMax * 100) ?>%">
                    <span class="spare-chart-val" dir="ltr"><?= $outV ?></span>
                  </span>
                  <span class="spare-chart-bar is-in" style="width: <?= (int)round($inV / $chartMax * 100) ?>%">
                    <span class="spare-chart-val" dir="ltr"><?= $inV ?></span>
                  </span>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

  <?php else: ?>
    <div class="cardx">
      <div class="cardx-body text-center py-5">
        <i class="bi bi-link-45deg fs-1 d-block mb-2 opacity-50 td-muted"></i>
        <div class="fw-bold mb-1"><?= t('parts_links_empty_title') ?></div>
        <p class="td-muted mb-0"><?= t('parts_links_empty_text') ?></p>
      </div>
    </div>
  <?php endif; ?>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
