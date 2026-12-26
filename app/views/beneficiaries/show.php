<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$b = $data['beneficiary'] ?? null;
$tickets = $data['tickets'] ?? [];
$canManage = !empty($data['can_manage']);
$esc = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
$blocked = $b && (int)($b->is_blocked ?? 0) === 1;
$lastRoom = $b ? trim(implode(' - ', array_filter([
    (string)($b->last_classroom_campus ?? ''),
    (string)($b->last_classroom_building ?? ''),
    (string)($b->last_classroom_name ?? ''),
]))) : '';
$statusLabel = function (string $status): string {
    $key = 'qr_status_' . mb_strtolower(str_replace(' ', '_', trim($status)));
    $label = t($key);
    return $label === $key ? $status : $label;
};
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-person-heart text-primary"></i>
        <?= $esc($b && trim((string)($b->name ?? '')) !== '' ? $b->name : t('beneficiaries_no_name')) ?>
        <?php if ($blocked): ?>
          <span class="badge bg-danger-subtle text-danger border fs-6"><?= t('beneficiaries_blocked') ?></span>
        <?php endif; ?>
      </h1>
      <div class="page-sub"><?= t('beneficiaries_show_subtitle') ?></div>
    </div>
    <div class="page-actions">
      <a href="<?= url('beneficiaries/index') ?>" class="btn btn-light border">
        <i class="bi bi-arrow-right"></i> <?= t('beneficiaries_back') ?>
      </a>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('beneficiaries_msg'); } ?>

  <?php if ($b): ?>
  <div class="row g-3 mb-4">
    <div class="col-md-5">
      <div class="cardx p-3 h-100">
        <h5 class="fw-bold mb-3"><?= t('beneficiaries_info') ?></h5>
        <dl class="row mb-0">
          <dt class="col-5"><?= t('beneficiaries_col_whatsapp') ?></dt>
          <dd class="col-7" dir="ltr"><?= $esc($b->whatsapp ?: '—') ?></dd>
          <dt class="col-5"><?= t('beneficiaries_col_email') ?></dt>
          <dd class="col-7" dir="ltr"><?= $esc($b->email ?: '—') ?></dd>
          <dt class="col-5"><?= t('beneficiaries_col_tickets') ?></dt>
          <dd class="col-7"><?= (int)($b->tickets_count ?? 0) ?></dd>
          <dt class="col-5"><?= t('beneficiaries_col_last_ticket') ?></dt>
          <dd class="col-7"><?= $esc(!empty($b->last_ticket_at) ? date('Y-m-d H:i', strtotime((string)$b->last_ticket_at)) : '—') ?></dd>
          <dt class="col-5"><?= t('beneficiaries_col_last_classroom') ?></dt>
          <dd class="col-7"><?= $esc($lastRoom !== '' ? $lastRoom : '—') ?></dd>
          <dt class="col-5"><?= t('beneficiaries_last_seen') ?></dt>
          <dd class="col-7"><?= $esc(!empty($b->last_seen_at) ? date('Y-m-d H:i', strtotime((string)$b->last_seen_at)) : '—') ?></dd>
        </dl>

        <?php if ($canManage): ?>
          <hr>
          <form method="POST" action="<?= url('beneficiaries/update') ?>" class="mb-3">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <input type="hidden" name="id" value="<?= (int)$b->id ?>">
            <label class="form-label" for="beneficiaryName"><?= t('beneficiaries_col_name') ?></label>
            <div class="d-flex gap-2">
              <input id="beneficiaryName" type="text" name="name" maxlength="120"
                     value="<?= $esc($b->name ?? '') ?>" class="form-control"
                     placeholder="<?= $esc(t('beneficiaries_name_placeholder')) ?>">
              <button type="submit" class="btn btn-primary text-nowrap"><?= t('beneficiaries_save_name') ?></button>
            </div>
          </form>

          <div class="d-flex gap-2 flex-wrap">
            <form method="POST" action="<?= url('beneficiaries/toggle_block') ?>">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="id" value="<?= (int)$b->id ?>">
              <input type="hidden" name="back" value="show">
              <button type="submit" class="btn <?= $blocked ? 'btn-outline-success' : 'btn-outline-danger' ?>">
                <i class="bi bi-<?= $blocked ? 'unlock' : 'ban' ?>"></i>
                <?= t($blocked ? 'beneficiaries_unblock' : 'beneficiaries_block') ?>
              </button>
            </form>
            <form method="POST" action="<?= url('beneficiaries/delete') ?>"
                  onsubmit="return confirm(<?= $esc(json_encode(t('beneficiaries_delete_confirm'), JSON_UNESCAPED_UNICODE)) ?>)">
              <?= function_exists('csrf_field') ? csrf_field() : '' ?>
              <input type="hidden" name="id" value="<?= (int)$b->id ?>">
              <button type="submit" class="btn btn-outline-secondary">
                <i class="bi bi-trash"></i> <?= t('beneficiaries_delete') ?>
              </button>
            </form>
          </div>
          <p class="small text-muted mt-2 mb-0"><?= t('beneficiaries_delete_hint') ?></p>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-md-7">
      <div class="cardx p-0 overflow-hidden h-100">
        <div class="p-3 pb-0"><h5 class="fw-bold"><?= t('beneficiaries_tickets_title') ?></h5></div>
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead>
              <tr>
                <th><?= t('beneficiaries_ticket_no') ?></th>
                <th><?= t('beneficiaries_ticket_subject') ?></th>
                <th><?= t('beneficiaries_col_last_classroom') ?></th>
                <th><?= t('beneficiaries_ticket_status') ?></th>
                <th><?= t('beneficiaries_ticket_date') ?></th>
              </tr>
            </thead>
            <tbody>
            <?php if ($tickets === []): ?>
              <tr><td colspan="5" class="text-center text-muted py-4"><?= t('beneficiaries_no_tickets') ?></td></tr>
            <?php endif; ?>
            <?php foreach ($tickets as $ticket): ?>
              <?php $room = trim(implode(' - ', array_filter([
                  (string)($ticket->campus ?? ''),
                  (string)($ticket->building ?? ''),
                  (string)($ticket->classroom_name ?? ''),
              ]))); ?>
              <tr>
                <td dir="ltr"><?= $esc($ticket->ticket_no ?: ('TCK-' . str_pad((string)$ticket->id, 6, '0', STR_PAD_LEFT))) ?></td>
                <td>
                  <a href="<?= url('tickets/show', ['id' => (int)$ticket->id]) ?>"><?= $esc(renamedTicketSubject((string)$ticket->subject)) ?></a>
                </td>
                <td><?= $esc($room !== '' ? $room : '—') ?></td>
                <td><?= $esc($statusLabel((string)($ticket->status ?? ''))) ?></td>
                <td><?= $esc(!empty($ticket->created_at) ? date('Y-m-d', strtotime((string)$ticket->created_at)) : '—') ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
