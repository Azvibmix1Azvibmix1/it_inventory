<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="row mb-3">
    <div class="col-md-6">
        <h1><i class="fa fa-tools"></i> <?= t('assets_parts_title') ?></h1>
    </div>
    <div class="col-md-6 text-end">
        <a href="<?php echo URLROOT; ?>/index.php?page=assets/add" class="btn btn-primary">
            <i class="fa fa-plus"></i> <?= t('assets_parts_add') ?>
        </a>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body">
        <table class="table table-striped table-hover align-middle">
            <thead class="table-dark">
                <tr>
                    <th><?= t('assets_col_serial') ?></th>
                    <th><?= t('assets_parts_col_name') ?></th>
                    <th><?= t('assets_col_type') ?></th>
                    <th><?= t('assets_col_status') ?></th>
                    <th><?= t('assets_parts_col_added') ?></th>
                    <th><?= t('assets_col_actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if(!empty($data['parts'])): ?>
                    <?php foreach($data['parts'] as $part): ?>
                        <tr>
                            <td><?php echo htmlspecialchars((string)($part['serial_no']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars((string)($part['brand']), ENT_QUOTES, 'UTF-8'); ?></strong><br>
                                <small class="text-muted"><?php echo htmlspecialchars((string)($part['model']), ENT_QUOTES, 'UTF-8'); ?></small>
                            </td>
                            <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars((string)($part['type']), ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td>
                                <?php if($part['status'] == 'Available'): ?>
                                    <span class="badge bg-success"><?= t('assets_available') ?></span>
                                <?php else: ?>
                                    <span class="badge bg-secondary"><?php echo htmlspecialchars((string)($part['status']), ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo date('Y-m-d', strtotime($part['created_at'])); ?></td>
                            <td>
                                <a href="<?php echo URLROOT; ?>/index.php?page=assets/edit&id=<?php echo htmlspecialchars((string)($part['id']), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-warning"><i class="fa fa-edit"></i></a>
                                <form method="POST" action="<?php echo URLROOT; ?>/index.php?page=assets/delete" class="d-inline" onsubmit="return confirm(<?= json_encode(t('assets_delete_confirm_short')) ?>)"><?= function_exists('csrf_field') ? csrf_field() : '' ?><input type="hidden" name="id" value="<?php echo (int)$part['id']; ?>"><button type="submit" class="btn btn-sm btn-danger"><i class="fa fa-trash"></i></button></form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-3"><?= t('assets_parts_empty') ?></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>