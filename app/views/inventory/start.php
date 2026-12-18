<?php require_once APPROOT . '/views/layouts/header.php'; ?>
<div class="col-md-6 offset-md-3">
    <div class="card">
        <div class="card-header bg-dark text-white"><?= t('inventory_start_title') ?></div>
        <div class="card-body">
            <p><?= t('inventory_select_lab') ?></p>
            <form action="<?= url('stocktake/index') ?>" method="post">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                <select name="lab_id" class="form-select mb-3" required>
                    <?php foreach($data['labs'] as $lab): ?>
                        <option value="<?php echo htmlspecialchars((string)($lab['id']), ENT_QUOTES, 'UTF-8'); ?>">
                             <?php echo htmlspecialchars((string)($lab['parent_name'] . ' - ' . $lab['name_en']), ENT_QUOTES, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-success w-100"><?= t('inventory_start_counting') ?></button>
            </form>
        </div>
    </div>
</div>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>