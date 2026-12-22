<?php

class AuthController extends Controller
{
  private $userModel;

  public function __construct()
  {
    $this->userModel = $this->model('User');
  }

  // ---------- Helpers (Views) ----------
  private function viewLogin($data)
  {
    if (defined('APPROOT') && file_exists(APPROOT . '/views/auth/login.php')) {
      $this->view('auth/login', $data);
      return;
    }
    $this->view('users/login', $data);
  }

  private function viewRegister($data)
  {
    if (defined('APPROOT') && file_exists(APPROOT . '/views/auth/register.php')) {
      $this->view('auth/register', $data);
      return;
    }
    $this->view('users/register', $data);
  }


  // ---------- Account lockout (قفل الحساب) ----------
  private function lockoutSettings(): array
  {
    $max = function_exists('suiteSetting') ? (int)suiteSetting('lockout_max_attempts', '5') : 5;
    $minutes = function_exists('suiteSetting') ? (int)suiteSetting('lockout_minutes', '15') : 15;
    return [max(0, min(50, $max)), max(1, min(1440, $minutes))];
  }

  private function clientIp(): string
  {
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
  }

  /** مفتاح القفل بصيغة وحدة وطول يناسب عمود login_attempts.email */
  private function normalizeLoginAttemptKey(string $key): string
  {
    $key = mb_strtolower(trim($key), 'UTF-8');
    return mb_strlen($key, 'UTF-8') > 190 ? 'sha256:' . hash('sha256', $key) : $key;
  }

  /**
   * الدخول باليوزر أو الإيميل، لكن القفل على الحساب نفسه:
   * المعرّف المعروف يتحول لإيميل حسابه، فالتبديل بين الطريقتين
   * ما يفتح عدّاد محاولات جديد.
   */
  private function loginLockoutKey(string $identifier): string
  {
    $key = method_exists($this->userModel, 'loginLockoutKey')
      ? $this->userModel->loginLockoutKey($identifier)
      : $identifier;
    return $this->normalizeLoginAttemptKey((string)$key);
  }

  private function ensureLoginAttemptsTable($db): void
  {
    static $done = false;
    if ($done) return;
    $done = true;
    $db->query("CREATE TABLE IF NOT EXISTS `login_attempts` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `email` VARCHAR(190) NOT NULL,
        `ip_address` VARCHAR(45) NOT NULL DEFAULT '',
        `attempts` INT NOT NULL DEFAULT 0,
        `locked_until` DATETIME NULL,
        `last_attempt_at` DATETIME NULL,
        `lock_count` INT NOT NULL DEFAULT 0,
        `last_locked_at` DATETIME NULL,
        UNIQUE KEY `uq_email_ip` (`email`, `ip_address`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->execute();
    // أعمدة التدرّج للجداول الموجودة من قبل، بدون كسرها
    foreach (['lock_count' => 'INT NOT NULL DEFAULT 0', 'last_locked_at' => 'DATETIME NULL'] as $col => $def) {
      $db->query("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'login_attempts' AND COLUMN_NAME = :c");
      $db->bind(':c', $col);
      if ((int)($db->single()->cnt ?? 0) === 0) {
        $db->query("ALTER TABLE `login_attempts` ADD COLUMN `{$col}` {$def}");
        $db->execute();
      }
    }
  }

  /**
   * مدة القفل المتدرجة: كل قفل متكرر خلال 24 ساعة يضاعف المدة
   * (حتى 8 أضعاف وبحد أقصى 4 ساعات). المشرف العام ما يتدرج عليه
   * القفل أبداً: يبقى على مدة الإعدادات الأساسية ومن نفس العنوان
   * بس، فما ينقفل برا حسابه نهائياً ولا من عنوان ثاني.
   */
  private function progressiveLockMinutes(int $baseMinutes, int $previousLocks, bool $isSuperAdmin): int
  {
    if ($isSuperAdmin || $previousLocks <= 0) {
      return $baseMinutes;
    }
    $multiplier = min(8, 2 ** min(3, $previousLocks));
    return min(240, $baseMinutes * $multiplier);
  }

  private function emailIsSuperAdmin($db, string $emailKey): bool
  {
    try {
      $db->query("SELECT role FROM users WHERE email = :email LIMIT 1");
      $db->bind(':email', $emailKey);
      $row = $db->single();
      $role = function_exists('normalizeRole')
        ? normalizeRole($row->role ?? '')
        : mb_strtolower(trim((string)($row->role ?? '')));
      return in_array($role, ['super_admin', 'superadmin'], true);
    } catch (Throwable $e) {
      return false;
    }
  }

  /** الدقائق المتبقية للقفل، أو 0 إن لم يكن مقفلاً */
  private function lockoutRemainingMinutes(string $lockoutKey): int
  {
    [$max] = $this->lockoutSettings();
    if ($max <= 0 || $lockoutKey === '') return 0;
    // رشّ كلمات مرور على حسابات كثيرة من عنوان واحد: 100 فشل
    // بـ15 دقيقة من نفس العنوان يوقف محاولاته لباقي النافذة.
    // الحد عالي عمداً عشان شبكة الجامعة المشتركة (NAT) ما تنقفل
    // من أخطاء موظفين عاديين بنفس الصباح.
    if (function_exists('rateLimitStatus')) {
      $ipStatus = rateLimitStatus('login_ip_fail', $this->clientIp(), 100, 900);
      if (!$ipStatus['allowed']) {
        return rateLimitRetryMinutes((int)$ipStatus['retry_after']);
      }
    }
    try {
      $db = new Database();
      $this->ensureLoginAttemptsTable($db);
      $db->query("SELECT locked_until FROM login_attempts WHERE email = :email AND ip_address = :ip LIMIT 1");
      $db->bind(':email', $this->normalizeLoginAttemptKey($lockoutKey));
      $db->bind(':ip', $this->clientIp());
      $row = $db->single();
      if ($row && !empty($row->locked_until)) {
        $remaining = strtotime((string)$row->locked_until) - time();
        if ($remaining > 0) {
          return max(1, (int)ceil($remaining / 60));
        }
      }
    } catch (Throwable $e) {
      error_log('[AuthController::lockoutRemaining] ' . $e->getMessage());
    }
    return 0;
  }

  private function recordFailedLogin(string $lockoutKey): void
  {
    [$max, $minutes] = $this->lockoutSettings();
    if ($max <= 0 || $lockoutKey === '') return;
    // عدّاد الرشّ من العنوان (يشمل الحسابات غير الموجودة)
    if (function_exists('rateLimitHit')) {
      rateLimitHit('login_ip_fail', $this->clientIp(), 100, 900);
    }
    try {
      $db = new Database();
      $this->ensureLoginAttemptsTable($db);
      $emailKey = $this->normalizeLoginAttemptKey($lockoutKey);
      $ip = $this->clientIp();

      // زيادة ذرّية واحدة بدل قراءة-ثم-كتابة تتسابق مع طلبات متوازية.
      // محاولات أقدم من ساعة بدون قفل تُنسى، فالخطأ المتقطع عبر أيام
      // ما يجمع لقفل، والقفل المنتهي ينمسح مع أول محاولة بعده.
      $db->query("INSERT INTO login_attempts (email, ip_address, attempts, locked_until, last_attempt_at)
                  VALUES (:email, :ip, 1, NULL, NOW())
                  ON DUPLICATE KEY UPDATE
                    attempts = IF(last_attempt_at IS NOT NULL
                                  AND last_attempt_at < DATE_SUB(NOW(), INTERVAL 60 MINUTE)
                                  AND (locked_until IS NULL OR locked_until < NOW()),
                                  1, attempts + 1),
                    locked_until = IF(locked_until IS NOT NULL AND locked_until < NOW(), NULL, locked_until),
                    last_attempt_at = NOW()");
      $db->bind(':email', $emailKey);
      $db->bind(':ip', $ip);
      $db->execute();

      $db->query("SELECT attempts, lock_count, last_locked_at FROM login_attempts
                  WHERE email = :email AND ip_address = :ip LIMIT 1");
      $db->bind(':email', $emailKey);
      $db->bind(':ip', $ip);
      $row = $db->single();
      $attempts = $row ? (int)$row->attempts : 1;
      if ($attempts < $max) return;

      // التدرّج ينسى بعد 24 ساعة بدون قفل جديد
      $previousLocks = 0;
      if ($row && !empty($row->last_locked_at)
          && strtotime((string)$row->last_locked_at) > time() - 86400) {
        $previousLocks = (int)$row->lock_count;
      }
      $lockMinutes = $this->progressiveLockMinutes(
        $minutes,
        $previousLocks,
        $this->emailIsSuperAdmin($db, $emailKey)
      );
      $lockedUntil = date('Y-m-d H:i:s', time() + $lockMinutes * 60);
      $db->query("UPDATE login_attempts
                  SET attempts = 0, locked_until = :locked,
                      lock_count = :locks, last_locked_at = NOW(), last_attempt_at = NOW()
                  WHERE email = :email AND ip_address = :ip");
      $db->bind(':locked', $lockedUntil);
      $db->bind(':locks', $previousLocks + 1);
      $db->bind(':email', $emailKey);
      $db->bind(':ip', $ip);
      $db->execute();

      if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
        require_once APPROOT . '/models/ActionLog.php';
      }
      if (class_exists('ActionLog')) {
        ActionLog::record([
          'module'      => 'users',
          'action_type' => 'update',
          'item_id'     => 0,
          'item_name'   => 'قفل محاولات الدخول',
          'note'        => 'تم إيقاف محاولات الدخول مؤقتاً (' . $lockMinutes . ' دقيقة) لحساب/معرّف الدخول: ' . $emailKey . ' من العنوان: ' . $ip,
        ]);
      }
    } catch (Throwable $e) {
      error_log('[AuthController::recordFailedLogin] ' . $e->getMessage());
    }
  }

  private function clearFailedLogins(string $lockoutKey): void
  {
    if ($lockoutKey === '') return;
    try {
      $db = new Database();
      $this->ensureLoginAttemptsTable($db);
      $db->query("DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip");
      $db->bind(':email', $this->normalizeLoginAttemptKey($lockoutKey));
      $db->bind(':ip', $this->clientIp());
      $db->execute();
    } catch (Throwable $e) {
      error_log('[AuthController::clearFailedLogins] ' . $e->getMessage());
    }
  }

  // ---------- Session ping (إبقاء الجلسة عند النشاط) ----------
  public function ping()
  {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      http_response_code(405);
      echo json_encode(['ok' => false]);
      return;
    }
    if (!function_exists('isLoggedIn') || !isLoggedIn()) {
      http_response_code(401);
      echo json_encode(['ok' => false]);
      return;
    }
    $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
    $postToken    = (string)($_POST['csrf_token'] ?? '');
    if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
      http_response_code(403);
      echo json_encode(['ok' => false]);
      return;
    }
    $_SESSION['last_activity'] = time();
    echo json_encode([
      'ok' => true,
      'idle_minutes' => function_exists('suiteSetting') ? (int)suiteSetting('session_idle_minutes', '0') : 0,
    ]);
  }

  // ---------- Login ----------
  public function login()
  {
    // وقت الصيانة: جلسة موظف غير مشرف عام كانت ترجع للوحة التحكم
    // فتظهر صفحة الصيانة من جديد ويبدو زر «تسجيل دخول المشرف» معطّلاً.
    // نمسح جلسة الدخول الحالية (بدون إنهاء الجلسة كلها) ونعرض النموذج
    // عشان المشرف العام يقدر يدخل ويطفي الصيانة.
    $maintenanceOn = function_exists('suiteSetting') && suiteSetting('maintenance_enabled', '0') === '1';
    $isSuper = function_exists('isSuperAdminSession') && isSuperAdminSession();
    if ($maintenanceOn && !$isSuper && function_exists('isLoggedIn') && isLoggedIn()) {
      unset($_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_name'], $_SESSION['user_role'], $_SESSION['last_activity'], $_SESSION['impersonator'], $_SESSION['qr_reporter'], $_SESSION['qr_pending']);
    } elseif (function_exists('isLoggedIn') && isLoggedIn()) {
      redirect(url('dashboard/index'));
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      // النموذج يطبع توكن CSRF، وهنا يُتحقق منه فعلياً قبل أي معالجة
      if (function_exists('verify_csrf')) {
        verify_csrf(url('login'));
      } else {
        $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
        $postToken    = (string)($_POST['csrf_token'] ?? '');
        if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
          redirect(url('login'));
          return;
        }
      }

      $data = [
        // identifier هو الحقل الجديد، وemail يبقى مقبولاً من أي
        // نموذج/رابط قديم يرسل اسم الحقل السابق
        'identifier'     => trim((string)($_POST['identifier'] ?? ($_POST['email'] ?? ''))),
        'password'       => (string)($_POST['password'] ?? ''),
        'identifier_err' => '',
        'password_err'   => '',
      ];

      if ($data['identifier'] === '') {
        $data['identifier_err'] = t('msg_auth_identifier_enter');
      }

      if ($data['password'] === '') {
        $data['password_err'] = t('msg_user_password_enter');
      }

      $lockoutKey = $data['identifier'] !== ''
        ? $this->loginLockoutKey($data['identifier'])
        : '';
      $lockedMinutes = ($data['identifier'] !== '' && $data['password'] !== '')
        ? $this->lockoutRemainingMinutes($lockoutKey)
        : 0;
      if ($lockedMinutes > 0) {
        $data['password_err'] = t('msg_auth_locked', ['minutes' => $lockedMinutes]);
        $this->viewLogin($data);
        return;
      }

      // ما نميّز «اليوزر/البريد مو مسجل» عن «كلمة المرور غلط»: التمييز
      // يخلّي أي أحد يجمع قائمة حسابات الموظفين من صفحة الدخول.
      // الفشل ينحسب بنفس الطريقة للحساب الموجود وغير الموجود.

      if ($data['identifier_err'] === '' && $data['password_err'] === '') {
        $loggedInUser = $this->userModel->login($data['identifier'], $data['password']);

        if ($loggedInUser === 'pending') {
          $data['password_err'] = t('msg_auth_pending');
          $this->viewLogin($data);
          return;
        }

        if ($loggedInUser === 'inactive') {
          $data['password_err'] = t('msg_auth_inactive');
          $this->viewLogin($data);
          return;
        }

        if ($loggedInUser) {
          // وقت الصيانة الدخول للمشرف العام بس، وغيره يبقى برا برسالة واضحة
          if ($maintenanceOn) {
            $loginRole = function_exists('normalizeRole') ? normalizeRole($loggedInUser->role ?? 'user') : mb_strtolower(trim((string)($loggedInUser->role ?? '')));
            if (!in_array($loginRole, ['super_admin', 'superadmin'], true)) {
              $data['password_err'] = function_exists('maintenanceMessage') ? maintenanceMessage() : t('maintenance_default_message');
              $this->viewLogin($data);
              return;
            }
          }
          $this->clearFailedLogins($lockoutKey);
          $this->createUserSession($loggedInUser);
          return;
        }

        $this->recordFailedLogin($lockoutKey);
        $lockedNow = $this->lockoutRemainingMinutes($lockoutKey);
        $data['password_err'] = $lockedNow > 0
          ? t('msg_auth_locked', ['minutes' => $lockedNow])
          : t('msg_auth_credentials_wrong');
      }

      $this->viewLogin($data);
      return;
    }

    // GET
    $data = [
      'identifier'     => '',
      'password'       => '',
      'identifier_err' => '',
      'password_err'   => '',
    ];
    $this->viewLogin($data);
  }

  // ---------- Register (تقديم طلب تسجيل) ----------
  public function register()
  {
    if (function_exists('isLoggedIn') && isLoggedIn()) {
      redirect(url('dashboard/index'));
    }

    $data = [
      'name'                 => '',
      'username'             => '',
      'email'                => '',
      'password'             => '',
      'confirm_password'     => '',
      'name_err'             => '',
      'username_err'         => '',
      'email_err'            => '',
      'password_err'         => '',
      'confirm_password_err' => '',
    ];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      if (function_exists('verify_csrf')) {
        verify_csrf(url('register'));
      }

      $data['name']             = trim((string)($_POST['name'] ?? ''));
      $data['username']         = trim((string)($_POST['username'] ?? ''));
      $data['email']            = trim((string)($_POST['email'] ?? ''));
      $data['password']         = (string)($_POST['password'] ?? '');
      $data['confirm_password'] = (string)($_POST['confirm_password'] ?? '');

      if ($data['name'] === '') {
        $data['name_err'] = t('msg_auth_full_name_enter');
      }

      if ($data['email'] === '') {
        $data['email_err'] = t('msg_user_email_enter');
      } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $data['email_err'] = t('msg_user_email_format');
      } elseif ($this->userModel->findUserByEmail($data['email'])) {
        $data['email_err'] = t('msg_auth_email_exists_pending');
      }

      if ($data['username'] !== '' && !preg_match('/^[a-zA-Z0-9._-]{3,30}$/', $data['username'])) {
        $data['username_err'] = t('msg_auth_username_format');
      } elseif ($data['username'] !== '' && $this->userModel->usernameExists($data['username'])) {
        // يوزر مأخوذ ينرفض برسالة واضحة، ما ينحفظ بلاحقة صامتة
        // فيفشل دخوله بعد التفعيل باليوزر اللي كتبه بنفسه
        $data['username_err'] = t('msg_auth_username_exists');
      }

      if ($data['password'] === '') {
        $data['password_err'] = t('msg_user_password_enter');
      } elseif (strlen($data['password']) < 6) {
        $data['password_err'] = t('msg_auth_password_min6');
      }

      if ($data['confirm_password'] === '') {
        $data['confirm_password_err'] = t('msg_auth_confirm_enter');
      } elseif ($data['password'] !== $data['confirm_password']) {
        $data['confirm_password_err'] = t('msg_auth_confirm_mismatch');
      }

      $hasErr = (
        $data['name_err'] !== '' ||
        $data['username_err'] !== '' ||
        $data['email_err'] !== '' ||
        $data['password_err'] !== '' ||
        $data['confirm_password_err'] !== ''
      );

      if (!$hasErr && function_exists('rateLimitHit')) {
        // طلبات تسجيل معلقة بلا حد = إغراق قائمة الموافقة + كلفة
        // تجزئة لكل طلب. الحد قبل التجزئة، وسخي لشبكة مشتركة:
        // 20 طلباً بالساعة من العنوان، و3 لنفس البريد.
        $byIp = rateLimitHit('register_ip', $this->clientIp(), 20, 3600);
        $byEmail = $byIp['allowed']
          ? rateLimitHit('register_email', mb_strtolower($data['email']), 3, 3600)
          : $byIp;
        if (!$byEmail['allowed']) {
          $data['email_err'] = t('msg_rate_limited', [
            'minutes' => rateLimitRetryMinutes((int)$byEmail['retry_after']),
          ]);
          $hasErr = true;
        }
      }

      if (!$hasErr) {
        $saveData = [
          'name'     => $data['name'],
          'username' => $data['username'],
          'email'    => $data['email'],
          'password' => password_hash($data['password'], PASSWORD_DEFAULT),
        ];

        if ($this->userModel->registerPending($saveData)) {
          flash(
            'register_success',
            t('msg_auth_register_sent'),
            'alert alert-success'
          );
          redirect(url('login'));
          return;
        }

        flash('auth_error', t('msg_auth_register_save_error'), 'alert alert-danger');
      }

      $this->viewRegister($data);
      return;
    }

    $this->viewRegister($data);
  }

  // ---------- Session ----------
  private function createUserSession($user)
  {
    if (session_status() === PHP_SESSION_NONE) {
      if (function_exists('secureSessionStart')) {
        secureSessionStart();
      } else {
        session_start();
      }
    }

    // معرّف جلسة جديد + توكن CSRF جديد بعد الدخول (ضد تثبيت الجلسة)
    if (function_exists('regenerateSessionId')) {
      regenerateSessionId(true);
    } else {
      session_regenerate_id(true);
    }

    $rawRole = $user->role ?? 'user';
    $normalizedRole = function_exists('normalizeRole') ? normalizeRole($rawRole) : $rawRole;

    $_SESSION['user_id']    = $user->id;
    $_SESSION['user_email'] = $user->email ?? '';
    $_SESSION['user_name']  = $user->username ?? ($user->name ?? '');
    $_SESSION['user_role']  = $normalizedRole;
    $_SESSION['last_activity'] = time();
    // هوية جديدة: أي معاينة/جلسة باركود عالقة من قبل ما ترثها
    unset($_SESSION['impersonator'], $_SESSION['qr_reporter'], $_SESSION['qr_pending']);

    // آخر دخول + عدّاد دخول اليوم (إحصائية مجمعة، فشلها صامت)
    if (class_exists('UsageStat')) {
      UsageStat::recordLogin((int)($user->id ?? 0));
    }

    // وجهة محفوظة من باركود جولة الورقة بس، بصيغة داخلية صارمة
    $returnTo = (string)($_SESSION['login_return_to'] ?? '');
    unset($_SESSION['login_return_to']);
    $returnParts = parse_url($returnTo);
    $returnQuery = [];
    parse_str((string)($returnParts['query'] ?? ''), $returnQuery);
    $returnPath = (string)($returnParts['path'] ?? '');
    $siteHost = function_exists('siteBaseUrl')
      ? (string)(parse_url(siteBaseUrl(), PHP_URL_HOST) ?? '') : '';
    $returnOk = (empty($returnParts['host'])
        || (string)$returnParts['host'] === $siteHost)
      && ((str_ends_with($returnPath, '/inspections/show')
            && (int)($returnQuery['id'] ?? 0) > 0
            && (string)($returnQuery['entry'] ?? '') === '1'
            && count($returnQuery) === 2)
        || (str_ends_with($returnPath, '/index.php')
            && (string)($returnQuery['page'] ?? '') === 'inspections/show'
            && (int)($returnQuery['id'] ?? 0) > 0
            && (string)($returnQuery['entry'] ?? '') === '1'
            && count($returnQuery) === 3));
    if (!$returnOk) {
      $returnTo = url('dashboard/index');
    }
    session_write_close();

    redirect($returnTo);
    exit;
  }

  // ---------- Logout ----------
  public function logout()
  {
    // الخروج يغيّر الجلسة: POST + CSRF بس، ورابط GET ما يطلّع المستخدم
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(!empty($_SESSION['user_id']) ? url('dashboard/index') : url('login'));
      return;
    }
    if (function_exists('verify_csrf')) {
      verify_csrf(url('dashboard/index'));
    }
    if (session_status() === PHP_SESSION_NONE) {
      if (function_exists('secureSessionStart')) {
        secureSessionStart();
      } else {
        session_start();
      }
    }

    $_SESSION = [];

    if (function_exists('expireSessionCookie')) {
      expireSessionCookie();
    } elseif (ini_get('session.use_cookies')) {
      $params = session_get_cookie_params();
      setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
    redirect(url('login'));
  }
}