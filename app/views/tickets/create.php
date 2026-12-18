<?php require_once APPROOT . '/views/layouts/header.php'; ?>
<div class="card card-body">
    <h3><?= t('tickets_create_title') ?></h3>
    <form action="<?= url('tickets/add') ?>" method="post">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <div class="mb-3">
            <label><?= t('tickets_create_field_title') ?></label>
            <input type="text" name="title" class="form-control" required>
        </div>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label><?= t('tickets_create_related_asset') ?></label>
                <select name="asset_id" class="form-select">
                    <option value=""><?= t('tickets_create_none') ?></option>
                    <?php foreach($data['assets'] as $asset): ?>
                        <option value="<?php echo htmlspecialchars((string)($asset['id']), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string)($asset['asset_tag'] . ' - ' . $asset['brand']), ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6 mb-3">
                <label><?= t('tickets_create_location') ?></label>
                <select name="location_id" class="form-select">
                    <option value=""><?= t('tickets_create_none') ?></option>
                    <?php foreach($data['labs'] as $lab): ?>
                        <option value="<?php echo htmlspecialchars((string)($lab['id']), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string)($lab['name_en']), ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="mb-3">
            <label><?= t('tickets_create_priority') ?></label>
            <select name="priority" class="form-select">
                <option value="low"><?= t('tickets_priority_low') ?></option>
                <option value="medium" selected><?= t('tickets_priority_medium') ?></option>
                <option value="high"><?= t('tickets_priority_high') ?></option>
                <option value="critical"><?= t('tickets_priority_critical') ?></option>
            </select>
        </div>
        <div class="mb-3">
            <label><?= t('tickets_create_description') ?></label>
            <textarea name="description" class="form-control" rows="4" required></textarea>
        </div>
        <button type="submit" class="btn btn-primary"><?= t('tickets_create_submit') ?></button>
    </form>
</div>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>