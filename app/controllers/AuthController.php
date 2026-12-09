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
        $data['email_err'] = 'الرجاء إدخال البريد الإلكتروني';
      }

      if ($data['password'] === '') {
        $data['password_err'] = 'الرجاء إدخال كلمة المرور';
      }

      if ($data['email_err'] === '' && method_exists($this->userModel, 'findUserByEmail')) {
        if (!$this->userModel->findUserByEmail($data['email'])) {
          $data['email_err'] = 'هذا البريد الإلكتروني غير مسجل';
        }
      }

      if ($data['email_err'] === '' && $data['password_err'] === '') {
        $loggedInUser = $this->userModel->login($data['email'], $data['password']);

        if ($loggedInUser === 'pending') {
          $data['password_err'] = 'طلب تسجيلك لا يزال قيد المراجعة من مسؤول النظام. ستصلك رسالة على بريدك فور التفعيل.';
          $this->viewLogin($data);
          return;
        }

        if ($loggedInUser === 'inactive') {
          $data['password_err'] = 'تم تعطيل حسابك. تواصل مع مسؤول النظام.';
          $this->viewLogin($data);
          return;
        }

        if ($loggedInUser) {
          $this->createUserSession($loggedInUser);
          return;
        }

        $data['password_err'] = 'كلمة المرور غير صحيحة';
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
        $data['name_err'] = 'الرجاء إدخال الاسم الكامل';
      }

      if ($data['email'] === '') {
        $data['email_err'] = 'الرجاء إدخال البريد الإلكتروني';
      } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $data['email_err'] = 'صيغة البريد الإلكتروني غير صحيحة';
      } elseif ($this->userModel->findUserByEmail($data['email'])) {
        $data['email_err'] = 'هذا البريد الإلكتروني مسجل مسبقاً أو لديه طلب قيد المراجعة';
      }

      if ($data['username'] !== '' && !preg_match('/^[a-zA-Z0-9._-]{3,30}$/', $data['username'])) {
        $data['username_err'] = 'اسم المستخدم يجب أن يكون بالإنجليزية (3 إلى 30 حرفاً بدون مسافات)';
      }

      if ($data['password'] === '') {
        $data['password_err'] = 'الرجاء إدخال كلمة المرور';
      } elseif (strlen($data['password']) < 6) {
        $data['password_err'] = 'كلمة المرور يجب أن تكون 6 أحرف على الأقل';
      }

      if ($data['confirm_password'] === '') {
        $data['confirm_password_err'] = 'الرجاء تأكيد كلمة المرور';
      } elseif ($data['password'] !== $data['confirm_password']) {
        $data['confirm_password_err'] = 'كلمتا المرور غير متطابقتين';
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
            'تم إرسال طلب التسجيل بنجاح! حسابك الآن بانتظار موافقة مسؤول النظام، وستصلك رسالة على بريدك فور التفعيل.',
            'alert alert-success'
          );
          redirect('index.php?page=login');
          return;
        }

        flash('auth_error', 'حدث خطأ أثناء حفظ الطلب، حاول مرة ثانية.', 'alert alert-danger');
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