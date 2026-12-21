<?php
// app/views/auth/register.php

$authStandalone = true;
require_once APPROOT . '/views/layouts/header.php';

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$data = $data ?? [];
if (!is_array($data)) $data = [];
?>

<div class="login-wrap">
  <div class="login-card" style="max-width: 460px;">

    <!-- الشعار العلوي -->
    <?php $registerLogoUrl = function_exists('brandLogoUrl') ? brandLogoUrl() : (function_exists('siteLogoUrl') ? siteLogoUrl() : null); ?>
    <?php $registerLogoIsDefault = function_exists('brandLogoIsDefault') ? brandLogoIsDefault() : false; ?>
    <div class="login-logo-box<?= $registerLogoIsDefault ? ' login-logo-box--default' : '' ?>"<?= ($registerLogoUrl && !$registerLogoIsDefault) ? ' style="background:#fff;"' : '' ?>>
      <?php if ($registerLogoUrl) { ?>
        <img src="<?= h($registerLogoUrl) ?>" alt="<?= h(function_exists('siteName') ? siteName() : '') ?>"
             class="<?= $registerLogoIsDefault ? 'login-logo-img--default' : 'login-logo-img--custom' ?>">
      <?php } else { ?>
        <i class="bi bi-person-plus"></i>
      <?php } ?>
    </div>
    <div class="fw-bold text-center mb-1"><?= h(function_exists('siteName') ? siteName() : 'رَفد') ?></div>
    <?php if (function_exists('hasCustomOrgName') && hasCustomOrgName()) { ?>
      <div class="text-muted small text-center mb-2"><?= h(orgName()) ?></div>
    <?php } ?>

    <h1 class="login-heading"><?= t('auth_register_title') ?></h1>
    <p class="login-sub"><?= t('auth_register_subtitle') ?></p>

    <?php
      if (function_exists('flash')) {
        flash('auth_error');
        flash('access_denied');
      }
    ?>

    <form action="<?= url('register') ?>" method="post" autocomplete="off">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>

      <!-- الاسم الكامل -->
      <div class="mb-3">
        <label class="auth-label" for="regName"><?= t('auth_full_name') ?> <span class="text-danger">*</span></label>
        <input type="text"
               id="regName"
               name="name"
               class="form-control auth-input <?= !empty($data['name_err']) ? 'is-invalid' : '' ?>"
               placeholder="<?= t('auth_name_placeholder') ?>"
               value="<?= h($data['name'] ?? '') ?>"
               required
               autofocus>
        <?php if (!empty($data['name_err'])): ?>
          <div class="invalid-feedback d-block"><?= h($data['name_err']) ?></div>
        <?php endif; ?>
      </div>

      <!-- البريد الإلكتروني -->
      <div class="mb-3">
        <label class="auth-label" for="regEmail"><?= t('auth_email') ?> <span class="text-danger">*</span></label>
        <input type="email"
               id="regEmail"
               name="email"
               class="form-control auth-input ltr-input <?= !empty($data['email_err']) ? 'is-invalid' : '' ?>"
               placeholder="name@uj.edu.sa"
               value="<?= h($data['email'] ?? '') ?>"
               required>
        <?php if (!empty($data['email_err'])): ?>
          <div class="invalid-feedback d-block"><?= h($data['email_err']) ?></div>
        <?php endif; ?>
      </div>

      <!-- اسم المستخدم (اختياري) -->
      <div class="mb-3">
        <label class="auth-label" for="regUsername"><?= t('auth_username_optional') ?></label>
        <input type="text"
               id="regUsername"
               name="username"
               class="form-control auth-input ltr-input <?= !empty($data['username_err']) ? 'is-invalid' : '' ?>"
               placeholder="<?= t('auth_username_placeholder') ?>"
               value="<?= h($data['username'] ?? '') ?>">
        <?php if (!empty($data['username_err'])): ?>
          <div class="invalid-feedback d-block"><?= h($data['username_err']) ?></div>
        <?php else: ?>
          <div class="form-text"><?= t('auth_username_login_help') ?></div>
        <?php endif; ?>
      </div>

      <!-- كلمة المرور -->
      <div class="mb-3">
        <label class="auth-label" for="regPassword"><?= t('auth_password') ?> <span class="text-danger">*</span></label>
        <div class="auth-pass-wrap">
          <input type="password"
                 id="regPassword"
                 name="password"
                 class="form-control auth-input ltr-input <?= !empty($data['password_err']) ? 'is-invalid' : '' ?>"
                 placeholder="<?= t('auth_password_placeholder') ?>"
                 required>
          <button class="auth-pass-eye" type="button" onclick="toggleAuthPass('regPassword', this)" title="<?= t('auth_toggle_password') ?>">
            <i class="bi bi-eye-slash"></i>
          </button>
        </div>
        <?php if (!empty($data['password_err'])): ?>
          <div class="invalid-feedback d-block"><?= h($data['password_err']) ?></div>
        <?php endif; ?>
      </div>

      <!-- تأكيد كلمة المرور -->
      <div class="mb-4">
        <label class="auth-label" for="regConfirm"><?= t('auth_confirm_password') ?> <span class="text-danger">*</span></label>
        <div class="auth-pass-wrap">
          <input type="password"
                 id="regConfirm"
                 name="confirm_password"
                 class="form-control auth-input ltr-input <?= !empty($data['confirm_password_err']) ? 'is-invalid' : '' ?>"
                 placeholder="<?= t('auth_confirm_password_placeholder') ?>"
                 required>
          <button class="auth-pass-eye" type="button" onclick="toggleAuthPass('regConfirm', this)" title="<?= t('auth_toggle_password') ?>">
            <i class="bi bi-eye-slash"></i>
          </button>
        </div>
        <?php if (!empty($data['confirm_password_err'])): ?>
          <div class="invalid-feedback d-block"><?= h($data['confirm_password_err']) ?></div>
        <?php endif; ?>
      </div>

      <button class="btn login-submit-btn" type="submit">
        <?= t('auth_register_submit') ?>
      </button>
    </form>

    <div class="login-divider"><?= t('auth_have_account') ?></div>
    <p class="login-help-note">
      <a href="<?= url('login') ?>" class="fw-bold text-decoration-none"><?= t('auth_back_to_login') ?></a>
    </p>

  </div>
</div>

<script>
function toggleAuthPass(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  const show = input.type === 'password';
  input.type = show ? 'text' : 'password';
  btn.innerHTML = show ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
}
</script>

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>