<?php
// app/views/locations/index.php

if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/header.php';
} else {
  require_once __DIR__ . '/../layouts/header.php';
}

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('intv')) {
  function intv($v): int {
    return (int)$v;
  }
}

if (!function_exists('buildUrl')) {
  function buildUrl(string $page, array $params = []): string {
    return url($page, $params);
  }
}

// ===== Data =====
$locations = $data['locations'] ?? [];
if (!is_array($locations) && !is_object($locations)) $locations = [];
$flash  = $data['flash'] ?? null;
$labInfo = $data['lab_info'] ?? [];
$classroomInfo = $data['classroom_info'] ?? [];
$placeInfo = $data['place_info'] ?? [];
$errors = $data['errors'] ?? [];
$canMerge = !empty($data['can_merge']);
$duplicatePreview = $data['duplicate_preview'] ?? null;
$canCleanupDuplicates = !empty($data['can_cleanup_duplicates']);

// ===== Build tree: parent_id => children =====
$byId = [];
$kids = [];
foreach ($locations as $l) {
  $id = intv($l->id ?? 0);
  if (!$id) continue;

  $byId[$id] = $l;

  $pid = $l->parent_id ?? 0;
  $pid = ($pid === '' || $pid === null) ? 0 : intv($pid);
  $kids[$pid][] = $id;
}

// ترتيب الأبناء: المباني أولاً ثم بقية الأنواع، وبالاسم طبيعياً
$typeOrder = ['Building' => 0, 'Department' => 1, 'Lab' => 2, 'Classroom' => 3, 'Warehouse' => 4, 'Office' => 5, 'College' => 6, 'Other' => 7];
foreach ($kids as $pid => $ids) {
  usort($ids, function ($a, $b) use ($byId, $typeOrder) {
    $ta = $typeOrder[trim((string)($byId[$a]->type ?? 'Other'))] ?? 6;
    $tb = $typeOrder[trim((string)($byId[$b]->type ?? 'Other'))] ?? 6;
    if ($ta !== $tb) return $ta <=> $tb;
    return strnatcasecmp((string)($byId[$a]->name_ar ?? ''), (string)($byId[$b]->name_ar ?? ''));
  });
  $kids[$pid] = $ids;
}

// عدّادات الشجرة الفرعية: مباني/قاعات/معامل تحت كل عقدة
$subCounts = [];
$countSub = function (int $id, array $seen = []) use (&$countSub, &$kids, &$byId, &$subCounts): array {
  if (isset($subCounts[$id])) return $subCounts[$id];
  if (isset($seen[$id])) return ['Building' => 0, 'Classroom' => 0, 'Lab' => 0, 'Warehouse' => 0, 'Office' => 0, 'all' => 0];
  $seen[$id] = true;
  $out = ['Building' => 0, 'Classroom' => 0, 'Lab' => 0, 'Warehouse' => 0, 'Office' => 0, 'all' => 0];
  foreach (($kids[$id] ?? []) as $cid) {
    $cid = (int)$cid;
    if (isset($seen[$cid])) continue;
    $out['all']++;
    $ct = trim((string)($byId[$cid]->type ?? ''));
    if (isset($out[$ct])) $out[$ct]++;
    foreach ($countSub($cid, $seen) as $k => $v) $out[$k] += $v;
  }
  return $subCounts[$id] = $out;
};

$totalLocations = count($byId);
$rootsCount     = count($kids[0] ?? []);

// ===== Type labels, icons & badge styles =====
$typeLabels = [
  'College'    => t('locations_type_college'),
  'Building'   => t('locations_type_building'),
  'Department' => t('locations_type_department'),
  'Lab'        => t('locations_type_lab'),
  'Classroom'  => t('locations_type_classroom'),
  'Warehouse'  => t('locations_type_warehouse'),
  'Office'     => t('locations_type_office'),
  'Other'      => t('locations_type_other'),
];

$typeIcons = [
  'College'    => 'bi-bank',
  'Building'   => 'bi-buildings',
  'Department' => 'bi-diagram-3',
  'Lab'        => 'bi-pc-display',
  'Classroom'  => 'bi-door-open',
  'Warehouse'  => 'bi-box-seam',
  'Office'     => 'bi-briefcase',
  'Other'      => 'bi-geo-alt',
];

$typeBadges = [
  'College'    => 'info',
  'Building'   => 'warn',
  'Department' => 'ok',
  'Lab'        => 'info',
  'Classroom'  => 'ok',
  'Warehouse'  => 'warn',
  'Office'     => 'muted',
  'Other'      => 'muted',
];

// ===== Flatten tree for parent select =====
$flat = [];
$walk = function ($parent, $depth) use (&$walk, &$kids, &$flat) {
  foreach (($kids[$parent] ?? []) as $id) {
    $flat[] = [$id, $depth];
    $walk($id, $depth + 1);
  }
};
$walk(0, 0);

// ===== Root add permission =====
$role = function_exists('currentRole') ? (string)currentRole() : 'user';
if (function_exists('normalizeRole')) {
  $role = normalizeRole($role);
}
$canAddRoot = in_array($role, ['super_admin', 'manager'], true);

// ===== Render tree node =====
$renderNode = function (int $id, int $depth = 0) use (
  &$renderNode, &$byId, &$kids, $typeLabels, $typeIcons, $typeBadges, $labInfo, $classroomInfo, $placeInfo, $countSub
) {
  if (!isset($byId[$id])) return;

  $loc      = $byId[$id];
  $childIds = $kids[$id] ?? [];
  $hasKids  = !empty($childIds);

  $name = trim((string)($loc->name_ar ?? ''));
  if ($name === '') $name = t('locations_fallback', ['id' => $id]);

  $type = trim((string)($loc->type ?? 'Other'));
  if ($type === '') $type = 'Other';

  $typeLabel = $typeLabels[$type] ?? $type;
  $icon      = $typeIcons[$type] ?? 'bi-diagram-3';
  $badgeCls  = $typeBadges[$type] ?? 'muted';

  $collapseId = 'locCollapse_' . $id;

  $canAdd    = function_exists('canManageLocation') ? (bool)canManageLocation($id, 'add') : true;
  $canEdit   = function_exists('canManageLocation') ? (bool)canManageLocation($id, 'edit') : true;
  $canDelete = function_exists('canManageLocation') ? (bool)canManageLocation($id, 'delete') : true;
  // عقدة مستودع/مكتب مربوطة بسجل مكان تنحذف معه، فتحتاج صلاحيته بعد
  if ($canDelete && !empty($placeInfo[$id])) {
    $canDelete = function_exists('can') && can('warehouses_offices.delete');
  }

  $pad = min(56, $depth * 18);
  $counts = $countSub($id);
  $searchText = mb_strtolower($name . ' ' . $typeLabel . ' ' . $id);
  ?>
  <div class="loc-node tree-node tree-level-<?= (int)$depth ?> loc-node-<?= h(mb_strtolower($type)) ?>" data-loc-search="<?= h($searchText) ?>">
    <div class="tree-node-head">
      <div class="d-flex align-items-center gap-2 flex-grow-1" style="min-width: 0;">
        <?php if ($pad > 0): ?>
          <div style="width: <?= (int)$pad ?>px; flex: 0 0 auto;"></div>
        <?php endif; ?>

        <button
          class="icon-btn loc-toggle-btn tree-toggle <?= $hasKids ? '' : 'opacity-0' ?>"
          type="button"
          data-bs-toggle="collapse"
          data-bs-target="#<?= h($collapseId) ?>"
          aria-expanded="false"
          aria-controls="<?= h($collapseId) ?>"
          title="<?= $hasKids ? t('locations_toggle_children') : '' ?>"
          <?= $hasKids ? '' : 'tabindex="-1" aria-hidden="true"' ?>
        >
          <i class="bi bi-chevron-down"></i>
        </button>

        <div class="loc-icon-box tree-icon-box">
          <i class="bi <?= h($icon) ?> text-primary"></i>
        </div>

        <div style="min-width: 0;">
          <div class="tree-name text-truncate" style="max-width: 520px;">
            <?= h($name) ?>
          </div>
          <div class="tree-badges mt-1">
            <span class="td-muted small" dir="ltr">ID: <?= (int)$id ?></span>
            <span class="badgex <?= h($badgeCls) ?>"><?= h($typeLabel) ?></span>
            <?php if ($hasKids): ?>
              <span class="td-muted small"><?= t('locations_children_count', ['count' => count($childIds)]) ?></span>
            <?php endif; ?>
            <?php if ($counts['Building'] > 0): ?>
              <span class="badgex warn"><i class="bi bi-buildings"></i> <?= t('locations_buildings_count', ['count' => $counts['Building']]) ?></span>
            <?php endif; ?>
            <?php if ($counts['Classroom'] > 0): ?>
              <span class="badgex ok"><i class="bi bi-door-open"></i> <?= t('locations_classrooms_count', ['count' => $counts['Classroom']]) ?></span>
            <?php endif; ?>
            <?php if ($counts['Warehouse'] > 0): ?>
              <span class="badgex warn"><i class="bi bi-box-seam"></i> <?= t('locations_warehouses_count', ['count' => $counts['Warehouse']]) ?></span>
            <?php endif; ?>
            <?php if ($counts['Office'] > 0): ?>
              <span class="badgex muted"><i class="bi bi-briefcase"></i> <?= t('locations_offices_count', ['count' => $counts['Office']]) ?></span>
            <?php endif; ?>
            <?php if ($counts['Lab'] > 0): ?>
              <span class="badgex info"><i class="bi bi-pc-display"></i> <?= t('locations_labs_count', ['count' => $counts['Lab']]) ?></span>
            <?php endif; ?>
            <?php if (!empty($classroomInfo[$id])): ?>
              <a class="badgex ok text-decoration-none" href="<?= h(buildUrl('classrooms/show', ['id' => (int)$classroomInfo[$id]['classroom_id']])) ?>"
                 title="<?= t('locations_classroom_open') ?>">
                <i class="bi bi-door-open"></i>
                <?= t('locations_classroom_readiness', ['count' => (int)$classroomInfo[$id]['readiness']]) ?>
              </a>
            <?php endif; ?>
            <?php if (!empty($placeInfo[$id])): ?>
              <a class="badgex warn text-decoration-none" href="<?= h(buildUrl('places/show', ['id' => (int)$placeInfo[$id]['classroom_id']])) ?>"
                 title="<?= t('locations_place_open') ?>">
                <i class="bi <?= ($placeInfo[$id]['place_type'] ?? '') === 'office' ? 'bi-briefcase' : 'bi-box-seam' ?>"></i>
                <?= t('places_type_' . (string)($placeInfo[$id]['place_type'] ?? 'warehouse')) ?> · <?= t('locations_place_items', ['count' => (int)$placeInfo[$id]['items_total']]) ?>
              </a>
            <?php endif; ?>
            <?php if (!empty($labInfo[$id])): ?>
              <a class="badgex ok text-decoration-none" href="<?= h(buildUrl('labs/show', ['id' => (int)$labInfo[$id]['lab_id']])) ?>"
                 title="<?= t('locations_lab_open') ?>">
                <i class="bi bi-pc-display"></i>
                <?= t('locations_lab_devices', ['count' => (int)$labInfo[$id]['devices']]) ?>
              </a>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="tree-actions no-print">
        <?php if ($canAdd): ?>
          <button
            class="icon-btn text-success"
            type="button"
            title="<?= t('locations_add_child') ?>"
            data-set-parent="<?= (int)$id ?>"
          >
            <i class="bi bi-plus-lg"></i>
          </button>
        <?php endif; ?>

        <?php if ($canEdit): ?>
          <a class="icon-btn text-primary" title="<?= t('locations_edit_action') ?>" href="<?= h(buildUrl('locations/edit', ['id' => $id])) ?>">
            <i class="bi bi-pencil"></i>
          </a>
        <?php endif; ?>

        <?php if ($canDelete): ?>
          <form method="post" action="<?= h(buildUrl('locations/delete', ['id' => $id])) ?>" class="m-0 d-inline"
                onsubmit="return confirm(<?= json_encode(t(!empty($placeInfo[$id]) ? 'places_delete_confirm' : 'locations_delete_confirm'), JSON_UNESCAPED_UNICODE) ?>);">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <button class="icon-btn text-danger" type="submit" title="<?= t('locations_delete_action') ?>">
              <i class="bi bi-trash"></i>
            </button>
          </form>
        <?php endif; ?>
      </div>
    </div>

    <?php if ($hasKids): ?>
      <div id="<?= h($collapseId) ?>" class="collapse">
        <div class="loc-node-children tree-children">
          <?php
            // داخل المبنى: المعامل ثم القاعات ثم المستودعات والمكاتب،
            // بعناوين مجموعات بدل قائمة طويلة مخلوطة
            $childGroups = [];
            if ($type === 'Building') {
              foreach ($childIds as $cid) {
                $childType = trim((string)($byId[(int)$cid]->type ?? 'Other'));
                if ($childType === '') $childType = 'Other';
                $childGroups[$childType][] = (int)$cid;
              }
              if (count($childGroups) < 2) $childGroups = [];
            }
            $groupOrder = [
              'Lab' => 'locations_group_labs',
              'Classroom' => 'locations_group_classrooms',
              'Warehouse' => 'locations_group_warehouses',
              'Office' => 'locations_group_offices',
              'Building' => 'locations_group_buildings',
              'Department' => 'locations_group_departments',
              'Other' => 'locations_group_other',
            ];
          ?>
          <?php if ($childGroups !== []): ?>
            <?php foreach ($groupOrder as $groupType => $groupKey): ?>
              <?php if (!empty($childGroups[$groupType])): ?>
                <div class="loc-type-group" data-loc-group="<?= h(mb_strtolower($groupType)) ?>">
                  <div class="loc-type-group-head" style="padding-inline-start: <?= (int)min(74, ($depth + 1) * 18) ?>px;">
                    <i class="bi <?= h($typeIcons[$groupType] ?? 'bi-geo-alt') ?>"></i>
                    <span><?= t($groupKey) ?></span>
                    <span class="badgex muted"><?= count($childGroups[$groupType]) ?></span>
                  </div>
                  <?php foreach ($childGroups[$groupType] as $cid) $renderNode((int)$cid, $depth + 1); ?>
                </div>
              <?php endif; ?>
            <?php endforeach; ?>
            <?php foreach ($childGroups as $groupType => $groupIds): ?>
              <?php if (!isset($groupOrder[$groupType])): ?>
                <div class="loc-type-group" data-loc-group="<?= h(mb_strtolower((string)$groupType)) ?>">
                  <div class="loc-type-group-head" style="padding-inline-start: <?= (int)min(74, ($depth + 1) * 18) ?>px;">
                    <i class="bi bi-geo-alt"></i>
                    <span><?= t('locations_group_other') ?></span>
                    <span class="badgex muted"><?= count($groupIds) ?></span>
                  </div>
                  <?php foreach ($groupIds as $cid) $renderNode((int)$cid, $depth + 1); ?>
                </div>
              <?php endif; ?>
            <?php endforeach; ?>
          <?php else: ?>
            <?php foreach ($childIds as $cid) $renderNode((int)$cid, $depth + 1); ?>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
  <?php
};
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-geo-alt text-primary ms-2"></i> <?= t('locations_index_title') ?>
      </h1>
      <div class="page-sub"><?= t('locations_index_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <button class="btn btn-light border btn-soft" type="button" onclick="openAll()">
        <i class="bi bi-arrows-expand ms-1"></i> <?= t('locations_expand_all') ?>
      </button>
      <button class="btn btn-light border btn-soft" type="button" onclick="closeAll()">
        <i class="bi bi-arrows-collapse ms-1"></i> <?= t('locations_collapse_all') ?>
      </button>

      <?php if ($canAddRoot): ?>
        <a class="btn btn-primary btn-soft" href="#addForm">
          <i class="bi bi-plus-lg ms-1"></i> <?= t('locations_add_title') ?>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <?php
    if (function_exists('flash')) {
      flash('location_msg');
      flash('access_denied');
    }
  ?>

  <?php if (!empty($flash)): ?>
    <div class="alert alert-info alert-dismissible fade show" role="alert">
      <?= h($flash) ?>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= t('locations_close') ?>"></button>
    </div>
  <?php endif; ?>

  <?php if (!empty($errors) && is_array($errors)): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
      <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle ms-1"></i> <?= t('locations_errors_title') ?></div>
      <ul class="m-0">
        <?php foreach ($errors as $e): ?>
          <li><?= h($e) ?></li>
        <?php endforeach; ?>
      </ul>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= t('locations_close') ?>"></button>
    </div>
  <?php endif; ?>


  <?php if ($canCleanupDuplicates && !empty($duplicatePreview)): ?>
  <div id="duplicatePlacesCleanup" class="cardx mb-3 no-print border-warning">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <span><i class="bi bi-intersect text-warning ms-1"></i> <?= t('locations_cleanup_title') ?></span>
      <span class="badgex warn"><?= (int)($duplicatePreview['counts']['duplicates'] ?? 0)
        + (int)($duplicatePreview['counts']['reclassify'] ?? 0)
        + (int)($duplicatePreview['counts']['review'] ?? 0) ?></span>
    </div>
    <div class="cardx-body">
      <p class="td-muted small"><?= t('locations_cleanup_hint') ?></p>
      <form method="post" action="<?= h(buildUrl('locations/cleanup_duplicates')) ?>"
            onsubmit="return confirm(<?= json_encode(t('locations_cleanup_confirm_prompt'), JSON_UNESCAPED_UNICODE) ?>);">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="fingerprint" value="<?= h($duplicatePreview['fingerprint'] ?? '') ?>">
        <?php
          $cleanupSections = [
            ['duplicates', 'locations_cleanup_duplicates'],
            ['reclassify', 'locations_cleanup_reclassify'],
            ['review', 'locations_cleanup_review'],
          ];
          $cleanupPlaceLabel = function (array $place): string {
            return trim((string)($place['campus'] ?? '') . ' — '
              . (string)($place['building'] ?? '') . ' — '
              . (string)($place['name'] ?? ''), ' —');
          };
        ?>
        <?php foreach ($cleanupSections as [$section, $titleKey]): ?>
          <?php if (!empty($duplicatePreview[$section])): ?>
          <h6 class="fw-bold mt-3"><?= t($titleKey, ['count' => count($duplicatePreview[$section])]) ?></h6>
          <div class="table-responsive">
            <table class="table table-sm align-middle">
              <thead><tr>
                <th><?= t('locations_cleanup_room') ?></th>
                <th><?= t('locations_cleanup_target') ?></th>
                <th><?= t('locations_cleanup_links') ?></th>
                <?php if ($section === 'review'): ?><th><?= t('locations_cleanup_action') ?></th><?php endif; ?>
              </tr></thead>
              <tbody>
              <?php foreach ($duplicatePreview[$section] as $entry): $room = $entry['room']; ?>
                <tr>
                  <td><?= h($cleanupPlaceLabel($room)) ?>
                    <span class="td-muted small" dir="ltr">#<?= (int)$room['id'] ?></span>
                    <?php if (!empty($entry['blocked'])): ?>
                      <div class="text-danger small fw-bold">
                        <?= t('locations_cleanup_blocked_' . (string)$entry['blocked']) ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if ($section === 'duplicates'): ?>
                      <?= t('locations_cleanup_lab_line', ['name' => h($cleanupPlaceLabel($entry['lab']))]) ?>
                    <?php elseif ($section === 'reclassify'): ?>
                      <?= t('locations_cleanup_type_line', [
                        'type' => h(t('places_type_' . (string)$entry['target_type']))]) ?>
                    <?php else: ?>
                      <span class="td-muted">—</span>
                    <?php endif; ?>
                  </td>
                  <td class="small"><?= t('locations_cleanup_links_line', [
                    'items' => (int)($entry['counts']['items'] ?? 0),
                    'tickets' => (int)($entry['counts']['tickets'] ?? 0),
                    'bookings' => (int)($entry['counts']['bookings'] ?? 0),
                    'tours' => (int)($entry['counts']['tours'] ?? 0),
                  ]) ?></td>
                  <?php if ($section === 'review'): ?>
                  <td>
                    <select name="review_action[<?= (int)$room['id'] ?>]" class="form-select form-select-sm"
                            <?= !empty($entry['blocked']) ? 'disabled' : '' ?>>
                      <option value="keep" selected><?= t('locations_cleanup_keep') ?></option>
                      <option value="lab"><?= t('locations_cleanup_as_lab') ?></option>
                      <option value="warehouse"><?= t('locations_cleanup_as_warehouse') ?></option>
                      <option value="office"><?= t('locations_cleanup_as_office') ?></option>
                    </select>
                  </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-warning btn-soft mt-2">
          <i class="bi bi-magic ms-1"></i> <?= t('locations_cleanup_confirm') ?>
        </button>
      </form>
    </div>
  </div>
  <?php endif; ?>

  <!-- نموذج إضافة موقع جديد -->
  <div id="addForm" class="cardx mb-3 no-print">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-plus-circle text-primary"></i>
        <span><?= t('locations_add_title') ?></span>
      </div>
      <?php if (!$canAddRoot): ?>
        <span class="td-muted small"><?= t('locations_add_root_note') ?></span>
      <?php endif; ?>
    </div>

    <div class="cardx-body">
      <form method="post" action="<?= h(buildUrl('locations/add')) ?>">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3 align-items-end">
          <div class="col-lg-4 col-md-6">
            <label class="form-label fw-bold" for="parent_id"><?= t('locations_parent_label') ?></label>
            <select id="parent_id" name="parent_id" class="form-select select-soft">
              <?php if ($canAddRoot): ?>
                <option value="0"><?= t('locations_parent_none') ?></option>
              <?php else: ?>
                <option value=""><?= t('locations_parent_choose') ?></option>
              <?php endif; ?>

              <?php foreach ($flat as $row): ?>
                <?php
                  [$pid, $depth] = $row;
                  $p     = $byId[$pid] ?? null;
                  $pName = $p ? trim((string)($p->name_ar ?? '')) : '';
                  if ($pName === '') $pName = t('locations_fallback', ['id' => (int)$pid]);
                  $pref = str_repeat('— ', (int)$depth);
                ?>
                <option value="<?= (int)$pid ?>">
                  <?= h($pref . $pName) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="td-muted small mt-1"><?= t('locations_parent_top_hint') ?></div>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-bold"><?= t('locations_type_label') ?></label>
            <select name="type" class="form-select select-soft">
              <?php foreach ($typeLabels as $k => $label): ?>
                <option value="<?= h($k) ?>"><?= h($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-lg-3 col-md-6">
            <label class="form-label fw-bold"><?= t('locations_name_ar') ?> <span class="text-danger">*</span></label>
            <input name="name_ar" class="form-control input-soft" required placeholder="<?= t('locations_name_ar_placeholder') ?>">
          </div>

          <div class="col-lg-2 col-md-6">
            <label class="form-label fw-bold"><?= t('locations_name_en') ?></label>
            <input name="name_en" class="form-control input-soft" dir="ltr" placeholder="<?= t('locations_name_en_optional_placeholder') ?>">
          </div>

          <div class="col-12">
            <button class="btn btn-primary btn-soft" type="submit">
              <i class="bi bi-check2-circle ms-1"></i> <?= t('locations_save') ?>
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>


  <?php if ($canMerge): ?>
  <div id="mergeLocations" class="cardx mb-3 no-print">
    <div class="card-header d-flex align-items-center gap-2">
      <i class="bi bi-intersect text-primary"></i>
      <span><?= t('locations_merge_title') ?></span>
    </div>
    <div class="cardx-body">
      <p class="td-muted small"><?= t('locations_merge_hint') ?></p>
      <form method="post" action="<?= h(buildUrl('locations/merge_preview')) ?>" id="mergeLocationsForm">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <div class="row g-3 align-items-end">
          <?php foreach ([
            ['source_id', 'locations_merge_source', 'bi-box-arrow-in-right'],
            ['target_id', 'locations_merge_target', 'bi-check2-circle'],
          ] as [$field, $labelKey, $icon]): ?>
            <div class="col-lg-5 col-md-6">
              <label class="form-label fw-bold" for="merge_<?= $field ?>">
                <i class="bi <?= $icon ?>"></i> <?= t($labelKey) ?>
              </label>
              <select id="merge_<?= $field ?>" name="<?= $field ?>" class="form-select select-soft" required>
                <option value=""><?= t('locations_merge_choose') ?></option>
                <?php foreach ($flat as $row): ?>
                  <?php
                    [$locId, $depth] = $row;
                    $loc = $byId[$locId] ?? null;
                    $locName = $loc ? trim((string)($loc->name_ar ?? '')) : '';
                    if ($locName === '') $locName = t('locations_fallback', ['id' => (int)$locId]);
                    $locType = $typeLabels[trim((string)($loc->type ?? 'Other'))] ?? trim((string)($loc->type ?? ''));
                  ?>
                  <option value="<?= (int)$locId ?>">
                    <?= h(str_repeat('— ', (int)$depth) . $locName . ' · ' . $locType . ' · ID: ' . (int)$locId) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php endforeach; ?>
          <div class="col-lg-2 col-md-12">
            <button class="btn btn-warning btn-soft w-100" type="submit">
              <i class="bi bi-eye ms-1"></i> <?= t('locations_merge_preview_btn') ?>
            </button>
          </div>
        </div>
      </form>
    </div>
  </div>
  <script>
  document.getElementById('mergeLocationsForm')?.addEventListener('submit', function (e) {
    var source = document.getElementById('merge_source_id');
    var target = document.getElementById('merge_target_id');
    if (source && target && source.value && source.value === target.value) {
      e.preventDefault();
      target.setCustomValidity(<?= json_encode(t('locations_merge_same'), JSON_UNESCAPED_UNICODE) ?>);
      target.reportValidity();
      target.setCustomValidity('');
    }
  });
  </script>
  <?php endif; ?>

  <!-- شجرة الهيكل التنظيمي -->
  <div id="locationsTree" class="cardx">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-diagram-3 text-primary"></i>
        <span><?= t('locations_tree_title') ?></span>
      </div>
      <div class="d-flex gap-2">
        <span class="badgex info"><?= t('locations_roots_count', ['count' => $rootsCount]) ?></span>
        <span class="badgex muted"><?= t('locations_total_count', ['count' => $totalLocations]) ?></span>
      </div>
    </div>

    <div class="cardx-body">
      <div class="td-muted small mb-3">
        <i class="bi bi-info-circle ms-1"></i> <?= t('locations_tree_hint') ?>
      </div>
      <div class="mb-3 no-print">
        <input type="search" id="locationsTreeSearch" class="form-control input-soft"
               placeholder="<?= t('locations_tree_search_placeholder') ?>" autocomplete="off">
        <div id="locationsTreeNoResults" class="text-center td-muted py-4" hidden>
          <i class="bi bi-search fs-3 d-block mb-2 opacity-50"></i><?= t('locations_tree_no_results') ?>
        </div>
      </div>

      <?php if (empty($kids[0])): ?>
        <div class="text-center td-muted py-5">
          <i class="bi bi-geo-alt fs-1 d-block mb-2 opacity-50"></i>
          <?= t('locations_empty') ?>
        </div>
      <?php else: ?>
        <?php foreach ($kids[0] as $rootId): ?>
          <?php $renderNode((int)$rootId, 0); ?>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

</div>

<script>
  // الشجرة تبدأ مقفلة كل مرة؛ الفتح يدوي أو مؤقت مع البحث، ولا ينحفظ.
  var locationsSearchSnapshot = null;
  var locationsSearchActive = false;
  var locationsSearchAuto = false;

  function locationCollapseEls() {
    return Array.prototype.slice.call(document.querySelectorAll('#locationsTree .collapse'));
  }

  function setLocationCollapse(el, open) {
    if (!el) return;
    document.querySelectorAll('#locationsTree .tree-toggle[data-bs-target="#' + el.id + '"]').forEach(function (toggle) {
      if (toggle.getAttribute('aria-hidden') !== 'true') {
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      }
    });
    if (window.bootstrap && bootstrap.Collapse) {
      var collapse = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
      if (open) collapse.show(); else collapse.hide();
    } else {
      el.classList.toggle('show', open);
    }
  }

  function setAllLocationCollapses(open) {
    if (locationsSearchActive && locationsSearchSnapshot) {
      Object.keys(locationsSearchSnapshot).forEach(function (id) {
        locationsSearchSnapshot[id] = open;
      });
    }
    locationsSearchAuto = true;
    locationCollapseEls().forEach(function (el) { setLocationCollapse(el, open); });
    locationsSearchAuto = false;
  }

  function openAll() { setAllLocationCollapses(true); }
  function closeAll() { setAllLocationCollapses(false); }

  // لو Bootstrap ما حمّل، السهم نفسه يفتح/يسكّر بدون مكتبة.
  document.querySelectorAll('#locationsTree .tree-toggle[data-bs-target]').forEach(function (toggle) {
    toggle.addEventListener('click', function () {
      if (window.bootstrap && bootstrap.Collapse) return;
      var el = document.querySelector(toggle.getAttribute('data-bs-target'));
      if (!el) return;
      var open = !el.classList.contains('show');
      setLocationCollapse(el, open);
      if (locationsSearchActive && locationsSearchSnapshot) {
        locationsSearchSnapshot[el.id] = open;
      }
    });
  });

  // فتح/إقفال يدوي أثناء البحث يصير هو الحالة اللي نرجع لها بعد مسحه.
  locationCollapseEls().forEach(function (el) {
    ['show.bs.collapse', 'hide.bs.collapse'].forEach(function (eventName) {
      el.addEventListener(eventName, function () {
        if (locationsSearchActive && !locationsSearchAuto && locationsSearchSnapshot) {
          locationsSearchSnapshot[el.id] = eventName === 'show.bs.collapse';
        }
      });
    });
  });

  // بحث الشجرة: يظهر المطابق وأباؤه ويفتحهم مؤقتاً، ويخفي بقية الفروع.
  // مسح البحث يرجع لما كان مفتوحاً يدوياً قبل البحث (مقفل افتراضياً).
  (function () {
    var input = document.getElementById('locationsTreeSearch');
    if (!input) return;
    var noResults = document.getElementById('locationsTreeNoResults');
    input.addEventListener('input', function () {
      var q = input.value.trim().toLowerCase();
      var nodes = Array.prototype.slice.call(document.querySelectorAll('#locationsTree .loc-node'));
      if (q === '') {
        nodes.forEach(function (n) { n.hidden = false; });
        document.querySelectorAll('#locationsTree .loc-type-group').forEach(function (g) { g.hidden = false; });
        if (noResults) noResults.hidden = true;
        if (locationsSearchActive) {
          var snapshot = locationsSearchSnapshot || {};
          locationsSearchActive = false;
          locationsSearchSnapshot = null;
          locationsSearchAuto = true;
          locationCollapseEls().forEach(function (el) {
            setLocationCollapse(el, snapshot[el.id] === true);
          });
          locationsSearchAuto = false;
        }
        return;
      }
      if (!locationsSearchActive) {
        locationsSearchSnapshot = {};
        locationCollapseEls().forEach(function (el) {
          locationsSearchSnapshot[el.id] = el.classList.contains('show');
        });
        locationsSearchActive = true;
      }
      var visible = new Set();
      nodes.forEach(function (n) {
        if ((n.getAttribute('data-loc-search') || '').indexOf(q) !== -1) {
          visible.add(n);
          var p = n.parentElement ? n.parentElement.closest('.loc-node') : null;
          while (p) { visible.add(p); p = p.parentElement ? p.parentElement.closest('.loc-node') : null; }
          n.querySelectorAll('.loc-node').forEach(function (d) { visible.add(d); });
        }
      });
      nodes.forEach(function (n) { n.hidden = !visible.has(n); });
      document.querySelectorAll('#locationsTree .loc-type-group').forEach(function (g) {
        g.hidden = !Array.prototype.some.call(
          g.querySelectorAll(':scope > .loc-node'), function (n) { return !n.hidden; });
      });
      locationsSearchAuto = true;
      visible.forEach(function (n) {
        setLocationCollapse(n.querySelector(':scope > .collapse'), true);
      });
      locationsSearchAuto = false;
      if (noResults) noResults.hidden = visible.size > 0;
    });
  })();

  document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-set-parent]');
    if (!btn) return;
    const parentId = btn.getAttribute('data-set-parent');
    const sel = document.getElementById('parent_id');
    if (sel) {
      sel.value = parentId;
      sel.focus();
    }
    const form = document.getElementById('addForm');
    if (form) form.scrollIntoView({ behavior: 'smooth', block: 'start' });
  });
</script>

<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}