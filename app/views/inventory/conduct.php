<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<h2><?= t('inventory_ongoing_title') ?></h2>
<?php flash('inv_msg'); ?>

<form action="<?= url('stocktake/scan', ['id' => $data['session_id']]) ?>" method="post">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
    <div class="table-responsive">
        <table class="table table-striped table-bordered">
            <thead>
                <tr>
                    <th><?= t('inventory_found') ?></th>
                    <th><?= t('inventory_asset_tag') ?></th>
                    <th><?= t('inventory_device') ?></th>
                    <th><?= t('inventory_serial') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($data['details'] as $item): ?>
                <tr>
                    <td class="text-center" style="width: 100px;">
                        <input type="checkbox" name="items[<?php echo htmlspecialchars((string)($item['id']), ENT_QUOTES, 'UTF-8'); ?>]"
                               class="form-check-input" style="transform: scale(1.5);"
                               <?php echo ($item['is_found']) ? 'checked' : ''; ?>>
                    </td>
                    <td><bdi class="serial-bidi" dir="ltr"><?php echo htmlspecialchars((string)($item['asset_tag']), ENT_QUOTES, 'UTF-8'); ?></bdi></td>
                    <td><?php echo htmlspecialchars((string)($item['brand'] . ' ' . $item['model']), ENT_QUOTES, 'UTF-8'); ?></td>
                    <td><bdi class="serial-bidi" dir="ltr"><?php echo htmlspecialchars((string)($item['serial_number']), ENT_QUOTES, 'UTF-8'); ?></bdi></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="d-flex justify-content-between mt-3">
        <button type="submit" name="save" class="btn btn-primary"><?= t('inventory_save_progress') ?></button>
        <button type="submit" name="finish" class="btn btn-danger" onclick="return confirm(<?= json_encode(t('inventory_finish_confirm'), JSON_UNESCAPED_UNICODE) ?>);"><?= t('inventory_finalize') ?></button>
    </div>
</form>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>