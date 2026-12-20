<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$items = $data['items'] ?? [];
$stats = $data['stats'] ?? ['total' => 0, 'files' => 0, 'size' => 0, 'manual' => 0, 'official' => 0, 'ticket' => 0];
$filters = $data['filters'] ?? [];
$canUpload = !empty($data['can_upload']);
$canLink = $data['can_link'] ?? [];
$options = $data['entity_options'] ?? [];
$editing = $data['editing'] ?? null;
$h = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$categories = ['general', 'document', 'photo', 'contract', 'invoice', 'certificate', 'other'];
$entityTypes = ['general', 'asset', 'lab', 'classroom', 'warehouse', 'office', 'user'];
$sources = ['manual', 'official_report', 'official_photo', 'ticket', 'avatar', 'logo'];
$kindIcon = ['image' => 'bi-file-earmark-image', 'pdf' => 'bi-file-earmark-pdf',
    'sheet' => 'bi-file-earmark-spreadsheet', 'doc' => 'bi-file-earmark-text',
    'zip' => 'bi-file-earmark-zip', 'file' => 'bi-file-earmark'];
$fmtSize = function (int $bytes): string {
    if ($bytes <= 0) return '—';
    if ($bytes < 1024) return $bytes . ' B';
    if ($bytes < 1048576) return round($bytes / 1024, 1) . ' KB';
    return round($bytes / 1048576, 1) . ' MB';
};
$formEntity = $editing ? (string)$editing->entity_type : 'general';
$formEntityId = $editing ? (int)($editing->entity_id ?? 0) : 0;
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-archive text-primary"></i> <?= t('archive_title') ?></h1>
      <div class="page-sub"><?= t('archive_subtitle') ?></div>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('archive_msg'); } ?>

  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="cardx p-3 h-100">
      <div class="text-muted small fw-bold"><?= t('archive_stat_total') ?></div>
      <div class="fs-3 fw-bold"><?= (int)$stats['total'] ?></div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="cardx p-3 h-100">
      <div class="text-muted small fw-bold"><?= t('archive_stat_files') ?></div>
      <div class="fs-3 fw-bold"><?= (int)$stats['files'] ?></div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="cardx p-3 h-100">
      <div class="text-muted small fw-bold"><?= t('archive_stat_size') ?></div>
      <div class="fs-3 fw-bold"><?= $h($fmtSize((int)$stats['size'])) ?></div>
    </div></div>
    <div class="col-6 col-lg-3"><div class="cardx p-3 h-100">
      <div class="text-muted small fw-bold"><?= t('archive_stat_breakdown') ?></div>
      <div class="fw-bold mt-1"><?= t('archive_stat_breakdown_value', [
          'manual' => (int)$stats['manual'], 'official' => (int)$stats['official'],
          'ticket' => (int)$stats['ticket']]) ?></div>
    </div></div>
  </div>

  <?php if ($canUpload || $editing): ?>
  <div class="cardx p-3 mb-4">
    <h5 class="fw-bold mb-3">
      <i class="bi bi-cloud-arrow-up text-primary"></i>
      <?= $editing ? t('archive_edit_title') : t('archive_upload_title') ?>
    </h5>
    <form method="POST" enctype="multipart/form-data"
          action="<?= url($editing ? 'archive/update' : 'archive/upload') ?>">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
      <?php if ($editing): ?>
        <input type="hidden" name="id" value="<?= (int)$editing->id ?>">
      <?php endif; ?>
      <div class="row g-3">
        <div class="col-12 col-md-4">
          <label class="form-label fw-bold" for="ar-title"><?= t('archive_item_title') ?></label>
          <input type="text" class="form-control form-control-lg" id="ar-title" name="title"
                 maxlength="190" value="<?= $h($editing->title ?? '') ?>"
                 placeholder="<?= $h(t('archive_item_title_placeholder')) ?>">
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="ar-cat"><?= t('archive_category') ?></label>
          <select class="form-select form-select-lg" id="ar-cat" name="category">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= $cat ?>" <?= ($editing && $editing->category === $cat) ? 'selected' : '' ?>>
                <?= t('archive_cat_' . $cat) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-6 col-md-2">
          <label class="form-label fw-bold" for="ar-etype"><?= t('archive_linked_to') ?></label>
          <select class="form-select form-select-lg" id="ar-etype" name="entity_type">
            <?php foreach ($entityTypes as $etype): ?>
              <?php if (empty($canLink[$etype]) && $formEntity !== $etype) { continue; } ?>
              <option value="<?= $etype ?>" <?= $formEntity === $etype ? 'selected' : '' ?>>
                <?= t('archive_entity_' . $etype) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-12 col-md-4">
          <label class="form-label fw-bold" for="ar-eid"><?= t('archive_choose_entity') ?></label>
          <select class="form-select form-select-lg" id="ar-eid" name="entity_id">
            <option value="0"><?= t('archive_no_entity') ?></option>
            <?php foreach (['asset', 'lab', 'classroom', 'warehouse', 'office', 'user'] as $etype): ?>
              <?php foreach (($options[$etype] ?? []) as $opt): ?>
                <option value="<?= (int)$opt['id'] ?>" data-etype="<?= $etype ?>"
                        <?= ($formEntity === $etype && $formEntityId === (int)$opt['id']) ? 'selected' : '' ?>>
                  <?= $h(t('archive_entity_' . $etype) . ': ' . $opt['name']) ?>
                </option>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if (!$editing): ?>
        <div class="col-12 col-md-6">
          <label class="form-label fw-bold" for="ar-files"><?= t('archive_files') ?></label>
          <input type="file" class="form-control form-control-lg" id="ar-files" name="files[]"
                 multiple required accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.txt,.doc,.docx,.xls,.xlsx,.csv,.zip">
          <div class="form-text"><?= t('archive_files_hint') ?></div>
        </div>
        <?php endif; ?>
        <div class="col-12 <?= $editing ? 'col-md-8' : 'col-md-4' ?>">
          <label class="form-label fw-bold" for="ar-notes"><?= t('archive_notes') ?></label>
          <input type="text" class="form-control form-control-lg" id="ar-notes" name="notes"
                 value="<?= $h($editing->notes ?? '') ?>"
                 placeholder="<?= $h(t('archive_notes_placeholder')) ?>">
        </div>
        <div class="col-12 col-md-2 d-flex align-items-end gap-2">
          <button type="submit" class="btn btn-primary btn-lg flex-fill">
            <i class="bi bi-check-lg"></i> <?= $editing ? t('archive_save') : t('archive_upload') ?>
          </button>
          <?php if ($editing): ?>
            <a class="btn btn-light border btn-lg" href="<?= url('archive/index') ?>"><?= t('archive_cancel') ?></a>
          <?php endif; ?>
        </div>
      </div>
    </form>
  </div>
  <?php endif; ?>

  <div class="cardx p-3 mb-4 no-print">
    <form method="GET" action="<?= url('archive/index') ?>" class="row g-3 align-items-end">
      <div class="col-12 col-md-4">
        <label class="form-label fw-bold" for="ar-q"><?= t('archive_search') ?></label>
        <input type="search" class="form-control form-control-lg" id="ar-q" name="q"
               value="<?= $h($filters['q'] ?? '') ?>" placeholder="<?= $h(t('archive_search_placeholder')) ?>">
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ar-source"><?= t('archive_source') ?></label>
        <select class="form-select form-select-lg" id="ar-source" name="source">
          <option value=""><?= t('archive_all') ?></option>
          <?php foreach ($sources as $src): ?>
            <option value="<?= $src ?>" <?= (($filters['source'] ?? '') === $src) ? 'selected' : '' ?>>
              <?= t('archive_source_' . $src) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ar-fcat"><?= t('archive_category') ?></label>
        <select class="form-select form-select-lg" id="ar-fcat" name="category">
          <option value=""><?= t('archive_all') ?></option>
          <?php foreach ($categories as $cat): ?>
            <option value="<?= $cat ?>" <?= (($filters['category'] ?? '') === $cat) ? 'selected' : '' ?>>
              <?= t('archive_cat_' . $cat) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-2">
        <label class="form-label fw-bold" for="ar-fetype"><?= t('archive_linked_to') ?></label>
        <select class="form-select form-select-lg" id="ar-fetype" name="entity_type">
          <option value=""><?= t('archive_all') ?></option>
          <?php foreach ($entityTypes as $etype): ?>
            <option value="<?= $etype ?>" <?= (($filters['entity_type'] ?? '') === $etype) ? 'selected' : '' ?>>
              <?= t('archive_entity_' . $etype) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-1">
        <label class="form-label fw-bold" for="ar-from"><?= t('archive_date_from') ?></label>
        <input type="date" class="form-control form-control-lg" id="ar-from" name="date_from"
               value="<?= $h($filters['date_from'] ?? '') ?>">
      </div>
      <div class="col-6 col-md-1">
        <label class="form-label fw-bold" for="ar-to"><?= t('archive_date_to') ?></label>
        <input type="date" class="form-control form-control-lg" id="ar-to" name="date_to"
               value="<?= $h($filters['date_to'] ?? '') ?>">
      </div>
      <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-search"></i> <?= t('archive_filter') ?></button>
        <a class="btn btn-light border btn-lg" href="<?= url('archive/index') ?>"><?= t('archive_clear') ?></a>
        <span class="align-self-center text-muted fw-bold"><?= t('archive_results', ['count' => count($items)]) ?></span>
      </div>
    </form>
  </div>

  <?php if ($items === []): ?>
    <div class="cardx p-4 text-center text-muted fw-bold"><?= t('archive_empty') ?></div>
  <?php else: ?>
  <div class="row g-3">
    <?php foreach ($items as $item): ?>
    <div class="col-12 col-md-6 col-xl-4">
      <div class="cardx p-3 h-100 d-flex flex-column">
        <?php if ($item['kind'] === 'image' && $item['file_url'] !== ''): ?>
          <a href="<?= $h($item['file_url']) ?>" target="_blank" rel="noopener" class="mb-2">
            <img src="<?= $h($item['file_url']) ?>" alt="<?= $h($item['title']) ?>" loading="lazy"
                 style="width:100%;height:150px;object-fit:cover;border-radius:12px;">
          </a>
        <?php else: ?>
          <div class="mb-2 text-center py-3" style="font-size:2.6rem;">
            <i class="bi <?= $kindIcon[$item['kind']] ?? 'bi-file-earmark' ?> text-primary"></i>
          </div>
        <?php endif; ?>
        <div class="fw-bold text-break"><?= $h($item['title'] !== '' ? $item['title'] : $item['file_name']) ?></div>
        <div class="small text-muted mt-1">
          <span class="badge bg-light text-dark border"><?= t('archive_source_' . $item['source']) ?></span>
          <span class="badge bg-light text-dark border"><?= t('archive_cat_' . $item['category']) ?></span>
          <?php if ($item['entity_name'] !== ''): ?>
            <span class="badge bg-light text-dark border">
              <?= $h(t('archive_entity_' . $item['entity_type']) . ': ' . $item['entity_name']) ?>
            </span>
          <?php endif; ?>
        </div>
        <div class="small text-muted mt-2">
          <?= $h(substr((string)$item['date'], 0, 10)) ?>
          <?php if ($item['by'] !== ''): ?> · <?= $h($item['by']) ?><?php endif; ?>
          <?php if ((int)$item['size'] > 0): ?> · <?= $h($fmtSize((int)$item['size'])) ?><?php endif; ?>
        </div>
        <?php if ($item['notes'] !== ''): ?>
          <div class="small mt-1 text-break"><?= $h($item['notes']) ?></div>
        <?php endif; ?>
        <div class="d-flex flex-wrap gap-2 mt-auto pt-3">
          <?php if ($item['file_url'] !== ''): ?>
            <a class="btn btn-primary" href="<?= $h($item['file_url']) ?>" target="_blank" rel="noopener">
              <i class="bi bi-eye"></i> <?= t('archive_preview') ?>
            </a>
          <?php endif; ?>
          <?php if ($item['download_url'] !== ''): ?>
            <a class="btn btn-light border" href="<?= $h($item['download_url']) ?>">
              <i class="bi bi-download"></i> <?= t('archive_download') ?>
            </a>
          <?php endif; ?>
          <?php if ($item['source_url'] !== ''): ?>
            <a class="btn btn-light border" href="<?= $h($item['source_url']) ?>">
              <i class="bi bi-box-arrow-up-left"></i> <?= t('archive_open_source') ?>
            </a>
          <?php endif; ?>
          <?php if (!empty($item['manage'])): ?>
            <a class="btn btn-light border" href="<?= url('archive/index', ['edit' => (int)$item['id']]) ?>">
              <i class="bi bi-pencil"></i> <?= t('archive_edit') ?>
            </a>
            <form method="POST" action="<?= url('archive/delete') ?>" class="d-inline"
                  onsubmit="return confirm(<?= htmlspecialchars(json_encode(t('archive_delete_confirm'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>);">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
              <button type="submit" class="btn btn-outline-danger">
                <i class="bi bi-trash"></i> <?= t('archive_delete') ?>
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<script>
(function () {
  var typeSel = document.getElementById('ar-etype');
  var idSel = document.getElementById('ar-eid');
  if (!typeSel || !idSel) return;
  function sync() {
    var type = typeSel.value;
    var firstVisible = null;
    Array.prototype.forEach.call(idSel.options, function (opt) {
      var show = !opt.dataset.etype || opt.dataset.etype === type;
      opt.hidden = !show;
      opt.disabled = !show;
      if (show && opt.value !== '0' && !firstVisible) firstVisible = opt;
    });
    idSel.disabled = (type === 'general');
    if (type === 'general') idSel.value = '0';
    else if (!idSel.selectedOptions.length || idSel.selectedOptions[0].disabled) {
      idSel.value = firstVisible ? firstVisible.value : '0';
    }
  }
  typeSel.addEventListener('change', sync);
  sync();
})();
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
