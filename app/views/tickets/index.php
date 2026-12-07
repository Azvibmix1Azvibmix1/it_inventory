<?php
// app/views/tickets/index.php

if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/header.php';
} else {
  require_once __DIR__ . '/../layouts/header.php';
}

// ===== Helpers =====
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

if (!function_exists('urlroot_prefix')) {
  function urlroot_prefix(): string {
    return defined('URLROOT') ? rtrim(URLROOT, '/') : '';
  }
}

if (!function_exists('buildTicketsUrl')) {
  function buildTicketsUrl(array $overrides = []): string {
    $base = $_GET ?? [];
    $base['page'] = 'tickets/index';

    foreach ($overrides as $k => $v) {
      $base[$k] = $v;
    }

    foreach ($base as $k => $v) {
      if ($v === '' || $v === null) {
        unset($base[$k]);
      }
    }

    $prefix = urlroot_prefix();
    return ($prefix !== '' ? $prefix . '/index.php?' : 'index.php?') . http_build_query($base);
  }
}

if (!function_exists('statusUi')) {
  function statusUi(string $st): array {
    $st = trim($st);
    if ($st === 'Open')        return ['info',  'مفتوحة',       'bi-circle-fill'];
    if ($st === 'In Progress') return ['warn',  'قيد المعالجة',  'bi-arrow-repeat'];
    if ($st === 'Resolved')    return ['ok',    'تم الحل',       'bi-check2-circle'];
    if ($st === 'Closed')      return ['muted', 'مغلقة',         'bi-lock-fill'];
    return ['info', ($st ?: '—'), 'bi-circle-fill'];
  }
}

if (!function_exists('priorityUi')) {
  function priorityUi(string $pr): array {
    $pr = trim($pr);
    if ($pr === 'Critical') return ['urgent', 'حرجة',   'bi-fire'];
    if ($pr === 'High')     return ['high',   'عالية',  'bi-exclamation-triangle-fill'];
    if ($pr === 'Medium')   return ['medium', 'متوسطة', 'bi-dash-circle'];
    if ($pr === 'Low')      return ['muted',  'منخفضة', 'bi-arrow-down-circle'];
    return ['muted', ($pr ?: '—'), 'bi-dash-circle'];
  }
}

if (!function_exists('teamLabel')) {
  function teamLabel(string $team): string {
    $key = strtolower(trim($team));
    $map = [
      'network'     => 'الشبكات',
      'field_it'    => 'الدعم الميداني',
      'electricity' => 'الكهرباء',
      'maintenance' => 'الصيانة',
      'software'    => 'البرمجيات',
      'hardware'    => 'العتاد والأجهزة',
      'security'    => 'أمن المعلومات',
      'support'     => 'الدعم الفني',
      'it'          => 'تقنية المعلومات',
    ];
    return $map[$key] ?? ($team !== '' ? $team : '—');
  }
}

// ===== Data =====
$tickets = $data['tickets'] ?? [];
if (!is_array($tickets)) $tickets = [];

$filters  = $data['filters'] ?? [];
$q        = (string)($filters['q'] ?? ($_GET['q'] ?? ''));
$status   = (string)($filters['status'] ?? ($_GET['status'] ?? ''));
$priority = (string)($filters['priority'] ?? ($_GET['priority'] ?? ''));
$team     = (string)($filters['team'] ?? ($_GET['team'] ?? ''));
$assTo    = (string)($filters['assigned_to'] ?? ($_GET['assigned_to'] ?? ''));

$teamsList = $data['teams'] ?? [];
$usersList = $data['users'] ?? [];

$pagination = $data['pagination'] ?? ['page' => 1, 'perPage' => 15, 'total' => 0, 'pages' => 1];
$page  = max(1, (int)($pagination['page'] ?? 1));
$pages = max(1, (int)($pagination['pages'] ?? 1));
$total = (int)($pagination['total'] ?? 0);

// Options (القيمة بالإنجليزية للخلفية والعرض بالعربية)
$statusOptions = [
  'Open'        => 'مفتوحة',
  'In Progress' => 'قيد المعالجة',
  'Resolved'    => 'تم الحل',
  'Closed'      => 'مغلقة',
];

$priorityOptions = [
  'Critical' => 'حرجة',
  'High'     => 'عالية',
  'Medium'   => 'متوسطة',
  'Low'      => 'منخفضة',
];

// URLs
$prefix = urlroot_prefix();
$addUrl = ($prefix !== '' ? $prefix . '/index.php?page=tickets/add' : 'index.php?page=tickets/add');
?>

<div class="page-wrap">

  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-ticket-perforated text-primary ms-2"></i> التذاكر والدعم الفني
      </h1>
      <div class="page-sub">متابعة الطلبات، المسؤولين، والمرفقات بشكل سريع.</div>
    </div>

    <div class="page-actions no-print">
      <a class="btn btn-primary btn-soft" href="<?= h($addUrl) ?>">
        <i class="bi bi-plus-lg ms-1"></i> فتح تذكرة جديدة
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <!-- بحث وفلترة -->
  <div class="cardx mb-3 no-print">
    <div class="cardx-body">
      <div class="cardx-title">
        <i class="bi bi-funnel text-primary ms-1"></i> بحث وفلترة
      </div>

      <form method="get" class="filters">
        <input type="hidden" name="page" value="tickets/index">
        <input type="hidden" name="p" value="1">

        <input class="form-control input-soft" name="q" value="<?= h($q) ?>"
               placeholder="بحث (رقم/عنوان/وصف/أصل/اسم)">

        <select class="form-select select-soft" name="status">
          <option value="">كل الحالات</option>
          <?php foreach ($statusOptions as $val => $lbl): ?>
            <option value="<?= h($val) ?>" <?= $status === $val ? 'selected' : '' ?>>
              <?= h($lbl) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select class="form-select select-soft" name="priority">
          <option value="">كل الأولويات</option>
          <?php foreach ($priorityOptions as $val => $lbl): ?>
            <option value="<?= h($val) ?>" <?= $priority === $val ? 'selected' : '' ?>>
              <?= h($lbl) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select class="form-select select-soft" name="team">
          <option value="">كل الأقسام</option>
          <?php foreach ($teamsList as $t): ?>
            <?php
              $val = is_object($t) ? (string)($t->team ?? $t->name ?? '') : (string)$t;
              if ($val === '') continue;
            ?>
            <option value="<?= h($val) ?>" <?= $team === $val ? 'selected' : '' ?>>
              <?= h(teamLabel($val)) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <select class="form-select select-soft" name="assigned_to">
          <option value="">كل المسؤولين</option>
          <?php foreach ($usersList as $u): ?>
            <?php
              $uid  = is_object($u) ? (string)($u->id ?? '') : (string)($u['id'] ?? '');
              $name = is_object($u) ? (string)($u->name ?? $u->full_name ?? '') : (string)($u['name'] ?? $u['full_name'] ?? '');
              if ($uid === '') continue;
            ?>
            <option value="<?= h($uid) ?>" <?= $assTo === $uid ? 'selected' : '' ?>>
              <?= h($name !== '' ? $name : ('ID ' . $uid)) ?>
            </option>
          <?php endforeach; ?>
        </select>

        <div class="d-flex gap-2" style="grid-column: 1 / -1; justify-content: flex-start;">
          <button class="btn btn-primary btn-soft" type="submit">
            <i class="bi bi-search ms-1"></i> تطبيق
          </button>
          <a class="btn btn-light border btn-soft"
             href="<?= h(buildTicketsUrl(['q' => '', 'status' => '', 'priority' => '', 'team' => '', 'assigned_to' => '', 'p' => 1])) ?>">
            <i class="bi bi-x-circle ms-1"></i> مسح
          </a>
        </div>
      </form>
    </div>
  </div>

  <!-- جدول التذاكر -->
  <div class="cardx">
    <div class="cardx-body p-0">
      <div class="table-responsive">
        <table class="table table-hover tablex mb-0">
          <thead>
            <tr>
              <th>رقم</th>
              <th>الموضوع</th>
              <th>صاحب الطلب</th>
              <th>المطلوبة لـ</th>
              <th>المسؤول</th>
              <th>الأصل</th>
              <th>القسم</th>
              <th>الحالة</th>
              <th>الأولوية</th>
              <th class="text-center"><i class="bi bi-chat-dots ms-1"></i>تحديثات</th>
              <th class="text-center"><i class="bi bi-paperclip ms-1"></i>مرفقات</th>
              <th>آخر تحديث</th>
              <th class="text-center no-print">إجراءات</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($tickets)): ?>
              <tr>
                <td colspan="13" class="text-center td-muted py-5">
                  <i class="bi bi-inbox fs-1 d-block mb-2 opacity-50"></i>
                  لا توجد تذاكر حالياً.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($tickets as $ticket): ?>
                <?php
                  $id = (int)($ticket->id ?? 0);

                  $ticketNo = (string)($ticket->ticket_number ?? ($ticket->ticket_no ?? ('TCK-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT))));
                  $subject  = (string)($ticket->subject ?? '');
                  $desc     = (string)($ticket->description ?? '');

                  $requester = (string)($ticket->user_name ?? $ticket->requester_name ?? '—');
                  $forName   = (string)($ticket->requested_for_name ?? '—');
                  $assigned  = (string)($ticket->assigned_to_name ?? 'غير مسند');

                  $dept     = (string)($ticket->department ?? ($ticket->team ?? ''));
                  $assetTag = (string)($ticket->asset_tag ?? '—');

                  $updatesCount = (int)($ticket->updates_count ?? 0);
                  $attachCount  = (int)($ticket->attachments_count ?? 0);

                  $dt = (string)($ticket->updated_at ?? ($ticket->created_at ?? '—'));

                  [$stCls, $stLbl, $stIcon] = statusUi((string)($ticket->status ?? ''));
                  [$prCls, $prLbl, $prIcon] = priorityUi((string)($ticket->priority ?? ''));

                  $showUrl = ($prefix !== '' ? $prefix . '/index.php?page=tickets/show&id=' : 'index.php?page=tickets/show&id=') . $id;

                  $short = $desc;
                  if (function_exists('mb_substr')) {
                    $short = mb_substr($desc, 0, 90, 'UTF-8');
                    if (mb_strlen($desc, 'UTF-8') > 90) $short .= '…';
                  } else {
                    $short = substr($desc, 0, 90);
                    if (strlen($desc) > 90) $short .= '…';
                  }
                ?>
                <tr>
                  <td class="td-muted text-nowrap fw-semibold" dir="ltr"><?= h($ticketNo) ?></td>

                  <td style="min-width: 240px;">
                    <div class="fw-bold"><?= h($subject !== '' ? $subject : '—') ?></div>
                    <?php if (trim($desc) !== ''): ?>
                      <div class="td-muted small mt-1"><?= h($short) ?></div>
                    <?php endif; ?>
                  </td>

                  <td class="td-muted text-nowrap"><?= h($requester) ?></td>
                  <td class="td-muted text-nowrap"><?= h($forName) ?></td>
                  <td class="text-nowrap"><?= h($assigned) ?></td>
                  <td class="td-muted text-nowrap" dir="ltr"><?= h($assetTag) ?></td>
                  <td class="td-muted text-nowrap"><?= h(teamLabel($dept)) ?></td>

                  <td>
                    <span class="badgex <?= h($stCls) ?>">
                      <i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?>
                    </span>
                  </td>

                  <td>
                    <span class="badgex <?= h($prCls) ?>">
                      <i class="bi <?= h($prIcon) ?>"></i> <?= h($prLbl) ?>
                    </span>
                  </td>

                  <td class="td-muted text-center fw-semibold" dir="ltr"><?= $updatesCount ?></td>
                  <td class="td-muted text-center fw-semibold" dir="ltr"><?= $attachCount ?></td>
                  <td class="td-muted text-nowrap small" dir="ltr"><?= h($dt) ?></td>

                  <td class="text-center no-print">
                    <a class="icon-btn" href="<?= h($showUrl) ?>" title="عرض التفاصيل">
                      <i class="bi bi-eye"></i>
                    </a>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pagination -->
    <div class="cardx-body border-top d-flex align-items-center justify-content-between flex-wrap gap-2 no-print">
      <div class="td-muted fw-bold small">
        الإجمالي: <?= $total ?> — صفحة <?= $page ?> من <?= $pages ?>
      </div>

      <div class="d-flex gap-2">
        <?php $prev = max(1, $page - 1); ?>
        <?php $next = min($pages, $page + 1); ?>

        <a class="btn btn-light border btn-soft btn-sm <?= $page <= 1 ? 'disabled' : '' ?>"
           href="<?= h(buildTicketsUrl(['p' => $prev])) ?>">
          <i class="bi bi-chevron-right ms-1"></i> السابق
        </a>

        <a class="btn btn-light border btn-soft btn-sm <?= $page >= $pages ? 'disabled' : '' ?>"
           href="<?= h(buildTicketsUrl(['p' => $next])) ?>">
          التالي <i class="bi bi-chevron-left me-1"></i>
        </a>
      </div>
    </div>
  </div>

</div>

<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}