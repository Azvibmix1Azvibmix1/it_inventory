<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$report    = $data['report'] ?? null;
$isEdit    = !empty($report);
$photos    = $data['photos'] ?? [];
$campuses  = $data['campuses'] ?? [];
$labs      = $data['labs'] ?? [];
$users     = $data['users'] ?? [];
$types     = $data['types'] ?? [];
$templates = $data['templates'] ?? [];

$field = function ($name, $default = '') use ($report) {
    if (!$report) {
        return $default;
    }
    $value = is_array($report) ? ($report[$name] ?? null) : ($report->$name ?? null);
    return ($value === null || $value === '') ? $default : $value;
};

$selectedCampuses = $field('campuses_list', []);
$selectedCampuses = is_array($selectedCampuses) ? array_map('strval', $selectedCampuses) : [];
$campusNames      = array_map('strval', (array)$campuses);
$extraCampuses    = array_values(array_diff($selectedCampuses, $campusNames));

// المعامل المسجلة مجمعة بالمقر + لقطة المحفوظة بالتقرير (للتحديد المسبق عند التعديل)
$selectedLabs = $field('selected_labs_list', []);
$selectedLabs = is_array($selectedLabs) ? $selectedLabs : [];
$selectedLabIds = [];
foreach ($selectedLabs as $snapshotLab) {
    $snapshotLab = (array)$snapshotLab;
    if ((int)($snapshotLab['id'] ?? 0) > 0) {
        $selectedLabIds[] = (int)$snapshotLab['id'];
    }
}
$labsByCampus = [];
$knownLabIds = [];
foreach ((array)$labs as $lab) {
    $lab = (array)$lab;
    $labId = (int)($lab['id'] ?? 0);
    $labName = trim((string)($lab['name'] ?? ''));
    if ($labId <= 0 || $labName === '') {
        continue;
    }
    $knownLabIds[] = $labId;
    $labsByCampus[trim((string)($lab['campus'] ?? ''))][] = [
        'id' => $labId,
        'name' => $labName,
        'campus' => trim((string)($lab['campus'] ?? '')),
        'devices_total' => max(0, (int)($lab['devices_total'] ?? 0)),
        'missing' => false,
    ];
}
// معمل محفوظ بالتقرير ولم يعد موجوداً: يظهر من اللقطة حتى لا يضيع عند الحفظ
foreach ($selectedLabs as $snapshotLab) {
    $snapshotLab = (array)$snapshotLab;
    $snapshotId = (int)($snapshotLab['id'] ?? 0);
    $snapshotName = trim((string)($snapshotLab['name'] ?? ''));
    if ($snapshotId <= 0 || $snapshotName === '' || in_array($snapshotId, $knownLabIds, true)) {
        continue;
    }
    $snapshotCampus = trim((string)($snapshotLab['campus'] ?? ''));
    $labsByCampus[$snapshotCampus][] = [
        'id' => $snapshotId,
        'name' => $snapshotName,
        'campus' => $snapshotCampus,
        'devices_total' => max(0, (int)($snapshotLab['devices_total'] ?? 0)),
        'missing' => true,
    ];
}

$teamList  = $field('team_list', []);
$teamList  = is_array($teamList) ? array_map('strval', $teamList) : [];
$userNames = [];
foreach ((array)$users as $u) {
    $uArr = (array)$u;
    $userNames[] = (string)($uArr['name'] ?? '');
}
$extraTeam = array_values(array_diff($teamList, $userNames));
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
  <h4 class="fw-bold mb-0">
    <i class="bi bi-file-earmark-text text-primary ms-1"></i>
    <?= $isEdit ? t('official_edit_title') : t('official_create') ?>
  </h4>
  <a href="index.php?page=reports/official" class="btn btn-light border" style="border-radius: 12px;">
    <i class="bi bi-arrow-right me-1"></i> <?= t('official_back') ?>
  </a>
</div>

<?php if (function_exists('flash')) { flash('official_msg'); flash('access_denied'); } ?>

<form method="POST" action="index.php?page=reports/official_save" enctype="multipart/form-data">
  <?= function_exists('csrf_field') ? csrf_field() : '' ?>
  <input type="hidden" name="id" value="<?= (int)$field('id', 0) ?>">

  <!-- البيانات الأساسية -->
  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-info-circle text-primary ms-1"></i> <?= t('official_section_basic') ?></h5>
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialType"><?= t('official_type') ?></label>
        <select name="type" id="officialType" class="form-select">
          <?php foreach ($types as $typeKey => $typeLangKey): ?>
            <option value="<?= h($typeKey) ?>" <?= ((string)$field('type', 'software') === (string)$typeKey) ? 'selected' : '' ?>>
              <?= h(t($typeLangKey)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-md-8">
        <label class="form-label small fw-bold" for="officialSubject"><?= t('official_subject') ?> <span class="text-danger">*</span></label>
        <input type="text" name="subject" id="officialSubject" class="form-control" required
               placeholder="<?= h(t('official_subject_placeholder')) ?>"
               value="<?= h($field('subject')) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialSemester"><?= t('official_semester') ?></label>
        <input type="text" name="semester" id="officialSemester" class="form-control"
               placeholder="<?= h(t('official_semester_placeholder')) ?>"
               value="<?= h($field('semester')) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialDateFrom"><?= t('reports_date_from') ?></label>
        <input type="date" name="date_from" id="officialDateFrom" class="form-control" value="<?= h($field('date_from')) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label small fw-bold" for="officialDateTo"><?= t('reports_date_to') ?></label>
        <input type="date" name="date_to" id="officialDateTo" class="form-control" value="<?= h($field('date_to')) ?>">
      </div>

      <div class="col-12">
        <label class="form-label small fw-bold" for="officialOrgLine"><?= t('official_org_line') ?></label>
        <input type="text" name="org_line" id="officialOrgLine" class="form-control"
               value="<?= h($field('org_line', 'إدارة المعامل والوسائل التعليمية')) ?>">
      </div>
    </div>
  </div>

  <!-- نطاق العمل -->
  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-geo-alt text-primary ms-1"></i> <?= t('official_section_scope') ?></h5>

    <label class="form-label small fw-bold"><?= t('official_campuses') ?></label>
    <?php if (empty($campusNames)): ?>
      <div class="text-muted small mb-3"><?= t('official_no_campuses') ?></div>
    <?php else: ?>
      <div class="row g-2 mb-3" style="max-height: 180px; overflow-y: auto;">
        <?php foreach ($campusNames as $index => $campusName): ?>
          <div class="col-md-4 col-sm-6">
            <div class="form-check">
              <input class="form-check-input campus-check" type="checkbox" name="campuses[]"
                     id="campusCheck<?= (int)$index ?>" value="<?= h($campusName) ?>"
                     <?= in_array($campusName, $selectedCampuses, true) ? 'checked' : '' ?>>
              <label class="form-check-label" for="campusCheck<?= (int)$index ?>"><?= h($campusName) ?></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="row g-3">
      <div class="col-12">
        <label class="form-label small fw-bold" for="officialCampusesExtra"><?= t('official_campuses_extra') ?></label>
        <input type="text" name="campuses_extra" id="officialCampusesExtra" class="form-control"
               placeholder="<?= h(t('official_campuses_extra_placeholder')) ?>"
               value="<?= h(implode('، ', $extraCampuses)) ?>">
      </div>

      <div class="col-12">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <label class="form-label small fw-bold mb-0" for="officialLabsSearch"><?= t('official_labs') ?></label>
          <span class="badge bg-primary-subtle text-primary-emphasis" id="officialLabsCount"></span>
        </div>
        <div class="form-text mb-2"><?= t('official_labs_hint') ?></div>
        <?php if (empty($labsByCampus)): ?>
          <div class="text-muted small mb-3"><?= t('official_no_labs') ?></div>
        <?php else: ?>
          <input type="search" id="officialLabsSearch" class="form-control mb-2"
                 placeholder="<?= h(t('official_labs_placeholder')) ?>" autocomplete="off">
          <div id="officialLabsChips" class="d-flex flex-wrap gap-1 mb-2"></div>
          <div id="officialLabsPicker" class="border rounded-3 p-2" style="max-height: 340px; overflow-y: auto;">
            <?php foreach ($labsByCampus as $campusName => $campusLabs): ?>
              <div class="official-lab-campus mb-2" data-campus="<?= h($campusName) ?>">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-1 py-1">
                  <span class="fw-bold small">
                    <i class="bi bi-building text-primary ms-1"></i><?= h($campusName !== '' ? $campusName : '—') ?>
                    <span class="text-muted fw-normal">(<?= count($campusLabs) ?>)</span>
                  </span>
                  <label class="form-check mb-0 small">
                    <input class="form-check-input official-lab-select-all" type="checkbox">
                    <span class="form-check-label"><?= t('official_labs_select_all') ?></span>
                  </label>
                </div>
                <div class="row g-1">
                  <?php foreach ($campusLabs as $lab): ?>
                    <div class="col-md-4 col-sm-6 official-lab-item"
                         data-search="<?= h(mb_strtolower($lab['campus'] . ' ' . $lab['name'])) ?>">
                      <label class="form-check border rounded-3 px-2 py-2 h-100 mb-0">
                        <input class="form-check-input official-lab-check" type="checkbox" name="selected_lab_ids[]"
                               id="officialLab<?= (int)$lab['id'] ?>" value="<?= (int)$lab['id'] ?>"
                               data-name="<?= h($lab['name']) ?>" data-campus="<?= h($lab['campus']) ?>"
                               <?= in_array((int)$lab['id'], $selectedLabIds, true) ? 'checked' : '' ?>>
                        <span class="form-check-label fw-semibold"><?= h($lab['name']) ?></span>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">
                          <?= h(str_replace('{count}', (string)(int)$lab['devices_total'], t('official_lab_devices'))) ?>
                        </span>
                        <?php if (!empty($lab['missing'])): ?>
                          <span class="badge bg-warning-subtle text-warning-emphasis ms-1"><?= t('official_lab_saved_snapshot') ?></span>
                        <?php endif; ?>
                      </label>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
            <div id="officialLabsNoMatch" class="text-muted small text-center py-3" style="display: none;">
              <?= t('official_no_matching_labs') ?>
            </div>
          </div>
        <?php endif; ?>
      </div>

      <div class="col-12">
        <label class="form-label small fw-bold" for="officialWorkDetails"><?= t('official_work_details') ?></label>
        <textarea name="work_details" id="officialWorkDetails" class="form-control" rows="3"
                  placeholder="<?= h(t('official_work_details_placeholder')) ?>"><?= h($field('labs')) ?></textarea>
      </div>
    </div>
  </div>

  <!-- فريق العمل -->
  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-people text-primary ms-1"></i> <?= t('official_section_team') ?></h5>

    <label class="form-label small fw-bold"><?= t('official_team_users') ?></label>
    <?php if (empty($users)): ?>
      <div class="text-muted small mb-3"><?= t('official_no_users') ?></div>
    <?php else: ?>
      <div class="row g-2 mb-3" style="max-height: 200px; overflow-y: auto;">
        <?php foreach ((array)$users as $u): ?>
          <?php $uArr = (array)$u; $userId = (int)($uArr['id'] ?? 0); $userName = (string)($uArr['name'] ?? ''); ?>
          <div class="col-md-4 col-sm-6">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="team_users[]"
                     id="teamUser<?= $userId ?>" value="<?= $userId ?>"
                     <?= in_array($userName, $teamList, true) ? 'checked' : '' ?>>
              <label class="form-check-label" for="teamUser<?= $userId ?>"><?= h($userName) ?></label>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <label class="form-label small fw-bold" for="officialTeamExtra"><?= t('official_team_extra') ?></label>
    <textarea name="team_extra" id="officialTeamExtra" class="form-control" rows="3"
              placeholder="<?= h(t('official_team_extra_placeholder')) ?>"><?= h(implode("\n", $extraTeam)) ?></textarea>
  </div>

  <!-- نص الخطاب -->
  <div class="cardx p-4 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h5 class="fw-bold mb-0"><i class="bi bi-pencil-square text-primary ms-1"></i> <?= t('official_section_body') ?></h5>
      <button type="button" id="officialGenerateBtn" class="btn btn-sm btn-outline-primary" style="border-radius: 10px;">
        <i class="bi bi-magic me-1"></i> <?= t('official_generate') ?>
      </button>
    </div>
    <textarea name="body" id="officialBody" class="form-control" rows="12"
              placeholder="<?= h(t('official_body_placeholder')) ?>"><?= h($field('body')) ?></textarea>
    <div class="form-text"><?= t('official_generate_hint') ?></div>
  </div>

  <!-- الصور المرفقة -->
  <div class="cardx p-4 mb-3">
    <h5 class="fw-bold mb-3"><i class="bi bi-images text-primary ms-1"></i> <?= t('official_section_photos') ?></h5>

    <?php if (!empty($photos)): ?>
      <label class="form-label small fw-bold"><?= t('official_photos_existing') ?></label>
      <div class="row g-3 mb-4">
        <?php foreach ((array)$photos as $photo): ?>
          <?php
            $p = (array)$photo;
            $photoId = (int)($p['id'] ?? 0);
          ?>
          <div class="col-md-3 col-sm-6">
            <div class="border rounded-3 p-2 h-100 existing-photo">
              <img src="<?= h($p['file_path'] ?? '') ?>" alt="<?= h($p['caption'] ?? '') ?>"
                   class="img-fluid rounded mb-2" style="width: 100%; height: 140px; object-fit: cover;">
              <label class="form-label small fw-bold mb-1"><?= t('official_photo_caption') ?></label>
              <input type="text" name="caption[<?= $photoId ?>]" class="form-control form-control-sm mb-2"
                     value="<?= h($p['caption'] ?? '') ?>">
              <div class="d-flex align-items-end gap-2">
                <div class="flex-grow-1">
                  <label class="form-label small fw-bold mb-1"><?= t('official_photo_order') ?></label>
                  <input type="number" name="photo_order[<?= $photoId ?>]" class="form-control form-control-sm"
                         value="<?= (int)($p['sort_order'] ?? 0) ?>">
                </div>
                <div class="form-check mb-1">
                  <input class="form-check-input photo-delete-check" type="checkbox" name="delete_photo[]"
                         id="deletePhoto<?= $photoId ?>" value="<?= $photoId ?>">
                  <label class="form-check-label small text-danger" for="deletePhoto<?= $photoId ?>"><?= t('official_photo_delete') ?></label>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <label class="form-label small fw-bold" for="officialPhotos"><?= t('official_photos_new') ?></label>
    <input type="file" name="photos[]" id="officialPhotos" class="form-control" multiple accept="image/*">
    <div class="form-text mb-2"><?= t('official_photos_hint') ?></div>
    <div id="officialPhotoCaptions" class="row g-2"></div>
  </div>

  <div class="d-flex flex-wrap gap-2 mb-4">
    <button type="submit" class="btn btn-primary" style="border-radius: 12px;">
      <i class="bi bi-check-lg me-1"></i> <?= t('official_save') ?>
    </button>
    <a href="index.php?page=reports/official" class="btn btn-light border" style="border-radius: 12px;">
      <?= t('official_cancel') ?>
    </a>
  </div>
</form>

<script>
(function () {
  var templates = <?= json_encode((object)$templates, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
  var typeSelect = document.getElementById('officialType');
  var bodyInput = document.getElementById('officialBody');

  function fieldValue(id) {
    var el = document.getElementById(id);
    return el ? el.value.trim() : '';
  }

  function selectedLabBoxes() {
    return Array.prototype.slice.call(document.querySelectorAll('.official-lab-check:checked'));
  }

  function campusesValue() {
    var names = [];
    function addName(name) {
      name = (name || '').trim();
      if (name && names.indexOf(name) === -1) {
        names.push(name);
      }
    }
    document.querySelectorAll('.campus-check:checked').forEach(function (box) {
      addName(box.value);
    });
    // مقرات المعامل المختارة تدخل تلقائياً
    selectedLabBoxes().forEach(function (box) {
      addName(box.getAttribute('data-campus'));
    });
    fieldValue('officialCampusesExtra').split(/[,،;؛\n]+/).forEach(addName);
    return names.join('، ');
  }

  // المعامل المختارة مجمعة بالمقر لعنصر {labs} في القالب
  function labsValue() {
    var groups = [];
    var byCampus = {};
    selectedLabBoxes().forEach(function (box) {
      var campus = (box.getAttribute('data-campus') || '').trim();
      if (!byCampus[campus]) {
        byCampus[campus] = [];
        groups.push(campus);
      }
      byCampus[campus].push(box.getAttribute('data-name') || '');
    });
    return groups.map(function (campus) {
      var names = byCampus[campus].join('، ');
      return campus ? campus + ': ' + names : names;
    }).join('؛ ');
  }

  // ---- منتقي المعامل: بحث + تحديد الكل بالمقر + شرائح + تعبئة المقرات ----
  var labsCountLabel = <?= json_encode(t('official_labs_selected'), JSON_UNESCAPED_UNICODE) ?>;

  function syncCampusCheckbox(campus) {
    if (!campus) {
      return;
    }
    var anySelected = selectedLabBoxes().some(function (box) {
      return (box.getAttribute('data-campus') || '') === campus;
    });
    document.querySelectorAll('.campus-check').forEach(function (box) {
      if (box.value === campus) {
        box.checked = anySelected;
      }
    });
  }

  function refreshLabsPicker() {
    var selected = selectedLabBoxes();
    var countEl = document.getElementById('officialLabsCount');
    if (countEl) {
      countEl.textContent = labsCountLabel.replace('{count}', selected.length);
    }
    var chips = document.getElementById('officialLabsChips');
    if (chips) {
      chips.innerHTML = '';
      selected.forEach(function (box) {
        var chip = document.createElement('span');
        chip.className = 'badge bg-primary-subtle text-primary-emphasis d-inline-flex align-items-center gap-1';
        var campus = (box.getAttribute('data-campus') || '').trim();
        chip.textContent = (campus ? campus + ' — ' : '') + (box.getAttribute('data-name') || '');
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'btn-close btn-close-sm';
        remove.setAttribute('aria-label', '×');
        remove.addEventListener('click', function () {
          box.checked = false;
          syncCampusCheckbox(campus);
          refreshLabsPicker();
        });
        chip.appendChild(remove);
        chips.appendChild(chip);
      });
    }
    document.querySelectorAll('.official-lab-campus').forEach(function (group) {
      var visible = Array.prototype.slice.call(
        group.querySelectorAll('.official-lab-item:not([style*="display: none"]) .official-lab-check')
      );
      var all = group.querySelector('.official-lab-select-all');
      if (!all) {
        return;
      }
      var checkedVisible = visible.filter(function (box) { return box.checked; }).length;
      all.checked = visible.length > 0 && checkedVisible === visible.length;
      all.indeterminate = checkedVisible > 0 && checkedVisible < visible.length;
    });
  }

  document.querySelectorAll('.official-lab-check').forEach(function (box) {
    box.addEventListener('change', function () {
      syncCampusCheckbox((box.getAttribute('data-campus') || '').trim());
      refreshLabsPicker();
    });
  });

  document.querySelectorAll('.official-lab-campus').forEach(function (group) {
    var all = group.querySelector('.official-lab-select-all');
    if (!all) {
      return;
    }
    all.addEventListener('change', function () {
      group.querySelectorAll('.official-lab-item:not([style*="display: none"]) .official-lab-check')
        .forEach(function (box) { box.checked = all.checked; });
      syncCampusCheckbox((group.getAttribute('data-campus') || '').trim());
      refreshLabsPicker();
    });
  });

  var labsSearch = document.getElementById('officialLabsSearch');
  if (labsSearch) {
    labsSearch.addEventListener('input', function () {
      var query = labsSearch.value.trim().toLowerCase();
      var anyVisible = false;
      document.querySelectorAll('.official-lab-campus').forEach(function (group) {
        var groupVisible = false;
        group.querySelectorAll('.official-lab-item').forEach(function (item) {
          var match = query === '' || (item.getAttribute('data-search') || '').indexOf(query) !== -1;
          item.style.display = match ? '' : 'none';
          groupVisible = groupVisible || match;
        });
        group.style.display = groupVisible ? '' : 'none';
        anyVisible = anyVisible || groupVisible;
      });
      var noMatch = document.getElementById('officialLabsNoMatch');
      if (noMatch) {
        noMatch.style.display = anyVisible ? 'none' : '';
      }
      refreshLabsPicker();
    });
  }

  // عند فتح التعديل: المقرات تنعكس من المعامل المحددة مسبقاً
  selectedLabBoxes().forEach(function (box) {
    syncCampusCheckbox((box.getAttribute('data-campus') || '').trim());
  });
  refreshLabsPicker();

  function buildFromTemplate() {
    var template = templates[typeSelect.value] || '';
    if (!template) {
      return '';
    }
    var values = {
      '{semester}': fieldValue('officialSemester'),
      '{campuses}': campusesValue(),
      '{labs}': labsValue(),
      '{date_from}': fieldValue('officialDateFrom'),
      '{date_to}': fieldValue('officialDateTo')
    };
    Object.keys(values).forEach(function (placeholder) {
      template = template.split(placeholder).join(values[placeholder]);
    });
    return template;
  }

  document.getElementById('officialGenerateBtn').addEventListener('click', function () {
    if (bodyInput.value.trim() !== '' && !confirm(<?= json_encode(t('official_body_replace_confirm'), JSON_UNESCAPED_UNICODE) ?>)) {
      return;
    }
    bodyInput.value = buildFromTemplate();
    bodyInput.focus();
  });

  typeSelect.addEventListener('change', function () {
    if (bodyInput.value.trim() === '') {
      bodyInput.value = buildFromTemplate();
    }
  });

  // شرح لكل صورة جديدة مختارة، بنفس ترتيب الملفات
  var photoInput = document.getElementById('officialPhotos');
  var captionsBox = document.getElementById('officialPhotoCaptions');
  photoInput.addEventListener('change', function () {
    captionsBox.innerHTML = '';
    Array.prototype.forEach.call(photoInput.files, function (file) {
      var col = document.createElement('div');
      col.className = 'col-md-6';
      var label = document.createElement('label');
      label.className = 'form-label small fw-bold mb-1';
      label.textContent = file.name;
      var input = document.createElement('input');
      input.type = 'text';
      input.name = 'photo_captions[]';
      input.className = 'form-control form-control-sm';
      input.placeholder = <?= json_encode(t('official_photo_caption_placeholder'), JSON_UNESCAPED_UNICODE) ?>;
      col.appendChild(label);
      col.appendChild(input);
      captionsBox.appendChild(col);
    });
  });

  // تعتيم الصورة الحالية عند تعليمها للحذف
  document.querySelectorAll('.photo-delete-check').forEach(function (box) {
    box.addEventListener('change', function () {
      var card = box.closest('.existing-photo');
      if (card) {
        card.style.opacity = box.checked ? '0.45' : '';
      }
    });
  });
})();
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
