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
        requireCan('settings.roles', 'dashboard/index');
        $this->rpModel       = new RolePermission();
        $this->locationModel = $this->model('Location');
        $this->db            = new Database();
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

        // سجل تغييرات الصلاحيات (التبويب 4)
        $auditLogs = [];
        try {
            $this->db->query("SELECT * FROM system_actions WHERE module = 'roles' ORDER BY id DESC LIMIT 50");
            $auditLogs = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {}

        // المستخدمون وصلاحياتهم الفعلية (التبويب 2)
        $users = [];
        try {
            $this->db->query("SELECT id, name, email, role FROM users ORDER BY name ASC");
            $users = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {}

        $this->view('roles/index', [
            'roles'         => $roles,
            'selected_role' => $selectedRole,
            'selected_slug' => $selectedSlug,
            'active_tab'    => $activeTab,
            'catalog'       => RolePermission::modulesCatalog(),
            'role_perms'    => $rolePerms,
            'role_scope'    => $roleScope,
            'locations'     => $locations,
            'audit_logs'    => $auditLogs,
            'users'         => $users,
        ]);
    }

    public function saveMatrix()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=roles/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=roles/index');
        }

        $slug = RolePermission::normalizeRoleSlug((string)($_POST['role_slug'] ?? ''));
        $role = $this->rpModel->getRoleBySlug($slug);
        if (!$role) {
            flash('roles_msg', 'الدور المطلوب غير موجود', 'alert alert-danger');
            redirect('index.php?page=roles/index');
            return;
        }

        // حماية 1: المشرف العام ثابت لا يُعدّل
        if ($slug === 'superadmin') {
            flash('roles_msg', 'صلاحيات المشرف العام محمية وثابتة ولا يمكن تقليصها', 'alert alert-warning');
            redirect('index.php?page=roles/index&role=' . urlencode($slug));
            return;
        }

        // حماية 2: منع المدير من تعديل صلاحيات دوره الشخصي (منع تصعيد الصلاحيات)
        if (!isSuperAdmin() && $slug === normalizedUserRole()) {
            flash('roles_msg', 'حماية أمنية: لا يمكنك تعديل صلاحيات دورك الشخصي', 'alert alert-danger');
            redirect('index.php?page=roles/index&role=' . urlencode($slug));
            return;
        }

        $oldPerms = $this->rpModel->getRolePermissionKeys($slug);
        $newPerms = array_values(array_unique(array_map('strval', $_POST['perms'] ?? [])));

        // حماية 3: غير المشرف العام لا يمكنه منح صلاحية لا يملكها هو أصلاً
        if (!isSuperAdmin()) {
            $newPerms = array_values(array_filter($newPerms, fn($pk) => can($pk)));
        }

        $this->rpModel->replaceRolePermissions($slug, $newPerms);

        // تسجيل قبل / بعد مع بيانات التراجع
        if (class_exists('ActionLog')) {
            $added   = array_values(array_diff($newPerms, $oldPerms));
            $removed = array_values(array_diff($oldPerms, $newPerms));

            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => (int)$role->id,
                'item_name'   => 'صلاحيات دور: ' . $role->name_ar,
                'note'        => 'تحديث مصفوفة الصلاحيات (+' . count($added) . ' مضافة / -' . count($removed) . ' مسحوبة)',
                'before_data' => [
                    '_rollback_type' => 'matrix',
                    '_role_slug'     => $slug,
                    '_perms'         => $oldPerms,
                    'عدد الصلاحيات'  => count($oldPerms) . ' صلاحية',
                    'المسحوبة'       => !empty($removed) ? implode(', ', $removed) : 'لا يوجد',
                ],
                'after_data' => [
                    'عدد الصلاحيات'  => count($newPerms) . ' صلاحية',
                    'المضافة'        => !empty($added) ? implode(', ', $added) : 'لا يوجد',
                ],
            ]);
        }

        flash('roles_msg', 'تم حفظ مصفوفة الصلاحيات لدور (' . $role->name_ar . ') بنجاح');
        redirect('index.php?page=roles/index&role=' . urlencode($slug) . '&tab=matrix');
    }

    public function saveScope()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=roles/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=roles/index');
        }

        $slug = RolePermission::normalizeRoleSlug((string)($_POST['role_slug'] ?? ''));
        $role = $this->rpModel->getRoleBySlug($slug);
        if (!$role || $slug === 'superadmin') {
            redirect('index.php?page=roles/index&role=' . urlencode($slug) . '&tab=scope');
            return;
        }

        if (!isSuperAdmin() && $slug === normalizedUserRole()) {
            flash('roles_msg', 'حماية أمنية: لا يمكنك تعديل نطاق مواقع دورك الشخصي', 'alert alert-danger');
            redirect('index.php?page=roles/index&role=' . urlencode($slug) . '&tab=scope');
            return;
        }

        $oldScope = $this->rpModel->getRoleScope($slug);
        $newMode  = (string)($_POST['scope_mode'] ?? 'all');
        $newLocs  = array_values(array_unique(array_map('intval', $_POST['location_ids'] ?? [])));

        $this->rpModel->saveRoleScope($slug, $newMode, $newLocs);

        $modeNames = ['all' => 'كل المواقع', 'locations' => 'مواقع محددة وفروعها', 'own' => 'أصوله وتذاكره فقط'];
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'update',
                'item_id'     => (int)$role->id,
                'item_name'   => 'نطاق مواقع دور: ' . $role->name_ar,
                'note'        => 'تغيير نطاق المواقع إلى: ' . ($modeNames[$newMode] ?? $newMode),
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

        flash('roles_msg', 'تم تحديث نطاق المواقع بنجاح');
        redirect('index.php?page=roles/index&role=' . urlencode($slug) . '&tab=scope');
    }

    public function createRole()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=roles/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=roles/index');
        }

        $name  = trim((string)($_POST['name_ar'] ?? ''));
        $desc  = trim((string)($_POST['description'] ?? ''));
        $clone = trim((string)($_POST['clone_from'] ?? ''));

        $res = $this->rpModel->createRole($name, $desc, $clone);
        if ($res['ok']) {
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'roles',
                    'action_type' => 'create',
                    'item_id'     => 0,
                    'item_name'   => 'دور جديد: ' . $name,
                    'note'        => $clone !== '' ? "إنشاء دور جديد منسوخ من ({$clone})" : 'إنشاء دور جديد',
                ]);
            }
            flash('roles_msg', $res['message']);
            redirect('index.php?page=roles/index&role=' . urlencode($res['slug']));
            return;
        }

        flash('roles_msg', $res['message'], 'alert alert-danger');
        redirect('index.php?page=roles/index');
    }

    public function deleteRole()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=roles/index');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=roles/index');
        }

        $slug = RolePermission::normalizeRoleSlug((string)($_POST['role_slug'] ?? ''));
        $res  = $this->rpModel->deleteRole($slug);

        if ($res['ok'] && class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'roles',
                'action_type' => 'delete',
                'item_id'     => 0,
                'item_name'   => 'حذف دور: ' . $slug,
                'note'        => 'حذف دور مخصص من النظام',
            ]);
        }

        flash('roles_msg', $res['message'], $res['ok'] ? 'alert alert-success' : 'alert alert-danger');
        redirect('index.php?page=roles/index');
    }

    /**
     * التراجع الفوري (Rollback) عن تغيير صلاحيات من سجل التغييرات
     */
    public function rollback()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=roles/index&tab=audit');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=roles/index&tab=audit');
        }

        $logId = (int)($_POST['log_id'] ?? 0);
        $this->db->query("SELECT * FROM system_actions WHERE id = :id AND module = 'roles' LIMIT 1");
        $this->db->bind(':id', $logId);
        $log = $this->db->single();

        if (!$log || empty($log->before_data)) {
            flash('roles_msg', 'لا تتوفر بيانات تراجع لهذا السجل', 'alert alert-danger');
            redirect('index.php?page=roles/index&tab=audit');
            return;
        }

        $before = json_decode((string)$log->before_data, true);
        $type   = $before['_rollback_type'] ?? '';
        $slug   = RolePermission::normalizeRoleSlug((string)($before['_role_slug'] ?? ''));

        if ($slug === '' || $slug === 'superadmin') {
            flash('roles_msg', 'لا يمكن التراجع عن هذا السجل', 'alert alert-warning');
            redirect('index.php?page=roles/index&tab=audit');
            return;
        }

        if ($type === 'matrix' && isset($before['_perms']) && is_array($before['_perms'])) {
            $this->rpModel->replaceRolePermissions($slug, $before['_perms']);
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'roles',
                    'action_type' => 'update',
                    'item_id'     => $logId,
                    'item_name'   => 'تراجع عن صلاحيات: ' . $slug,
                    'note'        => "استعادة مصفوفة الصلاحيات السابقة من السجل #{$logId}",
                ]);
            }
            flash('roles_msg', 'تم التراجع واستعادة الصلاحيات السابقة بنجاح');
        } elseif ($type === 'scope' && isset($before['_mode'])) {
            $this->rpModel->saveRoleScope($slug, (string)$before['_mode'], (array)($before['_location_ids'] ?? []));
            flash('roles_msg', 'تم التراجع واستعادة نطاق المواقع السابق بنجاح');
        }

        redirect('index.php?page=roles/index&role=' . urlencode($slug) . '&tab=audit');
    }
}