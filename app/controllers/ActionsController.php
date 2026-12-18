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

        // العرض: خط زمني بصري افتراضياً، والجدول بنفس البيانات والفلاتر
        $viewMode = (($_GET['view'] ?? '') === 'table') ? 'table' : 'timeline';

        // الفترة السريعة تتحول لمدى تاريخ؛ التواريخ الصريحة تتقدم عليها
        $period = (string)($_GET['period'] ?? 'all');
        if (!in_array($period, ['all', 'today', 'week', 'month', 'custom'], true)) {
            $period = 'all';
        }
        $validDate = fn(string $d): string =>
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false ? $d : '';
        $dateFrom = $validDate(trim((string)($_GET['date_from'] ?? '')));
        $dateTo   = $validDate(trim((string)($_GET['date_to'] ?? '')));
        if ($dateFrom !== '' || $dateTo !== '') {
            $period = 'custom';
        } elseif ($period === 'today') {
            $dateFrom = $dateTo = date('Y-m-d');
        } elseif ($period === 'week') {
            $dateFrom = date('Y-m-d', strtotime('-6 days'));
            $dateTo   = date('Y-m-d');
        } elseif ($period === 'month') {
            $dateFrom = date('Y-m-d', strtotime('-29 days'));
            $dateTo   = date('Y-m-d');
        }

        $filters = [
            'module'      => trim((string)($_GET['module'] ?? '')),
            'action_type' => trim((string)($_GET['action_type'] ?? '')),
            'user_id'     => trim((string)($_GET['user_id'] ?? '')),
            'date_from'   => $dateFrom,
            'date_to'     => $dateTo,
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

        // نطاق الرؤية واحد للعرضين: مواقع + عزل قسم (activityScopeRows).
        // مسؤول قسم مُنح reports.actions ما يشوف إلا حركات قسمه وحركاته.
        if (function_exists('activityScopeRows')) {
            $actions = activityScopeRows($actions, $currentUserId, $cleanLocIds);
        }

        // قائمة فلتر الموظفين: بس من لهم حركات ظاهرة فعلاً لهذا المستخدم
        // (بدون نطاق/عزل تبقى القائمة الكاملة كما كانت)
        $section = function_exists('departmentScopeSection')
            ? departmentScopeSection() : null;
        if (is_array($cleanLocIds) || $section !== null) {
            // من حركات النطاق بدون فلاتر، عشان اختيار موظف ما يخفي الباقين
            $baseRows = $this->actionModel->getFilteredActions(
                ['limit' => 500], $modelRole, $currentUserId) ?: [];
            if (function_exists('activityScopeRows')) {
                $baseRows = activityScopeRows($baseRows, $currentUserId, $cleanLocIds);
            }
            $visibleUserIds = [];
            if ($currentUserId > 0) {
                $visibleUserIds[$currentUserId] = true;
            }
            foreach ($baseRows as $act) {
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
            'view_mode'  => $viewMode,
            'period'     => $period,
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