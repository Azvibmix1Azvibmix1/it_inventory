<?php
// app/views/users/profile.php

if (session_status() === PHP_SESSION_NONE) {
  if (function_exists('secureSessionStart')) {
    secureSessionStart();
  } else {
    session_start();
  }
}

if (!function_exists('h')) {
  function h($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
  }
}

// ===== 1) اتصال قاعدة البيانات =====
$pdo = null;
$dbErr = '';

try {
  $host = defined('DB_HOST') ? DB_HOST : 'localhost';
  $name = defined('DB_NAME') ? DB_NAME : 'it_inventory';
  $userDb = defined('DB_USER') ? DB_USER : 'root';
  $passDb = defined('DB_PASS') ? DB_PASS : '';

  $pdo = new PDO(
    "mysql:host={$host};dbname={$name};charset=utf8mb4",
    $userDb,
    $passDb,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
  );
} catch (PDOException $e) {
  $dbErr = t('users_profile_db_connect_error', ['error' => $e->getMessage()]);
}

// ===== 2) المسارات =====
$publicDir = defined('APPROOT')
  ? dirname(APPROOT) . '/public'
  : (realpath(__DIR__ . '/../../../public') ?: (__DIR__ . '/../../../public'));

$uploadDir     = rtrim($publicDir, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars' . DIRECTORY_SEPARATOR;

$user_id = (int)($_SESSION['user_id'] ?? 1);
$user    = [];
$errors  = [];
$success = '';

// جلب بيانات المستخدم
if ($pdo) {
  try {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
  } catch (PDOException $e) {
    $errors[] = t('users_profile_fetch_error', ['error' => $e->getMessage()]);
  }
}

// ===== 3) معالجة الحفظ ورفع الصورة =====
// تحقق CSRF قبل أي حفظ/رفع: النموذج يطبع التوكن، وهنا يُتحقق منه فعلياً
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile'])) {
  if (function_exists('verify_csrf')) {
    verify_csrf(url('users/profile'));
  } else {
    $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
    $postToken    = (string)($_POST['csrf_token'] ?? '');
    if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
      $errors[] = t('msg_user_invalid_request');
      $_POST = [];
    }
  }
}

// ===== التوقيع للتقارير: رفع صورة / رسم / حذف (صاحب الحساب فقط) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['signature_action']) && empty($_SESSION['impersonator'])) {
  if (function_exists('verify_csrf')) {
    verify_csrf(url('users/profile'));
  }
  $sigAction = (string)$_POST['signature_action'];
  if ($sigAction === 'delete' && function_exists('signatureDelete')) {
    $success = signatureDelete($user_id) ? t('signature_deleted') : t('signature_none_saved');
  } elseif ($sigAction === 'drawn' && function_exists('signatureValidateDataUri')) {
    $drawn = signatureValidateDataUri((string)($_POST['signature_drawn_data'] ?? ''));
    $binary = $drawn !== '' ? base64_decode(substr(strstr($drawn, ','), 1), true) : false;
    if ($binary !== false && signatureSaveBinary($user_id, $binary, 'drawn')) {
      $success = t('signature_saved');
    } else {
      $errors[] = t('signature_invalid');
    }
  } elseif ($sigAction === 'upload' && function_exists('signatureSaveBinary')) {
    $file = $_FILES['signature_file'] ?? null;
    $binary = ($file && (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
      && is_uploaded_file((string)$file['tmp_name']))
      ? @file_get_contents((string)$file['tmp_name']) : false;
    if ($binary !== false && signatureSaveBinary($user_id, $binary, 'upload')) {
      $success = t('signature_saved');
    } else {
      $errors[] = t('signature_invalid');
    }
  }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile']) && $pdo) {
  $nameInput = trim((string)($_POST['name'] ?? ($user['name'] ?? '')));
  $email     = trim((string)($_POST['email'] ?? ($user['email'] ?? '')));
  $phone     = trim((string)($_POST['phone'] ?? ''));
  $lang      = in_array($_POST['lang'] ?? 'ar', ['ar', 'en'], true) ? $_POST['lang'] : 'ar';
  $dark_mode = isset($_POST['dark_mode']) ? 1 : 0;
  $newPass   = (string)($_POST['new_password'] ?? '');
  $currentPass = (string)($_POST['current_password'] ?? '');

  // تغيير كلمة المرور يحتاج الحالية: جلسة مسروقة ما تكفي وحدها
  // لقلب الحساب. والحدّ يوقف تخمين الحالية من نفس الجلسة.
  if ($newPass !== '') {
    if (function_exists('rateLimitHit')) {
      $rateResult = rateLimitHit('profile_password_change', 'user:' . $user_id, 10, 3600);
      if (!$rateResult['allowed']) {
        $errors[] = t('msg_rate_limited', [
          'minutes' => rateLimitRetryMinutes((int)$rateResult['retry_after']),
        ]);
      }
    }
    if (empty($errors)) {
      $storedPass = (string)($user['password'] ?? '');
      $isHash = $storedPass !== '' && password_get_info($storedPass)['algo'] !== null;
      $currentOk = $isHash
        ? password_verify($currentPass, $storedPass)
        : ($storedPass !== '' && hash_equals($storedPass, $currentPass));
      if (!$currentOk) {
        $errors[] = t('users_profile_current_password_wrong');
      }
    }
  }

  $oldAvatar   = (string)($user['avatar'] ?? 'default.png');
  $avatar_path = $oldAvatar !== '' ? $oldAvatar : 'default.png';

  // التحقق من رفع صورة جديدة (ما نلمس الملفات لو فيه خطأ سابق،
  // عشان ما تنحذف الصورة القديمة ويفشل الحفظ بعدها)
  if (empty($errors) && isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
    $upErr = (int)$_FILES['avatar']['error'];

    if ($upErr !== UPLOAD_ERR_OK) {
      $errMap = [
        UPLOAD_ERR_INI_SIZE   => t('users_profile_upload_ini_size'),
        UPLOAD_ERR_FORM_SIZE  => t('users_profile_upload_form_size'),
        UPLOAD_ERR_PARTIAL    => t('users_profile_upload_partial'),
        UPLOAD_ERR_NO_TMP_DIR => t('users_profile_upload_no_tmp'),
        UPLOAD_ERR_CANT_WRITE => t('users_profile_upload_cant_write'),
      ];
      $errors[] = $errMap[$upErr] ?? t('users_profile_upload_failed', ['code' => $upErr]);
    } else {
      $maxSize = 5 * 1024 * 1024; // 5MB
      $tmpPath = (string)$_FILES['avatar']['tmp_name'];
      $orig    = (string)$_FILES['avatar']['name'];
      $size    = (int)$_FILES['avatar']['size'];
      $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
      $ext     = strtolower(pathinfo($orig, PATHINFO_EXTENSION));

      if ($size > $maxSize) {
        $errors[] = t('users_profile_upload_too_large');
      } elseif (!in_array($ext, $allowed, true) || !is_uploaded_file($tmpPath)) {
        $errors[] = t('users_profile_upload_bad_format');
      } else {
        // فحص نوع الصورة الفعلي، والامتداد المحفوظ يطلع منه مو من اسم الملف
        // (SVG برا القائمة: ممكن يحمل سكربت)
        $info = @getimagesize($tmpPath);
        $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        $mimeOk = isset($mimeMap[$mime]);
        if ($mimeOk) {
          $ext = $mimeMap[$mime];
        }

        if (!$mimeOk) {
          $errors[] = t('users_profile_upload_not_image');
        } else {
          if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
            $errors[] = t('users_profile_upload_mkdir_error', ['dir' => $uploadDir]);
          } elseif (!is_writable($uploadDir)) {
            $errors[] = t('users_profile_upload_dir_not_writable', ['dir' => $uploadDir]);
          } else {
            if (!is_file($uploadDir . '.htaccess')) {
              @file_put_contents($uploadDir . '.htaccess', "<FilesMatch \"\\.(php|phtml|phar|html?|svg)$\">\n    Require all denied\n</FilesMatch>\n");
            }
            if (!is_file($uploadDir . 'index.html')) {
              @file_put_contents($uploadDir . 'index.html', '');
            }
            $newName = 'user_' . $user_id . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
            $dest    = $uploadDir . $newName;

            if (move_uploaded_file($tmpPath, $dest)) {
              $avatar_path = $newName;

              // حذف الصورة القديمة لو موجودة وليست الافتراضية
              if ($oldAvatar !== '' && $oldAvatar !== 'default.png') {
                $oldFile = $uploadDir . basename($oldAvatar);
                if (is_file($oldFile)) {
                  @unlink($oldFile);
                }
              }
            } else {
              $errors[] = t('users_profile_upload_move_failed', ['dir' => $uploadDir]);
            }
          }
        }
      }
    }
  }

  // الحفظ في قاعدة البيانات إذا ما فيه أخطاء
  if (empty($errors)) {
    try {
      if ($newPass !== '') {
        if (mb_strlen($newPass) < 6) {
          $errors[] = t('users_profile_password_too_short');
        } else {
          $hashed = password_hash($newPass, PASSWORD_DEFAULT);
          $sql    = 'UPDATE users SET name=?, email=?, phone=?, avatar=?, lang=?, dark_mode=?, password=? WHERE id=?';
          $params = [$nameInput, $email, $phone, $avatar_path, $lang, $dark_mode, $hashed, $user_id];
        }
      } else {
        $sql    = 'UPDATE users SET name=?, email=?, phone=?, avatar=?, lang=?, dark_mode=? WHERE id=?';
        $params = [$nameInput, $email, $phone, $avatar_path, $lang, $dark_mode, $user_id];
      }

      if (empty($errors)) {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        // تحديث السيشن فوراً عشان يظهر الاسم والصورة في الهيدر
        $_SESSION['user_name']   = $nameInput;
        $_SESSION['user_email']  = $email;
        $_SESSION['user_avatar'] = $avatar_path;
        $_SESSION['lang']        = $lang;
        // كوكيز التفضيلات تتزامن مع حفظ الملف الشخصي، فتبقى اللغة
        // والثيم بعد الخروج حتى لو انحفظا من هنا مو من أزرار الهيدر.
        if (function_exists('setPreferenceCookie')) {
          setPreferenceCookie('lang', $lang, true);
          setPreferenceCookie('uj_theme_dark', $dark_mode ? '1' : '0');
        }

        // تغيّرت كلمة المرور: معرّف جلسة جديد + CSRF جديد
        // (النموذج يعاد عرضه بعدها بالتوكن الجديد)
        if ($newPass !== '' && function_exists('regenerateSessionId')) {
          regenerateSessionId(true);
        }

        // إعادة جلب البيانات المحدثة للعرض المباشر
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: $user;

        $success = t('users_profile_saved');
      }
    } catch (PDOException $e) {
      $errors[] = t('users_profile_save_error', ['error' => $e->getMessage()]);
    }
  }
}

// ===== 4) تجهيز رابط الصورة للعرض =====
// رابط الصورة عبر avatarUrl()/assetUrl() (مو URLROOT الخام:
// يضاعف /public أو ينقص مجلد localhost فتنكسر الصورة)
$resolvedAvatar = function_exists('avatarUrl') ? avatarUrl((string)($user['avatar'] ?? '')) : null;
$hasAvatar = $resolvedAvatar !== null;

// صورة افتراضية SVG نظيفة بدل default.png المكسورة
$defaultSvg = 'data:image/svg+xml;utf8,' . rawurlencode(
  '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">'
  . '<rect width="120" height="120" fill="#1E3A5F"/>'
  . '<circle cx="60" cy="46" r="22" fill="#C8A24A"/>'
  . '<path d="M22 108c4-22 20-34 38-34s34 12 38 34" fill="#C8A24A"/>'
  . '</svg>'
);

$avatarSrc = $hasAvatar ? (string)$resolvedAvatar : $defaultSvg;

$backUrl = url('dashboard/index');

// اللغة الحالية وروابط تبديلها من بطاقة التفضيلات (نفس آلية ?lang= بالهيدر)
$profileLang = function_exists('currentLang') ? currentLang() : 'ar';
$langUrlFor = function (string $lang): string {
  $params = $_GET;
  unset($params['page']);
  $params['lang'] = $lang;
  return url('users/profile', $params);
};

// ===== 5) تضمين الهيدر الموحّد =====
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/header.php';
} else {
  require_once __DIR__ . '/../layouts/header.php';
}
?>

<div class="page-shell">

  <!-- رأس الصفحة -->
  <div class="page-head">
    <div>
      <h1 class="page-title">
        <i class="bi bi-person-circle text-primary ms-2"></i> <?= t('users_profile_title') ?>
      </h1>
      <div class="page-sub"><?= t('users_profile_subtitle') ?></div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h($backUrl) ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> <?= t('users_profile_back_dashboard') ?>
      </a>
    </div>
  </div>

  <?php if ($dbErr !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show flash-banner" role="alert">
      <i class="bi bi-exclamation-octagon-fill flash-ico"></i>
      <div class="flex-grow-1"><?= h($dbErr) ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= t('users_close') ?>"></button>
    </div>
  <?php endif; ?>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-danger alert-dismissible fade show flash-banner align-items-start" role="alert">
      <i class="bi bi-exclamation-octagon-fill flash-ico mt-1"></i>
      <div class="flex-grow-1">
        <?php foreach ($errors as $err): ?>
          <div><?= h($err) ?></div>
        <?php endforeach; ?>
      </div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= t('users_close') ?>"></button>
    </div>
  <?php endif; ?>

  <?php if ($success !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show flash-banner" role="alert">
      <i class="bi bi-check-circle-fill flash-ico"></i>
      <div class="flex-grow-1"><?= h($success) ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="<?= t('users_close') ?>"></button>
    </div>
  <?php endif; ?>

  <?php if (function_exists('flash')) { flash('profile_msg'); flash('access_denied'); } ?>

  <form method="POST" enctype="multipart/form-data" autocomplete="off" id="profileForm">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>

    <div class="row g-3">

      <!-- بطاقة الصورة الشخصية -->
      <div class="col-12 col-lg-4 d-flex flex-column gap-3">
        <div class="cardx">
          <div class="cardx-body text-center d-flex flex-column align-items-center justify-content-center py-4">

            <div class="position-relative mb-3" style="width: 148px; height: 148px;">
              <img src="<?= h($avatarSrc) ?>"
                   alt="<?= t('users_profile_avatar_alt') ?>"
                   onerror="this.onerror=null;this.src='<?= h($defaultSvg) ?>';"
                   id="previewImg"
                   class="rounded-circle object-fit-cover w-100 h-100"
                   style="border: 4px solid var(--border); box-shadow: var(--shadow2);">

              <label for="avatarUpload"
                     class="btn btn-primary rounded-circle position-absolute bottom-0 end-0 d-grid p-0"
                     style="width: 40px; height: 40px; place-items: center; cursor: pointer; box-shadow: var(--shadow2);"
                     title="<?= t('users_profile_change_avatar') ?>">
                <i class="bi bi-camera-fill"></i>
              </label>

              <input type="file"
                     name="avatar"
                     id="avatarUpload"
                     accept="image/jpeg,image/png,image/gif,image/webp"
                     style="display: none;"
                     onchange="previewFile(this)">
            </div>

            <h5 class="fw-bold mb-1"><?= h($user['name'] ?? t('users_profile_default_name')) ?></h5>
            <div class="td-muted small mb-2" dir="ltr"><?= h($user['email'] ?? '') ?></div>

            <span class="badgex ok mb-3">
              <i class="bi bi-person-badge"></i>
              <?= h(trim((string)($user['job_title'] ?? '')) !== '' ? $user['job_title'] : roleDisplayName($user['role'] ?? 'user')) ?>
            </span>

            <div class="help text-center" id="avatarHint">
              <?= t('users_profile_avatar_hint') ?>
            </div>

          </div>
        </div>

        <!-- بطاقة التفضيلات: الوضع الليلي واللغة (نُقلت من القائمة الجانبية) -->
        <div class="cardx">
          <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-sliders text-primary"></i>
            <span><?= t('nav.preferences') ?></span>
          </div>
          <div class="cardx-body d-flex flex-column gap-3">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <span class="fw-bold"><i class="bi bi-moon-stars ms-1 text-warning"></i> <?= t('nav.theme') ?></span>
              <button type="button" id="themeToggle" class="btn btn-light border btn-soft" title="<?= t('nav.theme') ?>" aria-label="<?= t('nav.theme') ?>" aria-pressed="false">
                <i class="bi bi-moon-stars" id="profileThemeIcon"></i>
              </button>
            </div>
            <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
              <span class="fw-bold"><i class="bi bi-translate ms-1 text-primary"></i> <?= t('users_profile_language') ?></span>
              <div class="btn-group" role="group" aria-label="<?= t('users_profile_language') ?>">
                <a href="<?= h($langUrlFor('ar')) ?>" data-profile-lang-link class="btn btn-soft <?= $profileLang === 'ar' ? 'btn-primary' : 'btn-light border' ?>"><?= t('users_profile_lang_ar') ?></a>
                <a href="<?= h($langUrlFor('en')) ?>" data-profile-lang-link class="btn btn-soft <?= $profileLang === 'en' ? 'btn-primary' : 'btn-light border' ?>"><?= t('users_profile_lang_en') ?></a>
              </div>
            </div>
            <input type="hidden" name="lang" value="<?= h($profileLang) ?>">
            <input type="hidden" name="dark_mode" id="profileDarkInput" value="1" <?= !empty($user['dark_mode']) ? '' : 'disabled' ?>>
          </div>
        </div>
      </div>

      <!-- بطاقة البيانات والإعدادات -->
      <div class="col-12 col-lg-8">
        <div class="cardx">
          <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-person-lines-fill text-primary"></i>
            <span><?= t('users_profile_basic_info') ?></span>
          </div>

          <div class="cardx-body">
            <div class="row g-3 mb-4">
              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('users_full_name') ?></label>
                <input type="text" name="name" class="form-control input-soft"
                       value="<?= h($user['name'] ?? '') ?>" required>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('users_email') ?></label>
                <input type="email" name="email" class="form-control input-soft ltr-input"
                       value="<?= h($user['email'] ?? '') ?>" required>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('users_profile_phone') ?></label>
                <input type="text" name="phone" class="form-control input-soft ltr-input"
                       placeholder="05xxxxxxxx"
                       value="<?= h($user['phone'] ?? '') ?>">
              </div>

            </div>

            <div class="border-top pt-3 mb-3 d-flex align-items-center gap-2 fw-bold">
              <i class="bi bi-shield-lock text-primary"></i>
              <span><?= t('users_profile_security_appearance') ?></span>
            </div>

            <div class="row g-3 align-items-center">
              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('users_current_password') ?></label>
                <input type="password" name="current_password" class="form-control input-soft ltr-input"
                       autocomplete="current-password">
                <div class="help"><?= t('users_profile_current_password_help') ?></div>
              </div>
              <div class="col-12 col-md-6">
                <label class="form-label fw-bold"><?= t('users_new_password') ?></label>
                <input type="password" name="new_password" class="form-control input-soft ltr-input"
                       placeholder="<?= t('users_profile_password_placeholder') ?>">
                <div class="help"><?= t('users_profile_password_help') ?></div>
              </div>

            </div>

            <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
              <button type="submit" name="save_profile" value="1" class="btn btn-primary btn-soft">
                <i class="bi bi-check2-circle ms-1"></i> <?= t('users_profile_save') ?>
              </button>
            </div>
          </div>
        </div>
      </div>

    </div>
  </form>

  <!-- بطاقة إشعارات الجوال لهذا الجهاز -->
  <?php if (empty($_SESSION['impersonator'])): ?>
  <div class="cardx mt-3">
    <div class="card-header d-flex align-items-center gap-2">
      <i class="bi bi-bell text-primary"></i>
      <span><?= t('push_title') ?></span>
    </div>
    <div class="cardx-body">
      <div class="help mb-3"><?= t('push_desc') ?></div>
      <div class="d-flex align-items-center gap-2 flex-wrap">
        <button type="button" class="btn btn-outline-primary btn-soft push-toggle-btn" disabled>
          <i class="bi bi-bell ms-1"></i><span class="push-toggle-label"><?= t('push_enable') ?></span>
        </button>
        <span class="push-status text-muted"></span>
      </div>
      <div class="push-ios-note help mt-2" style="display:none;"><?= t('push_ios_note') ?></div>
    </div>
  </div>
  <?php endif; ?>

  <!-- بطاقة التوقيع للتقارير (تختفي أثناء المعاينة كمستخدم آخر) -->
  <?php if (empty($_SESSION['impersonator'])): ?>
  <div class="cardx mt-3">
    <div class="card-header d-flex align-items-center gap-2">
      <i class="bi bi-pen text-primary"></i>
      <span><?= t('signature_title') ?></span>
    </div>
    <div class="cardx-body">
      <div class="help mb-3"><?= t('signature_hint') ?></div>
      <?php $savedSignature = function_exists('signatureDataUri') ? signatureDataUri($user_id) : ''; ?>
      <?php if ($savedSignature !== ''): ?>
        <div class="mb-3">
          <div class="fw-bold small mb-1"><?= t('signature_current') ?></div>
          <div class="border rounded p-2 d-inline-block" style="background:#fff">
            <img src="<?= h($savedSignature) ?>" alt="" style="max-height:64px;max-width:280px;object-fit:contain">
          </div>
          <form method="POST" class="d-inline-block ms-2">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <button type="submit" name="signature_action" value="delete" class="btn btn-outline-danger btn-soft">
              <i class="bi bi-trash ms-1"></i> <?= t('signature_delete') ?>
            </button>
          </form>
        </div>
      <?php else: ?>
        <div class="help mb-3"><?= t('signature_none_saved') ?></div>
      <?php endif; ?>

      <div class="row g-3">
        <div class="col-12 col-md-5">
          <form method="POST" enctype="multipart/form-data">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <label class="form-label fw-bold" for="signatureFile"><?= t('signature_upload') ?></label>
            <input type="file" name="signature_file" id="signatureFile" class="form-control" accept="image/png,image/jpeg,image/webp" required>
            <div class="help mb-2"><?= t('signature_upload_hint') ?></div>
            <button type="submit" name="signature_action" value="upload" class="btn btn-primary btn-soft">
              <i class="bi bi-upload ms-1"></i> <?= t('signature_upload') ?>
            </button>
          </form>
        </div>
        <div class="col-12 col-md-7">
          <form method="POST" id="signatureDrawForm">
            <?= function_exists('csrf_field') ? csrf_field() : '' ?>
            <label class="form-label fw-bold"><?= t('signature_draw') ?></label>
            <div class="help mb-2"><?= t('signature_draw_hint') ?></div>
            <canvas id="signatureCanvas" width="640" height="200" class="border rounded w-100"
                    style="background:#fff;touch-action:none;max-width:640px"></canvas>
            <input type="hidden" name="signature_drawn_data" id="signatureDrawnData">
            <div class="mt-2 d-flex gap-2 flex-wrap">
              <button type="button" id="signatureClear" class="btn btn-light border btn-soft"><?= t('signature_clear') ?></button>
              <button type="submit" name="signature_action" value="drawn" class="btn btn-primary btn-soft">
                <i class="bi bi-check2-circle ms-1"></i> <?= t('signature_save_drawn') ?>
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

</div>

<script>
// لوحة رسم التوقيع: ماوس ولمس، خلفية شفافة
(function () {
  var canvas = document.getElementById('signatureCanvas');
  if (!canvas) return;
  var ctx = canvas.getContext('2d');
  ctx.lineWidth = 2.5; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#123';
  var drawing = false, dirty = false, last = null;
  function pos(e) {
    var r = canvas.getBoundingClientRect();
    return { x: (e.clientX - r.left) * canvas.width / r.width, y: (e.clientY - r.top) * canvas.height / r.height };
  }
  canvas.addEventListener('pointerdown', function (e) { drawing = true; last = pos(e); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(last.x + 0.1, last.y + 0.1); ctx.stroke(); dirty = true; canvas.setPointerCapture(e.pointerId); e.preventDefault(); });
  canvas.addEventListener('pointermove', function (e) {
    if (!drawing) return;
    var p = pos(e);
    ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke();
    last = p; dirty = true; e.preventDefault();
  });
  ['pointerup', 'pointercancel', 'pointerleave'].forEach(function (ev) {
    canvas.addEventListener(ev, function () { drawing = false; });
  });
  var clear = document.getElementById('signatureClear');
  if (clear) clear.addEventListener('click', function () { ctx.clearRect(0, 0, canvas.width, canvas.height); dirty = false; });
  var form = document.getElementById('signatureDrawForm');
  if (form) form.addEventListener('submit', function () {
    document.getElementById('signatureDrawnData').value = dirty ? canvas.toDataURL('image/png') : '';
  });
})();

function previewFile(input) {
  const preview = document.getElementById('previewImg');
  const hint    = document.getElementById('avatarHint');
  const file    = input && input.files ? input.files[0] : null;
  if (!file || !preview) return;

  const reader = new FileReader();
  reader.onload = function (e) {
    preview.src = e.target.result;
    if (hint) {
      hint.innerHTML = '<span class="text-primary fw-bold"><i class="bi bi-info-circle ms-1"></i> ' + <?= json_encode(t('users_profile_js_avatar_selected'), JSON_UNESCAPED_UNICODE) ?> + '</span>';
    }
  };
  reader.readAsDataURL(file);
}

// تبديل اللغة يعيد تحميل الصفحة: نحفظ تعديلات الحقول النصية غير
// المحفوظة ونستعيدها بعد التبديل، ونحذّر لو فيه كلمة مرور أو صورة
// جديدة لأنها لا تُحفظ بالمسودة
(function () {
  var form = document.getElementById('profileForm');
  if (!form) return;
  var KEY = 'uj_profile_draft';
  var fields = ['name', 'email', 'phone'];
  function fieldEl(name) { return form.querySelector('[name="' + name + '"]'); }

  try {
    var draft = JSON.parse(sessionStorage.getItem(KEY) || 'null');
    if (draft) {
      sessionStorage.removeItem(KEY);
      var restored = false;
      fields.forEach(function (name) {
        var el = fieldEl(name);
        if (el && typeof draft[name] === 'string' && el.value !== draft[name]) {
          el.value = draft[name];
          restored = true;
        }
      });
      if (restored) {
        var note = document.createElement('div');
        note.className = 'alert alert-info flash-banner';
        note.setAttribute('role', 'status');
        note.textContent = <?= json_encode(t('users_profile_draft_restored'), JSON_UNESCAPED_UNICODE) ?>;
        form.parentNode.insertBefore(note, form);
      }
    }
  } catch (e) {}

  form.addEventListener('submit', function () {
    try { sessionStorage.removeItem(KEY); } catch (e) {}
  });

  document.querySelectorAll('[data-profile-lang-link]').forEach(function (link) {
    link.addEventListener('click', function (e) {
      var pass = fieldEl('new_password');
      var avatar = document.getElementById('avatarUpload');
      var sensitiveDirty = (pass && pass.value !== '') || (avatar && avatar.files && avatar.files.length > 0);
      if (sensitiveDirty && !window.confirm(<?= json_encode(t('users_profile_lang_unsaved_warn'), JSON_UNESCAPED_UNICODE) ?>)) {
        e.preventDefault();
        return;
      }
      var draft = {};
      fields.forEach(function (name) {
        var el = fieldEl(name);
        if (el) draft[name] = el.value;
      });
      try { sessionStorage.setItem(KEY, JSON.stringify(draft)); } catch (err) {}
    });
  });
})();

// مزامنة زر الوضع الليلي ببطاقة التفضيلات مع الثيم الفعلي
// (التبديل نفسه يتم بسكربت الفوتر على #themeToggle، وهنا نعكس الحالة فقط)
(function () {
  var btn = document.getElementById('themeToggle');
  var icon = document.getElementById('profileThemeIcon');
  var darkInput = document.getElementById('profileDarkInput');
  if (!btn) return;
  function sync() {
    var isDark = document.body.classList.contains('theme-dark') || document.documentElement.getAttribute('data-theme') === 'dark';
    btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    btn.classList.toggle('btn-primary', isDark);
    btn.classList.toggle('btn-light', !isDark);
    btn.classList.toggle('border', !isDark);
    if (icon) icon.className = isDark ? 'bi bi-sun' : 'bi bi-moon-stars';
    if (darkInput) darkInput.disabled = !isDark;
  }
  sync();
  document.addEventListener('DOMContentLoaded', sync);
  btn.addEventListener('click', function () { setTimeout(sync, 0); });
})();
</script>

<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}