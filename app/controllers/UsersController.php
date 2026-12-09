<?php

class UsersController extends Controller
{
    private $userModel;

    public function __construct()
    {
        $this->userModel = $this->model('User');
    }

    // تسجيل الدخول
    public function login()
    {
        redirect('index.php?page=login');
        exit;
    }

    // عرض المستخدمين
    public function index()
    {
        requirePermission('users.view', 'index.php?page=dashboard');

        $role = normalizeRole(currentRole());
        $users = [];

        if ($role === 'super_admin') {
            $users = $this->userModel->getUsers();
        } elseif ($role === 'manager') {
            $users = $this->userModel->getUsersByManager((int)($_SESSION['user_id'] ?? 0));
        } else {
            flash('access_denied', 'ليس لديك صلاحية لعرض المستخدمين', 'alert alert-danger');
            redirect('index.php?page=dashboard');
            exit;
        }

        $this->view('users/index', ['users' => $users]);
        exit;
    }

    // إضافة مستخدم (سوبر أدمن فقط)
    public function add()
    {
        requirePermission('users.manage', 'index.php?page=dashboard');

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            $data = [
                'username'   => trim((string)($_POST['username'] ?? '')),
                'name'       => trim((string)($_POST['name'] ?? '')),
                'email'      => trim((string)($_POST['email'] ?? '')),
                'password'   => (string)($_POST['password'] ?? ''),
                'role'       => normalizeRole($_POST['role'] ?? 'user'),
                'manager_id' => !empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null,

                'username_err' => '',
                'name_err'     => '',
                'email_err'    => '',
                'password_err' => '',
                'role_err'     => ''
            ];

            // توليد username تلقائياً لو فاضي
            if ($data['username'] === '' && $data['email'] !== '') {
                $base = strstr($data['email'], '@', true);
                $base = is_string($base) ? $base : '';
                $base = preg_replace('/[^a-zA-Z0-9._-]/', '', $base);
                $data['username'] = $base ?: ('user_' . time());
            }

            if ($data['username'] === '') $data['username_err'] = 'اسم المستخدم مطلوب';
            if ($data['name'] === '')     $data['name_err']     = 'الرجاء إدخال الاسم';
            if ($data['email'] === '')    $data['email_err']    = 'الرجاء إدخال البريد الإلكتروني';
            if ($data['email_err'] === '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $data['email_err'] = 'صيغة البريد الإلكتروني غير صحيحة';
            }
            if ($data['password'] === '') $data['password_err'] = 'الرجاء إدخال كلمة المرور';

            $allowedRoles = ['user', 'manager', 'super_admin'];
            if (!in_array($data['role'], $allowedRoles, true)) {
                $data['role'] = 'user';
            }

            if ($data['email'] !== '' && $this->userModel->findUserByEmail($data['email'])) {
                $data['email_err'] = 'هذا البريد مسجل مسبقاً';
            }

            if ($data['password'] !== '' && strlen($data['password']) < 6) {
                $data['password_err'] = 'كلمة المرور لازم تكون 6 أحرف على الأقل';
            }

            if ($data['username_err'] === '' && $data['name_err'] === '' && $data['email_err'] === '' && $data['password_err'] === '') {
                $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);

                if ($this->userModel->register($data)) {
                    flash('register_success', 'تم إضافة المستخدم بنجاح');
                    redirect('index.php?page=users/index');
                    exit;
                }

                die('حدث خطأ أثناء الاتصال بقاعدة البيانات');
            }

            $this->view('users/add', $data);
            exit;
        }

        // GET
        $data = [
            'username'     => '',
            'name'         => '',
            'email'        => '',
            'password'     => '',
            'role'         => 'user',
            'username_err' => '',
            'name_err'     => '',
            'email_err'    => '',
            'password_err' => '',
            'role_err'     => ''
        ];
        $this->view('users/add', $data);
        exit;
    }

    public function profile()
    {
        requireLogin();
        $user = $this->userModel->getUserById((int)($_SESSION['user_id'] ?? 0));
        $this->view('users/profile', ['user' => $user]);
        exit;
    }

    // تعديل المستخدم
    public function edit($id = null)
    {
        requirePermission('users.manage', 'index.php?page=dashboard');

        if (empty($id)) {
            $id = $_GET['id'] ?? ($_POST['id'] ?? null);
        }
        $id = (int)$id;

        if (!$id) {
            redirect('index.php?page=users/index');
            exit;
        }

        $user = $this->userModel->getUserById($id);
        if (!$user) {
            redirect('index.php?page=users/index');
            exit;
        }

        if (normalizeRole($user->role ?? 'user') === 'super_admin' && !isSuperAdmin()) {
            flash('access_denied', 'لا يمكنك تعديل حساب سوبر أدمن', 'alert alert-danger');
            redirect('index.php?page=users/index');
            exit;
        }

        $isSelf = ((int)($_SESSION['user_id'] ?? 0) === $id);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {

            $data = [
                'id'           => $id,
                'username'     => trim($_POST['username'] ?? ''),
                'name'         => trim($_POST['name'] ?? ''),
                'email'        => trim($_POST['email'] ?? ''),
                'password'     => trim($_POST['password'] ?? ''),
                'role'         => normalizeRole($_POST['role'] ?? ($user->role ?? 'user')),

                'username_err' => '',
                'name_err'     => '',
                'email_err'    => '',
                'password_err' => ''
            ];

            if ($data['username'] === '') $data['username_err'] = 'اسم المستخدم مطلوب';
            if ($data['name'] === '')     $data['name_err']     = 'الاسم مطلوب';
            if ($data['email'] === '')    $data['email_err']    = 'البريد مطلوب';
            if ($data['email_err'] === '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $data['email_err'] = 'صيغة البريد الإلكتروني غير صحيحة';
            }

            if ($data['email_err'] === '' && $this->userModel->emailExistsForOtherUser($data['email'], $id)) {
                $data['email_err'] = 'هذا البريد مسجل لمستخدم آخر';
            }

            $allowedRoles = ['user', 'manager', 'super_admin'];
            if (!in_array($data['role'], $allowedRoles, true)) {
                $data['role'] = 'user';
            }

            if ($isSelf) {
                $data['role'] = $user->role;
            }

            if ($data['password'] !== '' && strlen($data['password']) < 6) {
                $data['password_err'] = 'كلمة المرور لازم تكون 6 أحرف على الأقل';
            }

            if ($data['username_err'] === '' && $data['name_err'] === '' && $data['email_err'] === '' && $data['password_err'] === '') {

                if ($data['password'] !== '') {
                    $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
                } else {
                    $data['password'] = $user->password;
                }

                if ($this->userModel->update($data)) {

                    if ($isSelf) {
                        $_SESSION['user_name']  = $data['name'];
                        $_SESSION['user_email'] = $data['email'];
                    }

                    flash('user_message', 'تم تحديث البيانات بنجاح');
                    redirect('index.php?page=users/index');
                    exit;
                }

                die('حدث خطأ ما');
            }

            $this->view('users/edit', $data);
            exit;
        }

        // GET
        $data = [
            'id'           => $user->id,
            'username'     => $user->username ?? '',
            'name'         => $user->name ?? '',
            'email'        => $user->email ?? '',
            'password'     => '',
            'role'         => $user->role ?? 'user',
            'username_err' => '',
            'name_err'     => '',
            'email_err'    => '',
            'password_err' => ''
        ];

        $this->view('users/edit', $data);
        exit;
    }

    // تعطيل/تفعيل المستخدم (POST فقط)
    public function delete($id = null)
    {
        requirePermission('users.manage', 'index.php?page=dashboard');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('user_message', 'طريقة الطلب غير صحيحة', 'alert alert-danger');
            redirect('index.php?page=users/index');
            exit;
        }
        verify_csrf('index.php?page=users/index');

        if (empty($id)) {
            $id = $_POST['id'] ?? null;
        }
        $id = (int)$id;

        if ($id <= 0) {
            redirect('index.php?page=users/index');
            exit;
        }

        if ($id === (int)($_SESSION['user_id'] ?? 0)) {
            flash('user_message', 'لا يمكنك تعطيل حسابك', 'alert alert-warning');
            redirect('index.php?page=users/index');
            exit;
        }

        $u = $this->userModel->getUserById($id);
        if (!$u) {
            redirect('index.php?page=users/index');
            exit;
        }

        if (normalizeRole($u->role ?? 'user') === 'super_admin' && !isSuperAdmin()) {
            flash('user_message', 'لا يمكنك تعطيل حساب سوبر أدمن', 'alert alert-danger');
            redirect('index.php?page=users/index');
            exit;
        }

        $current = isset($u->is_active) ? (int)$u->is_active : 1;
        $newVal  = ($current === 1) ? 0 : 1;

        if ($this->userModel->setActive($id, $newVal)) {
            flash('user_message', $newVal ? 'تم تفعيل المستخدم' : 'تم تعطيل المستخدم');
            redirect('index.php?page=users/index');
            exit;
        }

        die('حدث خطأ أثناء تحديث الحالة');
    }

    // عرض طلبات التسجيل المعلقة (سوبر أدمن فقط)
    public function requests()
    {
        requirePermission('users.manage', 'index.php?page=dashboard');

        $pending = $this->userModel->getPendingUsers();
        $this->view('users/requests', ['requests' => $pending]);
        exit;
    }

    // قبول طلب تسجيل + تحديد الصلاحية + إرسال إيميل
    public function approve()
    {
        requirePermission('users.manage', 'index.php?page=dashboard');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=users/requests');
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=users/requests');
        }

        $id   = (int)($_POST['id'] ?? 0);
        $role = normalizeRole($_POST['role'] ?? 'user');
        if (!in_array($role, ['user', 'manager'], true)) {
            $role = 'user';
        }

        $user = $id > 0 ? $this->userModel->getUserById($id) : null;
        if (!$user || (int)($user->is_active ?? 0) !== 2) {
            flash('user_message', 'الطلب غير موجود أو تمت معالجته مسبقاً.', 'alert alert-warning');
            redirect('index.php?page=users/requests');
            exit;
        }

        if ($this->userModel->approveUser($id, $role)) {
            $roleAr   = ($role === 'manager') ? 'مدير' : 'موظف';
            $mailNote = '';

            $mailHelper = APPROOT . '/helpers/mail_helper.php';
            if (file_exists($mailHelper)) {
                require_once $mailHelper;
                if (function_exists('send_approval_email')) {
                    $res = send_approval_email(
                        (string)($user->email ?? ''),
                        (string)($user->name ?? $user->username ?? ''),
                        $role
                    );
                    if (!empty($res['ok'])) {
                        $mailNote = ' وتم إرسال رسالة التفعيل إلى بريده الإلكتروني.';
                    } else {
                        $mailNote = ' (تم التفعيل، لكن لم يُرسل الإيميل: ' . ($res['error'] ?? '') . ')';
                    }
                }
            }

            flash('user_message', "تم قبول طلب «{$user->name}» ومنحه صلاحية ({$roleAr}).{$mailNote}", 'alert alert-success');
        } else {
            flash('user_message', 'حدث خطأ أثناء تفعيل الحساب.', 'alert alert-danger');
        }

        redirect('index.php?page=users/requests');
        exit;
    }

    // رفض طلب تسجيل معلق
    public function reject()
    {
        requirePermission('users.manage', 'index.php?page=dashboard');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=users/requests');
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=users/requests');
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $this->userModel->rejectPendingUser($id)) {
            flash('user_message', 'تم رفض الطلب وحذفه بنجاح.', 'alert alert-info');
        } else {
            flash('user_message', 'تعذر العثور على الطلب.', 'alert alert-warning');
        }

        redirect('index.php?page=users/requests');
        exit;
    }
}