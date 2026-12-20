<?php
// ملصقات باركود أبواب القاعات للطباعة (QR يتولد محلياً بدون إنترنت)
$rooms = $data['rooms'] ?? [];
$isPlaces = ($data['mode'] ?? 'classrooms') === 'places';
$base     = (string)($data['route_base'] ?? 'classrooms');
$lang = function_exists('currentLang') ? currentLang() : 'ar';
$firstQrUrl = '';
foreach ($rooms as $room) { $firstQrUrl = (string)($room->qr_url ?? ''); break; }
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') ?>" dir="<?= $lang === 'en' ? 'ltr' : 'rtl' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= htmlspecialchars(t('classrooms_qr_stickers'), ENT_QUOTES, 'UTF-8') ?></title>
<style>
  body{font-family:Tahoma,Arial,sans-serif;margin:16px;color:#17203a;background:#fff}
  .toolbar{margin-bottom:16px}
  .toolbar button{padding:10px 22px;border:0;border-radius:10px;background:#4f46e5;color:#fff;font-size:15px;font-weight:bold;cursor:pointer;font-family:inherit}
  .hint{color:#66708c;font-size:13px;margin-top:8px;line-height:1.7}
  .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:14px}
  .sticker{border:2px dashed #b9c1d9;border-radius:16px;padding:18px 12px;text-align:center;break-inside:avoid}
  .sticker .room{font-size:24px;font-weight:bold;margin-bottom:2px}
  .sticker .place{color:#66708c;font-size:14px;margin-bottom:10px}
  .sticker .qr{display:flex;justify-content:center}
  .sticker .call{font-size:19px;font-weight:bold;margin-top:10px}
  .sticker .sub{color:#66708c;font-size:13px;margin-top:3px}
  @media print{ .toolbar{display:none} body{margin:8px} }
</style>
</head>
<body>
<div class="toolbar">
  <button type="button" onclick="window.print()"><?= htmlspecialchars(t('classrooms_qr_print'), ENT_QUOTES, 'UTF-8') ?></button>
  <div class="hint"><?= htmlspecialchars(t($isPlaces ? 'places_qr_hint' : 'classrooms_qr_hint'), ENT_QUOTES, 'UTF-8') ?></div>
  <?= localQrWarningHtml($firstQrUrl) ?>
</div>
<?php if (empty($rooms)): ?>
  <p><?= htmlspecialchars(t($isPlaces ? 'places_qr_empty' : 'classrooms_qr_empty'), ENT_QUOTES, 'UTF-8') ?></p>
<?php else: ?>
<div class="grid">
  <?php foreach ($rooms as $room): ?>
    <div class="sticker">
      <div class="room"><?= htmlspecialchars((string)$room->name, ENT_QUOTES, 'UTF-8') ?></div>
      <?php if ($isPlaces): ?>
        <div class="place"><?= htmlspecialchars(Classroom::placeTypeLabel((string)($room->place_type ?? 'classroom')), ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <div class="place">
        <?= htmlspecialchars(trim((string)$room->building . ' · ' . (string)$room->campus, ' ·'), ENT_QUOTES, 'UTF-8') ?>
      </div>
      <div class="qr" data-qr-url="<?= htmlspecialchars((string)$room->qr_url, ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="call"><?= htmlspecialchars(t($isPlaces ? 'places_qr_call' : 'classrooms_qr_call'), ENT_QUOTES, 'UTF-8') ?></div>
      <div class="sub"><?= htmlspecialchars(t('classrooms_qr_sub'), ENT_QUOTES, 'UTF-8') ?></div>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<script src="<?= htmlspecialchars(function_exists('assetUrl') ? assetUrl('js/qr-local.js') : 'js/qr-local.js', ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
  document.querySelectorAll('[data-qr-url]').forEach(function (el) {
    QrLocal.draw(el, el.getAttribute('data-qr-url'), 210);
  });
</script>
</body>
</html>
