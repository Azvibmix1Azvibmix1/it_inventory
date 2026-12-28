<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$byCampus  = $data['by_campus'] ?? [];
$campuses  = $data['campuses'] ?? [];
$q         = (string)($data['q'] ?? '');
$campus    = (string)($data['campus'] ?? '');
$readiness = (string)($data['readiness'] ?? '');
$totals    = $data['totals'] ?? ['rooms' => 0, 'ready_rooms' => 0, 'items' => 0,
                                 'maintenance' => 0, 'missing' => 0, 'damaged' => 0,
                                 'working' => 0, 'readiness' => 0];
$preview   = $data['preview'] ?? null;
$isPlaces  = ($data['mode'] ?? 'classrooms') === 'places';
$base      = (string)($data['route_base'] ?? 'classrooms');
$permModule = (string)($data['perm_module'] ?? 'classrooms');
$placeTypeFilter = (string)($data['place_type_filter'] ?? '');
$canCreate = function_exists('can') ? can($permModule . '.create') : false;
$canEdit   = function_exists('can') ? can($permModule . '.edit') : false;
$canDelete = function_exists('can') ? can($permModule . '.delete') : false;
$canExport = !function_exists('can') || can('reports.export');
$canTicket = function_exists('can') ? can('tickets.create') : false;
$itemsByRoom = $data['items_by_room'] ?? [];
// بحث أو فلتر شغال: افتح المقر والمبنى المطابق من نفسك
$groupFilterActive = $q !== '' || $campus !== '' || $readiness !== '';
// زر «التفاصيل» اللي يفتح تفاصيل القاعة بنفس الصفحة
$expandToggleHtml = function (string $targetId): string {
    return '<button type="button" class="btn btn-sm btn-light border expand-toggle no-print" data-tour="rooms-expand"'
        . ' aria-expanded="false" aria-controls="' . $targetId . '"'
        . ' data-label-show="' . htmlspecialchars(t('expand_details'), ENT_QUOTES, 'UTF-8') . '"'
        . ' data-label-hide="' . htmlspecialchars(t('expand_hide_details'), ENT_QUOTES, 'UTF-8') . '">'
        . '<i class="bi bi-chevron-down expand-chevron" aria-hidden="true"></i> '
        . '<span class="expand-toggle-label">' . htmlspecialchars(t('expand_details'), ENT_QUOTES, 'UTF-8') . '</span>'
        . '</button>';
};
$exportParams = array_filter(
    ['q' => $q, 'campus' => $campus, 'readiness' => $readiness,
     'place_type' => $placeTypeFilter],
    fn($v) => $v !== ''
);
// شارة نوع المكان بوضع المستودعات والمكاتب
$placeTypeBadge = function ($room) use ($isPlaces): string {
    if (!$isPlaces) return '';
    $type = Classroom::normalizePlaceType((string)($room->place_type ?? 'classroom'));
    return ' <span class="badgex ' . ($type === 'warehouse' ? 'warn' : 'info') . '">'
        . '<i class="bi ' . Classroom::placeTypeIcon($type) . '"></i> '
        . htmlspecialchars(Classroom::placeTypeLabel($type), ENT_QUOTES, 'UTF-8') . '</span>';
};
$readinessBadge = function (int $pct, int $itemsTotal): string {
    if ($itemsTotal === 0) {
        return '<span class="badgex muted">'
            . htmlspecialchars(t('classrooms_readiness_empty'), ENT_QUOTES, 'UTF-8') . '</span>';
    }
    $cls = $pct >= 90 ? 'ok' : ($pct >= 60 ? 'warn' : 'danger');
    return '<span class="badgex ' . $cls . '" dir="ltr">' . $pct . '%</span>';
};
$roomIssuesHtml = function ($room): string {
    $issues = [];
    if ((int)$room->maintenance_items > 0) {
        $issues[] = t('classrooms_issue_maintenance', ['count' => (int)$room->maintenance_items]);
    }
    if ((int)$room->missing_items > 0) {
        $issues[] = t('classrooms_issue_missing', ['count' => (int)$room->missing_items]);
    }
    if ((int)$room->damaged_items > 0) {
        $issues[] = t('classrooms_issue_damaged', ['count' => (int)$room->damaged_items]);
    }
    return $issues
        ? '<span class="text-danger fw-bold">' . htmlspecialchars(implode(' · ', $issues), ENT_QUOTES, 'UTF-8') . '</span>'
        : '<span class="text-muted">-</span>';
};
$roomActionsHtml = function ($room, string $detailTarget = '') use ($canEdit, $canDelete, $expandToggleHtml, $base, $isPlaces): string {
    ob_start(); ?>
    <?php if ($detailTarget !== ''): ?><?= $expandToggleHtml($detailTarget) ?><?php endif; ?>
    <a href="<?= url($base . '/show', ['id' => (int)$room->id]) ?>" class="btn btn-sm btn-outline-primary classroom-card-view">
      <i class="bi bi-eye"></i> <?= t('classrooms_view') ?>
    </a>
    <?php if ($canEdit): ?>
      <button type="button" class="btn btn-sm btn-light border" title="<?= t('classrooms_edit') ?>"
              aria-label="<?= t('classrooms_edit') ?>"
              data-bs-toggle="modal" data-bs-target="#classroomFormModal"
              data-room-id="<?= (int)$room->id ?>"
              data-room-name="<?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?>"
              data-room-campus="<?= htmlspecialchars((string)$room->campus, ENT_QUOTES, 'UTF-8') ?>"
              data-room-building="<?= htmlspecialchars((string)$room->building, ENT_QUOTES, 'UTF-8') ?>"
              data-room-capacity="<?= (int)$room->capacity ?>"
              data-room-place-type="<?= htmlspecialchars((string)($room->place_type ?? 'classroom'), ENT_QUOTES, 'UTF-8') ?>"
              data-room-notes="<?= htmlspecialchars((string)($room->notes ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <i class="bi bi-pencil"></i>
      </button>
    <?php endif; ?>
    <?php if ($canDelete): ?>
      <form method="POST" action="<?= url($base . '/delete') ?>" class="d-inline"
            onsubmit="return confirm(<?= htmlspecialchars(json_encode(t($isPlaces ? 'places_delete_confirm' : 'classrooms_delete_confirm'), JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>)">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" value="<?= (int)$room->id ?>">
        <button type="submit" class="btn btn-sm btn-light border text-danger" title="<?= t('classrooms_delete') ?>"
                aria-label="<?= t('classrooms_delete') ?>">
          <i class="bi bi-trash"></i>
        </button>
      </form>
    <?php endif; ?>
    <?php return (string)ob_get_clean();
};
// محتوى تفاصيل القاعة (يُستخدم بصف الجدول وبطاقة الجوال)
$roomDetailHtml = function ($room) use ($itemsByRoom, $readinessBadge, $roomIssuesHtml, $canTicket, $base, $isPlaces, $placeTypeBadge): string {
    $items = $itemsByRoom[(int)$room->id] ?? [];
    $updated = (string)($room->updated_at ?? '');
    foreach ($items as $item) {
        if ((string)($item->updated_at ?? '') > $updated) {
            $updated = (string)$item->updated_at;
        }
    }
    $statusBadge = [
        'working'           => 'bg-success-subtle text-success',
        'needs_maintenance' => 'bg-warning-subtle text-warning-emphasis',
        'missing'           => 'bg-danger-subtle text-danger',
        'damaged'           => 'bg-danger-subtle text-danger',
    ];
    ob_start(); ?>
    <div class="expand-detail-inner">
      <dl class="expand-meta">
        <div><dt><?= t('classrooms_campus') ?></dt>
             <dd><?= htmlspecialchars((string)($room->campus ?: '-'), ENT_QUOTES, 'UTF-8') ?></dd></div>
        <div><dt><?= t('classrooms_building') ?></dt>
             <dd><?= htmlspecialchars((string)(($room->building ?? '') !== '' && class_exists('Location') ? Location::normalizeBuildingName((string)$room->building) : ($room->building ?: '-')), ENT_QUOTES, 'UTF-8') ?></dd></div>
        <?php if ($isPlaces): ?><div><dt><?= t('places_col_type') ?></dt>
             <dd><?= $placeTypeBadge($room) ?></dd></div><?php endif; ?>
        <div><dt><?= t($isPlaces ? 'places_capacity' : 'classrooms_capacity') ?></dt>
             <dd><?= (int)$room->capacity > 0 ? (int)$room->capacity : '-' ?></dd></div>
        <div><dt><?= t('classrooms_readiness') ?></dt>
             <dd><?= $readinessBadge((int)$room->readiness, Classroom::roomReadinessTotal($room)) ?></dd></div>
        <div><dt><?= t('classrooms_issues') ?></dt><dd class="small"><?= $roomIssuesHtml($room) ?></dd></div>
        <div><dt><?= t('expand_last_update') ?></dt>
             <dd dir="ltr" class="text-end"><?= $updated !== '' ? htmlspecialchars(substr($updated, 0, 16), ENT_QUOTES, 'UTF-8') : '—' ?></dd></div>
      </dl>
      <div class="expand-section-title"><?= t('classrooms_items') ?> (<?= count($items) ?>)</div>
      <?php if (empty($items)): ?>
        <div class="small text-muted"><?= t($isPlaces ? 'places_items_empty' : 'classrooms_items_empty') ?></div>
      <?php else: ?>
        <?php foreach ($items as $item): ?>
          <?php $st = Classroom::normalizeStatus((string)$item->status); ?>
          <div class="expand-line">
            <span class="expand-line-main"><?= htmlspecialchars(Classroom::itemTypeLabel((string)$item->item_type), ENT_QUOTES, 'UTF-8') ?></span>
            <span class="badge bg-info-subtle text-info border"><?= (int)$item->quantity ?></span>
            <span class="badge <?= $statusBadge[$st] ?? 'bg-secondary-subtle text-secondary' ?> border">
              <?= htmlspecialchars(Classroom::statusLabel($st), ENT_QUOTES, 'UTF-8') ?>
            </span>
            <?php
              $itemSub = array_filter([
                  trim((string)($item->brand_model ?? '')),
                  trim((string)($item->serial ?? '')),
                  trim((string)($item->notes ?? '')),
              ], fn($v) => $v !== '');
            ?>
            <?php if ($itemSub): ?>
              <span class="expand-line-sub"><?= htmlspecialchars(implode(' · ', $itemSub), ENT_QUOTES, 'UTF-8') ?></span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
      <?php if (!empty($room->notes)): ?>
        <div class="small text-muted mt-2">
          <span class="fw-bold"><?= t('classrooms_notes') ?>:</span>
          <?= nl2br(htmlspecialchars((string)$room->notes, ENT_QUOTES, 'UTF-8')) ?>
        </div>
      <?php endif; ?>
      <div class="expand-actions">
        <a href="<?= url($base . '/show', ['id' => (int)$room->id]) ?>" class="btn btn-sm btn-outline-primary">
          <i class="bi bi-eye"></i> <?= t($isPlaces ? 'places_open_full' : 'classrooms_open_full') ?>
        </a>
        <?php if ($canTicket): ?>
          <a href="<?= url($base . '/ticket', ['classroom_id' => (int)$room->id]) ?>" class="btn btn-sm btn-outline-warning">
            <i class="bi bi-ticket-perforated"></i> <?= t($isPlaces ? 'places_ticket_room' : 'classrooms_ticket_room') ?>
          </a>
        <?php endif; ?>
      </div>
    </div>
    <?php return (string)ob_get_clean();
};
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi <?= $isPlaces ? 'bi-box-seam' : 'bi-door-open' ?> text-primary"></i> <?= t($isPlaces ? 'places_title' : 'classrooms_title') ?></h1>
      <div class="page-sub"><?= t($isPlaces ? 'places_subtitle' : 'classrooms_subtitle') ?></div>
      <div class="page-sub small text-muted"><?= t($isPlaces ? 'places_readiness_hint' : 'classrooms_readiness_hint') ?></div>
    </div>
    <div class="page-actions">
      <?= !$isPlaces && function_exists('guidedTourHtml') ? guidedTourHtml('classrooms') : '' ?>
      <?php if ($canExport): ?>
      <a href="<?= htmlspecialchars(url($base . '/print', $exportParams), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-light border">
        <i class="bi bi-printer"></i> <?= t($isPlaces ? 'places_print' : 'classrooms_print') ?>
      </a>
      <?php endif; ?>
      <a href="<?= htmlspecialchars(url($base . '/qr_stickers', $exportParams), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" class="btn btn-light border" data-tour="rooms-qr">
        <i class="bi bi-qr-code"></i> <?= t('classrooms_qr_stickers') ?>
      </a>
      <?php if ($canExport): ?>
      <a href="<?= htmlspecialchars(url($base . '/export_excel', $exportParams), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-success">
        <i class="bi bi-file-earmark-excel"></i> <?= t('classrooms_export_excel') ?>
      </a>
      <?php endif; ?>
      <?php if ($canCreate): ?>
        <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#classroomsImportModal">
          <i class="bi bi-file-earmark-spreadsheet"></i> <?= t('classrooms_import') ?>
        </button>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#classroomFormModal">
          <i class="bi bi-plus-lg"></i> <?= t($isPlaces ? 'places_add' : 'classrooms_add') ?>
        </button>
      <?php endif; ?>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('classrooms_msg'); } ?>

  <?php if ($preview): $st = $preview['stats'] ?? []; ?>
    <div class="cardx p-3 mb-4 border-warning" id="classrooms-import-preview">
      <h5 class="fw-bold mb-2"><i class="bi bi-eye text-warning"></i> <?= t('classrooms_import_preview_title') ?></h5>
      <p class="small text-muted mb-3">
        <?= t('classrooms_import_preview_desc', [
            'file' => htmlspecialchars((string)($preview['file_name'] ?? ''), ENT_QUOTES, 'UTF-8'),
            'new_rooms' => (int)($st['new_rooms'] ?? 0), 'upd_rooms' => (int)($st['upd_rooms'] ?? 0),
            'new_items' => (int)($st['new_items'] ?? 0), 'upd_items' => (int)($st['upd_items'] ?? 0),
            'skipped' => (int)($st['skipped'] ?? 0),
            'scope_skipped' => (int)($st['scope_skipped'] ?? 0),
        ]) ?>
      </p>
      <?php if (!empty($preview['asfan'])): $asfan = $preview['asfan']; ?>
        <p class="small mb-3">
          <i class="bi bi-building text-success"></i>
          <?= t(!empty($asfan['is_asfan']) ? 'classrooms_import_asfan_desc' : 'classrooms_import_census_desc', [
              'campus' => htmlspecialchars((string)(($asfan['campus'] ?? '') !== '' ? $asfan['campus'] : t('classrooms_no_campus')), ENT_QUOTES, 'UTF-8'),
              'buildings' => htmlspecialchars(implode('، ', (array)($asfan['buildings'] ?? [])), ENT_QUOTES, 'UTF-8'),
          ]) ?>
        </p>
      <?php endif; ?>
      <?php if (!empty($st['rooms_by_type'])): ?>
        <p class="small mb-2">
          <i class="bi bi-diagram-3 text-primary"></i>
          <?= t('classrooms_import_types_line', [
              'classrooms' => (int)($st['rooms_by_type']['classroom'] ?? 0),
              'warehouses' => (int)($st['rooms_by_type']['warehouse'] ?? 0),
              'offices' => (int)($st['rooms_by_type']['office'] ?? 0),
          ]) ?>
          <?php if (!empty($st['reclassified_rooms'])): ?>
            <?= t('classrooms_import_reclassified_line', ['count' => (int)$st['reclassified_rooms']]) ?>
          <?php endif; ?>
          <?php if (!empty($st['type_skipped'])): ?>
            <span class="text-warning-emphasis fw-bold"><?= t('classrooms_import_type_skipped_line', ['count' => (int)$st['type_skipped']]) ?></span>
          <?php endif; ?>
        </p>
      <?php endif; ?>
      <?php if (!empty($preview['asfan']['duplicate_serials'])): ?>
        <div class="alert alert-warning small mb-3" role="alert">
          <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle"></i> <?= t('classrooms_import_duplicate_serial_title') ?></div>
          <ul class="mb-0">
            <?php foreach ((array)$preview['asfan']['duplicate_serials'] as $dup): ?>
              <li><?= t('classrooms_import_duplicate_serial_line', [
                  'serial' => '<bdi class="serial-bidi" dir="ltr">' . htmlspecialchars((string)($dup['serial'] ?? ''), ENT_QUOTES, 'UTF-8') . '</bdi>',
                  'rooms' => htmlspecialchars(implode('، ', (array)($dup['rooms'] ?? [])), ENT_QUOTES, 'UTF-8'),
              ]) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>
      <?php if (!empty($preview['tour'])): $tour = $preview['tour']; ?>
        <p class="small mb-3">
          <i class="bi bi-clipboard-check text-success"></i>
          <?= t('classrooms_import_tour_desc', [
              'campus' => htmlspecialchars((string)($tour['campus'] ?? ''), ENT_QUOTES, 'UTF-8'),
              'buildings' => htmlspecialchars(implode('، ', (array)($tour['buildings'] ?? [])), ENT_QUOTES, 'UTF-8'),
              'supervisor' => htmlspecialchars((string)($tour['supervisor'] ?? ''), ENT_QUOTES, 'UTF-8'),
              'date' => htmlspecialchars((string)($tour['date'] ?? ''), ENT_QUOTES, 'UTF-8'),
          ]) ?>
        </p>
      <?php endif; ?>
      <div class="table-responsive mb-3">
        <table class="table table-sm align-middle mb-0">
          <thead><tr>
            <th><?= t('classrooms_campus') ?></th><th><?= t('classrooms_kpi_rooms') ?></th>
            <th><?= t('classrooms_items') ?></th><th><?= t('classrooms_skipped') ?></th>
          </tr></thead>
          <tbody>
            <?php foreach (($preview['sheets'] ?? []) as $s): ?>
              <tr>
                <td><?= htmlspecialchars((string)$s['campus'], ENT_QUOTES, 'UTF-8') ?>
                  <?php if (!empty($s['no_header'])): ?>
                    <span class="badge bg-danger-subtle text-danger border"><?= t('classrooms_no_header') ?></span>
                  <?php endif; ?>
                </td>
                <td><?= (int)$s['rooms'] ?></td><td><?= (int)$s['items'] ?></td><td><?= (int)$s['skipped'] ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php
        $previewRows = array_values((array)($preview['parsed'] ?? []));
        $duplicateRows = array_filter($previewRows,
            fn($row) => !empty($row['duplicate_labs']));
        $importActionOptions = [
            'skip' => 'classrooms_import_action_skip',
            'lab' => 'classrooms_import_action_lab',
            'classroom' => 'classrooms_import_action_classroom',
            'warehouse' => 'classrooms_import_action_warehouse',
            'office' => 'classrooms_import_action_office',
        ];
        $importGroups = array_values((array)($preview['groups'] ?? []));
        $otherTypeRows = array_filter($previewRows,
            fn($row) => !empty($row['existing_other_type'])
                || !empty($row['existing_other_type_hidden']));
        $unknownCensusCampus = false;
        foreach ($previewRows as $row) {
            if ((!empty($row['census']) || !empty($row['campus_unknown']))
                && trim((string)($row['effective_campus'] ?? $row['campus'] ?? '')) === '') {
                $unknownCensusCampus = true;
                break;
            }
        }
        $hasSavedMapping = false;
        foreach ($importGroups as $group) {
            if (trim((string)($group['mapping_pattern'] ?? '')) !== '') {
                $hasSavedMapping = true;
                break;
            }
        }
      ?>
      <form method="POST" action="<?= url($base . '/import_commit') ?>" id="classroomsImportCommitForm">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="import_preview_token" value="<?= htmlspecialchars((string)($preview['preview_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <?php if ($unknownCensusCampus): ?>
          <div class="alert alert-danger small mb-3" role="alert">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle"></i> <?= t('classrooms_import_campus_unknown_title') ?></div>
            <p class="mb-0"><?= t('classrooms_import_campus_unknown_desc') ?></p>
          </div>
        <?php endif; ?>
        <?php if ($importGroups !== []): ?>
          <fieldset class="border rounded p-3 mb-3">
            <legend class="fw-bold small float-none w-auto px-1 mb-1"><?= t('classrooms_import_mapping_title') ?></legend>
            <p class="small text-muted mb-3"><?= t('classrooms_import_mapping_hint') ?></p>
            <?php foreach ($importGroups as $group): ?>
              <?php
                $gid = (int)($group['id'] ?? 0);
                $groupCampus = trim((string)($group['mapped_campus'] ?? '')) !== ''
                    ? trim((string)$group['mapped_campus'])
                    : trim((string)($group['campus'] ?? ''));
                if ($groupCampus === '' && !empty($group['census'])
                    && trim((string)($preview['asfan']['campus'] ?? '')) !== '') {
                    $groupCampus = trim((string)$preview['asfan']['campus']);
                }
                $groupBuilding = trim((string)($group['mapped_building'] ?? '')) !== ''
                    ? trim((string)$group['mapped_building'])
                    : trim((string)($group['building'] ?? ''));
                $groupAction = (string)($group['mapped_action'] ?? '');
              ?>
              <div class="border-top pt-2 mt-2">
                <div class="fw-bold small mb-2">
                  <?= t('classrooms_import_mapping_group', [
                      'campus' => htmlspecialchars($groupCampus !== '' ? $groupCampus : t('classrooms_no_campus'), ENT_QUOTES, 'UTF-8'),
                      'building' => htmlspecialchars($groupBuilding !== '' ? $groupBuilding : '-', ENT_QUOTES, 'UTF-8'),
                      'count' => (int)($group['rows'] ?? 0),
                  ]) ?>
                </div>
                <?php if (!empty($group['mapping_blocked_scope'])): ?>
                  <p class="small text-danger fw-bold mb-2"><?= t('classrooms_import_mapping_blocked_scope') ?></p>
                <?php elseif (trim((string)($group['mapping_pattern'] ?? '')) !== ''): ?>
                  <p class="small text-success mb-2"><?= t('classrooms_import_mapping_remembered', [
                      'pattern' => htmlspecialchars((string)$group['mapping_pattern'], ENT_QUOTES, 'UTF-8'),
                  ]) ?></p>
                <?php endif; ?>
                <div class="row g-2 align-items-end">
                  <div class="col-md-4">
                    <label class="form-label fw-bold small mb-1" for="importGroupCampus<?= $gid ?>"><?= t('classrooms_import_mapping_campus') ?></label>
                    <select name="import_group_campus[<?= $gid ?>]" id="importGroupCampus<?= $gid ?>" class="form-select form-select-sm"
                            data-census-group="<?= !empty($group['census']) ? '1' : '0' ?>">
                      <option value=""<?= $groupCampus === '' ? ' selected' : '' ?>><?= t('classrooms_no_campus') ?></option>
                      <?php if ($groupCampus !== '' && !in_array($groupCampus, $campuses, true)): ?>
                        <option value="<?= htmlspecialchars($groupCampus, ENT_QUOTES, 'UTF-8') ?>" selected><?= htmlspecialchars($groupCampus, ENT_QUOTES, 'UTF-8') ?></option>
                      <?php endif; ?>
                      <?php foreach ($campuses as $c): ?>
                        <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>"<?= $groupCampus === $c ? ' selected' : '' ?>><?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1" for="importGroupCampusCustom<?= $gid ?>"><?= t('classrooms_import_mapping_campus_custom') ?></label>
                    <input type="text" name="import_group_campus_custom[<?= $gid ?>]" id="importGroupCampusCustom<?= $gid ?>" class="form-control form-control-sm" maxlength="190">
                  </div>
                  <div class="col-md-2">
                    <label class="form-label fw-bold small mb-1" for="importGroupBuilding<?= $gid ?>"><?= t('classrooms_import_mapping_building') ?></label>
                    <input type="text" name="import_group_building[<?= $gid ?>]" id="importGroupBuilding<?= $gid ?>" class="form-control form-control-sm" maxlength="190"
                           value="<?= htmlspecialchars($groupBuilding, ENT_QUOTES, 'UTF-8') ?>">
                  </div>
                  <div class="col-md-3">
                    <label class="form-label fw-bold small mb-1" for="importGroupAction<?= $gid ?>"><?= t('classrooms_import_mapping_action') ?></label>
                    <select name="import_group_action[<?= $gid ?>]" id="importGroupAction<?= $gid ?>" class="form-select form-select-sm">
                      <option value=""<?= $groupAction === '' ? ' selected' : '' ?>><?= t('classrooms_import_mapping_action_keep') ?></option>
                      <?php foreach ($importActionOptions as $actionValue => $actionKey): ?>
                        <option value="<?= $actionValue ?>"<?= $groupAction === $actionValue ? ' selected' : '' ?>><?= t($actionKey) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if ($canEdit): ?>
            <div class="form-check mt-3">
              <input class="form-check-input" type="checkbox" name="import_mapping_remember" value="1"
                     id="importMappingRemember"<?= $hasSavedMapping ? ' checked' : '' ?>>
              <label class="form-check-label small" for="importMappingRemember"><?= t('classrooms_import_mapping_remember') ?></label>
            </div>
            <?php if ($hasSavedMapping): ?>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="import_mapping_clear" value="1" id="importMappingClear">
              <label class="form-check-label small" for="importMappingClear"><?= t('classrooms_import_mapping_clear') ?></label>
            </div>
            <?php endif; ?>
            <?php else: ?>
            <p class="small text-muted mt-3 mb-0"><?= t('classrooms_import_mapping_edit_required') ?></p>
            <?php endif; ?>
          </fieldset>
        <?php endif; ?>
        <?php if ($otherTypeRows !== []): ?>
          <div class="alert alert-warning small mb-3" role="alert">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle"></i> <?= t('classrooms_import_other_type_title') ?></div>
            <ul class="mb-0">
              <?php foreach ($otherTypeRows as $row): ?>
                <?php if (!empty($row['existing_other_type_hidden'])): ?>
                <li><?= t('classrooms_import_other_type_hidden_line', [
                    'room' => htmlspecialchars(trim(
                        (string)($row['effective_campus'] ?? $row['campus'] ?? '') . ' — '
                        . (string)($row['effective_building'] ?? $row['building'] ?? '') . ' — '
                        . (string)($row['name'] ?? ''), ' —'), ENT_QUOTES, 'UTF-8'),
                ]) ?></li>
                <?php continue; endif; ?>
                <?php $existingOther = (array)$row['existing_other_type']; ?>
                <li><?= t('classrooms_import_other_type_line', [
                    'room' => htmlspecialchars(trim(
                        (string)($row['effective_campus'] ?? $row['campus'] ?? '') . ' — '
                        . (string)($row['effective_building'] ?? $row['building'] ?? '') . ' — '
                        . (string)($row['name'] ?? ''), ' —'), ENT_QUOTES, 'UTF-8'),
                    'file_type' => htmlspecialchars(Classroom::placeTypeLabel(
                        (string)($row['parsed_place_type'] ?? $row['place_type'] ?? 'classroom')), ENT_QUOTES, 'UTF-8'),
                    'existing_type' => htmlspecialchars(Classroom::placeTypeLabel(
                        (string)($existingOther['place_type'] ?? 'classroom')), ENT_QUOTES, 'UTF-8'),
                    'action' => t(($row['default_action'] ?? '') === 'skip'
                        ? 'classrooms_import_other_type_skip'
                        : 'classrooms_import_other_type_reclassify'),
                ]) ?></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
        <?php if ($duplicateRows !== []): ?>
          <div class="alert alert-warning small mb-3" role="alert">
            <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle"></i> <?= t('classrooms_import_duplicate_lab_title') ?></div>
            <p class="mb-2"><?= t('classrooms_import_duplicate_lab_desc') ?></p>
            <ul class="mb-2">
              <?php foreach ($duplicateRows as $row): ?>
                <?php if (!empty($row['duplicate_lab_hidden'])): ?>
                <li><?= t('classrooms_import_duplicate_lab_hidden_line', [
                    'room' => htmlspecialchars(trim(
                        (string)($row['campus'] ?? '') . ' — '
                        . (string)($row['building'] ?? '') . ' — '
                        . (string)($row['name'] ?? ''), ' —'), ENT_QUOTES, 'UTF-8'),
                ]) ?></li>
                <?php continue; endif; ?>
                <?php $labLabels = array_map(static fn($lab) => trim(
                    (string)($lab['campus'] ?? '') . ' — '
                    . (string)($lab['building'] ?? '') . ' — '
                    . (string)($lab['name'] ?? ''), ' —'),
                    (array)$row['duplicate_labs']); ?>
                <li><?= t('classrooms_import_duplicate_lab_line', [
                    'room' => htmlspecialchars(trim(
                        (string)($row['campus'] ?? '') . ' — '
                        . (string)($row['building'] ?? '') . ' — '
                        . (string)($row['name'] ?? ''), ' —'), ENT_QUOTES, 'UTF-8'),
                    'lab' => htmlspecialchars(implode('، ', $labLabels), ENT_QUOTES, 'UTF-8'),
                ]) ?></li>
              <?php endforeach; ?>
            </ul>
            <p class="mb-0 fw-bold"><?= t('classrooms_import_duplicate_default_line', [
                'count' => (int)($st['duplicate_skipped_rooms'] ?? count($duplicateRows)),
                'items' => (int)($st['duplicate_skipped_items'] ?? 0),
            ]) ?></p>
          </div>
        <?php endif; ?>
        <?php if ($previewRows !== []): ?>
          <details class="mb-3"<?= $duplicateRows !== [] ? ' open' : '' ?>>
            <summary class="fw-bold small"><?= t('classrooms_import_rows_title', ['count' => count($previewRows)]) ?></summary>
            <p class="small text-muted mt-2 mb-2"><?= t('classrooms_import_rows_hint') ?></p>
            <?php if ($duplicateRows !== []): ?>
              <div class="d-flex flex-wrap gap-2 align-items-end mb-2">
                <div>
                  <label class="form-label fw-bold small mb-1" for="importDuplicateGroupAction"><?= t('classrooms_import_duplicate_group_label') ?></label>
                  <select id="importDuplicateGroupAction" class="form-select form-select-sm">
                    <?php foreach ($importActionOptions as $actionValue => $actionKey): ?>
                      <option value="<?= $actionValue ?>"<?= $actionValue === 'skip' ? ' selected' : '' ?>><?= t($actionKey) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <button type="button" class="btn btn-sm btn-outline-warning" id="importDuplicateGroupApply">
                  <?= t('classrooms_import_duplicate_group_apply') ?>
                </button>
              </div>
            <?php endif; ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle mb-0">
                <thead><tr>
                  <th><?= t('places_col_place') ?></th>
                  <th><?= t('places_col_type') ?></th>
                  <th><?= t('classrooms_import_row_matched_lab') ?></th>
                  <th><?= t('classrooms_items') ?></th>
                  <th><?= t('classrooms_import_row_action') ?></th>
                </tr></thead>
                <tbody>
                  <?php foreach ($previewRows as $rowPos => $row): ?>
                    <?php
                      $rowIndex = isset($row['import_index']) ? (int)$row['import_index'] : $rowPos;
                      $rowParsedType = Classroom::normalizePlaceType(
                          (string)($row['parsed_place_type'] ?? $row['place_type'] ?? 'classroom'));
                      $rowDefault = (string)($row['default_action'] ?? $rowParsedType);
                      if (!isset($importActionOptions[$rowDefault])) $rowDefault = $rowParsedType;
                      $rowLabel = trim((string)($row['effective_campus'] ?? $row['campus'] ?? '') . ' — '
                          . (string)($row['effective_building'] ?? $row['building'] ?? '') . ' — '
                          . (string)($row['name'] ?? ''), ' —');
                      $matchedLabs = array_map(static fn($lab) => trim(
                          (string)($lab['building'] ?? '') . ' — '
                          . (string)($lab['name'] ?? ''), ' —'),
                          (array)($row['duplicate_labs'] ?? []));
                    ?>
                    <tr<?= $matchedLabs !== [] ? ' class="table-warning"' : '' ?>>
                      <td><?= htmlspecialchars($rowLabel, ENT_QUOTES, 'UTF-8') ?></td>
                      <td><?= htmlspecialchars(Classroom::placeTypeLabel($rowParsedType), ENT_QUOTES, 'UTF-8') ?></td>
                      <td><?= $matchedLabs !== []
                          ? htmlspecialchars(implode('، ', $matchedLabs), ENT_QUOTES, 'UTF-8')
                          : '<span class="text-muted">-</span>' ?></td>
                      <td><?= count((array)($row['items'] ?? [])) ?></td>
                      <td>
                        <select name="import_action[<?= $rowIndex ?>]"
                                class="form-select form-select-sm import-action-select"
                                data-default="<?= htmlspecialchars($rowDefault, ENT_QUOTES, 'UTF-8') ?>"
                                data-duplicate="<?= $matchedLabs !== [] ? '1' : '0' ?>"
                                aria-label="<?= htmlspecialchars(t('classrooms_import_row_action') . ': ' . $rowLabel, ENT_QUOTES, 'UTF-8') ?>">
                          <?php foreach ($importActionOptions as $actionValue => $actionKey): ?>
                            <option value="<?= $actionValue ?>"<?= $rowDefault === $actionValue ? ' selected' : '' ?>><?= t($actionKey) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </details>
          <?php if ($duplicateRows !== []): ?>
          <script>
          document.getElementById('importDuplicateGroupApply')?.addEventListener('click', function () {
            var group = document.getElementById('importDuplicateGroupAction');
            if (!group) return;
            document.querySelectorAll('.import-action-select[data-duplicate="1"]').forEach(function (select) {
              select.value = group.value;
            });
          });
          </script>
          <?php endif; ?>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2 align-items-end">
          <?php if (!empty($preview['asfan'])): ?>
            <?php
              // المقر المكتشف/المقترح ينختار من نفسه، ولو غاب من
              // قائمة مقرات الصفحة ينضاف خياراً مختاراً — ما يرجع
              // «بدون مقر» وهو معروف (فيصلية = المقر الرئيسي طالبات)
              $censusCampus = trim((string)($preview['asfan']['campus'] ?? ''));
              if ($censusCampus === '') {
                  foreach ($previewRows as $row) {
                      if (!empty($row['census']) && trim((string)($row['campus'] ?? '')) !== '') {
                          $censusCampus = trim((string)$row['campus']);
                          break;
                      }
                  }
              }
            ?>
            <div>
              <label class="form-label fw-bold small mb-1" for="censusCampusSelect"><?= t('classrooms_import_campus_label') ?></label>
              <select name="census_campus" id="censusCampusSelect" class="form-select">
                <option value="" <?= $censusCampus === '' ? 'selected' : '' ?>><?= t('classrooms_no_campus') ?></option>
                <?php if ($censusCampus !== '' && !in_array($censusCampus, $campuses, true)): ?>
                  <option value="<?= htmlspecialchars($censusCampus, ENT_QUOTES, 'UTF-8') ?>" selected><?= htmlspecialchars($censusCampus, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endif; ?>
                <?php foreach ($campuses as $c): ?>
                  <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= $censusCampus === $c ? 'selected' : '' ?>><?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
              </select>
              <div class="form-text"><?= t('classrooms_import_campus_hint') ?></div>
              <?php if ($censusCampus !== '' && !in_array($censusCampus, $campuses, true)): ?>
                <div class="form-text fw-bold"><?= t('classrooms_import_campus_new_hint') ?></div>
              <?php endif; ?>
            </div>
            <div>
              <label class="form-label fw-bold small mb-1" for="censusCampusCustom"><?= t('classrooms_import_campus_custom') ?></label>
              <input type="text" name="census_campus_custom" id="censusCampusCustom" class="form-control" maxlength="190">
            </div>
          <?php endif; ?>
          <button type="submit" class="btn btn-success"><i class="bi bi-check-lg"></i> <?= t('classrooms_import_commit') ?></button>
        </div>
        <script>
        // منتقي مقر الحصر العام يزامن مجموعات الحصر، فتغييره
        // ما يضيع قدام مقر مجموعة معبّى مسبقاً
        document.getElementById('censusCampusSelect')?.addEventListener('change', function () {
          var value = this.value;
          document.querySelectorAll('select[data-census-group="1"]').forEach(function (select) {
            var exists = Array.from(select.options).some(function (option) {
              return option.value === value;
            });
            if (!exists && value !== '') {
              var option = document.createElement('option');
              option.value = value;
              option.textContent = value;
              select.appendChild(option);
            }
            select.value = value;
          });
        });
        // قرارات الصفوف اللي ما تغيرت عن افتراضي المعاينة ما
        // تنرسل: نموذج مئات الصفوف كان يصطدم بـmax_input_vars
        // وتنقص آخر الحقول بصمت. الحقل الأخير import_form_end
        // شاهد وصول النموذج كاملاً، وغيابه يوقف الحفظ بالخادم.
        document.getElementById('classroomsImportCommitForm')?.addEventListener('submit', function () {
          this.querySelectorAll('.import-action-select').forEach(function (select) {
            if (select.value === select.getAttribute('data-default')) {
              select.removeAttribute('name');
            }
          });
        });
        </script>
        <input type="hidden" name="import_form_end" value="1">
      </form>
      <form method="POST" action="<?= url($base . '/import_clear') ?>" class="mt-2">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="import_preview_token" value="<?= htmlspecialchars((string)($preview['preview_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-light border"><?= t('classrooms_cancel') ?></button>
      </form>
    </div>
  <?php endif; ?>

  <div class="row g-3 mb-4">
    <?php foreach ([
        [$isPlaces ? 'places_kpi_rooms' : 'classrooms_kpi_rooms', $totals['rooms'], $isPlaces ? 'bi-box-seam' : 'bi-door-open', 'text-primary'],
        [$isPlaces ? 'places_kpi_ready' : 'classrooms_kpi_ready', $totals['readiness'] . '%', 'bi-check2-circle', 'text-success'],
        ['classrooms_kpi_attention', (int)$totals['maintenance'] + (int)$totals['damaged'], 'bi-tools', 'text-warning'],
        ['classrooms_kpi_missing', $totals['missing'], 'bi-exclamation-triangle', 'text-danger'],
    ] as [$key, $val, $icon, $cls]): ?>
      <div class="col-6 col-lg-3">
        <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between h-100"<?= in_array($key, ['classrooms_kpi_ready','places_kpi_ready'], true) ? ' data-tour="rooms-readiness"' : '' ?>>
          <div>
            <div class="small fw-bold <?= $cls ?> mb-1"><?= t($key) ?></div>
            <div class="h2 fw-bold mb-0" dir="ltr"><?= htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8') ?></div>
            <?php if (in_array($key, ['classrooms_kpi_ready','places_kpi_ready'], true)): ?>
              <div class="small text-muted"><?= t($isPlaces ? 'places_kpi_ready_rooms' : 'classrooms_kpi_ready_rooms', [
                  'ready' => (int)$totals['ready_rooms'], 'rooms' => (int)$totals['rooms'],
              ]) ?></div>
            <?php endif; ?>
          </div>
          <div class="icon-circle bg-primary-soft"><i class="bi <?= $icon ?>"></i></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="cardx p-3 mb-4 no-print">
    <form method="GET" action="<?= url($base . '/index') ?>" class="row g-2 align-items-center">

      <div class="col-md-4">
        <input type="text" name="q" class="form-control" value="<?= htmlspecialchars($q, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="<?= t($isPlaces ? 'places_search_placeholder' : 'classrooms_search_placeholder') ?>">
      </div>
      <div class="col-md-3">
        <select name="campus" class="form-select">
          <option value=""><?= t('classrooms_all_campuses') ?></option>
          <?php foreach ($campuses as $c): ?>
            <option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>" <?= $campus === $c ? 'selected' : '' ?>>
              <?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php if ($isPlaces): ?>
      <div class="col-md-2">
        <select name="place_type" class="form-select" aria-label="<?= t('places_col_type') ?>">
          <option value=""><?= t('places_type_all') ?></option>
          <option value="warehouse" <?= $placeTypeFilter === 'warehouse' ? 'selected' : '' ?>><?= t('places_type_warehouse') ?></option>
          <option value="office" <?= $placeTypeFilter === 'office' ? 'selected' : '' ?>><?= t('places_type_office') ?></option>
        </select>
      </div>
      <?php endif; ?>
      <div class="<?= $isPlaces ? 'col-md-2' : 'col-md-3' ?>">
        <select name="readiness" class="form-select" data-tour="rooms-filter">
          <option value=""><?= t('classrooms_readiness_all') ?></option>
          <option value="ready" <?= $readiness === 'ready' ? 'selected' : '' ?>><?= t('classrooms_readiness_ready') ?></option>
          <option value="attention" <?= $readiness === 'attention' ? 'selected' : '' ?>><?= t('classrooms_readiness_attention') ?></option>
          <option value="empty" <?= $readiness === 'empty' ? 'selected' : '' ?>><?= t('classrooms_readiness_empty_filter') ?></option>
        </select>
      </div>
      <div class="col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-primary flex-grow-1"><?= t('classrooms_apply') ?></button>
        <a href="<?= url($base . '/index') ?>" class="btn btn-light border"><?= t('classrooms_clear') ?></a>
      </div>
    </form>
  </div>

  <?php if (empty($byCampus)): ?>
    <div class="cardx p-5 text-center text-muted">
      <i class="bi <?= $isPlaces ? 'bi-box-seam' : 'bi-door-open' ?> fs-1 d-block mb-2 opacity-50"></i>
      <?= t($isPlaces ? 'places_empty' : 'classrooms_empty') ?>
    </div>
  <?php else: ?>
    <div class="tree-toolbar no-print">
      <span class="small text-muted"><i class="bi bi-diagram-3"></i> <?= t($isPlaces ? 'places_group_hint' : 'classrooms_group_hint') ?></span>
      <span class="d-flex gap-2">
        <button class="btn btn-sm btn-light border" type="button" data-classroom-groups="open">
          <i class="bi bi-arrows-expand"></i> <?= t('locations_expand_all') ?>
        </button>
        <button class="btn btn-sm btn-light border" type="button" data-classroom-groups="close">
          <i class="bi bi-arrows-collapse"></i> <?= t('locations_collapse_all') ?>
        </button>
      </span>
    </div>
    <?php $campusIndex = 0; ?>
    <?php foreach ($byCampus as $campusName => $block): $campusIndex++; $campusId = 'classroomCampus' . $campusIndex; ?>
      <section class="cardx mb-4 classroom-campus-group tree-campus">
        <div class="tree-campus-head">
          <button type="button" class="btn btn-link text-decoration-none text-reset p-0 classroom-group-toggle tree-toggle-btn"
                  data-bs-toggle="collapse" data-bs-target="#<?= $campusId ?>"
                  aria-expanded="<?= $groupFilterActive ? 'true' : 'false' ?>" aria-controls="<?= $campusId ?>"
                  title="<?= t('classrooms_toggle_campus') ?>">
            <i class="bi bi-chevron-down classroom-group-chevron tree-chevron" aria-hidden="true"></i>
            <span class="tree-icon-box"><i class="bi bi-bank text-primary"></i></span>
            <span class="tree-name"><?= htmlspecialchars((string)$campusName, ENT_QUOTES, 'UTF-8') ?></span>
          </button>
          <span class="tree-badges">
            <span class="badgex ok"><i class="bi <?= $isPlaces ? 'bi-box-seam' : 'bi-door-open' ?>"></i> <?= t($isPlaces ? 'locations_places_count' : 'locations_classrooms_count', ['count' => count($block['rooms'])]) ?></span>
            <span class="badgex muted"><i class="bi bi-box-seam"></i> <?= t('tree_items_count', ['count' => (int)($block['items'] ?? 0)]) ?></span>
            <?= $readinessBadge((int)($block['readiness'] ?? 0), (int)($block['readiness_items'] ?? $block['items'] ?? 0)) ?>
          </span>
        </div>
        <div id="<?= $campusId ?>" class="collapse<?= $groupFilterActive ? ' show' : '' ?> classroom-group-body tree-body">
          <?php $buildingIndex = 0; ?>
          <?php foreach (($block['buildings'] ?? []) as $buildingName => $buildingBlock): $buildingIndex++; $buildingId = $campusId . 'Building' . $buildingIndex; $buildingOpen = $groupFilterActive; ?>
            <div class="classroom-building-group tree-building">
              <div class="classroom-building-head tree-building-head">
                <button type="button" class="btn btn-link text-decoration-none text-reset p-0 classroom-group-toggle tree-toggle-btn"
                        data-bs-toggle="collapse" data-bs-target="#<?= $buildingId ?>"
                        aria-expanded="<?= $buildingOpen ? 'true' : 'false' ?>" aria-controls="<?= $buildingId ?>"
                        title="<?= t($isPlaces ? 'places_toggle_building' : 'classrooms_toggle_building') ?>">
                  <i class="bi bi-chevron-down classroom-group-chevron tree-chevron" aria-hidden="true"></i>
                  <span class="tree-icon-box tree-icon-box-sm"><i class="bi bi-buildings text-primary"></i></span>
                  <span class="tree-name"><?= htmlspecialchars((string)$buildingName, ENT_QUOTES, 'UTF-8') ?></span>
                </button>
                <span class="tree-badges">
                  <span class="badgex ok"><i class="bi <?= $isPlaces ? 'bi-box-seam' : 'bi-door-open' ?>"></i> <?= t($isPlaces ? 'locations_places_count' : 'locations_classrooms_count', ['count' => count($buildingBlock['rooms'])]) ?></span>
                  <span class="badgex muted"><i class="bi bi-box-seam"></i> <?= t('tree_items_count', ['count' => (int)($buildingBlock['items'] ?? 0)]) ?></span>
                  <?= $readinessBadge((int)($buildingBlock['readiness'] ?? 0), (int)($buildingBlock['readiness_items'] ?? $buildingBlock['items'] ?? 0)) ?>
                </span>
              </div>
              <div id="<?= $buildingId ?>" class="collapse<?= $buildingOpen ? ' show' : '' ?> classroom-group-body tree-building-body">
        <div class="table-responsive classroom-table-wrap tree-child-wrap">
          <table class="table table-hover align-middle mb-0">
            <thead><tr>
              <th><?= t($isPlaces ? 'places_col_place' : 'classrooms_col_room') ?></th>
              <th><?= t('classrooms_building') ?></th>
              <th class="text-center"><?= t($isPlaces ? 'places_capacity' : 'classrooms_capacity') ?></th>
              <th class="text-center"><?= t('classrooms_items') ?></th>
              <th class="text-center"><?= t('classrooms_readiness') ?></th>
              <th><?= t('classrooms_issues') ?></th>
              <th class="text-center no-print"><?= t('classrooms_actions') ?></th>
            </tr></thead>
            <tbody>
              <?php foreach ($buildingBlock['rooms'] as $room): ?>
                <tr>
                  <td>
                    <a class="fw-bold text-decoration-none tree-child-name" href="<?= url($base . '/show', ['id' => (int)$room->id]) ?>">
                      <i class="bi <?= $isPlaces ? Classroom::placeTypeIcon((string)($room->place_type ?? 'classroom')) : 'bi-door-open' ?> text-primary"></i> <?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?><?= $placeTypeBadge($room) ?>
                    </a>
                    <?php if (!empty($room->notes)): ?>
                      <div class="small text-muted"><?= htmlspecialchars((string)$room->notes, ENT_QUOTES, 'UTF-8') ?></div>
                    <?php endif; ?>
                  </td>
                  <td><?= htmlspecialchars((string)(($room->building ?? '') !== '' && class_exists('Location') ? Location::normalizeBuildingName((string)$room->building) : ($room->building ?: '-')), ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="text-center"><?= (int)$room->capacity > 0 ? (int)$room->capacity : '-' ?></td>
                  <td class="text-center"><span class="badgex info"><?= Classroom::roomReadinessTotal($room) ?></span></td>
                  <td class="text-center" style="min-width:130px">
                    <?= $readinessBadge((int)$room->readiness, Classroom::roomReadinessTotal($room)) ?>
                    <?php if (Classroom::roomReadinessTotal($room) > 0): ?>
                      <div class="progress mt-1" style="height:6px">
                        <div class="progress-bar <?= (int)$room->readiness >= 90 ? 'bg-success' : ((int)$room->readiness >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                             role="progressbar" style="width:<?= (int)$room->readiness ?>%"
                             aria-valuenow="<?= (int)$room->readiness ?>" aria-valuemin="0" aria-valuemax="100"></div>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td class="small"><?= $roomIssuesHtml($room) ?></td>
                  <td class="text-center text-nowrap no-print"><?= $roomActionsHtml($room, 'room-detail-t-' . (int)$room->id) ?></td>
                </tr>
                <tr class="expand-detail no-print" id="room-detail-t-<?= (int)$room->id ?>" hidden>
                  <td colspan="7" class="expand-detail-cell"><?= $roomDetailHtml($room) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="classroom-cards tree-child-cards">
          <?php foreach ($buildingBlock['rooms'] as $room): $readyTotal = Classroom::roomReadinessTotal($room); ?>
            <article class="classroom-card">
              <div class="d-flex justify-content-between align-items-start gap-2">
                <a class="fw-bold text-decoration-none classroom-card-name tree-child-name" href="<?= url($base . '/show', ['id' => (int)$room->id]) ?>">
                  <i class="bi <?= $isPlaces ? Classroom::placeTypeIcon((string)($room->place_type ?? 'classroom')) : 'bi-door-open' ?> text-primary"></i> <?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?><?= $placeTypeBadge($room) ?>
                </a>
                <?= $readinessBadge((int)$room->readiness, $readyTotal) ?>
              </div>
              <?php if ($readyTotal > 0): ?>
                <div class="progress classroom-card-progress" role="progressbar"
                     aria-valuenow="<?= (int)$room->readiness ?>" aria-valuemin="0" aria-valuemax="100"
                     aria-label="<?= t('classrooms_readiness') ?>">
                  <div class="progress-bar <?= (int)$room->readiness >= 90 ? 'bg-success' : ((int)$room->readiness >= 60 ? 'bg-warning' : 'bg-danger') ?>"
                       style="width:<?= (int)$room->readiness ?>%"></div>
                </div>
              <?php endif; ?>
              <dl class="classroom-card-meta">
                <div><dt><?= t('classrooms_building') ?></dt>
                     <dd><?= htmlspecialchars((string)(($room->building ?? '') !== '' && class_exists('Location') ? Location::normalizeBuildingName((string)$room->building) : ($room->building ?: '-')), ENT_QUOTES, 'UTF-8') ?></dd></div>
                <div><dt><?= t($isPlaces ? 'places_capacity' : 'classrooms_capacity') ?></dt>
                     <dd><?= (int)$room->capacity > 0 ? (int)$room->capacity : '-' ?></dd></div>
                <div><dt><?= t('classrooms_items') ?></dt><dd><?= $readyTotal ?></dd></div>
                <div><dt><?= t('classrooms_issues') ?></dt><dd><?= $roomIssuesHtml($room) ?></dd></div>
              </dl>
              <?php if (!empty($room->notes)): ?>
                <div class="small text-muted classroom-card-notes"><?= htmlspecialchars((string)$room->notes, ENT_QUOTES, 'UTF-8') ?></div>
              <?php endif; ?>
              <div class="classroom-card-actions"><?= $roomActionsHtml($room, 'room-detail-c-' . (int)$room->id) ?></div>
              <div class="expand-detail no-print mt-2" id="room-detail-c-<?= (int)$room->id ?>" hidden>
                <?= $roomDetailHtml($room) ?>
              </div>
            </article>
          <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
    <script>
    // لو Bootstrap ما حمّل، السهم نفسه يفتح/يسكّر بدون مكتبة.
    document.querySelectorAll('.classroom-group-toggle[data-bs-target]').forEach(function (toggle) {
      toggle.addEventListener('click', function () {
        if (window.bootstrap && bootstrap.Collapse) return;
        var el = document.querySelector(toggle.getAttribute('data-bs-target'));
        if (!el) return;
        var open = !el.classList.contains('show');
        el.classList.toggle('show', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    });
    document.querySelectorAll('[data-classroom-groups]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var open = btn.getAttribute('data-classroom-groups') === 'open';
        document.querySelectorAll('.classroom-group-body').forEach(function (el) {
          if (!window.bootstrap || !bootstrap.Collapse) {
            el.classList.toggle('show', open);
            return;
          }
          var collapse = bootstrap.Collapse.getOrCreateInstance(el, { toggle: false });
          if (open) collapse.show(); else collapse.hide();
        });
        document.querySelectorAll('.classroom-group-toggle').forEach(function (toggle) {
          toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
      });
    });
    </script>
  <?php endif; ?>
</div>

<?php if ($canCreate || $canEdit): ?>
<div class="modal fade" id="classroomFormModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= url($base . '/save') ?>" class="modal-content">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <input type="hidden" name="id" id="classroomFormId" value="0">
      <div class="modal-header">
        <h5 class="modal-title" id="classroomFormTitle"><?= t($isPlaces ? 'places_add' : 'classrooms_add') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('classrooms_close') ?>"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label fw-bold"><?= t($isPlaces ? 'places_col_place' : 'classrooms_col_room') ?> *</label>
          <input type="text" name="name" id="classroomFormName" class="form-control" required maxlength="190"
                 placeholder="<?= t($isPlaces ? 'places_name_placeholder' : 'classrooms_name_placeholder') ?>">
        </div>
        <?php if ($isPlaces): ?>
        <div class="mb-3">
          <label class="form-label fw-bold"><?= t('places_col_type') ?> *</label>
          <select name="place_type" id="classroomFormPlaceType" class="form-select" required>
            <option value="warehouse"><?= t('places_type_warehouse') ?></option>
            <option value="office"><?= t('places_type_office') ?></option>
          </select>
        </div>
        <?php endif; ?>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_campus') ?></label>
            <input type="text" name="campus" id="classroomFormCampus" class="form-control" maxlength="190" list="classroomsCampusList">
            <datalist id="classroomsCampusList">
              <?php foreach ($campuses as $c): ?><option value="<?= htmlspecialchars($c, ENT_QUOTES, 'UTF-8') ?>"><?php endforeach; ?>
            </datalist>
          </div>
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t('classrooms_building') ?></label>
            <input type="text" name="building" id="classroomFormBuilding" class="form-control" maxlength="190">
          </div>
          <div class="col-md-6">
            <label class="form-label fw-bold"><?= t($isPlaces ? 'places_capacity' : 'classrooms_capacity') ?></label>
            <input type="number" name="capacity" id="classroomFormCapacity" class="form-control" min="0" step="1" value="0">
          </div>
        </div>
        <div class="mb-3 mt-3">
          <label class="form-label fw-bold"><?= t('classrooms_notes') ?></label>
          <textarea name="notes" id="classroomFormNotes" class="form-control" rows="2"></textarea>
        </div>
        <div class="form-check mb-2" id="classroomTemplateWrap">
          <input class="form-check-input" type="checkbox" name="apply_template" value="1"
                 id="classroomApplyTemplate" checked>
          <label class="form-check-label" for="classroomApplyTemplate">
            <?= t('classrooms_apply_template') ?>
          </label>
          <div class="small text-muted"><?= t($isPlaces ? 'places_apply_template_hint' : 'classrooms_apply_template_hint') ?></div>
        </div>
        <div class="alert alert-light border small mb-0">
          <i class="bi bi-geo-alt text-primary"></i> <?= t('classrooms_location_auto') ?>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border" data-bs-dismiss="modal"><?= t('classrooms_cancel') ?></button>
        <button type="submit" class="btn btn-primary"><?= t('classrooms_save') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
document.getElementById('classroomFormModal')?.addEventListener('show.bs.modal', function (e) {
  var b = e.relatedTarget;
  var isEdit = b && b.dataset.roomId;
  document.getElementById('classroomFormId').value = isEdit ? b.dataset.roomId : 0;
  document.getElementById('classroomFormName').value = isEdit ? (b.dataset.roomName || '') : '';
  document.getElementById('classroomFormCampus').value = isEdit ? (b.dataset.roomCampus || '') : '';
  document.getElementById('classroomFormBuilding').value = isEdit ? (b.dataset.roomBuilding || '') : '';
  document.getElementById('classroomFormCapacity').value = isEdit ? (b.dataset.roomCapacity || 0) : 0;
  var placeTypeSelect = document.getElementById('classroomFormPlaceType');
  if (placeTypeSelect) placeTypeSelect.value = isEdit ? (b.dataset.roomPlaceType || 'warehouse') : 'warehouse';
  document.getElementById('classroomFormNotes').value = isEdit ? (b.dataset.roomNotes || '') : '';
  document.getElementById('classroomFormTitle').textContent =
    isEdit ? <?= json_encode(t($isPlaces ? 'places_edit' : 'classrooms_edit'), JSON_UNESCAPED_UNICODE) ?>
           : <?= json_encode(t($isPlaces ? 'places_add' : 'classrooms_add'), JSON_UNESCAPED_UNICODE) ?>;
  document.getElementById('classroomTemplateWrap').style.display = isEdit ? 'none' : '';
});
</script>
<?php endif; ?>

<?php if ($canCreate): ?>
<div class="modal fade" id="classroomsImportModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= url($base . '/import_preview') ?>" enctype="multipart/form-data" class="modal-content" id="classroomsImportForm"
          data-status-url="<?= htmlspecialchars(url($base . '/import_preview_status'), ENT_QUOTES, 'UTF-8') ?>"
          data-preview-token="<?= htmlspecialchars((string)($preview['preview_token'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="modal-header">
        <h5 class="modal-title"><?= t($isPlaces ? 'places_import_title' : 'classrooms_import_title') ?></h5>
        <button type="button" class="btn-close classrooms-import-cancel" data-bs-dismiss="modal" aria-label="<?= t('classrooms_close') ?>"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted"><?= t($isPlaces ? 'places_import_desc' : 'classrooms_import_desc') ?></p>
        <input type="file" name="classrooms_file" class="form-control" accept=".xlsx" required>
        <div id="classroomsImportStatus" class="alert alert-info small mt-3 mb-0" role="status" hidden></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light border classrooms-import-cancel" data-bs-dismiss="modal"><?= t('classrooms_cancel') ?></button>
        <button type="submit" class="btn btn-primary" id="classroomsImportSubmit"><i class="bi bi-search"></i> <?= t('classrooms_import_preview_btn') ?></button>
      </div>
    </form>
  </div>
</div>
<script>
// معاينة الاستيراد: رد JSON صريح + انتقال يجبر إعادة التحميل،
// واسترداد بفحص حالة الجلسة لو تأخر الرد أو ضغط المستخدم إلغاء.
// الرجوع لنفس الصفحة مع # بس ما يعيد التحميل، فكان المودال يبقى
// «يحمّل» رغم أن المعاينة انحفظت، ولا تظهر إلا بإلغاء + تحديث.
(function () {
  var form = document.getElementById('classroomsImportForm');
  if (!form || !window.fetch || !window.AbortController || !window.FormData) return;
  var button = document.getElementById('classroomsImportSubmit');
  var status = document.getElementById('classroomsImportStatus');
  var modalEl = document.getElementById('classroomsImportModal');
  var originalButton = button ? button.innerHTML : '';
  var initialToken = form.dataset.previewToken || '';
  var statusUrl = form.dataset.statusUrl || '';
  var loading = false;
  var navigating = false;
  var activeController = null;
  var cancelled = false;
  var messages = {
    loading: <?= json_encode(t('classrooms_import_loading'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
    checking: <?= json_encode(t('classrooms_import_checking'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
    timeout: <?= json_encode(t('classrooms_import_timeout'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>,
    error: <?= json_encode(t('classrooms_import_network_error'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>
  };
  function showStatus(text, isError) {
    if (!status) return;
    status.hidden = false;
    status.className = 'alert small mt-3 mb-0 ' + (isError ? 'alert-danger' : 'alert-info');
    status.textContent = text;
  }
  function resetButton() {
    loading = false;
    activeController = null;
    if (button) {
      button.disabled = false;
      button.innerHTML = originalButton;
    }
  }
  function closeModal() {
    if (modalEl && window.bootstrap && bootstrap.Modal) {
      bootstrap.Modal.getOrCreateInstance(modalEl).hide();
    }
  }
  function navigate(target) {
    if (navigating || !target) return;
    navigating = true;
    var url;
    try {
      url = new URL(target, window.location.href);
    } catch (e) {
      window.location.assign(target);
      return;
    }
    // رابط نفس الصفحة لازم يختلف بالاستعلام أو نعيد التحميل
    // صراحة؛ اختلاف # وحده انتقال داخل نفس المستند.
    if (!url.searchParams.has('import_preview_ready')
        && /\/(classrooms|places)(\/index)?$/.test(url.pathname)) {
      url.searchParams.set('import_preview_ready', String(Date.now()));
    }
    closeModal();
    if (url.pathname === window.location.pathname
        && url.search === window.location.search) {
      window.history.replaceState(null, '', url.toString());
      window.location.reload();
      return;
    }
    window.location.assign(url.toString());
  }
  function parseJson(text) {
    if (!text) return null;
    try {
      return JSON.parse(text);
    } catch (e) {
      var first = text.indexOf('{');
      var last = text.lastIndexOf('}');
      if (first !== -1 && last > first) {
        try {
          return JSON.parse(text.slice(first, last + 1));
        } catch (ignored) {}
      }
    }
    return null;
  }
  function checkPreviewOnce() {
    if (!statusUrl) return Promise.resolve(null);
    var controller = new AbortController();
    var timer = window.setTimeout(function () { controller.abort(); }, 2500);
    var separator = statusUrl.indexOf('?') === -1 ? '?' : '&';
    return fetch(statusUrl + separator + '_=' + Date.now(), {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'Accept': 'application/json',
        'X-Import-Preview': 'status'
      },
      signal: controller.signal
    }).then(function (response) {
      window.clearTimeout(timer);
      return response.text();
    }).then(function (text) {
      var data = parseJson(text);
      if (!data || !data.ready || !data.preview_token) return null;
      if (data.preview_token === initialToken) return null;
      return data;
    }).catch(function () {
      window.clearTimeout(timer);
      return null;
    });
  }
  function recover(attempts) {
    showStatus(messages.checking, false);
    var remaining = attempts;
    function attempt() {
      return checkPreviewOnce().then(function (data) {
        if (data && data.redirect) {
          navigate(data.redirect);
          return true;
        }
        remaining -= 1;
        if (remaining <= 0) return false;
        return new Promise(function (resolve) {
          window.setTimeout(function () { resolve(attempt()); }, 700);
        });
      });
    }
    return attempt();
  }
  document.querySelectorAll('.classrooms-import-cancel').forEach(function (cancel) {
    cancel.addEventListener('click', function (event) {
      if (!loading) return;
      event.preventDefault();
      event.stopPropagation();
      cancelled = true;
      if (activeController) activeController.abort();
      closeModal();
      recover(5).then(function (found) {
        if (!found) resetButton();
      });
    }, true);
  });
  form.addEventListener('submit', function (event) {
    event.preventDefault();
    if (loading || navigating) return;
    loading = true;
    cancelled = false;
    if (button) {
      button.disabled = true;
      button.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> ' + messages.loading;
    }
    showStatus(messages.loading, false);
    var controller = new AbortController();
    activeController = controller;
    var timedOut = false;
    var timer = window.setTimeout(function () {
      timedOut = true;
      controller.abort();
    }, 20000);
    fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
      credentials: 'same-origin',
      cache: 'no-store',
      headers: {
        'Accept': 'application/json',
        'X-Import-Preview': 'fetch',
        'X-Requested-With': 'XMLHttpRequest'
      },
      signal: controller.signal
    }).then(function (response) {
      window.clearTimeout(timer);
      return response.text().then(function (text) {
        return { response: response, text: text, data: parseJson(text) };
      });
    }).then(function (result) {
      if (result.data && result.data.redirect) {
        navigate(result.data.redirect);
        return null;
      }
      // رد HTML يعني تحويلاً لم يصل JSON: لو المعاينة الجديدة
      // جاهزة بالجلسة نروح لها، وإلا ننتقل لوجهة الرد نفسها
      // (دخول/لوحة/صفحة برسالة) بإعادة تحميل حقيقية.
      return recover(4).then(function (found) {
        if (found) return;
        var target = result.response.url || '';
        if (target && target.indexOf('import_preview') === -1) {
          navigate(target);
          return;
        }
        throw new Error('bad_redirect');
      });
    }).catch(function () {
      window.clearTimeout(timer);
      if (navigating) return;
      // إلغاء المستخدم يعالجه زر الإلغاء نفسه بالفحص والانتقال.
      if (cancelled || !loading) return;
      recover(timedOut ? 8 : 4).then(function (found) {
        if (found || navigating) return;
        resetButton();
        showStatus(timedOut ? messages.timeout : messages.error, true);
      });
    });
  });
})();
</script>
<?php endif; ?>


<?php if ($canCreate && !empty($_GET['add'])): ?>
<script>
// وصول من إجراء «إضافة» بلوحة التحكم: افتح مودال الإضافة مباشرة
window.addEventListener('load', function () {
  var el = document.getElementById('classroomFormModal');
  if (el && window.bootstrap && bootstrap.Modal) {
    bootstrap.Modal.getOrCreateInstance(el).show();
  }
});
</script>
<?php endif; ?>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
