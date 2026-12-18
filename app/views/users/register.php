<?php require_once APPROOT . '/views/layouts/header.php'; ?>

<div class="row justify-content-center">
    <div class="col-md-6">
        <div class="card shadow-lg border-0 mt-5">
            
            <div class="card-header <?php echo htmlspecialchars((string)(isset($_SESSION['user_id']) ? 'bg-primary' : 'bg-success'), ENT_QUOTES, 'UTF-8'); ?> text-white text-center py-3">
                <h3 class="mb-0">
                    <?php if(isset($_SESSION['user_id'])): ?>
                        <i class="fa fa-user-plus"></i> <?= t('users_register_add_employee') ?>
                    <?php else: ?>
                        <i class="fa fa-user-plus"></i> <?= t('users_register_create_account') ?>
                    <?php endif; ?>
                </h3>
            </div>
            
            <div class="card-body p-4">
                
                <p class="text-center text-muted mb-4"><?= t('users_register_fill_required') ?></p>

                <form action="<?php echo URLROOT; ?>/index.php?page=users/register" method="post">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
                    
                    <div class="mb-3">
                        <label class="form-label"><?= t('users_full_name') ?> <span class="text-danger">*</span></label>
                        <input type="text" name="username" class="form-control <?php echo (!empty($data['name_err'])) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars((string)($data['username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="invalid-feedback"><?php echo htmlspecialchars((string)($data['name_err']), ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= t('users_email') ?> <span class="text-danger">*</span></label>
                        <input type="email" name="email" class="form-control <?php echo (!empty($data['email_err'])) ? 'is-invalid' : ''; ?>" value="<?php echo htmlspecialchars((string)($data['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        <span class="invalid-feedback"><?php echo htmlspecialchars((string)($data['email_err']), ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label"><?= t('users_role_label_add') ?> <span class="text-danger">*</span></label>
                        <select name="role" class="form-select">
                            <option value="user"><?= t('users_register_role_user_option') ?></option>
                            <option value="admin"><?= t('users_register_role_admin_option') ?></option>
                        </select>
                        <div class="form-text text-muted"><?= t('users_register_admin_warning') ?></div>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= t('users_password') ?> <span class="text-danger">*</span></label>
                            <input type="password" name="password" class="form-control <?php echo (!empty($data['password_err'])) ? 'is-invalid' : ''; ?>" value="">
                            <span class="invalid-feedback"><?php echo htmlspecialchars((string)($data['password_err']), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>

                        <div class="col-md-6 mb-3">
                            <label class="form-label"><?= t('users_confirm_password') ?> <span class="text-danger">*</span></label>
                            <input type="password" name="confirm_password" class="form-control <?php echo (!empty($data['confirm_password_err'])) ? 'is-invalid' : ''; ?>" value="">
                            <span class="invalid-feedback"><?php echo htmlspecialchars((string)($data['confirm_password_err']), ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                    </div>

                    <div class="d-grid gap-2 mt-3">
                        <button type="submit" class="btn <?php echo htmlspecialchars((string)(isset($_SESSION['user_id']) ? 'btn-primary' : 'btn-success'), ENT_QUOTES, 'UTF-8'); ?> btn-lg">
                            <i class="fa fa-save"></i> <?= t('users_save_data') ?>
                        </button>
                        
                        <?php if(!isset($_SESSION['user_id'])): ?>
                            <a href="<?php echo URLROOT; ?>/index.php?page=users/login" class="btn btn-outline-secondary">
                                <?= t('users_register_have_account') ?>
                            </a>
                        <?php else: ?>
                            <a href="<?php echo URLROOT; ?>/index.php?page=users/index" class="btn btn-outline-secondary">
                                <i class="fa fa-times"></i> <?= t('users_register_cancel_back') ?>
                            </a>
                        <?php endif; ?>
                    </div>

                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>