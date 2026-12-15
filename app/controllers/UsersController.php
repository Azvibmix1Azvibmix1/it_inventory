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
            flash('access_denied', t('msg_user_no_perm_view'), 'alert alert-danger');
            redirect('index.php?page=dashboard');
            exit;
        }

        $this->view('users/index', ['users' => $users]);
        exit;
    }

    // إضافة مستخدم (سوبر أدمن فقط)
    public function add()
    {
        if (function_exists('requireCan')) {
            requireCan('users.create', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.manage', 'index.php?page=dashboard');
        }

        if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }

        $rolesList  = class_exists('RolePermission') ? (new RolePermission())->getRoles() : [];
        $validSlugs = ['user', 'manager', 'super_admin', 'superadmin', 'technician', 'storekeeper', 'stock_auditor', 'auditor'];
        foreach ($rolesList as $rObj) {
            $validSlugs[] = (string)$rObj->slug;
        }
        $validSlugs = array_values(array_unique($validSlugs));

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf('index.php?page=users/index');
            }

            $rawRole = trim((string)($_POST['role'] ?? 'user'));
            if (!in_array($rawRole, $validSlugs, true)) {
                $rawRole = 'user';
            }
            $newNorm = class_exists('RolePermission') ? RolePermission::normalizeRoleSlug($rawRole) : $rawRole;
            if ($newNorm === 'superadmin') {
                $rawRole = (function_exists('isSuperAdmin') && isSuperAdmin()) ? 'super_admin' : 'user';
            }

            $data = [
                'username'     => trim((string)($_POST['username'] ?? '')),
                'name'         => trim((string)($_POST['name'] ?? '')),
                'email'        => trim((string)($_POST['email'] ?? '')),
                'password'     => (string)($_POST['password'] ?? ''),
                'role'         => $rawRole,
                'manager_id'   => !empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null,
                'roles_list'   => $rolesList,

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

            if ($data['username'] === '') $data['username_err'] = t('msg_user_username_required');
            if ($data['name'] === '')     $data['name_err']     = t('msg_user_name_enter');
            if ($data['email'] === '')    $data['email_err']    = t('msg_user_email_enter');
            if ($data['email_err'] === '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $data['email_err'] = t('msg_user_email_format');
            }
            if ($data['password'] === '') $data['password_err'] = t('msg_user_password_enter');

            if ($data['email'] !== '' && $this->userModel->findUserByEmail($data['email'])) {
                $data['email_err'] = t('msg_user_email_exists');
            }

            if ($data['password'] !== '' && strlen($data['password']) < 6) {
                $data['password_err'] = t('msg_user_password_min6');
            }

            if ($data['username_err'] === '' && $data['name_err'] === '' && $data['email_err'] === '' && $data['password_err'] === '') {
                $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);

                if ($this->userModel->register($data)) {
                    flash('register_success', t('msg_user_added'));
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
            'roles_list'   => $rolesList,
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
        if (function_exists('requireCan')) {
            requireCan('users.edit', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.manage', 'index.php?page=dashboard');
        }

        if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }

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

        $targetNorm = class_exists('RolePermission')
            ? RolePermission::normalizeRoleSlug($user->role ?? 'user')
            : (function_exists('normalizeRole') ? normalizeRole($user->role ?? 'user') : ($user->role ?? 'user'));

        $targetIsSuper = in_array($targetNorm, ['superadmin', 'super_admin'], true);

        $actorNorm = class_exists('RolePermission')
            ? RolePermission::normalizeRoleSlug($_SESSION['user_role'] ?? 'user')
            : (function_exists('normalizeRole') ? normalizeRole($_SESSION['user_role'] ?? 'user') : 'user');

        $actorIsSuper = (function_exists('isSuperAdmin') && isSuperAdmin())
            || in_array($actorNorm, ['superadmin', 'super_admin'], true);

        // حماية 1: منع غير المشرف العام من تعديل حساب مشرف عام
        if ($targetIsSuper && !$actorIsSuper) {
            flash('access_denied', t('msg_user_edit_superadmin'), 'alert alert-danger');
            redirect('index.php?page=users/index');
            exit;
        }

        // جلب قائمة الأدوار المتاحة من قاعدة البيانات
        $rolesList     = class_exists('RolePermission') ? (new RolePermission())->getRoles() : [];
        $validSlugs    = ['user', 'manager', 'super_admin', 'superadmin', 'technician', 'storekeeper', 'stock_auditor', 'auditor'];
        $roleLabelsMap = [];
        foreach ($rolesList as $rObj) {
            $validSlugs[] = (string)$rObj->slug;
            $roleLabelsMap[(string)$rObj->slug] = (string)$rObj->name_ar;
        }
        $validSlugs = array_values(array_unique($validSlugs));

        $isSelf = ((int)($_SESSION['user_id'] ?? 0) === $id);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf('index.php?page=users/index');
            }

            $rawRole = trim((string)($_POST['role'] ?? ($user->role ?? 'user')));

            $data = [
                'id'           => $id,
                'username'     => trim((string)($_POST['username'] ?? '')),
                'name'         => trim((string)($_POST['name'] ?? '')),
                'email'        => trim((string)($_POST['email'] ?? '')),
                'password'     => trim((string)($_POST['password'] ?? '')),
                'role'         => $rawRole,

                'username_err' => '',
                'name_err'     => '',
                'email_err'    => '',
                'password_err' => ''
            ];

            if ($data['username'] === '') $data['username_err'] = t('msg_user_username_required');
            if ($data['name'] === '')     $data['name_err']     = t('msg_user_name_required');
            if ($data['email'] === '')    $data['email_err']    = t('msg_user_email_required');
            if ($data['email_err'] === '' && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
                $data['email_err'] = t('msg_user_email_format');
            }

            if ($data['email_err'] === '' && $this->userModel->emailExistsForOtherUser($data['email'], $id)) {
                $data['email_err'] = t('msg_user_email_exists_other');
            }

            if (!in_array($data['role'], $validSlugs, true)) {
                $data['role'] = 'user';
            }

            $newNorm = class_exists('RolePermission')
                ? RolePermission::normalizeRoleSlug($data['role'])
                : $data['role'];

            if ($newNorm === 'superadmin') {
                $data['role'] = 'super_admin';
            }

            // حماية 2: منع المستخدم من تغيير دور نفسه
            if ($isSelf) {
                $data['role'] = $user->role;
                $newNorm      = $targetNorm;
            }

            // حماية 3: منع غير المشرف العام من منح صلاحية مشرف عام
            if (!$actorIsSuper && in_array($newNorm, ['superadmin', 'super_admin'], true)) {
                flash('access_denied', t('msg_user_grant_superadmin'), 'alert alert-danger');
                redirect('index.php?page=users/edit&id=' . $id);
                exit;
            }

            // حماية 4: منع تخفيض صلاحيات آخر مشرف عام في النظام
            if ($targetIsSuper && !in_array($newNorm, ['superadmin', 'super_admin'], true)) {
                $db = new Database();
                $db->query("SELECT COUNT(*) AS cnt FROM users WHERE LOWER(REPLACE(COALESCE(role,''),'_','')) = 'superadmin'");
                $superCount = (int)($db->single()->cnt ?? 0);
                if ($superCount <= 1) {
                    flash('user_message', t('msg_user_demote_last_superadmin'), 'alert alert-danger');
                    redirect('index.php?page=users/edit&id=' . $id);
                    exit;
                }
            }

            if ($data['password'] !== '' && strlen($data['password']) < 6) {
                $data['password_err'] = t('msg_user_password_min6');
            }

            if ($data['username_err'] === '' && $data['name_err'] === '' && $data['email_err'] === '' && $data['password_err'] === '') {
                if ($data['password'] !== '') {
                    $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);
                } else {
                    $data['password'] = $user->password;
                }

                if ($this->userModel->update($data)) {
                    if (class_exists('ActionLog')) {
                        ActionLog::recordDiff(
                            [
                                'module'      => 'users',
                                'action_type' => 'update',
                                'item_id'     => $id,
                                'item_name'   => 'حساب موظف: ' . $data['name'],
                            ],
                            $user,
                            [
                                'username' => $data['username'],
                                'name'     => $data['name'],
                                'email'    => $data['email'],
                                'role'     => $data['role'],
                            ],
                            [
                                'username' => 'اسم المستخدم',
                                'name'     => 'الاسم',
                                'email'    => 'البريد الإلكتروني',
                                'role'     => 'الدور والصلاحيات',
                            ],
                            ['role' => $roleLabelsMap]
                        );
                    }

                    if ($isSelf) {
                        $_SESSION['user_name']  = $data['name'];
                        $_SESSION['user_email'] = $data['email'];
                    }

                    flash('user_message', t('msg_user_updated'));
                    redirect('index.php?page=users/index');
                    exit;
                }

                die('حدث خطأ ما');
            }

            $data['roles_list'] = $rolesList;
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
            'roles_list'   => $rolesList,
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
        if (function_exists('requireCan')) {
            requireCan('users.delete', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.manage', 'index.php?page=dashboard');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('user_message', t('msg_user_invalid_request'), 'alert alert-danger');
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
            flash('user_message', t('msg_user_disable_self'), 'alert alert-warning');
            redirect('index.php?page=users/index');
            exit;
        }

        $u = $this->userModel->getUserById($id);
        if (!$u) {
            redirect('index.php?page=users/index');
            exit;
        }

        $targetNorm = class_exists('RolePermission')
            ? RolePermission::normalizeRoleSlug($u->role ?? 'user')
            : (function_exists('normalizeRole') ? normalizeRole($u->role ?? 'user') : ($u->role ?? 'user'));

        $targetIsSuper = in_array($targetNorm, ['superadmin', 'super_admin'], true);

        $actorNorm = class_exists('RolePermission')
            ? RolePermission::normalizeRoleSlug($_SESSION['user_role'] ?? 'user')
            : (function_exists('normalizeRole') ? normalizeRole($_SESSION['user_role'] ?? 'user') : 'user');

        $actorIsSuper = (function_exists('isSuperAdmin') && isSuperAdmin())
            || in_array($actorNorm, ['superadmin', 'super_admin'], true);

        // حماية 1: منع غير المشرف العام من تعطيل أو تفعيل حساب مشرف عام
        if ($targetIsSuper && !$actorIsSuper) {
            flash('user_message', t('msg_user_disable_superadmin'), 'alert alert-danger');
            redirect('index.php?page=users/index');
            exit;
        }

        $current = isset($u->is_active) ? (int)$u->is_active : 1;
        $newVal  = ($current === 1) ? 0 : 1;

        // حماية 2: منع تعطيل آخر مشرف عام نشط في النظام
        if ($targetIsSuper && $newVal === 0) {
            $db = new Database();
            $db->query("SELECT COUNT(*) AS cnt FROM users
                        WHERE LOWER(REPLACE(COALESCE(role,''),'_','')) = 'superadmin'
                          AND COALESCE(is_active, 1) = 1");
            $activeSupers = (int)($db->single()->cnt ?? 0);
            if ($activeSupers <= 1) {
                flash('user_message', t('msg_user_disable_last_superadmin'), 'alert alert-danger');
                redirect('index.php?page=users/index');
                exit;
            }
        }

        if ($this->userModel->setActive($id, $newVal)) {
            if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                $statusLabels = ['1' => 'نشط (مفعّل)', '0' => 'معطّل'];
                ActionLog::recordDiff(
                    [
                        'module'      => 'users',
                        'action_type' => 'update',
                        'item_id'     => $id,
                        'item_name'   => 'حساب موظف: ' . ($u->name ?? "#{$id}"),
                    ],
                    ['is_active' => (string)$current],
                    ['is_active' => (string)$newVal],
                    ['is_active' => 'حالة الحساب'],
                    ['is_active' => $statusLabels]
                );
            }

            flash('user_message', $newVal ? t('msg_user_activated') : t('msg_user_deactivated'));
            redirect('index.php?page=users/index');
            exit;
        }

        die('حدث خطأ أثناء تحديث الحالة');
    }

    // عرض طلبات التسجيل المعلقة
    public function requests()
    {
        if (function_exists('requireCan')) {
            requireCan('users.requests', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.requests', 'index.php?page=dashboard');
        }

        $pending = $this->userModel->getPendingUsers();
        $this->view('users/requests', ['requests' => $pending]);
        exit;
    }
    // قبول طلب تسجيل + تحديد الصلاحية + إرسال إيميل
    public function approve()
    {
        requirePermission('users.requests', 'index.php?page=dashboard');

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
            flash('user_message', t('msg_user_request_gone'), 'alert alert-warning');
            redirect('index.php?page=users/requests');
            exit;
        }

        if ($this->userModel->approveUser($id, $role)) {
            $roleAr   = ($role === 'manager') ? t('msg_user_role_manager') : t('msg_user_role_employee');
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
                        $mailNote = t('msg_user_mail_sent_note');
                    } else {
                        $mailNote = t('msg_user_mail_failed_note', ['error' => ($res['error'] ?? '')]);
                    }
                }
            }

            flash('user_message', t('msg_user_request_approved', ['name' => $user->name, 'role' => $roleAr, 'mail' => $mailNote]), 'alert alert-success');
        } else {
            flash('user_message', t('msg_user_approve_error'), 'alert alert-danger');
        }

        redirect('index.php?page=users/requests');
        exit;
    }

    // رفض طلب تسجيل معلق
    public function reject()
    {
        requirePermission('users.requests', 'index.php?page=dashboard');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=users/requests');
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=users/requests');
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $this->userModel->rejectPendingUser($id)) {
            flash('user_message', t('msg_user_request_rejected'), 'alert alert-info');
        } else {
            flash('user_message', t('msg_user_request_not_found'), 'alert alert-warning');
        }

        redirect('index.php?page=users/requests');
        exit;
    }
}