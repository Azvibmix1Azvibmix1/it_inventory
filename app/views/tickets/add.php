<?php
// app/views/tickets/add.php — معالج إنشاء تذكرة (معامل وقاعات)
require_once APPROOT . '/views/layouts/header.php';
if (!function_exists('h')) {
  function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}
$urlRoot = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
$canAssign = (function_exists('isSuperAdmin') && isSuperAdmin()) || (function_exists('isManager') && isManager())
  || (function_exists('can') && can('tickets.assign'));
$selectedReqFor = (int)($data['requested_for_user_id'] ?? 0);
$selectedAssigned = (int)($data['assigned_to'] ?? 0);
$selectedTeam = (string)($data['team'] ?? 'IT');
$selectedPriority = (string)($data['priority'] ?? 'Medium');
$selectedAsset = (int)($data['asset_id'] ?? 0);
$placeType = in_array(($data['place_type'] ?? ''), ['lab','classroom','warehouse','office','warehouses_offices','general'], true) ? (string)$data['place_type'] : 'general';
// تبويبا المستودعات والمكاتب منفصلان؛ القيمة القديمة المجمعة تفتح المستودعات
if ($placeType === 'warehouses_offices') $placeType = 'warehouse';
$selectedLabIds = array_map('intval', is_array($data['selected_lab_ids'] ?? null) ? $data['selected_lab_ids']
  : (!empty($data['lab_id']) ? [(int)$data['lab_id']] : []));
$selectedRoomIds = array_map('intval', is_array($data['selected_classroom_ids'] ?? null) ? $data['selected_classroom_ids']
  : (!empty($data['classroom_id']) ? [(int)$data['classroom_id']] : []));
$selectedWoIds = array_map('intval', is_array($data['selected_warehouse_office_ids'] ?? null)
  ? $data['selected_warehouse_office_ids'] : []);
$startStep = max(1, min(4, (int)($data['start_step'] ?? 1)));
$prefilled = !empty($data['prefilled']);
$uploadLimits = is_array($data['upload_limits'] ?? null) ? $data['upload_limits'] : [];
$maxFileBytes = (int)($uploadLimits['max_file_bytes'] ?? 5 * 1024 * 1024);
$maxFileLabel = (string)($uploadLimits['max_file_label'] ?? '5 MB');
$maxPhotos = (int)($uploadLimits['max_photos'] ?? 10);
$maxTotalBytes = (int)($uploadLimits['max_total_photo_bytes'] ?? 0);
$maxTotalLabel = (string)($uploadLimits['max_total_label'] ?? '');
$labs = is_array($data['labs'] ?? null) ? $data['labs'] : [];
$rooms = is_array($data['classrooms'] ?? null) ? $data['classrooms'] : [];
$warehousesOffices = is_array($data['warehouses_offices'] ?? null) ? $data['warehouses_offices'] : [];
$teamOptions = function_exists('ticketDepartmentOptions') ? ticketDepartmentOptions() : ['IT' => t('tickets_team_it_field')];
if (!isset($teamOptions[$selectedTeam])) {
  $matched = null;
  foreach (array_keys($teamOptions) as $code) {
    if (mb_strtolower((string)$code) === mb_strtolower($selectedTeam)) { $matched = (string)$code; break; }
  }
  $selectedTeam = $matched ?? (string)(array_key_first($teamOptions) ?? 'IT');
}
$priorityOptions = ['Low'=>t('tickets_priority_low'),'Medium'=>t('tickets_priority_medium'),'High'=>t('tickets_priority_high'),'Critical'=>t('tickets_priority_critical')];
$groupByCampus = function(array $rows): array {
  $out = [];
  foreach ($rows as $r) $out[(string)($r->campus ?? '')][] = $r;
  return $out;
};
$steps = [
  1 => ['tickets_wizard_step1','bi-geo-alt'],
  2 => ['tickets_wizard_step2','bi-lightning-charge'],
  3 => ['tickets_wizard_step3','bi-card-text'],
  4 => ['tickets_wizard_step4','bi-send-check'],
];
?>
<div class="page-shell">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-ticket-perforated text-primary ms-2"></i> <?= t('tickets_add_title') ?></h1>
      <div class="page-sub"><?= t('tickets_add_subtitle') ?></div>
    </div>
    <div class="page-actions no-print">
      <a href="<?= h(url('tickets/index')) ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('tickets_back_to_list') ?>
      </a>
    </div>
  </div>
  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <form id="ticketWizardForm" action="<?= h(url('tickets/add')) ?>" method="post" enctype="multipart/form-data" autocomplete="off"
        data-start-step="<?= $startStep ?>" data-prefilled="<?= $prefilled ? '1' : '0' ?>"
        data-max-file-bytes="<?= $maxFileBytes ?>" data-max-file-label="<?= h($maxFileLabel) ?>"
        data-max-photos="<?= $maxPhotos ?>" data-max-total-bytes="<?= $maxTotalBytes ?>"
        data-max-total-label="<?= h($maxTotalLabel) ?>"
        data-duplicates-url="<?= h(url('tickets/duplicates')) ?>">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <input type="hidden" name="place_type" id="placeType" value="<?= h($placeType) ?>">

    <div class="cardx official-wizard-head mb-3">
      <div class="cardx-body">
        <ol class="official-wizard-steps ticket-wizard-steps">
          <?php foreach ($steps as $num => [$labelKey, $icon]): ?>
            <li><button type="button" class="official-wizard-step" data-goto-step="<?= $num ?>">
              <span class="official-wizard-step-number"><span class="official-wizard-step-digit"><?= $num ?></span><i class="bi bi-check-lg official-wizard-step-check"></i></span>
              <i class="bi <?= $icon ?> official-wizard-step-icon"></i>
              <span class="official-wizard-step-label"><?= t($labelKey) ?></span>
            </button></li>
          <?php endforeach; ?>
        </ol>
        <div class="official-wizard-progress-row">
          <span class="official-wizard-progress-text" id="ticketWizardProgressText"></span>
          <div class="official-wizard-progress"><span id="ticketWizardProgressBar"></span></div>
        </div>
        <div class="alert alert-info official-wizard-notice" id="ticketDraftNotice" hidden>
          <span><?= t('tickets_wizard_draft_restored') ?></span>
          <button type="button" class="btn btn-sm btn-outline-primary" id="ticketDraftDiscard"><?= t('tickets_wizard_draft_discard') ?></button>
        </div>
        <div class="alert alert-warning official-wizard-notice" id="ticketWizardWarn" hidden></div>
      </div>
    </div>

    <!-- 1: القسم والمكان -->
    <section class="cardx official-wizard-panel" data-step-panel="1" tabindex="-1">
      <div class="cardx-body">
        <h2 class="h5 fw-bold mb-3"><?= t('tickets_wizard_step1') ?></h2>
        <label class="form-label fw-bold"><?= t('tickets_team_category') ?></label>
        <div class="ticket-choice-grid mb-3" id="teamChoices">
          <?php foreach ($teamOptions as $val => $lbl): ?>
            <label class="ticket-choice">
              <input type="radio" name="team" value="<?= h($val) ?>" data-label="<?= h($lbl) ?>" <?= $selectedTeam === (string)$val ? 'checked' : '' ?>>
              <span><?= h($lbl) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="help mb-3"><?= t('tickets_team_help') ?></div>
        <?php if (!empty($data['place_err'])): ?><div class="alert alert-danger"><?= h($data['place_err']) ?></div><?php endif; ?>
        <div class="help mb-3"><?= t('tickets_places_multi_help') ?></div>
        <div class="ticket-place-tabs mb-3" role="tablist">
          <button type="button" class="btn btn-outline-primary" data-place-tab="lab"><i class="bi bi-easel2"></i> <?= t('tickets_place_labs') ?> <span class="badge bg-primary ticket-place-tab-count" data-tab-count="lab" hidden>0</span></button>
          <button type="button" class="btn btn-outline-primary" data-place-tab="classroom"><i class="bi bi-door-open"></i> <?= t('tickets_place_classrooms') ?> <span class="badge bg-primary ticket-place-tab-count" data-tab-count="classroom" hidden>0</span></button>
          <?php if ($warehousesOffices !== [] || (function_exists('can') && can('warehouses_offices.view'))): ?>
          <button type="button" class="btn btn-outline-primary" data-place-tab="warehouse"><i class="bi bi-box-seam"></i> <?= t('tickets_place_warehouses') ?> <span class="badge bg-primary ticket-place-tab-count" data-tab-count="warehouse" hidden>0</span></button>
          <button type="button" class="btn btn-outline-primary" data-place-tab="office"><i class="bi bi-briefcase"></i> <?= t('tickets_place_offices') ?> <span class="badge bg-primary ticket-place-tab-count" data-tab-count="office" hidden>0</span></button>
          <?php endif; ?>
          <button type="button" class="btn btn-outline-primary" data-place-tab="general"><i class="bi bi-box-seam"></i> <?= t('tickets_place_general') ?></button>
        </div>
        <div class="alert alert-success py-2" id="placeSelectedBar" hidden>
          <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <strong id="placeSelectedText"></strong>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="placeClearAll"><?= t('tickets_places_clear') ?></button>
          </div>
          <div class="ticket-place-chips mt-2" id="placeChips"></div>
        </div>
        <div class="alert alert-warning py-2" id="assetIgnoredNote" hidden><?= t('tickets_asset_ignored_note') ?></div>
        <div class="alert alert-warning ticket-dup-warning" hidden></div>

        <div data-place-pane="lab">
          <input type="search" class="form-control input-soft mb-3 ticket-place-search" placeholder="<?= t('tickets_place_search') ?>">
          <div class="ticket-place-list">
            <?php foreach ($groupByCampus($labs) as $campus => $rows): ?>
              <div class="ticket-place-campus" data-campus-group>
                <div class="ticket-place-campus-name"><i class="bi bi-building"></i> <?= h($campus !== '' ? $campus : '—') ?> <span class="badge bg-secondary"><?= count($rows) ?></span></div>
                <div class="ticket-place-grid">
                  <?php foreach ($rows as $lab): ?>
                    <?php $label = trim((string)$lab->campus) . ' - ' . trim((string)$lab->name); ?>
                    <label class="ticket-place-card" data-search="<?= h(mb_strtolower($label)) ?>">
                      <input type="checkbox" name="lab_ids[]" value="<?= (int)$lab->id ?>" data-place-label="<?= h($label) ?>" <?= in_array((int)$lab->id, $selectedLabIds, true) ? 'checked' : '' ?>>
                      <span class="ticket-place-name"><?= h($lab->name) ?></span>
                      <span class="ticket-place-meta"><?= t('tickets_place_devices', ['count' => (int)($lab->devices_total ?? 0)]) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
            <div class="text-muted text-center py-3 ticket-place-empty" hidden><?= t('tickets_place_none') ?></div>
          </div>
        </div>

        <div data-place-pane="classroom" hidden>
          <input type="search" class="form-control input-soft mb-3 ticket-place-search" placeholder="<?= t('tickets_place_search') ?>">
          <div class="ticket-place-list">
            <?php foreach ($groupByCampus($rooms) as $campus => $rows): ?>
              <div class="ticket-place-campus" data-campus-group>
                <div class="ticket-place-campus-name"><i class="bi bi-building"></i> <?= h($campus !== '' ? $campus : '—') ?> <span class="badge bg-secondary"><?= count($rows) ?></span></div>
                <div class="ticket-place-grid">
                  <?php foreach ($rows as $room): ?>
                    <?php $label = trim((string)$room->campus)
                      . (trim((string)($room->building ?? '')) !== '' ? ' - ' . trim((string)$room->building) : '')
                      . ' - ' . trim((string)$room->name); ?>
                    <label class="ticket-place-card" data-search="<?= h(mb_strtolower($label)) ?>">
                      <input type="checkbox" name="classroom_ids[]" value="<?= (int)$room->id ?>" data-place-label="<?= h($label) ?>" <?= in_array((int)$room->id, $selectedRoomIds, true) ? 'checked' : '' ?>>
                      <span class="ticket-place-name"><?= h(trim((string)($room->building ?? '')) !== '' ? $room->building . ' - ' . $room->name : $room->name) ?></span>
                      <span class="ticket-place-meta"><?= t('tickets_place_capacity', ['count' => (int)($room->capacity ?? 0)]) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
            <div class="text-muted text-center py-3 ticket-place-empty" hidden><?= t('tickets_place_none') ?></div>
          </div>
        </div>

        <?php foreach (['warehouse', 'office'] as $woKind): ?>
        <div data-place-pane="<?= $woKind ?>" hidden>
          <input type="search" class="form-control input-soft mb-3 ticket-place-search" placeholder="<?= t('tickets_place_search') ?>">
          <div class="ticket-place-list">
            <?php $woRows = array_values(array_filter($warehousesOffices,
              fn($place) => (string)($place->place_type ?? '') === $woKind)); ?>
            <?php foreach ($groupByCampus($woRows) as $campus => $rows): ?>
              <div class="ticket-place-campus" data-campus-group>
                <div class="ticket-place-campus-name"><i class="bi bi-building"></i> <?= h($campus !== '' ? $campus : '—') ?> <span class="badge bg-secondary"><?= count($rows) ?></span></div>
                <div class="ticket-place-grid">
                  <?php foreach ($rows as $place): ?>
                    <?php $typeLabel = function_exists('t') ? t('places_type_' . (string)($place->place_type ?? 'warehouse')) : (string)($place->place_type ?? '');
                      $label = trim((string)$place->campus)
                      . (trim((string)($place->building ?? '')) !== '' ? ' - ' . trim((string)$place->building) : '')
                      . ' - ' . trim((string)$place->name); ?>
                    <label class="ticket-place-card" data-search="<?= h(mb_strtolower($label . ' ' . $typeLabel)) ?>">
                      <input type="checkbox" name="warehouse_office_ids[]" value="<?= (int)$place->id ?>" data-place-label="<?= h($label) ?>" data-place-kind="<?= h((string)($place->place_type ?? '')) ?>" <?= in_array((int)$place->id, $selectedWoIds, true) ? 'checked' : '' ?>>
                      <span class="ticket-place-name"><?= h(trim((string)($place->building ?? '')) !== '' ? $place->building . ' - ' . $place->name : $place->name) ?></span>
                      <span class="ticket-place-meta"><?= h($typeLabel) ?></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
            <div class="text-muted text-center py-3 ticket-place-empty" hidden><?= t('tickets_place_none') ?></div>
          </div>
        </div>
        <?php endforeach; ?>

        <div data-place-pane="general" hidden>
          <div class="alert alert-info py-2" id="placeGeneralNote" hidden>
            <?= t('tickets_places_general_note') ?>
            <button type="button" class="btn btn-sm btn-outline-primary ms-2" id="placeClearAllGeneral"><?= t('tickets_places_clear') ?></button>
          </div>
          <p class="help"><?= t('tickets_place_general_help') ?></p>
          <label class="form-label fw-bold"><?= t('tickets_related_asset_optional') ?></label>
          <select name="asset_id" id="assetSelect" class="form-select select-soft">
            <option value=""><?= t('tickets_no_asset_general') ?></option>
            <?php foreach (($data['assets'] ?? []) as $asset): ?>
              <?php $aid = (int)($asset->id ?? 0); $label = trim(($asset->asset_tag ?? '') . ' - ' . ($asset->brand ?? '') . ' ' . ($asset->model ?? '')); ?>
              <option value="<?= $aid ?>" <?= $selectedAsset === $aid ? 'selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </section>

    <!-- 2: القوالب السريعة حسب القسم والأولوية -->
    <section class="cardx official-wizard-panel" data-step-panel="2" tabindex="-1" hidden>
      <div class="cardx-body">
        <h2 class="h5 fw-bold mb-3"><?= t('tickets_wizard_step2') ?></h2>
        <?php $ticketTemplates = is_array($data['ticket_templates'] ?? null) ? $data['ticket_templates'] : []; ?>
        <?php if ($ticketTemplates !== []): ?>
          <div class="ticket-template-box mb-4">
            <div class="fw-bold mb-1"><i class="bi bi-lightning-charge text-warning ms-1"></i><?= t('ticket_templates_title') ?></div>
            <div class="help mb-2"><?= t('ticket_templates_hint') ?></div>
            <div class="ticket-template-chips" role="group" aria-label="<?= h(t('ticket_templates_title')) ?>">
              <?php foreach ($ticketTemplates as $template): ?>
                <button type="button" class="ticket-template-chip"
                        data-ticket-template
                        data-subject="<?= h(renamedTicketSubject((string)($template->subject ?? ''))) ?>"
                        data-description="<?= h($template->description ?? '') ?>"
                        data-priority="<?= h($template->priority ?? 'Medium') ?>"
                        data-department="<?= h($template->department ?? '') ?>"
                        aria-pressed="false">
                  <i class="bi <?= h($template->icon ?? 'bi-tools') ?>" aria-hidden="true"></i>
                  <span><?= h($template->name ?? '') ?></span>
                </button>
              <?php endforeach; ?>
            </div>
            <div class="small text-success mt-2" id="ticketTemplateApplied" hidden><?= t('ticket_templates_applied') ?></div>
            <div class="help mt-2" id="ticketTemplatesNone" hidden><?= t('tickets_templates_none_department') ?></div>
          </div>
        <?php endif; ?>
        <label class="form-label fw-bold"><?= t('tickets_priority_importance') ?></label>
        <div class="ticket-choice-grid" id="priorityChoices">
          <?php foreach ($priorityOptions as $val => $lbl): ?>
            <label class="ticket-choice">
              <input type="radio" name="priority" value="<?= h($val) ?>" data-label="<?= h($lbl) ?>" <?= $selectedPriority === $val ? 'checked' : '' ?>>
              <span><?= h($lbl) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- 3: التفاصيل -->
    <section class="cardx official-wizard-panel" data-step-panel="3" tabindex="-1" hidden>
      <div class="cardx-body">
        <h2 class="h5 fw-bold mb-3"><?= t('tickets_wizard_step3') ?></h2>
        <div class="row g-3">
          <div class="col-12">
            <label class="form-label fw-bold"><?= t('tickets_subject_label') ?> <span class="text-danger">*</span></label>
            <input type="text" name="subject" id="ticketSubject" maxlength="190"
                   class="form-control input-soft <?= !empty($data['subject_err']) ? 'is-invalid' : '' ?>"
                   placeholder="<?= t('tickets_subject_placeholder') ?>" value="<?= h($data['subject'] ?? '') ?>" required>
            <?php if (!empty($data['subject_err'])): ?><div class="invalid-feedback d-block"><?= h($data['subject_err']) ?></div><?php endif; ?>
          </div>
          <div class="col-12">
            <label class="form-label fw-bold"><?= t('tickets_description_label') ?> <span class="text-danger">*</span></label>
            <textarea name="description" id="ticketDescription" rows="5"
                      class="form-control input-soft <?= !empty($data['description_err']) ? 'is-invalid' : '' ?>"
                      placeholder="<?= t('tickets_description_placeholder') ?>" required><?= h($data['description'] ?? '') ?></textarea>
            <?php if (!empty($data['description_err'])): ?><div class="invalid-feedback d-block"><?= h($data['description_err']) ?></div><?php endif; ?>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('tickets_contact_info') ?> <span class="text-muted small">(<?= t('tickets_optional') ?>)</span></label>
            <input type="text" name="contact_info" id="ticketContact"
                   class="form-control input-soft <?= !empty($data['contact_err']) ? 'is-invalid' : '' ?>"
                   placeholder="<?= t('tickets_contact_placeholder') ?>" value="<?= h($data['contact_info'] ?? '') ?>">
            <?php if (!empty($data['contact_err'])): ?><div class="invalid-feedback d-block"><?= h($data['contact_err']) ?></div>
            <?php else: ?><div class="help"><?= t('tickets_contact_help') ?></div><?php endif; ?>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('tickets_photos_label') ?></label>
            <input type="file" name="files[]" id="ticketPhotos" class="form-control input-soft" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" multiple>
            <div class="help"><?= $maxTotalLabel !== ''
              ? t('tickets_photos_help_limits', ['count' => $maxPhotos, 'limit' => $maxFileLabel, 'total' => $maxTotalLabel])
              : t('tickets_photos_help') ?></div>
            <div class="invalid-feedback d-block" id="ticketPhotoErr"><?= h($data['photo_err'] ?? '') ?></div>
            <div class="ticket-photo-thumbs" id="ticketPhotoThumbs"></div>
          </div>
        </div>
        <!-- بلاغ مفتوح مشابه (مكان + موضوع): تحذير وتأكيد قبل المراجعة -->
        <div class="alert alert-warning ticket-dup-warning mt-3" hidden></div>
        <div class="form-check mt-2" id="ticketDupConfirmWrap" hidden>
          <input class="form-check-input" type="checkbox" id="ticketDupConfirm">
          <label class="form-check-label fw-bold" for="ticketDupConfirm"><?= t('tickets_dup_confirm') ?></label>
        </div>
      </div>
    </section>

    <!-- 4: مراجعة -->
    <section class="cardx official-wizard-panel" data-step-panel="4" tabindex="-1" hidden>
      <div class="cardx-body">
        <h2 class="h5 fw-bold mb-3"><?= t('tickets_review_title') ?></h2>
        <div class="ticket-review" id="ticketReview"></div>
        <div class="d-flex flex-wrap gap-2 mt-3 no-print">
          <button type="button" class="btn btn-light border btn-soft btn-sm" data-review-goto="1">
            <i class="bi bi-pencil ms-1"></i> <?= t('tickets_wizard_edit') ?>: <?= t('tickets_wizard_step1') ?>
          </button>
          <button type="button" class="btn btn-light border btn-soft btn-sm" data-review-goto="2">
            <i class="bi bi-pencil ms-1"></i> <?= t('tickets_wizard_edit') ?>: <?= t('tickets_wizard_step2') ?>
          </button>
          <button type="button" class="btn btn-light border btn-soft btn-sm" data-review-goto="3">
            <i class="bi bi-pencil ms-1"></i> <?= t('tickets_wizard_edit') ?>: <?= t('tickets_wizard_step3') ?>
          </button>
        </div>
        <div class="alert alert-warning ticket-dup-warning mt-3" hidden></div>
        <?php if ($canAssign && !empty($data['users'])): ?>
          <div class="row g-3 mt-1">
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold"><?= t('tickets_open_for_optional') ?></label>
              <select name="requested_for_user_id" id="requestedForSelect" class="form-select select-soft">
                <option value=""><?= t('tickets_for_myself') ?></option>
                <?php foreach ($data['users'] as $u): $uid=(int)($u->id??0); ?>
                  <option value="<?= $uid ?>" <?= $selectedReqFor === $uid ? 'selected' : '' ?>><?= h($u->name ?? ($u->username ?? $u->email ?? '')) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="help"><?= t('tickets_open_for_help') ?></div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold"><?= t('tickets_assign_optional') ?></label>
              <select name="assigned_to" id="assignedToSelect" class="form-select select-soft">
                <option value=""><?= t('tickets_no_assign_now') ?></option>
                <?php $assignReports = array_values(array_filter($data['users'], fn($u) => !empty($u->is_direct_report))); ?>
                <?php $assignOthers = array_values(array_filter($data['users'], fn($u) => empty($u->is_direct_report))); ?>
                <?php if ($assignReports !== []): ?>
                <optgroup label="<?= h(t('tickets_assign_my_team')) ?>">
                  <?php foreach ($assignReports as $u): $uid=(int)($u->id??0); ?>
                    <option value="<?= $uid ?>" <?= $selectedAssigned === $uid ? 'selected' : '' ?>><?= h($u->name ?? ($u->username ?? $u->email ?? '')) ?> — <?= h(t('tickets_assign_open_load', ['count' => (int)($u->open_load ?? 0)])) ?></option>
                  <?php endforeach; ?>
                </optgroup>
                <optgroup label="<?= h(t('tickets_assign_others')) ?>">
                <?php endif; ?>
                <?php foreach ($assignOthers as $u): $uid=(int)($u->id??0); ?>
                  <option value="<?= $uid ?>" <?= $selectedAssigned === $uid ? 'selected' : '' ?>><?= h($u->name ?? ($u->username ?? $u->email ?? '')) ?></option>
                <?php endforeach; ?>
                <?php if ($assignReports !== []): ?></optgroup><?php endif; ?>
              </select>
              <div class="help"><?= t('tickets_assign_help') ?></div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <div class="official-wizard-actions mt-3 no-print">
      <a href="<?= h(url('tickets/index')) ?>" class="btn btn-light border btn-soft official-wizard-cancel"><?= t('tickets_cancel') ?></a>
      <div class="official-wizard-nav-buttons">
        <button type="button" class="btn btn-outline-secondary" id="ticketWizardPrev" hidden>
          <i class="bi bi-chevron-right official-wizard-prev-icon"></i> <?= t('tickets_wizard_prev') ?>
        </button>
        <button type="button" class="btn btn-primary" id="ticketWizardNext">
          <?= t('tickets_wizard_next') ?> <i class="bi bi-chevron-left official-wizard-next-icon"></i>
        </button>
        <button type="submit" class="btn btn-primary" id="ticketWizardSubmit" hidden>
          <i class="bi bi-send ms-1"></i> <?= t('tickets_submit') ?>
        </button>
      </div>
    </div>
    <noscript><style>.official-wizard-panel[hidden]{display:block!important}#ticketWizardSubmit{display:inline-block!important}#ticketWizardNext{display:none}</style></noscript>
  </form>
</div>
<script>
(function(){
  var form=document.getElementById('ticketWizardForm'); if(!form) return;
  var L={
    progress:<?= json_encode(t('tickets_wizard_progress', ['step'=>'{step}','total'=>'{total}'])) ?>,
    required:<?= json_encode(t('tickets_wizard_required')) ?>,
    placeRequired:<?= json_encode(t('tickets_wizard_place_required')) ?>,
    teamRequired:<?= json_encode(t('tickets_wizard_team_required')) ?>,
    priorityRequired:<?= json_encode(t('tickets_wizard_priority_required')) ?>,
    subjectRequired:<?= json_encode(t('msg_ticket_subject_required')) ?>,
    descriptionRequired:<?= json_encode(t('msg_ticket_description_required')) ?>,
    contactInvalid:<?= json_encode(t('msg_ticket_contact_invalid')) ?>,
    photoInvalid:<?= json_encode(t('msg_ticket_photo_invalid', ['file'=>'{file}'])) ?>,
    photoBigLimit:<?= json_encode(t('msg_ticket_photo_too_big_limit', ['file'=>'{file}','limit'=>'{limit}'])) ?>,
    photoTotalBig:<?= json_encode(t('msg_ticket_photos_total_too_big', ['file'=>'{file}','limit'=>'{limit}'])) ?>,
    photoManyLimit:<?= json_encode(t('msg_ticket_photos_too_many_limit', ['count'=>'{count}'])) ?>,
    photosCount:<?= json_encode(t('tickets_review_photos', ['count'=>'{count}'])) ?>,
    subjectSuggest:<?= json_encode(t('tickets_subject_suggest_lab', ['team'=>'{team}','place'=>'{place}'])) ?>,
    placesCount:<?= json_encode(t('tickets_places_selected_count', ['count'=>'{count}'])) ?>,
    placesBreakdown:<?= json_encode(t('tickets_places_breakdown_split', ['labs'=>'{labs}','classrooms'=>'{classrooms}','warehouses'=>'{warehouses}','offices'=>'{offices}'])) ?>,
    dupTitle:<?= json_encode(t('tickets_dup_warning_title')) ?>,
    dupHelp:<?= json_encode(t('tickets_dup_warning_help')) ?>,
    dupConfirmRequired:<?= json_encode(t('tickets_dup_confirm_required')) ?>,
    labels:{team:<?= json_encode(t('tickets_team_category')) ?>,priority:<?= json_encode(t('tickets_priority_importance')) ?>,
      place:<?= json_encode(t('tickets_review_place')) ?>,places:<?= json_encode(t('tickets_places_title')) ?>,subject:<?= json_encode(t('tickets_subject_label')) ?>,
      description:<?= json_encode(t('tickets_description_label')) ?>,contact:<?= json_encode(t('tickets_contact_info')) ?>,
      asset:<?= json_encode(t('tickets_related_asset_optional')) ?>,general:<?= json_encode(t('tickets_place_general')) ?>,
      lab:<?= json_encode(t('tickets_place_lab')) ?>,classroom:<?= json_encode(t('tickets_place_classroom')) ?>,
      warehouse:<?= json_encode(t('places_type_warehouse')) ?>,office:<?= json_encode(t('places_type_office')) ?>,
      warehouses_offices:<?= json_encode(t('tickets_place_warehouses_offices')) ?>}
  };
  var step=parseInt(form.dataset.startStep||'1',10), maxReached=step, subjectTouched=false;
  var panels=form.querySelectorAll('[data-step-panel]'), stepBtns=form.querySelectorAll('[data-goto-step]');
  var prev=document.getElementById('ticketWizardPrev'), next=document.getElementById('ticketWizardNext'),
      submit=document.getElementById('ticketWizardSubmit'), warn=document.getElementById('ticketWizardWarn');
  var placeType=document.getElementById('placeType');
  var subject=document.getElementById('ticketSubject');
  if(subject.value.trim()!=='') subjectTouched=true;
  subject.addEventListener('input',function(){subjectTouched=true;});
  function filterTemplatesByDepartment(){
    var team=form.querySelector('input[name="team"]:checked');
    var code=team?team.value:'';
    var chips=Array.prototype.slice.call(form.querySelectorAll('[data-ticket-template]'));
    var anyShown=false;
    chips.forEach(function(chip){
      var dept=chip.dataset.department||'';
      // قوالب القسم المختار بس، والعامة تظهر دائماً
      var show=dept===''||dept===code;
      if(show) anyShown=true;
      chip.hidden=!show;
      if(!show&&chip.classList.contains('is-active')){
        chip.classList.remove('is-active');
        chip.setAttribute('aria-pressed','false');
        var applied=document.getElementById('ticketTemplateApplied');
        if(applied) applied.hidden=true;
      }
    });
    var none=document.getElementById('ticketTemplatesNone');
    if(none) none.hidden=anyShown;
  }
  form.querySelectorAll('input[name="team"]').forEach(function(r){
    r.addEventListener('change',filterTemplatesByDepartment);
  });
  filterTemplatesByDepartment();
  form.querySelectorAll('[data-ticket-template]').forEach(function(chip){
    chip.addEventListener('click',function(){
      form.querySelectorAll('[data-ticket-template]').forEach(function(other){
        other.classList.toggle('is-active',other===chip);
        other.setAttribute('aria-pressed',other===chip?'true':'false');
      });
      var team=form.querySelector('input[name="team"][value="'+CSS.escape(chip.dataset.department||'')+'"]');
      if(team) team.checked=true;
      var priority=form.querySelector('input[name="priority"][value="'+CSS.escape(chip.dataset.priority||'Medium')+'"]');
      if(priority) priority.checked=true;
      subject.value=chip.dataset.subject||'';
      subjectTouched=true;
      document.getElementById('ticketDescription').value=chip.dataset.description||'';
      var applied=document.getElementById('ticketTemplateApplied');
      if(applied) applied.hidden=false;
      filterTemplatesByDepartment();
      saveDraft(); scheduleDupCheck();
    });
  });

  function checked(name){return form.querySelector('input[name="'+name+'"]:checked');}
  function selectedPlaces(){
    var out=[];
    form.querySelectorAll('input[name="lab_ids[]"]:checked').forEach(function(r){
      out.push({type:'lab',id:r.value,label:r.dataset.placeLabel,input:r});
    });
    form.querySelectorAll('input[name="classroom_ids[]"]:checked').forEach(function(r){
      out.push({type:'classroom',id:r.value,label:r.dataset.placeLabel,input:r});
    });
    form.querySelectorAll('input[name="warehouse_office_ids[]"]:checked').forEach(function(r){
      out.push({type:r.dataset.placeKind||'warehouses_offices',id:r.value,label:r.dataset.placeLabel,input:r});
    });
    return out;
  }
  function placeLabel(){
    var places=selectedPlaces();
    return places.length?places[0].label:'';
  }
  function suggestSubject(){
    if(subjectTouched) return;
    var team=checked('team'), place=placeLabel();
    if(team&&place) subject.value=L.subjectSuggest.replace('{team}',team.dataset.label).replace('{place}',place);
  }
  function refreshPlace(){
    form.querySelectorAll('[data-place-tab]').forEach(function(b){
      var on=b.dataset.placeTab===placeType.value;
      b.classList.toggle('btn-primary',on); b.classList.toggle('btn-outline-primary',!on);
      b.setAttribute('aria-selected',on?'true':'false');
    });
    form.querySelectorAll('[data-place-pane]').forEach(function(p){p.hidden=p.dataset.placePane!==placeType.value;});
    var places=selectedPlaces();
    var labs=places.filter(function(p){return p.type==='lab';}).length;
    var rooms=places.filter(function(p){return p.type==='classroom';}).length;
    var warehouses=places.filter(function(p){return p.type==='warehouse';}).length;
    var offices=places.filter(function(p){return p.type==='office';}).length;
    var counts={lab:labs,classroom:rooms,warehouse:warehouses,office:offices};
    form.querySelectorAll('[data-tab-count]').forEach(function(badge){
      var n=counts[badge.dataset.tabCount]||0;
      badge.textContent=n; badge.hidden=n===0;
    });
    var bar=document.getElementById('placeSelectedBar');
    bar.hidden=places.length===0;
    document.getElementById('placeSelectedText').textContent=places.length
      ? L.placesCount.replace('{count}',places.length)+' ('+L.placesBreakdown.replace('{labs}',labs).replace('{classrooms}',rooms).replace('{warehouses}',warehouses).replace('{offices}',offices)+')'
      : '';
    var chips=document.getElementById('placeChips');
    chips.innerHTML='';
    places.forEach(function(p){
      var chip=document.createElement('span');
      chip.className='ticket-place-chip';
      var icon=document.createElement('i');
      icon.className='bi '+(p.type==='lab'?'bi-easel2':(p.type==='classroom'?'bi-door-open':(p.type==='office'?'bi-briefcase':'bi-box-seam')));
      var text=document.createElement('span'); text.textContent=p.label;
      var remove=document.createElement('button');
      remove.type='button'; remove.className='ticket-place-chip-remove'; remove.textContent='×';
      remove.setAttribute('aria-label','×');
      remove.addEventListener('click',function(){
        p.input.checked=false; refreshPlace(); saveDraft(); scheduleDupCheck();
      });
      chip.appendChild(icon); chip.appendChild(text); chip.appendChild(remove);
      chips.appendChild(chip);
    });
    document.getElementById('placeGeneralNote').hidden=places.length===0;
    // أماكن مختارة تلغي ربط الأصل فوراً (تغيير مكان/تبويب/استعادة مسودة)
    var assetSel=document.getElementById('assetSelect');
    if(places.length&&assetSel&&assetSel.value) assetSel.value='';
    document.getElementById('assetIgnoredNote').hidden=places.length===0;
    suggestSubject();
  }
  function clearPlaces(){
    form.querySelectorAll('input[name="lab_ids[]"],input[name="classroom_ids[]"],input[name="warehouse_office_ids[]"]').forEach(function(r){r.checked=false;});
    refreshPlace(); saveDraft(); scheduleDupCheck();
  }
  document.getElementById('placeClearAll').addEventListener('click',clearPlaces);
  document.getElementById('placeClearAllGeneral').addEventListener('click',clearPlaces);
  form.querySelectorAll('[data-place-tab]').forEach(function(b){
    b.addEventListener('click',function(){
      // التبويبات للعرض فقط: اختيار المعامل والقاعات يبقى معاً
      placeType.value=b.dataset.placeTab;
      refreshPlace(); saveDraft();
    });
  });
  form.querySelectorAll('input[name="lab_ids[]"],input[name="classroom_ids[]"],input[name="warehouse_office_ids[]"]').forEach(function(r){
    r.addEventListener('change',function(){
      refreshPlace(); saveDraft(); scheduleDupCheck();
    });
  });
  form.querySelectorAll('.ticket-place-search').forEach(function(input){
    input.addEventListener('input',function(){
      var q=input.value.trim().toLowerCase(), pane=input.closest('[data-place-pane]');
      var any=false;
      pane.querySelectorAll('[data-campus-group]').forEach(function(group){
        var groupAny=false;
        group.querySelectorAll('.ticket-place-card').forEach(function(card){
          var show=q===''||card.dataset.search.indexOf(q)>-1;
          card.hidden=!show; if(show){groupAny=true;any=true;}
        });
        group.hidden=!groupAny;
      });
      pane.querySelector('.ticket-place-empty').hidden=any;
    });
  });

  function photoError(){
    var input=document.getElementById('ticketPhotos'), files=Array.from(input.files||[]);
    var maxPhotos=parseInt(form.dataset.maxPhotos||'10',10);
    var maxFile=parseInt(form.dataset.maxFileBytes||String(5*1024*1024),10);
    var maxTotal=parseInt(form.dataset.maxTotalBytes||'0',10);
    if(files.length>maxPhotos) return L.photoManyLimit.replace('{count}',maxPhotos);
    var total=0, largest=null;
    for(var i=0;i<files.length;i++){
      var f=files[i], ok=['image/jpeg','image/png','image/webp'].indexOf(f.type)>-1 || /\.(jpe?g|png|webp)$/i.test(f.name);
      if(!ok) return L.photoInvalid.replace('{file}',f.name);
      if(f.size>maxFile) return L.photoBigLimit.replace('{file}',f.name).replace('{limit}',form.dataset.maxFileLabel||'5 MB');
      total+=f.size;
      if(!largest||f.size>largest.size) largest=f;
    }
    if(maxTotal>0&&total>maxTotal&&largest)
      return L.photoTotalBig.replace('{file}',largest.name).replace('{limit}',form.dataset.maxTotalLabel||'');
    return '';
  }
  var thumbs=document.getElementById('ticketPhotoThumbs');
  document.getElementById('ticketPhotos').addEventListener('change',function(){
    var err=photoError(); document.getElementById('ticketPhotoErr').textContent=err;
    thumbs.innerHTML='';
    if(err) return;
    Array.from(this.files||[]).forEach(function(f){
      var img=document.createElement('img'); img.src=URL.createObjectURL(f); img.alt=f.name;
      img.onload=function(){URL.revokeObjectURL(img.src);}; thumbs.appendChild(img);
    });
  });

  function flagField(el,message){
    // الرسالة تسمّي الحقل الناقص صراحة، ويُبرز ويُمرَّر إليه
    warn.textContent=message; warn.hidden=false;
    if(el){
      el.classList.add('is-invalid');
      el.scrollIntoView({behavior:'smooth',block:'center'});
      if(el.focus) el.focus({preventScroll:true});
    }
    return false;
  }
  ['ticketSubject','ticketDescription','ticketContact'].forEach(function(id){
    var el=document.getElementById(id);
    if(el) el.addEventListener('input',function(){el.classList.remove('is-invalid');});
  });
  function validateStep(n){
    warn.hidden=true;
    if(n===1){
      if(!checked('team')) return flagField(document.getElementById('teamChoices'),L.teamRequired);
      if(placeType.value!=='general' && !placeLabel()){
        return flagField(form.querySelector('.ticket-place-tabs'),L.placeRequired);
      }
    }
    if(n===2 && !checked('priority')){
      return flagField(document.getElementById('priorityChoices'),L.priorityRequired);
    }
    if(n===3){
      if(subject.value.trim()==='') return flagField(subject,L.subjectRequired);
      var desc=document.getElementById('ticketDescription');
      if(desc.value.trim()==='') return flagField(desc,L.descriptionRequired);
      // بيانات التواصل اختيارية؛ إن أُدخل رقم نتحقق من صيغته كما بالخادم
      var contact=document.getElementById('ticketContact'), contactVal=contact.value.trim();
      if(contactVal!==''&&contactVal.indexOf('@')===-1&&/^[+0-9][0-9\s\-()]*$/.test(contactVal)){
        var digits=contactVal.replace(/\D+/g,'');
        if(digits.length<7||digits.length>15) return flagField(contact,L.contactInvalid);
      }
      var err=photoError(); document.getElementById('ticketPhotoErr').textContent=err;
      if(err) return flagField(document.getElementById('ticketPhotos'),err);
    }
    return true;
  }
  function esc(s){return String(s||'').replace(/[&<>"']/g,function(m){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m];});}
  function renderReview(){
    var team=checked('team'), pri=checked('priority');
    var places=selectedPlaces();
    var place=places.length
      ? places.map(function(p){return (L.labels[p.type]||L.labels.warehouses_offices)+': '+p.label;}).join('\n')
      : L.labels.general;
    var asset=document.getElementById('assetSelect');
    var rows=[
      [L.labels.team,team?team.dataset.label:''],[L.labels.priority,pri?pri.dataset.label:''],
      [places.length>1?L.labels.places:L.labels.place,place],
      [L.labels.subject,subject.value],[L.labels.description,document.getElementById('ticketDescription').value],
      [L.labels.contact,document.getElementById('ticketContact').value]
    ];
    if(places.length===0&&asset&&asset.value) rows.push([L.labels.asset,asset.options[asset.selectedIndex].text]);
    var n=(document.getElementById('ticketPhotos').files||[]).length;
    if(n) rows.push([L.photosCount.replace('{count}',n),'']);
    document.getElementById('ticketReview').innerHTML=rows.map(function(r){
      return '<div class="kv"><div class="k">'+esc(r[0])+'</div><div class="v" style="white-space:pre-wrap">'+esc(r[1])+'</div></div>';
    }).join('');
  }
  function showStep(n){
    step=n; maxReached=Math.max(maxReached,n);
    panels.forEach(function(p){p.hidden=parseInt(p.dataset.stepPanel,10)!==n;});
    stepBtns.forEach(function(b){
      var num=parseInt(b.dataset.gotoStep,10);
      b.classList.toggle('is-active',num===n);
      b.classList.toggle('is-complete',num<n||num<maxReached&&num!==n);
      b.classList.toggle('is-locked',num>maxReached);
    });
    document.getElementById('ticketWizardProgressText').textContent=
      L.progress.replace('{step}',n).replace('{total}','4');
    document.getElementById('ticketWizardProgressBar').style.width=(n*25)+'%';
    prev.hidden=n===1; next.hidden=n===4; submit.hidden=n!==4;
    if(n===4){renderReview();checkDuplicates();}
    var panel=form.querySelector('[data-step-panel="'+n+'"]'); if(panel) panel.focus({preventScroll:true});
  }
  var advancing=false;
  function advanceTo(n){
    if(advancing) return;
    if(n<step){showStep(n);return;}
    for(var i=step;i<n;i++){
      if(!validateStep(i)){showStep(i);validateStep(i);return;}
    }
    if(n===4){
      // فحص بلاغ مفتوح مشابه قبل المراجعة: التحذير والتأكيد
      // بخطوة التفاصيل، ولا تقدم للمراجعة قبل التأكيد
      advancing=true;
      checkDuplicates().then(function(){
        advancing=false;
        if(dupTickets.length&&!document.getElementById('ticketDupConfirm').checked){
          showStep(3);
          warn.textContent=L.dupConfirmRequired; warn.hidden=false;
          document.getElementById('ticketDupConfirm').focus();
          return;
        }
        showStep(4);
      });
      return;
    }
    showStep(n);
  }
  next.addEventListener('click',function(){advanceTo(Math.min(4,step+1));});
  prev.addEventListener('click',function(){showStep(Math.max(1,step-1));});
  stepBtns.forEach(function(b){b.addEventListener('click',function(){
    var n=parseInt(b.dataset.gotoStep,10);
    if(n<=maxReached) advanceTo(n);
  });});
  form.querySelectorAll('[data-review-goto]').forEach(function(b){
    b.addEventListener('click',function(){showStep(parseInt(b.dataset.reviewGoto,10));});
  });
  form.addEventListener('keydown',function(e){
    if(e.key==='Enter'&&step<4&&e.target.tagName!=='TEXTAREA'&&e.target.type!=='search'&&e.target.type!=='file'){e.preventDefault();next.click();}
  });
  form.addEventListener('submit',function(e){
    for(var n=1;n<=3;n++){ if(!validateStep(n)){e.preventDefault();showStep(n);validateStep(n);return;} }
    // تحذير التكرار لا يمنع الإنشاء: يكفي تأكيد المراجعة
    if(dupTickets.length&&!document.getElementById('ticketDupConfirm').checked){
      e.preventDefault(); showStep(3);
      warn.textContent=L.dupConfirmRequired; warn.hidden=false;
      document.getElementById('ticketDupConfirm').focus();
    }
  });

  // تحذير تكرار: تذاكر مفتوحة لنفس الأماكن ونفس القسم/عنوان مشابه (غير مانع)
  var dupTickets=[], dupSignature='', dupTimer=null;
  function renderDupWarning(){
    var boxes=form.querySelectorAll('.ticket-dup-warning');
    var wrap=document.getElementById('ticketDupConfirmWrap');
    if(!dupTickets.length){
      boxes.forEach(function(b){b.hidden=true;b.innerHTML='';});
      wrap.hidden=true;
      return;
    }
    var html='<div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle"></i> '+esc(L.dupTitle)+'</div>'
      +'<div class="small mb-2">'+esc(L.dupHelp)+'</div><ul class="mb-0">';
    dupTickets.forEach(function(d){
      html+='<li><a href="'+esc(d.url)+'" target="_blank" rel="noopener" class="fw-bold">'
        +esc(d.ticket_no)+' — '+esc(d.subject)+'</a>'
        +(d.places&&d.places.length?' <span class="text-muted">('+esc(d.places.join('، '))+')</span>':'')
        +' <span class="text-muted small">'+esc(d.team)+' · '+esc(d.created_at)+'</span></li>';
    });
    html+='</ul>';
    boxes.forEach(function(b){b.innerHTML=html;b.hidden=false;});
    wrap.hidden=false;
  }
  function checkDuplicates(){
    var places=selectedPlaces();
    if(!places.length||!form.dataset.duplicatesUrl){dupTickets=[];dupSignature='';renderDupWarning();return Promise.resolve(dupTickets);}
    var team=checked('team');
    var body=new FormData();
    var csrf=form.querySelector('input[name="csrf_token"]');
    if(csrf) body.append('csrf_token',csrf.value);
    places.forEach(function(p){body.append(p.type==='lab'?'lab_ids[]':(p.type==='classroom'?'classroom_ids[]':'warehouse_office_ids[]'),p.id);});
    body.append('team',team?team.value:'');
    body.append('subject',subject.value);
    return fetch(form.dataset.duplicatesUrl,{method:'POST',body:body,credentials:'same-origin'})
      .then(function(r){return r.ok?r.json():null;})
      .then(function(data){
        if(!data||!data.ok) return dupTickets; // فشل الفحص لا يمنع الإنشاء
        var list=Array.isArray(data.duplicates)?data.duplicates:[];
        var signature=list.map(function(d){return d.id;}).join(',');
        if(signature!==dupSignature){
          dupSignature=signature;
          document.getElementById('ticketDupConfirm').checked=false;
        }
        dupTickets=list;
        renderDupWarning();
        return dupTickets;
      })
      .catch(function(){return dupTickets;});
  }
  function scheduleDupCheck(){
    clearTimeout(dupTimer);
    dupTimer=setTimeout(checkDuplicates,600);
  }
  form.querySelectorAll('input[name="team"]').forEach(function(r){r.addEventListener('change',scheduleDupCheck);});
  subject.addEventListener('input',scheduleDupCheck);

  // مسودة محلية (بدون ملفات) — تُمسح من صفحة القائمة بعد نجاح الحفظ
  var KEY='uj_ticket_wizard_draft_v1';
  function saveDraft(){
    var d={place_type:placeType.value,subject:subject.value,subjectTouched:subjectTouched,
      description:document.getElementById('ticketDescription').value,
      contact:document.getElementById('ticketContact').value,
      lab_ids:[],classroom_ids:[],warehouse_office_ids:[]};
    selectedPlaces().forEach(function(p){d[p.type==='lab'?'lab_ids':(p.type==='classroom'?'classroom_ids':'warehouse_office_ids')].push(p.id);});
    ['team','priority'].forEach(function(name){var r=checked(name);d[name]=r?r.value:'';});
    var asset=document.getElementById('assetSelect'); d.asset_id=asset?asset.value:'';
    var reqFor=document.getElementById('requestedForSelect'); d.requested_for=reqFor?reqFor.value:'';
    var assigned=document.getElementById('assignedToSelect'); d.assigned_to=assigned?assigned.value:'';
    try{localStorage.setItem(KEY,JSON.stringify(d));}catch(e){}
  }
  form.addEventListener('input',saveDraft); form.addEventListener('change',saveDraft);
  var draftRestored=false;
  if(form.dataset.prefilled!=='1'){
    try{
      var raw=localStorage.getItem(KEY);
      if(raw){
        var d=JSON.parse(raw);
        placeType.value=(d.place_type==='warehouses_offices'?'warehouse':(d.place_type||'general'));
        ['team','priority'].forEach(function(name){
          if(!d[name])return;
          var r=form.querySelector('input[name="'+name+'"][value="'+CSS.escape(d[name])+'"]');
          if(r)r.checked=true;
        });
        // أماكن متعددة، مع قراءة مسودة قديمة فيها lab_id/classroom_id مفرد
        var draftLabs=Array.isArray(d.lab_ids)?d.lab_ids:(d.lab_id?[d.lab_id]:[]);
        var draftRooms=Array.isArray(d.classroom_ids)?d.classroom_ids:(d.classroom_id?[d.classroom_id]:[]);
        draftLabs.forEach(function(id){
          var r=form.querySelector('input[name="lab_ids[]"][value="'+CSS.escape(String(id))+'"]');
          if(r)r.checked=true;
        });
        draftRooms.forEach(function(id){
          var r=form.querySelector('input[name="classroom_ids[]"][value="'+CSS.escape(String(id))+'"]');
          if(r)r.checked=true;
        });
        (Array.isArray(d.warehouse_office_ids)?d.warehouse_office_ids:[]).forEach(function(id){
          var r=form.querySelector('input[name="warehouse_office_ids[]"][value="'+CSS.escape(String(id))+'"]');
          if(r)r.checked=true;
        });
        subject.value=d.subject||''; subjectTouched=!!d.subjectTouched;
        document.getElementById('ticketDescription').value=d.description||'';
        document.getElementById('ticketContact').value=d.contact||'';
        var asset=document.getElementById('assetSelect'); if(asset&&d.asset_id)asset.value=d.asset_id;
        var reqFor=document.getElementById('requestedForSelect'); if(reqFor&&d.requested_for)reqFor.value=d.requested_for;
        var assigned=document.getElementById('assignedToSelect'); if(assigned&&d.assigned_to)assigned.value=d.assigned_to;
        document.getElementById('ticketDraftNotice').hidden=false;
        draftRestored=true;
      }
    }catch(e){}
  }
  document.getElementById('ticketDraftDiscard').addEventListener('click',function(){
    try{localStorage.removeItem(KEY);}catch(e){}
    document.getElementById('ticketDraftNotice').hidden=true;
    form.querySelectorAll('input[name="team"]').forEach(function(r,i){r.checked=i===0;});
    var priRadios=form.querySelectorAll('input[name="priority"]'), hasMedium=false;
    priRadios.forEach(function(r){if(r.value==='Medium')hasMedium=true;});
    priRadios.forEach(function(r,i){r.checked=hasMedium?r.value==='Medium':i===0;});
    form.querySelectorAll('input[name="lab_ids[]"],input[name="classroom_ids[]"],input[name="warehouse_office_ids[]"]').forEach(function(r){r.checked=false;});
    var asset=document.getElementById('assetSelect'); if(asset)asset.value='';
    subject.value=''; subjectTouched=false;
    document.getElementById('ticketDescription').value='';
    document.getElementById('ticketContact').value='';
    document.getElementById('ticketPhotos').value='';
    thumbs.innerHTML=''; document.getElementById('ticketPhotoErr').textContent='';
    form.querySelectorAll('.ticket-place-search').forEach(function(input){
      input.value=''; input.dispatchEvent(new Event('input'));
    });
    ['requestedForSelect','assignedToSelect'].forEach(function(id){
      var sel=document.getElementById(id); if(sel)sel.value='';
    });
    placeType.value='general';
    form.querySelectorAll('[data-ticket-template]').forEach(function(chip){
      chip.classList.remove('is-active'); chip.setAttribute('aria-pressed','false');
    });
    var applied=document.getElementById('ticketTemplateApplied');
    if(applied) applied.hidden=true;
    dupTickets=[]; dupSignature=''; renderDupWarning();
    document.getElementById('ticketDupConfirm').checked=false;
    warn.hidden=true;
    maxReached=1;
    filterTemplatesByDepartment();
    refreshPlace(); showStep(1);
  });
  filterTemplatesByDepartment();
  refreshPlace();
  // تعبئة مسبقة: لا تستعيد مسودة قديمة فوقها، بل احفظ حالتها الحالية مسودةً
  // حتى تبقى بعد التحديث أو تجاوز post_max. والمستعادة تُحفظ بعد إلغاء الأصل إن وجدت أماكن.
  if(form.dataset.prefilled==='1'||draftRestored) saveDraft();
  showStep(step); scheduleDupCheck();
})();
</script>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
