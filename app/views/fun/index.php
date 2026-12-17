<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
if (!function_exists('h')) {
    function h($v): string {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }
}

$photos      = is_array($data['photos'] ?? null) ? $data['photos'] : [];
$laughed     = is_array($data['laughed'] ?? null) ? $data['laughed'] : [];
$totalLaughs = (int)($data['totalLaughs'] ?? 0);
?>

<style>
  .fun-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; }
  .fun-card { overflow: hidden; border-radius: 16px; }
  .fun-card .fun-img { width: 100%; height: 210px; object-fit: cover; display: block; cursor: zoom-in; background: #f1f3f5; }
  .fun-laugh-btn { border-radius: 999px; font-weight: 800; }
  .fun-laugh-btn.laughed { background: #ffc107; border-color: #ffc107; color: #212529; }
  #funLightboxImg { max-height: 78vh; width: 100%; object-fit: contain; background: #111; border-radius: 12px; }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
  <div>
    <h4 class="fw-bold mb-1">😂 <?= t('fun_title') ?></h4>
    <div class="text-muted small"><?= t('fun_subtitle') ?></div>
  </div>
  <div class="d-flex gap-2">
    <span class="badge bg-warning text-dark fs-6 px-3 py-2">📸 <?= t('fun_photos_count', ['count' => count($photos)]) ?></span>
    <span class="badge bg-primary fs-6 px-3 py-2">🤣 <?= t('fun_laughs_count', ['count' => $totalLaughs]) ?></span>
  </div>
</div>

<?php if (function_exists('flash')) { flash('fun_msg'); flash('access_denied'); } ?>

<!-- رفع صور العيال -->
<div class="cardx p-3 mb-4">
  <h6 class="fw-bold mb-2"><i class="bi bi-cloud-arrow-up ms-1"></i> <?= t('fun_upload_title') ?></h6>
  <form method="POST" action="index.php?page=fun/upload" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="row g-2 align-items-end">
      <div class="col-md-7">
        <label class="form-label small fw-bold" for="funFiles"><?= t('fun_pick_label') ?></label>
        <input class="form-control" type="file" id="funFiles" name="photos[]" multiple
               accept="image/png,image/jpeg,image/webp,image/gif" required>
        <div class="form-text"><?= t('fun_pick_hint') ?></div>
      </div>
      <div class="col-md-5">
        <button type="submit" class="btn btn-warning fw-bold w-100" style="border-radius: 12px;">
          😂 <?= t('fun_upload_btn') ?>
        </button>
      </div>
    </div>
    <!-- تعليق لكل صورة يظهر هنا بعد اختيارها -->
    <div id="funCaptions" class="row g-2 mt-1"></div>
  </form>
</div>

<?php if (empty($photos)): ?>
  <div class="cardx p-5 text-center">
    <div style="font-size: 3rem;">🤣</div>
    <h5 class="fw-bold mt-2"><?= t('fun_empty_title') ?></h5>
    <p class="text-muted mb-0"><?= t('fun_empty_body') ?></p>
  </div>
<?php else: ?>
  <div class="fun-grid">
    <?php foreach ($photos as $p): ?>
      <?php
        $pid = (int)($p->id ?? 0);
        $caption = trim((string)($p->caption ?? ''));
        $imgUrl = 'index.php?page=fun/photo&id=' . $pid;
        $iLaughed = !empty($laughed[$pid]);
      ?>
      <div class="cardx fun-card" id="fun-photo-<?= $pid ?>">
        <img class="fun-img" src="<?= h($imgUrl) ?>" alt="<?= h($caption !== '' ? $caption : t('fun_title')) ?>"
             loading="lazy"
             data-fun-lightbox data-img="<?= h($imgUrl) ?>" data-caption="<?= h($caption) ?>">
        <div class="p-3">
          <?php if ($caption !== ''): ?>
            <div class="fw-bold mb-1"><?= h($caption) ?></div>
          <?php endif; ?>
          <div class="text-muted small mb-2">
            <?php if (!empty($p->uploader_name)): ?>
              <?= t('fun_uploaded_by', ['name' => h($p->uploader_name)]) ?> ·
            <?php endif; ?>
            <?= h(substr((string)($p->created_at ?? ''), 0, 10)) ?>
          </div>
          <div class="d-flex justify-content-between align-items-center gap-2">
            <form method="POST" action="index.php?page=fun/laugh" class="m-0">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $pid ?>">
              <button type="submit" class="btn btn-outline-warning fun-laugh-btn<?= $iLaughed ? ' laughed' : '' ?>"
                      title="<?= h(t('fun_laugh_hint')) ?>">
                🤣 <?= t('fun_laugh_btn') ?> · <?= (int)($p->laughs ?? 0) ?>
              </button>
            </form>
            <form method="POST" action="index.php?page=fun/delete" class="m-0"
                  onsubmit="return confirm(<?= h(json_encode(t('fun_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>);">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $pid ?>">
              <button type="submit" class="btn btn-outline-danger btn-sm" style="border-radius: 999px;"
                      title="<?= h(t('fun_delete_btn')) ?>">
                <i class="bi bi-trash"></i>
              </button>
            </form>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<!-- عرض الصورة بحجم كبير -->
<div class="modal fade" id="funLightbox" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <div class="modal-content" style="border-radius: 16px;">
      <div class="modal-header border-0 pb-0">
        <h6 class="modal-title fw-bold" id="funLightboxCaption"></h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(t('nav.close')) ?>"></button>
      </div>
      <div class="modal-body">
        <img id="funLightboxImg" src="" alt="">
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  // تعليق لكل صورة مختارة، بنفس ترتيب الملفات
  var input = document.getElementById('funFiles');
  var box = document.getElementById('funCaptions');
  if (input && box) {
    input.addEventListener('change', function () {
      box.innerHTML = '';
      Array.prototype.forEach.call(input.files, function (file, i) {
        var col = document.createElement('div');
        col.className = 'col-md-6';
        var label = document.createElement('label');
        label.className = 'form-label small fw-bold';
        label.textContent = '📸 ' + file.name;
        var caption = document.createElement('input');
        caption.type = 'text';
        caption.name = 'captions[' + i + ']';
        caption.maxLength = 255;
        caption.className = 'form-control form-control-sm';
        caption.placeholder = <?= json_encode(t('fun_caption_placeholder'), JSON_UNESCAPED_UNICODE) ?>;
        col.appendChild(label);
        col.appendChild(caption);
        box.appendChild(col);
      });
    });
  }

  // لايت بوكس: اضغط الصورة تكبر
  var modalEl = document.getElementById('funLightbox');
  var modalImg = document.getElementById('funLightboxImg');
  var modalCaption = document.getElementById('funLightboxCaption');
  document.querySelectorAll('[data-fun-lightbox]').forEach(function (img) {
    img.addEventListener('click', function () {
      modalImg.src = img.getAttribute('data-img') || '';
      modalCaption.textContent = img.getAttribute('data-caption') || '';
      if (window.bootstrap && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
      } else {
        window.open(modalImg.src, '_blank');
      }
    });
  });
})();
</script>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
