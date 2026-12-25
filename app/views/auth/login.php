<?php
// app/views/auth/login.php

$authStandalone = true;
require_once APPROOT . '/views/layouts/header.php';
if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$data        = $data ?? [];
if (!is_array($data)) $data = [];

$identifierVal = (string)($data['identifier'] ?? ($data['email'] ?? ''));
$identifierErr = (string)($data['identifier_err'] ?? ($data['email_err'] ?? ''));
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
    <div class="fw-bold text-center mb-1"><?= h(function_exists('siteName') ? siteName() : 'رِفد') ?></div>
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

      <!-- اليوزر أو الإيميل -->
      <div class="mb-3">
        <label class="auth-label" for="loginIdentifier"><?= t('login.identifier') ?></label>
        <input type="text"
               id="loginIdentifier"
               name="identifier"
               class="form-control auth-input ltr-input <?= $identifierErr !== '' ? 'is-invalid' : '' ?>"
               placeholder="<?= h(t('login.identifier_placeholder')) ?>"
               value="<?= h($identifierVal) ?>"
               autocomplete="username"
               autocapitalize="none"
               spellcheck="false"
               required
               autofocus>
        <?php if ($identifierErr !== ''): ?>
          <div class="invalid-feedback d-block"><?= h($identifierErr) ?></div>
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
                 autocomplete="current-password"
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

<?php require_once APPROOT . '/views/layouts/footer.php'; ?>