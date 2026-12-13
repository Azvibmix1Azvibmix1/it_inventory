<?php
// app/views/tickets/add.php

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$urlRoot   = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
$canAssign = (function_exists('isSuperAdmin') && isSuperAdmin()) || (function_exists('isManager') && isManager());

$selectedReqFor   = (int)($data['requested_for_user_id'] ?? 0);
$selectedAssigned = (int)($data['assigned_to'] ?? 0);
$selectedTeam     = (string)($data['team'] ?? 'IT');
$selectedPriority = (string)($data['priority'] ?? 'Medium');
$selectedAsset    = (int)($data['asset_id'] ?? 0);

$teamOptions = function_exists('ticketDepartmentOptions') ? ticketDepartmentOptions() : [
  'IT'          => t('tickets_team_it_field'),
  'network'     => t('tickets_team_network'),
  'security'    => t('tickets_team_cybersecurity'),
  'electricity' => t('tickets_team_electricity'),
];
if (!isset($teamOptions[$selectedTeam])) {
  // مطابقة غير حساسة لحالة الأحرف، وإلا أول قسم مهيأ
  $matchedTeam = null;
  foreach (array_keys($teamOptions) as $optCode) {
    if (mb_strtolower((string)$optCode) === mb_strtolower($selectedTeam)) { $matchedTeam = (string)$optCode; break; }
  }
  $selectedTeam = $matchedTeam ?? (string)(array_key_first($teamOptions) ?? 'IT');
}

$priorityOptions = [
  'Low'      => t('tickets_priority_low'),
  'Medium'   => t('tickets_priority_medium'),
  'High'     => t('tickets_priority_high'),
  'Critical' => t('tickets_priority_critical'),
];
?>

<div class="page-shell">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-ticket-perforated text-primary ms-2"></i> <?= t('tickets_add_title') ?>
      </h1>
      <div class="page-sub"><?= t('tickets_add_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h($urlRoot . '/index.php?page=tickets/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('tickets_back_to_list') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <!-- بطاقة النموذج -->
  <div class="cardx">
    <div class="card-header d-flex align-items-center gap-2">
      <i class="bi bi-plus-circle text-primary"></i>
      <span><?= t('tickets_data_label') ?></span>
    </div>

    <div class="cardx-body">
      <form action="<?= h($urlRoot . '/index.php?page=tickets/add') ?>" method="post" autocomplete="off">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>

        <div class="row g-3">

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold"><?= t('tickets_request_date') ?></label>
            <input type="text" class="form-control input-soft ltr-input"
                   value="<?= date('Y-m-d H:i') ?>" readonly>
          </div>

          <div class="col-12 col-md-8">
            <label class="form-label fw-bold"><?= t('tickets_contact_info') ?> <span class="text-danger">*</span></label>
            <input type="text"
                   name="contact_info"
                   class="form-control input-soft <?= !empty($data['contact_err']) ? 'is-invalid' : '' ?>"
                   placeholder="<?= t('tickets_contact_placeholder') ?>"
                   value="<?= h($data['contact_info'] ?? '') ?>"
                   required>
            <?php if (!empty($data['contact_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['contact_err']) ?></div>
            <?php else: ?>
              <div class="help"><?= t('tickets_contact_help') ?></div>
            <?php endif; ?>
          </div>

          <?php if ($canAssign && !empty($data['users'])): ?>
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold"><?= t('tickets_open_for_optional') ?></label>
              <select name="requested_for_user_id" class="form-select select-soft">
                <option value=""><?= t('tickets_for_myself') ?></option>
                <?php foreach ($data['users'] as $u): ?>
                  <?php
                    $uid   = (int)($u->id ?? 0);
                    $uname = (string)($u->name ?? ($u->username ?? $u->email ?? ''));
                  ?>
                  <option value="<?= $uid ?>" <?= $selectedReqFor === $uid ? 'selected' : '' ?>>
                    <?= h($uname) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="help"><?= t('tickets_open_for_help') ?></div>
            </div>

            <div class="col-12 col-md-6">
              <label class="form-label fw-bold"><?= t('tickets_assign_optional') ?></label>
              <select name="assigned_to" class="form-select select-soft">
                <option value=""><?= t('tickets_no_assign_now') ?></option>
                <?php foreach ($data['users'] as $u): ?>
                  <?php
                    $uid   = (int)($u->id ?? 0);
                    $uname = (string)($u->name ?? ($u->username ?? $u->email ?? ''));
                  ?>
                  <option value="<?= $uid ?>" <?= $selectedAssigned === $uid ? 'selected' : '' ?>>
                    <?= h($uname) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="help"><?= t('tickets_assign_help') ?></div>
            </div>
          <?php endif; ?>

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold"><?= t('tickets_team_category') ?></label>
            <select name="team" class="form-select select-soft">
              <?php foreach ($teamOptions as $val => $lbl): ?>
                <option value="<?= h($val) ?>" <?= $selectedTeam === $val ? 'selected' : '' ?>>
                  <?= h($lbl) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="help"><?= t('tickets_team_help') ?></div>
          </div>

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold"><?= t('tickets_priority_importance') ?></label>
            <select name="priority" class="form-select select-soft">
              <?php foreach ($priorityOptions as $val => $lbl): ?>
                <option value="<?= h($val) ?>" <?= $selectedPriority === $val ? 'selected' : '' ?>>
                  <?= h($lbl) ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="col-12 col-md-4">
            <label class="form-label fw-bold"><?= t('tickets_related_asset_optional') ?></label>
            <select name="asset_id" class="form-select select-soft">
              <option value=""><?= t('tickets_no_asset_general') ?></option>
              <?php if (!empty($data['assets'])): ?>
                <?php foreach ($data['assets'] as $asset): ?>
                  <?php
                    $aid   = (int)($asset->id ?? 0);
                    $label = trim(($asset->asset_tag ?? '') . ' - ' . ($asset->brand ?? '') . ' ' . ($asset->model ?? ''));
                  ?>
                  <option value="<?= $aid ?>" <?= $selectedAsset === $aid ? 'selected' : '' ?>>
                    <?= h($label) ?>
                  </option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold"><?= t('tickets_subject_label') ?> <span class="text-danger">*</span></label>
            <input type="text"
                   name="subject"
                   class="form-control input-soft <?= !empty($data['subject_err']) ? 'is-invalid' : '' ?>"
                   placeholder="<?= t('tickets_subject_placeholder') ?>"
                   value="<?= h($data['subject'] ?? '') ?>"
                   required>
            <?php if (!empty($data['subject_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['subject_err']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-12">
            <label class="form-label fw-bold"><?= t('tickets_description_label') ?> <span class="text-danger">*</span></label>
            <textarea name="description"
                      class="form-control input-soft <?= !empty($data['description_err']) ? 'is-invalid' : '' ?>"
                      rows="5"
                      placeholder="<?= t('tickets_description_placeholder') ?>"
                      required><?= h($data['description'] ?? '') ?></textarea>
            <?php if (!empty($data['description_err'])): ?>
              <div class="invalid-feedback d-block"><?= h($data['description_err']) ?></div>
            <?php endif; ?>
          </div>

        </div>

        <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-send ms-1"></i> <?= t('tickets_submit') ?>
          </button>
          <a href="<?= h($urlRoot . '/index.php?page=tickets/index') ?>" class="btn btn-light border btn-soft">
            <?= t('tickets_cancel') ?>
          </a>
        </div>

      </form>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>