<?php
// app/views/users/profile.php

if (session_status() === PHP_SESSION_NONE) {
  session_start();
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
  $dbErr = 'تعذر الاتصال بقاعدة البيانات: ' . $e->getMessage();
}

// ===== 2) المسارات =====
$publicDir = defined('APPROOT')
  ? dirname(APPROOT) . '/public'
  : (realpath(__DIR__ . '/../../../public') ?: (__DIR__ . '/../../../public'));

$uploadDir     = rtrim($publicDir, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'avatars' . DIRECTORY_SEPARATOR;
$urlRoot       = defined('URLROOT') ? rtrim(URLROOT, '/') : '';
$avatarUrlBase = ($urlRoot !== '' ? $urlRoot . '/' : '') . 'uploads/avatars/';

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
    $errors[] = 'خطأ أثناء جلب بيانات الحساب: ' . $e->getMessage();
  }
}

// ===== 3) معالجة الحفظ ورفع الصورة =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_profile']) && $pdo) {
  $nameInput = trim((string)($_POST['name'] ?? ($user['name'] ?? '')));
  $email     = trim((string)($_POST['email'] ?? ($user['email'] ?? '')));
  $phone     = trim((string)($_POST['phone'] ?? ''));
  $lang      = in_array($_POST['lang'] ?? 'ar', ['ar', 'en'], true) ? $_POST['lang'] : 'ar';
  $dark_mode = isset($_POST['dark_mode']) ? 1 : 0;
  $newPass   = (string)($_POST['new_password'] ?? '');

  $oldAvatar   = (string)($user['avatar'] ?? 'default.png');
  $avatar_path = $oldAvatar !== '' ? $oldAvatar : 'default.png';

  // التحقق من رفع صورة جديدة
  if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
    $upErr = (int)$_FILES['avatar']['error'];

    if ($upErr !== UPLOAD_ERR_OK) {
      $errMap = [
        UPLOAD_ERR_INI_SIZE   => 'حجم الصورة أكبر من الحد المسموح في إعدادات السيرفر (upload_max_filesize).',
        UPLOAD_ERR_FORM_SIZE  => 'حجم الصورة أكبر من الحد المسموح في النموذج.',
        UPLOAD_ERR_PARTIAL    => 'تم رفع جزء من الصورة فقط، حاول مرة ثانية.',
        UPLOAD_ERR_NO_TMP_DIR => 'مجلد الملفات المؤقتة (tmp) غير موجود في السيرفر.',
        UPLOAD_ERR_CANT_WRITE => 'تعذر كتابة الصورة على القرص، تأكد من صلاحيات المجلد.',
      ];
      $errors[] = $errMap[$upErr] ?? ('فشل رفع الصورة (كود الخطأ: ' . $upErr . ').');
    } else {
      $maxSize = 5 * 1024 * 1024; // 5MB
      $tmpPath = (string)$_FILES['avatar']['tmp_name'];
      $orig    = (string)$_FILES['avatar']['name'];
      $size    = (int)$_FILES['avatar']['size'];
      $ext     = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
      $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

      if ($size > $maxSize) {
        $errors[] = 'حجم الصورة كبير، الحد الأقصى 5 ميجابايت.';
      } elseif (!in_array($ext, $allowed, true)) {
        $errors[] = 'صيغة الصورة غير مدعومة. الصيغ المسموحة: JPG, PNG, GIF, WEBP.';
      } else {
        // فحص نوع الملف الفعلي للأمان
        $mimeOk = true;
        if (function_exists('finfo_open')) {
          $finfo = finfo_open(FILEINFO_MIME_TYPE);
          $mime  = $finfo ? finfo_file($finfo, $tmpPath) : '';
          if ($finfo) finfo_close($finfo);
          $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
          if ($mime && !in_array($mime, $allowedMimes, true)) {
            $mimeOk = false;
          }
        }

        if (!$mimeOk) {
          $errors[] = 'الملف المرفوع ليس صورة صالحة.';
        } else {
          if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
            $errors[] = 'تعذر إنشاء مجلد الصور: ' . $uploadDir;
          } elseif (!is_writable($uploadDir)) {
            $errors[] = 'مجلد الصور غير قابل للكتابة: ' . $uploadDir;
          } else {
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
              $errors[] = 'فشل نقل الصورة لمجلد الحفظ. تأكد من صلاحيات: ' . $uploadDir;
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
          $errors[] = 'كلمة المرور الجديدة يجب أن تكون 6 أحرف على الأقل.';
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

        // إعادة جلب البيانات المحدثة للعرض المباشر
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC) ?: $user;

        $success = 'تم حفظ بياناتك وصورتك الشخصية بنجاح.';
      }
    } catch (PDOException $e) {
      $errors[] = 'خطأ أثناء الحفظ في قاعدة البيانات: ' . $e->getMessage();
    }
  }
}

// ===== 4) تجهيز رابط الصورة للعرض =====
$avatarFile = basename((string)($user['avatar'] ?? ''));
$hasAvatar  = ($avatarFile !== '' && $avatarFile !== 'default.png' && is_file($uploadDir . $avatarFile));

// صورة افتراضية SVG نظيفة بدل default.png المكسورة
$defaultSvg = 'data:image/svg+xml;utf8,' . rawurlencode(
  '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120">'
  . '<rect width="120" height="120" fill="#1E3A5F"/>'
  . '<circle cx="60" cy="46" r="22" fill="#C8A24A"/>'
  . '<path d="M22 108c4-22 20-34 38-34s34 12 38 34" fill="#C8A24A"/>'
  . '</svg>'
);

$avatarSrc = $hasAvatar
  ? ($avatarUrlBase . rawurlencode($avatarFile) . '?t=' . filemtime($uploadDir . $avatarFile))
  : $defaultSvg;

$backUrl = ($urlRoot !== '' ? $urlRoot . '/' : '') . 'index.php?page=dashboard/index';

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
        <i class="bi bi-person-circle text-primary ms-2"></i> الملف الشخصي
      </h1>
      <div class="page-sub">إدارة بيانات حسابك، صورتك الشخصية، وتفضيلات النظام.</div>
    </div>

    <div class="page-actions no-print">
      <a href="<?= h($backUrl) ?>" class="btn btn-light border btn-soft">
        <i class="bi bi-arrow-right ms-1"></i> رجوع للوحة التحكم
      </a>
    </div>
  </div>

  <?php if ($dbErr !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show flash-banner" role="alert">
      <i class="bi bi-exclamation-octagon-fill flash-ico"></i>
      <div class="flex-grow-1"><?= h($dbErr) ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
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
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
    </div>
  <?php endif; ?>

  <?php if ($success !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show flash-banner" role="alert">
      <i class="bi bi-check-circle-fill flash-ico"></i>
      <div class="flex-grow-1"><?= h($success) ?></div>
      <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="إغلاق"></button>
    </div>
  <?php endif; ?>

  <?php if (function_exists('flash')) { flash('profile_msg'); flash('access_denied'); } ?>

  <form method="POST" enctype="multipart/form-data" autocomplete="off">
    <?= function_exists('csrf_field') ? csrf_field() : '' ?>

    <div class="row g-3">

      <!-- بطاقة الصورة الشخصية -->
      <div class="col-12 col-lg-4">
        <div class="cardx h-100">
          <div class="cardx-body text-center d-flex flex-column align-items-center justify-content-center py-4">

            <div class="position-relative mb-3" style="width: 148px; height: 148px;">
              <img src="<?= h($avatarSrc) ?>"
                   alt="الصورة الشخصية"
                   id="previewImg"
                   class="rounded-circle object-fit-cover w-100 h-100"
                   style="border: 4px solid var(--border); box-shadow: var(--shadow2);">

              <label for="avatarUpload"
                     class="btn btn-primary rounded-circle position-absolute bottom-0 end-0 d-grid p-0"
                     style="width: 40px; height: 40px; place-items: center; cursor: pointer; box-shadow: var(--shadow2);"
                     title="تغيير الصورة الشخصية">
                <i class="bi bi-camera-fill"></i>
              </label>

              <input type="file"
                     name="avatar"
                     id="avatarUpload"
                     accept="image/jpeg,image/png,image/gif,image/webp"
                     style="display: none;"
                     onchange="previewFile(this)">
            </div>

            <h5 class="fw-bold mb-1"><?= h($user['name'] ?? 'مستخدم') ?></h5>
            <div class="td-muted small mb-2" dir="ltr"><?= h($user['email'] ?? '') ?></div>

            <span class="badgex ok mb-3">
              <i class="bi bi-person-badge"></i>
              <?= h($user['job_title'] ?? ($user['role'] ?? 'موظف IT')) ?>
            </span>

            <div class="help text-center" id="avatarHint">
              اضغط أيقونة الكاميرا لاختيار صورة (JPG, PNG, WEBP — حتى 5MB)، ثم اضغط «حفظ التغييرات».
            </div>

          </div>
        </div>
      </div>

      <!-- بطاقة البيانات والإعدادات -->
      <div class="col-12 col-lg-8">
        <div class="cardx">
          <div class="card-header d-flex align-items-center gap-2">
            <i class="bi bi-person-lines-fill text-primary"></i>
            <span>المعلومات الأساسية</span>
          </div>

          <div class="cardx-body">
            <div class="row g-3 mb-4">
              <div class="col-12 col-md-6">
                <label class="form-label fw-bold">الاسم الكامل</label>
                <input type="text" name="name" class="form-control input-soft"
                       value="<?= h($user['name'] ?? '') ?>" required>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold">البريد الإلكتروني</label>
                <input type="email" name="email" class="form-control input-soft ltr-input"
                       value="<?= h($user['email'] ?? '') ?>" required>
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold">رقم الهاتف</label>
                <input type="text" name="phone" class="form-control input-soft ltr-input"
                       placeholder="05xxxxxxxx"
                       value="<?= h($user['phone'] ?? '') ?>">
              </div>

              <div class="col-12 col-md-6">
                <label class="form-label fw-bold">اللغة المفضلة</label>
                <select name="lang" class="form-select select-soft">
                  <option value="ar" <?= ($user['lang'] ?? 'ar') === 'ar' ? 'selected' : '' ?>>العربية</option>
                  <option value="en" <?= ($user['lang'] ?? 'ar') === 'en' ? 'selected' : '' ?>>English</option>
                </select>
              </div>
            </div>

            <div class="border-top pt-3 mb-3 d-flex align-items-center gap-2 fw-bold">
              <i class="bi bi-shield-lock text-primary"></i>
              <span>الأمان والمظهر</span>
            </div>

            <div class="row g-3 align-items-center">
              <div class="col-12 col-md-6">
                <label class="form-label fw-bold">كلمة المرور الجديدة</label>
                <input type="password" name="new_password" class="form-control input-soft ltr-input"
                       placeholder="for example : Password">
                <div class="help">6 أحرف على الأقل عند التغيير.</div>
              </div>

              <div class="col-12 col-md-6">
                <div class="form-check form-switch d-flex align-items-center gap-3 m-0 p-0">
                  <input class="form-check-input m-0"
                         type="checkbox"
                         name="dark_mode"
                         id="darkModeSwitch"
                         <?= !empty($user['dark_mode']) ? 'checked' : '' ?>
                         style="width: 3em; height: 1.5em; cursor: pointer;">
                  <label class="form-check-label fw-bold" for="darkModeSwitch" style="cursor: pointer;">
                    <i class="bi bi-moon-stars ms-1 text-warning"></i> تفعيل الوضع الليلي
                  </label>
                </div>
              </div>
            </div>

            <div class="mt-4 pt-3 border-top d-flex align-items-center gap-2 flex-wrap no-print">
              <button type="submit" name="save_profile" value="1" class="btn btn-primary btn-soft">
                <i class="bi bi-check2-circle ms-1"></i> حفظ التغييرات
              </button>
            </div>
          </div>
        </div>
      </div>

    </div>
  </form>

</div>

<script>
function previewFile(input) {
  const preview = document.getElementById('previewImg');
  const hint    = document.getElementById('avatarHint');
  const file    = input && input.files ? input.files[0] : null;
  if (!file || !preview) return;

  const reader = new FileReader();
  reader.onload = function (e) {
    preview.src = e.target.result;
    if (hint) {
      hint.innerHTML = '<span class="text-primary fw-bold"><i class="bi bi-info-circle ms-1"></i> تم اختيار الصورة — اضغط «حفظ التغييرات» لتثبيتها.</span>';
    }
  };
  reader.readAsDataURL(file);
}
</script>

<?php
if (defined('APPROOT')) {
  require_once APPROOT . '/views/layouts/footer.php';
} else {
  require_once __DIR__ . '/../layouts/footer.php';
}