<?php
// app/views/users/requests.php

require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$data     = $data ?? [];
$requests = is_array($data['requests'] ?? null) ? $data['requests'] : [];
$urlRoot  = defined('URLROOT') ? rtrim(URLROOT, '/') : '.';
?>

<div class="page-wrap">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-person-check text-primary ms-2"></i> طلبات التسجيل الجديدة
        <span class="badgex warn ms-2"><?= count($requests) ?> طلب</span>
      </h1>
      <div class="page-sub">راجع طلبات الانضمام، اختر الصلاحية المناسبة، وفَعّل الحساب لإرسال رسالة تأكيد على بريد الموظف.</div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h($urlRoot . '/index.php?page=users/index') ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-people ms-1"></i> قائمة المستخدمين
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('user_message'); flash('access_denied'); } ?>

  <div class="cardx">
    <div class="card-header d-flex align-items-center justify-content-between">
      <div class="d-flex align-items-center gap-2">
        <i class="bi bi-hourglass-split text-warning"></i>
        <span>الطلبات بانتظار الموافقة</span>
      </div>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th class="ps-3">#</th>
            <th>الاسم</th>
            <th>البريد الإلكتروني</th>
            <th>اسم المستخدم</th>
            <th>تاريخ الطلب</th>
            <th style="min-width: 320px;">تحديد الصلاحية والإجراء</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($requests)): ?>
            <tr>
              <td colspan="6" class="text-center py-5 td-muted">
                <i class="bi bi-check2-all fs-1 d-block mb-2 opacity-50"></i>
                لا توجد طلبات تسجيل معلّقة حالياً.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($requests as $req): ?>
              <?php $rid = (int)($req->id ?? 0); ?>
              <tr>
                <td class="ps-3 td-muted small" dir="ltr">#<?= $rid ?></td>
                <td class="fw-bold"><?= h($req->name ?? '—') ?></td>
                <td dir="ltr" style="text-align:right;"><?= h($req->email ?? '—') ?></td>
                <td class="td-muted" dir="ltr" style="text-align:right;"><?= h($req->username ?? '—') ?></td>
                <td class="td-muted small" dir="ltr" style="text-align:right;">
                  <?= !empty($req->created_at) ? date('Y-m-d H:i', strtotime((string)$req->created_at)) : '—' ?>
                </td>
                <td>
                  <div class="d-flex align-items-center gap-2 flex-wrap">
                    <!-- نموذج القبول وتحديد الصلاحية -->
                    <form method="post" action="<?= h($urlRoot . '/index.php?page=users/approve') ?>" class="d-flex align-items-center gap-2 flex-wrap m-0">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= $rid ?>">

                      <select name="role" class="form-select form-select-sm select-soft" style="width: 150px;">
                        <option value="user" selected>موظف (User)</option>
                        <option value="manager">مدير (Manager)</option>
                      </select>

                      <button type="submit" class="btn btn-primary btn-sm btn-soft text-nowrap">
                        <i class="bi bi-check-lg ms-1"></i> قبول وتفعيل
                      </button>
                    </form>

                    <!-- نموذج الرفض -->
                    <form method="post"
                          action="<?= h($urlRoot . '/index.php?page=users/reject') ?>"
                          class="m-0"
                          onsubmit="return confirm('متأكد تبي ترفض وتحذف طلب هذا المستخدم؟');">
                      <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                      <input type="hidden" name="id" value="<?= $rid ?>">
                      <button type="submit" class="btn btn-outline-danger btn-sm btn-soft text-nowrap">
                        <i class="bi bi-x-lg"></i> رفض
                      </button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>