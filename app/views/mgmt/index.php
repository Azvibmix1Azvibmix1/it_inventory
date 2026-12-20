<?php
// لوحة إدارة عامة بالرابط السري: مستقلة تماماً، بدون ترويسة الموقع
// ولا قائمة جانبية ولا جلسة دخول. أرقام مجمعة بس.
$lang = (string)($data['lang'] ?? 'ar');
$dir = (string)($data['dir'] ?? 'rtl');
$strings = is_array($data['strings'] ?? null) ? $data['strings'] : [];
$tt = function (string $key, array $params = []) use ($strings): string {
    $text = (string)($strings[$key] ?? $key);
    foreach ($params as $name => $value) {
        $text = str_replace('{' . $name . '}', (string)$value, $text);
    }
    return $text;
};
$h = fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$st = is_array($data['stats'] ?? null) ? $data['stats'] : [];
$num = fn(string $key): string => number_format((int)($st[$key] ?? 0));
$readiness = max(0, min(100, (int)($st['readiness'] ?? 0)));
$overdue = (int)($st['tickets_overdue'] ?? 0);
$spareAttention = (int)($st['spare_low'] ?? 0) + (int)($st['spare_out'] ?? 0);
?>
<!doctype html>
<html lang="<?= $h($lang) ?>" dir="<?= $h($dir) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<meta http-equiv="refresh" content="300">
<title><?= $h($data['site_name'] ?? '') ?> — <?= $h($tt('mgmt_title')) ?></title>
<?php if (!empty($data['logo_url'])) { ?>
<link rel="icon" href="<?= $h($data['logo_url']) ?>">
<?php } ?>
<style>
  *{box-sizing:border-box}
  body{margin:0;font-family:"Segoe UI",Tahoma,Arial,sans-serif;background:#0b2e2a;color:#e8f3f0}
  .wrap{max-width:1080px;margin:0 auto;padding:20px 16px 40px}
  header{display:flex;flex-wrap:wrap;align-items:center;gap:14px;justify-content:space-between;margin-bottom:18px}
  .brand{display:flex;align-items:center;gap:14px;min-width:0}
  .brand img{width:58px;height:58px;object-fit:cover;border-radius:16px;background:#fff}
  .brand h1{font-size:26px;margin:0;line-height:1.2}
  .brand p{margin:3px 0 0;color:#b9d6cf;font-size:14px}
  .head-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
  .updated{color:#b9d6cf;font-size:13px}
  .lang-btn{color:#e8f3f0;text-decoration:none;border:1px solid #2f6a5f;border-radius:999px;padding:8px 16px;font-size:14px;min-height:40px;display:inline-flex;align-items:center}
  .lang-btn:hover{background:#123f38}
  .grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:14px}
  .card{background:#103a34;border:1px solid #1d554b;border-radius:18px;padding:18px}
  .card .label{color:#a9cbc3;font-size:14px;margin-bottom:6px}
  .card .value{font-size:36px;font-weight:800;line-height:1.1}
  .card .sub{color:#a9cbc3;font-size:13px;margin-top:6px}
  .split{display:flex;gap:18px;flex-wrap:wrap}
  .split .part{min-width:0}
  .split .part strong{display:block;font-size:32px;font-weight:800;line-height:1.1}
  .split .part span{color:#a9cbc3;font-size:13px}
  .card.danger .value{color:#ff9d8a}
  .card.warn .value{color:#ffd27d}
  .bar{height:10px;background:#0b2e2a;border-radius:999px;overflow:hidden;margin-top:12px}
  .bar span{display:block;height:100%;background:#35c48d;border-radius:999px}
  .cols{display:grid;grid-template-columns:1fr 1fr;gap:14px}
  h2{font-size:18px;margin:0 0 14px}
  table{width:100%;border-collapse:collapse;font-size:15px}
  th{color:#a9cbc3;font-weight:600;text-align:start;padding:8px 6px;border-bottom:1px solid #1d554b}
  td{padding:10px 6px;border-bottom:1px solid #17463e}
  tr:last-child td{border-bottom:0}
  .n{text-align:end;font-variant-numeric:tabular-nums;white-space:nowrap}
  .bad{color:#ff9d8a;font-weight:700}
  .empty{color:#a9cbc3;margin:0}
  .place-sub{color:#a9cbc3;font-size:13px}
  footer{color:#8fb5ab;font-size:13px;text-align:center;margin-top:22px}
  @media (max-width:860px){.grid{grid-template-columns:repeat(2,1fr)}.cols{grid-template-columns:1fr}}
  @media (max-width:420px){.card .value{font-size:30px}.brand h1{font-size:22px}}
</style>
</head>
<body>
<div class="wrap">
  <header>
    <div class="brand">
      <?php if (!empty($data['logo_url'])) { ?>
      <img src="<?= $h($data['logo_url']) ?>" alt="<?= $h($data['site_name'] ?? '') ?>">
      <?php } ?>
      <div>
        <h1><?= $h($data['site_name'] ?? '') ?> — <?= $h($tt('mgmt_title')) ?></h1>
        <?php if (!empty($data['org_name'])) { ?><p><?= $h($data['org_name']) ?></p><?php } ?>
      </div>
    </div>
    <div class="head-actions">
      <span class="updated"><?= $h($tt('mgmt_updated_at', ['time' => (string)($data['updated_at'] ?? '')])) ?></span>
      <a class="lang-btn" href="<?= $h($data['lang_url'] ?? '#') ?>"><?= $lang === 'en' ? 'العربية' : 'English' ?></a>
    </div>
  </header>

  <div class="grid">
    <div class="card">
      <div class="label"><?= $h($tt('mgmt_labs')) ?></div>
      <div class="value"><?= $num('labs') ?></div>
      <div class="sub"><?= $h($tt('mgmt_lab_devices', ['count' => $num('lab_devices')])) ?></div>
    </div>
    <div class="card">
      <div class="label"><?= $h($tt('mgmt_classrooms')) ?></div>
      <div class="value"><?= $num('classrooms') ?></div>
      <div class="sub"><?= $h($tt('mgmt_ready_rooms', ['count' => $num('ready_rooms')])) ?></div>
    </div>
    <div class="card">
      <div class="label"><?= $h($tt('mgmt_places')) ?></div>
      <div class="value"><?= number_format((int)($st['warehouses'] ?? 0) + (int)($st['offices'] ?? 0)) ?></div>
      <div class="sub"><?= $h($tt('mgmt_places_split', [
          'warehouses' => $num('warehouses'), 'offices' => $num('offices'),
          'attention' => $num('places_attention'),
      ])) ?></div>
    </div>
    <div class="card">
      <div class="label"><?= $h($tt('mgmt_devices')) ?></div>
      <div class="split">
        <div class="part"><strong><?= $num('lab_devices') ?></strong><span><?= $h($tt('mgmt_devices_lab')) ?></span></div>
        <div class="part"><strong><?= $num('assets') ?></strong><span><?= $h($tt('mgmt_devices_assets')) ?></span></div>
      </div>
      <div class="sub"><?= $h($tt('mgmt_devices_note')) ?></div>
    </div>
    <div class="card">
      <div class="label"><?= $h($tt('mgmt_readiness')) ?></div>
      <div class="value"><?= $readiness ?>%</div>
      <div class="bar" role="img" aria-label="<?= $h($tt('mgmt_readiness')) ?> <?= $readiness ?>%"><span style="width:<?= $readiness ?>%"></span></div>
      <div class="sub"><?= $h($tt('mgmt_items_attention', [
          'maintenance' => $num('items_maintenance'),
          'missing' => $num('items_missing'),
          'damaged' => $num('items_damaged'),
      ])) ?></div>
    </div>
    <div class="card">
      <div class="label"><?= $h($tt('mgmt_tickets_open')) ?></div>
      <div class="value"><?= $num('tickets_open') ?></div>
      <div class="sub"><?= $h($tt('mgmt_tickets_unassigned', ['count' => $num('tickets_unassigned')])) ?></div>
    </div>
    <div class="card <?= $overdue > 0 ? 'danger' : '' ?>">
      <div class="label"><?= $h($tt('mgmt_tickets_overdue')) ?></div>
      <div class="value"><?= $num('tickets_overdue') ?></div>
      <div class="sub"><?= $h($tt('mgmt_overdue_note')) ?></div>
    </div>
    <div class="card">
      <div class="label"><?= $h($tt('mgmt_bookings_today')) ?></div>
      <div class="value"><?= $num('bookings_today') ?></div>
      <div class="sub"><?= $h($tt('mgmt_bookings_split', [
          'labs' => $num('bookings_labs_today'),
          'rooms' => $num('bookings_rooms_today'),
          'offices' => $num('bookings_offices_today'),
      ])) ?></div>
    </div>
    <div class="card <?= $spareAttention > 0 ? 'warn' : '' ?>">
      <div class="label"><?= $h($tt('mgmt_spare_attention')) ?></div>
      <div class="value"><?= number_format($spareAttention) ?></div>
      <div class="sub"><?= $h($tt('mgmt_spare_split', [
          'low' => $num('spare_low'),
          'out' => $num('spare_out'),
      ])) ?></div>
    </div>
  </div>

  <div class="cols">
    <section class="card">
      <h2><?= $h($tt('mgmt_by_department')) ?></h2>
      <?php if (empty($st['departments'])) { ?>
      <p class="empty"><?= $h($tt('mgmt_no_tickets')) ?></p>
      <?php } else { ?>
      <table>
        <thead><tr>
          <th><?= $h($tt('mgmt_department')) ?></th>
          <th class="n"><?= $h($tt('mgmt_open')) ?></th>
          <th class="n"><?= $h($tt('mgmt_overdue')) ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($st['departments'] as $dept) { ?>
          <tr>
            <td><?= $h($dept['label']) ?></td>
            <td class="n"><?= number_format((int)$dept['open']) ?></td>
            <td class="n <?= (int)$dept['overdue'] > 0 ? 'bad' : '' ?>"><?= number_format((int)$dept['overdue']) ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <?php } ?>
    </section>

    <section class="card">
      <h2><?= $h($tt('mgmt_top_places')) ?></h2>
      <?php if (empty($st['top_places'])) { ?>
      <p class="empty"><?= $h($tt('mgmt_no_places')) ?></p>
      <?php } else { ?>
      <table>
        <thead><tr>
          <th><?= $h($tt('mgmt_place')) ?></th>
          <th class="n"><?= $h($tt('mgmt_tickets_count')) ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($st['top_places'] as $place) { ?>
          <tr>
            <td>
              <?= $h($place['name']) ?>
              <span class="place-sub">(<?= $h($tt('mgmt_place_' . (in_array($place['type'], ['lab', 'warehouse', 'office'], true) ? $place['type'] : 'classroom'))) ?>)</span>
              <?php $where = trim($place['campus'] . ($place['building'] !== '' ? ' — ' . $place['building'] : '')); ?>
              <?php if ($where !== '') { ?><div class="place-sub"><?= $h($where) ?></div><?php } ?>
            </td>
            <td class="n"><?= number_format((int)$place['count']) ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      <?php } ?>
    </section>
  </div>

  <footer><?= $h($tt('mgmt_footer')) ?></footer>
</div>
</body>
</html>
