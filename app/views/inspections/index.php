<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$tours         = $data['tours'] ?? [];
$stats         = $data['stats'] ?? ['tours' => 0, 'in_progress' => 0, 'completed' => 0,
                                    'places' => 0, 'bad' => 0, 'tickets' => 0];
$filters       = $data['filters'] ?? [];
$supervisors   = $data['supervisors'] ?? [];
$filterCampuses = $data['filter_campuses'] ?? [];
$startOptions  = $data['start_options'] ?? ['classroom' => [], 'lab' => [], 'both' => [], 'warehouses_offices' => []];
$canStartLab       = !empty($data['can_start_lab']);
$canStartClassroom = !empty($data['can_start_classroom']);
$canStartWo        = !empty($data['can_start_warehouses_offices']);
$canStart = $canStartLab || $canStartClassroom || $canStartWo;
$initialStartType = $canStartClassroom ? 'classroom' : ($canStartLab ? 'lab' : 'warehouses_offices');
$initialCampuses = array_keys($startOptions[$initialStartType] ?? []);
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-clipboard2-check text-primary"></i> <?= t('inspections_title') ?></h1>
      <div class="page-sub"><?= t('inspections_subtitle') ?></div>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('inspections_msg'); flash('inspections_warn'); } ?>

  <div class="row g-3 mb-4">
    <?php foreach ([
        ['inspections_kpi_tours', $stats['tours'], 'bi-clipboard2-check', 'text-primary'],
        ['inspections_kpi_in_progress', $stats['in_progress'], 'bi-hourglass-split', 'text-warning'],
        ['inspections_kpi_completed', $stats['completed'], 'bi-check2-circle', 'text-success'],
        ['inspections_kpi_bad', $stats['bad'], 'bi-tools', 'text-danger'],
    ] as [$key, $val, $icon, $cls]): ?>
      <div class="col-6 col-lg-3">
        <div class="cardx p-3 d-flex flex-row align-items-center justify-content-between h-100">
          <div>
            <div class="small fw-bold <?= $cls ?> mb-1"><?= t($key) ?></div>
            <div class="h2 fw-bold mb-0" dir="ltr"><?= (int)$val ?></div>
            <?php if ($key === 'inspections_kpi_tours'): ?>
              <div class="small text-muted"><?= t('inspections_kpi_places', ['count' => (int)$stats['places']]) ?></div>
            <?php elseif ($key === 'inspections_kpi_bad'): ?>
              <div class="small text-muted"><?= t('inspections_kpi_tickets', ['count' => (int)$stats['tickets']]) ?></div>
            <?php endif; ?>
          </div>
          <i class="bi <?= $icon ?> fs-1 <?= $cls ?> opacity-50"></i>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($canStart): ?>
  <div class="cardx p-3 mb-4">
    <h5 class="fw-bold mb-1"><i class="bi bi-play-circle text-primary"></i> <?= t('inspections_start_title') ?></h5>
    <p class="small text-muted mb-3">
      <?= t('inspections_start_hint', ['name' => $h($data['current_user_name'] ?? '')]) ?>
    </p>
    <div class="alert alert-warning mb-3" id="insp-no-campuses" <?= empty($initialCampuses) ? '' : 'hidden' ?>>
      <?= t('inspections_no_campuses') ?>
    </div>
    <form method="POST" action="<?= url('inspections/create') ?>">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <div class="row g-3">
        <div class="col-12 col-md-3">
          <label class="form-label fw-bold" for="insp-type"><?= t('inspections_type') ?></label>
          <select class="form-select form-select-lg" id="insp-type" name="place_type" required>
            <?php if ($canStartClassroom): ?>
              <option value="classroom"><?= t('inspections_type_classroom') ?></option>
            <?php endif; ?>
            <?php if ($canStartLab): ?>
              <option value="lab"><?= t('inspections_type_lab') ?></option>
            <?php endif; ?>
            <?php if ($canStartClassroom && $canStartLab): ?>
              <option value="both"><?= t('inspections_type_both') ?></option>
            <?php endif; ?>
            <?php if ($canStartWo): ?>
              <option value="warehouses_offices"><?= t('inspections_type_warehouses_offices') ?></option>
            <?php endif; ?>
          </select>
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label fw-bold" for="insp-campus"><?= t('inspections_campus') ?></label>
          <select class="form-select form-select-lg" id="insp-campus" name="campus" required
                  <?= empty($initialCampuses) ? 'disabled' : '' ?>>
            <option value=""><?= t('inspections_choose_campus') ?></option>
            <?php foreach ($initialCampuses as $campus): ?>
              <option value="<?= $h($campus) ?>"><?= $h($campus) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-3">
          <label class="form-label fw-bold" for="insp-building"><?= t('inspections_building') ?></label>
          <select class="form-select form-select-lg" id="insp-building" name="building" disabled>
            <option value=""><?= t('inspections_building_placeholder') ?></option>
          </select>
          <div class="form-text"><?= t('inspections_building_hint') ?></div>
        </div>
        <div class="col-6 col-md-3">
          <label class="form-label fw-bold" for="insp-date"><?= t('inspections_date') ?></label>
          <input type="date" class="form-control form-control-lg" id="insp-date" name="tour_date"
                 value="<?= $h($data['today'] ?? date('Y-m-d')) ?>" required>
        </div>
        <div class="col-12 col-md-6">
          <label class="form-label fw-bold" for="insp-coordinator"><?= t('inspections_coordinator') ?></label>
          <input type="text" class="form-control form-control-lg" id="insp-coordinator" name="coordinator_name"
                 placeholder="<?= $h(t('inspections_coordinator_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-6 d-flex align-items-end">
          <button type="submit" class="btn btn-primary btn-lg w-100" id="insp-start-submit"
                  <?= empty($initialCampuses) ? 'disabled' : '' ?>>
            <i class="bi bi-clipboard2-check"></i> <?= t('inspections_start') ?>
          </button>
        </div>
      </div>
    </form>
  </div>
  <script type="application/json" id="insp-start-options"><?= json_encode($startOptions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
  <script>
  (function () {
    var typeSelect = document.getElementById('insp-type');
    var campusSelect = document.getElementById('insp-campus');
    var buildingSelect = document.getElementById('insp-building');
    var submitButton = document.getElementById('insp-start-submit');
    var noCampuses = document.getElementById('insp-no-campuses');
    var optionsNode = document.getElementById('insp-start-options');
    if (!typeSelect || !campusSelect || !buildingSelect || !optionsNode) return;

    var startOptions = {};
    try { startOptions = JSON.parse(optionsNode.textContent || '{}'); } catch (e) { startOptions = {}; }
    var chooseCampusLabel = <?= json_encode(t('inspections_choose_campus'), JSON_UNESCAPED_UNICODE) ?>;
    var allBuildingsLabel = <?= json_encode(t('inspections_building_placeholder'), JSON_UNESCAPED_UNICODE) ?>;

    function campusesForType() {
      return startOptions[typeSelect.value] || {};
    }

    function addOption(select, value, label) {
      var option = document.createElement('option');
      option.value = value;
      option.textContent = label;
      select.appendChild(option);
    }

    function populateBuildings() {
      var previousBuilding = buildingSelect.value;
      var buildings = campusesForType()[campusSelect.value] || [];
      buildingSelect.innerHTML = '';
      addOption(buildingSelect, '', allBuildingsLabel);
      buildings.forEach(function (building) {
        addOption(buildingSelect, building, building);
      });
      buildingSelect.value = buildings.indexOf(previousBuilding) !== -1 ? previousBuilding : '';
      buildingSelect.disabled = !campusSelect.value || buildings.length === 0;
    }

    function populateCampuses() {
      var previousCampus = campusSelect.value;
      var campuses = Object.keys(campusesForType());
      campusSelect.innerHTML = '';
      addOption(campusSelect, '', chooseCampusLabel);
      campuses.forEach(function (campus) {
        addOption(campusSelect, campus, campus);
      });
      campusSelect.value = campuses.indexOf(previousCampus) !== -1 ? previousCampus : '';
      campusSelect.disabled = campuses.length === 0;
      if (submitButton) submitButton.disabled = campuses.length === 0;
      if (noCampuses) noCampuses.hidden = campuses.length !== 0;
      populateBuildings();
    }

    typeSelect.addEventListener('change', populateCampuses);
    campusSelect.addEventListener('change', populateBuildings);
    populateCampuses();
  })();
  </script>
  <?php endif; ?>

  <div class="cardx p-3 mb-4 no-print">
    <form method="GET" action="<?= url('inspections/index') ?>">

      <div class="row g-3 align-items-end">
        <div class="col-12 col-md-2">
          <label class="form-label fw-bold" for="f-supervisor"><?= t('inspections_employee') ?></label>
          <select class="form-select" id="f-supervisor" name="supervisor_id">
            <option value="0"><?= t('inspections_all_employees') ?></option>
            <?php foreach ($supervisors as $supervisor): ?>
              <option value="<?= (int)$supervisor->supervisor_id ?>"
                <?= (int)($filters['supervisor_id'] ?? 0) === (int)$supervisor->supervisor_id ? 'selected' : '' ?>>
                <?= $h($supervisor->supervisor_name) ?> (<?= (int)$supervisor->tours_count ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="f-from"><?= t('inspections_date_from') ?></label>
          <input type="date" class="form-control" id="f-from" name="date_from" value="<?= $h($filters['date_from'] ?? '') ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="f-to"><?= t('inspections_date_to') ?></label>
          <input type="date" class="form-control" id="f-to" name="date_to" value="<?= $h($filters['date_to'] ?? '') ?>">
        </div>
        <div class="col-12 col-md-2">
          <label class="form-label fw-bold" for="f-campus"><?= t('inspections_campus') ?></label>
          <select class="form-select" id="f-campus" name="campus">
            <option value=""><?= t('inspections_all_campuses') ?></option>
            <?php foreach ($filterCampuses as $campus): ?>
              <option value="<?= $h($campus) ?>" <?= ($filters['campus'] ?? '') === $campus ? 'selected' : '' ?>>
                <?= $h($campus) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="f-status"><?= t('inspections_status') ?></label>
          <select class="form-select" id="f-status" name="status">
            <option value=""><?= t('inspections_all_statuses') ?></option>
            <option value="in_progress" <?= ($filters['status'] ?? '') === 'in_progress' ? 'selected' : '' ?>>
              <?= t('inspections_status_in_progress') ?>
            </option>
            <option value="completed" <?= ($filters['status'] ?? '') === 'completed' ? 'selected' : '' ?>>
              <?= t('inspections_status_completed') ?>
            </option>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="f-type"><?= t('inspections_type') ?></label>
          <select class="form-select" id="f-type" name="place_type">
            <option value=""><?= t('inspections_all_types') ?></option>
            <?php foreach (['classroom', 'lab', 'both', 'warehouses_offices'] as $type): ?>
              <option value="<?= $type ?>" <?= ($filters['place_type'] ?? '') === $type ? 'selected' : '' ?>>
                <?= t('inspections_type_' . $type) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 d-flex gap-2">
          <button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> <?= t('inspections_apply') ?></button>
          <a href="<?= url('inspections/index') ?>" class="btn btn-light border"><?= t('inspections_clear') ?></a>
        </div>
      </div>
    </form>
  </div>

  <h5 class="fw-bold mb-3"><?= t('inspections_history') ?></h5>
  <?php if (empty($tours)): ?>
    <div class="cardx p-5 text-center text-muted">
      <i class="bi bi-clipboard2-check fs-1 d-block mb-2 opacity-50"></i>
      <?= t('inspections_empty') ?>
    </div>
  <?php else: ?>
    <div class="row g-3">
      <?php foreach ($tours as $tour):
        $total = (int)$tour->items_total;
        $checked = (int)$tour->items_checked;
        $pct = $total > 0 ? (int)round($checked * 100 / $total) : 0;
        $completed = (string)$tour->status === 'completed';
      ?>
      <div class="col-12 col-md-6 col-xl-4">
        <div class="cardx p-3 h-100 d-flex flex-column">
          <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
            <div class="fw-bold">
              <?= $h($tour->campus) ?><?= trim((string)$tour->building) !== '' ? ' — ' . $h($tour->building) : '' ?>
            </div>
            <span class="badge <?= $completed ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> border text-nowrap">
              <?= t('inspections_status_' . ($completed ? 'completed' : 'in_progress')) ?>
            </span>
          </div>
          <div class="small text-muted mb-1">
            <i class="bi bi-person"></i> <?= t('inspections_supervisor') ?>: <?= $h($tour->supervisor_name) ?>
          </div>
          <div class="small text-muted mb-1">
            <i class="bi bi-calendar3"></i> <?= $h($tour->tour_date) ?>
            · <?= t('inspections_type_' . (string)$tour->place_type) ?>
            · <?= t('inspections_places_count', ['count' => (int)$tour->places_count]) ?>
          </div>
          <?php if (trim((string)($tour->coordinator_name ?? '')) !== ''): ?>
            <div class="small text-muted mb-1">
              <i class="bi bi-person-check"></i> <?= t('inspections_coordinator') ?>: <?= $h($tour->coordinator_name) ?>
              <?php if (!empty($tour->coordinator_approved)): ?>
                <span class="badge bg-success-subtle text-success border"><?= t('inspections_coordinator_approved_badge') ?></span>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <div class="small mb-2">
            <?= t('inspections_checked_of', ['checked' => $checked, 'total' => $total]) ?>
            <?php if ((int)$tour->items_bad > 0): ?>
              · <span class="text-danger fw-bold"><?= t('inspections_bad_count', ['count' => (int)$tour->items_bad]) ?></span>
            <?php endif; ?>
            <?php if ((int)$tour->tickets_count > 0): ?>
              · <span class="text-primary"><?= t('inspections_tickets_count', ['count' => (int)$tour->tickets_count]) ?></span>
            <?php endif; ?>
          </div>
          <div class="progress mb-3" style="height:10px">
            <div class="progress-bar <?= $pct >= 100 ? 'bg-success' : 'bg-primary' ?>" role="progressbar"
                 style="width:<?= $pct ?>%" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"></div>
          </div>
          <a href="<?= url('inspections/show', ['id' => (int)$tour->id]) ?>" class="btn btn-outline-primary mt-auto">
            <i class="bi bi-eye"></i> <?= t('inspections_open') ?>
          </a>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
