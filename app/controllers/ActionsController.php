<?php

class ActionsController extends Controller
{
    private $actionModel;

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.actions', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.actions', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        } elseif (function_exists('isLoggedIn') && !isLoggedIn()) {
            redirect('index.php?page=login');
            exit;
        }

        $this->actionModel = $this->model('ActionLog');
    }

    /**
     * استخراج قيمة حقل من صف سواء كان كائناً أو مصفوفة
     */
    private function extractField($row, string $key)
    {
        if (is_object($row)) {
            return $row->$key ?? null;
        }
        if (is_array($row)) {
            return $row[$key] ?? null;
        }
        return null;
    }

    public function index()
    {
        $role          = function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user');
        $currentUserId = (int)($_SESSION['user_id'] ?? 0);
        $allowedLocs   = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

        $cleanLocIds = is_array($allowedLocs)
            ? array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)))
            : null;

        $filters = [
            'module'      => trim((string)($_GET['module'] ?? '')),
            'action_type' => trim((string)($_GET['action_type'] ?? '')),
            'user_id'     => trim((string)($_GET['user_id'] ?? '')),
            'date_from'   => trim((string)($_GET['date_from'] ?? '')),
            'date_to'     => trim((string)($_GET['date_to'] ?? '')),
            'q'           => trim((string)($_GET['q'] ?? '')),
        ];

        // تحديد الدور الممرر للموديل حتى لا يحجب السجلات عن الأدوار المخصصة (مثل auditor)
        if (function_exists('isSuperAdmin') && isSuperAdmin()) {
            $modelRole = 'super_admin';
        } elseif ($cleanLocIds === null || !empty($cleanLocIds)) {
            $modelRole = 'manager';
        } else {
            $modelRole          = 'employee';
            $filters['user_id'] = (string)$currentUserId;
        }

        // نجلب لين 500 سجل (حد الموديل) عشان التصفية بالنطاق ثم التنقل بين الصفحات
        $fetchFilters = $filters + ['limit' => 500];
        $actions = $this->actionModel->getFilteredActions($fetchFilters, $modelRole, $currentUserId) ?: [];
        $users   = $this->actionModel->getUsersForFilter() ?: [];

        // تطبيق تصفية نطاق المواقع أو النطاق الشخصي على السجلات المسترجعة
        if (is_array($cleanLocIds)) {
            if (empty($cleanLocIds)) {
                // نطاق شخصي (own): حركات المستخدم الحالي فقط
                $actions = array_values(array_filter($actions, function ($act) use ($currentUserId) {
                    $uid = (int)($this->extractField($act, 'user_id') ?? 0);
                    return $currentUserId > 0 && $uid === $currentUserId;
                }));

                $users = array_values(array_filter($users, function ($u) use ($currentUserId) {
                    $id = (int)($this->extractField($u, 'id') ?? 0);
                    return $currentUserId > 0 && $id === $currentUserId;
                }));
            } else {
                // نطاق مواقع محددة (locations): حركات المواقع المصرح بها + حركات المستخدم نفسه
                $actions = array_values(array_filter($actions, function ($act) use ($cleanLocIds, $currentUserId) {
                    $locId = (int)($this->extractField($act, 'location_id') ?? 0);
                    $uid   = (int)($this->extractField($act, 'user_id') ?? 0);

                    if ($locId > 0 && in_array($locId, $cleanLocIds, true)) {
                        return true;
                    }
                    // سجلات بلا موقع (صلاحيات/إعدادات/موظفين) تظهر لمن له صلاحية التقارير
                    $mod = (string)($this->extractField($act, 'module') ?? '');
                    if ($locId === 0 && in_array($mod, ['roles', 'settings', 'users'], true)) {
                        return true;
                    }
                    return $currentUserId > 0 && $uid === $currentUserId;
                }));

                $visibleUserIds = [];
                if ($currentUserId > 0) {
                    $visibleUserIds[$currentUserId] = true;
                }
                foreach ($actions as $act) {
                    $uid = (int)($this->extractField($act, 'user_id') ?? 0);
                    if ($uid > 0) {
                        $visibleUserIds[$uid] = true;
                    }
                }

                $users = array_values(array_filter($users, function ($u) use ($visibleUserIds) {
                    $id = (int)($this->extractField($u, 'id') ?? 0);
                    return $id > 0 && isset($visibleUserIds[$id]);
                }));
            }
        }

        // تنقل بين الصفحات بعد تصفية النطاق، بنفس نمط التذاكر:
        // رقم الصفحة ببارامتر p (page اسم المسار بالروابط النظيفة)
        $perPage = 25;
        $total   = count($actions);
        $pages   = max(1, (int)ceil($total / $perPage));
        $pageNum = max(1, (int)($_GET['p'] ?? 1));
        if ($pageNum > $pages) {
            $pageNum = $pages;
        }
        $actionsPage = array_slice($actions, ($pageNum - 1) * $perPage, $perPage);

        $this->view('actions/index', [
            'actions'    => $actionsPage,
            'filters'    => $filters,
            'users'      => $users,
            'role'       => $role,
            'pagination' => [
                'page'    => $pageNum,
                'perPage' => $perPage,
                'total'   => $total,
                'pages'   => $pages,
            ],
        ]);
    }
}