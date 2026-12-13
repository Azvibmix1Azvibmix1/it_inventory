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

  // ---------- Login ----------
  public function login()
  {
    if (function_exists('isLoggedIn') && isLoggedIn()) {
      redirect('index.php?page=dashboard/index');
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

      if ($data['email_err'] === '' && method_exists($this->userModel, 'findUserByEmail')) {
        if (!$this->userModel->findUserByEmail($data['email'])) {
          $data['email_err'] = t('msg_auth_email_not_registered');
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
          $this->createUserSession($loggedInUser);
          return;
        }

        $data['password_err'] = t('msg_auth_password_wrong');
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
      session_start();
    }

    session_regenerate_id(true);

    $rawRole = $user->role ?? 'user';
    $normalizedRole = function_exists('normalizeRole') ? normalizeRole($rawRole) : $rawRole;

    $_SESSION['user_id']    = $user->id;
    $_SESSION['user_email'] = $user->email ?? '';
    $_SESSION['user_name']  = $user->username ?? ($user->name ?? '');
    $_SESSION['user_role']  = $normalizedRole;

    session_write_close();

    redirect('index.php?page=dashboard/index');
    exit;
  }

  // ---------- Logout ----------
  public function logout()
  {
    if (session_status() === PHP_SESSION_NONE) {
      session_start();
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
      $params = session_get_cookie_params();
      setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }

    session_destroy();
    redirect('index.php?page=login');
  }
}