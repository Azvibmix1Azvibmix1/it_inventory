<?php require APPROOT . '/views/layouts/header.php'; ?>

<?php
$beneficiaries = $data['beneficiaries'] ?? [];
$q = (string)($data['q'] ?? '');
$canManage = !empty($data['can_manage']);
$esc = fn($v) => htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
?>

<div class="page-wrap">
  <div class="page-head">
    <div>
      <h1 class="page-title"><i class="bi bi-person-heart text-primary"></i> <?= t('beneficiaries_title') ?></h1>
      <div class="page-sub"><?= t('beneficiaries_subtitle') ?></div>
    </div>
  </div>

  <?php if (function_exists('flash')) { flash('beneficiaries_msg'); } ?>

  <form method="GET" class="cardx p-3 mb-4 d-flex gap-2 flex-wrap no-print">
    <input type="hidden" name="page" value="beneficiaries/index">
    <input type="search" name="q" value="<?= $esc($q) ?>" class="form-control" style="max-width:420px"
           placeholder="<?= $esc(t('beneficiaries_search_placeholder')) ?>">
    <button type="submit" class="btn btn-primary"><i class="bi bi-search"></i> <?= t('beneficiaries_search') ?></button>
    <?php if ($q !== ''): ?>
      <a href="<?= url('beneficiaries/index') ?>" class="btn btn-light border"><?= t('beneficiaries_clear_search') ?></a>
    <?php endif; ?>
  </form>

  <div class="cardx p-0 overflow-hidden">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead>
          <tr>
            <th><?= t('beneficiaries_col_name') ?></th>
            <th><?= t('beneficiaries_col_whatsapp') ?></th>
            <th><?= t('beneficiaries_col_email') ?></th>
            <th><?= t('beneficiaries_col_tickets') ?></th>
            <th><?= t('beneficiaries_col_last_ticket') ?></th>
            <th><?= t('beneficiaries_col_last_classroom') ?></th>
            <th><?= t('beneficiaries_col_status') ?></th>
            <th class="no-print"><?= t('beneficiaries_col_actions') ?></th>
          </tr>
        </thead>
        <tbody>
        <?php if ($beneficiaries === []): ?>
          <tr><td colspan="8" class="text-center text-muted py-4"><?= t('beneficiaries_empty') ?></td></tr>
        <?php endif; ?>
        <?php foreach ($beneficiaries as $b): ?>
          <?php
            $blocked = (int)($b->is_blocked ?? 0) === 1;
            $lastRoom = trim(implode(' - ', array_filter([
                (string)($b->last_classroom_campus ?? ''),
                (string)($b->last_classroom_building ?? ''),
                (string)($b->last_classroom_name ?? ''),
            ])));
          ?>
          <tr>
            <td class="fw-bold">
              <a href="<?= url('beneficiaries/show', ['id' => (int)$b->id]) ?>">
                <?= $esc(trim((string)($b->name ?? '')) !== '' ? $b->name : t('beneficiaries_no_name')) ?>
              </a>
            </td>
            <td dir="ltr" class="text-start"><?= $esc($b->whatsapp ?: '—') ?></td>
            <td dir="ltr" class="text-start"><?= $esc($b->email ?: '—') ?></td>
            <td><span class="badge bg-primary-subtle text-primary border"><?= (int)($b->tickets_count ?? 0) ?></span></td>
            <td><?= $esc(!empty($b->last_ticket_at) ? date('Y-m-d', strtotime((string)$b->last_ticket_at)) : '—') ?></td>
            <td><?= $esc($lastRoom !== '' ? $lastRoom : '—') ?></td>
            <td>
              <?php if ($blocked): ?>
                <span class="badge bg-danger-subtle text-danger border"><?= t('beneficiaries_blocked') ?></span>
              <?php else: ?>
                <span class="badge bg-success-subtle text-success border"><?= t('beneficiaries_active') ?></span>
              <?php endif; ?>
            </td>
            <td class="no-print">
              <div class="d-flex gap-1 flex-wrap">
                <a class="btn btn-sm btn-light border" href="<?= url('beneficiaries/show', ['id' => (int)$b->id]) ?>">
                  <i class="bi bi-eye"></i> <?= t('beneficiaries_view') ?>
                </a>
                <?php if ($canManage): ?>
                  <form method="POST" action="<?= url('beneficiaries/toggle_block') ?>" class="d-inline">
                    <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    <input type="hidden" name="id" value="<?= (int)$b->id ?>">
                    <button type="submit" class="btn btn-sm <?= $blocked ? 'btn-outline-success' : 'btn-outline-danger' ?>">
                      <i class="bi bi-<?= $blocked ? 'unlock' : 'ban' ?>"></i>
                      <?= t($blocked ? 'beneficiaries_unblock' : 'beneficiaries_block') ?>
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require APPROOT . '/views/layouts/footer.php'; ?>
