<?php

class TicketsController extends Controller
{
    private $ticketModel;
    private $assetModel;
    private $userModel;

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('tickets.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('tickets.view', 'dashboard/index');
        } elseif (!function_exists('isLoggedIn') || !isLoggedIn()) {
            redirect('index.php?page=login');
            exit;
        }

        $this->ticketModel = $this->model('Ticket');
        $this->assetModel  = $this->model('Asset');
        $this->userModel   = $this->model('User');
    }

    // ---------------- Helpers ----------------

    private function getAssetsForCurrentUser(): array
    {
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

        // إذا كان النطاق كل المواقع (null) أو مواقع محددة (مصفوفة غير فارغة)، getAllAssets يطبّق النطاق تلقائياً
        if ($allowedLocs === null || (is_array($allowedLocs) && !empty($allowedLocs))) {
            if (method_exists($this->assetModel, 'getAllAssets')) {
                return $this->assetModel->getAllAssets();
            }
        }

        // نطاق own: أصول الموظف الشخصية فقط
        if (method_exists($this->assetModel, 'getAssetsByUserId')) {
            return $this->assetModel->getAssetsByUserId((int)($_SESSION['user_id'] ?? 0));
        }

        return [];
    }

    private function getUsersForForm(): array
    {
        $canManageTickets = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && can('tickets.assign'))
            || (function_exists('isManager') && isManager());

        if (!$canManageTickets) {
            return [];
        }

        if (method_exists($this->userModel, 'getUsers')) {
            return $this->userModel->getUsers();
        }

        return [];
    }

    private function canAccessTicket($ticket): bool
    {
        if (!$ticket) {
            return false;
        }

        if (function_exists('isSuperAdmin') && isSuperAdmin()) {
            return true;
        }

        // 1) التحقق عبر نطاق المواقع والصلاحيات الجديد (RBAC: all / locations / own)
        if (function_exists('canAccessTicketRow') && canAccessTicketRow($ticket)) {
            return true;
        }

        $me         = (int)($_SESSION['user_id'] ?? 0);
        $createdBy  = isset($ticket->created_by) ? (int)$ticket->created_by : 0;
        $requested  = isset($ticket->requested_for_user_id) ? (int)$ticket->requested_for_user_id : 0;
        $assignedTo = isset($ticket->assigned_to) ? (int)$ticket->assigned_to : 0;

        if ($me > 0 && ($createdBy === $me || $requested === $me || $assignedTo === $me)) {
            return true;
        }

        // 2) توافق عكسي: المدير يرى تذاكر فريقه المباشر
        if (function_exists('isManager') && isManager() && method_exists($this->userModel, 'getUsersByManager')) {
            $team    = $this->userModel->getUsersByManager($me);
            $teamIds = array_map(fn($u) => (int)$u->id, $team);
            return in_array($createdBy, $teamIds, true)
                || in_array($requested, $teamIds, true)
                || in_array($assignedTo, $teamIds, true);
        }

        return false;
    }

    /** تطبيع كود القسم مقابل القائمة المهيأة (حفظ صيغة الكود المهيأة) */
    private function normalizeDepartment(string $code): ?string
    {
        $departments = function_exists('ticketDepartments') ? ticketDepartments() : [];
        foreach ($departments as $dept) {
            if (mb_strtolower((string)$dept['code']) === mb_strtolower(trim($code))) {
                return (string)$dept['code'];
            }
        }
        return null;
    }

    private function firstDepartmentCode(): string
    {
        $departments = function_exists('ticketDepartments') ? ticketDepartments() : [];
        return (string)($departments[0]['code'] ?? 'IT');
    }

    // ---------------- Actions ----------------

    public function index()
    {
        $filters = [
            'q'           => trim((string)($_GET['q'] ?? '')),
            'status'      => trim((string)($_GET['status'] ?? '')),
            'priority'    => trim((string)($_GET['priority'] ?? '')),
            'team'        => trim((string)($_GET['team'] ?? '')),
            'assigned_to' => (int)($_GET['assigned_to'] ?? 0),
        ];

        $teams = method_exists($this->ticketModel, 'getDistinctTeams')
            ? $this->ticketModel->getDistinctTeams()
            : [];
        // اتحاد الأقسام المهيأة مع القيم الموجودة فعلياً (أقسام محذوفة تبقى قابلة للفلترة)
        $configuredCodes = function_exists('ticketDepartments')
            ? array_map(fn($d) => (string)$d['code'], ticketDepartments())
            : [];
        $seenTeams = array_map(fn($c) => mb_strtolower((string)$c), $configuredCodes);
        foreach ((array)$teams as $existingTeam) {
            $existingCode = is_object($existingTeam) ? (string)($existingTeam->team ?? '') : (string)$existingTeam;
            if ($existingCode !== '' && !in_array(mb_strtolower($existingCode), $seenTeams, true)) {
                $configuredCodes[] = $existingCode;
                $seenTeams[] = mb_strtolower($existingCode);
            }
        }
        $teams = $configuredCodes;

        $usersForFilter = $this->getUsersForForm();

        $page    = max(1, (int)($_GET['p'] ?? 1));
        $perPage = 15;
        $offset  = ($page - 1) * $perPage;

        // موديل Ticket يطبّق نطاق المواقع والصلاحيات تلقائياً (all / locations / own)
        $total = method_exists($this->ticketModel, 'countSearchAll')
            ? $this->ticketModel->countSearchAll($filters)
            : 0;

        $tickets = method_exists($this->ticketModel, 'searchAllPaged')
            ? $this->ticketModel->searchAllPaged($filters, $perPage, $offset)
            : $this->ticketModel->getAll();

        if ($total <= 0 && is_array($tickets)) {
            $total = count($tickets);
        }

        // تعبئة القيم الافتراضية لرقم التذكرة وتاريخ التحديث إن نقصت
        if (is_array($tickets)) {
            foreach ($tickets as $t) {
                if (!isset($t->ticket_no) || $t->ticket_no === null || $t->ticket_no === '') {
                    $id = isset($t->id) ? (int)$t->id : 0;
                    $t->ticket_no = $id > 0 ? ('TCK-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT)) : '-';
                }
                if (!isset($t->updated_at) || $t->updated_at === null || $t->updated_at === '') {
                    $t->updated_at = $t->created_at ?? '';
                }
            }
        }

        $pages = max(1, (int)ceil($total / $perPage));
        if ($page > $pages) {
            $page = $pages;
        }

        $this->view('tickets/index', [
            'tickets'    => $tickets,
            'filters'    => $filters,
            'teams'      => $teams,
            'users'      => $usersForFilter,
            'pagination' => [
                'page'    => $page,
                'perPage' => $perPage,
                'total'   => $total,
                'pages'   => $pages,
            ],
        ]);
    }

    public function add()
    {
        if (function_exists('requireCan')) {
            requireCan('tickets.create', 'tickets/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('tickets.add', 'tickets/index');
        }

        $canAssignOrOnBehalf = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && can('tickets.assign'))
            || (function_exists('isManager') && isManager());

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (function_exists('verify_csrf')) {
                verify_csrf('index.php?page=tickets/index');
            }

            $createdBy    = (int)($_SESSION['user_id'] ?? 0);
            $requestedFor = $createdBy;

            if ($canAssignOrOnBehalf && !empty($_POST['requested_for_user_id'])) {
                $requestedFor = (int)$_POST['requested_for_user_id'];
            }

            $assignedTo = ($canAssignOrOnBehalf && !empty($_POST['assigned_to']))
                ? (int)$_POST['assigned_to']
                : null;

            $data = [
                'created_by'            => $createdBy,
                'user_id'               => $createdBy,
                'requested_for_user_id' => $requestedFor,
                'assigned_to'           => $assignedTo,
                'asset_id'              => !empty($_POST['asset_id']) ? (int)$_POST['asset_id'] : null,
                'team'                  => $this->normalizeDepartment((string)($_POST['team'] ?? '')) ?? $this->firstDepartmentCode(),
                'priority'              => trim((string)($_POST['priority'] ?? 'Medium')),
                'subject'               => trim((string)($_POST['subject'] ?? '')),
                'description'           => trim((string)($_POST['description'] ?? '')),
                'contact_info'          => trim((string)($_POST['contact_info'] ?? '')),
                'assets'                => [],
                'users'                 => [],
                'subject_err'           => '',
                'description_err'       => '',
                'contact_err'           => '',
            ];

            if ($data['subject'] === '') {
                $data['subject_err'] = t('msg_ticket_subject_required');
            }
            if ($data['description'] === '') {
                $data['description_err'] = t('msg_ticket_description_required');
            }
            if ($data['contact_info'] === '') {
                $data['contact_err'] = t('msg_ticket_contact_required');
            }

            if ($data['subject_err'] === '' && $data['description_err'] === '' && $data['contact_err'] === '') {
                if ($this->ticketModel->add($data)) {
                    if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                        require_once APPROOT . '/models/ActionLog.php';
                    }
                    if (class_exists('ActionLog')) {
                        ActionLog::record([
                            'module'      => 'tickets',
                            'action_type' => 'create',
                            'item_id'     => 0,
                            'item_name'   => 'تذكرة جديدة: ' . $data['subject'],
                            'note'        => 'الأولوية: ' . $data['priority'] . ' | الفريق: ' . $data['team'],
                        ]);
                    }

                    flash('ticket_msg', t('msg_ticket_created'));
                    redirect('index.php?page=tickets/index');
                    exit;
                }
                die('حدث خطأ في قاعدة البيانات أثناء إضافة التذكرة');
            }

            $data['assets'] = $this->getAssetsForCurrentUser();
            $data['users']  = $this->getUsersForForm();

            $this->view('tickets/add', $data);
            return;
        }

        // GET
        $this->view('tickets/add', [
            'assets'                => $this->getAssetsForCurrentUser(),
            'users'                 => $this->getUsersForForm(),
            'team'                  => $this->firstDepartmentCode(),
            'priority'              => 'Medium',
            'asset_id'              => '',
            'subject'               => mb_substr(trim((string)($_GET['subject'] ?? '')), 0, 190),
            'description'           => mb_substr(trim((string)($_GET['description'] ?? '')), 0, 2000),
            'contact_info'          => '',
            'requested_for_user_id' => '',
            'assigned_to'           => '',
            'subject_err'           => '',
            'description_err'       => '',
            'contact_err'           => '',
        ]);
    }

    public function show($id = null)
    {
        $ticketId = !empty($id) ? (int)$id : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
        if ($ticketId <= 0) {
            redirect('index.php?page=tickets/index');
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_not_found_scope'), 'alert alert-danger');
            redirect('index.php?page=tickets/index');
            exit;
        }

        $updates = method_exists($this->ticketModel, 'getUpdatesByTicketId')
            ? $this->ticketModel->getUpdatesByTicketId($ticketId)
            : [];

        $attachments = method_exists($this->ticketModel, 'getAttachmentsByTicketId')
            ? $this->ticketModel->getAttachmentsByTicketId($ticketId)
            : [];

        $users = $this->getUsersForForm();

        $this->view('tickets/show', [
            'ticket'      => $ticket,
            'updates'     => $updates,
            'attachments' => $attachments,
            'users'       => $users,
        ]);
    }

    public function update_status()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=tickets/index');
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=tickets/index');
        }

        $ticketId = isset($_POST['ticket_id']) ? (int)$_POST['ticket_id'] : 0;
        $status   = trim((string)($_POST['status'] ?? ''));
        $comment  = trim((string)($_POST['comment'] ?? ''));

        if ($ticketId <= 0 || $status === '') {
            flash('ticket_msg', t('msg_ticket_incomplete'), 'alert alert-danger');
            redirect('index.php?page=tickets/index');
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_edit'), 'alert alert-danger');
            redirect('index.php?page=tickets/index');
            exit;
        }

        $canEditOrAssign = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && (can('tickets.edit') || can('tickets.assign')));

        // إذا لم يملك المستخدم صلاحية تعديل التذاكر، نسمح له بإضافة تعليق فقط إذا كان طرفاً في التذكرة دون تغيير الحالة
        if (!$canEditOrAssign && $status !== (string)($ticket->status ?? '')) {
            flash('access_denied', t('msg_ticket_no_perm_status_assign'), 'alert alert-danger');
            redirect('index.php?page=tickets/show&id=' . $ticketId);
            exit;
        }

        $oldStatus   = (string)($ticket->status ?? '');
        $oldAssignee = !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null;
        $newAssignee = $oldAssignee;

        $canAssign = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && can('tickets.assign'));

        if ($canAssign && !empty($_POST['assigned_to']) && method_exists($this->ticketModel, 'updateAssignedTo')) {
            $postedAssignee = (int)$_POST['assigned_to'];
            if ($postedAssignee > 0) {
                $this->ticketModel->updateAssignedTo($ticketId, $postedAssignee);
                $newAssignee = $postedAssignee;
            }
        }

        $updated = $this->ticketModel->updateStatus($ticketId, $status);

        if ($updated) {
            // 1) تسجيل التحديث في الخط الزمني للتذكرة
            if (method_exists($this->ticketModel, 'addUpdate')) {
                $this->ticketModel->addUpdate([
                    'ticket_id'       => $ticketId,
                    'user_id'         => (int)($_SESSION['user_id'] ?? 0),
                    'old_status'      => $oldStatus,
                    'new_status'      => $status,
                    'comment'         => $comment,
                    'old_assignee_id' => $oldAssignee,
                    'new_assignee_id' => $newAssignee,
                ]);
            }

            // 2) إرسال استبيان الرضا تلقائياً عند إغلاق التذكرة أو حلها
            if ($oldStatus !== $status && in_array(mb_strtolower($status), ['closed', 'resolved', 'مغلقة', 'مغلق', 'تم الحل'], true)) {
                if (defined('APPROOT') && is_file(APPROOT . '/models/TicketSurvey.php')) {
                    require_once APPROOT . '/models/TicketSurvey.php';
                    (new TicketSurvey())->triggerForClosedTicket($ticketId);
                }
            }

            // 3) تسجيل التغيير في سجل التدقيق العام (قبل / بعد)
            if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                $subj = $ticket->subject ?? ($ticket->title ?? "تذكرة #{$ticketId}");
                ActionLog::recordDiff(
                    [
                        'module'      => 'tickets',
                        'action_type' => 'update',
                        'item_id'     => $ticketId,
                        'item_name'   => "تذكرة #{$ticketId}: {$subj}",
                        'location_id' => !empty($ticket->asset_location_id) ? (int)$ticket->asset_location_id : null,
                        'note'        => $comment !== '' ? "تحديث التذكرة — ملاحظة: {$comment}" : null,
                    ],
                    [
                        'status'      => $oldStatus,
                        'assigned_to' => (string)($oldAssignee ?? ''),
                    ],
                    [
                        'status'      => $status,
                        'assigned_to' => (string)($newAssignee ?? ''),
                    ],
                    [
                        'status'      => 'حالة التذكرة',
                        'assigned_to' => 'رقم المسؤول',
                    ]
                );
            }

            flash('ticket_msg', t('msg_ticket_updated'));
        } else {
            flash('ticket_msg', t('msg_ticket_update_error'), 'alert alert-danger');
        }

        redirect('index.php?page=tickets/show&id=' . $ticketId);
        exit;
    }

    public function escalate()
    {
        if (function_exists('requireCan')) {
            requireCan('tickets.assign', 'tickets/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('tickets.escalate', 'tickets/index');
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=tickets/index');
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=tickets/index');
        }

        $ticketId = isset($_POST['ticket_id']) ? (int)$_POST['ticket_id'] : 0;
        $team     = $this->normalizeDepartment((string)($_POST['team'] ?? '')) ?? '';
        $comment  = trim((string)($_POST['comment'] ?? ''));

        if ($ticketId <= 0 || $team === '') {
            flash('ticket_msg', t('msg_ticket_escalation_incomplete'), 'alert alert-danger');
            redirect('index.php?page=tickets/index');
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_escalate'), 'alert alert-danger');
            redirect('index.php?page=tickets/index');
            exit;
        }

        if (method_exists($this->ticketModel, 'updateTeam')) {
            $this->ticketModel->updateTeam($ticketId, $team);
        } else {
            flash('ticket_msg', t('msg_ticket_escalation_disabled'), 'alert alert-warning');
            redirect('index.php?page=tickets/show&id=' . $ticketId);
            exit;
        }

        if (method_exists($this->ticketModel, 'addUpdate')) {
            $this->ticketModel->addUpdate([
                'ticket_id' => $ticketId,
                'user_id'   => (int)($_SESSION['user_id'] ?? 0),
                'status'    => 'Escalated',
                'comment'   => ($comment !== '') ? $comment : ('تم تصعيد التذكرة إلى: ' . $team),
            ]);
        }

        if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }
        if (class_exists('ActionLog')) {
            $subj = $ticket->subject ?? "تذكرة #{$ticketId}";
            ActionLog::record([
                'module'      => 'tickets',
                'action_type' => 'update',
                'item_id'     => $ticketId,
                'item_name'   => "تصعيد تذكرة #{$ticketId}: {$subj}",
                'location_id' => !empty($ticket->asset_location_id) ? (int)$ticket->asset_location_id : null,
                'note'        => "تصعيد التذكرة إلى فريق ({$team})" . ($comment !== '' ? " — {$comment}" : ''),
            ]);
        }

        flash('ticket_msg', t('msg_ticket_escalated'));
        redirect('index.php?page=tickets/show&id=' . $ticketId);
        exit;
    }

    public function upload()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=tickets/index');
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=tickets/index');
        }

        $ticketId = isset($_POST['ticket_id']) ? (int)$_POST['ticket_id'] : 0;
        if ($ticketId <= 0) {
            redirect('index.php?page=tickets/index');
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_upload'), 'alert alert-danger');
            redirect('index.php?page=tickets/index');
            exit;
        }

        if (!isset($_FILES['files'])) {
            flash('ticket_msg', t('msg_ticket_no_files'), 'alert alert-warning');
            redirect('index.php?page=tickets/show&id=' . $ticketId);
            exit;
        }

        $allowed   = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'zip'];
        $uploadDir = dirname(__DIR__, 2) . '/public/uploads/tickets/ticket_' . $ticketId . '/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        $files    = $_FILES['files'];
        $count    = is_array($files['name']) ? count($files['name']) : 0;
        $savedAny = false;

        for ($i = 0; $i < $count; $i++) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                continue;
            }

            $originalName = (string)$files['name'][$i];
            $ext          = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                continue;
            }

            $newName = 'file_' . time() . '_' . $i . '.' . $ext;
            $dest    = $uploadDir . $newName;

            if (move_uploaded_file($files['tmp_name'][$i], $dest)) {
                $savedAny = true;

                if (method_exists($this->ticketModel, 'addAttachment')) {
                    $this->ticketModel->addAttachment([
                        'ticket_id'     => $ticketId,
                        'file_path'     => 'uploads/tickets/ticket_' . $ticketId . '/' . $newName,
                        'original_name' => $originalName,
                        'uploaded_by'   => (int)($_SESSION['user_id'] ?? 0),
                    ]);
                }
            }
        }

        if ($savedAny) {
            flash('ticket_msg', t('msg_ticket_attachments_uploaded'));
        } else {
            flash('ticket_msg', t('msg_ticket_no_file_uploaded'), 'alert alert-warning');
        }

        redirect('index.php?page=tickets/show&id=' . $ticketId);
        exit;
    }
}