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
        UNIQUE KEY `uq_email_ip` (`email`, `ip_address`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->execute();
  }

  /** الدقائق المتبقية للقفل، أو 0 إن لم يكن مقفلاً */
  private function lockoutRemainingMinutes(string $email): int
  {
    [$max] = $this->lockoutSettings();
    if ($max <= 0 || $email === '') return 0;
    try {
      $db = new Database();
      $this->ensureLoginAttemptsTable($db);
      $db->query("SELECT locked_until FROM login_attempts WHERE email = :email AND ip_address = :ip LIMIT 1");
      $db->bind(':email', mb_strtolower($email));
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

  private function recordFailedLogin(string $email): void
  {
    [$max, $minutes] = $this->lockoutSettings();
    if ($max <= 0 || $email === '') return;
    try {
      $db = new Database();
      $this->ensureLoginAttemptsTable($db);
      $emailKey = mb_strtolower($email);
      $ip = $this->clientIp();

      $db->query("SELECT attempts FROM login_attempts WHERE email = :email AND ip_address = :ip LIMIT 1");
      $db->bind(':email', $emailKey);
      $db->bind(':ip', $ip);
      $row = $db->single();
      $attempts = ($row ? (int)$row->attempts : 0) + 1;

      if ($attempts >= $max) {
        $lockedUntil = date('Y-m-d H:i:s', time() + $minutes * 60);
        $db->query("INSERT INTO login_attempts (email, ip_address, attempts, locked_until, last_attempt_at)
                    VALUES (:email, :ip, 0, :locked, NOW())
                    ON DUPLICATE KEY UPDATE attempts = 0, locked_until = :locked2, last_attempt_at = NOW()");
        $db->bind(':email', $emailKey);
        $db->bind(':ip', $ip);
        $db->bind(':locked', $lockedUntil);
        $db->bind(':locked2', $lockedUntil);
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
            'note'        => 'وقفنا محاولات الدخول مؤقتاً (' . $minutes . ' دقيقة) للبريد: ' . $emailKey . ' من العنوان: ' . $ip,
          ]);
        }
      } else {
        $db->query("INSERT INTO login_attempts (email, ip_address, attempts, locked_until, last_attempt_at)
                    VALUES (:email, :ip, :attempts, NULL, NOW())
                    ON DUPLICATE KEY UPDATE attempts = :attempts2, last_attempt_at = NOW()");
        $db->bind(':email', $emailKey);
        $db->bind(':ip', $ip);
        $db->bind(':attempts', $attempts);
        $db->bind(':attempts2', $attempts);
        $db->execute();
      }
    } catch (Throwable $e) {
      error_log('[AuthController::recordFailedLogin] ' . $e->getMessage());
    }
  }

  private function clearFailedLogins(string $email): void
  {
    if ($email === '') return;
    try {
      $db = new Database();
      $this->ensureLoginAttemptsTable($db);
      $db->query("DELETE FROM login_attempts WHERE email = :email AND ip_address = :ip");
      $db->bind(':email', mb_strtolower($email));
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
      unset($_SESSION['user_id'], $_SESSION['user_email'], $_SESSION['user_name'], $_SESSION['user_role'], $_SESSION['last_activity']);
    } elseif (function_exists('isLoggedIn') && isLoggedIn()) {
      redirect('index.php?page=dashboard/index');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
      // النموذج يطبع توكن CSRF، وهنا يُتحقق منه فعلياً قبل أي معالجة
      if (function_exists('verify_csrf')) {
        verify_csrf('index.php?page=login');
      } else {
        $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
        $postToken    = (string)($_POST['csrf_token'] ?? '');
        if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
          redirect('index.php?page=login');
          return;
        }
      }

      $data = [
        'email'        => trim((string)($_POST['email'] ?? '')),
        'password'     => (string)($_POST['password'] ?? ''),
        'email_err'    => '',
        'password_err' => '',
      ];

      if ($data['email'] === '') {
        $data['email_err'] = t('msg_user_email_enter');
      }

      if ($data['password'] === '') {
        $data['password_err'] = t('msg_user_password_enter');
      }

      $lockedMinutes = ($data['email'] !== '' && $data['password'] !== '')
        ? $this->lockoutRemainingMinutes($data['email'])
        : 0;
      if ($lockedMinutes > 0) {
        $data['password_err'] = t('msg_auth_locked', ['minutes' => $lockedMinutes]);
        $this->viewLogin($data);
        return;
      }

      if ($data['email_err'] === '' && method_exists($this->userModel, 'findUserByEmail')) {
        if (!$this->userModel->findUserByEmail($data['email'])) {
          $data['email_err'] = t('msg_auth_email_not_registered');
          if ($data['password'] !== '') {
            $this->recordFailedLogin($data['email']);
          }
        }
      }

      if ($data['email_err'] === '' && $data['password_err'] === '') {
        $loggedInUser = $this->userModel->login($data['email'], $data['password']);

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
          $this->clearFailedLogins($data['email']);
          $this->createUserSession($loggedInUser);
          return;
        }

        $this->recordFailedLogin($data['email']);
        $lockedNow = $this->lockoutRemainingMinutes($data['email']);
        $data['password_err'] = $lockedNow > 0
          ? t('msg_auth_locked', ['minutes' => $lockedNow])
          : t('msg_auth_password_wrong');
      }

      $this->viewLogin($data);
      return;
    }

    // GET
    $data = [
      'email'        => '',
      'password'     => '',
      'email_err'    => '',
      'password_err' => '',
    ];
    $this->viewLogin($data);
  }

  // ---------- Register (تقديم طلب تسجيل) ----------
  public function register()
  {
    if (function_exists('isLoggedIn') && isLoggedIn()) {
      redirect('index.php?page=dashboard/index');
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
        verify_csrf('index.php?page=register');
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
          redirect('index.php?page=login');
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

    session_write_close();

    redirect('index.php?page=dashboard/index');
    exit;
  }

  // ---------- Logout ----------
  public function logout()
  {
    // الخروج يغيّر الجلسة: POST + CSRF بس، ورابط GET ما يطلّع المستخدم
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
      redirect(!empty($_SESSION['user_id']) ? 'index.php?page=dashboard/index' : 'index.php?page=login');
      return;
    }
    if (function_exists('verify_csrf')) {
      verify_csrf('index.php?page=dashboard/index');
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
    redirect('index.php?page=login');
  }
}