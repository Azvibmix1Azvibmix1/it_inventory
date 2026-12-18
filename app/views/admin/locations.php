<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="row">
    
    <div class="col-md-4 mb-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <i class="fa fa-map-marker-alt"></i> <?= t('locations_add_title') ?>
            </div>
            <div class="card-body">
                <form action="<?php echo URLROOT; ?>/index.php?page=locations/add" method="post">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    
                    <div class="mb-3">
                        <label><?= t('locations_admin_name_en') ?></label>
                        <input type="text" name="name_en" class="form-control" placeholder="<?= t('locations_admin_name_en_placeholder') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label><?= t('locations_name_ar') ?></label>
                        <input type="text" name="name_ar" class="form-control text-end" placeholder="<?= t('locations_admin_name_ar_placeholder') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label><?= t('locations_admin_type_label') ?></label>
                        <select name="type" class="form-select">
                            <option value="college"><?= t('locations_admin_type_college') ?></option>
                            <option value="branch"><?= t('locations_admin_type_branch') ?></option>
                            <option value="building"><?= t('locations_admin_type_building') ?></option>
                            <option value="lab"><?= t('locations_admin_type_lab') ?></option>
                            <option value="office"><?= t('locations_admin_type_office') ?></option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label><?= t('locations_admin_parent_label') ?></label>
                        <select name="parent_id" class="form-select">
                            <option value=""><?= t('locations_admin_parent_none') ?></option>
                            <?php if(!empty($data['locations'])): ?>
                                <?php foreach($data['locations'] as $loc): ?>
                                    <?php if($loc['type'] == 'college' || $loc['type'] == 'branch' || $loc['type'] == 'building'): ?>
                                        <option value="<?php echo htmlspecialchars((string)($loc['id']), ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars((string)($loc['name_en']), ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-success"><?= t('locations_save') ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        
        <?php flash('location_msg'); ?>

        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
                <span><i class="fa fa-sitemap"></i> <?= t('locations_admin_tree_title') ?></span>
                <span class="badge bg-light text-dark"><?php echo t('locations_admin_count', ['count' => count($data['locations'])]); ?></span>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th><?= t('locations_admin_col_name') ?></th>
                                <th><?= t('locations_admin_type_label') ?></th>
                                <th><?= t('locations_admin_col_parent') ?></th>
                                <th class="text-center"><?= t('locations_admin_col_actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(!empty($data['locations'])): ?>
                                <?php foreach($data['locations'] as $loc): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars((string)($loc['name_en']), ENT_QUOTES, 'UTF-8'); ?></strong><br>
                                        <small class="text-muted"><?php echo htmlspecialchars((string)($loc['name_ar']), ENT_QUOTES, 'UTF-8'); ?></small>
                                    </td>
                                    <td>
                                        <?php 
                                            // تلوين النص حسب النوع
                                            $badgeClass = 'bg-secondary';
                                            if($loc['type'] == 'college') $badgeClass = 'bg-primary';
                                            if($loc['type'] == 'lab') $badgeClass = 'bg-info text-dark';
                                        ?>
                                        <span class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars((string)(ucfirst($loc['type'])), ENT_QUOTES, 'UTF-8'); ?></span>
                                    </td>
                                    <td>
                                        <?php echo !empty($loc['parent_name']) ? htmlspecialchars((string)$loc['parent_name'], ENT_QUOTES, 'UTF-8') : '<span class="text-muted">-</span>'; ?>
                                    </td>
                                    
                                    <td class="text-center">
                                        <div class="btn-group" role="group">
                                            <a href="<?php echo URLROOT; ?>/index.php?page=locations/edit&id=<?php echo htmlspecialchars((string)($loc['id']), ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-sm btn-warning text-dark" title="<?= t('locations_edit_action') ?>">
                                                <i class="fa fa-edit"></i>
                                            </a>
                                            
                                            <form method="POST" action="<?php echo URLROOT; ?>/index.php?page=locations/delete" class="d-inline"
                                                  onsubmit="return confirm(<?= json_encode(t('locations_admin_delete_confirm'), JSON_UNESCAPED_UNICODE) ?>);">
                                                <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                                                <input type="hidden" name="id" value="<?php echo (int)$loc['id']; ?>">
                                                <button type="submit" class="btn btn-sm btn-danger" title="<?= t('locations_delete_action') ?>">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>

                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-3"><?= t('locations_admin_empty') ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>