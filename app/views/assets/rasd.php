<?php
// app/views/assets/rasd.php — رصد العهد العينية: بنود تقرير الإدارة
// هي الأصل، ورصيد كل بند من أنواع النظام المرتبطة به.
require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}
$rows = is_array($data['rows'] ?? null) ? $data['rows'] : [];
$totals = is_array($data['totals'] ?? null) ? $data['totals'] : [];
$extras = is_array($data['extras'] ?? null) ? $data['extras'] : [];
$unmatchedSpecs = is_array($data['unmatched_specs'] ?? null) ? $data['unmatched_specs'] : [];
$bulk = is_array($data['bulk_suggestions'] ?? null) ? $data['bulk_suggestions'] : [];
$unlinkedOptions = is_array($data['unlinked_spec_options'] ?? null) ? $data['unlinked_spec_options'] : [];
$itemOptions = is_array($data['item_options'] ?? null) ? $data['item_options'] : [];
$filters = is_array($data['filters'] ?? null) ? $data['filters'] : ['q' => '', 'campus' => '', 'building' => '', 'place' => ''];
$can = is_array($data['can'] ?? null) ? $data['can'] : [];
$tab = ($data['tab'] ?? 'report') === 'match' ? 'match' : 'report';
$preview = is_array($data['import_preview'] ?? null) ? $data['import_preview'] : null;
$filterParams = array_filter([
  'q' => $filters['q'] ?? '', 'campus' => $filters['campus'] ?? '',
  'building' => $filters['building'] ?? '', 'place' => $filters['place'] ?? '',
], fn($v) => trim((string)$v) !== '');
$hasOfficial = false;
foreach ($rows as $r) {
  if (($r['official_balance'] ?? null) !== null) { $hasOfficial = true; break; }
}
$matchBadge = (int)($totals['unmatched_items'] ?? 0) + (int)($totals['unmatched_specs'] ?? 0);

// ترقيم صفحات بسيط يحافظ على الفلاتر (مئات البنود)
$paginate = function (array $list, string $param, int $perPage) use ($filterParams, $tab): array {
  $page = max(1, (int)($_GET[$param] ?? 1));
  $pages = max(1, (int)ceil(count($list) / $perPage));
  $page = min($page, $pages);
  $slice = array_slice($list, ($page - 1) * $perPage, $perPage);
  $links = '';
  if ($pages > 1) {
    $base = array_merge($filterParams, $tab === 'match' ? ['tab' => 'match'] : []);
    $mk = function (int $p, string $label) use ($base, $param, $page): string {
      $params = array_merge($base, [$param => $p]);
      $cls = $p === $page ? 'btn-primary' : 'btn-light border';
      return '<a class="btn btn-sm btn-soft ' . $cls . '" href="' . h(url('reports/rasd', $params)) . '">' . h($label) . '</a>';
    };
    $links = '<div class="d-flex flex-wrap gap-1 align-items-center mt-2 no-print">';
    if ($page > 1) $links .= $mk($page - 1, t('rasd_prev'));
    $links .= '<span class="small td-muted mx-1">' . h(t('rasd_page_of', ['page' => $page, 'pages' => $pages])) . '</span>';
    if ($page < $pages) $links .= $mk($page + 1, t('rasd_next'));
    $links .= '</div>';
  }
  return [$slice, $links, $page];
};
$kindLabel = fn(string $kind): string => t('rasd_kind_' . $kind);
$confBadge = function (array $sug): string {
  $conf = (string)($sug['confidence'] ?? 'low');
  $cls = $conf === 'high' ? 'bg-success' : ($conf === 'medium' ? 'bg-warning text-dark' : 'bg-secondary');
  return '<span class="badge ' . $cls . '">' . h(t('rasd_confidence_' . $conf))
    . ' ' . (int)($sug['pct'] ?? 0) . '%</span>';
};
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-clipboard2-data text-primary ms-2"></i> <?= t('rasd_title') ?></h1>
      <div class="page-sub"><?= t('rasd_subtitle') ?></div>
    </div>
    <div class="page-actions no-print">
      <?php if (!empty($can['export'])): ?>
        <a href="<?= h(url('reports/rasd_print', $filterParams)) ?>" target="_blank" rel="noopener" class="btn btn-light border btn-soft">
          <i class="bi bi-printer ms-1"></i> <?= t('rasd_print') ?>
        </a>
        <?php if ($hasOfficial): ?>
          <a href="<?= h(url('reports/rasd_print', array_merge($filterParams, ['diff' => 1]))) ?>" target="_blank" rel="noopener" class="btn btn-light border btn-soft">
            <i class="bi bi-printer ms-1"></i> <?= t('rasd_show_diff_print') ?>
          </a>
        <?php endif; ?>
        <a href="<?= h(url('reports/rasd_export', $filterParams)) ?>" class="btn btn-success btn-soft">
          <i class="bi bi-file-earmark-excel ms-1"></i> <?= t('rasd_export') ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('rasd_msg'); flash('access_denied'); } ?>

  <div class="row g-2 mb-3">
    <?php foreach ([
      ['rasd_counter_matched', (int)($totals['matched_items'] ?? 0)],
      ['rasd_counter_unmatched', (int)($totals['unmatched_items'] ?? 0)],
      ['rasd_counter_zero', (int)($totals['zero_items'] ?? 0)],
      ['rasd_counter_unmatched_specs', (int)($totals['unmatched_specs'] ?? 0)],
    ] as [$labelKey, $value]): ?>
      <div class="col-6 col-md-3">
        <div class="cardx"><div class="cardx-body text-center py-2">
          <div class="fs-4 fw-bold"><?= $value ?></div>
          <div class="td-muted small"><?= t($labelKey) ?></div>
        </div></div>
      </div>
    <?php endforeach; ?>
  </div>

  <ul class="nav nav-pills gap-2 mb-3 no-print">
    <li class="nav-item">
      <a class="nav-link <?= $tab === 'report' ? 'active' : '' ?>" href="<?= h(url('reports/rasd', $filterParams)) ?>">
        <i class="bi bi-table ms-1"></i><?= t('rasd_tab_report') ?>
      </a>
    </li>
    <li class="nav-item">
      <a class="nav-link <?= $tab === 'match' ? 'active' : '' ?>" href="<?= h(url('reports/rasd', array_merge($filterParams, ['tab' => 'match']))) ?>">
        <i class="bi bi-link-45deg ms-1"></i><?= t('rasd_tab_match') ?>
        <?php if ($matchBadge > 0): ?><span class="badge rounded-pill bg-warning text-dark"><?= $matchBadge ?></span><?php endif; ?>
      </a>
    </li>
  </ul>

  <form method="get" action="<?= url('reports/rasd') ?>" class="cardx mb-3 no-print">
    <div class="cardx-body">
      <?php if ($tab === 'match'): ?><input type="hidden" name="tab" value="match"><?php endif; ?>
      <div class="row g-2">
        <div class="col-12 col-md-4">
          <input type="text" class="form-control input-soft" name="q" value="<?= h($filters['q'] ?? '') ?>" placeholder="<?= t('rasd_search') ?>">
        </div>
        <div class="col-6 col-md-2">
          <select class="form-select select-soft" name="campus">
            <option value=""><?= t('rasd_filter_campus') ?>: <?= t('rasd_place_all') ?></option>
            <?php foreach (($data['campuses'] ?? []) as $c): ?>
              <option value="<?= h($c) ?>" <?= ($filters['campus'] ?? '') === $c ? 'selected' : '' ?>><?= h($c) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <select class="form-select select-soft" name="building">
            <option value=""><?= t('rasd_filter_building') ?>: <?= t('rasd_place_all') ?></option>
            <?php foreach (($data['buildings'] ?? []) as $b): ?>
              <option value="<?= h($b) ?>" <?= ($filters['building'] ?? '') === $b ? 'selected' : '' ?>><?= h($b) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <select class="form-select select-soft" name="place">
            <option value=""><?= t('rasd_filter_place') ?>: <?= t('rasd_place_all') ?></option>
            <?php foreach (['lab', 'classroom', 'warehouse', 'office', 'asset'] as $place): ?>
              <option value="<?= $place ?>" <?= ($filters['place'] ?? '') === $place ? 'selected' : '' ?>><?= t('rasd_place_' . $place) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2 d-flex gap-1">
          <button type="submit" class="btn btn-primary btn-soft flex-grow-1"><?= t('rasd_filter_apply') ?></button>
          <a href="<?= h(url('reports/rasd', $tab === 'match' ? ['tab' => 'match'] : [])) ?>" class="btn btn-light border btn-soft"><?= t('rasd_filter_clear') ?></a>
        </div>
      </div>
    </div>
  </form>

  <?php if ((int)($totals['unmatched_items'] ?? 0) > 0): ?>
    <div class="alert alert-warning py-2"><?= h(t('rasd_unmatched_items_note', ['count' => (int)$totals['unmatched_items']])) ?></div>
  <?php endif; ?>
  <?php if ((int)($totals['missing_item_number'] ?? 0) > 0): ?>
    <div class="alert alert-warning py-2"><?= h(t('rasd_missing_number_note', ['count' => (int)$totals['missing_item_number']])) ?></div>
  <?php endif; ?>
  <?php if ((int)($totals['diff_items'] ?? 0) > 0): ?>
    <div class="alert alert-info py-2"><?= h(t('rasd_diff_note', ['count' => (int)$totals['diff_items']])) ?></div>
  <?php endif; ?>
  <?php if ((int)($totals['duplicate_deduct'] ?? 0) > 0): ?>
    <div class="td-muted small mb-2"><?= h(t('rasd_duplicate_note', ['count' => (int)$totals['duplicate_deduct']])) ?></div>
  <?php endif; ?>
  <?php if ((int)($totals['hidden'] ?? 0) > 0): ?>
    <div class="td-muted small mb-2"><?= t('rasd_scope_note') ?></div>
  <?php endif; ?>

  <?php if ($tab === 'report'): ?>
    <?php if ($rows === []): ?>
      <div class="cardx"><div class="cardx-body text-center py-4">
        <?= $filterParams === [] ? t('rasd_no_items') : t('rasd_empty_filter') ?>
      </div></div>
    <?php else: ?>
      <?php [$pageRows, $pageLinks] = $paginate($rows, 'p', 50); ?>
      <div class="cardx"><div class="cardx-body">
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead><tr>
              <th><?= t('rasd_item_number') ?></th>
              <th><?= t('rasd_col_items') ?></th>
              <th class="text-center"><?= t('rasd_col_labs') ?></th>
              <th class="text-center"><?= t('rasd_col_classrooms') ?></th>
              <th class="text-center"><?= t('rasd_col_places') ?></th>
              <th class="text-center"><?= t('rasd_col_custody') ?></th>
              <th class="text-center"><?= t('rasd_balance') ?></th>
              <?php if ($hasOfficial): ?>
                <th class="text-center"><?= t('rasd_official_balance') ?></th>
                <th class="text-center"><?= t('rasd_diff') ?></th>
              <?php endif; ?>
              <th class="no-print"></th>
            </tr></thead>
            <tbody>
            <?php foreach ($pageRows as $row): ?>
              <tr>
                <td class="text-nowrap"><?php if ($row['item_number'] !== ''): ?><bdi dir="ltr"><?= h($row['item_number']) ?></bdi><?php else: ?><span class="td-muted">—</span><?php endif; ?></td>
                <td>
                  <div class="fw-bold"><?= h($row['name']) ?></div>
                  <?php if ($row['unmatched']): ?>
                    <span class="badge bg-warning text-dark"><?= t('rasd_unmatched_item') ?></span>
                  <?php else: ?>
                    <div class="td-muted small"><?= h(implode('؛ ', array_column($row['linked_specs'], 'name'))) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-center"><?= !empty($can['labs']) ? (int)$row['labs'] : '—' ?></td>
                <td class="text-center"><?= !empty($can['classrooms']) ? (int)$row['classrooms'] : '—' ?></td>
                <td class="text-center"><?= !empty($can['places']) ? (int)$row['places'] : '—' ?></td>
                <td class="text-center"><?= !empty($can['assets']) ? (int)$row['assets'] : '—' ?></td>
                <td class="text-center fw-bold fs-6"><?= (int)$row['balance'] ?></td>
                <?php if ($hasOfficial): ?>
                  <td class="text-center"><?= $row['official_balance'] === null ? '—' : (int)$row['official_balance'] ?></td>
                  <td class="text-center">
                    <?php if ($row['diff'] === null): ?>—
                    <?php elseif ((int)$row['diff'] === 0): ?><span class="badge bg-success">0</span>
                    <?php else: ?><span class="badge bg-danger"><?= (int)$row['diff'] > 0 ? '+' : '' ?><?= (int)$row['diff'] ?></span><?php endif; ?>
                  </td>
                <?php endif; ?>
                <td class="text-nowrap no-print">
                  <?php if (!empty($row['detail'])): ?>
                    <button type="button" class="btn btn-outline-primary btn-sm btn-soft"
                            data-bs-toggle="collapse" data-bs-target="#rasd-detail-<?= (int)$row['item_id'] ?>">
                      <i class="bi bi-geo-alt ms-1"></i><?= t('rasd_detail_where') ?>
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
              <?php if (!empty($row['detail'])): ?>
                <?php $rasdExactOpen = trim((string)($filters['q'] ?? '')) !== ''
                    && trim((string)($filters['q'] ?? '')) === (string)$row['item_number']; ?>
                <tr class="collapse no-print<?= $rasdExactOpen ? ' show' : '' ?>" id="rasd-detail-<?= (int)$row['item_id'] ?>">
                  <td colspan="<?= $hasOfficial ? 10 : 8 ?>" class="bg-light">
                    <ul class="list-unstyled mb-0 small">
                      <?php foreach ($row['detail'] as $d): ?>
                        <li class="py-1 border-bottom">
                          <strong><?= h($kindLabel((string)$d['kind'])) ?>: <?= h($d['name']) ?></strong>
                          — <?= h($d['spec_name'] ?? '') ?>
                          <?php if (($d['campus'] ?? '') !== ''): ?> · <?= h($d['campus']) ?><?php endif; ?>
                          <?php if (($d['building'] ?? '') !== ''): ?> · <?= h($d['building']) ?><?php endif; ?>
                          <?php if (($d['location'] ?? '') !== ''): ?> · <?= h($d['location']) ?><?php endif; ?>
                          <?php if (($d['assigned'] ?? '') !== ''): ?> · <?= t('rasd_assigned') ?> <?= h($d['assigned']) ?><?php endif; ?>
                          · <strong><?= (int)$d['qty'] ?></strong>
                          <?php if (!empty($d['serials'])): ?>
                            <span class="td-muted"><?= t('rasd_serial') ?>: <bdi dir="ltr"><?= h(implode('، ', $d['serials'])) ?></bdi></span>
                          <?php endif; ?>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </td>
                </tr>
              <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
            <tfoot><tr class="fw-bold">
              <td colspan="2"><?= t('rasd_total') ?> (<?= (int)($totals['items'] ?? 0) ?> <?= t('rasd_items_count') ?>)</td>
              <td class="text-center"><?= (int)($totals['labs'] ?? 0) ?></td>
              <td class="text-center"><?= (int)($totals['classrooms'] ?? 0) ?></td>
              <td class="text-center"><?= (int)($totals['places'] ?? 0) ?></td>
              <td class="text-center"><?= (int)($totals['assets'] ?? 0) ?></td>
              <td class="text-center"><?= (int)($totals['balance'] ?? 0) ?></td>
              <?php if ($hasOfficial): ?><td></td><td></td><?php endif; ?>
              <td class="no-print"></td>
            </tr></tfoot>
          </table>
        </div>
        <?= $pageLinks ?>
      </div></div>
    <?php endif; ?>

    <?php if ($unmatchedSpecs !== [] || (int)($totals['unlinked_zero'] ?? 0) > 0): ?>
      <div class="cardx mt-3"><div class="cardx-body">
        <h2 class="h5 fw-bold"><?= t('rasd_unmatched_title') ?> (<?= count($unmatchedSpecs) ?>)</h2>
        <p class="td-muted small"><?= t('rasd_unmatched_sub') ?></p>
        <?php [$specPage, $specLinks] = $paginate($unmatchedSpecs, 'sp', 25); ?>
        <div class="table-responsive"><table class="table align-middle mb-0">
          <thead><tr>
            <th><?= t('rasd_col_items') ?></th>
            <th class="text-center"><?= t('rasd_col_labs') ?></th>
            <th class="text-center"><?= t('rasd_col_classrooms') ?></th>
            <th class="text-center"><?= t('rasd_col_places') ?></th>
            <th class="text-center"><?= t('rasd_col_custody') ?></th>
            <th class="text-center"><?= t('rasd_balance') ?></th>
          </tr></thead>
          <tbody>
          <?php foreach ($specPage as $row): ?>
            <tr>
              <td><div class="fw-bold"><?= h($row['name']) ?></div>
                <?php if ($row['specs'] !== ''): ?><div class="td-muted small"><?= h($row['specs']) ?></div><?php endif; ?>
              </td>
              <td class="text-center"><?= (int)$row['labs'] ?></td>
              <td class="text-center"><?= (int)$row['classrooms'] ?></td>
              <td class="text-center"><?= (int)$row['places'] ?></td>
              <td class="text-center"><?= (int)$row['assets'] ?></td>
              <td class="text-center fw-bold"><?= (int)$row['balance'] ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
        <?= $specLinks ?>
        <?php if ((int)($totals['unlinked_zero'] ?? 0) > 0): ?>
          <div class="td-muted small mt-2"><?= h(t('rasd_unmatched_zero_note', ['count' => (int)$totals['unlinked_zero']])) ?></div>
        <?php endif; ?>
      </div></div>
    <?php endif; ?>

    <?php if (!empty($extras['monitors']) || !empty($extras['unlinked']) || (int)($extras['hidden'] ?? 0) > 0): ?>
      <div class="cardx mt-3"><div class="cardx-body">
        <h2 class="h5 fw-bold"><?= t('rasd_outside_title') ?></h2>
        <p class="td-muted small"><?= t('rasd_outside_sub') ?></p>
        <ul class="list-unstyled mb-0 small">
          <?php foreach (($extras['monitors'] ?? []) as $m): ?>
            <li class="py-1 border-bottom">
              <strong><?= t('rasd_outside_monitors') ?>:</strong>
              <?= h($m['name'] !== '' ? $m['name'] : t('rasd_monitors_generic')) ?>
              — <?= h($m['place']) ?><?php if ($m['campus'] !== ''): ?> · <?= h($m['campus']) ?><?php endif; ?>
              · <strong><?= (int)$m['qty'] ?></strong>
            </li>
          <?php endforeach; ?>
          <?php foreach (($extras['unlinked'] ?? []) as $u): ?>
            <li class="py-1 border-bottom">
              <strong><?= t('rasd_outside_unlinked') ?> (<?= h($kindLabel((string)$u['kind'])) ?>):</strong>
              <?= h($u['name'] !== '' ? $u['name'] : '—') ?>
              — <?= h($u['place']) ?><?php if ($u['campus'] !== ''): ?> · <?= h($u['campus']) ?><?php endif; ?>
              <?php if ($u['building'] !== ''): ?> · <?= h($u['building']) ?><?php endif; ?>
              · <strong><?= (int)$u['qty'] ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>
        <?php if ((int)($extras['hidden'] ?? 0) > 0): ?>
          <div class="td-muted small mt-2"><?= h(t('rasd_outside_hidden', ['count' => (int)$extras['hidden']])) ?></div>
        <?php endif; ?>
      </div></div>
    <?php endif; ?>

  <?php else: /* تبويب المطابقة */ ?>
    <div class="cardx mb-3"><div class="cardx-body">
      <h2 class="h5 fw-bold"><?= t('rasd_match_title') ?></h2>
      <p class="td-muted small mb-1"><?= t('rasd_match_sub') ?></p>
      <p class="small fw-bold mb-0"><?= h(t('rasd_match_counters', [
        'items' => (int)($totals['unmatched_items'] ?? 0),
        'specs' => (int)($totals['unmatched_specs'] ?? 0),
        'missing' => (int)($totals['missing_item_number'] ?? 0),
      ])) ?></p>
      <?php if (empty($can['edit'])): ?>
        <div class="alert alert-info py-2 mt-2 mb-0"><?= t('rasd_readonly_note') ?></div>
      <?php endif; ?>
    </div></div>

    <?php if ($preview !== null): ?>
      <div class="cardx mb-3 border-warning"><div class="cardx-body">
        <h2 class="h5 fw-bold"><?= t('rasd_import_preview_title') ?></h2>
        <p class="small"><?= h(t('rasd_import_counts', [
          'new' => (int)($preview['counts']['new'] ?? 0),
          'update' => (int)($preview['counts']['update'] ?? 0),
          'duplicate' => (int)($preview['counts']['duplicate'] ?? 0),
          'rejected' => (int)($preview['counts']['rejected'] ?? 0),
        ])) ?></p>
        <?php $previewRows = array_slice((array)($preview['rows'] ?? []), 0, 200); ?>
        <div class="table-responsive" style="max-height:420px;overflow:auto">
          <table class="table table-sm align-middle mb-0">
            <thead><tr>
              <th><?= t('rasd_import_line') ?></th><th><?= t('rasd_item_number') ?></th>
              <th><?= t('rasd_col_items') ?></th><th><?= t('rasd_official_balance') ?></th>
              <th><?= t('rasd_col_location') ?></th><th></th>
            </tr></thead>
            <tbody>
            <?php foreach ($previewRows as $pr): ?>
              <tr>
                <td><?= (int)$pr['line'] ?></td>
                <td><bdi dir="ltr"><?= h($pr['item_number']) ?></bdi></td>
                <td><?= h($pr['name']) ?></td>
                <td><?= !array_key_exists('official_balance', $pr) ? t('rasd_import_keep') : ($pr['official_balance'] === null ? '—' : (int)$pr['official_balance']) ?></td>
                <td><?= array_key_exists('location', $pr) ? h($pr['location']) : t('rasd_import_keep') ?></td>
                <td>
                  <?php $st = (string)$pr['status']; ?>
                  <span class="badge <?= $st === 'new' ? 'bg-success' : ($st === 'update' ? 'bg-primary' : ($st === 'duplicate' ? 'bg-warning text-dark' : 'bg-danger')) ?>">
                    <?= h(t('rasd_import_status_' . $st)) ?>
                  </span>
                  <?php if (($pr['reason'] ?? '') !== ''): ?><div class="td-muted small"><?= h($pr['reason']) ?></div><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ((int)($preview['truncated'] ?? 0) > 0): ?>
          <div class="alert alert-warning py-2 mt-2"><?= h(t('rasd_import_truncated', ['count' => (int)$preview['truncated']])) ?></div>
        <?php endif; ?>
        <?php if (count((array)($preview['rows'] ?? [])) > 200): ?>
          <div class="td-muted small mt-1"><?= count((array)$preview['rows']) ?> …</div>
        <?php endif; ?>
        <?php if (!empty($can['edit'])): ?>
          <form method="post" action="<?= url('reports/rasd_import_confirm') ?>" class="d-flex gap-2 mt-3">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <button type="submit" name="action" value="save" class="btn btn-primary btn-soft"><?= t('rasd_import_confirm_btn') ?></button>
            <button type="submit" name="action" value="cancel" class="btn btn-light border btn-soft"><?= t('rasd_import_cancel_btn') ?></button>
          </form>
        <?php endif; ?>
      </div></div>
    <?php endif; ?>

    <?php if (!empty($can['edit'])): ?>
      <div class="row g-3 mb-3">
        <div class="col-12 col-lg-5">
          <div class="cardx h-100"><div class="cardx-body">
            <h2 class="h6 fw-bold"><?= t('rasd_add_item') ?></h2>
            <form method="post" action="<?= url('reports/rasd_item_save') ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <div class="row g-2">
                <div class="col-5">
                  <label class="form-label small"><?= t('rasd_item_number') ?></label>
                  <input type="text" class="form-control input-soft" name="item_number" dir="ltr" style="text-align:start" maxlength="64" placeholder="<?= t('rasd_item_number_placeholder') ?>">
                </div>
                <div class="col-7">
                  <label class="form-label small"><?= t('rasd_item_name') ?> *</label>
                  <input type="text" class="form-control input-soft" name="name" required maxlength="255" placeholder="<?= t('rasd_item_name_placeholder') ?>">
                </div>
                <div class="col-5">
                  <label class="form-label small"><?= t('rasd_official_balance') ?></label>
                  <input type="number" min="0" class="form-control input-soft" name="official_balance">
                </div>
                <div class="col-7">
                  <label class="form-label small"><?= t('rasd_col_location') ?></label>
                  <input type="text" class="form-control input-soft" name="location" maxlength="255">
                </div>
              </div>
              <button type="submit" class="btn btn-primary btn-soft mt-2"><?= t('rasd_save') ?></button>
            </form>
          </div></div>
        </div>
        <div class="col-12 col-lg-7">
          <div class="cardx h-100"><div class="cardx-body">
            <h2 class="h6 fw-bold"><?= t('rasd_import_title') ?></h2>
            <p class="td-muted small"><?= t('rasd_import_hint') ?></p>
            <form method="post" enctype="multipart/form-data" action="<?= url('reports/rasd_import') ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="file" class="form-control input-soft mb-2" name="rasd_file" accept=".xlsx,.xlsm,.csv,.txt">
              <label class="form-label small"><?= t('rasd_import_paste_label') ?></label>
              <textarea class="form-control input-soft" name="paste" rows="4" placeholder="<?= t('rasd_import_paste_hint') ?>"></textarea>
              <button type="submit" class="btn btn-success btn-soft mt-2"><?= t('rasd_import_preview_btn') ?></button>
            </form>
          </div></div>
        </div>
      </div>

      <?php if ($bulk !== []): ?>
        <div class="cardx mb-3 border-success"><div class="cardx-body">
          <h2 class="h5 fw-bold"><?= h(t('rasd_bulk_title', ['count' => count($bulk)])) ?></h2>
          <p class="td-muted small"><?= t('rasd_bulk_sub') ?></p>
          <form method="post" action="<?= url('reports/rasd_bulk_link') ?>">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <div class="table-responsive" style="max-height:420px;overflow:auto">
              <table class="table table-sm align-middle mb-0">
                <thead><tr><th></th><th><?= t('rasd_item_number') ?></th><th><?= t('rasd_col_items') ?></th><th><?= t('rasd_linked_types') ?></th><th></th></tr></thead>
                <tbody>
                <?php foreach ($bulk as $b): ?>
                  <tr>
                    <td><input type="checkbox" class="form-check-input" name="pairs[]" value="<?= (int)$b['item_id'] ?>:<?= (int)$b['spec_id'] ?>" checked></td>
                    <td><bdi dir="ltr"><?= h($b['item_number']) ?></bdi></td>
                    <td><?= h($b['item_name']) ?></td>
                    <td><?= h($b['spec_name']) ?></td>
                    <td><span class="badge bg-success"><?= t('rasd_confidence_high') ?> <?= (int)$b['pct'] ?>%</span></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <button type="submit" class="btn btn-success btn-soft mt-2"><?= t('rasd_bulk_accept') ?></button>
          </form>
        </div></div>
      <?php endif; ?>
    <?php endif; ?>

    <?php [$matchRows, $matchLinks] = $paginate($rows, 'mp', 25); ?>
    <?php foreach ($matchRows as $row): ?>
      <div class="cardx mb-2"><div class="cardx-body">
        <div class="d-flex flex-wrap justify-content-between gap-2">
          <div>
            <span class="fw-bold">
              <?php if ($row['item_number'] !== ''): ?><bdi dir="ltr"><?= h($row['item_number']) ?></bdi> — <?php endif; ?>
              <?= h($row['name']) ?>
            </span>
            <span class="badge bg-light text-dark border"><?= t('rasd_balance') ?>: <?= (int)$row['balance'] ?></span>
            <?php if ($row['official_balance'] !== null): ?>
              <span class="badge bg-light text-dark border"><?= t('rasd_official_balance') ?>: <?= (int)$row['official_balance'] ?></span>
            <?php endif; ?>
            <?php if ($row['unmatched']): ?><span class="badge bg-warning text-dark"><?= t('rasd_unmatched_item') ?></span><?php endif; ?>
          </div>
          <?php if (!empty($can['edit'])): ?>
            <div class="d-flex gap-1">
              <button type="button" class="btn btn-outline-primary btn-sm btn-soft" data-bs-toggle="collapse" data-bs-target="#rasd-edit-<?= (int)$row['item_id'] ?>">
                <i class="bi bi-pencil ms-1"></i><?= t('rasd_edit_item') ?>
              </button>
              <form method="post" action="<?= url('reports/rasd_item_delete') ?>" class="d-inline"
                    onsubmit="return confirm(<?= h(json_encode(t('rasd_delete_item_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="id" value="<?= (int)$row['item_id'] ?>">
                <button type="submit" class="btn btn-outline-danger btn-sm btn-soft"><i class="bi bi-trash"></i></button>
              </form>
            </div>
          <?php endif; ?>
        </div>

        <?php if (!empty($can['edit'])): ?>
          <div class="collapse mt-2" id="rasd-edit-<?= (int)$row['item_id'] ?>">
            <form method="post" action="<?= url('reports/rasd_item_save') ?>" class="row g-2">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="id" value="<?= (int)$row['item_id'] ?>">
              <div class="col-4 col-md-2">
                <input type="text" class="form-control input-soft" name="item_number" dir="ltr" style="text-align:start" maxlength="64" value="<?= h($row['item_number']) ?>" placeholder="<?= t('rasd_item_number') ?>">
              </div>
              <div class="col-8 col-md-5">
                <input type="text" class="form-control input-soft" name="name" required maxlength="255" value="<?= h($row['name']) ?>">
              </div>
              <div class="col-4 col-md-2">
                <input type="number" min="0" class="form-control input-soft" name="official_balance" value="<?= $row['official_balance'] === null ? '' : (int)$row['official_balance'] ?>" placeholder="<?= t('rasd_official_balance') ?>">
              </div>
              <div class="col-5 col-md-2">
                <input type="text" class="form-control input-soft" name="location" maxlength="255" value="<?= h($row['location']) ?>" placeholder="<?= t('rasd_col_location') ?>">
              </div>
              <div class="col-3 col-md-1">
                <button type="submit" class="btn btn-primary btn-soft w-100"><?= t('rasd_save') ?></button>
              </div>
            </form>
          </div>
        <?php endif; ?>

        <div class="mt-2">
          <?php if ($row['linked_specs'] === []): ?>
            <span class="td-muted small"><?= t('rasd_no_linked_specs') ?></span>
          <?php else: ?>
            <?php foreach ($row['linked_specs'] as $ls): ?>
              <span class="badge bg-primary-subtle text-primary-emphasis border me-1 mb-1">
                <?= h($ls['name']) ?>
                <?php if (!empty($can['edit'])): ?>
                  <form method="post" action="<?= url('reports/rasd_link') ?>" class="d-inline">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="action" value="unlink">
                    <input type="hidden" name="spec_id" value="<?= (int)$ls['id'] ?>">
                    <button type="submit" class="btn btn-link btn-sm p-0 text-danger" title="<?= t('rasd_unlink_btn') ?>"><i class="bi bi-x-lg"></i></button>
                  </form>
                <?php endif; ?>
              </span>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>

        <?php if (!empty($can['edit']) && !empty($row['suggestions'])): ?>
          <div class="mt-2 small">
            <span class="td-muted"><?= t('rasd_suggestions') ?>:</span>
            <?php foreach ($row['suggestions'] as $sug): ?>
              <form method="post" action="<?= url('reports/rasd_link') ?>" class="d-inline-block me-1 mb-1">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="item_id" value="<?= (int)$row['item_id'] ?>">
                <input type="hidden" name="spec_id" value="<?= (int)$sug['id'] ?>">
                <button type="submit" class="btn btn-outline-success btn-sm btn-soft">
                  <?= h($sug['name']) ?> <?= $confBadge($sug) ?> · <?= t('rasd_accept_suggestion') ?>
                </button>
              </form>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($can['edit']) && $unlinkedOptions !== []): ?>
          <form method="post" action="<?= url('reports/rasd_link') ?>" class="d-flex gap-1 mt-2">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="item_id" value="<?= (int)$row['item_id'] ?>">
            <select class="form-select select-soft" name="spec_id" required>
              <option value=""><?= t('rasd_choose_spec') ?></option>
              <?php foreach ($unlinkedOptions as $opt): ?>
                <option value="<?= (int)$opt['id'] ?>"><?= h($opt['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary btn-soft text-nowrap"><?= t('rasd_link_btn') ?></button>
          </form>
        <?php endif; ?>
      </div></div>
    <?php endforeach; ?>
    <?= $matchLinks ?>

    <?php if ($unmatchedSpecs !== []): ?>
      <div class="cardx mt-3"><div class="cardx-body">
        <h2 class="h5 fw-bold"><?= t('rasd_unmatched_title') ?> (<?= count($unmatchedSpecs) ?>)</h2>
        <p class="td-muted small"><?= t('rasd_unmatched_sub') ?></p>
        <?php [$specPage2, $specLinks2] = $paginate($unmatchedSpecs, 'sp', 25); ?>
        <?php foreach ($specPage2 as $row): ?>
          <div class="border-bottom py-2">
            <div class="d-flex flex-wrap justify-content-between gap-2">
              <div>
                <span class="fw-bold"><?= h($row['name']) ?></span>
                <?php if ($row['specs'] !== ''): ?><span class="td-muted small">— <?= h($row['specs']) ?></span><?php endif; ?>
                <span class="badge bg-light text-dark border"><?= t('rasd_balance') ?>: <?= (int)$row['balance'] ?></span>
              </div>
              <?php if (!empty($can['edit'])): ?>
                <form method="post" action="<?= url('reports/rasd_item_from_spec') ?>" class="d-inline">
                  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                  <input type="hidden" name="spec_id" value="<?= (int)$row['spec_id'] ?>">
                  <button type="submit" class="btn btn-outline-primary btn-sm btn-soft"><?= t('rasd_create_item_from_spec') ?></button>
                </form>
              <?php endif; ?>
            </div>
            <?php if (!empty($can['edit']) && !empty($row['suggestions'])): ?>
              <div class="mt-1 small">
                <span class="td-muted"><?= t('rasd_suggestions') ?>:</span>
                <?php foreach ($row['suggestions'] as $sug): ?>
                  <form method="post" action="<?= url('reports/rasd_link') ?>" class="d-inline-block me-1 mb-1">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="item_id" value="<?= (int)$sug['id'] ?>">
                    <input type="hidden" name="spec_id" value="<?= (int)$row['spec_id'] ?>">
                    <button type="submit" class="btn btn-outline-success btn-sm btn-soft">
                      <?= h($sug['name']) ?> <?= $confBadge($sug) ?> · <?= t('rasd_accept_suggestion') ?>
                    </button>
                  </form>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <?php if (!empty($can['edit']) && $itemOptions !== []): ?>
              <form method="post" action="<?= url('reports/rasd_link') ?>" class="d-flex gap-1 mt-1">
                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <input type="hidden" name="spec_id" value="<?= (int)$row['spec_id'] ?>">
                <select class="form-select select-soft" name="item_id" required>
                  <option value=""><?= t('rasd_choose_item') ?></option>
                  <?php foreach ($itemOptions as $opt): ?>
                    <option value="<?= (int)$opt['id'] ?>"><?= h($opt['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-soft text-nowrap"><?= t('rasd_link_to_item') ?></button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?= $specLinks2 ?>
      </div></div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
