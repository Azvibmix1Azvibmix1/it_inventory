<?php

class UsersController extends Controller
{
    private $userModel;

    public function __construct()
    {
        $this->userModel = $this->model('User');
    }

    private function loadRolePermission(): void
    {
        if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }
    }

    private function loadActionLog(): void
    {
        if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }
    }

    /**
     * هل يقدر المنفذ يعطي هذا الدور؟ المشرف العام دائماً، وغيره بس
     * دور صلاحياته جزء من صلاحياته هو — وإلا أنشأ/رقّى حساباً يتحكم
     * فيه بصلاحيات أوسع منه (تصعيد مقنّع).
     */
    private function actorCanGrantRole(string $roleSlug): bool
    {
        if ($this->actorIsSuperAdmin()) {
            return true;
        }
        $slug = $this->normalizedRole($roleSlug);
        if ($slug === 'superadmin') {
            return false;
        }
        $this->loadRolePermission();
        if (!class_exists('RolePermission') || !function_exists('can')) {
            return false;
        }
        $rp = new RolePermission();
        foreach ($rp->getRolePermissionKeys($slug) as $pk) {
            if (!can((string)$pk)) {
                return false;
            }
        }
        // الدور بنطاق مواقع أوسع من المنفذ تصعيد ولو صلاحياته جزئية:
        // ينشئ حساباً به ويعيد كلمة مروره فيأخذ النطاق الأوسع
        return $rp->roleScopeCoversRole(
            $this->normalizedRole($_SESSION['user_role'] ?? 'user'), $slug);
    }

    /**
     * هل المنفذ يغطي الهدف بصلاحياته الفعلية (بالاستثناءات الفردية)
     * ونطاق مواقعه وقسمه؟ شرط إعادة كلمة مرور غيره: هدف عنده
     * استثناء أقوى من المنفذ (مثل settings.roles لمدير) ما تُعاد
     * كلمة مروره وإلا دخل المنفذ بحسابه وأخذ الاستثناء.
     */
    private function actorCoversTarget($user): bool
    {
        if ($this->actorIsSuperAdmin()) {
            return true;
        }
        $this->loadRolePermission();
        if (!class_exists('RolePermission')) {
            return false;
        }
        return (new RolePermission())->actorCoversUser(
            (int)($_SESSION['user_id'] ?? 0),
            $this->normalizedRole($_SESSION['user_role'] ?? 'user'),
            (int)($user->id ?? 0),
            $this->normalizedRole($user->role ?? 'user'));
    }

    /**
     * بعد تخفيض دور: مسح استثناءات allow اللي تتجاوز الدور الجديد
     * حتى لا يبقى التخفيض شكلياً والاستثناء القديم شغالاً.
     * الترقية الصرفة (الدور الجديد يغطي القديم) ما تمس الاستثناءات.
     * يرجع عدد الممسوح للتنبيه بالواجهة والسجل.
     */
    private function clearOverridesOnDowngrade(int $userId, string $oldRole, string $newRole): int
    {
        $this->loadRolePermission();
        if (!class_exists('RolePermission')) {
            return 0;
        }
        $rp = new RolePermission();
        $lost = array_diff(
            $rp->getRolePermissionKeys($oldRole),
            $rp->getRolePermissionKeys($newRole));
        if ($lost === []) {
            return 0;
        }
        return $rp->clearAllowOverrides($userId, $newRole);
    }

    /** عزل تذاكر مسؤول القسم في عدّادات المستخدمين وبطاقتهم. */
    private function departmentTicketScope($db, array &$binds, string $prefix): string
    {
        if (!function_exists('departmentScopeSection') || departmentScopeSection() === null
            || !function_exists('departmentTicketScopeSql')) {
            return '';
        }
        try {
            $db->query("SHOW COLUMNS FROM `tickets`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''),
                $db->resultSet() ?: []);
            $db->query("SHOW TABLES LIKE 'ticket_places'");
            $hasPlaces = (bool)$db->single();
        } catch (Throwable $e) {
            return ' AND 1=0 ';
        }
        return departmentTicketScopeSql('t', $binds, $prefix, [
            'ticket_places' => $hasPlaces,
            'lab_id' => in_array('lab_id', $cols, true),
            'classroom_id' => in_array('classroom_id', $cols, true),
            'team' => in_array('team', $cols, true),
            'source' => in_array('source', $cols, true),
            'reporter' => in_array('reporter_email', $cols, true)
                && in_array('reporter_phone', $cols, true),
            'beneficiary_id' => in_array('beneficiary_id', $cols, true),
            'owner_columns' => array_values(array_intersect(
                ['created_by', 'user_id', 'requested_for_user_id', 'assigned_to'], $cols
            )),
        ]);
    }

    private function normalizedRole($role): string
    {
        $this->loadRolePermission();
        if (class_exists('RolePermission')) {
            return RolePermission::normalizeRoleSlug((string)($role ?? 'user'));
        }
        return function_exists('normalizeRole')
            ? normalizeRole((string)($role ?? 'user'))
            : strtolower(trim((string)($role ?? 'user')));
    }

    private function actorIsSuperAdmin(): bool
    {
        return (function_exists('isSuperAdmin') && isSuperAdmin())
            || $this->normalizedRole($_SESSION['user_role'] ?? 'user') === 'superadmin';
    }

    /**
     * نطاق إدارة مستخدم: المشرف العام للكل، والمدير لفريقه المباشر فقط
     * (نفس نطاق القائمة والبطاقة والإجراءات السريعة). $allowSelf يسمح
     * للمستخدم بتعديل حسابه هو (صفحة التعديل)، ولا يُستخدم بالتعطيل.
     */
    private function actorCanManageUser($user, bool $allowSelf = false): bool
    {
        if ($this->actorIsSuperAdmin()) {
            return true;
        }
        $actorId = (int)($_SESSION['user_id'] ?? 0);
        if ($allowSelf && $actorId > 0 && (int)($user->id ?? 0) === $actorId) {
            return true;
        }
        return $this->normalizedRole($_SESSION['user_role'] ?? 'user') === 'manager'
            && $actorId > 0
            && (int)($user->manager_id ?? 0) === $actorId;
    }

    /**
     * خيارات الأدوار للإجراءات السريعة: slug موحّد => تسمية بلغة الواجهة.
     * دور المشرف العام لا يظهر إلا للمشرف العام نفسه.
     */
    private function quickRoleOptions(bool $actorSuper): array
    {
        $this->loadRolePermission();

        $labels = [
            'superadmin'    => t('users_role_super_general'),
            'manager'       => t('users_role_manager_it'),
            'labs_manager'       => t('users_role_labs_manager'),
            'classrooms_manager' => t('users_role_classrooms_manager'),
            'warehouses_offices_manager' => t('users_role_warehouses_offices_manager'),
            'lecturer'       => t('users_role_lecturer'),
            'technician'    => t('users_role_technician'),
            'storekeeper'   => t('users_role_storekeeper'),
            'stock_auditor' => t('users_role_stock_auditor'),
            'auditor'       => t('users_role_auditor'),
            'user'          => t('users_role_user_fallback'),
        ];

        $options = [];
        try {
            if (class_exists('RolePermission')) {
                foreach ((new RolePermission())->getRoles() as $role) {
                    $slug = $this->normalizedRole($role->slug ?? '');
                    if ($slug === '') {
                        continue;
                    }
                    $options[$slug] = $labels[$slug] ?? roleDisplayName($role);
                }
            }
        } catch (Throwable $e) {
            $options = [];
        }

        if (empty($options)) {
            $options = $labels;
        }
        if (!$actorSuper) {
            unset($options['superadmin']);
        }

        return $options;
    }

    /**
     * وجهة رجوع آمنة للإجراءات السريعة: قائمة المستخدمين (مع فلاترها)
     * أو بطاقة المستخدم نفسه فقط، دون قبول أي رابط خارجي.
     */
    private function quickActionReturnUrl(int $targetId): string
    {
        if (trim((string)($_POST['return_to'] ?? '')) === 'show' && $targetId > 0) {
            return url('users/show', ['id' => $targetId]);
        }

        $allowed = ['q', 'role', 'status', 'manager', 'from', 'to', 'custody', 'tickets', 'sort'];
        $params = [];
        $rawQuery = trim((string)($_POST['return_query'] ?? ''));
        if ($rawQuery !== '') {
            $parsed = [];
            parse_str($rawQuery, $parsed);
            foreach ($allowed as $key) {
                if (isset($parsed[$key]) && is_scalar($parsed[$key]) && (string)$parsed[$key] !== '') {
                    $params[$key] = (string)$parsed[$key];
                }
            }
        }

        return url('users/index', $params);
    }

    /**
     * بوابة مشتركة لإعادة كلمة المرور وتغيير الدور.
     * ترجع [المستخدم، هل المنفذ مشرف عام، هل الهدف مشرف عام، رابط الرجوع]
     * أو تنهي الطلب برسالة وترجع للواجهة.
     */
    private function quickActionTarget(string $selfMessageKey): array
    {
        if (function_exists('requireCan')) {
            requireCan('users.edit', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.manage', url('dashboard'));
        }

        $id = (int)($_POST['id'] ?? 0);
        $returnUrl = $this->quickActionReturnUrl($id);

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('user_message', t('msg_user_invalid_request'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf($returnUrl);
        }

        if ($id <= 0) {
            redirect($returnUrl);
            exit;
        }

        $user = $this->userModel->getUserById($id);
        if (!$user) {
            flash('user_message', t('users_card_not_found'), 'alert alert-warning');
            redirect($returnUrl);
            exit;
        }

        $actorId    = (int)($_SESSION['user_id'] ?? 0);
        $actorSuper = $this->actorIsSuperAdmin();
        $targetSuper = $this->normalizedRole($user->role ?? 'user') === 'superadmin';

        // نفس نطاق رؤية القائمة/البطاقة: المشرف العام للكل، والمدير لفريقه المباشر.
        if (!$this->actorCanManageUser($user)) {
            flash('access_denied', t('msg_user_quick_not_allowed'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        if ((int)($user->is_active ?? 1) === 2) {
            flash('user_message', t('msg_user_quick_pending'), 'alert alert-warning');
            redirect($returnUrl);
            exit;
        }

        if ($id === $actorId) {
            flash('user_message', t($selfMessageKey), 'alert alert-warning');
            redirect($returnUrl);
            exit;
        }

        if ($targetSuper && !$actorSuper) {
            flash('access_denied', t('msg_user_edit_superadmin'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        return [$user, $actorSuper, $targetSuper, $returnUrl];
    }

    // تسجيل الدخول
    public function login()
    {
        redirect(url('login'));
        exit;
    }

    // عرض المستخدمين
    public function index()
    {
        requirePermission('users.view', url('dashboard'));

        $role = normalizeRole(currentRole());
        $users = [];

        if ($role === 'super_admin') {
            $users = $this->userModel->getUsers() ?: [];
            // طلبات التسجيل المعلقة تظهر بالقائمة لمن عنده صلاحيتها،
            // حتى يعمل فلتر حالة «بانتظار الموافقة».
            $canRequests = function_exists('can') ? can('users.requests') : true;
            if ($canRequests) {
                try {
                    $pending = $this->userModel->getPendingUsers() ?: [];
                    $users = array_merge($users, $pending);
                } catch (Throwable $e) {}
            }
        } elseif ($role === 'manager') {
            $users = $this->userModel->getUsersByManager((int)($_SESSION['user_id'] ?? 0)) ?: [];
        } else {
            flash('access_denied', t('msg_user_no_perm_view'), 'alert alert-danger');
            redirect(url('dashboard'));
            exit;
        }

        // إثراء القائمة: الصورة/الجوال، اسم المدير، العهد، التذاكر المفتوحة، القفل.
        // كل قسم محمي لوحده حتى غياب جدول/عمود لا يطيّح الصفحة.
        $ids = array_values(array_filter(array_map(fn($u) => (int)($u->id ?? 0), $users)));
        if ($ids) {
            $db = new Database();
            // قائمة IN مربوطة ب placeholders (مفاتيح مختلفة لكل استعلام)
            $makeIn = function (array $list, string $tag, array &$binds): string {
                $placeholders = [];
                foreach (array_values($list) as $i => $v) {
                    $key = ':' . $tag . $i;
                    $placeholders[] = $key;
                    $binds[$key] = (int)$v;
                }
                return implode(',', $placeholders);
            };

            $extra = [];
            try {
                $binds = [];
                $inList = $makeIn($ids, 'uid_', $binds);
                $db->query("SELECT id, phone, avatar FROM users WHERE id IN ({$inList})");
                foreach ($binds as $k => $v) $db->bind($k, $v);
                foreach (($db->resultSet() ?: []) as $row) {
                    $extra[(int)$row->id] = $row;
                }
            } catch (Throwable $e) {}

            // آخر دخول: عموده ينشأ تلقائياً عند أول دخول/عرض،
            // وغيابه قبلها ما يطيّح بقية الإثراء
            $lastLogins = [];
            try {
                if (class_exists('UsageStat')) {
                    (new UsageStat())->ensureLastLoginColumn();
                }
                $binds = [];
                $inList = $makeIn($ids, 'uid_', $binds);
                $db->query("SELECT id, last_login FROM users WHERE id IN ({$inList})");
                foreach ($binds as $k => $v) $db->bind($k, $v);
                foreach (($db->resultSet() ?: []) as $row) {
                    $lastLogins[(int)$row->id] = $row->last_login ?? null;
                }
            } catch (Throwable $e) {}

            $managerNames = [];
            $managerIds = array_values(array_unique(array_filter(
                array_map(fn($u) => (int)($u->manager_id ?? 0), $users)
            )));
            if ($managerIds) {
                try {
                    $binds = [];
                    $inList = $makeIn($managerIds, 'mid_', $binds);
                    $db->query("SELECT id, name FROM users WHERE id IN ({$inList})");
                    foreach ($binds as $k => $v) $db->bind($k, $v);
                    foreach (($db->resultSet() ?: []) as $row) {
                        $managerNames[(int)$row->id] = (string)$row->name;
                    }
                } catch (Throwable $e) {}
            }

            $custodyCounts = [];
            try {
                $binds = [];
                $inList = $makeIn($ids, 'uid_', $binds);
                $db->query("SELECT assigned_to AS uid, COUNT(*) AS cnt FROM assets
                            WHERE assigned_to IN ({$inList}) GROUP BY assigned_to");
                foreach ($binds as $k => $v) $db->bind($k, $v);
                foreach (($db->resultSet() ?: []) as $row) {
                    $custodyCounts[(int)$row->uid] = (int)$row->cnt;
                }
            } catch (Throwable $e) {}

            $openTicketCounts = [];
            try {
                $binds = [];
                $departmentScope = $this->departmentTicketScope($db, $binds, 'dept_users_list');
                $inList = $makeIn($ids, 'uid_', $binds);
                $db->query("SELECT t.assigned_to AS uid, COUNT(*) AS cnt FROM tickets t
                            WHERE t.assigned_to IN ({$inList})
                              AND " . (class_exists('Ticket') ? Ticket::openStatusSql() : "LOWER(COALESCE(t.status,'')) NOT IN ('closed','resolved')") . "
                              {$departmentScope}
                            GROUP BY t.assigned_to");
                foreach ($binds as $k => $v) $db->bind($k, $v);
                foreach (($db->resultSet() ?: []) as $row) {
                    $openTicketCounts[(int)$row->uid] = (int)$row->cnt;
                }
            } catch (Throwable $e) {}

            $lockedByEmail = [];
            try {
                $db->query("SELECT email, MAX(locked_until) AS locked_until FROM login_attempts
                            WHERE locked_until IS NOT NULL AND locked_until > NOW()
                            GROUP BY email");
                foreach (($db->resultSet() ?: []) as $row) {
                    $lockedByEmail[mb_strtolower((string)$row->email, 'UTF-8')] = (string)$row->locked_until;
                }
            } catch (Throwable $e) {}

            foreach ($users as $u) {
                $uid = (int)($u->id ?? 0);
                $u->phone = (string)($extra[$uid]->phone ?? '');
                $u->avatar = (string)($extra[$uid]->avatar ?? '');
                $u->manager_name = $managerNames[(int)($u->manager_id ?? 0)] ?? '';
                $u->custody_count = $custodyCounts[$uid] ?? 0;
                $u->open_tickets_count = $openTicketCounts[$uid] ?? 0;
                $u->locked_until = $lockedByEmail[mb_strtolower((string)($u->email ?? ''), 'UTF-8')] ?? null;
                $u->last_login = $lastLogins[$uid] ?? null;
            }
        }

        // قائمة الأدوار الفعلية لفلتر الدور (جاهزة + مخصصة)
        $rolesList = [];
        try {
            if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
                require_once APPROOT . '/models/RolePermission.php';
            }
            if (class_exists('RolePermission')) {
                $rolesList = (new RolePermission())->getRoles();
            }
        } catch (Throwable $e) {
            $rolesList = [];
        }

        $actorSuper = $this->actorIsSuperAdmin();
        $this->view('users/index', [
            'users'              => $users,
            'roles_list'         => $rolesList,
            'quick_role_options' => $this->quickRoleOptions($actorSuper),
            'actor_is_super'     => $actorSuper,
            'can_create_users'   => function_exists('can') ? can('users.create') : $actorSuper,
            'can_edit_users'     => function_exists('can') ? can('users.edit') : $actorSuper,
            'can_delete_users'   => function_exists('can') ? can('users.delete') : $actorSuper,
        ]);
        exit;
    }

    // إضافة مستخدم (سوبر أدمن فقط)
    public function add()
    {
        if (function_exists('requireCan')) {
            requireCan('users.create', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.manage', url('dashboard'));
        }

        if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }

        $rolesList  = class_exists('RolePermission') ? (new RolePermission())->getRoles() : [];
        $validSlugs = ['user', 'manager', 'super_admin', 'superadmin', 'technician', 'storekeeper', 'stock_auditor', 'auditor', 'labs_manager', 'classrooms_manager', 'warehouses_offices_manager', 'lecturer'];
        foreach ($rolesList as $rObj) {
            $validSlugs[] = (string)$rObj->slug;
        }
        $validSlugs = array_values(array_unique($validSlugs));

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf(url('users/index'));
            }

            $rawRole = trim((string)($_POST['role'] ?? 'user'));
            if (!in_array($rawRole, $validSlugs, true)) {
                $rawRole = 'user';
            }
            $newNorm = class_exists('RolePermission') ? RolePermission::normalizeRoleSlug($rawRole) : $rawRole;
            if ($newNorm === 'superadmin') {
                $rawRole = (function_exists('isSuperAdmin') && isSuperAdmin()) ? 'super_admin' : 'user';
            }
            if (!$this->actorCanGrantRole($rawRole)) {
                flash('access_denied', t('msg_role_delegate_unheld'), 'alert alert-danger');
                redirect(url('users/add'));
                exit;
            }

            $data = [
                'username'     => trim((string)($_POST['username'] ?? '')),
                'name'         => trim((string)($_POST['name'] ?? '')),
                'email'        => trim((string)($_POST['email'] ?? '')),
                'password'     => (string)($_POST['password'] ?? ''),
                'role'         => $rawRole,
                // غير المشرف العام (المدير) ينشئ داخل فريقه فقط: مدير الحساب
                // الجديد هو المنفذ نفسه، ولا يقبل manager_id من الطلب.
                'manager_id'   => $this->actorIsSuperAdmin()
                    ? (!empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null)
                    : ((int)($_SESSION['user_id'] ?? 0) ?: null),
                'manager_options' => $this->userModel->getManagerOptions(),
                'manager_err'  => '',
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

            // يوزر مأخوذ (ولو تولّد من البريد) ينرفض هنا برسالة على
            // الحقل، ما ينحفظ بلاحقة صامتة ما يعرفها الموظف
            if ($data['username_err'] === '' && $data['username'] !== ''
                && $this->userModel->usernameExists($data['username'])) {
                $data['username_err'] = t('msg_user_username_exists');
            }

            if ($data['password'] !== '' && strlen($data['password']) < 6) {
                $data['password_err'] = t('msg_user_password_min6');
            }
            if (!$this->userModel->isValidDirectManager(0, $data['manager_id'])) {
                $data['manager_err'] = t('users_manager_invalid');
            }

            if ($data['username_err'] === '' && $data['name_err'] === '' && $data['email_err'] === '' && $data['password_err'] === '' && $data['manager_err'] === '') {
                $data['password'] = password_hash($data['password'], PASSWORD_DEFAULT);

                if ($this->userModel->register($data)) {
                    flash('register_success', t('msg_user_added'));
                    redirect(url('users/index'));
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
            'manager_id'   => null,
            'manager_options' => $this->userModel->getManagerOptions(),
            'manager_err'  => '',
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

    // بطاقة مستخدم كاملة
    public function show($id = null)
    {
        if (function_exists('requireCan')) {
            requireCan('users.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.view', url('dashboard'));
        }

        if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }
        if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }

        if (empty($id)) {
            $id = $_GET['id'] ?? null;
        }
        $id = (int)$id;
        if ($id <= 0) {
            redirect(url('users/index'));
            exit;
        }

        $user = $this->userModel->getUserById($id);
        if (!$user) {
            flash('user_message', t('users_card_not_found'), 'alert alert-warning');
            redirect(url('users/index'));
            exit;
        }

        $actorId    = (int)($_SESSION['user_id'] ?? 0);
        $actorRole  = class_exists('RolePermission')
            ? RolePermission::normalizeRoleSlug($_SESSION['user_role'] ?? 'user')
            : (function_exists('normalizeRole') ? normalizeRole($_SESSION['user_role'] ?? 'user') : 'user');
        $actorSuper = (function_exists('isSuperAdmin') && isSuperAdmin()) || $actorRole === 'superadmin';
        $isSelf     = ($actorId === $id);
        $isPending  = ((int)($user->is_active ?? 1) === 2);
        $canRequests = function_exists('can') ? can('users.requests') : $actorSuper;

        // نفس قواعد قائمة المستخدمين: المشرف العام يرى الكل، المدير يرى فريقه،
        // وغيرهما لا يرى إلا بطاقته. طلبات التسجيل المعلقة لمن عنده صلاحيتها.
        $visible = $actorSuper
            || $isSelf
            || ($actorRole === 'manager' && (int)($user->manager_id ?? 0) === $actorId)
            || ($isPending && $canRequests);
        if (!$visible) {
            flash('access_denied', t('msg_user_no_perm_view'), 'alert alert-danger');
            redirect(url('dashboard'));
            exit;
        }

        $db = new Database();
        $targetRole = class_exists('RolePermission')
            ? RolePermission::normalizeRoleSlug($user->role ?? 'user')
            : (string)($user->role ?? 'user');
        $targetSuper = ($targetRole === 'superadmin');

        // المدير المباشر
        $manager = null;
        if (!empty($user->manager_id)) {
            try {
                $manager = $this->userModel->getUserById((int)$user->manager_id);
            } catch (Throwable $e) {
                $manager = null;
            }
        }

        // قفل الحساب من محاولات الدخول الفاشلة (إن وجد الجدول)
        $lockedUntil = null;
        try {
            $db->query("SELECT MAX(locked_until) AS locked_until FROM login_attempts
                        WHERE email = :email AND locked_until IS NOT NULL AND locked_until > NOW()");
            $db->bind(':email', (string)($user->email ?? ''));
            $lockRow = $db->single();
            $lockedUntil = $lockRow->locked_until ?? null;
        } catch (Throwable $e) {
            $lockedUntil = null;
        }

        // الصلاحيات الفعلية + الاستثناءات + نطاق المواقع
        $rp = class_exists('RolePermission') ? new RolePermission() : null;
        $effective = ['role_perms' => [], 'overrides' => [], 'effective' => []];
        $catalog   = [];
        $scope     = ['mode' => 'all', 'location_ids' => []];
        $scopeLocations = [];
        if ($rp) {
            try {
                $effective = $rp->getUserEffectiveDetails($id, (string)($user->role ?? 'user'));
            } catch (Throwable $e) {}
            try {
                $catalog = RolePermission::visibleModulesCatalog();
            } catch (Throwable $e) {}
            try {
                $scope = $rp->getRoleScope((string)($user->role ?? 'user'));
            } catch (Throwable $e) {}
            if (($scope['mode'] ?? 'all') === 'locations' && !empty($scope['location_ids'])) {
                try {
                    $binds = [];
                    $placeholders = [];
                    foreach (array_values(array_map('intval', $scope['location_ids'])) as $i => $lid) {
                        $placeholders[] = ':loc_' . $i;
                        $binds[':loc_' . $i] = $lid;
                    }
                    $db->query("SELECT id, name_ar, name_en, type FROM locations WHERE id IN ("
                        . implode(',', $placeholders) . ") ORDER BY name_ar ASC");
                    foreach ($binds as $k => $v) $db->bind($k, $v);
                    $scopeLocations = $db->resultSet() ?: [];
                } catch (Throwable $e) {
                    $scopeLocations = [];
                }
            }
        }

        // العهد المسندة
        $assets = [];
        try {
            $assetModel = $this->model('Asset');
            $assets = $assetModel->getAssetsByUserId($id) ?: [];
        } catch (Throwable $e) {
            $assets = [];
        }

        // التذاكر: عدّادات + أحدثها
        $ticketCounts = ['created' => 0, 'assigned' => 0, 'assigned_open' => 0];
        $tickets = [];
        try {
            $binds = [];
            $departmentScope = $this->departmentTicketScope($db, $binds, 'dept_user_counts');
            $db->query("SELECT
                            SUM(CASE WHEN t.created_by = :uid1 THEN 1 ELSE 0 END) AS created_cnt,
                            SUM(CASE WHEN t.assigned_to = :uid2 THEN 1 ELSE 0 END) AS assigned_cnt,
                            SUM(CASE WHEN t.assigned_to = :uid3
                                      AND " . (class_exists('Ticket') ? Ticket::openStatusSql() : "LOWER(COALESCE(t.status,'')) NOT IN ('closed','resolved')") . "
                                     THEN 1 ELSE 0 END) AS assigned_open_cnt
                        FROM tickets t
                        WHERE (t.created_by = :uid4 OR t.assigned_to = :uid5 OR t.requested_for_user_id = :uid6)
                        {$departmentScope}");
            foreach ([':uid1', ':uid2', ':uid3', ':uid4', ':uid5', ':uid6'] as $ph) {
                $db->bind($ph, $id);
            }
            foreach ($binds as $k => $v) $db->bind($k, $v);
            $tc = $db->single();
            $ticketCounts = [
                'created'       => (int)($tc->created_cnt ?? 0),
                'assigned'      => (int)($tc->assigned_cnt ?? 0),
                'assigned_open' => (int)($tc->assigned_open_cnt ?? 0),
            ];
        } catch (Throwable $e) {}
        try {
            $binds = [];
            $departmentScope = $this->departmentTicketScope($db, $binds, 'dept_user_tickets');
            $db->query("SELECT t.id, t.ticket_no, t.subject, t.status, t.priority, t.created_by, t.assigned_to,
                               t.requested_for_user_id, t.created_at
                        FROM tickets t
                        WHERE (t.created_by = :uid1 OR t.assigned_to = :uid2 OR t.requested_for_user_id = :uid3)
                        {$departmentScope}
                        ORDER BY t.created_at DESC, t.id DESC
                        LIMIT 8");
            $db->bind(':uid1', $id);
            $db->bind(':uid2', $id);
            $db->bind(':uid3', $id);
            foreach ($binds as $k => $v) $db->bind($k, $v);
            $tickets = $db->resultSet() ?: [];
        } catch (Throwable $e) {
            $tickets = [];
        }

        // آخر الإجراءات: ما نفّذه المستخدم + ما نُفّذ على حسابه
        $actions = [];
        try {
            if (class_exists('ActionLog')) {
                new ActionLog(); // التأكد من وجود الجدول
            }
            $db->query("SELECT * FROM system_actions
                        WHERE user_id = :uid OR (module = 'users' AND item_id = :iid)
                        ORDER BY id DESC
                        LIMIT 10");
            $db->bind(':uid', $id);
            $db->bind(':iid', $id);
            $actions = $db->resultSet() ?: [];
        } catch (Throwable $e) {
            $actions = [];
        }

        // آخر دخول: من عمود last_login إن وجد، وإلا لا يُعرض
        $lastLogin = null;
        foreach (['last_login', 'last_login_at', 'last_seen_at'] as $col) {
            if (!empty($user->$col)) {
                $lastLogin = (string)$user->$col;
                break;
            }
        }

        $canEdit     = function_exists('can') ? can('users.edit') : $actorSuper;
        $canDelete   = function_exists('can') ? can('users.delete') : $actorSuper;
        $canRoles    = function_exists('can') ? can('settings.roles') : $actorSuper;
        // حماية حساب المشرف العام من غير المشرف العام (نفس قواعد التعديل/التعطيل)
        if ($targetSuper && !$actorSuper) {
            $canEdit = false;
            $canDelete = false;
        }

        $this->view('users/show', [
            'card_user'       => $user,
            'manager'         => $manager,
            'is_self'         => $isSelf,
            'is_pending'      => $isPending,
            'target_role'     => $targetRole,
            'target_super'    => $targetSuper,
            'locked_until'    => $lockedUntil,
            'last_login'      => $lastLogin,
            'catalog'         => $catalog,
            'effective'       => $effective,
            'scope'           => $scope,
            'scope_locations' => $scopeLocations,
            'assets'          => $assets,
            'ticket_counts'   => $ticketCounts,
            'tickets'         => $tickets,
            'actions'         => $actions,
            'can_edit'        => $canEdit,
            'can_delete'      => $canDelete,
            'can_roles'       => $canRoles,
            'actor_is_super'  => $actorSuper,
            'quick_role_options' => $this->quickRoleOptions($actorSuper),
            // الإجراءات السريعة بنفس نطاق القائمة: مشرف عام، أو مدير على فريقه
            'can_quick_manage' => $canEdit && !$isSelf && !$isPending
                && ($actorSuper || ($actorRole === 'manager' && (int)($user->manager_id ?? 0) === $actorId)),
            'can_requests'    => $canRequests,
            'can_preview'     => $canRoles && !$isSelf && empty($_SESSION['impersonator'])
                                 && !($targetSuper && !$actorSuper) && !$isPending
                                 && $this->actorCoversTarget($user),
        ]);
        exit;
    }

    // تعديل المستخدم
   public function edit($id = null)
    {
        if (function_exists('requireCan')) {
            requireCan('users.edit', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.manage', url('dashboard'));
        }

        if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }

        if (empty($id)) {
            $id = $_GET['id'] ?? ($_POST['id'] ?? null);
        }
        $id = (int)$id;

        if (!$id) {
            redirect(url('users/index'));
            exit;
        }

        $user = $this->userModel->getUserById($id);
        if (!$user) {
            redirect(url('users/index'));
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

        // حماية 0: نطاق الإدارة — المدير يعدّل فريقه المباشر أو حسابه فقط،
        // فلا يصل لحساب خارج فريقه بتخمين الرقم (GET وPOST معاً).
        if (!$this->actorCanManageUser($user, true)) {
            flash('access_denied', t('msg_user_quick_not_allowed'), 'alert alert-danger');
            redirect(url('users/index'));
            exit;
        }

        // حماية 1: منع غير المشرف العام من تعديل حساب مشرف عام
        if ($targetIsSuper && !$actorIsSuper) {
            flash('access_denied', t('msg_user_edit_superadmin'), 'alert alert-danger');
            redirect(url('users/index'));
            exit;
        }

        // جلب قائمة الأدوار المتاحة من قاعدة البيانات
        $rolesList     = class_exists('RolePermission') ? (new RolePermission())->getRoles() : [];
        $validSlugs    = ['user', 'manager', 'super_admin', 'superadmin', 'technician', 'storekeeper', 'stock_auditor', 'auditor', 'labs_manager', 'classrooms_manager', 'warehouses_offices_manager', 'lecturer'];
        $roleLabelsMap = [];
        foreach ($rolesList as $rObj) {
            $validSlugs[] = (string)$rObj->slug;
            $roleLabelsMap[(string)$rObj->slug] = roleDisplayName($rObj);
        }
        $validSlugs = array_values(array_unique($validSlugs));

        $isSelf = ((int)($_SESSION['user_id'] ?? 0) === $id);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf(url('users/index'));
            }

            $rawRole = trim((string)($_POST['role'] ?? ($user->role ?? 'user')));

            $data = [
                'id'           => $id,
                'username'     => trim((string)($_POST['username'] ?? '')),
                'name'         => trim((string)($_POST['name'] ?? '')),
                'email'        => trim((string)($_POST['email'] ?? '')),
                'password'     => trim((string)($_POST['password'] ?? '')),
                'role'         => $rawRole,
                // المدير المباشر يغيّره المشرف العام بس؛ غيره يبقى الحالي
                // (المدير يعدّل فريقه، فما ينقلهم لمدير ثاني من عنده).
                'manager_id'   => $actorIsSuper
                    ? (!empty($_POST['manager_id']) ? (int)$_POST['manager_id'] : null)
                    : (!empty($user->manager_id) ? (int)$user->manager_id : null),
                'manager_options' => $this->userModel->getManagerOptions($id),
                'manager_err'  => '',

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

            // يوزر مأخوذ من موظف ثاني ما ينحفظ (بقاء يوزره هو مستثنى)
            if ($data['username_err'] === ''
                && $this->userModel->usernameExistsForOtherUser($data['username'], $id)) {
                $data['username_err'] = t('msg_user_username_exists_other');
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
                redirect(url('users/edit', ['id' => $id]));
                exit;
            }

            // حماية 3ب: دور أوسع من صلاحيات المنفذ ما يُمنح لغيره
            if (!$isSelf && $newNorm !== $targetNorm && !$this->actorCanGrantRole($data['role'])) {
                flash('access_denied', t('msg_role_delegate_unheld'), 'alert alert-danger');
                redirect(url('users/edit', ['id' => $id]));
                exit;
            }

            // حماية 4: منع تخفيض صلاحيات آخر مشرف عام في النظام
            if ($targetIsSuper && !in_array($newNorm, ['superadmin', 'super_admin'], true)) {
                $db = new Database();
                $db->query("SELECT COUNT(*) AS cnt FROM users WHERE LOWER(REPLACE(COALESCE(role,''),'_','')) = 'superadmin'");
                $superCount = (int)($db->single()->cnt ?? 0);
                if ($superCount <= 1) {
                    flash('user_message', t('msg_user_demote_last_superadmin'), 'alert alert-danger');
                    redirect(url('users/edit', ['id' => $id]));
                    exit;
                }
            }

            if ($data['password'] !== '' && strlen($data['password']) < 6) {
                $data['password_err'] = t('msg_user_password_min6');
            }

            // تغيير كلمة مرور موظف ثاني من التعديل = إعادة تعيين:
            // نفس شرط الإجراء السريع، هدف أقوى باستثناء فردي يُمنع
            if (!$isSelf && $data['password'] !== '' && !$this->actorCoversTarget($user)) {
                flash('access_denied', t('msg_user_target_stronger'), 'alert alert-danger');
                redirect(url('users/edit', ['id' => $id]));
                exit;
            }

            if (!$this->userModel->isValidDirectManager($id, $data['manager_id'])) {
                if (!$actorIsSuper) {
                    // غير المشرف ما اختار المدير أصلاً (يبقى الحالي):
                    // مدير قديم صار غير صالح (محاضر/موقف) ما يعلّق
                    // تعديله، ينفك ويصير بدون مدير لين يعيّن المشرف.
                    $data['manager_id'] = null;
                } else {
                    $data['manager_err'] = t('users_manager_invalid');
                }
            }

            if ($data['username_err'] === '' && $data['name_err'] === '' && $data['email_err'] === '' && $data['password_err'] === '' && $data['manager_err'] === '') {
                $passwordChanged = ($data['password'] !== '');
                if ($passwordChanged) {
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
                        // غيّرت كلمة مرورك بنفسك: معرّف جلسة جديد + CSRF جديد.
                        // (تغيير كلمة مرور موظف ثاني ما يقدر يجدد جلسته من هنا؛
                        // ما فيه سجل جلسات بالخادم، وجلسته تنتهي بالخمول/الخروج.)
                        if ($passwordChanged && function_exists('regenerateSessionId')) {
                            regenerateSessionId(true);
                        }
                    }

                    $clearedOverrides = (!$isSelf && $newNorm !== $targetNorm)
                        ? $this->clearOverridesOnDowngrade($id, $targetNorm, $newNorm) : 0;
                    flash('user_message', t('msg_user_updated')
                        . ($clearedOverrides > 0
                            ? ' ' . t('msg_user_overrides_cleared', ['count' => $clearedOverrides])
                            : ''));
                    redirect(url('users/index'));
                    exit;
                }

                die('حدث خطأ');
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
            'manager_id'   => !empty($user->manager_id) ? (int)$user->manager_id : null,
            'manager_options' => $this->userModel->getManagerOptions($id),
            'manager_err'  => '',
            'roles_list'   => $rolesList,
            'username_err' => '',
            'name_err'     => '',
            'email_err'    => '',
            'password_err' => ''
        ];

        $this->view('users/edit', $data);
        exit;
    }

    // إعادة تعيين كلمة مرور مستخدم من الإجراءات السريعة (POST فقط)
    public function resetPassword()
    {
        [$user, $actorSuper, $targetSuper, $returnUrl] = $this->quickActionTarget('msg_user_reset_password_self');
        $id = (int)$user->id;

        if (!$this->actorCoversTarget($user)) {
            flash('access_denied', t('msg_user_target_stronger'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        // لا trim: كلمة المرور تُحفظ كما أدخلها المسؤول بالضبط.
        $password = (string)($_POST['new_password'] ?? '');
        $confirm  = (string)($_POST['confirm_password'] ?? '');

        if (strlen($password) < 8) {
            flash('user_message', t('msg_user_password_min8'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }
        if (!hash_equals($password, $confirm)) {
            flash('user_message', t('msg_user_password_mismatch'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        // جلسة مسؤول مخترقة ما تعيد تعيين كلمات مرور الكل بحلقة:
        // 20 إعادة تعيين بالساعة للمسؤول الواحد تكفي الشغل الطبيعي
        if (function_exists('rateLimitHit')) {
            $rateResult = rateLimitHit('admin_password_reset', rateLimitActorKey(), 20, 3600);
            if (!$rateResult['allowed']) {
                flash('user_message', t('msg_rate_limited', [
                    'minutes' => rateLimitRetryMinutes((int)$rateResult['retry_after']),
                ]), 'alert alert-danger');
                redirect($returnUrl);
                exit;
            }
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false || !$this->userModel->resetPassword($id, $hash)) {
            flash('user_message', t('msg_user_password_reset_failed'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        // سجل الإجراءات يوثق الحدث فقط؛ كلمة المرور لا تُسجل ولا تُعاد للواجهة.
        $this->loadActionLog();
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'users',
                'action_type' => 'update',
                'item_id'     => $id,
                'item_name'   => 'حساب موظف: ' . (string)($user->name ?? "#{$id}"),
                'note'        => t('users_quick_password_log_note'),
            ]);
        }

        flash('user_message', t('msg_user_password_reset_success', [
            'name' => (string)($user->name ?? $user->username ?? "#{$id}"),
        ]), 'alert alert-success');
        redirect($returnUrl);
        exit;
    }

    // تغيير دور مستخدم من الإجراءات السريعة (POST فقط)
    public function changeRole()
    {
        [$user, $actorSuper, $targetSuper, $returnUrl] = $this->quickActionTarget('msg_user_change_role_self');
        $id = (int)$user->id;

        $options = $this->quickRoleOptions($actorSuper);
        $newRole = $this->normalizedRole($_POST['role'] ?? '');
        if (!array_key_exists($newRole, $options)) {
            // يشمل محاولة منح المشرف العام من غير مشرف عام؛ الخيار غير موجود له أصلاً
            flash('user_message', t('msg_user_role_invalid'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        if (!$this->actorCanGrantRole($newRole)) {
            flash('access_denied', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        $oldRole = $this->normalizedRole($user->role ?? 'user');
        if ($newRole === $oldRole) {
            flash('user_message', t('msg_user_role_unchanged'), 'alert alert-info');
            redirect($returnUrl);
            exit;
        }

        // منع تخفيض آخر مشرف عام (نفس حماية صفحة التعديل)
        if ($targetSuper && $newRole !== 'superadmin') {
            $db = new Database();
            $db->query("SELECT COUNT(*) AS cnt FROM users WHERE LOWER(REPLACE(COALESCE(role,''),'_','')) = 'superadmin'");
            $superCount = (int)($db->single()->cnt ?? 0);
            if ($superCount <= 1) {
                flash('user_message', t('msg_user_demote_last_superadmin'), 'alert alert-danger');
                redirect($returnUrl);
                exit;
            }
        }

        // صيغة التخزين الحالية بحسابات المشرف العام هي super_admin
        $storedRole = $newRole === 'superadmin' ? 'super_admin' : $newRole;
        if (!$this->userModel->updateRole($id, $storedRole)) {
            flash('user_message', t('msg_user_role_change_failed'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        $this->loadActionLog();
        if (class_exists('ActionLog')) {
            $allLabels = $this->quickRoleOptions(true);
            ActionLog::recordDiff(
                [
                    'module'      => 'users',
                    'action_type' => 'update',
                    'item_id'     => $id,
                    'item_name'   => 'حساب موظف: ' . (string)($user->name ?? "#{$id}"),
                ],
                ['role' => $oldRole],
                ['role' => $newRole],
                ['role' => 'الدور والصلاحيات'],
                ['role' => $allLabels]
            );
        }

        $clearedOverrides = $this->clearOverridesOnDowngrade($id, $oldRole, $newRole);
        flash('user_message', t('msg_user_role_changed', [
            'name' => (string)($user->name ?? $user->username ?? "#{$id}"),
            'role' => $options[$newRole],
        ]) . ($clearedOverrides > 0
            ? ' ' . t('msg_user_overrides_cleared', ['count' => $clearedOverrides]) : ''),
            'alert alert-success');
        redirect($returnUrl);
        exit;
    }

    // تعطيل/تفعيل المستخدم (POST فقط)
    public function delete($id = null)
    {
        if (function_exists('requireCan')) {
            requireCan('users.delete', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('users.manage', url('dashboard'));
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('user_message', t('msg_user_invalid_request'), 'alert alert-danger');
            redirect(url('users/index'));
            exit;
        }
        verify_csrf(url('users/index'));

        if (empty($id)) {
            $id = $_POST['id'] ?? null;
        }
        $id = (int)$id;
        $returnUrl = $this->quickActionReturnUrl($id);

        if ($id <= 0) {
            redirect($returnUrl);
            exit;
        }

        if ($id === (int)($_SESSION['user_id'] ?? 0)) {
            flash('user_message', t('msg_user_disable_self'), 'alert alert-warning');
            redirect($returnUrl);
            exit;
        }

        $u = $this->userModel->getUserById($id);
        if (!$u) {
            redirect($returnUrl);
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

        // حماية 0: طلبات التسجيل المعلقة لا تُفعَّل من هنا أبداً،
        // حتى لا يُتجاوز قبول الطلب من صفحة طلبات التسجيل.
        if ((int)($u->is_active ?? 1) === 2) {
            flash('user_message', t('msg_user_quick_pending'), 'alert alert-warning');
            redirect($returnUrl);
            exit;
        }

        // حماية 0ب: نطاق الإدارة — المدير يعطّل/يفعّل فريقه المباشر فقط.
        if (!$this->actorCanManageUser($u)) {
            flash('access_denied', t('msg_user_quick_not_allowed'), 'alert alert-danger');
            redirect($returnUrl);
            exit;
        }

        // حماية 1: منع غير المشرف العام من تعطيل أو تفعيل حساب مشرف عام
        if ($targetIsSuper && !$actorIsSuper) {
            flash('user_message', t('msg_user_disable_superadmin'), 'alert alert-danger');
            redirect($returnUrl);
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
                redirect($returnUrl);
                exit;
            }
        }

        if ($this->userModel->setActive($id, $newVal)) {
            if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                $statusLabels = ['1' => 'نشط (مفعّل)', '0' => 'موقّف'];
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

            // تعطيل الحساب يمسح استثناءات allow السارية حتى ما ترجع
            // من نفسها عند إعادة التفعيل؛ deny التقييدية تبقى
            $clearedOverrides = 0;
            if ($newVal === 0) {
                $this->loadRolePermission();
                if (class_exists('RolePermission')) {
                    $clearedOverrides = (new RolePermission())->clearAllowOverrides($id);
                }
            }
            flash('user_message', ($newVal ? t('msg_user_activated') : t('msg_user_deactivated'))
                . ($clearedOverrides > 0
                    ? ' ' . t('msg_user_overrides_cleared', ['count' => $clearedOverrides]) : ''));
            redirect($returnUrl);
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
            requirePermission('users.requests', url('dashboard'));
        }

        $pending = $this->userModel->getPendingUsers();
        $this->view('users/requests', ['requests' => $pending]);
        exit;
    }
    // قبول طلب تسجيل + تحديد الصلاحية + إرسال إيميل
    public function approve()
    {
        requirePermission('users.requests', url('dashboard'));

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('users/requests'));
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('users/requests'));
        }

        $id   = (int)($_POST['id'] ?? 0);
        $role = normalizeRole($_POST['role'] ?? 'user');
        if (!in_array($role, ['user', 'manager', 'labs_manager', 'classrooms_manager', 'warehouses_offices_manager', 'lecturer'], true)) {
            $role = 'user';
        }

        if (!$this->actorCanGrantRole($role)) {
            flash('access_denied', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect(url('users/requests'));
            exit;
        }

        $user = $id > 0 ? $this->userModel->getUserById($id) : null;
        if (!$user || (int)($user->is_active ?? 0) !== 2) {
            flash('user_message', t('msg_user_request_gone'), 'alert alert-warning');
            redirect(url('users/requests'));
            exit;
        }

        if ($this->userModel->approveUser($id, $role)) {
            $roleAr   = [
                'manager' => t('msg_user_role_manager'),
                'labs_manager' => t('users_role_labs_manager'),
                'classrooms_manager' => t('users_role_classrooms_manager'),
            'warehouses_offices_manager' => t('users_role_warehouses_offices_manager'),
                'lecturer' => t('users_role_lecturer'),
            ][$role] ?? t('msg_user_role_employee');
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

        redirect(url('users/requests'));
        exit;
    }

    // رفض طلب تسجيل معلق
    public function reject()
    {
        requirePermission('users.requests', url('dashboard'));

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('users/requests'));
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('users/requests'));
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $this->userModel->rejectPendingUser($id)) {
            flash('user_message', t('msg_user_request_rejected'), 'alert alert-info');
        } else {
            flash('user_message', t('msg_user_request_not_found'), 'alert alert-warning');
        }

        redirect(url('users/requests'));
        exit;
    }
}