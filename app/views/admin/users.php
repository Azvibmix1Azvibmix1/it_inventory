<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="row">
    <div class="col-md-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <i class="fa fa-user-plus"></i> <?= t('users_add_title') ?>
            </div>
            <div class="card-body">
                <form action="<?php echo URLROOT; ?>/index.php?page=users/add" method="post">
                    
                    <div class="mb-3">
                        <label><?= t('users_full_name') ?></label>
                        <input type="text" name="full_name" class="form-control" placeholder="<?= t('users_admin_full_name_placeholder') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label><?= t('users_admin_username') ?></label>
                        <input type="text" name="username" class="form-control" placeholder="<?= t('users_admin_username_placeholder') ?>" required>
                    </div>

                    <div class="mb-3">
                        <label><?= t('users_password') ?></label>
                        <input type="password" name="password" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label><?= t('users_admin_role') ?></label>
                        <select name="role" class="form-select">
                            <option value="employee"><?= t('users_role_user') ?></option>
                            <option value="admin"><?= t('users_admin_role_administrator') ?></option>
                        </select>
                    </div>

                    <div class="mb-3 form-check">
                        <input type="checkbox" name="can_add_item" class="form-check-input" id="permCheck" checked>
                        <label class="form-check-label" for="permCheck"><?= t('users_admin_can_add_assets') ?></label>
                    </div>

                    <div class="d-grid">
                        <button type="submit" class="btn btn-success"><?= t('users_admin_create_user') ?></button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <?php flash('user_msg'); ?>

        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white">
                <i class="fa fa-users"></i> <?= t('users_admin_system_users') ?>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle">
                        <thead>
                            <tr>
                                <th><?= t('users_admin_col_name_username') ?></th>
                                <th><?= t('users_admin_role') ?></th>
                                <th><?= t('users_admin_col_permissions') ?></th>
                                <th><?= t('users_col_actions') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if(!empty($data['users'])): ?>
                                <?php foreach($data['users'] as $user): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo $user['full_name']; ?></strong><br>
                                        <small class="text-muted">@<?php echo $user['username']; ?></small>
                                    </td>
                                    <td>
                                        <?php if($user['role'] == 'admin'): ?>
                                            <span class="badge bg-danger"><?= t('users_admin_badge_admin') ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-info text-dark"><?= t('users_role_user') ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($user['can_add_item']): ?>
                                            <i class="fa fa-check text-success"></i> <?= t('users_admin_add_items') ?>
                                        <?php else: ?>
                                            <i class="fa fa-times text-muted"></i> <?= t('users_admin_no_access') ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if($_SESSION['user_id'] != $user['id']): // لا يحذف نفسه ?>
                                            <a href="<?php echo URLROOT; ?>/index.php?page=users/delete&id=<?php echo $user['id']; ?>" 
   onclick="return confirm(<?= json_encode(t('users_admin_delete_confirm'), JSON_UNESCAPED_UNICODE) ?>);" 
   class="btn btn-sm btn-outline-danger">
    <i class="fa fa-trash"></i>
</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-center"><?= t('users_admin_empty') ?></td>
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