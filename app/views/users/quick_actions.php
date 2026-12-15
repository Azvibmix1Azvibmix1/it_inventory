<?php
// app/views/users/quick_actions.php — مودالا إعادة كلمة المرور وتغيير الدور
// المتغيرات المتوقعة: $qaRoleOptions, $qaReturnTo, $qaReturnQuery, $qaUrlRoot

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

$qaRoleOptions = isset($qaRoleOptions) && is_array($qaRoleOptions) ? $qaRoleOptions : [];
$qaReturnTo    = ($qaReturnTo ?? 'index') === 'show' ? 'show' : 'index';
$qaReturnQuery = (string)($qaReturnQuery ?? '');
$qaUrlRoot     = isset($qaUrlRoot) ? rtrim((string)$qaUrlRoot, '/') : (defined('URLROOT') ? rtrim(URLROOT, '/') : '.');
?>

<!-- إعادة تعيين كلمة المرور -->
<div class="modal fade" id="quickResetPasswordModal" tabindex="-1" aria-hidden="true"
     aria-labelledby="quickResetPasswordTitle">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="POST" action="<?= h($qaUrlRoot . '/index.php?page=users/reset_password') ?>"
            id="quickResetPasswordForm" autocomplete="off">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" id="quickResetPasswordUserId" value="">
        <input type="hidden" name="return_to" value="<?= h($qaReturnTo) ?>">
        <input type="hidden" name="return_query" value="<?= h($qaReturnQuery) ?>">

        <div class="modal-header">
          <h5 class="modal-title" id="quickResetPasswordTitle">
            <i class="bi bi-key text-primary ms-1"></i>
            <span id="quickResetPasswordHeading"><?= h(t('users_card_reset_password')) ?></span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"
                  aria-label="<?= h(t('users_close')) ?>"></button>
        </div>

        <div class="modal-body">
          <div class="alert alert-warning small">
            <i class="bi bi-shield-lock ms-1"></i> <?= h(t('users_quick_password_help')) ?>
          </div>

          <label class="form-label fw-bold" for="quickResetPasswordNew">
            <?= h(t('users_quick_password_new')) ?>
          </label>
          <div class="input-group mb-3">
            <input type="text" class="form-control input-soft" id="quickResetPasswordNew"
                   name="new_password" minlength="8" required dir="ltr"
                   autocomplete="off" spellcheck="false">
            <button type="button" class="btn btn-light border" id="quickResetPasswordToggle"
                    title="<?= h(t('users_quick_password_show_hide')) ?>"
                    aria-label="<?= h(t('users_quick_password_show_hide')) ?>">
              <i class="bi bi-eye-slash"></i>
            </button>
            <button type="button" class="btn btn-light border" id="quickResetPasswordCopy">
              <i class="bi bi-clipboard ms-1"></i> <?= h(t('users_quick_password_copy')) ?>
            </button>
          </div>

          <label class="form-label fw-bold" for="quickResetPasswordConfirm">
            <?= h(t('users_quick_password_confirm')) ?>
          </label>
          <input type="text" class="form-control input-soft mb-3" id="quickResetPasswordConfirm"
                 name="confirm_password" minlength="8" required dir="ltr"
                 autocomplete="off" spellcheck="false">

          <button type="button" class="btn btn-outline-primary btn-soft" id="quickResetPasswordGenerate">
            <i class="bi bi-stars ms-1"></i> <?= h(t('users_quick_password_generate')) ?>
          </button>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-light border btn-soft" data-bs-dismiss="modal">
            <?= h(t('users_close')) ?>
          </button>
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-key ms-1"></i> <?= h(t('users_quick_password_submit')) ?>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- تغيير الدور -->
<div class="modal fade" id="quickChangeRoleModal" tabindex="-1" aria-hidden="true"
     aria-labelledby="quickChangeRoleTitle">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="POST" action="<?= h($qaUrlRoot . '/index.php?page=users/change_role') ?>"
            id="quickChangeRoleForm">
        <?= function_exists('csrf_field') ? csrf_field() : '' ?>
        <input type="hidden" name="id" id="quickChangeRoleUserId" value="">
        <input type="hidden" name="return_to" value="<?= h($qaReturnTo) ?>">
        <input type="hidden" name="return_query" value="<?= h($qaReturnQuery) ?>">

        <div class="modal-header">
          <h5 class="modal-title" id="quickChangeRoleTitle">
            <i class="bi bi-person-badge text-primary ms-1"></i>
            <span id="quickChangeRoleHeading"><?= h(t('users_quick_change_role')) ?></span>
          </h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"
                  aria-label="<?= h(t('users_close')) ?>"></button>
        </div>

        <div class="modal-body">
          <div class="small mb-3">
            <span class="td-muted fw-bold"><?= h(t('users_quick_role_current')) ?>:</span>
            <span class="badgex info" id="quickChangeRoleCurrent">—</span>
          </div>

          <label class="form-label fw-bold" for="quickChangeRoleSelect">
            <?= h(t('users_quick_role_new')) ?>
          </label>
          <select class="form-select select-soft mb-3" id="quickChangeRoleSelect" name="role" required>
            <?php foreach ($qaRoleOptions as $slug => $label): ?>
              <option value="<?= h($slug) ?>"><?= h($label) ?></option>
            <?php endforeach; ?>
          </select>

          <div class="alert alert-info small mb-0">
            <i class="bi bi-info-circle ms-1"></i> <?= h(t('users_quick_role_help')) ?>
          </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-light border btn-soft" data-bs-dismiss="modal">
            <?= h(t('users_close')) ?>
          </button>
          <button type="submit" class="btn btn-primary btn-soft">
            <i class="bi bi-person-badge ms-1"></i> <?= h(t('users_quick_role_submit')) ?>
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
(function () {
  var passwordHeadingTpl = <?= json_encode(t('users_quick_password_for', ['name' => '__NAME__']), JSON_UNESCAPED_UNICODE) ?>;
  var passwordConfirmTpl = <?= json_encode(t('users_quick_password_confirm_submit', ['name' => '__NAME__']), JSON_UNESCAPED_UNICODE) ?>;
  var roleHeadingTpl = <?= json_encode(t('users_quick_role_for', ['name' => '__NAME__']), JSON_UNESCAPED_UNICODE) ?>;
  var roleConfirmTpl = <?= json_encode(t('users_quick_role_confirm_submit', ['name' => '__NAME__']), JSON_UNESCAPED_UNICODE) ?>;
  var copiedText = <?= json_encode(t('users_quick_password_copied'), JSON_UNESCAPED_UNICODE) ?>;
  var copyText = <?= json_encode(t('users_quick_password_copy'), JSON_UNESCAPED_UNICODE) ?>;

  var passwordUserName = '';
  var roleUserName = '';

  function fillTemplate(tpl, name) {
    return String(tpl).split('__NAME__').join(name || '');
  }

  document.addEventListener('click', function (event) {
    var passwordBtn = event.target.closest('[data-quick-reset-password]');
    if (passwordBtn) {
      passwordUserName = passwordBtn.getAttribute('data-user-name') || '';
      document.getElementById('quickResetPasswordUserId').value = passwordBtn.getAttribute('data-user-id') || '';
      document.getElementById('quickResetPasswordHeading').textContent = fillTemplate(passwordHeadingTpl, passwordUserName);
      document.getElementById('quickResetPasswordNew').value = '';
      document.getElementById('quickResetPasswordConfirm').value = '';
    }

    var roleBtn = event.target.closest('[data-quick-change-role]');
    if (roleBtn) {
      roleUserName = roleBtn.getAttribute('data-user-name') || '';
      document.getElementById('quickChangeRoleUserId').value = roleBtn.getAttribute('data-user-id') || '';
      document.getElementById('quickChangeRoleHeading').textContent = fillTemplate(roleHeadingTpl, roleUserName);
      document.getElementById('quickChangeRoleCurrent').textContent = roleBtn.getAttribute('data-current-role-label') || '—';
      var select = document.getElementById('quickChangeRoleSelect');
      select.value = roleBtn.getAttribute('data-current-role') || '';
    }
  });

  function randomChar(chars) {
    var values = new Uint32Array(1);
    var limit = Math.floor(4294967296 / chars.length) * chars.length;
    do {
      window.crypto.getRandomValues(values);
    } while (values[0] >= limit);
    return chars.charAt(values[0] % chars.length);
  }

  function generatePassword() {
    var groups = [
      'ABCDEFGHJKLMNPQRSTUVWXYZ',
      'abcdefghijkmnpqrstuvwxyz',
      '23456789',
      '!@#$%^&*()-_=+'
    ];
    var all = groups.join('');
    var chars = groups.map(randomChar);
    while (chars.length < 16) {
      chars.push(randomChar(all));
    }
    for (var i = chars.length - 1; i > 0; i--) {
      var values = new Uint32Array(1);
      window.crypto.getRandomValues(values);
      var j = values[0] % (i + 1);
      var tmp = chars[i];
      chars[i] = chars[j];
      chars[j] = tmp;
    }
    return chars.join('');
  }

  var passwordInput = document.getElementById('quickResetPasswordNew');
  var confirmInput = document.getElementById('quickResetPasswordConfirm');
  var generateBtn = document.getElementById('quickResetPasswordGenerate');
  var copyBtn = document.getElementById('quickResetPasswordCopy');
  var toggleBtn = document.getElementById('quickResetPasswordToggle');

  if (generateBtn) {
    generateBtn.addEventListener('click', function () {
      var generated = generatePassword();
      passwordInput.value = generated;
      confirmInput.value = generated;
      passwordInput.type = 'text';
      confirmInput.type = 'text';
      passwordInput.focus();
      passwordInput.select();
    });
  }

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function () {
      var nextType = passwordInput.type === 'password' ? 'text' : 'password';
      passwordInput.type = nextType;
      confirmInput.type = nextType;
      toggleBtn.innerHTML = '<i class="bi ' + (nextType === 'password' ? 'bi-eye' : 'bi-eye-slash') + '"></i>';
    });
  }

  if (copyBtn) {
    copyBtn.addEventListener('click', function () {
      if (!passwordInput.value) return;
      function done() {
        copyBtn.innerHTML = '<i class="bi bi-check2 ms-1"></i> ' + copiedText;
        window.setTimeout(function () {
          copyBtn.innerHTML = '<i class="bi bi-clipboard ms-1"></i> ' + copyText;
        }, 1600);
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(passwordInput.value).then(done).catch(function () {
          passwordInput.select();
          document.execCommand('copy');
          done();
        });
      } else {
        passwordInput.select();
        document.execCommand('copy');
        done();
      }
    });
  }

  var passwordModal = document.getElementById('quickResetPasswordModal');
  if (passwordModal) {
    passwordModal.addEventListener('hidden.bs.modal', function () {
      passwordInput.value = '';
      confirmInput.value = '';
    });
  }

  var passwordForm = document.getElementById('quickResetPasswordForm');
  if (passwordForm) {
    passwordForm.addEventListener('submit', function (event) {
      if (!window.confirm(fillTemplate(passwordConfirmTpl, passwordUserName))) {
        event.preventDefault();
      }
    });
  }

  var roleForm = document.getElementById('quickChangeRoleForm');
  if (roleForm) {
    roleForm.addEventListener('submit', function (event) {
      if (!window.confirm(fillTemplate(roleConfirmTpl, roleUserName))) {
        event.preventDefault();
      }
    });
  }
})();
</script>
