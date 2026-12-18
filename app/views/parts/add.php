<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-8">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <i class="fa fa-boxes"></i> <?= t('parts_add_title') ?>
            </div>
            <div class="card-body">
                <form action="<?php echo URLROOT; ?>/index.php?page=parts/add" method="post">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    
                    <div class="mb-3">
                        <label><?= t('parts_name_bilingual') ?></label>
                        <input type="text" name="name" class="form-control" placeholder="<?= t('parts_name_example_placeholder') ?>" required>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label><?= t('parts_category_bilingual') ?></label>
                            <select name="category" class="form-select">
                                <option value="Cables"><?= t('parts_cat_cables') ?></option>
                                <option value="Peripherals"><?= t('parts_cat_peripherals') ?></option>
                                <option value="Components"><?= t('parts_cat_components') ?></option>
                                <option value="Consumables"><?= t('parts_cat_consumables') ?></option>
                                <option value="Other"><?= t('parts_cat_other') ?></option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label><?= t('parts_storage_location') ?></label>
                            <select name="location_id" class="form-select">
                                <option value=""><?= t('parts_general_store') ?></option>
                                <?php if(isset($data['locations'])): ?>
                                    <?php foreach($data['locations'] as $loc): ?>
                                        <option value="<?php echo htmlspecialchars((string)($loc['id']), ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string)($loc['name_en']), ENT_QUOTES, 'UTF-8'); ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label><?= t('parts_current_qty') ?></label>
                            <input type="number" name="quantity" class="form-control" value="1" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label><?= t('parts_low_alert_label') ?></label>
                            <input type="number" name="min_stock" class="form-control" value="5">
                            <small class="text-muted"><?= t('parts_low_alert_hint') ?></small>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label><?= t('parts_extra_description') ?></label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-success"><?= t('parts_save') ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>