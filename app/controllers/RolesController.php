<?php

if (!class_exists('RolePermission') && defined('APPROOT') && is_file(APPROOT . '/models/RolePermission.php')) {
    require_once APPROOT . '/models/RolePermission.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class RolesController extends Controller
{
    private $rpModel;
    private $locationModel;
    private $db;

    public function __construct()
    {
        $rawPage  = urldecode((string)($_GET['page'] ?? ''));
        $normPage = trim(strtolower(str_replace('\\', '/', $rawPage)), "/ \t\n\r\0\x0B");

        // السماح بإنهاء وضع المعاينة بشرط وجود جلسة impersonator نشطة (دون طلب settings.roles)
        if (in_array($normPage, ['roles/stop_preview', 'roles/stoppreview'], true) && !empty($_SESSION['impersonator'])) {
            $this->rpModel = new RolePermission();
            $this->db      = new Database();
            return;
        }

        requireCan('settings.roles', 'dashboard/index');
        $this->rpModel       = new RolePermission();
        $this->locationModel = $this->model('Location');
        $this->db            = new Database();
    }

    /**
     * هل يقدر المنفذ يمنح هذي الصلاحيات؟ المشرف العام دائماً،
     * وغيره بس صلاحيات عنده إياها فعلاً (نفس قاعدة مصفوفة الأدوار).
     */
    private function actorCanGrantPerms(array $permKeys): bool
    {
        if (isSuperAdmin()) {
            return true;
        }
        foreach ($permKeys as $pk) {
            if (!can((string)$pk)) {
                return false;
            }
        }
        return true;
    }

    public function index()
    {
        $roles        = $this->rpModel->getRoles();
        $selectedSlug = RolePermission::normalizeRoleSlug((string)($_GET['role'] ?? 'manager'));
        $activeTab    = (string)($_GET['tab'] ?? 'matrix');

        $selectedRole = $this->rpModel->getRoleBySlug($selectedSlug);
        if (!$selectedRole && !empty($roles)) {
            $selectedRole = $roles[0];
            $selectedSlug = $selectedRole->slug;
        }

        $rolePerms = $this->rpModel->getRolePermissionKeys($selectedSlug);
        $roleScope = $this->rpModel->getRoleScope($selectedSlug);
        $locations = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];

        // سجل تغييرات الصلاحيات (التبويب 3)
        $auditLogs = [];
        try {
            $this->db->query("SELECT * FROM system_actions WHERE module = 'roles' ORDER BY id DESC LIMIT 50");
            $auditLogs = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {}

        // المستخدمون وصلاحياتهم الفعلية واستثناءاتهم (التبويب 4)
        $users = [];
        try {
            $this->db->query("SELECT id, username, name, email, role, COALESCE(is_active,1) AS is_active
                              FROM users
                              ORDER BY name ASC");
            $users = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {}

        $selectedUserId = (int)($_GET['user_id'] ?? 0);
        $selectedUser   = null;
        $userEffective  = null;

        if ($selectedUserId <= 0 && !empty($users)) {
            $selectedUserId = (int)$users[0]->id;
        }

        foreach ($users as $u) {
            if ((int)$u->id === $selectedUserId) {
                $selectedUser = $u;
                break;
            }
        }

        if ($selectedUser) {
            $userEffective = $this->rpModel->getUserEffectiveDetails(
                (int)$selectedUser->id,
                (string)($selectedUser->role ?? 'user')
            );
        }

        $allActiveOverrides = $this->rpModel->getAllActiveOverrides();
        $permissionReview = $activeTab === 'review'
            ? $this->rpModel->permissionReview()
            : ['rows' => [], 'warning_count' => 0, 'sensitive_count' => 0];

        $this->view('roles/index', [
            'roles'                => $roles,
            'selected_role'        => $selectedRole,
            'selected_slug'        => $selectedSlug,
            'active_tab'           => $activeTab,
            'catalog'              => RolePermission::visibleModulesCatalog(),
            'role_perms'           => $rolePerms,
            'role_scope'           => $roleScope,
            'locations'            => $locations,
            'audit_logs'           => $auditLogs,
            'users'                => $users,
            'selected_user'        => $selectedUser,
            'user_effective'       => $userEffective,
            'all_active_overrides' => $allActiveOverrides,
            'permission_review'    => $permissionReview,
        ]);
    }

    public function saveMatrix()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index'));
        }

        $slug = RolePermission::normalizeRoleSlug((string)($_POST['role_slug'] ?? ''));
        $role = $this->rpModel->getRoleBySlug($slug);
        if (!$role) {
            flash('roles_msg', t('msg_role_not_found'), 'alert alert-danger');
            redirect(url('roles/index'));
            return;
        }

        if ($slug === 'superadmin') {
            flash('roles_msg', t('msg_role_superadmin_protected'), 'alert alert-warning');
            redirect(url('roles/index', ['role' => '']) . urlencode($slug));
            return;
        }

        if (!isSuperAdmin() && $slug === normalizedUserRole()) {
            flash('roles_msg', t('msg_role_edit_own'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => '']) . urlencode($slug));
            return;
        }

        // تعديل مصفوفة دور نطاقه أوسع من المنفذ يمنح صلاحياته
        // لمستخدمي ذاك الدور بنطاق ما عند المنفذ إياه
        if (!$this->rpModel->roleScopeCoversRole(normalizedUserRole(), $slug)) {
            flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => '']) . urlencode($slug));
            return;
        }

        $oldPerms = $this->rpModel->getRolePermissionKeys($slug);
        $newPerms = array_values(array_unique(array_map('strval', $_POST['perms'] ?? [])));

        if (!isSuperAdmin()) {
            $newPerms = array_values(array_filter($newPerms, fn($pk) => can($pk)));
        }

        // صلاحيات الوحدات المعطّلة مؤقتاً مخفية من المصفوفة: نحتفظ بمنحها
        // الحالية كما هي حتى لا يمسحها الحفظ، وتعود عند إعادة التفعيل.
        $hiddenPerms = array_values(array_diff(RolePermission::allPermissionKeys(), RolePermission::visiblePermissionKeys()));
        $newPerms = array_values(array_unique(array_merge($newPerms, array_intersect($oldPerms, $hiddenPerms))));

        $this->rpModel->replaceRolePermissions($slug, $newPerms);

        if (class_exists('ActionLog')) {
            $added   = array_values(array_diff($newPerms, $oldPerms));
            $removed = array_values(array_diff($oldPerms, $newPerms));
            $permLabel = function (string $key): string {
                foreach (RolePermission::modulesCatalog() as $mod => $def) {
                    foreach (array_merge($def['crud'] ?? [], $def['special'] ?? []) as $act => $lbl) {
                        if ($key === $mod . '.' . $act) {
                            return $def['label'] . ': ' . $lbl;
                        }
                    }
                }
                return $key;
            };

            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => (int)$role->id,
                'item_name'   => 'صلاحيات الدور: ' . $role->name_ar,
                'note'        => 'تم تحديث جدول الصلاحيات (+' . count($added) . ' مضافة / -' . count($removed) . ' مسحوبة)',
                'before_data' => [
                    '_rollback_type' => 'matrix',
                    '_role_slug'     => $slug,
                    '_perms'         => $oldPerms,
                    'عدد الصلاحيات'  => count($oldPerms) . ' صلاحية',
                    'المسحوبة'       => !empty($removed) ? implode('، ', array_map($permLabel, $removed)) : 'لا يوجد',
                ],
                'after_data' => [
                    'عدد الصلاحيات'  => count($newPerms) . ' صلاحية',
                    'المضافة'        => !empty($added) ? implode('، ', array_map($permLabel, $added)) : 'لا يوجد',
                ],
            ]);
        }

        flash('roles_msg', t('msg_role_matrix_saved', ['role' => roleDisplayName($role)]));
        redirect(url('roles/index', ['role' => $slug, 'tab' => 'matrix']));
    }

    /** استعادة صلاحيات الدور الجاهز لافتراضيها (يصلح دوراً ناقص الزرع) */
    public function restoreDefaults()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index'));
        }

        $slug = RolePermission::normalizeRoleSlug((string)($_POST['role_slug'] ?? ''));
        $role = $this->rpModel->getRoleBySlug($slug);
        if (!$role) {
            flash('roles_msg', t('msg_role_not_found'), 'alert alert-danger');
            redirect(url('roles/index'));
            return;
        }
        if ($slug === 'superadmin') {
            flash('roles_msg', t('msg_role_superadmin_protected'), 'alert alert-warning');
            redirect(url('roles/index', ['role' => '']) . urlencode($slug));
            return;
        }
        if (!isSuperAdmin() && $slug === normalizedUserRole()) {
            flash('roles_msg', t('msg_role_edit_own'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => '']) . urlencode($slug));
            return;
        }
        if (!$this->rpModel->roleScopeCoversRole(normalizedUserRole(), $slug)
            || !$this->actorCanGrantPerms(RolePermission::defaultPermissionsFor($slug) ?? [])) {
            flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => '']) . urlencode($slug));
            return;
        }
        if (RolePermission::defaultPermissionsFor($slug) === null) {
            flash('roles_msg', t('msg_role_no_defaults'), 'alert alert-warning');
            redirect(url('roles/index', ['role' => '']) . urlencode($slug));
            return;
        }

        $oldPerms = $this->rpModel->getRolePermissionKeys($slug);
        $this->rpModel->restoreRoleDefaults($slug);
        $newPerms = $this->rpModel->getRolePermissionKeys($slug);

        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => (int)$role->id,
                'item_name'   => 'استعادة الإعدادات الافتراضية للدور: ' . $role->name_ar,
                'note'        => 'تمت إعادة الدور إلى صلاحياته الافتراضية (' . count($oldPerms) . ' ← ' . count($newPerms) . ' صلاحية)',
                'before_data' => [
                    '_rollback_type' => 'matrix',
                    '_role_slug'     => $slug,
                    '_perms'         => $oldPerms,
                    'عدد الصلاحيات'  => count($oldPerms) . ' صلاحية',
                ],
                'after_data' => [
                    'عدد الصلاحيات' => count($newPerms) . ' صلاحية',
                ],
            ]);
        }

        flash('roles_msg', t('msg_role_defaults_restored', ['role' => roleDisplayName($role), 'count' => count($newPerms)]));
        redirect(url('roles/index', ['role' => $slug, 'tab' => 'matrix']));
    }

    public function saveScope()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index'));
        }

        $slug = RolePermission::normalizeRoleSlug((string)($_POST['role_slug'] ?? ''));
        $role = $this->rpModel->getRoleBySlug($slug);
        if (!$role || $slug === 'superadmin') {
            redirect(url('roles/index', ['role' => $slug, 'tab' => 'scope']));
            return;
        }

        if (!isSuperAdmin() && $slug === normalizedUserRole()) {
            flash('roles_msg', t('msg_role_edit_own_scope'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => $slug, 'tab' => 'scope']));
            return;
        }

        $oldScope = $this->rpModel->getRoleScope($slug);
        $newMode  = (string)($_POST['scope_mode'] ?? 'all');
        $newLocs  = array_values(array_unique(array_map('intval', $_POST['location_ids'] ?? [])));
        // التفويض بحدود نطاق المنفذ نفسه: ما يمنح all ولا مواقع
        // برا نطاقه (مبنى 19 وهو على مبنى 1) ولا own من نطاق مواقع
        if (!$this->rpModel->roleScopeCoversScope(normalizedUserRole(), $newMode, $newLocs)) {
            flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => $slug, 'tab' => 'scope']));
            return;
        }

        $this->rpModel->saveRoleScope($slug, $newMode, $newLocs);

        $modeNames = ['all' => 'كل المواقع', 'locations' => 'مواقع محددة وفروعها', 'own' => 'أصوله وبلاغاته فقط'];
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => (int)$role->id,
                'item_name'   => 'نطاق مواقع الدور: ' . $role->name_ar,
                'note'        => 'تم تغيير نطاق المواقع إلى: ' . ($modeNames[$newMode] ?? $newMode),
                'before_data' => [
                    '_rollback_type' => 'scope',
                    '_role_slug'     => $slug,
                    '_mode'          => $oldScope['mode'],
                    '_location_ids'  => $oldScope['location_ids'],
                    'النطاق'         => $modeNames[$oldScope['mode']] ?? $oldScope['mode'],
                ],
                'after_data' => [
                    'النطاق' => $modeNames[$newMode] ?? $newMode,
                ],
            ]);
        }

        flash('roles_msg', t('msg_role_scope_updated'));
        redirect(url('roles/index', ['role' => $slug, 'tab' => 'scope']));
    }

    public function createRole()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index'));
        }

        $name  = trim((string)($_POST['name_ar'] ?? ''));
        $desc  = trim((string)($_POST['description'] ?? ''));
        $clone = trim((string)($_POST['clone_from'] ?? ''));

        // نسخ دور أوسع من صلاحيات المنفذ (مثل المشرف العام) تصعيد مقنّع
        if ($clone !== '' && !isSuperAdmin()) {
            $cloneSlug = RolePermission::normalizeRoleSlug($clone);
            if ($cloneSlug === 'superadmin'
                || !$this->actorCanGrantPerms($this->rpModel->getRolePermissionKeys($cloneSlug))
                || !$this->rpModel->roleScopeCoversRole(normalizedUserRole(), $cloneSlug)) {
                flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
                redirect(url('roles/index'));
                return;
            }
        }

        $res = $this->rpModel->createRole($name, $desc, $clone);
        if ($res['ok']) {
            // دور جديد بلا نسخ يولد بنطاق all بالنموذج: من نطاقه
            // مقيد يرث الدور نطاقه هو، لا أوسع منه
            if ($clone === '' && !isSuperAdmin()) {
                $actorScope = $this->rpModel->getRoleScope(normalizedUserRole());
                if (($actorScope['mode'] ?? 'all') !== 'all') {
                    $this->rpModel->saveRoleScope(
                        $res['slug'], (string)$actorScope['mode'],
                        (array)($actorScope['location_ids'] ?? []));
                }
            }
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'roles',
                    'action_type' => 'create',
                    'item_id'     => 0,
                    'item_name'   => 'دور جديد: ' . $name,
                    'note'        => $clone !== '' ? "تم إنشاء دور جديد منسوخ من ({$clone})" : 'تم إنشاء دور جديد',
                ]);
            }
            flash('roles_msg', $res['message']);
            redirect(url('roles/index', ['role' => '']) . urlencode($res['slug']));
            return;
        }

        flash('roles_msg', $res['message'], 'alert alert-danger');
        redirect(url('roles/index'));
    }

    public function deleteRole()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index'));
        }

        $slug = RolePermission::normalizeRoleSlug((string)($_POST['role_slug'] ?? ''));
        $res  = $this->rpModel->deleteRole($slug);

        if ($res['ok'] && class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'delete',
                'item_id'     => 0,
                'item_name'   => 'حذف دور: ' . $slug,
                'note'        => 'تم حذف دور مخصص من النظام',
            ]);
        }

        flash('roles_msg', $res['message'], $res['ok'] ? 'alert alert-success' : 'alert alert-danger');
        redirect(url('roles/index'));
    }

    public function rollback()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index', ['tab' => 'audit']));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index', ['tab' => 'audit']));
        }

        $logId = (int)($_POST['log_id'] ?? 0);
        $this->db->query("SELECT * FROM system_actions WHERE id = :id AND module = 'roles' LIMIT 1");
        $this->db->bind(':id', $logId);
        $log = $this->db->single();

        if (!$log || empty($log->before_data)) {
            flash('roles_msg', t('msg_role_rollback_no_data'), 'alert alert-danger');
            redirect(url('roles/index', ['tab' => 'audit']));
            return;
        }

        $before = json_decode((string)$log->before_data, true);
        $type   = $before['_rollback_type'] ?? '';
        $slug   = RolePermission::normalizeRoleSlug((string)($before['_role_slug'] ?? ''));

        if ($slug === '' || $slug === 'superadmin') {
            flash('roles_msg', t('msg_role_rollback_not_possible'), 'alert alert-warning');
            redirect(url('roles/index', ['tab' => 'audit']));
            return;
        }

        // التراجع ما يتجاوز حمايات الحفظ: دورك نفسه ما ترجّعه،
        // وصلاحيات/نطاق أوسع منك ما تمنحها بالتراجع.
        if (!isSuperAdmin() && $slug === normalizedUserRole()) {
            flash('roles_msg', t('msg_role_edit_own'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => $slug, 'tab' => 'audit']));
            return;
        }
        if ($type === 'matrix' && isset($before['_perms']) && is_array($before['_perms'])
            && !$this->actorCanGrantPerms($before['_perms'])) {
            flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => $slug, 'tab' => 'audit']));
            return;
        }
        if ($type === 'scope' && !$this->rpModel->roleScopeCoversScope(
                normalizedUserRole(), (string)($before['_mode'] ?? 'all'),
                array_map('intval', (array)($before['_location_ids'] ?? [])))) {
            flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect(url('roles/index', ['role' => $slug, 'tab' => 'audit']));
            return;
        }

        if ($type === 'matrix' && isset($before['_perms']) && is_array($before['_perms'])) {
            $this->rpModel->replaceRolePermissions($slug, $before['_perms']);
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'roles',
                    'action_type' => 'update',
                    'item_id'     => $logId,
                    'item_name'   => 'استعادة صلاحيات: ' . $slug,
                    'note'        => "تمت استعادة جدول الصلاحيات السابق من السجل #{$logId}",
                ]);
            }
            flash('roles_msg', t('msg_role_rollback_matrix_done'));
        } elseif ($type === 'scope' && isset($before['_mode'])) {
            $this->rpModel->saveRoleScope($slug, (string)$before['_mode'], (array)($before['_location_ids'] ?? []));
            flash('roles_msg', t('msg_role_rollback_scope_done'));
        }

        redirect(url('roles/index', ['role' => $slug, 'tab' => 'audit']));
    }

    /**
     * ==================== المرحلة الثانية: الاستثناءات الفردية ====================
     */
    public function saveOverride()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index', ['tab' => 'users']));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index', ['tab' => 'users']));
        }

        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $permKey      = trim((string)($_POST['perm_key'] ?? ''));
        $effect       = ((string)($_POST['effect'] ?? 'allow')) === 'deny' ? 'deny' : 'allow';
        $expiresAt    = trim((string)($_POST['expires_at'] ?? ''));
        $reason       = trim((string)($_POST['reason'] ?? ''));
        $actorId      = (int)($_SESSION['user_id'] ?? 0);

        $redirectUrl = url('roles/index', ['tab' => 'users', 'user_id' => $targetUserId]);

        if ($targetUserId <= 0) {
            flash('roles_msg', t('msg_role_choose_employee'), 'alert alert-danger');
            redirect($redirectUrl);
            return;
        }

        // حماية 1: منع تعديل استثناءات حسابك الشخصي
        if ($targetUserId === $actorId) {
            flash('roles_msg', t('msg_role_own_override'), 'alert alert-danger');
            redirect($redirectUrl);
            return;
        }

        // جلب بيانات الموظف المستهدف
        $this->db->query("SELECT id, name, role FROM users WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $targetUserId);
        $targetUser = $this->db->single();
        if (!$targetUser) {
            flash('roles_msg', t('msg_role_employee_not_found'), 'alert alert-danger');
            redirect(url('roles/index', ['tab' => 'users']));
            return;
        }

        // حماية 2: المشرف العام يمتلك كل الصلاحيات
        if (RolePermission::normalizeRoleSlug((string)$targetUser->role) === 'superadmin') {
            flash('roles_msg', t('msg_role_superadmin_all_perms'), 'alert alert-warning');
            redirect($redirectUrl);
            return;
        }

        // حماية 3: غير المشرف العام ما يمنح ولا يسحب صلاحية ما
        // عنده إياها، ولا يعدّل استثناءات حساب نطاق مواقعه أوسع منه
        if (!isSuperAdmin() && (!can($permKey)
            || !$this->rpModel->roleScopeCoversRole(
                normalizedUserRole(), (string)$targetUser->role))) {
            flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect($redirectUrl);
            return;
        }

        $res = $this->rpModel->saveUserOverride($targetUserId, $permKey, $effect, $expiresAt, $reason, $actorId);
        if ($res['ok'] && class_exists('ActionLog')) {
            $effLabel = $effect === 'allow' ? 'منح خاص' : 'سحب خاص';
            $expLabel = $expiresAt !== '' ? str_replace('T', ' ', $expiresAt) : 'دائم';
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => $targetUserId,
                'item_name'   => 'صلاحية خاصة للموظف: ' . $targetUser->name,
                'note'        => "{$effLabel} ({$permKey}) - الانتهاء: {$expLabel}" . ($reason !== '' ? " - السبب: {$reason}" : ''),
            ]);
        }

        flash('roles_msg', $res['message'], $res['ok'] ? 'alert alert-success' : 'alert alert-danger');
        redirect($redirectUrl);
    }

    public function revokeOverride()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index', ['tab' => 'users']));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index', ['tab' => 'users']));
        }

        $overrideId   = (int)($_POST['override_id'] ?? 0);
        $targetUserId = (int)($_POST['user_id'] ?? 0);

        // إلغاء استثناء سحب عن نفسك يرجّع لك صلاحية مسحوبة: ممنوع
        // مثل منع منح نفسك استثناء (saveOverride).
        try {
            $this->db->query("SELECT user_id, perm_key FROM user_permissions WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $overrideId);
            $existingOverride = $this->db->single();
        } catch (Throwable $e) {
            $existingOverride = null;
        }
        // إلغاء deny يرجّع الصلاحية، وإلغاء allow يسحبها: الاثنان
        // بحدود صلاحيات المنفذ، فما يلغي استثناءً بصلاحية ما عنده
        if ($existingOverride && !isSuperAdmin()
            && !can((string)$existingOverride->perm_key)) {
            flash('roles_msg', t('msg_role_delegate_unheld'), 'alert alert-danger');
            redirect(url('roles/index', ['tab' => 'users', 'user_id' => $targetUserId]));
            return;
        }
        if ($existingOverride
            && (int)$existingOverride->user_id === (int)($_SESSION['user_id'] ?? 0)) {
            flash('roles_msg', t('msg_role_own_override'), 'alert alert-danger');
            redirect(url('roles/index', ['tab' => 'users', 'user_id' => $targetUserId]));
            return;
        }

        $deleted = $this->rpModel->revokeUserOverride($overrideId);
        if ($deleted) {
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'roles',
                    'action_type' => 'delete',
                    'item_id'     => (int)$deleted->user_id,
                    'item_name'   => 'إلغاء صلاحية خاصة للموظف: ' . ($deleted->user_name ?? "#{$deleted->user_id}"),
                    'note'        => "تم إلغاء الصلاحية الخاصة ({$deleted->perm_key})",
                ]);
            }
            flash('roles_msg', t('msg_role_override_revoked'));
        } else {
            flash('roles_msg', t('msg_role_override_not_found'), 'alert alert-danger');
        }

        redirect(url('roles/index', ['tab' => 'users', 'user_id' => ($deleted ? (int)$deleted->user_id : $targetUserId)]));
    }

    /**
     * ==================== المرحلة الثانية: المعاينة الحية «كأنك هذا المستخدم» ====================
     */
    public function startPreview()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('roles/index', ['tab' => 'users']));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('roles/index', ['tab' => 'users']));
        }

        if (!empty($_SESSION['impersonator'])) {
            flash('roles_msg', t('msg_role_preview_already'), 'alert alert-warning');
            redirect(url('dashboard/index'));
            return;
        }

        $targetUserId = (int)($_POST['user_id'] ?? 0);
        $realUserId   = (int)($_SESSION['user_id'] ?? 0);

        if ($targetUserId <= 0 || $targetUserId === $realUserId) {
            flash('roles_msg', t('msg_role_preview_self'), 'alert alert-warning');
            redirect(url('roles/index', ['tab' => 'users']));
            return;
        }

        $this->db->query("SELECT id, name, email, role, COALESCE(is_active,1) AS is_active FROM users WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $targetUserId);
        $target = $this->db->single();

        if (!$target) {
            flash('roles_msg', t('msg_role_preview_employee_not_found'), 'alert alert-danger');
            redirect(url('roles/index', ['tab' => 'users']));
            return;
        }

        if ((int)($target->is_active ?? 1) !== 1) {
            flash('roles_msg', t('msg_role_preview_inactive'), 'alert alert-warning');
            redirect(url('roles/index', ['tab' => 'users', 'user_id' => $targetUserId]));
            return;
        }

        $targetNorm = RolePermission::normalizeRoleSlug((string)($target->role ?? 'user'));
        if ($targetNorm === 'superadmin' && !isSuperAdmin()) {
            flash('roles_msg', t('msg_role_preview_superadmin'), 'alert alert-danger');
            redirect(url('roles/index', ['tab' => 'users', 'user_id' => $targetUserId]));
            return;
        }

        // المعاينة تنقل حساب الهدف كله ولو قراءة بس: تصدير Excel
        // وتنزيل النسخة الاحتياطية GET ما يوقفها حارس القراءة.
        // فما يعاين إلا من صلاحياته الفعلية (بالاستثناءات) ونطاق
        // مواقعه وقسمه تغطي الهدف؛ مفوَّض settings.roles ما يعاين
        // مديراً عنده backup/export ما عنده إياها.
        if (!$this->rpModel->actorCoversUser(
                $realUserId, normalizedUserRole(), $targetUserId, $targetNorm)) {
            flash('roles_msg', t('msg_role_preview_stronger'), 'alert alert-danger');
            redirect(url('roles/index', ['tab' => 'users', 'user_id' => $targetUserId]));
            return;
        }

        $realName = (string)($_SESSION['user_name'] ?? $_SESSION['name'] ?? 'المشرف');
        $realRole = (string)($_SESSION['user_role'] ?? 'superadmin');

        // حفظ هوية المشرف الحقيقية في الجلسة
        $_SESSION['impersonator'] = [
            'user_id'    => $realUserId,
            'user_name'  => $realName,
            'user_role'  => $realRole,
            'user_email' => (string)($_SESSION['user_email'] ?? ''),
            'started_at' => date('Y-m-d H:i:s'),
        ];

        // تسجيل بدء المعاينة باسم المشرف الحقيقي
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => (int)$target->id,
                'item_name'   => 'معاينة بصلاحيات الموظف: ' . $target->name,
                'user_id'     => $realUserId,
                'user_name'   => $realName,
                'note'        => "بدأت معاينة النظام بصلاحيات الموظف ({$target->name}) بدور ({$targetNorm})",
            ]);
        }

        // تبديل الجلسة المؤقتة إلى الموظف المستهدف
        $_SESSION['user_id']    = (int)$target->id;
        $_SESSION['user_name']  = (string)$target->name;
        $_SESSION['name']       = (string)$target->name;
        $_SESSION['user_email'] = (string)$target->email;
        $_SESSION['user_role']  = (string)$target->role;

        // تغيّرت هوية الجلسة وصلاحياتها: معرّف جديد + CSRF جديد
        if (function_exists('regenerateSessionId')) {
            regenerateSessionId(true);
        }

        flash('app_msg', t('msg_role_preview_started', ['name' => $target->name]), 'alert alert-info');
        redirect(url('dashboard/index'));
    }

    public function stopPreview()
    {
        if (empty($_SESSION['impersonator']) || !is_array($_SESSION['impersonator'])) {
            redirect(url('dashboard/index'));
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('dashboard/index'));
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('dashboard/index'));
        }

        $orig        = $_SESSION['impersonator'];
        $previewedAs = (string)($_SESSION['user_name'] ?? '');
        $previewedId = (int)($_SESSION['user_id'] ?? 0);

        // استعادة الجلسة الأصلية للمشرف
        $_SESSION['user_id']    = (int)$orig['user_id'];
        $_SESSION['user_name']  = (string)$orig['user_name'];
        $_SESSION['name']       = (string)$orig['user_name'];
        $_SESSION['user_email'] = (string)($orig['user_email'] ?? '');
        $_SESSION['user_role']  = (string)$orig['user_role'];
        unset($_SESSION['impersonator']);

        // رجعت هوية المشرف وصلاحياته: معرّف جديد + CSRF جديد
        if (function_exists('regenerateSessionId')) {
            regenerateSessionId(true);
        }

        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => $previewedId,
                'item_name'   => 'إنهاء معاينة: ' . $previewedAs,
                'note'        => "انتهت المعاينة وتمت العودة إلى حساب ({$orig['user_name']})",
            ]);
        }

        flash('roles_msg', t('msg_role_preview_ended'));
        redirect(url('roles/index', ['tab' => 'users', 'user_id' => $previewedId]));
    }
}