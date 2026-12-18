<?php
// app/views/auth/login.php

$authStandalone = true;
if (function_exists('trap')) trap('login-10', 'login view before header');
require_once APPROOT . '/views/layouts/header.php';
if (function_exists('trap')) trap('login-11', 'login view after header');

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$data        = $data ?? [];
if (!is_array($data)) $data = [];

$emailVal    = (string)($data['email'] ?? '');
$emailErr    = (string)($data['email_err'] ?? '');
$passwordErr = (string)($data['password_err'] ?? '');
?>

<div class="login-wrap">
  <div class="login-card">

    <!-- الشعار العلوي -->
    <?php $loginLogoUrl = function_exists('brandLogoUrl') ? brandLogoUrl() : (function_exists('siteLogoUrl') ? siteLogoUrl() : null); ?>
    <?php $loginLogoIsDefault = function_exists('brandLogoIsDefault') ? brandLogoIsDefault() : false; ?>
    <div class="login-logo-box<?= $loginLogoIsDefault ? ' login-logo-box--default' : '' ?>"<?= ($loginLogoUrl && !$loginLogoIsDefault) ? ' style="background:#fff;"' : '' ?>>
      <?php if ($loginLogoUrl) { ?>
        <img src="<?= h($loginLogoUrl) ?>" alt="<?= h(function_exists('siteName') ? siteName() : '') ?>"
             class="<?= $loginLogoIsDefault ? 'login-logo-img--default' : 'login-logo-img--custom' ?>">
      <?php } else { ?>
        <i class="bi bi-pc-display-horizontal"></i>
      <?php } ?>
    </div>
    <div class="fw-bold text-center mb-1"><?= h(function_exists('siteName') ? siteName() : 'رَفد') ?></div>
    <?php if (function_exists('hasCustomOrgName') && hasCustomOrgName()) { ?>
      <div class="text-muted small text-center mb-2"><?= h(orgName()) ?></div>
    <?php } ?>

    <h1 class="login-heading"><?= t('login.welcome') ?></h1>
    <p class="login-sub"><?= t('login.subtitle') ?></p>

    <?php
      if (function_exists('flash')) {
        flash('auth_error');
        flash('access_denied');
        flash('register_success');
      }
    ?>

    <form action="<?= url('login') ?>" method="post" autocomplete="on">
      <?= function_exists('csrf_field') ? csrf_field() : '' ?>

      <!-- البريد الإلكتروني -->
      <div class="mb-3">
        <label class="auth-label" for="loginEmail"><?= t('login.email') ?></label>
        <input type="email"
               id="loginEmail"
               name="email"
               class="form-control auth-input ltr-input <?= $emailErr !== '' ? 'is-invalid' : '' ?>"
               placeholder="name@uj.edu.sa"
               value="<?= h($emailVal) ?>"
               required
               autofocus>
        <?php if ($emailErr !== ''): ?>
          <div class="invalid-feedback d-block"><?= h($emailErr) ?></div>
        <?php endif; ?>
      </div>

      <!-- كلمة المرور + أيقونة العين داخل الحقل -->
      <div class="mb-4">
        <label class="auth-label" for="loginPassword"><?= t('login.password') ?></label>
        <div class="auth-pass-wrap">
          <input type="password"
                 id="loginPassword"
                 name="password"
                 class="form-control auth-input ltr-input <?= $passwordErr !== '' ? 'is-invalid' : '' ?>"
                 placeholder="••••••••••••"
                 required>
          <button class="auth-pass-eye"
                  type="button"
                  id="toggleLoginPass"
                  title="<?= t('login.toggle_password') ?>"
                  aria-label="<?= t('login.show_password') ?>">
            <i class="bi bi-eye-slash"></i>
          </button>
        </div>
        <?php if ($passwordErr !== ''): ?>
          <div class="invalid-feedback d-block"><?= h($passwordErr) ?></div>
        <?php endif; ?>
      </div>

      <button class="btn login-submit-btn" type="submit">
        <?= t('login.submit') ?>
      </button>
    </form>

    <div class="login-divider"><?= t('login.portal') ?></div>
    <p class="login-help-note">
      <?= t('login.no_account') ?> <a href="<?= url('register') ?>" class="fw-bold text-decoration-none"><?= t('login.register') ?></a>
    </p>

  </div>
</div>

<script>
(function () {
  const btn   = document.getElementById('toggleLoginPass');
  const input = document.getElementById('loginPassword');
  if (!btn || !input) return;

  btn.addEventListener('click', function () {
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.innerHTML = show ? '<i class="bi bi-eye"></i>' : '<i class="bi bi-eye-slash"></i>';
  });
})();
</script>

<?php if (function_exists('trap')) trap('login-12', 'login view before footer'); ?>
<?php require_once APPROOT . '/views/layouts/footer.php'; ?>