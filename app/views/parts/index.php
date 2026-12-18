<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1><?= t('parts_legacy_title') ?></h1>
    <a href="<?= url('spareparts/add') ?>" class="btn btn-primary"><i class="fa fa-plus"></i> <?= t('parts_add_new') ?></a>
</div>

<?php flash('part_msg'); ?>

<div class="card">
    <div class="card-body">
        <table class="table table-bordered text-center">
            <thead class="table-light">
                <tr>
                    <th><?= t('parts_item_name') ?></th>
                    <th><?= t('parts_category') ?></th>
                    <th><?= t('parts_in_stock') ?></th>
                    <th><?= t('parts_min_level') ?></th>
                    <th><?= t('parts_status') ?></th>
                    <th><?= t('parts_action') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($data['parts'] as $part): ?>
                    <?php $isLow = $part['quantity'] <= $part['min_stock']; ?>
                    
                    <tr class="<?php echo $isLow ? 'table-danger' : ''; ?>">
                        <td class="text-start"><?php echo htmlspecialchars((string)($part['name']), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($part['category']), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="fw-bold fs-5"><?php echo htmlspecialchars((string)($part['quantity']), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($part['min_stock']), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <?php if($isLow): ?>
                                <span class="badge bg-danger"><?= t('parts_low_stock_alert') ?></span>
                            <?php else: ?>
                                <span class="badge bg-success"><?= t('parts_good') ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <form action="<?= url('spareparts/index') ?>" method="post" class="d-flex gap-1 justify-content-center">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                                <input type="hidden" name="id" value="<?php echo htmlspecialchars((string)($part['id']), ENT_QUOTES, 'UTF-8'); ?>">
                                <input type="number" name="quantity" value="<?php echo htmlspecialchars((string)($part['quantity']), ENT_QUOTES, 'UTF-8'); ?>" class="form-control form-control-sm" style="width: 70px;">
                                <button type="submit" class="btn btn-sm btn-secondary"><?= t('parts_update') ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>