<?php 

require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow-sm">
            <div class="card-header bg-warning text-dark">
                <i class="fa fa-edit"></i> <?= t('locations_admin_edit_title') ?>
            </div>
            <div class="card-body">
                <form action="<?php echo URLROOT; ?>/index.php?page=locations/edit&id=<?php echo $data['location']['id']; ?>" method="post">
                    
                    <div class="mb-3">
                        <label><?= t('locations_admin_name_en_full') ?></label>
                        <input type="text" name="name_en" class="form-control" value="<?php echo $data['location']['name_en']; ?>" required>
                    </div>
                    
                    <div class="mb-3">
                        <label><?= t('locations_admin_name_ar_full') ?></label>
                        <input type="text" name="name_ar" class="form-control" value="<?php echo $data['location']['name_ar']; ?>" required>
                    </div>

                    <div class="mb-3">
                        <label><?= t('locations_admin_type_label') ?></label>
                        <select name="type" class="form-select" required>
                            <option value="college" <?php echo ($data['location']['type']=='college')?'selected':''; ?>><?= t('locations_admin_type_college') ?></option>
                            <option value="branch" <?php echo ($data['location']['type']=='branch')?'selected':''; ?>><?= t('locations_admin_type_branch') ?></option>
                            <option value="building" <?php echo ($data['location']['type']=='building')?'selected':''; ?>><?= t('locations_admin_type_building') ?></option>
                            <option value="lab" <?php echo ($data['location']['type']=='lab')?'selected':''; ?>><?= t('locations_admin_type_lab') ?></option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label><?= t('locations_admin_parent_main') ?></label>
                        <select name="parent_id" class="form-select">
                            <option value=""><?= t('locations_admin_parent_none_main') ?></option>
                            <?php foreach($data['all_locations'] as $loc): ?>
                                <?php if($loc['id'] != $data['location']['id']): ?>
                                    <option value="<?php echo $loc['id']; ?>" <?php echo ($data['location']['parent_id'] == $loc['id']) ? 'selected' : ''; ?>>
                                        <?php echo $loc['type'] . ': ' . $loc['name_en']; ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary"><?= t('locations_admin_save_changes') ?></button>
                        <a href="<?php echo URLROOT; ?>/index.php?page=locations" class="btn btn-secondary"><?= t('locations_cancel') ?></a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>