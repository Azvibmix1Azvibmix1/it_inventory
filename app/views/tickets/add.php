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
$placeType = in_array(($data['place_type'] ?? ''), ['lab','classroom','general'], true) ? (string)$data['place_type'] : 'general';
$selectedLab = (int)($data['lab_id'] ?? 0);
$selectedRoom = (int)($data['classroom_id'] ?? 0);
$startStep = max(1, min(4, (int)($data['start_step'] ?? 1)));
$prefilled = !empty($data['prefilled']);
$labs = is_array($data['labs'] ?? null) ? $data['labs'] : [];
$rooms = is_array($data['classrooms'] ?? null) ? $data['classrooms'] : [];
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
  1 => ['tickets_wizard_step1','bi-exclamation-circle'],
  2 => ['tickets_wizard_step2','bi-geo-alt'],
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
      <a href="<?= h($urlRoot . '/index.php?page=tickets/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('tickets_back_to_list') ?>
      </a>
    </div>
  </div>
  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <form id="ticketWizardForm" action="<?= h($urlRoot . '/index.php?page=tickets/add') ?>" method="post" enctype="multipart/form-data" autocomplete="off"
        data-start-step="<?= $startStep ?>" data-prefilled="<?= $prefilled ? '1' : '0' ?>">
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

    <!-- 1: وش المشكلة؟ -->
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

    <!-- 2: وين؟ -->
    <section class="cardx official-wizard-panel" data-step-panel="2" tabindex="-1" hidden>
      <div class="cardx-body">
        <h2 class="h5 fw-bold mb-3"><?= t('tickets_wizard_step2') ?></h2>
        <?php if (!empty($data['place_err'])): ?><div class="alert alert-danger"><?= h($data['place_err']) ?></div><?php endif; ?>
        <div class="ticket-place-tabs mb-3" role="tablist">
          <button type="button" class="btn btn-outline-primary" data-place-tab="lab"><i class="bi bi-easel2"></i> <?= t('tickets_place_lab') ?></button>
          <button type="button" class="btn btn-outline-primary" data-place-tab="classroom"><i class="bi bi-door-open"></i> <?= t('tickets_place_classroom') ?></button>
          <button type="button" class="btn btn-outline-primary" data-place-tab="general"><i class="bi bi-box-seam"></i> <?= t('tickets_place_general') ?></button>
        </div>
        <div class="alert alert-success py-2" id="placeSelectedBar" hidden>
          <strong><?= t('tickets_place_selected') ?>:</strong> <span id="placeSelectedText"></span>
        </div>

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
                      <input type="radio" name="lab_id" value="<?= (int)$lab->id ?>" data-place-label="<?= h($label) ?>" <?= $selectedLab === (int)$lab->id ? 'checked' : '' ?>>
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
                      <input type="radio" name="classroom_id" value="<?= (int)$room->id ?>" data-place-label="<?= h($label) ?>" <?= $selectedRoom === (int)$room->id ? 'checked' : '' ?>>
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

        <div data-place-pane="general" hidden>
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
            <label class="form-label fw-bold"><?= t('tickets_contact_info') ?> <span class="text-danger">*</span></label>
            <input type="text" name="contact_info" id="ticketContact"
                   class="form-control input-soft <?= !empty($data['contact_err']) ? 'is-invalid' : '' ?>"
                   placeholder="<?= t('tickets_contact_placeholder') ?>" value="<?= h($data['contact_info'] ?? '') ?>" required>
            <?php if (!empty($data['contact_err'])): ?><div class="invalid-feedback d-block"><?= h($data['contact_err']) ?></div>
            <?php else: ?><div class="help"><?= t('tickets_contact_help') ?></div><?php endif; ?>
          </div>
          <div class="col-12 col-md-6">
            <label class="form-label fw-bold"><?= t('tickets_photos_label') ?></label>
            <input type="file" name="files[]" id="ticketPhotos" class="form-control input-soft" accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp" multiple>
            <div class="help"><?= t('tickets_photos_help') ?></div>
            <div class="invalid-feedback d-block" id="ticketPhotoErr"><?= h($data['photo_err'] ?? '') ?></div>
            <div class="ticket-photo-thumbs" id="ticketPhotoThumbs"></div>
          </div>
        </div>
      </div>
    </section>

    <!-- 4: مراجعة -->
    <section class="cardx official-wizard-panel" data-step-panel="4" tabindex="-1" hidden>
      <div class="cardx-body">
        <h2 class="h5 fw-bold mb-3"><?= t('tickets_review_title') ?></h2>
        <div class="ticket-review" id="ticketReview"></div>
        <?php if ($canAssign && !empty($data['users'])): ?>
          <div class="row g-3 mt-1">
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold"><?= t('tickets_open_for_optional') ?></label>
              <select name="requested_for_user_id" class="form-select select-soft">
                <option value=""><?= t('tickets_for_myself') ?></option>
                <?php foreach ($data['users'] as $u): $uid=(int)($u->id??0); ?>
                  <option value="<?= $uid ?>" <?= $selectedReqFor === $uid ? 'selected' : '' ?>><?= h($u->name ?? ($u->username ?? $u->email ?? '')) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="help"><?= t('tickets_open_for_help') ?></div>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-bold"><?= t('tickets_assign_optional') ?></label>
              <select name="assigned_to" class="form-select select-soft">
                <option value=""><?= t('tickets_no_assign_now') ?></option>
                <?php foreach ($data['users'] as $u): $uid=(int)($u->id??0); ?>
                  <option value="<?= $uid ?>" <?= $selectedAssigned === $uid ? 'selected' : '' ?>><?= h($u->name ?? ($u->username ?? $u->email ?? '')) ?></option>
                <?php endforeach; ?>
              </select>
              <div class="help"><?= t('tickets_assign_help') ?></div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <div class="official-wizard-actions mt-3 no-print">
      <a href="<?= h($urlRoot . '/index.php?page=tickets/index') ?>" class="btn btn-light border btn-soft official-wizard-cancel"><?= t('tickets_cancel') ?></a>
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
    photoInvalid:<?= json_encode(t('msg_ticket_photo_invalid', ['file'=>'{file}'])) ?>,
    photoBig:<?= json_encode(t('msg_ticket_photo_too_big', ['file'=>'{file}'])) ?>,
    photoMany:<?= json_encode(t('msg_ticket_photos_too_many')) ?>,
    photosCount:<?= json_encode(t('tickets_review_photos', ['count'=>'{count}'])) ?>,
    subjectSuggest:<?= json_encode(t('tickets_subject_suggest_lab', ['team'=>'{team}','place'=>'{place}'])) ?>,
    labels:{team:<?= json_encode(t('tickets_team_category')) ?>,priority:<?= json_encode(t('tickets_priority_importance')) ?>,
      place:<?= json_encode(t('tickets_review_place')) ?>,subject:<?= json_encode(t('tickets_subject_label')) ?>,
      description:<?= json_encode(t('tickets_description_label')) ?>,contact:<?= json_encode(t('tickets_contact_info')) ?>,
      asset:<?= json_encode(t('tickets_related_asset_optional')) ?>,general:<?= json_encode(t('tickets_place_general')) ?>,
      lab:<?= json_encode(t('tickets_place_lab')) ?>,classroom:<?= json_encode(t('tickets_place_classroom')) ?>}
  };
  var step=parseInt(form.dataset.startStep||'1',10), maxReached=step, subjectTouched=false;
  var panels=form.querySelectorAll('[data-step-panel]'), stepBtns=form.querySelectorAll('[data-goto-step]');
  var prev=document.getElementById('ticketWizardPrev'), next=document.getElementById('ticketWizardNext'),
      submit=document.getElementById('ticketWizardSubmit'), warn=document.getElementById('ticketWizardWarn');
  var placeType=document.getElementById('placeType');
  var subject=document.getElementById('ticketSubject');
  if(subject.value.trim()!=='') subjectTouched=true;
  subject.addEventListener('input',function(){subjectTouched=true;});

  function checked(name){return form.querySelector('input[name="'+name+'"]:checked');}
  function placeLabel(){
    var r=placeType.value==='lab'?checked('lab_id'):placeType.value==='classroom'?checked('classroom_id'):null;
    return r?r.dataset.placeLabel:'';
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
    var label=placeLabel(), bar=document.getElementById('placeSelectedBar');
    bar.hidden=!label; document.getElementById('placeSelectedText').textContent=label;
    suggestSubject();
  }
  form.querySelectorAll('[data-place-tab]').forEach(function(b){
    b.addEventListener('click',function(){
      placeType.value=b.dataset.placeTab;
      if(placeType.value!=='lab') form.querySelectorAll('input[name="lab_id"]').forEach(function(r){r.checked=false;});
      if(placeType.value!=='classroom') form.querySelectorAll('input[name="classroom_id"]').forEach(function(r){r.checked=false;});
      refreshPlace(); saveDraft();
    });
  });
  form.querySelectorAll('input[name="lab_id"],input[name="classroom_id"]').forEach(function(r){
    r.addEventListener('change',function(){
      placeType.value=r.name==='lab_id'?'lab':'classroom';
      var other=r.name==='lab_id'?'classroom_id':'lab_id';
      form.querySelectorAll('input[name="'+other+'"]').forEach(function(x){x.checked=false;});
      refreshPlace(); saveDraft();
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
    if(files.length>10) return L.photoMany;
    for(var i=0;i<files.length;i++){
      var f=files[i], ok=['image/jpeg','image/png','image/webp'].indexOf(f.type)>-1 || /\.(jpe?g|png|webp)$/i.test(f.name);
      if(!ok) return L.photoInvalid.replace('{file}',f.name);
      if(f.size>5*1024*1024) return L.photoBig.replace('{file}',f.name);
    }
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

  function validateStep(n){
    warn.hidden=true;
    if(n===2 && placeType.value!=='general' && !placeLabel()){
      warn.textContent=L.placeRequired; warn.hidden=false; return false;
    }
    if(n===3){
      var ok=subject.value.trim()!==''&&document.getElementById('ticketDescription').value.trim()!==''
        &&document.getElementById('ticketContact').value.trim()!=='';
      var err=photoError(); document.getElementById('ticketPhotoErr').textContent=err;
      if(!ok||err){warn.textContent=err||L.required;warn.hidden=false;return false;}
    }
    return true;
  }
  function esc(s){var d=document.createElement('div');d.textContent=s||'';return d.innerHTML;}
  function renderReview(){
    var team=checked('team'), pri=checked('priority');
    var place=placeLabel()||L.labels.general;
    var asset=document.getElementById('assetSelect');
    var rows=[
      [L.labels.team,team?team.dataset.label:''],[L.labels.priority,pri?pri.dataset.label:''],
      [L.labels.place,place],
      [L.labels.subject,subject.value],[L.labels.description,document.getElementById('ticketDescription').value],
      [L.labels.contact,document.getElementById('ticketContact').value]
    ];
    if(placeType.value==='general'&&asset&&asset.value) rows.push([L.labels.asset,asset.options[asset.selectedIndex].text]);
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
    if(n===4) renderReview();
    var panel=form.querySelector('[data-step-panel="'+n+'"]'); if(panel) panel.focus({preventScroll:true});
  }
  next.addEventListener('click',function(){if(validateStep(step)) showStep(Math.min(4,step+1));});
  prev.addEventListener('click',function(){showStep(Math.max(1,step-1));});
  stepBtns.forEach(function(b){b.addEventListener('click',function(){
    var n=parseInt(b.dataset.gotoStep,10);
    if(n<=maxReached&&(n<step||validateStep(step))) showStep(n);
  });});
  form.addEventListener('keydown',function(e){
    if(e.key==='Enter'&&step<4&&e.target.tagName!=='TEXTAREA'&&e.target.type!=='search'&&e.target.type!=='file'){e.preventDefault();next.click();}
  });
  form.addEventListener('submit',function(e){
    for(var n=1;n<=3;n++){ if(!validateStep(n)){e.preventDefault();showStep(n);return;} }
  });

  // مسودة محلية (بدون ملفات) — تُمسح من صفحة القائمة بعد نجاح الحفظ
  var KEY='uj_ticket_wizard_draft_v1';
  function saveDraft(){
    if(form.dataset.prefilled==='1') return;
    var d={place_type:placeType.value,subject:subject.value,subjectTouched:subjectTouched,
      description:document.getElementById('ticketDescription').value,
      contact:document.getElementById('ticketContact').value};
    ['team','priority','lab_id','classroom_id'].forEach(function(name){var r=checked(name);d[name]=r?r.value:'';});
    var asset=document.getElementById('assetSelect'); d.asset_id=asset?asset.value:'';
    try{localStorage.setItem(KEY,JSON.stringify(d));}catch(e){}
  }
  form.addEventListener('input',saveDraft); form.addEventListener('change',saveDraft);
  if(form.dataset.prefilled!=='1'){
    try{
      var raw=localStorage.getItem(KEY);
      if(raw){
        var d=JSON.parse(raw);
        placeType.value=d.place_type||'general';
        ['team','priority','lab_id','classroom_id'].forEach(function(name){
          if(!d[name])return;
          var r=form.querySelector('input[name="'+name+'"][value="'+CSS.escape(d[name])+'"]');
          if(r)r.checked=true;
        });
        subject.value=d.subject||''; subjectTouched=!!d.subjectTouched;
        document.getElementById('ticketDescription').value=d.description||'';
        document.getElementById('ticketContact').value=d.contact||'';
        var asset=document.getElementById('assetSelect'); if(asset&&d.asset_id)asset.value=d.asset_id;
        document.getElementById('ticketDraftNotice').hidden=false;
      }
    }catch(e){}
  }
  document.getElementById('ticketDraftDiscard').addEventListener('click',function(){
    try{localStorage.removeItem(KEY);}catch(e){}
    document.getElementById('ticketDraftNotice').hidden=true;
  });
  refreshPlace(); showStep(step);
})();
</script>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>
