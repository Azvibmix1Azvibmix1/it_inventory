<?php
// app/views/tickets/show.php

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

if (!function_exists('fmt_dt')) {
  function fmt_dt($v): string {
    if (!$v) return '—';
    $ts = strtotime((string)$v);
    if (!$ts) return (string)$v;
    return date('Y-m-d H:i', $ts);
  }
}

if (!function_exists('ticketStatusUi')) {
  function ticketStatusUi(string $st): array {
    $st = trim($st);
    if ($st === 'Open')        return ['info',   'مفتوحة',       'bi-circle-fill'];
    if ($st === 'In Progress') return ['warn',   'قيد المعالجة',  'bi-arrow-repeat'];
    if ($st === 'Resolved')    return ['ok',     'تم الحل',       'bi-check2-circle'];
    if ($st === 'Closed')      return ['muted',  'مغلقة',         'bi-lock-fill'];
    if ($st === 'Escalated')   return ['danger', 'تم التصعيد',    'bi-exclamation-diamond-fill'];
    return ['info', ($st !== '' ? $st : '—'), 'bi-circle-fill'];
  }
}

if (!function_exists('ticketPriorityUi')) {
  function ticketPriorityUi(string $pr): array {
    $pr = trim($pr);
    if ($pr === 'Critical') return ['urgent', 'حرجة',   'bi-fire'];
    if ($pr === 'High')     return ['high',   'عالية',  'bi-exclamation-triangle-fill'];
    if ($pr === 'Medium')   return ['medium', 'متوسطة', 'bi-dash-circle'];
    if ($pr === 'Low')      return ['muted',  'منخفضة', 'bi-arrow-down-circle'];
    return ['muted', ($pr !== '' ? $pr : '—'), 'bi-dash-circle'];
  }
}

if (!function_exists('ticketTeamLabel')) {
  function ticketTeamLabel(string $team): string {
    $key = strtolower(trim($team));
    $map = [
      'it'          => 'الدعم الميداني (IT)',
      'field_it'    => 'الدعم الميداني',
      'network'     => 'الشبكات',
      'security'    => 'الأمن السيبراني',
      'electricity' => 'الكهرباء والصيانة',
      'maintenance' => 'الصيانة',
      'support'     => 'الدعم الفني',
    ];
    return $map[$key] ?? ($team !== '' ? $team : '—');
  }
}

// ===== Data =====
$data        = $data ?? [];
if (!is_array($data)) $data = [];

$ticket      = $data['ticket'] ?? null;
$updates     = is_array($data['updates'] ?? null) ? $data['updates'] : [];
$attachments = is_array($data['attachments'] ?? null) ? $data['attachments'] : [];
$users       = is_array($data['users'] ?? null) ? $data['users'] : [];

$prefix  = urlroot_prefix();
$backUrl = ($prefix !== '' ? $prefix . '/index.php?page=tickets/index' : 'index.php?page=tickets/index');

if (!$ticket) {
  echo '<div class="page-wrap"><div class="alert alert-danger">لم يتم العثور على بيانات التذكرة المطلوبة.</div>'
     . '<a class="btn btn-light border btn-soft" href="' . h($backUrl) . '"><i class="bi bi-arrow-right ms-1"></i> عودة للقائمة</a></div>';
  if (defined('APPROOT')) {
    require_once APPROOT . '/views/layouts/footer.php';
  } else {
    require_once __DIR__ . '/../layouts/footer.php';
  }
  return;
}

$ticketId = (int)($ticket->id ?? 0);
$ticketNo = (string)($ticket->ticket_no ?? ($ticket->ticket_number ?? ('TCK-' . str_pad((string)$ticketId, 6, '0', STR_PAD_LEFT))));

$status   = (string)($ticket->status ?? '');
$priority = (string)($ticket->priority ?? '');

[$stCls, $stLbl, $stIcon] = ticketStatusUi($status);
[$prCls, $prLbl, $prIcon] = ticketPriorityUi($priority);

$updateUrl = ($prefix !== '' ? $prefix . '/index.php?page=tickets/update_status' : 'index.php?page=tickets/update_status');
$escUrl    = ($prefix !== '' ? $prefix . '/index.php?page=tickets/escalate' : 'index.php?page=tickets/escalate');
$uploadUrl = ($prefix !== '' ? $prefix . '/index.php?page=tickets/upload' : 'index.php?page=tickets/upload');

$subject   = (string)($ticket->subject ?? '—');
$desc      = (string)($ticket->description ?? '—');
$contact   = (string)($ticket->contact_info ?? '—');
$team      = (string)($ticket->team ?? '');

$requester = (string)($ticket->user_name ?? $ticket->requester_name ?? '—');
$forName   = (string)($ticket->requested_for_name ?? '—');
$assignee  = (string)($ticket->assigned_to_name ?? 'غير مسند');

$createdAt = $ticket->created_at ?? null;
$closedAt  = $ticket->closed_at ?? null;
$assetTag  = (string)($ticket->asset_tag ?? (!empty($ticket->asset_id) ? ('ID: ' . (int)$ticket->asset_id) : '—'));

$statusOptions = [
  'Open'        => 'مفتوحة (Open)',
  'In Progress' => 'قيد المعالجة (In Progress)',
  'Resolved'    => 'تم الحل (Resolved)',
  'Closed'      => 'مغلقة (Closed)',
];
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-ticket-perforated text-primary ms-2"></i> تفاصيل التذكرة #<?= $ticketId ?>
        <span class="td-muted fs-6 fw-bold" dir="ltr">(<?= h($ticketNo) ?>)</span>
      </h1>
      <div class="page-sub">عرض كامل التفاصيل، سجل التحديثات، المرفقات، وإجراءات المعالجة.</div>
    </div>

    <div class="page-actions no-print">
      <button type="button" class="btn btn-light border btn-soft" onclick="window.print()">
        <i class="bi bi-printer ms-1"></i> طباعة
      </button>
      <a class="btn btn-light border btn-soft" href="<?= h($backUrl) ?>">
        <i class="bi bi-arrow-right ms-1"></i> عودة للقائمة
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('ticket_msg'); flash('access_denied'); } ?>

  <div class="ticket-grid">

    <!-- العمود الرئيسي -->
    <div>

      <!-- بيانات التذكرة -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-info-circle text-primary"></i>
            <span>بيانات التذكرة</span>
          </div>

          <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badgex <?= h($stCls) ?>">
              <i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?>
            </span>
            <span class="badgex <?= h($prCls) ?>">
              <i class="bi <?= h($prIcon) ?>"></i> <?= h($prLbl) ?>
            </span>
          </div>
        </div>

        <div class="cardx-body">
          <h2 class="h5 fw-bold mb-3"><?= h($subject) ?></h2>

          <div>
            <div class="kv">
              <div class="k">صاحب الطلب</div>
              <div class="v"><?= h($requester) ?></div>
            </div>
            <div class="kv">
              <div class="k">المطلوبة لـ</div>
              <div class="v"><?= h($forName) ?></div>
            </div>
            <div class="kv">
              <div class="k">المسؤول</div>
              <div class="v"><?= h($assignee) ?></div>
            </div>
            <div class="kv">
              <div class="k">القسم</div>
              <div class="v"><?= h(ticketTeamLabel($team)) ?></div>
            </div>
            <div class="kv">
              <div class="k">تاريخ الإنشاء</div>
              <div class="v" dir="ltr" style="text-align:right;"><?= h(fmt_dt($createdAt)) ?></div>
            </div>
            <div class="kv">
              <div class="k">تاريخ الإغلاق</div>
              <div class="v" dir="ltr" style="text-align:right;"><?= h($closedAt ? fmt_dt($closedAt) : '—') ?></div>
            </div>
            <div class="kv">
              <div class="k">معلومات التواصل</div>
              <div class="v" dir="ltr" style="text-align:right;"><?= h($contact) ?></div>
            </div>
            <div class="kv">
              <div class="k">الأصل المرتبط</div>
              <div class="v" dir="ltr" style="text-align:right;">
                <?php if (!empty($ticket->asset_id)): ?>
                  <a href="<?= h(($prefix !== '' ? $prefix . '/' : '') . 'index.php?page=assets/show&id=' . (int)$ticket->asset_id) ?>" class="text-decoration-none">
                    <?= h($assetTag) ?> <i class="bi bi-box-arrow-up-left small"></i>
                  </a>
                <?php else: ?>
                  <?= h($assetTag) ?>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <div class="mt-3 pt-3 border-top">
            <div class="td-muted small fw-bold mb-2">وصف المشكلة</div>
            <div class="stat-tile" style="white-space: pre-wrap; line-height: 1.8;">
              <?= h($desc) ?>
            </div>
          </div>
        </div>
      </div>

      <!-- سجل التحديثات -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-chat-dots text-primary"></i>
            <span>سجل التحديثات</span>
          </div>
          <span class="badgex muted"><?= count($updates) ?> تحديث</span>
        </div>

        <div class="cardx-body">
          <?php if (empty($updates)): ?>
            <div class="text-center td-muted py-3">
              <i class="bi bi-chat-square-text fs-3 d-block mb-1 opacity-50"></i>
              لا توجد تحديثات مسجلة حتى الآن.
            </div>
          <?php else: ?>
            <div class="d-flex flex-column gap-2">
              <?php foreach ($updates as $u): ?>
                <?php
                  $us  = (string)($u->status ?? ($u->new_status ?? ''));
                  [$usCls, $usLbl, $usIcon] = ticketStatusUi($us);
                  $who = (string)($u->user_name ?? '—');
                  $cm  = (string)($u->comment ?? '');
                  $dt  = $u->created_at ?? null;
                ?>
                <div class="timeline-item">
                  <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                      <span class="badgex <?= h($usCls) ?>">
                        <i class="bi <?= h($usIcon) ?>"></i> <?= h($usLbl) ?>
                      </span>
                      <span class="td-muted small fw-bold">
                        <i class="bi bi-person-circle ms-1"></i><?= h($who) ?>
                      </span>
                    </div>
                    <span class="td-muted small fw-semibold" dir="ltr"><?= h(fmt_dt($dt)) ?></span>
                  </div>

                  <?php if (trim($cm) !== ''): ?>
                    <div class="mt-2 pt-2 border-top" style="white-space: pre-wrap; line-height: 1.7;">
                      <?= h($cm) ?>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- المرفقات -->
      <div class="cardx">
        <div class="card-header d-flex align-items-center justify-content-between">
          <div class="d-flex align-items-center gap-2">
            <i class="bi bi-paperclip text-primary"></i>
            <span>المرفقات</span>
          </div>
          <span class="badgex muted"><?= count($attachments) ?> ملف</span>
        </div>

        <div class="cardx-body">
          <?php if (empty($attachments)): ?>
            <div class="text-center td-muted py-3">
              <i class="bi bi-folder2-open fs-3 d-block mb-1 opacity-50"></i>
              لا توجد مرفقات مرفوعة لهذه التذكرة.
            </div>
          <?php else: ?>
            <div class="attach-grid">
              <?php foreach ($attachments as $a): ?>
                <?php
                  $path = (string)($a->file_path ?? '');
                  if ($path === '') continue;
                  $name  = (string)($a->original_name ?? basename($path));
                  $ext   = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                  $isImg = in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
                  $url   = ($prefix !== '' ? $prefix . '/' . ltrim($path, '/') : $path);
                ?>
                <div class="attach-card">
                  <div class="attach-thumb">
                    <?php if ($isImg): ?>
                      <img src="<?= h($url) ?>" alt="<?= h($name) ?>" style="max-width: 100%; max-height: 100%; object-fit: contain;">
                    <?php else: ?>
                      <div class="d-flex flex-column align-items-center justify-content-center td-muted">
                        <i class="bi bi-file-earmark-text fs-1"></i>
                        <div class="small fw-bold mt-1" dir="ltr"><?= h(strtoupper($ext ?: 'FILE')) ?></div>
                      </div>
                    <?php endif; ?>
                  </div>
                  <div class="attach-meta">
                    <div style="min-width: 0;">
                      <div class="attach-name" title="<?= h($name) ?>"><?= h($name) ?></div>
                      <div class="td-muted small text-truncate" dir="ltr" style="font-size: 11px;"><?= h(strtoupper($ext ?: 'FILE')) ?></div>
                    </div>
                    <a class="btn btn-light border btn-soft btn-sm text-nowrap" href="<?= h($url) ?>" target="_blank" rel="noopener">
                      <i class="bi bi-box-arrow-up-left"></i> فتح
                    </a>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

    </div>

    <!-- الشريط الجانبي للإجراءات -->
    <div class="no-print">

      <!-- ملخص الحالة -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-activity text-primary"></i>
          <span>ملخص الحالة</span>
        </div>

        <div class="cardx-body d-flex flex-column gap-3">
          <div class="d-flex align-items-center justify-content-between">
            <span class="td-muted small fw-bold">الحالة الحالية</span>
            <span class="badgex <?= h($stCls) ?>">
              <i class="bi <?= h($stIcon) ?>"></i> <?= h($stLbl) ?>
            </span>
          </div>

          <div class="d-flex align-items-center justify-content-between">
            <span class="td-muted small fw-bold">الأولوية</span>
            <span class="badgex <?= h($prCls) ?>">
              <i class="bi <?= h($prIcon) ?>"></i> <?= h($prLbl) ?>
            </span>
          </div>

          <div class="d-flex align-items-center justify-content-between">
            <span class="td-muted small fw-bold">المسؤول</span>
            <span class="fw-bold"><?= h($assignee) ?></span>
          </div>
        </div>
      </div>

      <!-- تحديث التذكرة -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-pencil-square text-primary"></i>
          <span>تحديث التذكرة</span>
        </div>

        <div class="cardx-body">
          <form method="post" action="<?= h($updateUrl) ?>">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">

            <div class="mb-2">
              <label class="form-label fw-bold small">تعيين إلى موظف (اختياري)</label>
              <select class="form-select select-soft" name="assigned_to">
                <option value="">— غير مسند —</option>
                <?php foreach ($users as $u): ?>
                  <?php
                    $uid = (int)($u->id ?? 0);
                    $nm  = (string)($u->name ?? ('ID ' . $uid));
                    $sel = ((int)($ticket->assigned_to ?? 0) === $uid) ? 'selected' : '';
                  ?>
                  <option value="<?= $uid ?>" <?= $sel ?>><?= h($nm) ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="mb-2">
              <label class="form-label fw-bold small">تغيير الحالة</label>
              <select class="form-select select-soft" name="status" required>
                <?php foreach ($statusOptions as $val => $lbl): ?>
                  <option value="<?= h($val) ?>" <?= $status === $val ? 'selected' : '' ?>>
                    <?= h($lbl) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label fw-bold small">تعليق (اختياري)</label>
              <textarea class="form-control input-soft" name="comment" rows="3"
                        placeholder="اكتب ملاحظة أو تفاصيل الإجراء المتخذ..."></textarea>
            </div>

            <button class="btn btn-primary btn-soft w-100" type="submit">
              <i class="bi bi-check2-circle ms-1"></i> حفظ التغييرات
            </button>
          </form>
        </div>
      </div>

      <!-- تصعيد التذكرة -->
      <div class="cardx mb-3">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-arrow-up-right-circle text-warning"></i>
          <span>تصعيد التذكرة</span>
        </div>

        <div class="cardx-body">
          <form method="post" action="<?= h($escUrl) ?>">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">

            <div class="mb-2">
              <label class="form-label fw-bold small">التصعيد إلى القسم</label>
              <select class="form-select select-soft" name="team" required>
                <option value="">— اختر القسم —</option>
                <option value="IT">الدعم الفني (IT)</option>
                <option value="network">الشبكات</option>
                <option value="security">الأمن السيبراني</option>
                <option value="electricity">الكهرباء والصيانة</option>
              </select>
            </div>

            <div class="mb-3">
              <label class="form-label fw-bold small">سبب التصعيد / ملاحظة (اختياري)</label>
              <textarea class="form-control input-soft" name="comment" rows="3"
                        placeholder="سبب التصعيد أو ملاحظات للفريق المختص..."></textarea>
            </div>

            <button class="btn btn-light border btn-soft w-100" type="submit">
              <i class="bi bi-arrow-up-right-circle ms-1"></i> تنفيذ التصعيد
            </button>
          </form>
        </div>
      </div>

      <!-- رفع مرفقات -->
      <div class="cardx">
        <div class="card-header d-flex align-items-center gap-2">
          <i class="bi bi-upload text-primary"></i>
          <span>رفع مرفقات</span>
        </div>

        <div class="cardx-body">
          <form method="post" action="<?= h($uploadUrl) ?>" enctype="multipart/form-data">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="ticket_id" value="<?= $ticketId ?>">

            <div class="mb-2">
              <label class="form-label fw-bold small">اختر الملفات</label>
              <input class="form-control input-soft" type="file" name="files[]" multiple required>
            </div>

            <div class="help mb-3">
              مسموح: صور + PDF / Word / Excel / TXT / ZIP
            </div>

            <button class="btn btn-light border btn-soft w-100" type="submit">
              <i class="bi bi-cloud-arrow-up ms-1"></i> رفع المرفقات
            </button>
          </form>
        </div>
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