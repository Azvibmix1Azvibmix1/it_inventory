<?php

class TicketsController extends Controller
{
    private $ticketModel;
    private $assetModel;
    private $userModel;
    private $beneficiaryModelCache = null;
    private array $beneficiaryNameCache = [];

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('tickets.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('tickets.view', 'dashboard/index');
        } elseif (!function_exists('isLoggedIn') || !isLoggedIn()) {
            redirect(url('login'));
            exit;
        }

        $this->ticketModel = $this->model('Ticket');
        $this->assetModel  = $this->model('Asset');
        $this->userModel   = $this->model('User');
    }

    // ---------------- Helpers ----------------

    /** قوالب سريعة مفعّلة، دون قالب يوجه مسؤول قسم إلى قسم آخر. */
    private function ticketTemplates(): array
    {
        try {
            if (!class_exists('TicketTemplate') && defined('APPROOT')
                && is_file(APPROOT . '/models/TicketTemplate.php')) {
                require_once APPROOT . '/models/TicketTemplate.php';
            }
            if (!class_exists('TicketTemplate')) return [];
            $templates = (new TicketTemplate())->all(true);
        } catch (Throwable $e) {
            return [];
        }
        $section = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
        if ($section === null || !function_exists('departmentScopeDepartmentSection')) {
            return $templates;
        }
        return array_values(array_filter($templates, static function ($template) use ($section) {
            $templateSection = departmentScopeDepartmentSection((string)($template->department ?? ''));
            return $templateSection === null || $templateSection === $section;
        }));
    }


    /** قوالب وصف الحل المفعّلة لقسم البلاغ + العامة، لمنتقي صفحة البلاغ. */
    private function solutionTemplatesFor($ticket): array
    {
        try {
            if (!class_exists('SolutionTemplate') && defined('APPROOT')
                && is_file(APPROOT . '/models/SolutionTemplate.php')) {
                require_once APPROOT . '/models/SolutionTemplate.php';
            }
            if (!class_exists('SolutionTemplate')) return [];
            $team = (string)($ticket->team ?? '');
            $hint = (string)($ticket->subject ?? '');
            $dept = function_exists('mapTicketDepartmentCode')
                ? mapTicketDepartmentCode($team, null, $hint) : $team;
            return (new SolutionTemplate())->forDepartment($dept);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * هل يقدر المستخدم الحالي يربط هالأصل ببلاغ؟ لازم يوجد، وعنده
     * assets.view، وداخل نطاق مواقعه/عهدته (canAccessAssetRow — نفس
     * نطاق منتقي الأصول). غير الموجود وخارج النطاق وبدون صلاحية
     * كلها false بنفس الشكل، فما يتسرب وجود الأصل ولا بياناته.
     */
    private function assetLinkableByCurrentUser(int $assetId): bool
    {
        if ($assetId <= 0) {
            return false;
        }
        if (function_exists('can') && !can('assets.view')) {
            return false;
        }
        try {
            $asset = method_exists($this->assetModel, 'getAssetById')
                ? $this->assetModel->getAssetById($assetId) : null;
        } catch (Throwable $e) {
            return false;
        }
        if (!$asset) {
            return false;
        }
        return function_exists('canAccessAssetRow')
            ? (bool)canAccessAssetRow($asset)
            : false;
    }

    private function getAssetsForCurrentUser(): array
    {
        // بدون صلاحية عرض الأصول لا تظهر أصول بمنتقي التذكرة
        if (function_exists('can') && !can('assets.view')) {
            return [];
        }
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

    /** أنا المدير المباشر اللي تصعّد له هذا البلاغ؟ */
    private function isEscalatedManager($ticket): bool
    {
        $me = (int)($_SESSION['user_id'] ?? 0);
        return $me > 0 && $ticket
            && (int)($ticket->manager_escalated_to ?? 0) === $me
            && !(function_exists('isLecturer') && isLecturer());
    }

    /** أنا المدير المباشر المطلوب منه اعتماد إغلاق هذا البلاغ؟ */
    private function isClosureApprovalManager($ticket): bool
    {
        $me = (int)($_SESSION['user_id'] ?? 0);
        return $me > 0 && $ticket
            && (int)($ticket->closure_approval_manager_id ?? 0) === $me
            && !(function_exists('isLecturer') && isLecturer())
            && (function_exists('can') && can('tickets.close_approve'));
    }

    /** هل يملك هذا المدير صلاحية اعتماد الإغلاق الصريحة؟ */
    private function userHasClosureApprove($user): bool
    {
        $role = mb_strtolower(trim((string)($user->role ?? '')));
        if ($role === 'superadmin') {
            return true;
        }
        try {
            if (!class_exists('RolePermission')
                && defined('APPROOT')
                && is_file(APPROOT . '/models/RolePermission.php')) {
                require_once APPROOT . '/models/RolePermission.php';
            }
            return class_exists('RolePermission')
                && (new RolePermission())->userCan(
                    (int)($user->id ?? 0), $role, 'tickets.close_approve');
        } catch (Throwable $e) {
            return false;
        }
    }

    /** مدير يقدر يغلق/يحسم: مشرف عام أو مدير أو مسؤول قسم البلاغ. */
    private function isClosureManagerRole($ticket = null): bool
    {
        if (function_exists('isLecturer') && isLecturer()) return false;
        if (function_exists('isSuperAdmin') && isSuperAdmin()) return true;
        if (!(function_exists('can') && can('tickets.close_approve'))) return false;
        if (function_exists('isManager') && isManager()) return true;
        $section = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
        if ($section === null || !$ticket) return false;
        if (empty($ticket->places) && method_exists($this->ticketModel, 'getPlacesForTicket')) {
            try { $ticket->places = $this->ticketModel->getPlacesForTicket((int)($ticket->id ?? 0)); }
            catch (Throwable $e) { $ticket->places = []; }
        }
        $sections = function_exists('departmentTicketSections') ? departmentTicketSections($ticket) : [];
        return $sections === [$section];
    }

    /** يحسم طلب إغلاق قائم: المدير المطلوب منه أو مدير/مسؤول قسم، لا المسند له نفسه. */
    private function isClosureDecider($ticket): bool
    {
        if (!$ticket || (int)($ticket->closure_approval_manager_id ?? 0) <= 0) return false;
        if (function_exists('isSuperAdmin') && isSuperAdmin()) return true;
        $me = (int)($_SESSION['user_id'] ?? 0);
        if ($me <= 0 || $me === (int)($ticket->assigned_to ?? 0)
            || $me === (int)($ticket->closure_requested_by ?? 0)) return false;
        return $this->isClosureApprovalManager($ticket) || $this->isClosureManagerRole($ticket);
    }

    /** من يعتمد إغلاق هذا المسند له: مديره المباشر، وإلا مدير/مسؤول قسم البلاغ. */
    private function closureApproverFor(int $assigneeId, $ticket)
    {
        try {
            $assignee = $this->userModel->getUserById($assigneeId);
            $managerId = (int)($assignee->manager_id ?? 0);
            if ($managerId > 0 && $managerId !== $assigneeId) {
                $candidate = $this->userModel->getUserById($managerId);
                if ($candidate && (int)($candidate->is_active ?? 1) === 1
                    && mb_strtolower(trim((string)($candidate->role ?? ''))) !== 'lecturer'
                    && $this->userHasClosureApprove($candidate)) {
                    return $candidate;
                }
            }
            $sections = [];
            if ($ticket) {
                if (empty($ticket->places) && method_exists($this->ticketModel, 'getPlacesForTicket')) {
                    try { $ticket->places = $this->ticketModel->getPlacesForTicket((int)($ticket->id ?? 0)); }
                    catch (Throwable $e) { $ticket->places = []; }
                }
                $sections = function_exists('departmentTicketSections') ? departmentTicketSections($ticket) : [];
            }
            $sectionRoles = ['classrooms' => 'classrooms_manager', 'labs' => 'labs_manager',
                'warehouses_offices' => 'warehouses_offices_manager'];
            $fallback = null;
            foreach (($this->userModel->getUsers() ?: []) as $u) {
                $role = mb_strtolower(trim((string)($u->role ?? '')));
                if ((int)($u->id ?? 0) === $assigneeId || (int)($u->is_active ?? 1) !== 1
                    || $role === 'lecturer' || !$this->userHasClosureApprove($u)) continue;
                if (in_array($role, ['manager', 'superadmin', 'super_admin'], true)) return $u;
                foreach ($sections as $sec) {
                    if (($sectionRoles[$sec] ?? '') === $role) $fallback = $fallback ?: $u;
                }
            }
            return $fallback;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function getUsersForForm($ticket = null): array
    {
        $canManageTickets = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && can('tickets.assign'))
            || (function_exists('isManager') && isManager())
            || $this->isEscalatedManager($ticket)
            || $this->isClosureApprovalManager($ticket);

        if (!$canManageTickets) {
            return [];
        }

        if (method_exists($this->userModel, 'getUsers')) {
            $users = $this->userModel->getUsers() ?: [];
            $section = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
            if ($section !== null) {
                // مسؤول قسم لا يرى مسؤولي القسمين الآخرين بمنتقي الإسناد
                $otherRoles = [];
                foreach (['classrooms' => 'classrooms_manager', 'labs' => 'labs_manager',
                          'warehouses_offices' => 'warehouses_offices_manager'] as $sec => $role) {
                    if ($sec !== $section) $otherRoles[] = $role;
                }
                $users = array_values(array_filter($users, fn($u) =>
                    !in_array(mb_strtolower(trim((string)($u->role ?? ''))), $otherRoles, true)));
            }
            // اقتراح الإسناد من فريقي: تابعيّ المباشرون النشطون أولاً
            // مرتبين بالأقل حملاً (بلاغات مفتوحة مسندة)، وبقية
            // الموظفين بعدهم كما هم. عزل القسم أعلاه يبقى كما هو.
            $me = (int)($_SESSION['user_id'] ?? 0);
            $reportIds = [];
            foreach ($users as $u) {
                $u->is_direct_report = $me > 0
                    && (int)($u->manager_id ?? 0) === $me
                    && (int)($u->is_active ?? 0) === 1
                    && mb_strtolower(trim((string)($u->role ?? ''))) !== 'lecturer';
                $u->open_load = null;
                if ($u->is_direct_report) {
                    $reportIds[] = (int)$u->id;
                }
            }
            if ($reportIds !== [] && method_exists($this->ticketModel, 'openLoadForUsers')) {
                try {
                    $loads = $this->ticketModel->openLoadForUsers($reportIds);
                    foreach ($users as $u) {
                        if (!empty($u->is_direct_report)) {
                            $u->open_load = (int)($loads[(int)$u->id] ?? 0);
                        }
                    }
                } catch (Throwable $e) {
                }
                $reports = array_values(array_filter($users,
                    fn($u) => !empty($u->is_direct_report)));
                $others = array_values(array_filter($users,
                    fn($u) => empty($u->is_direct_report)));
                usort($reports, function ($a, $b) {
                    $byLoad = (int)($a->open_load ?? 0) <=> (int)($b->open_load ?? 0);
                    return $byLoad !== 0 ? $byLoad : strcmp(
                        (string)($a->name ?? $a->username ?? ''),
                        (string)($b->name ?? $b->username ?? ''));
                });
                $users = array_merge($reports, $others);
            }
            return $users;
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

        // بلاغ تصعّد لي كمدير مباشر: أفتحه ولو برا نطاقي/قسمي
        if ($this->isEscalatedManager($ticket)
            || $this->isClosureApprovalManager($ticket)) {
            return true;
        }

        // عزل القسم قبل أي سماح آخر: مسؤول القاعات لا يفتح تذكرة معامل
        // والعكس، حتى لو أُسندت إليه أو كانت ضمن نطاق مواقعه.
        if (function_exists('departmentScopeSection') && departmentScopeSection() !== null) {
            if (empty($ticket->places) && method_exists($this->ticketModel, 'getPlacesForTicket')) {
                try {
                    $ticket->places = $this->ticketModel->getPlacesForTicket((int)($ticket->id ?? 0));
                } catch (Throwable $e) {
                    $ticket->places = [];
                }
            }
            if (!canAccessDepartmentTicket($ticket)) {
                return false;
            }
        }

        // 1) التحقق عبر نطاق المواقع والصلاحيات الجديد (RBAC: all / locations / own)
        if (function_exists('canAccessTicketRow') && canAccessTicketRow($ticket)) {
            return true;
        }

        // 1ب) مكان التذكرة (معمل/قاعة) داخل نطاق مواقع المستخدم
        if (method_exists($this->ticketModel, 'ticketPlaceInScope')) {
            try {
                if ($this->ticketModel->ticketPlaceInScope((int)($ticket->id ?? 0))) {
                    return true;
                }
            } catch (Throwable $e) {
                error_log('[Tickets place scope] ' . $e->getMessage());
            }
        }

        // بلاغ باركود غير مسند: من يعالج التذاكر يقدر يفتحه ويلتقطه
        if (empty($ticket->assigned_to) && trim((string)($ticket->reporter_email ?? '')) !== ''
            && function_exists('can') && can('tickets.edit')) {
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
    /**
     * من يشوف/يكتب التعليقات الداخلية؟ الطاقم (تعديل/تعيين/مدير/مشرف)
     * أو المسؤول عن البلاغ نفسه. المحاضر ومنشئ البلاغ والمطلوب له من
     * غير الطاقم ما يشوفونها أبداً، ولو كتبوها بأنفسهم كمنشئين.
     */
    private function canSeeInternalComments($ticket): bool
    {
        if (!$ticket) return false;
        if (function_exists('isLecturer') && isLecturer()) return false;
        if ($this->isEscalatedManager($ticket) || $this->isClosureApprovalManager($ticket)) return true;
        if ((function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('isManager') && isManager())
            || (function_exists('can') && (can('tickets.edit') || can('tickets.assign')))) {
            return true;
        }
        $me = (int)($_SESSION['user_id'] ?? 0);
        return $me > 0
            && (int)($ticket->assigned_to ?? 0) === $me
            && (int)($ticket->created_by ?? 0) !== $me
            && (int)($ticket->requested_for_user_id ?? 0) !== $me;
    }

    /** حالة رسمية من أي صيغة قديمة، أو null إن ما هي حالة معروفة */
    private function normalizeTicketStatus($status): ?string
    {
        if (class_exists('Ticket') && method_exists('Ticket', 'normalizeStatus')) {
            return Ticket::normalizeStatus($status);
        }
        $map = [
            'open' => 'Open', 'in progress' => 'In Progress',
            'resolved' => 'Resolved', 'closed' => 'Closed',
            'escalated' => 'Escalated',
            'on hold' => 'On Hold', 'on_hold' => 'On Hold',
            'معلّق' => 'On Hold', 'معلق' => 'On Hold', 'معلقة' => 'On Hold',
            'مفتوح' => 'Open', 'مفتوحة' => 'Open',
            'قيد المعالجة' => 'In Progress', 'جاري الشغل عليه' => 'In Progress',
            'تم الحل' => 'Resolved', 'مغلق' => 'Closed', 'مغلقة' => 'Closed',
            'مصعّد' => 'Escalated', 'مصعد' => 'Escalated',
            'محال' => 'Escalated', 'محالة' => 'Escalated',
            'محال إلى قسم آخر' => 'Escalated',
        ];
        return $map[mb_strtolower(trim((string)$status))] ?? null;
    }

    /**
     * طاقم البلاغات: تعديل/تعيين أو مدير/مشرف، والمحاضر مستثنى
     * دائماً. نفس بوابة واتساب الطاقم، وهي بوابة بيانات تواصل
     * المبلّغ (جوال/بريد/بيانات تواصل) بكل صفحات البلاغ وطبعته.
     */
    private function isTicketStaff($ticket = null): bool
    {
        return !(function_exists('isLecturer') && isLecturer())
            && ((function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('isManager') && isManager())
                || (function_exists('can') && (can('tickets.edit') || can('tickets.assign')))
                || $this->isEscalatedManager($ticket)
                || $this->isClosureApprovalManager($ticket));
    }

    /** تنبيه حدث بلاغ عبر الدالة المركزية (جرس + بريد مرة وحدة) */
    private function notifyTicketEvent(
        string $eventType, $ticket, int $recipientId,
        string $title, string $message, string $dedupeKey,
        array $options = []
    ): void {
        try {
            if (!class_exists('NotificationCenter') && defined('APPROOT')
                && is_file(APPROOT . '/models/NotificationCenter.php')) {
                require_once APPROOT . '/models/NotificationCenter.php';
            }
            if (!class_exists('NotificationCenter')) return;
            $ticketId = (int)($ticket->id ?? 0);
            (new NotificationCenter())->notifyEvent(
                $eventType, $ticketId, $recipientId, $title, $message,
                $dedupeKey,
                $options + [
                    'category' => t('tickets_notify_category'),
                    'url' => $ticketId > 0 ? url('tickets/show', ['id' => $ticketId]) : '',
                ]
            );
        } catch (Throwable $e) {
            error_log('[Tickets notify] ' . $e->getMessage());
        }
    }

    /** اسم أولوية رسمية بلغة الواجهة */
    private function ticketPriorityLabel(?string $priority): string
    {
        $labels = [
            'Critical' => 'tickets_priority_critical',
            'High' => 'tickets_priority_high',
            'Medium' => 'tickets_priority_medium',
            'Low' => 'tickets_priority_low',
        ];
        $canonical = class_exists('Ticket')
            ? Ticket::normalizePriority($priority ?? '') : null;
        return $canonical !== null ? t($labels[$canonical]) : trim((string)$priority);
    }

    /** هل هذا المستخدم من طاقم البلاغات؟ (لتنبيهات التعليق الداخلي) */
    private function isStaffUserId(int $userId, $ticket = null): bool
    {
        if ($userId <= 0) return false;
        try {
            $user = $this->userModel->getUserById($userId);
        } catch (Throwable $e) {
            return false;
        }
        if (!$user || (int)($user->is_active ?? 1) !== 1) return false;
        $role = mb_strtolower(trim((string)($user->role ?? '')));
        // المحاضر لا يرى التعليقات الداخلية أبداً، ولو أُسند له البلاغ
        if ($role === 'lecturer') return false;
        // المسند له نفسه طاقم على بلاغه ما لم يكن مقدمه/المطلوب له
        if ($ticket && (int)($ticket->assigned_to ?? 0) === $userId
            && (int)($ticket->created_by ?? 0) !== $userId
            && (int)($ticket->requested_for_user_id ?? 0) !== $userId) {
            return true;
        }
        if (in_array($role, ['superadmin', 'super_admin', 'manager',
            'classrooms_manager', 'labs_manager', 'warehouses_offices_manager'], true)) {
            return true;
        }
        try {
            if (!class_exists('RolePermission') && defined('APPROOT')
                && is_file(APPROOT . '/models/RolePermission.php')) {
                require_once APPROOT . '/models/RolePermission.php';
            }
            if (class_exists('RolePermission')) {
                $rp = new RolePermission();
                return $rp->userCan($userId, $role, 'tickets.edit')
                    || $rp->userCan($userId, $role, 'tickets.assign');
            }
        } catch (Throwable $e) {
        }
        return false;
    }

    /** تنبيه إسناد جديد/إعادة إسناد للفني المسند له */
    private function notifyAssignment($ticket, ?int $oldAssignee, ?int $newAssignee, int $me, string $dedupeSuffix): void
    {
        if (!$ticket || $newAssignee === null || $newAssignee <= 0
            || $newAssignee === $me || $newAssignee === $oldAssignee) {
            return;
        }
        $ticketId = (int)($ticket->id ?? 0);
        $isReassign = $oldAssignee !== null && $oldAssignee > 0;
        $this->notifyTicketEvent(
            $isReassign ? 'ticket_reassigned' : 'ticket_assigned',
            $ticket, $newAssignee,
            t($isReassign ? 'tickets_notify_reassigned_title' : 'tickets_notify_assigned_title',
                ['id' => $ticketId]),
            t('tickets_notify_assigned_message', [
                'subject' => renamedTicketSubject((string)($ticket->subject ?? ''))]),
            'ticket_assign:' . $ticketId . ':' . $newAssignee . ':' . $dedupeSuffix
        );
    }

    /**
     * تطبيق تغيير أولوية فعلي: حفظ + سجل عام قبل/بعد + تنبيه
     * المسند له. سطر الخط الزمني يكتبه المستدعي مع حركته إلا
     * إن طلب $recordTimeline. يرجع true إن تغيرت فعلاً.
     */
    private function applyTicketPriorityChange(
        $ticket, ?string $newPriority, int $me,
        ?int $notifyAssigneeId, bool $recordTimeline = false
    ): bool {
        if (!$ticket || $newPriority === null) return false;
        $oldPriority = class_exists('Ticket')
            ? Ticket::normalizePriority($ticket->priority ?? '') : null;
        if ($oldPriority === $newPriority) return false;
        $ticketId = (int)($ticket->id ?? 0);
        if (!method_exists($this->ticketModel, 'updatePriority')
            || !$this->ticketModel->updatePriority($ticketId, $newPriority)) {
            return false;
        }
        if ($recordTimeline && method_exists($this->ticketModel, 'addUpdate')) {
            $this->ticketModel->addUpdate([
                'ticket_id' => $ticketId, 'user_id' => $me,
                'old_status' => (string)($ticket->status ?? ''),
                'new_status' => (string)($ticket->status ?? ''),
                'comment' => t('tickets_priority_changed_note', [
                    'old' => $this->ticketPriorityLabel($oldPriority),
                    'new' => $this->ticketPriorityLabel($newPriority)]),
                'old_assignee_id' => !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null,
                'new_assignee_id' => !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null,
                'old_priority' => $oldPriority,
                'new_priority' => $newPriority,
                'is_internal' => 0,
            ]);
        }
        if (!class_exists('ActionLog') && defined('APPROOT')
            && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }
        if (class_exists('ActionLog')) {
            ActionLog::recordDiff(
                ['module' => 'tickets', 'action_type' => 'update',
                 'item_id' => $ticketId,
                 'item_name' => 'بلاغ #' . $ticketId . ': '
                     . renamedTicketSubject((string)($ticket->subject ?? '')),
                 'location_id' => !empty($ticket->asset_location_id)
                     ? (int)$ticket->asset_location_id : null,
                 'note' => 'تغيير أولوية البلاغ'],
                ['priority' => $this->ticketPriorityLabel($oldPriority)],
                ['priority' => $this->ticketPriorityLabel($newPriority)],
                ['priority' => 'أولوية البلاغ']
            );
        }
        if ($notifyAssigneeId !== null && $notifyAssigneeId > 0
            && $notifyAssigneeId !== $me) {
            $this->notifyTicketEvent(
                'ticket_priority_changed', $ticket, $notifyAssigneeId,
                t('tickets_notify_priority_title', ['id' => $ticketId]),
                t('tickets_notify_priority_message', [
                    'subject' => renamedTicketSubject((string)($ticket->subject ?? '')),
                    'old' => $this->ticketPriorityLabel($oldPriority),
                    'new' => $this->ticketPriorityLabel($newPriority)]),
                'ticket_priority:' . $ticketId . ':' . ($oldPriority ?? '')
                    . '>' . $newPriority . ':' . time()
            );
        }
        $ticket->priority = $newPriority;
        return true;
    }

    /** مسؤولي قسم بلاغ (لتنبيه تحويل القسم)، بدون المنفذ */
    private function departmentManagerRecipients(string $team, $ticket, int $me): array
    {
        $section = function_exists('departmentScopeDepartmentSection')
            ? departmentScopeDepartmentSection($team) : null;
        if ($section === null && $ticket) {
            // آلات التصوير/الصيانة تخدم كل الأماكن: مسؤول قسم المكان
            if (empty($ticket->places) && method_exists($this->ticketModel, 'getPlacesForTicket')) {
                try { $ticket->places = $this->ticketModel->getPlacesForTicket((int)($ticket->id ?? 0)); }
                catch (Throwable $e) { $ticket->places = []; }
            }
            $sections = function_exists('departmentTicketPlaceSections')
                ? departmentTicketPlaceSections($ticket) : [];
            $section = count($sections) === 1 ? $sections[0] : null;
        }
        $roles = match ($section) {
            'classrooms' => ['classrooms_manager'],
            'labs' => ['labs_manager'],
            'warehouses_offices' => ['warehouses_offices_manager'],
            default => ['manager'],
        };
        $out = [];
        try {
            foreach (($this->userModel->getUsers() ?: []) as $u) {
                $role = mb_strtolower(trim((string)($u->role ?? '')));
                if ((int)($u->is_active ?? 1) === 1
                    && in_array($role, $roles, true)
                    && (int)($u->id ?? 0) > 0 && (int)$u->id !== $me) {
                    $out[] = (int)$u->id;
                }
            }
        } catch (Throwable $e) {
        }
        return array_values(array_unique($out));
    }

    /**
     * اسم المسؤول يطلع للطاقم ولمن عنده users.view (المدقق) وللمسؤول
     * نفسه بس؛ المحاضر ومنشئ البلاغ من غير الطاقم يشوفون «فريق
     * الدعم» بدل اسم الفني (نفس خصوصية رقم جواله).
     */
    private function canSeeAssigneeName($ticket = null): bool
    {
        if ($this->isTicketStaff($ticket)) {
            return true;
        }
        if (function_exists('can') && can('users.view')) {
            return true;
        }
        $me = (int)($_SESSION['user_id'] ?? 0);
        return $me > 0 && $ticket !== null
            && (int)($ticket->assigned_to ?? 0) === $me;
    }

    /** حجب اسم المسؤول عن غير المخولين: الاسم العام أو «ما تعيّن له أحد» */
    private function maskAssigneeName($ticket): void
    {
        if (!$ticket || $this->canSeeAssigneeName($ticket)) {
            return;
        }
        $ticket->assigned_to_name = (int)($ticket->assigned_to ?? 0) > 0
            ? t('tickets_assignee_generic')
            : t('tickets_unassigned');
    }

    /**
     * حجب أسماء منفذي الطاقم (مسؤول/مدير اعتماد/فني علّق أو رفع)
     * عن من لا يحق له رؤية اسم المسؤول، بكل الأسطح: تحديثات
     * المحادثة والرحلة وسجل الإجراءات والمرفقات والطباعة.
     * اسم المبلّغ/المطلوب له/المستخدم نفسه يبقى كما هو.
     */
    private function maskStaffActorNames($ticket, array $updates, array $attachments, array $actionRows): void
    {
        if (!$ticket || $this->canSeeAssigneeName($ticket)) {
            return;
        }
        $me = (int)($_SESSION['user_id'] ?? 0);
        $keepIds = array_filter([
            $me,
            (int)($ticket->created_by ?? 0),
            (int)($ticket->requested_for_user_id ?? 0),
        ], fn($id) => $id > 0);
        $staffCache = [];
        $isMaskedActor = function (int $uid) use ($ticket, $keepIds, &$staffCache): bool {
            if ($uid <= 0 || in_array($uid, $keepIds, true)) return false;
            if (in_array($uid, [
                (int)($ticket->assigned_to ?? 0),
                (int)($ticket->closure_approval_manager_id ?? 0),
                (int)($ticket->closure_requested_by ?? 0),
                (int)($ticket->manager_escalated_to ?? 0),
            ], true)) {
                return true;
            }
            if (!array_key_exists($uid, $staffCache)) {
                $staffCache[$uid] = $this->isStaffUserId($uid, $ticket);
            }
            return $staffCache[$uid];
        };
        foreach ($updates as $row) {
            if ($isMaskedActor((int)($row->user_id ?? 0))) {
                $row->user_name = t('tickets_assignee_generic');
                $row->user_avatar = null;
            }
        }
        foreach ($attachments as $row) {
            if ($isMaskedActor((int)($row->uploaded_by ?? 0))) {
                $row->uploaded_by_name = t('tickets_assignee_generic');
                $row->uploaded_by_avatar = null;
            }
        }
        foreach ($actionRows as $row) {
            if ($isMaskedActor((int)($row->user_id ?? 0))) {
                $row->user_name = t('tickets_assignee_generic');
            }
        }
    }

    /**
     * وصف البلاغ لغير الطاقم: أسطر جوال/بريد المبلّغ اللي كانت
     * تنزرع بالوصف ببلاغات الباركود القديمة تنشال، وقيم التواصل
     * المعروفة وأي بريد ثاني تنمسح من النص، وباقي الوصف يبقى.
     */
    private function redactReporterContactFromDescription(string $description, $ticket): string
    {
        $known = [];
        foreach (['reporter_email', 'reporter_phone', 'contact_info'] as $field) {
            $value = trim((string)($ticket->$field ?? ''));
            if ($value !== '') $known[] = $value;
        }
        $lines = preg_split('/\R/u', $description) ?: [];
        $kept = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            // أسطر الباركود المزروعة (عربي/إنجليزي) تنشال كاملة
            if (preg_match('/^(المبلّغ\s*\(باركود القاعة\)|جوال المبلّغ|واتساب المبلّغ(\s*\(باركود القاعة\))?|Reporter\s*\(classroom QR\)|Reporter mobile|Reporter WhatsApp(\s*\(classroom QR\))?)\s*:/iu', $trimmed)) {
                continue;
            }
            // سطر تواصل صريح فيه بريد/رقم معروف ينشال كاملاً
            if (preg_match('/^(تواصل|بيانات التواصل|contact( info)?)\s*[:：]/iu', $trimmed)
                && (str_contains($line, '@')
                    || preg_match('/(?:\+?966|0)5\d{8}/', $line) === 1)) {
                continue;
            }
            foreach ($known as $value) {
                $line = str_ireplace($value, '', $line);
            }
            // أي بريد/جوال سعودي باقي بالنص ما يطلع لغير الطاقم
            $line = (string)preg_replace(
                '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', '', $line);
            $line = (string)preg_replace('/(?:\+?966|0)5\d{8}/', '', $line);
            // سطر صار عنوان تواصل بس بعد المسح ما له معنى
            if (preg_match('/^[^:：]{0,40}[:：]\s*$/u', trim($line))
                && preg_match('/(مبلّغ|جوال|واتساب|بريد|تواصل|reporter|mobile|whatsapp|email|phone|contact)/iu', $line)) {
                continue;
            }
            $kept[] = rtrim($line);
        }
        return trim((string)preg_replace("/\n{3,}/", "\n\n", implode("\n", $kept)));
    }

    /** اسم المبلّغ من المستفيدين إن وجد، وإلا '' */
    private function beneficiaryName($ticket): string
    {
        $beneficiaryId = (int)($ticket->beneficiary_id ?? 0);
        if ($beneficiaryId <= 0) {
            return '';
        }
        if (array_key_exists($beneficiaryId, $this->beneficiaryNameCache)) {
            return $this->beneficiaryNameCache[$beneficiaryId];
        }
        try {
            if ($this->beneficiaryModelCache === null) {
                $this->beneficiaryModelCache = $this->model('Beneficiary');
            }
            $beneficiary = $this->beneficiaryModelCache->getById($beneficiaryId);
            $name = trim((string)($beneficiary->name ?? ''));
        } catch (Throwable $e) {
            $name = '';
        }
        return $this->beneficiaryNameCache[$beneficiaryId] = $name;
    }

    /**
     * اسم صاحب البلاغ للعرض: اسم المستفيد إن وجد. لغير الطاقم
     * ما يطلع بريد/جوال أبداً (user_name ببلاغات الباركود هو
     * البريد نفسه)، فيرجع الاسم الحقيقي أو «المبلّغ» عاماً.
     */
    private function requesterDisplayName($ticket, bool $isStaff, $beneficiaryName = null): string
    {
        if ($beneficiaryName === null) {
            $beneficiaryName = $this->beneficiaryName($ticket);
        }
        if ($beneficiaryName !== '') {
            return $beneficiaryName;
        }
        $name = trim((string)($ticket->user_name ?? $ticket->requester_name ?? ''));
        $looksLikeContact = $name === ''
            || str_contains($name, '@')
            || preg_match('/^[+0-9][0-9\s\-()]{6,}$/', $name) === 1
            || ($name !== '' && in_array($name, [
                trim((string)($ticket->reporter_email ?? '')),
                trim((string)($ticket->reporter_phone ?? '')),
                trim((string)($ticket->contact_info ?? '')),
            ], true));
        if ($looksLikeContact) {
            return $isStaff && $name !== '' ? $name : t('tickets_activity_reporter');
        }
        return $name;
    }

    /**
     * حجب بيانات تواصل المبلّغ عن غير الطاقم على كائن البلاغ نفسه
     * قبل ما يوصل أي عرض/JSON/طباعة: الوصف، الاسم، والحقول الخام.
     * يرجع اسم العرض الآمن.
     */
    private function hideReporterContactForNonStaff($ticket, bool $isStaff): string
    {
        $beneficiaryName = $this->beneficiaryName($ticket);
        $displayName = $this->requesterDisplayName($ticket, $isStaff, $beneficiaryName);
        if ($isStaff) {
            // الطاقم يشوف الاسم الحقيقي متى ما وجد بدل البريد
            if ($beneficiaryName !== '') {
                $ticket->user_name = $displayName;
            }
            return $displayName;
        }
        $ticket->description = $this->redactReporterContactFromDescription(
            (string)($ticket->description ?? ''), $ticket);
        $ticket->user_name = $displayName;
        $ticket->user_email = '';
        $ticket->reporter_email = '';
        $ticket->reporter_phone = '';
        $ticket->contact_info = '';
        return $displayName;
    }

    /** اسم الحالة بلغة الواجهة، والعربية القديمة تُطبَّع أولاً */
    private function ticketStatusLabel(string $status): string
    {
        $labels = [
            'Open' => 'tickets_status_open',
            'In Progress' => 'tickets_status_in_progress',
            'On Hold' => 'tickets_status_on_hold',
            'Resolved' => 'tickets_status_closed',
            'Closed' => 'tickets_status_closed',
            'Escalated' => 'tickets_status_escalated',
        ];
        $canonical = $this->normalizeTicketStatus($status);
        $key = $canonical !== null ? ($labels[$canonical] ?? null) : null;
        return $key !== null ? t($key) : trim($status);
    }

    /**
     * بلاغات مرتبطة بهذا البلاغ (نفس مكان/جهاز/مبلّغ أو موضوع مشابه)،
     * 6 كحد أقصى مرتبة بالأقرب. كل مرشح يعاد فحصه بـ canAccessTicket،
     * فعزل القسم ونطاق المحاضر الشخصي ينطبقان هنا مثل صفحة البلاغ
     * نفسه، ولا يمر للعرض إلا حقول العرض (بدون بريد/جوال/وصف).
     */
    private function relatedTickets($ticket): array
    {
        if (!$ticket || !method_exists($this->ticketModel, 'getRelatedCandidates')) {
            return [];
        }
        $places = [];
        foreach ((is_array($ticket->places ?? null) ? $ticket->places : []) as $place) {
            $places[] = ['type' => (string)($place->place_type ?? ''), 'id' => (int)($place->place_id ?? 0)];
        }
        if ((int)($ticket->lab_id ?? 0) > 0) $places[] = ['type' => 'lab', 'id' => (int)$ticket->lab_id];
        if ((int)($ticket->classroom_id ?? 0) > 0) $places[] = ['type' => 'classroom', 'id' => (int)$ticket->classroom_id];

        $keywords = method_exists($this->ticketModel, 'subjectKeywords')
            ? Ticket::subjectKeywords((string)($ticket->subject ?? '')) : [];
        try {
            $candidates = $this->ticketModel->getRelatedCandidates($ticket, $places, $keywords, 60);
        } catch (Throwable $e) {
            return [];
        }

        $myPlaceLabels = [];
        foreach ((is_array($ticket->places ?? null) ? $ticket->places : []) as $place) {
            $myPlaceLabels[($place->place_type ?? '') . ':' . (int)($place->place_id ?? 0)]
                = trim((string)($place->label ?? ''));
        }
        foreach ($places as $place) {
            $key = $place['type'] . ':' . $place['id'];
            if (!isset($myPlaceLabels[$key])) $myPlaceLabels[$key] = '';
        }

        $phoneTail = static function ($raw): string {
            $digits = (string)preg_replace('/\D+/', '', (string)$raw);
            return strlen($digits) >= 9 ? substr($digits, -9) : '';
        };
        $myEmail = mb_strtolower(trim((string)($ticket->reporter_email ?? '')));
        $myPhone = $phoneTail($ticket->reporter_phone ?? '');
        $mySource = mb_strtolower(trim((string)($ticket->source ?? '')));
        $keywordThreshold = count($keywords) >= 2 ? 2 : 1;

        $related = [];
        foreach ((array)$candidates as $candidate) {
            if ((int)($candidate->id ?? 0) <= 0 || (int)$candidate->id === (int)$ticket->id) continue;
            // الحسم الأخير: ما يظهر إلا بلاغ يقدر المستخدم يفتحه فعلاً
            if (!$this->canAccessTicket($candidate)) continue;

            $reasons = [];
            $score = 0;

            $sharedLabels = [];
            foreach ((is_array($candidate->places ?? null) ? $candidate->places : []) as $place) {
                $key = ($place->place_type ?? '') . ':' . (int)($place->place_id ?? 0);
                if (array_key_exists($key, $myPlaceLabels)) {
                    $label = trim((string)($place->label ?? '')) !== ''
                        ? trim((string)$place->label) : $myPlaceLabels[$key];
                    if ($label !== '') $sharedLabels[] = $label;
                    else $sharedLabels[] = $key;
                }
            }
            if ($sharedLabels === [] && (int)($candidate->lab_id ?? 0) > 0
                && array_key_exists('lab:' . (int)$candidate->lab_id, $myPlaceLabels)) {
                $sharedLabels[] = $myPlaceLabels['lab:' . (int)$candidate->lab_id];
            }
            if ($sharedLabels === [] && (int)($candidate->classroom_id ?? 0) > 0
                && array_key_exists('classroom:' . (int)$candidate->classroom_id, $myPlaceLabels)) {
                $sharedLabels[] = $myPlaceLabels['classroom:' . (int)$candidate->classroom_id];
            }
            $sharedLabels = array_values(array_unique(array_filter($sharedLabels)));
            if ($sharedLabels !== []) {
                $reasons[] = 'place';
                $score += min(80, 40 * count($sharedLabels));
            }

            if ((int)($ticket->asset_id ?? 0) > 0
                && (int)($candidate->asset_id ?? 0) === (int)$ticket->asset_id) {
                $reasons[] = 'asset';
                $score += 50;
            }

            $candidateSource = mb_strtolower(trim((string)($candidate->source ?? '')));
            $sameReporter = false;
            if ((int)($ticket->beneficiary_id ?? 0) > 0
                && (int)($candidate->beneficiary_id ?? 0) === (int)$ticket->beneficiary_id) {
                $sameReporter = true;
            } elseif ($myEmail !== ''
                && mb_strtolower(trim((string)($candidate->reporter_email ?? ''))) === $myEmail) {
                $sameReporter = true;
            } elseif ($myPhone !== '' && $phoneTail($candidate->reporter_phone ?? '') === $myPhone) {
                $sameReporter = true;
            } elseif ((int)($ticket->requested_for_user_id ?? 0) > 0
                && (int)($candidate->requested_for_user_id ?? 0) === (int)$ticket->requested_for_user_id) {
                $sameReporter = true;
            } elseif ((int)($ticket->created_by ?? 0) > 0
                && (int)($candidate->created_by ?? 0) === (int)$ticket->created_by
                && !str_starts_with($mySource, 'qr_') && !str_starts_with($candidateSource, 'qr_')
                && (int)($ticket->beneficiary_id ?? 0) <= 0
                && (int)($candidate->beneficiary_id ?? 0) <= 0
                && $myEmail === '' && trim((string)($candidate->reporter_email ?? '')) === ''
                && $myPhone === '' && $phoneTail($candidate->reporter_phone ?? '') === '') {
                // منشئ واحد بدون مبلّغ باركود: حساب نظام الباركود المشترك
                // ما يجعل كل بلاغات الباركود «نفس المبلّغ»
                $sameReporter = true;
            }
            if ($sameReporter) {
                $reasons[] = 'reporter';
                $score += 25;
            }

            $matchedKeywords = 0;
            if ($keywords !== [] && method_exists($this->ticketModel, 'subjectKeywords')) {
                $candidateKeywords = Ticket::subjectKeywords((string)($candidate->subject ?? ''));
                $matchedKeywords = count(array_intersect($keywords, $candidateKeywords));
            }
            if ($matchedKeywords >= $keywordThreshold
                || ($reasons !== [] && $matchedKeywords >= 1)) {
                $reasons[] = 'subject';
                $score += min(30, 10 * $matchedKeywords);
            }

            if ($reasons === []) continue;

            $status = trim((string)($candidate->status ?? ''));
            $isOpen = class_exists('Ticket')
                ? Ticket::isOpenStatus($status)
                : !in_array(mb_strtolower($status), ['closed', 'resolved'], true);
            if ($isOpen) $score += 5;

            $related[] = [
                'id' => (int)$candidate->id,
                'ticket_no' => trim((string)($candidate->ticket_no ?? '')) !== ''
                    ? (string)$candidate->ticket_no
                    : 'TCK-' . str_pad((string)(int)$candidate->id, 6, '0', STR_PAD_LEFT),
                'subject' => renamedTicketSubject((string)($candidate->subject ?? '')),
                'status' => $status,
                'priority' => trim((string)($candidate->priority ?? '')),
                'created_at' => (string)($candidate->created_at ?? ''),
                'reasons' => $reasons,
                'place_labels' => $sharedLabels,
                'asset_tag' => in_array('asset', $reasons, true)
                    ? trim((string)($candidate->asset_tag ?? '')) : '',
                'score' => $score,
                'is_open' => $isOpen,
            ];
        }

        usort($related, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) return $b['score'] <=> $a['score'];
            if ($a['is_open'] !== $b['is_open']) return $a['is_open'] ? -1 : 1;
            return strcmp((string)$b['created_at'], (string)$a['created_at']);
        });

        return array_slice($related, 0, 6);
    }

    /**
     * سجل نشاط موحد: تحديثات البلاغ ومرفقاته وسجل حركات النظام
     * مدموجة بترتيب زمني (الأحدث فوق) بجمل واضحة: من غيّر الحالة أو
     * المسؤول أو القسم أو علّم مكاناً، وعدد التعليقات والمرفقات.
     * التحديثات/المرفقات وصلت محجوبة الداخلية أصلاً، ومدخلات سجل
     * الحركات الداخلية (تعليق داخلي/تقييم رضا) ما تطلع لغير الطاقم،
     * والمدخل المكرر بين المصدرين (نفس الحركة مسجلة هنا وهناك)
     * يظهر مرة واحدة، ونص التعليق نفسه ما يتكرر هنا (المحادثة فوقه).
     */
    private function unifiedTicketActivity($ticket, array $updates, array $attachments, array $actionRows, bool $canInternal, array $users, array $closureHistory = []): array
    {
        $entries = [];
        $seq = 0;
        $add = static function (string $icon, string $text, $date, bool $internal = false) use (&$entries, &$seq): void {
            $ts = $date ? strtotime((string)$date) : false;
            $entries[] = [
                'icon' => $icon,
                'text' => $text,
                'date' => $date,
                'internal' => $internal,
                'ts' => $ts === false ? 0 : $ts,
                'seq' => $seq++,
            ];
        };
        $actorName = static function ($raw): string {
            $name = trim((string)$raw);
            if ($name === '' || str_contains($name, '@')) {
                return t('tickets_activity_reporter');
            }
            return $name;
        };

        $userNameById = [];
        foreach ($users as $formUser) {
            $uid = (int)($formUser->id ?? 0);
            if ($uid > 0) $userNameById[$uid] = (string)($formUser->name ?? ('#' . $uid));
        }
        if ((int)($ticket->assigned_to ?? 0) > 0 && trim((string)($ticket->assigned_to_name ?? '')) !== '') {
            $userNameById[(int)$ticket->assigned_to] = (string)$ticket->assigned_to_name;
        }
        foreach ($updates as $u) {
            foreach (['old_assignee_id' => 'old_assignee_name', 'new_assignee_id' => 'new_assignee_name'] as $idKey => $nameKey) {
                $uid = (int)($u->$idKey ?? 0);
                if ($uid > 0 && trim((string)($u->$nameKey ?? '')) !== '') {
                    $userNameById[$uid] = (string)$u->$nameKey;
                }
            }
        }
        $canSeeAssignee = $this->canSeeAssigneeName($ticket);
        $nameForId = function (int $uid) use (&$userNameById, $canSeeAssignee): string {
            if ($uid <= 0) return '—';
            // غير الطاقم/المدقق: اسم عام، وبدون بحث بالمعرّف يسرّب الاسم
            if (!$canSeeAssignee && $uid !== (int)($_SESSION['user_id'] ?? 0)) {
                return t('tickets_assignee_generic');
            }
            if (!isset($userNameById[$uid])) {
                try {
                    $found = $this->userModel->getUserById($uid);
                    $userNameById[$uid] = trim((string)($found->name ?? '')) !== ''
                        ? (string)$found->name : ('#' . $uid);
                } catch (Throwable $e) {
                    $userNameById[$uid] = '#' . $uid;
                }
            }
            return $userNameById[$uid];
        };

        $updatesAsc = array_reverse($updates);
        $updateTs = static function ($u): int {
            $ts = !empty($u->created_at) ? strtotime((string)$u->created_at) : false;
            return $ts === false ? 0 : $ts;
        };
        // حركة سجل الحركات نفسها مسجلة كتحديث؟ (نفس الموظف ووقت متقارب)
        $findUpdate = static function ($action, callable $predicate) use ($updatesAsc, $updateTs) {
            $actionTs = !empty($action->created_at) ? strtotime((string)$action->created_at) : false;
            foreach ($updatesAsc as $u) {
                if ((int)($action->user_id ?? 0) > 0
                    && (int)($u->user_id ?? 0) !== (int)$action->user_id) {
                    continue;
                }
                if ($actionTs !== false && abs($updateTs($u) - $actionTs) > 180) continue;
                if ($predicate($u)) return $u;
            }
            return null;
        };

        // قسم التحويل من سجل الحركات يكمل تحديث الإحالة (تحديثه ما
        // يحمل القسم). التحويل الثاني والبلاغ محال أصلاً تحديثه
        // Escalated→Escalated، فيُطابَق بأقرب تحديث إحالة غير
        // مستخدم بعد بنفس المنفذ والوقت، لا أول إحالة قديمة.
        $escalateDeptByUpdateId = [];
        $claimedEscalateUpdates = [];
        $claimedEscalateActions = [];
        foreach ($actionRows as $action) {
            $note = trim((string)($action->note ?? ''));
            if (!preg_match('/^(?:تصعيد|إحالة) البلاغ (?:لقسم|إلى قسم) \(([^)]+)\)/u', $note, $m)) {
                continue;
            }
            $actionTs = !empty($action->created_at)
                ? strtotime((string)$action->created_at) : false;
            $best = null;
            $bestDiff = null;
            foreach ($updatesAsc as $u) {
                $uid = (int)($u->id ?? 0);
                if (isset($claimedEscalateUpdates[$uid])) continue;
                if (mb_strtolower(trim((string)($u->new_status ?? ''))) !== 'escalated') continue;
                if ((int)($action->user_id ?? 0) > 0
                    && (int)($u->user_id ?? 0) !== (int)$action->user_id) continue;
                $diff = $actionTs === false ? 0 : abs($updateTs($u) - $actionTs);
                if ($actionTs !== false && $diff > 180) continue;
                if ($bestDiff === null || $diff < $bestDiff) {
                    $best = $u;
                    $bestDiff = $diff;
                }
            }
            if ($best !== null) {
                $claimedEscalateUpdates[(int)($best->id ?? 0)] = true;
                $claimedEscalateActions[(int)($action->id ?? 0)] = true;
                $escalateDeptByUpdateId[(int)($best->id ?? 0)] = trim($m[1]);
            }
        }
        // أنماط ملاحظات دورة الإغلاق/الأولوية/التفاصيل بكلتا اللغتين
        $closureNoteKind = static function (string $comment): string {
            if (preg_match('/^(?:طُلب اعتماد إغلاق البلاغ|Closure approval for this ticket was requested)/u', $comment)) return 'requested';
            if (preg_match('/^(?:اعتمد المدير إغلاق البلاغ|The manager approved ticket closure)/u', $comment)) return 'approved';
            if (preg_match('/^(?:رفض المدير إغلاق البلاغ|The manager rejected ticket closure)/u', $comment)) return 'rejected';
            return '';
        };
        $hasClosureHistory = $canInternal && $closureHistory !== [];

        $add('bi-plus-circle-fill', t('tickets_activity_created', [
            'actor' => $actorName($ticket->user_name ?? ''),
        ]), $ticket->created_at ?? null);

        $hasAssignmentEvent = false;
        foreach ($updatesAsc as $u) {
            if ((int)($u->old_assignee_id ?? 0) !== (int)($u->new_assignee_id ?? 0)) {
                $hasAssignmentEvent = true;
                break;
            }
        }
        if ((int)($ticket->assigned_to ?? 0) > 0 && !$hasAssignmentEvent) {
            $add('bi-person-check', t('tickets_activity_assigned_initial', [
                'name' => $nameForId((int)$ticket->assigned_to),
            ]), $ticket->created_at ?? null);
        }

        $commentsCount = 0;
        foreach ($updatesAsc as $u) {
            $actor = $actorName($u->user_name ?? '');
            $date = $u->created_at ?? null;
            $internal = !empty($u->is_internal);
            $comment = trim((string)($u->comment ?? ''));
            if ($comment !== '') $commentsCount++;

            $oldAssigneeId = (int)($u->old_assignee_id ?? 0);
            $newAssigneeId = (int)($u->new_assignee_id ?? 0);
            if ($oldAssigneeId !== $newAssigneeId) {
                if ($newAssigneeId > 0) {
                    $add('bi-person-check', t($oldAssigneeId > 0
                        ? 'tickets_activity_reassigned' : 'tickets_activity_assigned', [
                        'actor' => $actor,
                        'name' => $nameForId($newAssigneeId),
                    ]), $date, false);
                } else {
                    $add('bi-person-slash', t('tickets_activity_unassigned', [
                        'actor' => $actor,
                        'name' => $nameForId($oldAssigneeId),
                    ]), $date, false);
                }
            }

            $oldStatus = $this->normalizeTicketStatus($u->old_status ?? '')
                ?? trim((string)($u->old_status ?? ''));
            $newStatus = $this->normalizeTicketStatus($u->new_status ?? ($u->status ?? ''))
                ?? trim((string)($u->new_status ?? ($u->status ?? '')));
            $closureKind = $closureNoteKind($comment);
            $isPriorityNote = preg_match(
                '/^(?:تغيّرت الأولوية من|Priority changed from)/u', $comment) === 1;
            $isDetailsNote = preg_match(
                '/^(?:عُدّل عنوان البلاغ|The ticket subject or description was edited)/u',
                $comment) === 1;
            // أولوية قبل/بعد حدث مسمى حتى لو صاحبها تغيير حالة/مسؤول
            $oldPrio = class_exists('Ticket')
                ? Ticket::normalizePriority($u->old_priority ?? '') : null;
            $newPrio = class_exists('Ticket')
                ? Ticket::normalizePriority($u->new_priority ?? '') : null;
            if ($newPrio !== null && $newPrio !== $oldPrio) {
                $add('bi-flag-fill', t('tickets_activity_priority_changed', [
                    'actor' => $actor,
                    'old' => $this->ticketPriorityLabel($oldPrio),
                    'new' => $this->ticketPriorityLabel($newPrio),
                ]), $date, false);
            }
            $isEscalation = $newStatus === 'Escalated'
                && ($oldStatus !== 'Escalated'
                    || isset($escalateDeptByUpdateId[(int)($u->id ?? 0)])
                    || preg_match('/^(?:تصعّد|أُحيل) البلاغ إلى:/u', $comment) === 1);
            if ($isEscalation) {
                $deptCode = $escalateDeptByUpdateId[(int)($u->id ?? 0)] ?? '';
                if ($deptCode === '' && preg_match('/^(?:تصعّد|أُحيل) البلاغ إلى:\s*(.+)$/u', $comment, $m)) {
                    $deptCode = trim($m[1]);
                }
                $add('bi-arrow-up-right-circle', $deptCode !== ''
                    ? t('tickets_activity_escalated_to', [
                        'actor' => $actor,
                        'department' => function_exists('ticketDepartmentLabel')
                            ? ticketDepartmentLabel($deptCode) : $deptCode,
                    ])
                    : t('tickets_activity_escalated', ['actor' => $actor]),
                    $date, false);
            } elseif ($newStatus !== '' && $newStatus !== $oldStatus
                && !($canInternal && in_array($closureKind, ['approved', 'rejected'], true))) {
                $add('bi-activity', $oldStatus !== ''
                    ? t('tickets_activity_status_changed', [
                        'actor' => $actor,
                        'from' => $this->ticketStatusLabel($oldStatus),
                        'to' => $this->ticketStatusLabel($newStatus),
                    ])
                    : t('tickets_activity_status_to', [
                        'actor' => $actor,
                        'status' => $this->ticketStatusLabel($newStatus),
                    ]), $date, false);
            }

            if ($comment !== '') {
                if (preg_match('/^(?:خلص المكان|تم إنجاز المكان):\s*(.+)$/u', $comment, $m)) {
                    $add('bi-geo-alt-fill', t('tickets_activity_place_done', [
                        'actor' => $actor, 'place' => trim($m[1]),
                    ]), $date, $internal);
                } elseif (preg_match('/^(?:رجع المكان للي لسا ما خلص|أُعيد المكان إلى قائمة غير المنجزة):\s*(.+)$/u', $comment, $m)) {
                    $add('bi-geo-alt', t('tickets_activity_place_pending', [
                        'actor' => $actor, 'place' => trim($m[1]),
                    ]), $date, $internal);
                } elseif ($closureKind !== '') {
                    // مع تاريخ دورات: أحداثه المسماة تحت تغطيها بلا تكرار.
                    // وبدونه (بيانات قديمة) تُسمى من الملاحظة نفسها للطاقم
                    if ($canInternal && !$hasClosureHistory) {
                        if ($closureKind === 'requested') {
                            $add('bi-tools', t('tickets_activity_solution_written', [
                                'actor' => $actor]), $date, true);
                            $add('bi-patch-question', t('tickets_activity_closure_requested_generic', [
                                'actor' => $actor]), $date, true);
                        } elseif ($closureKind === 'approved') {
                            $add('bi-patch-check-fill', t('tickets_activity_closure_approved', [
                                'actor' => $actor]), $date, true);
                        } else {
                            $reason = '';
                            if (preg_match('/(?:السبب:|Reason:)\s*(.+)$/us', $comment, $rm)) {
                                $reason = trim($rm[1]);
                            }
                            $add('bi-patch-exclamation-fill', $reason !== ''
                                ? t('tickets_activity_closure_rejected', [
                                    'actor' => $actor, 'reason' => $reason])
                                : t('tickets_activity_closure_rejected_generic', [
                                    'actor' => $actor]), $date, true);
                        }
                    }
                } elseif ($isDetailsNote) {
                    $add('bi-pencil-square', t('tickets_activity_details_edited', [
                        'actor' => $actor]), $date, false);
                } elseif ($isPriorityNote && $newPrio !== null && $newPrio !== $oldPrio) {
                    // حدث الأولوية فوق غطاها، لا تعليق عام مكرر
                } elseif (!preg_match('/^(?:تصعّد|أُحيل) البلاغ إلى:/u', $comment)) {
                    $add($internal ? 'bi-lock-fill' : 'bi-chat-left-text',
                        t($internal ? 'tickets_activity_internal_comment' : 'tickets_activity_comment', [
                            'actor' => $actor,
                        ]), $date, $internal);
                }
            }
        }

        // دورات الإغلاق من تاريخها: كتابة الحل، طلب الاعتماد،
        // الاعتماد/الرفض مع السبب — للطاقم فقط (وصلت محجوبة أصلاً)
        if ($hasClosureHistory) {
            foreach (array_reverse($closureHistory) as $cycle) {
                $requester = $actorName($cycle->requested_by_name ?? '');
                $manager = trim((string)($cycle->manager_name ?? ''));
                if (trim((string)($cycle->solution ?? '')) !== '') {
                    $add('bi-tools', t('tickets_activity_solution_written', [
                        'actor' => $requester]), $cycle->requested_at ?? null, true);
                }
                $add('bi-patch-question', $manager !== ''
                    ? t('tickets_activity_closure_requested', [
                        'actor' => $requester, 'manager' => $manager])
                    : t('tickets_activity_closure_requested_generic', [
                        'actor' => $requester]),
                    $cycle->requested_at ?? null, true);
                $decision = trim((string)($cycle->decision ?? ''));
                if ($decision === 'cancelled') {
                    // طلب أُلغي بإعادة إسناد/تحويل قبل القرار: يظهر
                    // ملغياً لا طلباً معلقاً بلا نهاية
                    $add('bi-x-circle', t('tickets_activity_closure_cancelled'),
                        $cycle->decided_at ?? null, true);
                } elseif ($decision !== '') {
                    $decider = $actorName($cycle->decided_by_name ?? '');
                    $reason = trim((string)($cycle->decision_reason ?? ''));
                    if ($decision === 'approved') {
                        $add('bi-patch-check-fill', $reason !== ''
                            ? t('tickets_activity_closure_approved_reason', [
                                'actor' => $decider, 'reason' => $reason])
                            : t('tickets_activity_closure_approved', [
                                'actor' => $decider]),
                            $cycle->decided_at ?? null, true);
                    } else {
                        $add('bi-patch-exclamation-fill', $reason !== ''
                            ? t('tickets_activity_closure_rejected', [
                                'actor' => $decider, 'reason' => $reason])
                            : t('tickets_activity_closure_rejected_generic', [
                                'actor' => $decider]),
                            $cycle->decided_at ?? null, true);
                    }
                }
            }
        } elseif ($canInternal
            && trim((string)($ticket->closure_solution ?? '')) !== ''
            && !empty($ticket->closure_solution_at)
            && (int)($ticket->closure_approval_manager_id ?? 0) <= 0) {
            // وصف حل بلا دورة تاريخ (إغلاق مدير مباشر/بيانات قديمة)
            $add('bi-tools', t('tickets_activity_solution_written', [
                'actor' => $nameForId((int)($ticket->closure_solution_by ?? 0)),
            ]), $ticket->closure_solution_at, true);
        }

        $updateInternalById = [];
        foreach ($updatesAsc as $u) {
            $updateInternalById[(int)($u->id ?? 0)] = !empty($u->is_internal);
        }
        foreach ($attachments as $a) {
            $name = trim((string)($a->original_name ?? basename((string)($a->file_path ?? ''))));
            $attInternal = !empty($a->is_internal)
                || !empty($updateInternalById[(int)($a->update_id ?? 0)]);
            $add('bi-paperclip', t('tickets_activity_attachment', [
                'actor' => $actorName($a->uploaded_by_name ?? ''),
                'name' => $name !== '' ? $name : '—',
            ]), $a->created_at ?? null, $attInternal);
        }

        foreach ($actionRows as $action) {
            $note = trim((string)($action->note ?? ''));
            $itemName = trim((string)($action->item_name ?? ''));
            $actor = $actorName($action->user_name ?? '');
            $date = $action->created_at ?? null;
            $isInternalAction = str_contains($note, 'تعليق داخلي');
            $isSurvey = str_starts_with($itemName, 'تقييم بلاغ')
                || str_starts_with($note, 'تقييم الرضا');
            // التقييم للطاقم بس. أما حركة الحالة/المسؤول اللي معها
            // تعليق داخلي فحدثها ظاهر للمبلّغ، ونصها بس اللي ينحجب
            // (فروع التعليق/العام تحت تتخطى الداخلي لغير الطاقم)
            if ($isSurvey && !$canInternal) continue;

            if ($isSurvey) {
                $rating = preg_match('/\((\d+)\/5/u', $note, $m) ? $m[1] : '—';
                $add('bi-star-fill', t('tickets_activity_survey', [
                    'actor' => $actor, 'rating' => $rating,
                ]), $date, true);
                continue;
            }

            // حركات دورة الإغلاق بسجل الحركات: تاريخ الدورات أو
            // ملاحظة التحديث غطّاها، فلا تتكرر ولا تصل للمحاضر
            $isClosureAction = str_contains($note, 'طلب اعتماد إغلاق بلاغ')
                || str_contains($note, 'اعتماد المدير المباشر إغلاق')
                || str_contains($note, 'رفض المدير المباشر إغلاق');
            if ($isClosureAction) {
                if ($canInternal && !$hasClosureHistory) {
                    $matchedClosure = $findUpdate($action, static fn($u) =>
                        $closureNoteKind(trim((string)($u->comment ?? ''))) !== '');
                    if ($matchedClosure === null) {
                        if (str_contains($note, 'طلب اعتماد')) {
                            $add('bi-patch-question',
                                t('tickets_activity_closure_requested_generic', [
                                    'actor' => $actor]), $date, true);
                        } elseif (str_contains($note, 'رفض')) {
                            $add('bi-patch-exclamation-fill',
                                t('tickets_activity_closure_rejected_generic', [
                                    'actor' => $actor]), $date, true);
                        } else {
                            $add('bi-patch-check-fill',
                                t('tickets_activity_closure_approved', [
                                    'actor' => $actor]), $date, true);
                        }
                    }
                }
                continue;
            }

            $before = json_decode((string)($action->before_data ?? ''), true);
            $after = json_decode((string)($action->after_data ?? ''), true);
            $before = is_array($before) ? $before : [];
            $after = is_array($after) ? $after : [];
            if ($before !== [] || $after !== []) {
                // فرق قبل/بعد: الحالة والمسؤول، إلا إن التحديث نفسه غطاهما
                $oldStatusRaw = trim((string)($before['حالة البلاغ'] ?? $before['status'] ?? ''));
                $newStatusRaw = trim((string)($after['حالة البلاغ'] ?? $after['status'] ?? ''));
                $oldStatus = $this->normalizeTicketStatus($oldStatusRaw) ?? $oldStatusRaw;
                $newStatus = $this->normalizeTicketStatus($newStatusRaw) ?? $newStatusRaw;
                if ($newStatus !== '' && $newStatus !== $oldStatus) {
                    $normalizeStatus = fn($v) => $this->normalizeTicketStatus($v)
                        ?? trim((string)$v);
                    $matched = $findUpdate($action, static fn($u) =>
                        $normalizeStatus($u->old_status ?? '') === $oldStatus
                        && $normalizeStatus($u->new_status ?? '') === $newStatus);
                    if ($matched === null) {
                        $add('bi-activity', $oldStatus !== ''
                            ? t('tickets_activity_status_changed', [
                                'actor' => $actor,
                                'from' => $this->ticketStatusLabel($oldStatus),
                                'to' => $this->ticketStatusLabel($newStatus),
                            ])
                            : t('tickets_activity_status_to', [
                                'actor' => $actor,
                                'status' => $this->ticketStatusLabel($newStatus),
                            ]), $date, false);
                    }
                }
                // أولوية قبل/بعد من سجل الحركات إن غاب عموداها بالتحديث
                $oldPrioRaw = trim((string)($before['أولوية البلاغ'] ?? $before['priority'] ?? ''));
                $newPrioRaw = trim((string)($after['أولوية البلاغ'] ?? $after['priority'] ?? ''));
                if ($newPrioRaw !== '' && $newPrioRaw !== $oldPrioRaw) {
                    $oldPrio = class_exists('Ticket')
                        ? Ticket::normalizePriority($oldPrioRaw) : null;
                    $newPrio = class_exists('Ticket')
                        ? Ticket::normalizePriority($newPrioRaw) : null;
                    $matchedPrio = $findUpdate($action, static fn($u) =>
                        class_exists('Ticket')
                        && Ticket::normalizePriority($u->new_priority ?? '') === $newPrio
                        && Ticket::normalizePriority($u->old_priority ?? '') === $oldPrio);
                    if ($matchedPrio === null) {
                        $add('bi-flag-fill', t('tickets_activity_priority_changed', [
                            'actor' => $actor,
                            'old' => $oldPrio !== null
                                ? $this->ticketPriorityLabel($oldPrio) : $oldPrioRaw,
                            'new' => $newPrio !== null
                                ? $this->ticketPriorityLabel($newPrio) : $newPrioRaw,
                        ]), $date, false);
                    }
                }
                // تعديل عنوان/وصف من سجل الحركات إن غابت ملاحظة التحديث
                if (array_key_exists('عنوان البلاغ', $before)
                    || array_key_exists('طول الوصف (حرف)', $before)
                    || str_contains($note, 'تعديل عنوان/وصف البلاغ')) {
                    $matchedDetails = $findUpdate($action, static fn($u) =>
                        preg_match('/^(?:عُدّل عنوان البلاغ|The ticket subject or description was edited)/u',
                            trim((string)($u->comment ?? ''))) === 1);
                    if ($matchedDetails === null) {
                        $add('bi-pencil-square',
                            t('tickets_activity_details_edited', [
                                'actor' => $actor]), $date, false);
                    }
                }
                $oldAssigneeId = (int)($before['رقم المسؤول'] ?? $before['assigned_to'] ?? 0);
                $newAssigneeId = (int)($after['رقم المسؤول'] ?? $after['assigned_to'] ?? 0);
                if ($oldAssigneeId !== $newAssigneeId) {
                    $matched = $findUpdate($action, static fn($u) =>
                        (int)($u->old_assignee_id ?? 0) === $oldAssigneeId
                        && (int)($u->new_assignee_id ?? 0) === $newAssigneeId);
                    if ($matched === null) {
                        if ($newAssigneeId > 0) {
                            $add('bi-person-check', t($oldAssigneeId > 0
                                ? 'tickets_activity_reassigned' : 'tickets_activity_assigned', [
                                'actor' => $actor, 'name' => $nameForId($newAssigneeId),
                            ]), $date, false);
                        } else {
                            $add('bi-person-slash', t('tickets_activity_unassigned', [
                                'actor' => $actor, 'name' => $nameForId($oldAssigneeId),
                            ]), $date, false);
                        }
                    }
                }
                continue;
            }

            if (preg_match('/^(?:تصعيد|إحالة) البلاغ (?:لقسم|إلى قسم) \(([^)]+)\)/u', $note, $m)) {
                // التحويل الثاني أيضاً: إن طُوبق بتحديثه فحدثه مرّ فوق
                if (!isset($claimedEscalateActions[(int)($action->id ?? 0)])) {
                    $deptCode = trim($m[1]);
                    $add('bi-arrow-up-right-circle', t('tickets_activity_escalated_to', [
                        'actor' => $actor,
                        'department' => function_exists('ticketDepartmentLabel')
                            ? ticketDepartmentLabel($deptCode) : $deptCode,
                    ]), $date, false);
                }
                continue;
            }

            if (preg_match('/^(?:خلص المكان|تم إنجاز المكان):\s*(.+)$/u', $note, $m)
                || preg_match('/^(?:رجع المكان للي لسا ما خلص|أُعيد المكان إلى قائمة غير المنجزة):\s*(.+)$/u', $note, $m)) {
                $placeDone = str_starts_with($note, 'خلص المكان') || str_starts_with($note, 'تم إنجاز المكان');
                $matched = $findUpdate($action, static fn($u) =>
                    trim((string)($u->comment ?? '')) === $note);
                if ($matched === null) {
                    $add($placeDone ? 'bi-geo-alt-fill' : 'bi-geo-alt',
                        t($placeDone ? 'tickets_activity_place_done' : 'tickets_activity_place_pending', [
                            'actor' => $actor, 'place' => trim($m[1]),
                        ]), $date, false);
                }
                continue;
            }

            if ($isInternalAction
                || str_starts_with($note, 'تحديث ظاهر للمبلّغ')
                || str_starts_with($note, 'تحديث البلاغ')) {
                // نص/وجود التعليق الداخلي للطاقم بس؛ حدثه مرّ فوق
                if ($isInternalAction && !$canInternal) continue;
                $matched = $findUpdate($action, static fn($u) =>
                    trim((string)($u->comment ?? '')) !== '');
                if ($matched === null) {
                    $add($isInternalAction ? 'bi-lock-fill' : 'bi-chat-left-text',
                        t($isInternalAction ? 'tickets_activity_internal_comment' : 'tickets_activity_comment', [
                            'actor' => $actor,
                        ]), $date, $isInternalAction);
                }
                continue;
            }

            if ($isInternalAction && !$canInternal) continue;
            if (mb_strtolower(trim((string)($action->action_type ?? ''))) === 'create') {
                continue;
            }

            // أي حركة ثانية مسجلة على البلاغ: جملة عامة بدون نص الملاحظة الخام
            $add('bi-pencil', t('tickets_activity_updated', ['actor' => $actor]),
                $date, $isInternalAction);
        }

        usort($entries, static function (array $a, array $b): int {
            if ($a['ts'] !== $b['ts']) return $b['ts'] <=> $a['ts'];
            return $b['seq'] <=> $a['seq'];
        });

        return [
            'entries' => $entries,
            'comments_count' => $commentsCount,
            'attachments_count' => count($attachments),
        ];
    }

    private function normalizeDepartment(string $code): ?string
    {
        $departments = function_exists('ticketDepartments') ? ticketDepartments() : [];
        foreach ($departments as $dept) {
            if (mb_strtolower((string)$dept['code']) === mb_strtolower(trim($code))) {
                return (string)$dept['code'];
            }
        }
        // نموذج قديم أرسل قسماً ملغياً: يُرحَّل لقسمه الجديد لا لأول قسم
        return trim($code) !== '' && function_exists('mapTicketDepartmentCode')
            ? mapTicketDepartmentCode($code) : null;
    }

    private function firstDepartmentCode(): string
    {
        $departments = function_exists('ticketDepartments') ? ticketDepartments() : [];
        return (string)($departments[0]['code'] ?? 'classrooms');
    }

    /** قسم مسؤول قسم لا يتحول لقسم آخر عند الإنشاء أو التصعيد. */
    private function sanitizeDepartmentForSection(?string $code): string
    {
        $section = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
        $code = $code !== null && trim($code) !== '' ? trim($code) : $this->firstDepartmentCode();
        if ($section === null) {
            return $code;
        }
        $codeSection = function_exists('departmentScopeDepartmentSection')
            ? departmentScopeDepartmentSection($code) : null;
        if ($codeSection === null || $codeSection === $section) {
            return $code;
        }
        foreach ((function_exists('ticketDepartments') ? ticketDepartments() : []) as $dept) {
            $candidate = (string)($dept['code'] ?? '');
            if ($candidate !== ''
                && departmentScopeDepartmentSection($candidate) === $section) {
                return $candidate;
            }
        }
        foreach ((function_exists('ticketDepartments') ? ticketDepartments() : []) as $dept) {
            $candidate = (string)($dept['code'] ?? '');
            if ($candidate !== ''
                && departmentScopeDepartmentSection($candidate) === null) {
                return $candidate;
            }
        }
        return $section;
    }

    private function userDepartmentSection(int $userId): ?string
    {
        if ($userId <= 0 || !method_exists($this->userModel, 'getUserById')) {
            return null;
        }
        try {
            $user = $this->userModel->getUserById($userId);
        } catch (Throwable $e) {
            return null;
        }
        $role = mb_strtolower(trim((string)($user->role ?? '')));
        return match ($role) {
            'classrooms_manager' => 'classrooms',
            'labs_manager' => 'labs',
            'warehouses_offices_manager' => 'warehouses_offices',
            default => null,
        };
    }

    /** لا تُسند تذكرة قسم لمسؤول القسم الآخر؛ العامة يجوز إسنادها له. */
    private function assigneeCanAccessSections(int $userId, array $sections): bool
    {
        $assigneeSection = $this->userDepartmentSection($userId);
        return $assigneeSection === null
            || $sections === []
            || $sections === [$assigneeSection];
    }


    /** المعامل والقاعات والمستودعات/المكاتب المتاحة للمنتقي (بنطاق المواقع مثل صفحاتها) */
    private function getPlacesForForm(): array
    {
        $labs = []; $rooms = []; $warehousesOffices = [];
        // كل قسم يظهر بمنتقي التذكرة بصلاحية عرضه بس:
        // مسؤول القاعات ما يشوف المعامل، ومسؤول المعامل ما يشوف القاعات
        if (!function_exists('can') || can('labs.view')) {
            try {
                if (!class_exists('Lab') && defined('APPROOT')) require_once APPROOT . '/models/Lab.php';
                if (class_exists('Lab')) { $labModel = new Lab(); $labs = $labModel->getAll('', '', $labModel->allowedLocationIdsForCurrentUser()); }
            } catch (Throwable $e) { error_log('[Tickets labs] ' . $e->getMessage()); }
        }
        $canRooms = !function_exists('can') || can('classrooms.view');
        $canWo = !function_exists('can') || can('warehouses_offices.view');
        if (!$canRooms && !$canWo) {
            return ['labs' => $labs ?: [], 'classrooms' => [], 'warehouses_offices' => []];
        }
        try {
            if (!class_exists('Classroom') && defined('APPROOT')) require_once APPROOT . '/models/Classroom.php';
            if (class_exists('Classroom')) {
                $allowed = null;
                $scope = null;
                if (class_exists('RolePermission') && !(function_exists('isSuperAdmin') && isSuperAdmin())) {
                    $role = function_exists('normalizedUserRole') ? normalizedUserRole()
                        : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user'));
                    $scope = (new RolePermission())->getRoleScope((string)$role);
                }
                if (is_array($scope) && ($scope['mode'] ?? 'all') === 'locations') {
                    $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
                    if (is_array($allowed) && $allowed !== []) {
                        $extra = (new Classroom())->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
                        $allowed = array_values(array_unique(array_merge(array_map('intval', $allowed), $extra)));
                    }
                }
                $classroomModel = new Classroom();
                if ($canRooms) {
                    $rooms = $classroomModel->getAll('', '', $allowed);
                }
                if ($canWo) {
                    $warehousesOffices = $classroomModel->getAll('', '', $allowed,
                        ['warehouse', 'office']);
                }
            }
        } catch (Throwable $e) { error_log('[Tickets classrooms] ' . $e->getMessage()); }
        return ['labs' => $labs ?: [], 'classrooms' => $rooms ?: [],
                'warehouses_offices' => $warehousesOffices ?: []];
    }

    /**
     * التحقق أن المكان المختار موجود فعلاً ضمن المتاح؛
     * يرجع [labId, classroomId, warehouseOfficePlace|null, error]
     * والمستودع/المكتب بلا classroom_id (يبقى NULL).
     */
    private function resolvePlace(string $placeType, int $labId, int $classroomId, array $places, int $warehouseOfficeId = 0): array
    {
        if ($placeType === 'lab' || ($placeType === '' && $labId > 0)) {
            foreach ($places['labs'] as $lab) if ((int)$lab->id === $labId) return [$labId, null, null, ''];
            return [null, null, null, t('msg_ticket_place_invalid')];
        }
        if ($placeType === 'classroom' || ($placeType === '' && $classroomId > 0)) {
            foreach ($places['classrooms'] as $room) if ((int)$room->id === $classroomId) return [null, $classroomId, null, ''];
            return [null, null, null, t('msg_ticket_place_invalid')];
        }
        if (in_array($placeType, ['warehouse', 'office', 'warehouses_offices'], true)
            || ($placeType === '' && $warehouseOfficeId > 0)) {
            foreach (($places['warehouses_offices'] ?? []) as $place) {
                if ((int)$place->id === $warehouseOfficeId) {
                    $type = (string)($place->place_type ?? '');
                    if (in_array($type, ['warehouse', 'office'], true)) {
                        return [null, null, ['type' => $type, 'id' => $warehouseOfficeId], ''];
                    }
                }
            }
            return [null, null, null, t('msg_ticket_place_invalid')];
        }
        return [null, null, null, ''];
    }

    /**
     * التحقق من عدة أماكن مختارة (معامل وقاعات ومستودعات/مكاتب معاً)
     * مقابل المتاح ضمن النطاق. يرجع
     * [places, labIds, classroomIds, warehouseOfficeIds, error]
     * — أي مكان غير موجود/خارج النطاق = خطأ. نوع المستودع/المكتب
     * يؤخذ من الصف نفسه، لا من الطلب.
     */
    private function resolvePlaces(array $labIds, array $classroomIds, array $places, array $warehouseOfficeIds = []): array
    {
        $labIds = array_values(array_unique(array_filter(array_map('intval', $labIds), fn($v) => $v > 0)));
        $classroomIds = array_values(array_unique(array_filter(array_map('intval', $classroomIds), fn($v) => $v > 0)));
        $warehouseOfficeIds = array_values(array_unique(array_filter(array_map('intval', $warehouseOfficeIds), fn($v) => $v > 0)));
        if (count($labIds) + count($classroomIds) + count($warehouseOfficeIds) > 200) {
            return [[], $labIds, $classroomIds, $warehouseOfficeIds, t('msg_ticket_place_invalid')];
        }
        $validLabs = array_map(fn($l) => (int)$l->id, $places['labs']);
        $validRooms = array_map(fn($r) => (int)$r->id, $places['classrooms']);
        $woTypeById = [];
        foreach (($places['warehouses_offices'] ?? []) as $place) {
            $type = (string)($place->place_type ?? '');
            if (in_array($type, ['warehouse', 'office'], true)) {
                $woTypeById[(int)$place->id] = $type;
            }
        }
        foreach ($labIds as $id) {
            if (!in_array($id, $validLabs, true)) return [[], $labIds, $classroomIds, $warehouseOfficeIds, t('msg_ticket_place_invalid')];
        }
        foreach ($classroomIds as $id) {
            if (!in_array($id, $validRooms, true)) return [[], $labIds, $classroomIds, $warehouseOfficeIds, t('msg_ticket_place_invalid')];
        }
        foreach ($warehouseOfficeIds as $id) {
            if (!isset($woTypeById[$id])) return [[], $labIds, $classroomIds, $warehouseOfficeIds, t('msg_ticket_place_invalid')];
        }
        $out = [];
        foreach ($labIds as $id) $out[] = ['type' => 'lab', 'id' => $id];
        foreach ($classroomIds as $id) $out[] = ['type' => 'classroom', 'id' => $id];
        foreach ($warehouseOfficeIds as $id) $out[] = ['type' => $woTypeById[$id], 'id' => $id];
        return [$out, $labIds, $classroomIds, $warehouseOfficeIds, ''];
    }

    /** من يقدر يعلّم مكاناً كمنجز/قيد الانتظار (بعد التأكد من رؤية التذكرة) */
    private function canToggleTicketPlace($ticket): bool
    {
        if (!$ticket) return false;
        // الطاقم/المحرر (tickets.edit) والمسند له فقط: مقدم البلاغ
        // أو المطلوب له من غير الطاقم ما يعلّم مكاناً منجزاً
        if ($this->isTicketStaff($ticket)) return true;
        $me = (int)($_SESSION['user_id'] ?? 0);
        return $me > 0
            && (int)($ticket->assigned_to ?? 0) === $me
            && (int)($ticket->created_by ?? 0) !== $me
            && (int)($ticket->requested_for_user_id ?? 0) !== $me
            && !(function_exists('isLecturer') && isLecturer());
    }

    /** تحويل قيم php.ini مثل 2M / 512K إلى بايت (0 أو -1 = بلا حد عملياً) */
    private function ticketIniBytes(string $name): int
    {
        $raw = trim((string)ini_get($name));
        if ($raw === '' || $raw === '-1' || $raw === '0') return 0;
        $unit = strtolower(substr($raw, -1));
        $multiplier = ['k' => 1024, 'm' => 1024 ** 2, 'g' => 1024 ** 3][$unit] ?? 1;
        return max(0, (int)round((float)$raw * $multiplier));
    }

    private function ticketFormatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            $mb = $bytes / (1024 * 1024);
            return rtrim(rtrim(number_format($mb, 1, '.', ''), '0'), '.') . ' MB';
        }
        return max(1, (int)round($bytes / 1024)) . ' KB';
    }

    /**
     * حدود رفع صور التذاكر الفعلية: حد التطبيق 5MB للصورة و10 صور،
     * مقيداً بحدود الخادم (upload_max_filesize / post_max_size / max_file_uploads)
     * حتى يتحقق المتصفح قبل الإرسال ولا يضيع الطلب كاملاً.
     */
    private function ticketUploadLimits(): array
    {
        $appMaxFile = 5 * 1024 * 1024;
        $iniMaxFile = $this->ticketIniBytes('upload_max_filesize');
        $maxFile = $iniMaxFile > 0 ? min($appMaxFile, $iniMaxFile) : $appMaxFile;
        $postMax = $this->ticketIniBytes('post_max_size');
        // هامش لحقول النموذج وحدود multipart حتى لا يصل الطلب لحد post_max
        $maxTotal = $postMax > 0 ? max(1, $postMax - 256 * 1024) : 0;
        $maxFileUploads = (int)ini_get('max_file_uploads');
        return [
            'max_file_bytes' => $maxFile,
            'max_file_label' => $this->ticketFormatBytes($maxFile),
            'post_max_bytes' => $postMax,
            'post_max_label' => $postMax > 0 ? $this->ticketFormatBytes($postMax) : '',
            'max_total_photo_bytes' => $maxTotal,
            'max_total_label' => $maxTotal > 0 ? $this->ticketFormatBytes($maxTotal) : $this->ticketFormatBytes($appMaxFile * 10),
            'max_photos' => $maxFileUploads > 0 ? min(10, $maxFileUploads) : 10,
            'max_file_uploads' => $maxFileUploads > 0 ? $maxFileUploads : 0,
        ];
    }

    /** تحقق صور الإنشاء قبل الحفظ: JPG/PNG/WebP ضمن حدود التطبيق والخادم */
    private function validateTicketPhotos(): string
    {
        if (empty($_FILES['files']) || !is_array($_FILES['files']['name'] ?? null)) return '';
        $limits = $this->ticketUploadLimits();
        $files = $_FILES['files'];
        $entries = [];
        foreach ($files['name'] as $i => $name) {
            $err = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $clean = basename((string)$name);
            $entries[] = [$i, $clean !== '' ? $clean : ('#' . ((int)$i + 1)), $err];
        }
        if (count($entries) > $limits['max_photos']) {
            return t('msg_ticket_photos_too_many_limit', ['count' => $limits['max_photos']]);
        }
        $total = 0;
        $largestName = '';
        $largestSize = -1;
        foreach ($entries as [$i, $name, $err]) {
            $size = (int)($files['size'][$i] ?? 0);
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || $size > $limits['max_file_bytes']) {
                return t('msg_ticket_photo_too_big_limit', ['file' => $name, 'limit' => $limits['max_file_label']]);
            }
            if ($err !== UPLOAD_ERR_OK) {
                // PARTIAL / NO_TMP_DIR / CANT_WRITE / EXTENSION وغيرها
                return t('msg_ticket_photo_upload_failed', ['file' => $name]);
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $info = @getimagesize((string)($files['tmp_name'][$i] ?? ''));
            $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
            if (!in_array($ext, ['jpg','jpeg','png','webp'], true) || !in_array($mime, ['image/jpeg','image/png','image/webp'], true)) {
                return t('msg_ticket_photo_invalid', ['file' => $name]);
            }
            $total += $size;
            if ($size > $largestSize) {
                $largestSize = $size;
                $largestName = $name;
            }
        }
        if ($limits['max_total_photo_bytes'] > 0 && $total > $limits['max_total_photo_bytes']) {
            return t('msg_ticket_photos_total_too_big', ['file' => $largestName, 'limit' => $limits['max_total_label']]);
        }
        return '';
    }

    /**
     * تحقق مرفقات المحادثة/الشريط الجانبي قبل أي حفظ: صور وPDF
     * وWord وExcel وZIP وTXT ضمن حدود التطبيق والخادم (عدد/حجم
     * ملف/مجموع)، والنوع الفعلي يُفحص عند الحفظ في saveTicketFiles.
     */
    private function validateTicketFiles(): string
    {
        if (empty($_FILES['files']) || !is_array($_FILES['files']['name'] ?? null)) return '';
        $limits = $this->ticketUploadLimits();
        $files = $_FILES['files'];
        $allowed = ['jpg','jpeg','png','webp','pdf','doc','docx','xls','xlsx','txt','zip'];
        $entries = [];
        foreach ($files['name'] as $i => $name) {
            $err = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $clean = basename((string)$name);
            $entries[] = [$i, $clean !== '' ? $clean : ('#' . ((int)$i + 1)), $err];
        }
        if (count($entries) > $limits['max_photos']) {
            return t('msg_ticket_files_too_many', ['count' => $limits['max_photos']]);
        }
        $total = 0;
        $largestName = '';
        $largestSize = -1;
        foreach ($entries as [$i, $name, $err]) {
            $size = (int)($files['size'][$i] ?? 0);
            if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE
                || $size > $limits['max_file_bytes']) {
                return t('msg_ticket_file_too_big', [
                    'file' => $name, 'limit' => $limits['max_file_label']]);
            }
            if ($err !== UPLOAD_ERR_OK) {
                return t('msg_ticket_file_upload_failed', ['file' => $name]);
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowed, true)) {
                return t('msg_ticket_file_invalid', ['file' => $name]);
            }
            // نوع المحتوى الفعلي قبل إنشاء التعليق، فلا يبقى
            // تحديث فارغ لو رُفضت كل الملفات عند الحفظ
            $tmpPath = (string)($files['tmp_name'][$i] ?? '');
            $mimeMap = [
                'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
                'png' => ['image/png'], 'webp' => ['image/webp'],
                'pdf' => ['application/pdf'],
                'txt' => ['text/plain', 'inode/x-empty'],
                'zip' => ['application/zip', 'application/x-zip-compressed'],
                'doc' => ['application/msword', 'application/octet-stream'],
                'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
                'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
                'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
            ];
            $mime = '';
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $info = @getimagesize($tmpPath);
                $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
            } elseif (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
                if ($finfo) finfo_close($finfo);
            }
            if ($mime !== '' && !in_array($mime, $mimeMap[$ext] ?? [], true)) {
                return t('msg_ticket_file_invalid', ['file' => $name]);
            }
            $total += $size;
            if ($size > $largestSize) {
                $largestSize = $size;
                $largestName = $name;
            }
        }
        if ($limits['max_total_photo_bytes'] > 0
            && $total > $limits['max_total_photo_bytes']) {
            return t('msg_ticket_files_total_too_big', [
                'file' => $largestName, 'limit' => $limits['max_total_label']]);
        }
        return '';
    }

    /** هل وصلت ملفات فعلاً بطلب الرفع الحالي؟ */
    private function hasPostedTicketFiles(): bool
    {
        if (empty($_FILES['files']) || !is_array($_FILES['files']['name'] ?? null)) {
            return false;
        }
        foreach ($_FILES['files']['name'] as $i => $name) {
            if ((int)($_FILES['files']['error'][$i] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_NO_FILE && trim((string)$name) !== '') {
                return true;
            }
        }
        return false;
    }

    /**
     * حفظ مرفقات تذكرة خارج public (storage/tickets) وتقديمها عبر tickets/attachment.
     * يرجع ['saved' => n, 'failed' => [أسماء الملفات الفاشلة]] — لا فشل صامت.
     */
    private function saveTicketFiles(int $ticketId, bool $imagesOnly = false, bool $isInternal = false, int $updateId = 0): array
    {
        $result = ['saved' => 0, 'failed' => []];
        if (empty($_FILES['files']) || !is_array($_FILES['files']['name'] ?? null)) return $result;
        $allowed = $imagesOnly ? ['jpg','jpeg','png','webp'] : ['jpg','jpeg','png','webp','pdf','doc','docx','xls','xlsx','txt','zip'];
        $root = defined('APPROOT') ? dirname(APPROOT) : dirname(__DIR__, 2);
        $baseDir = $root . '/storage/tickets/';
        $uploadDir = $baseDir . 'ticket_' . $ticketId . '/';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
        // حماية مجلد التخزين نفسه لو أُنشئ حديثاً على الخادم
        if (is_dir($baseDir)) {
            if (!is_file($baseDir . '.htaccess')) @file_put_contents($baseDir . '.htaccess', "Require all denied\n");
            if (!is_file($baseDir . 'index.html')) @file_put_contents($baseDir . 'index.html', '');
        }
        $files = $_FILES['files'];
        $limits = $this->ticketUploadLimits();
        // نوع المحتوى الفعلي لكل امتداد مسموح (SVG/HTML/PHP برا القائمة أصلاً)
        $mimeMap = [
            'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'],
            'png' => ['image/png'], 'webp' => ['image/webp'],
            'pdf' => ['application/pdf'],
            'txt' => ['text/plain', 'inode/x-empty'],
            'zip' => ['application/zip', 'application/x-zip-compressed'],
            'doc' => ['application/msword', 'application/octet-stream'],
            'xls' => ['application/vnd.ms-excel', 'application/octet-stream'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
        ];
        $seen = 0;
        foreach ($files['name'] as $i => $originalName) {
            $err = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $name = basename((string)$originalName);
            if ($name === '') $name = '#' . ((int)$i + 1);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $tmpPath = (string)($files['tmp_name'][$i] ?? '');
            $size = (int)($files['size'][$i] ?? 0);
            $seen++;
            if ($seen > $limits['max_photos'] || $size > $limits['max_file_bytes']
                || $err !== UPLOAD_ERR_OK || !in_array($ext, $allowed, true)
                || $tmpPath === '' || !is_uploaded_file($tmpPath) || !is_dir($uploadDir)) {
                $result['failed'][] = $name;
                continue;
            }
            $mime = '';
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                $info = @getimagesize($tmpPath);
                $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
            } elseif (function_exists('finfo_open')) {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $finfo ? (string)finfo_file($finfo, $tmpPath) : '';
                if ($finfo) finfo_close($finfo);
            }
            if ($mime !== '' && !in_array($mime, $mimeMap[$ext] ?? [], true)) {
                $result['failed'][] = $name;
                continue;
            }
            $newName = 'file_' . time() . '_' . $i . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            if (!@move_uploaded_file((string)($files['tmp_name'][$i] ?? ''), $uploadDir . $newName)) {
                $result['failed'][] = $name;
                continue;
            }
            $stored = method_exists($this->ticketModel, 'addAttachment') && $this->ticketModel->addAttachment([
                'ticket_id' => $ticketId,
                'file_path' => 'storage/tickets/ticket_' . $ticketId . '/' . $newName,
                'original_name' => (string)$originalName,
                'uploaded_by' => (int)($_SESSION['user_id'] ?? 0),
                'is_internal' => $isInternal ? 1 : 0,
                'update_id' => $updateId > 0 ? $updateId : null,
            ]);
            if (!$stored) {
                @unlink($uploadDir . $newName);
                $result['failed'][] = $name;
                continue;
            }
            $result['saved']++;
        }
        return $result;
    }

    // ---------------- Actions ----------------

    /** فلاتر قائمة البلاغات من GET — نفسها للقائمة وطباعة الكل */
    private function ticketListFilters(): array
    {
        $filters = [
            'q'           => trim((string)($_GET['q'] ?? '')),
            'status'      => trim((string)($_GET['status'] ?? '')),
            'priority'    => trim((string)($_GET['priority'] ?? '')),
            'team'        => trim((string)($_GET['team'] ?? '')),
            'assigned_to' => (int)($_GET['assigned_to'] ?? 0),
            'lab_id'      => (int)($_GET['lab_id'] ?? 0),
            'classroom_id'=> (int)($_GET['classroom_id'] ?? 0),
            'warehouse_office_id' => (int)($_GET['warehouse_office_id'] ?? 0),
            'place_type'  => in_array(($_GET['place_type'] ?? ''), ['lab','classroom','warehouse','office','warehouses_offices','general'], true) ? (string)$_GET['place_type'] : '',
            'followup'    => (($_GET['followup'] ?? '') === '1') ? 1 : 0,
            'urgent'      => in_array(($_GET['urgent'] ?? ''), ['critical', 'overdue', 'unassigned'], true)
                ? (string)$_GET['urgent'] : '',
            'source'      => (($_GET['source'] ?? '') === 'qr') ? 'qr' : '',
            'campus'      => mb_substr(trim((string)($_GET['campus'] ?? '')), 0, 190),
            'building'    => mb_substr(trim((string)($_GET['building'] ?? '')), 0, 190),
            'date_from'   => trim((string)($_GET['date_from'] ?? '')),
            'date_to'     => trim((string)($_GET['date_to'] ?? '')),
            'repeat'      => (($_GET['repeat'] ?? '') === '1') ? 1 : 0,
            'overdue'     => (($_GET['overdue'] ?? '') === '1') ? 1 : 0,
        ];
        // تاريخ غير صالح يُتجاهل بدل ما يفرّغ القائمة بخطأ صامت
        foreach (['date_from', 'date_to'] as $dateKey) {
            $value = $filters[$dateKey];
            if ($value !== '' && (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1
                || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]))) {
                $filters[$dateKey] = '';
            }
        }
        // أولوية عربية قديمة بالرابط تتحول لصيغتها الرسمية حتى
        // تظهر مختارة بالقائمة وتطابق الصيغ المخزنة كلها
        if ($filters['priority'] !== '' && class_exists('Ticket')) {
            $filters['priority'] = Ticket::normalizePriority($filters['priority'])
                ?? $filters['priority'];
        }
        // فلتر الحالة بحالات العرض الست: رابط قديم بحالة مخزنة/
        // عربية يتحول لمفتاح العرض (Resolved=closed وهكذا)
        if ($filters['status'] !== '') {
            $filters['status'] = class_exists('Ticket')
                ? (Ticket::normalizeDisplayStatus($filters['status']) ?? '')
                : ($this->normalizeTicketStatus($filters['status']) ?? '');
        }
        return $filters;
    }

    /**
     * تجهيز صفوف القائمة للعرض/الطباعة: رقم البلاغ، الأماكن،
     * إخفاء تواصل المبلّغ عن غير الطاقم، وتوحيد الحالة.
     */
    private function decorateTicketListRows(array $tickets): array
    {
        foreach ($tickets as $t) {
            if (!isset($t->ticket_no) || $t->ticket_no === null || $t->ticket_no === '') {
                $id = isset($t->id) ? (int)$t->id : 0;
                $t->ticket_no = $id > 0 ? ('TCK-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT)) : '-';
            }
            if (!isset($t->updated_at) || $t->updated_at === null || $t->updated_at === '') {
                $t->updated_at = $t->created_at ?? '';
            }
        }
        if (method_exists($this->ticketModel, 'attachPlaces')) {
            $tickets = $this->ticketModel->attachPlaces($tickets);
        }
        foreach ($tickets as $t) {
            // غير الطاقم: لا بريد/جوال بالاسم أو الوصف أو التواصل
            $this->hideReporterContactForNonStaff($t, $this->isTicketStaff($t));
            $this->maskAssigneeName($t);
            $t->reporter_phone = '';
            $canonicalStatus = $this->normalizeTicketStatus($t->status ?? '');
            if ($canonicalStatus !== null) $t->status = $canonicalStatus;
            // حالة العرض الست وشارة الإحالة لمرحلة القائمة
            $t->display_status_key = class_exists('Ticket')
                ? Ticket::displayStatusKey($t) : 'open';
            $t->escalated_badge = class_exists('Ticket')
                ? Ticket::isEscalatedBadge($t) : false;
            $t->age_seconds = class_exists('Ticket')
                ? Ticket::ageSeconds($t) : null;
            $t->is_repeat_fault = false;
        }
        // شارة العطل المتكرر بنفس تعريف الفلتر (RepeatFault)
        try {
            if (!class_exists('RepeatFault') && defined('APPROOT')
                && is_file(APPROOT . '/models/RepeatFault.php')) {
                require_once APPROOT . '/models/RepeatFault.php';
            }
            if (class_exists('RepeatFault') && $tickets !== []) {
                $repeatMap = (new RepeatFault())->mapForTickets(
                    array_map(fn($row) => (int)($row->id ?? 0), $tickets)
                );
                foreach ($tickets as $t) {
                    $t->is_repeat_fault = !empty($repeatMap[(int)($t->id ?? 0)]);
                }
            }
        } catch (Throwable $e) {
        }
        return $tickets;
    }

    public function index()
    {
        $filters = $this->ticketListFilters();

        // فلتر القسم: الخمسة فقط، والقديم يدخل تحت قسمه الجديد بالفلترة
        $teams = function_exists('ticketDepartments')
            ? array_map(fn($d) => (string)$d['code'], ticketDepartments()) : [];

        $usersForFilter = $this->getUsersForForm();

        $page    = max(1, (int)($_GET['p'] ?? 1));
        $perPage = 15;

        // موديل Ticket يطبّق نطاق المواقع والصلاحيات تلقائياً (all / locations / own)
        $total = method_exists($this->ticketModel, 'countSearchAll')
            ? $this->ticketModel->countSearchAll($filters)
            : 0;

        // نثبّت رقم الصفحة قبل الجلب، عشان ?p=999 ما يجيب قائمة فاضية
        $pages = max(1, (int)ceil($total / $perPage));
        if ($total > 0 && $page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $perPage;

        $tickets = method_exists($this->ticketModel, 'searchAllPaged')
            ? $this->ticketModel->searchAllPaged($filters, $perPage, $offset)
            : $this->ticketModel->getAll();

        if ($total <= 0 && is_array($tickets)) {
            $total = count($tickets);
        }

        // رقم البلاغ/الأماكن/إخفاء تواصل المبلّغ/توحيد الحالة
        if (is_array($tickets)) {
            $tickets = $this->decorateTicketListRows($tickets);
        }

        $pages = max(1, (int)ceil($total / $perPage));

        // واتساب سريع بالبطاقات للطاقم بس: أرقام المسؤولين ما توصل
        // أصلًا للمحاضر ولا لمنشئ البلاغ من غير الطاقم.
        $me = (int)($_SESSION['user_id'] ?? 0);
        $isStaff = $this->isTicketStaff();
        $assigneePhones = [];
        if (is_array($tickets)) {
            foreach ($tickets as $t) {
                $assigneeId = (int)($t->assigned_to ?? 0);
                if ($isStaff && $assigneeId > 0 && $assigneeId !== $me
                    && !array_key_exists($assigneeId, $assigneePhones)) {
                    try {
                        $assigneeUser = $this->userModel->getUserById($assigneeId);
                        $assigneePhones[$assigneeId] = (string)($assigneeUser->phone ?? '');
                    } catch (Throwable $e) {
                        $assigneePhones[$assigneeId] = '';
                    }
                }
            }
        }

        $repeatFaultMap = [];
        if (is_array($tickets)) {
            foreach ($tickets as $t) {
                if (!empty($t->is_repeat_fault)) {
                    $repeatFaultMap[(int)$t->id] = true;
                }
            }
        }
        $places = $this->getPlacesForForm();
        // خيارات الفرع/المبنى من الأماكن المتاحة للمستخدم نفسه
        // (نفس نطاق منتقي الأماكن) فلا تتسرب أسماء خارج نطاقه
        $campusOptions = [];
        $buildingOptions = [];
        foreach (array_merge($places['labs'], $places['classrooms'],
                $places['warehouses_offices'] ?? []) as $place) {
            $campus = trim((string)($place->campus ?? ''));
            if ($campus !== '') $campusOptions[$campus] = true;
            $building = trim((string)($place->building ?? ''));
            if ($building === '' && class_exists('Location')) {
                [$building] = Location::parseBuildingPrefix((string)($place->name ?? ''));
            }
            if ($building !== '') $buildingOptions[$building] = true;
        }
        $campusOptions = array_keys($campusOptions);
        $buildingOptions = array_keys($buildingOptions);
        sort($campusOptions);
        sort($buildingOptions);
        $clearDraft = !empty($_SESSION['ticket_draft_clear']);
        unset($_SESSION['ticket_draft_clear']);
        $this->view('tickets/index', [
            'labs'       => $places['labs'],
            'classrooms' => $places['classrooms'],
            'warehouses_offices' => $places['warehouses_offices'] ?? [],
            'clear_draft'=> $clearDraft,
            'tickets'    => $tickets,
            'filters'    => $filters,
            'followup_days'  => function_exists('followupAlertDays') ? followupAlertDays() : 3,
            'followup_count' => method_exists($this->ticketModel, 'countFollowupTickets')
                ? $this->ticketModel->countFollowupTickets($filters) : 0,
            'performance' => method_exists($this->ticketModel, 'performanceComparison')
                ? $this->ticketModel->performanceComparison(
                    (($_GET['perf'] ?? '') === '7') ? 7 : 30)
                : null,
            'status_counts' => method_exists($this->ticketModel, 'displayStatusCounts')
                ? $this->ticketModel->displayStatusCounts($filters)
                : [],
            'display_statuses' => class_exists('Ticket')
                ? Ticket::displayStatusDefinitions() : [],
            'urgent_counts' => method_exists($this->ticketModel, 'urgentCounts')
                ? $this->ticketModel->urgentCounts($filters)
                : ['critical' => 0, 'overdue' => 0, 'unassigned' => 0],
            'teams'      => $teams,
            'users'      => $usersForFilter,
            'whatsapp_staff'  => $isStaff,
            'repeat_fault_map' => $repeatFaultMap,
            // العدد الكلي بنطاق المستخدم بلا فلاتر، وإحصائيات
            // الحالات من status_counts بنفس العزل والفلاتر
            'total_scope' => method_exists($this->ticketModel, 'countSearchAll')
                ? $this->ticketModel->countSearchAll([]) : $total,
            'campus_options' => $campusOptions,
            'building_options' => $buildingOptions,
            'assignee_phones' => $assigneePhones,
            'pagination' => [
                'page'    => $page,
                'perPage' => $perPage,
                'total'   => $total,
                'pages'   => $pages,
            ],
        ]);
    }

    /**
     * طباعة كشف البلاغات: كل الصفوف المطابقة لفلاتر القائمة الحالية
     * (مو صفحة الـ15 الحالية)، بنفس نطاق الصلاحيات/الأقسام اللي
     * يطبّقه موديل Ticket على القائمة، وبدون أرقام تواصل.
     * طباعة بلاغ واحد الورقية تبقى tickets/print.
     */
    public function printList()
    {
        // كشف جماعي بنفس صفوف التصدير: صلاحية التصدير، مو العرض بس.
        // طباعة بلاغ واحد الورقية (printTicket) تبقى بصلاحية العرض.
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'tickets/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.export', 'tickets/index');
        }
        $filters = $this->ticketListFilters();
        $total = method_exists($this->ticketModel, 'countSearchAll')
            ? $this->ticketModel->countSearchAll($filters)
            : 0;
        // سقف طباعة حتى ما تثقل الاستضافة بآلاف الصفوف دفعة وحدة،
        // والكشف نفسه يوضح إنه مقتطع وكم المجموع الكلي
        $cap = 1000;
        $tickets = method_exists($this->ticketModel, 'searchAllPaged')
            ? $this->ticketModel->searchAllPaged($filters, max(1, min($total, $cap)), 0)
            : array_slice((array)$this->ticketModel->getAll(), 0, $cap);
        if (!is_array($tickets)) {
            $tickets = [];
        }
        $tickets = $this->decorateTicketListRows($tickets);
        $this->view('tickets/print_list', [
            'tickets' => $tickets,
            'filters' => $filters,
            'total'   => max($total, count($tickets)),
            'shown'   => count($tickets),
            'cap'     => $cap,
        ]);
    }

    /** مدة عمر البلاغ نصاً (منذ ...) للتصدير، تتوقف عند الإغلاق */
    private function ticketAgeLabel($ticket): string
    {
        $seconds = class_exists('Ticket') ? Ticket::ageSeconds($ticket) : null;
        if ($seconds === null) {
            return '—';
        }
        if ($seconds < 60) {
            $duration = t('tickets_time_under_minute');
        } elseif ($seconds < 3600) {
            $duration = t('tickets_time_minutes', ['count' => max(1, (int)floor($seconds / 60))]);
        } elseif ($seconds < 86400) {
            $duration = t('tickets_time_hours', ['count' => max(1, (int)floor($seconds / 3600))]);
        } else {
            $duration = t('tickets_time_days', ['count' => max(1, (int)floor($seconds / 86400))]);
        }
        return t('tickets_age_since', ['time' => $duration]);
    }

    /**
     * تصدير كشف البلاغات Excel: نفس فلاتر القائمة ونطاق
     * الصلاحيات/الأقسام، بصلاحية reports.export مثل الطباعة.
     * سقف 5000 صف معلن داخل الملف نفسه عند الاقتطاع.
     */
    public function exportList()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'tickets/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.export', 'tickets/index');
        }
        $filters = $this->ticketListFilters();
        $total = method_exists($this->ticketModel, 'countSearchAll')
            ? $this->ticketModel->countSearchAll($filters)
            : 0;
        $cap = 5000;
        $tickets = method_exists($this->ticketModel, 'searchAllPaged')
            ? $this->ticketModel->searchAllPaged($filters, max(1, min($total, $cap)), 0)
            : array_slice((array)$this->ticketModel->getAll(), 0, $cap);
        if (!is_array($tickets)) {
            $tickets = [];
        }
        $tickets = $this->decorateTicketListRows($tickets);
        $shown = count($tickets);
        $total = max($total, $shown);

        $statusLabels = [];
        if (class_exists('Ticket')) {
            foreach (Ticket::displayStatusDefinitions() as $key => $definition) {
                $statusLabels[$key] = t($definition['label_key']);
            }
        }
        $priorityLabels = [
            'Critical' => t('tickets_priority_critical'),
            'High' => t('tickets_priority_high'),
            'Medium' => t('tickets_priority_medium'),
            'Low' => t('tickets_priority_low'),
        ];
        $rows = [
            [t('tickets_index_title')],
            [
                t('reports_issue_date') . ' ' . date('Y-m-d H:i'),
                t('tickets_print_list_count', ['count' => $total]),
            ],
        ];
        if ($total > $shown) {
            $rows[] = [t('tickets_export_capped', ['shown' => $shown, 'total' => $total])];
        }
        $rows[] = [];
        $headerRow = count($rows) + 1;
        $rows[] = [
            t('tickets_col_number'), t('tickets_col_subject'), t('tickets_col_team'),
            t('tickets_col_place'), t('tickets_col_status'), t('tickets_col_priority'),
            t('tickets_col_requester'), t('tickets_col_assignee'),
            t('tickets_created_at'), t('tickets_col_age'), t('tickets_col_last_update'),
            t('repeat_fault_badge'), t('tickets_overdue_badge'),
        ];
        foreach ($tickets as $ticket) {
            $placeLabels = [];
            foreach (is_array($ticket->places ?? null) ? $ticket->places : [] as $place) {
                $label = trim((string)($place->label ?? ''));
                if ($label !== '') $placeLabels[] = $label;
            }
            if ($placeLabels === [] && !empty($ticket->asset_tag)) {
                $placeLabels[] = (string)$ticket->asset_tag;
            }
            $statusLabel = $statusLabels[$ticket->display_status_key ?? 'open']
                ?? (string)($ticket->status ?? '');
            if (!empty($ticket->escalated_badge)) {
                $statusLabel .= ' — ' . t('tickets_status_escalated');
            }
            $priority = class_exists('Ticket')
                ? (Ticket::normalizePriority((string)($ticket->priority ?? '')) ?? '')
                : '';
            $rows[] = [
                (string)($ticket->ticket_no ?? ''),
                renamedTicketSubject((string)($ticket->subject ?? '')),
                function_exists('ticketDepartmentLabel')
                    ? ticketDepartmentLabel((string)($ticket->team ?? ''))
                    : (string)($ticket->team ?? ''),
                implode('، ', $placeLabels),
                $statusLabel,
                $priorityLabels[$priority] ?? (string)($ticket->priority ?? ''),
                (string)($ticket->user_name ?? $ticket->requester_name ?? '—'),
                (string)($ticket->assigned_to_name ?? t('tickets_unassigned')),
                (string)($ticket->created_at ?? ''),
                $this->ticketAgeLabel($ticket),
                (string)($ticket->updated_at ?? ''),
                !empty($ticket->is_repeat_fault) ? t('repeat_fault_badge') : '',
                class_exists('Ticket') && Ticket::isOverdue($ticket)
                    ? t('tickets_overdue_badge') : '',
            ];
        }
        $sheets = [[
            'name' => t('tickets_export_sheet'),
            'rows' => $rows,
            'widths' => [14, 44, 20, 36, 22, 14, 22, 22, 18, 16, 18, 14, 14],
            'header_row' => $headerRow,
        ]];
        if (!class_exists('ExcelExport') && defined('APPROOT')
            && is_file(APPROOT . '/libraries/ExcelExport.php')) {
            require_once APPROOT . '/libraries/ExcelExport.php';
        }
        $rtl = !function_exists('currentLang') || currentLang() === 'ar';
        $xlsx = class_exists('ExcelExport') ? ExcelExport::build($sheets, $rtl) : null;
        if (class_exists('ActionLog')) {
            try {
                ActionLog::record([
                    'module' => 'tickets',
                    'action_type' => 'export',
                    'item_id' => 0,
                    'item_name' => t('tickets_export_sheet'),
                    'note' => t('tickets_export_log', [
                        'format' => $xlsx !== null ? 'XLSX' : 'CSV',
                        'count' => $shown,
                    ]),
                ]);
            } catch (Throwable $e) {
            }
        }
        ExcelExport::send($xlsx, $sheets, 'tickets_' . date('Y-m-d'), $rows);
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
            // تجاوز post_max_size يفرّغ $_POST/$_FILES فيبدو كخطأ CSRF؛
            // نعيد عرض النموذج نفسه والمسودة المحلية تعبّئ الحقول (لا تُحذف).
            $uploadLimits = $this->ticketUploadLimits();
            $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($uploadLimits['post_max_bytes'] > 0 && $contentLength > $uploadLimits['post_max_bytes']
                && empty($_POST) && empty($_FILES)) {
                $places = $this->getPlacesForForm();
                $this->view('tickets/add', [
                    'assets'                => $this->getAssetsForCurrentUser(),
                    'users'                 => $this->getUsersForForm(),
                    'labs'                  => $places['labs'],
                    'classrooms'            => $places['classrooms'],
                    'warehouses_offices'    => $places['warehouses_offices'] ?? [],
                    'team'                  => $this->firstDepartmentCode(),
                    'priority'              => 'Medium',
                    'asset_id'              => 0,
                    'place_type'            => 'general',
                    'lab_id'                => null,
                    'classroom_id'          => null,
                    'places'                => [],
                    'selected_lab_ids'      => [],
                    'selected_classroom_ids'=> [],
                    'selected_warehouse_office_ids' => [],
                    'subject'               => '',
                    'description'           => '',
                    'contact_info'          => '',
                    'requested_for_user_id' => '',
                    'assigned_to'           => '',
                    'subject_err'           => '',
                    'description_err'       => '',
                    'contact_err'           => '',
                    'place_err'             => '',
                    'photo_err'             => t('msg_ticket_post_too_large', ['limit' => $uploadLimits['post_max_label']]),
                    'start_step'            => 3,
                    'prefilled'             => false,
                    'upload_limits'         => $uploadLimits,
                    'ticket_templates'      => $this->ticketTemplates(),
                ]);
                return;
            }

            if (function_exists('verify_csrf')) {
                verify_csrf(url('tickets/index'));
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
                'place_type'            => in_array(($_POST['place_type'] ?? ''), ['lab','classroom','warehouse','office','warehouses_offices','general'], true) ? (string)$_POST['place_type'] : 'general',
                'lab_id'                => !empty($_POST['lab_id']) ? (int)$_POST['lab_id'] : null,
                'classroom_id'          => !empty($_POST['classroom_id']) ? (int)$_POST['classroom_id'] : null,
                'places'                => [],
                'selected_lab_ids'      => [],
                'selected_classroom_ids'=> [],
                'selected_warehouse_office_ids' => [],
                'team'                  => $this->sanitizeDepartmentForSection(
                    $this->normalizeDepartment((string)($_POST['team'] ?? '')) ?? $this->firstDepartmentCode()
                ),
                // أولوية الإنشاء قائمة بيضاء خادمياً: أي صيغة معروفة
                // تُطبَّع لصيغتها الرسمية، والغريبة ترجع لافتراضي آمن
                'priority'              => (class_exists('Ticket')
                    ? Ticket::normalizePriority($_POST['priority'] ?? '') : null) ?? 'Medium',
                'subject'               => renamedTicketSubject(trim((string)($_POST['subject'] ?? ''))),
                'description'           => trim((string)($_POST['description'] ?? '')),
                'contact_info'          => trim((string)($_POST['contact_info'] ?? '')),
                'assets'                => [],
                'users'                 => [],
                'subject_err'           => '',
                'description_err'       => '',
                'contact_err'           => '',
                'place_err'             => '',
                'photo_err'             => '',
            ];
            $places = $this->getPlacesForForm();
            // أماكن متعددة: lab_ids[]/classroom_ids[] مع بديل الحقلين المفردين القدامى
            $postedLabIds = is_array($_POST['lab_ids'] ?? null) ? $_POST['lab_ids']
                : (!empty($_POST['lab_id']) ? [(int)$_POST['lab_id']] : []);
            $postedRoomIds = is_array($_POST['classroom_ids'] ?? null) ? $_POST['classroom_ids']
                : (!empty($_POST['classroom_id']) ? [(int)$_POST['classroom_id']] : []);
            $postedWoIds = is_array($_POST['warehouse_office_ids'] ?? null) ? $_POST['warehouse_office_ids']
                : (!empty($_POST['warehouse_office_id']) ? [(int)$_POST['warehouse_office_id']] : []);
            [$data['places'], $data['selected_lab_ids'], $data['selected_classroom_ids'],
             $data['selected_warehouse_office_ids'], $data['place_err']] =
                $this->resolvePlaces($postedLabIds, $postedRoomIds, $places, $postedWoIds);
            // عمودا التوافق = أول معمل وأول قاعة؛ المستودع/المكتب بلا عمود
            $data['lab_id'] = $data['selected_lab_ids'][0] ?? null;
            $data['classroom_id'] = $data['selected_classroom_ids'][0] ?? null;
            if ($data['places'] === [] && $data['place_err'] === '') {
                $data['place_type'] = 'general';
            } elseif ($data['selected_lab_ids'] !== []) {
                $data['place_type'] = 'lab';
            } elseif ($data['selected_classroom_ids'] !== []) {
                $data['place_type'] = 'classroom';
            } elseif ($data['selected_warehouse_office_ids'] !== []) {
                $firstWoId = (int)$data['selected_warehouse_office_ids'][0];
                $data['place_type'] = 'warehouses_offices';
                foreach (($places['warehouses_offices'] ?? []) as $woRow) {
                    if ((int)$woRow->id === $firstWoId
                        && in_array((string)($woRow->place_type ?? ''), ['warehouse', 'office'], true)) {
                        $data['place_type'] = (string)$woRow->place_type;
                        break;
                    }
                }
            }
            // قسم مخالف للمكان لا يُحفظ: مكانها معمل وقسمها قاعات (أو العكس)
            // يُصحَّح لقسم مكانها حتى تصل لمسؤول قسمها.
            if (function_exists('departmentConsistentTicketTeam')) {
                $placeSections = [];
                if ($data['selected_lab_ids'] !== []) $placeSections[] = 'labs';
                if ($data['selected_classroom_ids'] !== []) $placeSections[] = 'classrooms';
                if ($data['selected_warehouse_office_ids'] !== []) $placeSections[] = 'warehouses_offices';
                $data['team'] = departmentConsistentTicketTeam((string)$data['team'], $placeSections);
            }
            // أماكن مختارة = لا ربط أصل صامت باقٍ من تبويب «عام»
            if ($data['places'] !== []) $data['asset_id'] = null;
            // مسؤول القاعات لا يربط أصلاً من طلب معدل يدوياً.
            if (!function_exists('can') || !can('assets.view')) $data['asset_id'] = null;
            // أصل مرسل يدوياً خارج المنتقي: لازم يوجد وداخل نطاق
            // مواقع/عهدة المستخدم، وإلا يُرفض البلاغ كله برسالة عامة
            // وحدة (ما تفرّق بين غير موجود وخارج النطاق).
            if (!empty($data['asset_id'])
                && !$this->assetLinkableByCurrentUser((int)$data['asset_id'])) {
                $data['asset_id'] = null;
                if ($data['place_err'] === '') {
                    $data['place_err'] = t('msg_ticket_asset_out_of_scope');
                }
            }
            $ticketSections = function_exists('departmentTicketSections')
                ? departmentTicketSections((object)[
                    'places' => $data['places'],
                    'lab_id' => $data['lab_id'],
                    'classroom_id' => $data['classroom_id'],
                    'team' => $data['team'],
                ]) : [];
            if (($data['assigned_to'] && !$this->assigneeCanAccessSections((int)$data['assigned_to'], $ticketSections))
                || ($data['requested_for_user_id']
                    && !$this->assigneeCanAccessSections((int)$data['requested_for_user_id'], $ticketSections))) {
                $data['place_err'] = t('msg_ticket_department_isolation');
            }
            $data['photo_err'] = $this->validateTicketPhotos();

            if ($data['subject'] === '') {
                $data['subject_err'] = t('msg_ticket_subject_required');
            }
            if ($data['description'] === '') {
                $data['description_err'] = t('msg_ticket_description_required');
            }
            // رقم التواصل اختياري؛ إن أُدخل رقماً نتحقق من صيغته،
            // والبريد/التحويلة النصية تمر كما هي.
            // أرقام عربية مشرقية تُحوّل قبل التحقق حتى لا تتجاوزه
            $contactNorm = strtr($data['contact_info'], [
                '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
                '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
                '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4',
                '۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
            if ($data['contact_info'] !== ''
                && !str_contains($data['contact_info'], '@')
                && preg_match('/^[+0-9][0-9\s\-()]*$/u', $contactNorm)) {
                $digits = preg_replace('/\D+/', '', $contactNorm);
                if (strlen((string)$digits) < 7 || strlen((string)$digits) > 15) {
                    $data['contact_err'] = t('msg_ticket_contact_invalid');
                }
            }

            if ($data['subject_err'] === '' && $data['description_err'] === '' && $data['contact_err'] === '' && $data['place_err'] === '' && $data['photo_err'] === '') {
                $newTicketId = $this->ticketModel->add($data);
                if ($newTicketId) {
                    $photoResult = (int)$newTicketId > 0
                        ? $this->saveTicketFiles((int)$newTicketId, true)
                        : ['saved' => 0, 'failed' => []];
                    $_SESSION['ticket_draft_clear'] = 1;
                    if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                        require_once APPROOT . '/models/ActionLog.php';
                    }
                    if (class_exists('ActionLog')) {
                        ActionLog::record([
                            'module'      => 'tickets',
                            'action_type' => 'create',
                            'item_id'     => (int)$newTicketId,
                            'item_name'   => 'بلاغ #' . (int)$newTicketId . ': ' . $data['subject'],
                            'note'        => 'الأولوية: ' . $data['priority'] . ' | القسم: ' . (function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel((string)$data['team']) : $data['team'])
                                . (!empty($data['places']) ? ' | الأماكن: ' . count($data['places']) : ''),
                        ]);
                    }

                    // إسناد عند الإنشاء: تنبيه مركزي للفني
                    if (!empty($data['assigned_to']) && (int)$newTicketId > 0) {
                        $createdTicket = $this->ticketModel->getTicketById((int)$newTicketId);
                        if ($createdTicket) {
                            $this->notifyAssignment(
                                $createdTicket, null, (int)$data['assigned_to'],
                                $createdBy, 'create');
                        }
                    }

                    if (!empty($photoResult['failed'])) {
                        flash('ticket_msg', t('msg_ticket_created_photos_failed', [
                            'files' => implode('، ', $photoResult['failed']),
                        ]), 'alert alert-warning');
                        redirect(url('tickets/show', ['id' => '']) . (int)$newTicketId);
                    } else {
                        flash('ticket_msg', t('msg_ticket_created'));
                        redirect(url('tickets/index'));
                    }
                    exit;
                }
                die('حدث خطأ في قاعدة البيانات أثناء إضافة البلاغ، يرجى المحاولة مرة أخرى');
            }

            $data['assets'] = $this->getAssetsForCurrentUser();
            $data['users']  = $this->getUsersForForm();
            $data['labs'] = $places['labs'];
            $data['classrooms'] = $places['classrooms'];
            $data['warehouses_offices'] = $places['warehouses_offices'] ?? [];
            // ترتيب الخطوات: ١ القسم والمكان، ٢ القوالب والأولوية، ٣ التفاصيل
            $data['start_step'] = $data['place_err'] !== '' ? 1
                : (($data['photo_err'] !== '' || $data['subject_err'] !== ''
                    || $data['description_err'] !== '' || $data['contact_err'] !== '') ? 3 : 1);
            $data['prefilled'] = true;
            // إعادة تعبئة دقيقة لاختياري «فتح لصالح/إسناد» كما أُرسلا فعلاً
            $data['requested_for_user_id'] = !empty($_POST['requested_for_user_id']) ? (int)$_POST['requested_for_user_id'] : '';
            $data['assigned_to'] = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : '';
            $data['upload_limits'] = $uploadLimits;
            $data['ticket_templates'] = $this->ticketTemplates();

            $this->view('tickets/add', $data);
            return;
        }

        // GET — تعبئة مسبقة من معمل/قاعة/مستودع/مكتب تفتح المعالج عند الخطوة المناسبة
        $places = $this->getPlacesForForm();
        $labId = (int)($_GET['lab_id'] ?? 0);
        $classroomId = (int)($_GET['classroom_id'] ?? 0);
        $warehouseOfficeId = (int)($_GET['warehouse_office_id'] ?? $_GET['place_id'] ?? 0);
        $placeType = $labId > 0 ? 'lab' : ($classroomId > 0 ? 'classroom'
            : ($warehouseOfficeId > 0 ? 'warehouses_offices' : 'general'));
        [$labId, $classroomId, $woPlace, $placeErr] = $this->resolvePlace(
            $placeType, $labId, $classroomId, $places, $warehouseOfficeId);
        if (!$labId && !$classroomId && !$woPlace) $placeType = 'general';
        // تبويب المستودعات منفصل عن المكاتب: التعبئة المسبقة تفتح تبويب نوعها
        if ($woPlace) $placeType = (string)$woPlace['type'];
        $subject = mb_substr(trim((string)($_GET['subject'] ?? '')), 0, 190);
        $this->view('tickets/add', [
            'assets'                => $this->getAssetsForCurrentUser(),
            'users'                 => $this->getUsersForForm(),
            'labs'                  => $places['labs'],
            'classrooms'            => $places['classrooms'],
            'warehouses_offices'    => $places['warehouses_offices'] ?? [],
            'team'                  => $this->firstDepartmentCode(),
            'priority'              => in_array(($_GET['priority'] ?? ''), ['Low','Medium','High','Critical'], true) ? (string)$_GET['priority'] : 'Medium',
            // تعبئة مسبقة بأصل خارج النطاق/غير موجود تُتجاهل بصمت
            'asset_id'              => $this->assetLinkableByCurrentUser((int)($_GET['asset_id'] ?? 0))
                ? (int)$_GET['asset_id'] : 0,
            'place_type'            => $placeType,
            'lab_id'                => $labId,
            'classroom_id'          => $classroomId,
            'places'                => [],
            'selected_lab_ids'      => $labId ? [(int)$labId] : [],
            'selected_classroom_ids'=> $classroomId ? [(int)$classroomId] : [],
            'selected_warehouse_office_ids' => $woPlace ? [(int)$woPlace['id']] : [],
            'subject'               => $subject,
            'description'           => mb_substr(trim((string)($_GET['description'] ?? '')), 0, 2000),
            'contact_info'          => '',
            'requested_for_user_id' => '',
            'assigned_to'           => '',
            'subject_err'           => '',
            'description_err'       => '',
            'contact_err'           => '',
            'place_err'             => $placeErr,
            'photo_err'             => '',
            'start_step'            => ($labId || $classroomId || $woPlace) ? ($subject !== '' ? 3 : 2) : 1,
            'prefilled'             => (bool)($labId || $classroomId || $woPlace || $subject !== ''),
            'upload_limits'         => $this->ticketUploadLimits(),
            'ticket_templates'      => $this->ticketTemplates(),
        ]);
    }

    public function show($id = null)
    {
        $ticketId = !empty($id) ? (int)$id : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
        if ($ticketId <= 0) {
            redirect(url('tickets/index'));
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_not_found_scope'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }

        // التعليقات/المرفقات الداخلية للطاقم بس: تنحجب بالخادم قبل العرض
        $canInternal = $this->canSeeInternalComments($ticket);
        $updates = method_exists($this->ticketModel, 'getUpdatesByTicketId')
            ? $this->ticketModel->getUpdatesByTicketId($ticketId, $canInternal)
            : [];

        $attachments = method_exists($this->ticketModel, 'getAttachmentsByTicketId')
            ? $this->ticketModel->getAttachmentsByTicketId($ticketId, $canInternal)
            : [];

        $users = $this->getUsersForForm($ticket);

        if (method_exists($this->ticketModel, 'attachPlaces')) {
            $this->ticketModel->attachPlaces([$ticket]);
        }

        // بلاغات مرتبطة + سجل نشاط موحد. المرتبطة تنحسب قبل حجب رقم
        // المبلّغ تحت (مطابقة نفس المبلّغ تحتاجه، وما يطلع بالعرض).
        // اسم المسؤول (الحالي والسابق) ينحجب عن غير الطاقم/المدقق
        // قبل بناء سجل النشاط، فما يتسرب بنصوص الرحلة والنشاط
        if (!$this->canSeeAssigneeName($ticket)) {
            $this->maskAssigneeName($ticket);
            // بطاقة اعتماد الإغلاق لا تسرب اسم الفني الطالب ولا
            // اسم مديره للمبلّغ رغم حجب اسم المسؤول عنه
            if (isset($ticket->closure_requested_by_name)) {
                $ticket->closure_requested_by_name = t('tickets_assignee_generic');
            }
            if (isset($ticket->closure_manager_name)) {
                $ticket->closure_manager_name = t('tickets_closure_manager_generic');
            }
            foreach ((array)$updates as $updateRow) {
                if ((int)($updateRow->old_assignee_id ?? 0) > 0) {
                    $updateRow->old_assignee_name = t('tickets_assignee_generic');
                }
                if ((int)($updateRow->new_assignee_id ?? 0) > 0) {
                    $updateRow->new_assignee_name = t('tickets_assignee_generic');
                }
            }
        }
        $relatedTickets = $this->relatedTickets($ticket);
        $this->maskStaffActorNames($ticket, (array)$updates, (array)$attachments, []);
        $closureHistory = $canInternal
            && method_exists($this->ticketModel, 'getClosureHistory')
            ? $this->ticketModel->getClosureHistory($ticketId) : [];
        $actionRows = [];
        try {
            $actionLogModel = $this->model('ActionLog');
            if (method_exists($actionLogModel, 'getForItem')) {
                $actionRows = $actionLogModel->getForItem('tickets', $ticketId);
            }
        } catch (Throwable $e) {
            $actionRows = [];
        }
        $this->maskStaffActorNames($ticket, [], [], (array)$actionRows);
        $activity = $this->unifiedTicketActivity(
            $ticket, (array)$updates, (array)$attachments, (array)$actionRows,
            $canInternal, (array)$users, (array)$closureHistory
        );

        // أزرار واتساب للطاقم بس: رقم الفني ما يوصل أصلًا للمحاضر
        // ولا لمنشئ البلاغ/المطلوب له من غير الطاقم، فما يظهر بالصفحة.
        $me = (int)($_SESSION['user_id'] ?? 0);
        $isStaff = $this->isTicketStaff($ticket);
        $assigneeId = (int)($ticket->assigned_to ?? 0);
        // المسؤول نفسه يقدر يتواصل مع المبلّغ، بس ما يحتاج زر لنفسه
        $canWhatsappReporter = $isStaff || ($me > 0 && $assigneeId === $me
            && !(function_exists('isLecturer') && isLecturer()));

        // رقم المسؤول لبطاقة الأطراف: للطاقم فقط (حتى لو هو نفسه)،
        // وزر واتساب وحده يستثني النفس بالعرض. غير الطاقم لا يصله الرقم أصلاً
        $assigneePhone = '';
        if ($isStaff && $assigneeId > 0) {
            try {
                $assigneeUser = $this->userModel->getUserById($assigneeId);
                $assigneePhone = trim((string)($assigneeUser->phone ?? ''));
            } catch (Throwable $e) {
                $assigneePhone = '';
            }
        }
        // بيانات تواصل المبلّغ لبطاقة الأطراف: للطاقم فقط، ولو
        // contact_info فارغة يظهر reporter_phone/email كما هما
        $reporterPhoneDisplay = $isStaff
            ? trim((string)($ticket->reporter_phone ?? '')) : '';
        $reporterEmailDisplay = $isStaff
            ? trim((string)($ticket->reporter_email ?? '')) : '';
        $contactInfoDisplay = $isStaff
            ? trim((string)($ticket->contact_info ?? '')) : '';

        // رقم المبلّغ لزر واتساب: للطاقم/المسؤول بس، ومو لو المبلّغ هو نفسه
        $reporterPhone = trim((string)($ticket->reporter_phone ?? ''));
        if ($reporterPhone === '') {
            $reporterPhone = trim((string)($ticket->contact_info ?? ''));
        }
        $reporterIsMe = $me > 0
            && ((int)($ticket->created_by ?? 0) === $me
                || (int)($ticket->requested_for_user_id ?? 0) === $me);
        if (!$reporterIsMe && $reporterPhone !== '' && $canWhatsappReporter) {
            // بلاغ أنشأه موظف برقمه ببيانات التواصل: لا زر يكلّم نفسه
            try {
                if (!class_exists('QrReporter') && defined('APPROOT')
                    && is_file(APPROOT . '/models/QrReporter.php')) {
                    require_once APPROOT . '/models/QrReporter.php';
                }
                $myUser = $this->userModel->getUserById($me);
                $myPhone = trim((string)($myUser->phone ?? ''));
                if ($myPhone !== '' && class_exists('QrReporter')) {
                    $reporterIsMe = QrReporter::normalizeWhatsapp($reporterPhone) !== ''
                        && QrReporter::normalizeWhatsapp($reporterPhone)
                            === QrReporter::normalizeWhatsapp($myPhone);
                }
            } catch (Throwable $e) {
                // تعذّر المقارنة ما يفتح الزر لغير الطاقم؛ البوابة فوق كافية
            }
        }
        if (!$canWhatsappReporter || $reporterIsMe) {
            $reporterPhone = '';
        }
        // الرقم الخام ما يبقى على كائن البلاغ الممرر للعرض، وبيانات
        // تواصل المبلّغ ووصفه واسمه تنحجب عن غير الطاقم كاملة
        $this->hideReporterContactForNonStaff($ticket, $isStaff);
        $ticket->reporter_phone = '';
        if (!$canInternal) {
            // وصف الحل وسبب قرار الإغلاق داخليان: لا يصلان العرض أصلاً
            $ticket->closure_solution = '';
            $ticket->closure_decision_reason = '';
            $ticket->closure_decision_by_name = '';
        }
        $canonicalStatus = $this->normalizeTicketStatus($ticket->status ?? '');
        if ($canonicalStatus !== null) $ticket->status = $canonicalStatus;
        $ratingState = ['latest' => null, 'history' => [], 'can_rate' => false];
        try {
            if (!class_exists('TicketSurvey') && defined('APPROOT')
                && is_file(APPROOT . '/models/TicketSurvey.php')) {
                require_once APPROOT . '/models/TicketSurvey.php';
            }
            if (class_exists('TicketSurvey')) {
                $ratingState = (new TicketSurvey())->stateForTicket($ticketId, $me, 0);
                // نص تعليق المستفيد بصلاحية ratings.comments؛
                // صاحب التعليق يرى تعليقه، وغيره يرى النجوم فقط
                if (!(function_exists('can') && can('ratings.comments'))) {
                    foreach ((array)($ratingState['history'] ?? []) as $ratingRow) {
                        if ((int)($ratingRow->user_id ?? 0) !== $me) {
                            $ratingRow->comment = null;
                        }
                    }
                    $latestRating = $ratingState['latest'] ?? null;
                    if ($latestRating
                        && (int)($latestRating->user_id ?? 0) !== $me) {
                        $latestRating->comment = null;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[Tickets rating state] ' . $e->getMessage());
        }

        $repeatFaultGroups = [];
        try {
            if (!class_exists('RepeatFault') && defined('APPROOT')
                && is_file(APPROOT . '/models/RepeatFault.php')) {
                require_once APPROOT . '/models/RepeatFault.php';
            }
            if (class_exists('RepeatFault')) {
                $repeatFaultGroups = (new RepeatFault())->groupsForTicket($ticketId);
            }
        } catch (Throwable $e) {}
        $this->view('tickets/show', [
            'repeat_fault_groups' => $repeatFaultGroups,
            'ticket'      => $ticket,
            'places'      => $ticket->places ?? [],
            'can_toggle_places' => $this->canToggleTicketPlace($ticket),
            // نفس بوابات الخادم: الحالة تعديل/تعيين، والتعيين/التصعيد تعيين
            'can_update_status' => (function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('can') && (can('tickets.edit') || can('tickets.assign')))
                || $this->isEscalatedManager($ticket)
                || $this->isClosureApprovalManager($ticket),
            'can_assign_ticket' => (function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('can') && can('tickets.assign'))
                || $this->isEscalatedManager($ticket)
                || $this->isClosureApprovalManager($ticket),
            'display_status_key' => class_exists('Ticket')
                ? Ticket::displayStatusKey($ticket) : 'open',
            'escalated_badge' => class_exists('Ticket')
                ? Ticket::isEscalatedBadge($ticket) : false,
            // سبب رفض الإغلاق وتاريخ الدورات للطاقم/المسند له بس
            'closure_rejected_reason' => $canInternal
                ? trim((string)($ticket->closure_decision_reason ?? '')) : '',
            'closure_history' => $closureHistory,
            'can_edit_details' => (function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('can') && can('tickets.edit')),
            'can_decide_closure' => $this->isClosureDecider($ticket),
            'is_closure_manager' => $this->isClosureManagerRole($ticket),
            'is_assignee' => (int)($ticket->assigned_to ?? 0) === (int)($_SESSION['user_id'] ?? 0),
            'updates'     => $updates,
            'attachments' => $attachments,
            'users'       => $users,
            'can_internal' => $canInternal,
            'is_staff' => $isStaff,
            // تحويل القسم بصلاحية tickets.assign خادمياً (escalate)،
            // فلا يظهر نموذجه لمن سيرفضه الخادم (مدير إحالة/اعتماد)
            'can_transfer_department' => (function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('can') && can('tickets.assign')),
            'can_change_priority' => (function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('can') && (can('tickets.edit') || can('tickets.assign')))
                || (function_exists('isManager') && isManager()),
            'whatsapp_staff' => $isStaff,
            'assignee_phone' => $assigneePhone,
            'reporter_phone' => $reporterPhone,
            'reporter_phone_display' => $reporterPhoneDisplay,
            'reporter_email_display' => $reporterEmailDisplay,
            'contact_info_display' => $contactInfoDisplay,
            'upload_limits' => $this->ticketUploadLimits(),
            'related_tickets' => $relatedTickets,
            'activity' => $activity,
            'rating_state' => $ratingState,
            'solution_templates' => $this->solutionTemplatesFor($ticket),
        ]);
    }

    /**
     * معاينة سريعة من القائمة (JSON): ملخص + أماكن + آخر تحديثات.
     * نفس حماية صفحة البلاغ: الوصول (عزل قسم/محاضر/نطاق) قبل أي
     * بيانات، والداخلي للطاقم بس، وواتساب المسؤول للطاقم بس ومو
     * لنفسه، ورقم المبلّغ وبيانات التواصل ما تطلع هنا أصلاً.
     */
    public function preview($id = null)
    {
        header('Content-Type: application/json; charset=utf-8');
        $ticketId = !empty($id) ? (int)$id : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
        $ticket = $ticketId > 0 ? $this->ticketModel->getTicketById($ticketId) : null;
        if (!$ticket || !$this->canAccessTicket($ticket)) {
            http_response_code(404);
            echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (method_exists($this->ticketModel, 'attachPlaces')) {
            $this->ticketModel->attachPlaces([$ticket]);
        }
        $places = [];
        foreach ((is_array($ticket->places ?? null) ? $ticket->places : []) as $place) {
            $places[] = [
                'label' => (string)($place->label ?? ''),
                'type'  => (string)($place->place_type ?? ''),
                'done'  => (($place->status ?? '') === 'done'),
                'url'   => url((($place->place_type ?? '') === 'lab' ? 'labs/show'
                    : (in_array(($place->place_type ?? ''), ['warehouse', 'office'], true) ? 'places/show' : 'classrooms/show')),
                    ['id' => (int)($place->place_id ?? 0)]),
            ];
        }

        $statusLabels = [
            'Open' => t('tickets_status_open'),
            'In Progress' => t('tickets_status_in_progress'),
            'On Hold' => t('tickets_status_on_hold'),
            'Resolved' => t('tickets_status_closed'),
            'Closed' => t('tickets_status_closed'),
            'Escalated' => t('tickets_status_in_progress'),
        ];
        $priorityLabels = [
            'Critical' => t('tickets_priority_critical'),
            'High' => t('tickets_priority_high'),
            'Medium' => t('tickets_priority_medium'),
            'Low' => t('tickets_priority_low'),
        ];
        $status = $this->normalizeTicketStatus($ticket->status ?? '')
            ?? trim((string)($ticket->status ?? ''));
        $priority = trim((string)($ticket->priority ?? ''));

        // آخر التحديثات: نص الداخلية ما يطلع إلا لمن يقدر يشوفها
        // بالصفحة، وحركة حالتها/مسؤولها تطلع كحدث بدون النص
        $canInternal = $this->canSeeInternalComments($ticket);
        $canSeeAssignee = $this->canSeeAssigneeName($ticket);
        $updates = [];
        $rows = method_exists($this->ticketModel, 'getUpdatesByTicketId')
            ? $this->ticketModel->getUpdatesByTicketId($ticketId, $canInternal) : [];
        // كاتب التحديث من الطاقم ينحجب عن غير الطاقم مثل صفحة
        // التفاصيل، لا اسم المسؤول بس (اسم المبلّغ/المطلوب له يبقى)
        $this->maskStaffActorNames($ticket, (array)$rows, [], []);
        foreach (array_slice((array)$rows, 0, 5) as $row) {
            $comment = trim((string)($row->comment ?? ''));
            $oldStatus = $this->normalizeTicketStatus($row->old_status ?? '')
                ?? trim((string)($row->old_status ?? ''));
            $newStatus = $this->normalizeTicketStatus($row->new_status ?? '')
                ?? trim((string)($row->new_status ?? ''));
            $eventParts = [];
            if ($newStatus !== '' && $newStatus !== $oldStatus) {
                $eventParts[] = $newStatus === 'Escalated'
                    ? t('tickets_system_escalated')
                    : t('tickets_preview_status_changed',
                        ['status' => $statusLabels[$newStatus] ?? $newStatus]);
            }
            $oldAssigneeId = (int)($row->old_assignee_id ?? 0);
            $newAssigneeId = (int)($row->new_assignee_id ?? 0);
            if ($oldAssigneeId !== $newAssigneeId) {
                if ($newAssigneeId > 0) {
                    $assigneeName = !$canSeeAssignee
                        ? t('tickets_assignee_generic')
                        : (trim((string)($row->new_assignee_name ?? '')) !== ''
                            ? (string)$row->new_assignee_name : ('#' . $newAssigneeId));
                    $eventParts[] = t($oldAssigneeId > 0
                        ? 'tickets_journey_reassigned' : 'tickets_journey_assigned',
                        ['name' => $assigneeName]);
                } else {
                    $assigneeName = !$canSeeAssignee
                        ? t('tickets_assignee_generic')
                        : (trim((string)($row->old_assignee_name ?? '')) !== ''
                            ? (string)$row->old_assignee_name : ('#' . $oldAssigneeId));
                    $eventParts[] = t('tickets_journey_unassigned', ['name' => $assigneeName]);
                }
            }
            $text = $comment !== '' ? $comment : implode(' — ', $eventParts);
            if ($text === '') continue;
            $updates[] = [
                'user' => (string)($row->user_name ?? ''),
                'text' => $text,
                'created_at' => (string)($row->created_at ?? ''),
                'internal' => !empty($row->is_internal),
            ];
        }

        $me = (int)($_SESSION['user_id'] ?? 0);
        $isStaff = $this->isTicketStaff($ticket);
        $assigneeId = (int)($ticket->assigned_to ?? 0);
        $ticketNo = trim((string)($ticket->ticket_no ?? ''));
        if ($ticketNo === '') {
            $ticketNo = 'TCK-' . str_pad((string)$ticketId, 6, '0', STR_PAD_LEFT);
        }
        $placeLabel = $places[0]['label'] ?? trim((string)($ticket->asset_tag ?? ''));
        $whatsappUrl = '';
        if ($isStaff && $assigneeId > 0 && $assigneeId !== $me) {
            try {
                if (!class_exists('QrReporter') && defined('APPROOT')
                    && is_file(APPROOT . '/models/QrReporter.php')) {
                    require_once APPROOT . '/models/QrReporter.php';
                }
                $assigneeUser = $this->userModel->getUserById($assigneeId);
                $digits = class_exists('QrReporter')
                    ? ltrim(QrReporter::normalizeWhatsapp((string)($assigneeUser->phone ?? '')), '+')
                    : '';
                if ($digits !== '') {
                    $whatsappUrl = 'https://wa.me/' . $digits . '?text=' . rawurlencode(
                        t('tickets_whatsapp_msg_assignee', [
                            'name' => (string)($ticket->assigned_to_name ?? ''),
                            'no' => $ticketNo,
                            'subject' => renamedTicketSubject((string)($ticket->subject ?? '')),
                            'place' => $placeLabel,
                            'priority' => $priorityLabels[$priority] ?? $priority,
                            'status' => $statusLabels[$status] ?? $status,
                            'link' => function_exists('absoluteUrl')
                                ? absoluteUrl('tickets/show', ['id' => $ticketId])
                                : url('tickets/show', ['id' => $ticketId]),
                        ]));
                }
            } catch (Throwable $e) {
                $whatsappUrl = '';
            }
        }

        $healthLabels = [
            'assignee' => t('tickets_health_missing_assignee'),
            'place' => t('tickets_health_missing_place'),
            'description' => t('tickets_health_missing_description'),
            'photo' => t('tickets_health_missing_photo'),
        ];
        $missing = method_exists($this->ticketModel, 'healthMissing')
            ? Ticket::healthMissing($ticket) : [];

        // غير الطاقم: الوصف بدون أسطر التواصل، والاسم بدون بريد/جوال
        $requesterName = $this->hideReporterContactForNonStaff($ticket, $isStaff);
        // حالة العرض الست (بانتظار الاعتماد/مرفوض الإغلاق...) لا
        // الحالة المخزنة الأساسية، بنفس تسمية وألوان القائمة
        $displayStatusKey = class_exists('Ticket')
            ? Ticket::displayStatusKey($ticket) : 'open';
        $displayStatusLabel = $statusLabels[$status] ?? $status;
        if (class_exists('Ticket')) {
            $definition = Ticket::displayStatusDefinitions()[$displayStatusKey] ?? null;
            if ($definition !== null) {
                $displayStatusLabel = t($definition['label_key']);
            }
        }

        echo json_encode([
            'ok' => true,
            'ticket' => [
                'id' => $ticketId,
                'ticket_no' => $ticketNo,
                'subject' => renamedTicketSubject((string)($ticket->subject ?? '')),
                'description' => (string)($ticket->description ?? ''),
                'status_label' => $displayStatusLabel,
                'priority_label' => $priorityLabels[$priority] ?? $priority,
                // نفس ألوان شارات القائمة وصفحة البلاغ (موحّدة)
                'display_status_key' => $displayStatusKey,
                'escalated_badge' => class_exists('Ticket')
                    ? Ticket::isEscalatedBadge($ticket) : false,
                'status_class' => [
                    'open' => 'info', 'in_progress' => 'warn',
                    'on_hold' => 'muted', 'pending_closure' => 'pending',
                    'closure_rejected' => 'danger', 'closed' => 'closed',
                ][$displayStatusKey] ?? 'info',
                'priority_class' => [
                    'Critical' => 'urgent', 'High' => 'high',
                    'Medium' => 'medium', 'Low' => 'muted',
                ][$priority] ?? 'muted',
                'department_label' => function_exists('ticketDepartmentLabel')
                    ? ticketDepartmentLabel((string)($ticket->department ?? $ticket->team ?? ''))
                    : (string)($ticket->department ?? $ticket->team ?? ''),
                'requester' => $requesterName,
                'requested_for' => (string)($ticket->requested_for_name ?? ''),
                'assignee' => $canSeeAssignee
                    ? (string)($ticket->assigned_to_name ?? t('tickets_unassigned'))
                    : ((int)($ticket->assigned_to ?? 0) > 0
                        ? t('tickets_assignee_generic') : t('tickets_unassigned')),
                'asset_tag' => trim((string)($ticket->asset_tag ?? '')),
                'created_at' => (string)($ticket->created_at ?? ''),
                'updated_at' => (string)($ticket->updated_at ?? ''),
                'places' => $places,
                'updates' => $updates,
                'health_missing' => array_values(array_map(
                    fn($key) => $healthLabels[$key] ?? $key, $missing)),
                'show_url' => url('tickets/show', ['id' => $ticketId]),
                'print_url' => url('tickets/print', ['id' => $ticketId]),
                'whatsapp_url' => $whatsappUrl,
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** طباعة ورقية: ورقة A4 واحدة واضحة تنعطى للموظف باليد */
    public function printTicket($id = null)
    {
        $ticketId = !empty($id) ? (int)$id : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
        if ($ticketId <= 0) {
            redirect(url('tickets/index'));
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        // نفس حماية صفحة التذكرة بالضبط، بما فيها عزل القسم
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_not_found_scope'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }

        // الورقة تنعطى باليد: نص الداخلي ما ينطبع لأحد، بس حركة
        // حالته/مسؤوله تظهر كحدث (النموذج يمسح النص لغير الطاقم،
        // وهنا ما نطلب الداخلي أصلاً فما يطلع حتى للطاقم)
        $updates = method_exists($this->ticketModel, 'getUpdatesByTicketId')
            ? $this->ticketModel->getUpdatesByTicketId($ticketId)
            : [];

        $attachments = method_exists($this->ticketModel, 'getAttachmentsByTicketId')
            ? $this->ticketModel->getAttachmentsByTicketId($ticketId)
            : [];

        if (method_exists($this->ticketModel, 'attachPlaces')) {
            $this->ticketModel->attachPlaces([$ticket]);
        }

        // جوال/بريد/تواصل المبلّغ بالورقة للطاقم بس (نفس بوابة
        // واتساب الطاقم، والمحاضر مستثنى): غيرهم يشوف الاسم أو
        // «المبلّغ» ووصفاً بدون أسطر التواصل المزروعة قديماً
        $isStaff = $this->isTicketStaff($ticket);
        $reporterName = $this->hideReporterContactForNonStaff($ticket, $isStaff);
        if (!$this->canSeeAssigneeName($ticket)) {
            $this->maskAssigneeName($ticket);
            // بطاقة اعتماد الإغلاق لا تسرب اسم الفني الطالب ولا
            // اسم مديره للمبلّغ رغم حجب اسم المسؤول عنه
            if (isset($ticket->closure_requested_by_name)) {
                $ticket->closure_requested_by_name = t('tickets_assignee_generic');
            }
            if (isset($ticket->closure_manager_name)) {
                $ticket->closure_manager_name = t('tickets_closure_manager_generic');
            }
            foreach ((array)$updates as $updateRow) {
                if ((int)($updateRow->old_assignee_id ?? 0) > 0) {
                    $updateRow->old_assignee_name = t('tickets_assignee_generic');
                }
                if ((int)($updateRow->new_assignee_id ?? 0) > 0) {
                    $updateRow->new_assignee_name = t('tickets_assignee_generic');
                }
            }
        }
        $canonicalStatus = $this->normalizeTicketStatus($ticket->status ?? '');
        if ($canonicalStatus !== null) $ticket->status = $canonicalStatus;

        // وصف الحل للطاقم/من يرى الداخلي فقط؛ لغيرهم يُمسح من
        // الكائن قبل العرض فلا يتسرب بالطباعة ولا بمصدر الصفحة
        $canInternal = $this->canSeeInternalComments($ticket);
        $solution = $canInternal
            ? trim((string)($ticket->closure_solution ?? '')) : '';
        if (!$canInternal) {
            $ticket->closure_solution = '';
            $ticket->closure_decision_reason = '';
            $ticket->closure_decision_by_name = '';
        }
        $this->maskStaffActorNames($ticket, (array)$updates, (array)$attachments, []);
        // رقم المسؤول بالورقة للطاقم فقط، ولا يصل غيرهم أصلاً
        $assigneePhone = '';
        if ($isStaff && (int)($ticket->assigned_to ?? 0) > 0) {
            try {
                $assigneeUser = $this->userModel->getUserById(
                    (int)$ticket->assigned_to);
                $assigneePhone = trim((string)($assigneeUser->phone ?? ''));
            } catch (Throwable $e) {
                $assigneePhone = '';
            }
        }
        $preparedBy = trim((string)($_SESSION['user_name'] ?? ''));
        if ($preparedBy === '' && (int)($_SESSION['user_id'] ?? 0) > 0) {
            try {
                $meUser = $this->userModel->getUserById(
                    (int)$_SESSION['user_id']);
                $preparedBy = trim((string)($meUser->name ?? ''));
            } catch (Throwable $e) {
                $preparedBy = '';
            }
        }

        $this->view('tickets/print', [
            'ticket'        => $ticket,
            'places'        => $ticket->places ?? [],
            'updates'       => $updates,
            'attachments'   => $attachments,
            'reporter_name' => $reporterName,
            'can_see_reporter_contact' => $isStaff,
            'can_see_solution' => $canInternal,
            'solution' => $solution,
            'assignee_phone' => $assigneePhone,
            'prepared_by' => $preparedBy,
            'display_status_key' => class_exists('Ticket')
                ? Ticket::displayStatusKey($ticket) : 'open',
            'escalated_badge' => class_exists('Ticket')
                ? Ticket::isEscalatedBadge($ticket) : false,
        ]);
    }

    public function update_status()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('tickets/index'));
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('tickets/index'));
        }

        $ticketId = isset($_POST['ticket_id']) ? (int)$_POST['ticket_id'] : 0;
        $statusRaw = trim((string)($_POST['status'] ?? ''));
        $comment  = trim((string)($_POST['comment'] ?? ''));
        $commentInternal = (($_POST['visibility'] ?? '') === 'internal');

        if ($ticketId <= 0 || $statusRaw === '') {
            flash('ticket_msg', t('msg_ticket_incomplete'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_edit'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }

        // قائمة بيضاء بالخادم: العربية القديمة تُطبَّع لرسميتها،
        // وأي حالة غريبة تُرفض بدل ما تنحفظ وتكسر الشارات/الفلاتر
        $status = $this->normalizeTicketStatus($statusRaw);
        if ($status === null) {
            flash('ticket_msg', t('msg_ticket_status_invalid'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        $oldStatusRaw = trim((string)($ticket->status ?? ''));
        $oldStatus = $this->normalizeTicketStatus($oldStatusRaw) ?? $oldStatusRaw;

        // تغيير الأولوية خادمياً: حقل priority اختياري، قائمة
        // بيضاء، وبصلاحية tickets.edit/assign أو مدير فقط
        $oldPriority = class_exists('Ticket')
            ? Ticket::normalizePriority($ticket->priority ?? '') : null;
        $newPriority = $oldPriority;
        $priorityPosted = array_key_exists('priority', $_POST)
            && trim((string)$_POST['priority']) !== '';
        if ($priorityPosted) {
            $newPriority = class_exists('Ticket')
                ? Ticket::normalizePriority($_POST['priority']) : null;
            if ($newPriority === null) {
                flash('ticket_msg', t('msg_ticket_priority_invalid'), 'alert alert-danger');
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
            $canChangePriority = (function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('can') && (can('tickets.edit') || can('tickets.assign')))
                || (function_exists('isManager') && isManager());
            if ($newPriority !== $oldPriority && !$canChangePriority) {
                flash('access_denied', t('msg_ticket_no_perm_status_assign'), 'alert alert-danger');
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
        }
        $priorityChanged = $priorityPosted && $newPriority !== $oldPriority;

        $canEditOrAssign = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && (can('tickets.edit') || can('tickets.assign')))
            || $this->isEscalatedManager($ticket)
            || $this->isClosureApprovalManager($ticket);

        // إذا لم يملك المستخدم صلاحية تعديل التذاكر، نسمح له بإضافة تعليق فقط إذا كان طرفاً في التذكرة دون تغيير الحالة
        // (المقارنة بالصيغة الرسمية، فحالة عربية قديمة ما تنحسب تغييراً)
        if (!$canEditOrAssign && $status !== $oldStatus) {
            flash('access_denied', t('msg_ticket_no_perm_status_assign'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }

        $oldAssignee = !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null;
        $newAssignee = $oldAssignee;
        $changeAssignee = false;

        $canAssign = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && can('tickets.assign'))
            || $this->isEscalatedManager($ticket)
            || $this->isClosureApprovalManager($ticket);

        // حقل المسؤول موجود بالنموذج وفاضي = إلغاء التعيين فعلاً.
        // غياب الحقل أصلاً (طلب قديم) = ما يتغير المسؤول.
        if ($canAssign && array_key_exists('assigned_to', $_POST)) {
            $postedAssigneeRaw = trim((string)$_POST['assigned_to']);
            if ($postedAssigneeRaw !== '' && !ctype_digit($postedAssigneeRaw)) {
                flash('ticket_msg', t('msg_ticket_incomplete'), 'alert alert-danger');
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
            $postedAssignee = $postedAssigneeRaw === '' ? null : (int)$postedAssigneeRaw;
            if ($postedAssignee === 0) $postedAssignee = null;
            if ($postedAssignee !== null && $postedAssignee > 0) {
                // أماكن المستودع/المكتب بجدول الربط بس، فلازم تنجاب قبل
                // حكم القسم حتى لو المنفذ مدير مو مسؤول قسم
                if (empty($ticket->places) && method_exists($this->ticketModel, 'getPlacesForTicket')) {
                    try {
                        $ticket->places = $this->ticketModel->getPlacesForTicket($ticketId);
                    } catch (Throwable $e) {
                        $ticket->places = [];
                    }
                }
                $ticketSections = function_exists('departmentTicketSections')
                    ? departmentTicketSections($ticket) : [];
                if (!$this->assigneeCanAccessSections($postedAssignee, $ticketSections)) {
                    flash('access_denied', t('msg_ticket_department_isolation'), 'alert alert-danger');
                    redirect(url('tickets/show', ['id' => $ticketId]));
                    exit;
                }
            }
            $newAssignee = $postedAssignee;
            $changeAssignee = true;
        }

        // إغلاق البلاغ بيد المدير أو المدير المباشر فقط (2026-12-30):
        // المسند له يكتب وصف الحل/الإجراء ويطلب الإغلاق، والبلاغ يبقى
        // مفتوحاً بانتظار قرار المدير فلا يبدأ التقييم ولا العدّادات
        // قبل الاعتماد. إعادة الإسناد تلغي الطلب، وإعادة الإسناد
        // والإغلاق بإرسال واحد لا تتجاوز الاعتماد أبداً.
        $me = (int)($_SESSION['user_id'] ?? 0);
        $isSuper = function_exists('isSuperAdmin') && isSuperAdmin();
        $wasOpen = !in_array($oldStatus, ['Closed', 'Resolved'], true);
        $targetClosed = in_array($status, ['Closed', 'Resolved'], true);
        $pendingClosureManagerId = (int)($ticket->closure_approval_manager_id ?? 0);
        $assigneeChanged = $changeAssignee && $newAssignee !== $oldAssignee;
        $solution = trim((string)($_POST['closure_solution'] ?? ''));
        if ($solution === '') $solution = $comment;
        $existingSolution = trim((string)($ticket->closure_solution ?? ''));
        $isManagerActor = $this->isClosureManagerRole($ticket);

        if ($wasOpen && $pendingClosureManagerId > 0) {
            $canDecideClosure = $this->isClosureDecider($ticket);
            if ($targetClosed && $canDecideClosure) {
                if ($this->performClosureDecision($ticket, true, $comment, $status)
                    && $priorityChanged) {
                    $this->applyTicketPriorityChange(
                        $ticket, $newPriority, $me, $oldAssignee, true);
                }
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
            if ($targetClosed
                || (!$assigneeChanged && $status !== $oldStatus && !$canDecideClosure)) {
                flash('ticket_msg', t('tickets_closure_already_pending'),
                    'alert alert-warning');
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
            // تغيير المسؤول وحده يلغي طلب الاعتماد ووصف الحل في النموذج،
            // والتعليق دون تغيير حالة/مسؤول يبقيه قائماً
        } elseif ($wasOpen && $targetClosed && $assigneeChanged && !$isManagerActor) {
            // إعادة الإسناد والإغلاق بإرسال واحد: يُطبق الإسناد وحده
            // ويبقى البلاغ مفتوحاً، والمسند له الجديد يكتب وصفه ويطلب
            // اعتماد مديره بإرسال منفصل
            $reassigned = $this->ticketModel->updateStatusAndAssignee(
                $ticketId, 'In Progress', $newAssignee, true);
            if ($reassigned && method_exists($this->ticketModel, 'addUpdate')) {
                $this->ticketModel->addUpdate([
                    'ticket_id' => $ticketId, 'user_id' => $me,
                    'old_status' => $oldStatus, 'new_status' => 'In Progress',
                    'comment' => $comment,
                    'old_assignee_id' => $oldAssignee,
                    'new_assignee_id' => $newAssignee,
                    'old_priority' => $oldPriority,
                    'new_priority' => $priorityChanged ? $newPriority : $oldPriority,
                    'is_internal' => ($commentInternal && $comment !== ''
                        && $this->canSeeInternalComments($ticket)) ? 1 : 0,
                ]);
            }
            if ($reassigned) {
                if ($priorityChanged) {
                    $this->applyTicketPriorityChange(
                        $ticket, $newPriority, $me, $newAssignee);
                }
                $this->notifyAssignment($ticket, $oldAssignee, $newAssignee, $me,
                    'update:' . time());
            }
            flash('ticket_msg', t($reassigned
                ? 'tickets_closure_reassign_first' : 'msg_ticket_update_error'),
                $reassigned ? 'alert alert-warning' : 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        } elseif ($wasOpen && $targetClosed && !$isManagerActor) {
            $effectiveAssignee = $changeAssignee ? $newAssignee : $oldAssignee;
            if ($effectiveAssignee === null || (int)$effectiveAssignee <= 0
                || (int)$effectiveAssignee !== $me) {
                flash('ticket_msg', t('tickets_closure_assignee_only'),
                    'alert alert-warning');
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
            if ($solution === '') {
                flash('ticket_msg', t('tickets_closure_solution_required'),
                    'alert alert-warning');
                redirect(url('tickets/show', ['id' => $ticketId]) . '#ticket-closure-solution');
                exit;
            }
            $manager = $this->closureApproverFor((int)$effectiveAssignee, $ticket);
            if ($manager !== null && (int)$manager->id !== $me) {
                $result = method_exists($this->ticketModel, 'requestClosureApproval')
                    ? $this->ticketModel->requestClosureApproval(
                        $ticketId, (int)$manager->id, $me,
                        (int)$effectiveAssignee, $status, $solution)
                    : 'unavailable';
                if ($result === 'created') {
                    if (method_exists($this->ticketModel, 'addUpdate')) {
                        $this->ticketModel->addUpdate([
                            'ticket_id' => $ticketId, 'user_id' => $me,
                            'old_status' => $oldStatus, 'new_status' => $oldStatus,
                            'comment' => t('tickets_closure_request_note', [
                                'manager' => (string)($manager->name ?? $manager->username ?? ''),
                            ]) . "\n" . t('tickets_closure_solution_label') . ': ' . $solution,
                            'old_assignee_id' => $effectiveAssignee,
                            'new_assignee_id' => $effectiveAssignee,
                            'is_internal' => 1,
                        ]);
                    }
                    if (!class_exists('ActionLog') && defined('APPROOT')
                        && is_file(APPROOT . '/models/ActionLog.php')) {
                        require_once APPROOT . '/models/ActionLog.php';
                    }
                    if (class_exists('ActionLog')) {
                        ActionLog::record([
                            'module' => 'tickets', 'action_type' => 'update',
                            'item_id' => $ticketId,
                            'item_name' => 'بلاغ #' . $ticketId . ': '
                                . renamedTicketSubject((string)($ticket->subject ?? '')),
                            'location_id' => !empty($ticket->asset_location_id)
                                ? (int)$ticket->asset_location_id : null,
                            'note' => 'طلب اعتماد إغلاق بلاغ من المدير مع وصف الحل',
                        ]);
                    }
                    // بريد مركزي مسجل؛ الجرس محسوب أصلاً من طلب
                    // الاعتماد القائم فلا يتكرر (show_in_bell=false)
                    $this->notifyTicketEvent(
                        'ticket_closure_requested', $ticket, (int)$manager->id,
                        t('tickets_closure_alert_title', ['id' => $ticketId]),
                        t('tickets_closure_alert_message', [
                            'subject' => renamedTicketSubject((string)($ticket->subject ?? '')),
                            'assignee' => (string)($ticket->assigned_to_name ?? ''),
                        ]),
                        'ticket_closure_request:' . $ticketId . ':' . (int)$manager->id
                            . ':' . hash('sha256', $solution . '|' . $status . '|' . date('Y-m-d H:i')),
                        ['show_in_bell' => false, 'level' => 'warning']
                    );
                    if ($priorityChanged) {
                        $this->applyTicketPriorityChange(
                            $ticket, $newPriority, $me, $effectiveAssignee, true);
                    }
                    flash('ticket_msg', t('tickets_closure_requested'));
                } elseif ($result === 'already') {
                    flash('ticket_msg', t('tickets_closure_already_pending'),
                        'alert alert-warning');
                } else {
                    flash('ticket_msg', t('msg_ticket_update_error'),
                        'alert alert-danger');
                }
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
            // لا مدير بالموقع أصلاً يعتمد: الإغلاق بوصف الحل حتى لا يعلق البلاغ
            if (method_exists($this->ticketModel, 'saveClosureSolution')) {
                $this->ticketModel->saveClosureSolution($ticketId, $solution, $me);
            }
        } elseif ($wasOpen && $targetClosed && $isManagerActor) {
            // المدير يغلق بنفسه: وصف الحل إلزامي أيضاً إن لم يكتبه الفني
            if ($solution === '' && $existingSolution === '') {
                flash('ticket_msg', t('tickets_closure_solution_required'),
                    'alert alert-warning');
                redirect(url('tickets/show', ['id' => $ticketId]) . '#ticket-closure-solution');
                exit;
            }
            if ($solution !== '' && method_exists($this->ticketModel, 'saveClosureSolution')) {
                $this->ticketModel->saveClosureSolution($ticketId, $solution, $me);
            }
        } elseif (!$wasOpen && $targetClosed && $oldStatus !== $status && !$isManagerActor) {
            // محلول ← مغلق إغلاق نهائي بيد المدير أيضاً
            flash('ticket_msg', t('tickets_closure_manager_only'),
                'alert alert-warning');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }

        // الحالة والمسؤول بضربة وحدة، منها تصفير المسؤول عند الإلغاء
        $updated = method_exists($this->ticketModel, 'updateStatusAndAssignee')
            ? $this->ticketModel->updateStatusAndAssignee(
                $ticketId, $status, $newAssignee, $changeAssignee)
            : $this->ticketModel->updateStatus($ticketId, $status);
        if ($updated && $changeAssignee
            && !method_exists($this->ticketModel, 'updateStatusAndAssignee')
            && method_exists($this->ticketModel, 'updateAssignedTo')) {
            $this->ticketModel->updateAssignedTo($ticketId, $newAssignee);
        }

        if ($updated) {
            // 1) تسجيل التحديث في الخط الزمني للتذكرة. التعليق
            // الداخلي مع حركة حالة/مسؤول ينفصل سطرين: حدث ظاهر
            // للمبلّغ بدون نص، ونص داخلي للطاقم بس، فالحركة ما
            // تختفي عن المبلّغ لأن تعليقها داخلي.
            $isInternal = $commentInternal && $comment !== ''
                && $this->canSeeInternalComments($ticket);
            $hasEvent = $oldStatus !== $status || $oldAssignee !== $newAssignee
                || $priorityChanged;
            if (method_exists($this->ticketModel, 'addUpdate')) {
                if ($isInternal && $hasEvent) {
                    $this->ticketModel->addUpdate([
                        'ticket_id'       => $ticketId,
                        'user_id'         => (int)($_SESSION['user_id'] ?? 0),
                        'old_status'      => $oldStatus,
                        'new_status'      => $status,
                        'comment'         => '',
                        'old_assignee_id' => $oldAssignee,
                        'new_assignee_id' => $newAssignee,
                        'old_priority'    => $oldPriority,
                        'new_priority'    => $priorityChanged ? $newPriority : $oldPriority,
                        'is_internal'     => 0,
                    ]);
                    $this->ticketModel->addUpdate([
                        'ticket_id'       => $ticketId,
                        'user_id'         => (int)($_SESSION['user_id'] ?? 0),
                        'old_status'      => $status,
                        'new_status'      => $status,
                        'comment'         => $comment,
                        'old_assignee_id' => $newAssignee,
                        'new_assignee_id' => $newAssignee,
                        'is_internal'     => 1,
                    ]);
                } else {
                    $this->ticketModel->addUpdate([
                        'ticket_id'       => $ticketId,
                        'user_id'         => (int)($_SESSION['user_id'] ?? 0),
                        'old_status'      => $oldStatus,
                        'new_status'      => $status,
                        'comment'         => $comment,
                        'old_assignee_id' => $oldAssignee,
                        'new_assignee_id' => $newAssignee,
                        'old_priority'    => $oldPriority,
                        'new_priority'    => $priorityChanged ? $newPriority : $oldPriority,
                        // الداخلي للطاقم بس؛ غيرهم ينكتب ظاهر للمبلّغ غصباً عنه
                        'is_internal'     => $isInternal ? 1 : 0,
                    ]);
                }
            }

            // 2) طلب تقييم جديد عند أول انتقال إلى محلول/مغلق.
            // محلول ثم مغلق دورة واحدة، وإعادة الفتح تلغي طلباً
            // لم يُجب عنه وتبقي التقييم السابق في السجل.
            $wasClosed = in_array($oldStatus, ['Closed', 'Resolved'], true);
            $isClosed = in_array($status, ['Closed', 'Resolved'], true);
            if ($wasClosed && !$isClosed
                && method_exists($this->ticketModel, 'saveClosureSolution')) {
                // دورة إغلاق جديدة تحتاج وصف حل جديد
                $this->ticketModel->saveClosureSolution($ticketId, '', $me);
            }
            if ($oldStatus !== $status && $wasClosed !== $isClosed) {
                try {
                    if (defined('APPROOT') && is_file(APPROOT . '/models/TicketSurvey.php')) {
                        require_once APPROOT . '/models/TicketSurvey.php';
                        $surveyModel = new TicketSurvey();
                        if ($isClosed) {
                            $surveyModel->triggerForClosedTicket($ticketId);
                        } else {
                            $surveyModel->invalidatePendingForReopenedTicket($ticketId);
                        }
                    }
                } catch (Throwable $e) {
                    error_log('[Tickets rating trigger] ' . $e->getMessage());
                }
            }

            // 3) تسجيل التغيير في سجل التدقيق العام (قبل / بعد)
            if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                $subj = renamedTicketSubject((string)($ticket->subject ?? ($ticket->title ?? "بلاغ #{$ticketId}")));
                ActionLog::recordDiff(
                    [
                        'module'      => 'tickets',
                        'action_type' => 'update',
                        'item_id'     => $ticketId,
                        'item_name'   => "بلاغ #{$ticketId}: {$subj}",
                        'location_id' => !empty($ticket->asset_location_id) ? (int)$ticket->asset_location_id : null,
                        'note'        => $comment === '' ? null
                            : (!empty($isInternal)
                                ? 'تحديث البلاغ — تعليق داخلي'
                                : "تحديث البلاغ — ملاحظة: {$comment}"),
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
                        'status'      => 'حالة البلاغ',
                        'assigned_to' => 'رقم المسؤول',
                    ]
                );
            }

            // أولوية وإسناد: تطبيق وتنبيه مركزي للمسند له
            if ($priorityChanged) {
                $this->applyTicketPriorityChange(
                    $ticket, $newPriority, $me, $newAssignee);
            }
            if ($assigneeChanged) {
                $updateSuffix = method_exists($this->ticketModel, 'lastUpdateId')
                    && $this->ticketModel->lastUpdateId() > 0
                    ? 'update:' . $this->ticketModel->lastUpdateId()
                    : 'update:' . time();
                $this->notifyAssignment(
                    $ticket, $oldAssignee, $newAssignee, $me, $updateSuffix);
            }

            flash('ticket_msg', t('msg_ticket_updated'));
        } else {
            flash('ticket_msg', t('msg_ticket_update_error'), 'alert alert-danger');
        }

        redirect(url('tickets/show', ['id' => $ticketId]));
        exit;
    }

    /**
     * تنفيذ قرار اعتماد الإغلاق بعد التحقق من صلاحية القرار.
     * الاعتماد يغلق ويطلق التقييم، والرفض يعيد البلاغ للعمل.
     */
    private function performClosureDecision($ticket, bool $approve, string $reason, ?string $targetOverride = null): bool
    {
        $ticketId = (int)($ticket->id ?? 0);
        $managerId = (int)($ticket->closure_approval_manager_id ?? 0);
        $assigneeId = (int)($ticket->assigned_to ?? 0);
        $requestedBy = (int)($ticket->closure_requested_by ?? 0);
        $target = in_array($targetOverride, ['Resolved', 'Closed'], true)
            ? $targetOverride
            : ($this->normalizeTicketStatus($ticket->closure_target_status ?? '')
                ?: 'Resolved');
        $oldStatus = $this->normalizeTicketStatus($ticket->status ?? '')
            ?: trim((string)($ticket->status ?? 'Open'));
        $me = (int)($_SESSION['user_id'] ?? 0);
        $actorName = trim((string)($_SESSION['user_name'] ?? ''));
        if ($actorName === '') {
            try {
                $actor = $this->userModel->getUserById($me);
                $actorName = trim((string)($actor->name ?? $actor->username ?? ''));
            } catch (Throwable $e) {
            }
        }
        $done = method_exists($this->ticketModel, 'decideClosureApproval')
            && $this->ticketModel->decideClosureApproval(
                $ticketId, $managerId, $assigneeId, $approve,
                $me, $actorName, $reason, $target,
                (function_exists('isSuperAdmin') && isSuperAdmin())
                    || ($me !== $managerId && $this->isClosureManagerRole($ticket)));
        if (!$done) {
            flash('ticket_msg', t('tickets_closure_not_allowed'),
                'alert alert-danger');
            return false;
        }
        $newStatus = $approve ? $target : 'In Progress';
        if (method_exists($this->ticketModel, 'addUpdate')) {
            $this->ticketModel->addUpdate([
                'ticket_id' => $ticketId,
                'user_id' => $me,
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'comment' => $approve
                    ? t('tickets_closure_approved_note')
                        . ($reason !== '' ? "\n" . $reason : '')
                    : t('tickets_closure_rejected_note', ['reason' => $reason]),
                'old_assignee_id' => $assigneeId > 0 ? $assigneeId : null,
                'new_assignee_id' => $assigneeId > 0 ? $assigneeId : null,
                'is_internal' => 1,
            ]);
        }
        if ($approve) {
            try {
                if (defined('APPROOT') && is_file(APPROOT . '/models/TicketSurvey.php')) {
                    require_once APPROOT . '/models/TicketSurvey.php';
                    (new TicketSurvey())->triggerForClosedTicket($ticketId);
                }
            } catch (Throwable $e) {
                error_log('[Tickets closure rating trigger] ' . $e->getMessage());
            }
        }
        if (!class_exists('ActionLog') && defined('APPROOT')
            && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }
        if (class_exists('ActionLog')) {
            ActionLog::recordDiff(
                [
                    'module' => 'tickets',
                    'action_type' => 'update',
                    'item_id' => $ticketId,
                    'item_name' => 'بلاغ #' . $ticketId . ': '
                        . renamedTicketSubject((string)($ticket->subject ?? '')),
                    'location_id' => !empty($ticket->asset_location_id)
                        ? (int)$ticket->asset_location_id : null,
                    'note' => $approve
                        ? 'اعتماد المدير المباشر إغلاق بلاغ عاجل'
                        : 'رفض المدير المباشر إغلاق بلاغ عاجل وإعادته للعمل',
                ],
                ['status' => $oldStatus, 'closure_approval' => 'بانتظار الاعتماد'],
                ['status' => $newStatus, 'closure_approval' => $approve ? 'معتمد' : 'مرفوض'],
                ['status' => 'حالة البلاغ', 'closure_approval' => 'اعتماد الإغلاق']
            );
        }
        // تنبيهات مركزية مسجلة (جرس + بريد مرة وحدة لكل دورة):
        // الرفض للفني/طالب الإغلاق مع السبب، والاعتماد لهما
        // ولمقدم البلاغ/المطلوب له والمستفيد.
        $cycleKey = 'ticket_closure_decision:' . $ticketId . ':'
            . hash('sha256', (string)($ticket->closure_requested_at ?? '')
                . '|' . $managerId . '|' . ($approve ? 'approved' : 'rejected'));
        $subjectText = renamedTicketSubject((string)($ticket->subject ?? ''));
        $notified = [];
        $staffRecipients = array_values(array_unique(array_filter(
            [$assigneeId, $requestedBy], fn($id) => $id > 0 && $id !== $me)));
        foreach ($staffRecipients as $recipientId) {
            $notified[$recipientId] = true;
            $this->notifyTicketEvent(
                $approve ? 'ticket_closure_approved' : 'ticket_closure_rejected',
                $ticket, $recipientId,
                $approve
                    ? t('tickets_closure_approved')
                    : t('tickets_notify_closure_rejected_title', ['id' => $ticketId]),
                $subjectText . ($approve ? '' : "\n" . t('tickets_closure_rejected_note', [
                    'reason' => $reason,
                ])),
                $cycleKey . ':' . $recipientId,
                ['level' => $approve ? 'info' : 'warning']
            );
        }
        if ($approve) {
            $requesterRecipients = array_values(array_unique(array_filter(
                [(int)($ticket->created_by ?? 0),
                 (int)($ticket->requested_for_user_id ?? 0)],
                fn($id) => $id > 0 && $id !== $me && !isset($notified[$id]))));
            foreach ($requesterRecipients as $recipientId) {
                $notified[$recipientId] = true;
                $this->notifyTicketEvent(
                    'ticket_closure_approved', $ticket, $recipientId,
                    t('tickets_closure_approved'),
                    t('tickets_notify_closure_approved_message', [
                        'subject' => $subjectText]),
                    $cycleKey . ':requester:' . $recipientId
                );
            }
            // مستفيد بلا حساب (باركود): بريد مركزي بلا جرس،
            // بلا أي رقم أو نص داخلي
            $beneficiaryEmail = trim((string)($ticket->reporter_email ?? ''));
            if ($beneficiaryEmail === '' && (int)($ticket->beneficiary_id ?? 0) > 0) {
                try {
                    $beneficiary = $this->model('Beneficiary')
                        ->getById((int)$ticket->beneficiary_id);
                    $beneficiaryEmail = trim((string)($beneficiary->email ?? ''));
                } catch (Throwable $e) {
                    $beneficiaryEmail = '';
                }
            }
            if ($beneficiaryEmail !== '' && str_contains($beneficiaryEmail, '@')) {
                $this->notifyTicketEvent(
                    'ticket_closure_approved', $ticket, 0,
                    t('tickets_closure_approved'),
                    t('tickets_notify_closure_approved_message', [
                        'subject' => $subjectText]),
                    $cycleKey . ':beneficiary:' . hash('sha256', mb_strtolower($beneficiaryEmail)),
                    ['recipient_email' => $beneficiaryEmail, 'show_in_bell' => false]
                );
            }
        }
        flash('ticket_msg', t($approve
            ? 'tickets_closure_approved' : 'tickets_closure_rejected'));
        return true;
    }

    /** قرار المدير المباشر أو المشرف العام في اعتماد إغلاق بلاغ عاجل. */
    public function closure_decision()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('tickets/index'));
            exit;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('tickets/index'));
        }
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $decision = trim((string)($_POST['decision'] ?? ''));
        $reason = mb_substr(trim((string)($_POST['closure_reason'] ?? $_POST['reason'] ?? '')), 0, 500);
        $ticket = $ticketId > 0 ? $this->ticketModel->getTicketById($ticketId) : null;
        if (!$ticket || !$this->canAccessTicket($ticket)
            || (int)($ticket->closure_approval_manager_id ?? 0) <= 0
            || !$this->isClosureDecider($ticket)) {
            flash('access_denied', t('tickets_closure_not_allowed'),
                'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }
        if (!in_array($decision, ['approve', 'reject'], true)) {
            flash('ticket_msg', t('msg_ticket_incomplete'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        if ($decision === 'reject' && $reason === '') {
            flash('ticket_msg', t('tickets_closure_reason_required'),
                'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        $this->performClosureDecision($ticket, $decision === 'approve', $reason);
        redirect(url('tickets/show', ['id' => $ticketId]));
        exit;
    }

    /**
     * خانة المحادثة أسفل صفحة البلاغ: تحديث ظاهر للمبلّغ أو تعليق
     * داخلي للطاقم، مع صورة اختيارية تنحفظ كمرفق بنفس الظهور.
     * أي طرف يقدر يفتح البلاغ يقدر يكتب؛ الداخلي للطاقم بس بالخادم.
     */
    public function comment()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('tickets/index'));
            exit;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('tickets/index'));
        }
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $comment = trim((string)($_POST['comment'] ?? ''));
        $ticket = $ticketId > 0 ? $this->ticketModel->getTicketById($ticketId) : null;
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_edit'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }
        $showUrl = url('tickets/show', ['id' => $ticketId]) . '#ticket-conversation';
        $hasFiles = $this->hasPostedTicketFiles();
        if ($comment === '' && !$hasFiles) {
            flash('ticket_msg', t('msg_ticket_comment_empty'), 'alert alert-warning');
            redirect($showUrl);
            exit;
        }
        if (mb_strlen($comment) > 5000) {
            $comment = mb_substr($comment, 0, 5000);
        }
        // الداخلية للطاقم بس بالخادم، ومرفقات التعليق تتبعها
        $isInternal = (($_POST['visibility'] ?? '') === 'internal')
            && $this->canSeeInternalComments($ticket);
        if ($hasFiles) {
            $fileError = $this->validateTicketFiles();
            if ($fileError !== '') {
                flash('ticket_msg', $fileError, 'alert alert-danger');
                redirect($showUrl);
                exit;
            }
        }

        // التعليق أولاً حتى ترتبط مرفقاته به (update_id) وتظهر
        // داخل فقاعته؛ وملفات بلا نص تُنشئ تحديثاً فارغاً حاملاً لها
        $saved = true;
        $updateId = 0;
        if (method_exists($this->ticketModel, 'addUpdate')) {
            $saved = $this->ticketModel->addUpdate([
                'ticket_id'       => $ticketId,
                'user_id'         => (int)($_SESSION['user_id'] ?? 0),
                'old_status'      => (string)($ticket->status ?? ''),
                'new_status'      => (string)($ticket->status ?? ''),
                'comment'         => $comment,
                'old_assignee_id' => !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null,
                'new_assignee_id' => !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null,
                'is_internal'     => $isInternal ? 1 : 0,
            ]);
            $updateId = $saved && method_exists($this->ticketModel, 'lastUpdateId')
                ? (int)$this->ticketModel->lastUpdateId() : 0;
        }
        $photoResult = ['saved' => 0, 'failed' => []];
        if ($saved && $hasFiles) {
            $photoResult = $this->saveTicketFiles(
                $ticketId, false, $isInternal, $updateId);
            if ($photoResult['saved'] === 0 && $comment === '') {
                flash('ticket_msg', t('msg_ticket_attachments_failed', [
                    'files' => implode('، ', $photoResult['failed']),
                ]), 'alert alert-danger');
                redirect($showUrl);
                exit;
            }
        }

        if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'tickets',
                'action_type' => 'update',
                'item_id'     => $ticketId,
                'item_name'   => 'بلاغ #' . $ticketId . ': ' . renamedTicketSubject((string)($ticket->subject ?? '')),
                'location_id' => !empty($ticket->asset_location_id) ? (int)$ticket->asset_location_id : null,
                // نص الداخلي ما يدخل سجل الحركات أبداً
                'note'        => $isInternal ? 'تعليق داخلي على البلاغ' : 'تحديث ظاهر للمبلّغ على البلاغ',
            ]);
        }

        // تنبيه المشاركين مركزياً: العام للمقدم/المنشئ/المسند له،
        // والداخلي للطاقم منهم فقط (ومدير الاعتماد/الإحالة)، دون
        // كاتب التعليق ودون نص التعليق أو أي رقم بالتنبيه نفسه
        if ($saved && $comment !== '') {
            $me = (int)($_SESSION['user_id'] ?? 0);
            $participants = [
                (int)($ticket->created_by ?? 0),
                (int)($ticket->requested_for_user_id ?? 0),
                (int)($ticket->assigned_to ?? 0),
            ];
            if ($isInternal) {
                $participants[] = (int)($ticket->closure_approval_manager_id ?? 0);
                $participants[] = (int)($ticket->manager_escalated_to ?? 0);
            }
            $participants = array_values(array_unique(array_filter(
                $participants, fn($id) => $id > 0 && $id !== $me)));
            $updateSuffix = method_exists($this->ticketModel, 'lastUpdateId')
                && $this->ticketModel->lastUpdateId() > 0
                ? (string)$this->ticketModel->lastUpdateId() : (string)time();
            foreach ($participants as $recipientId) {
                if ($isInternal && !$this->isStaffUserId($recipientId, $ticket)) {
                    continue;
                }
                $this->notifyTicketEvent(
                    $isInternal ? 'ticket_internal_comment' : 'ticket_comment',
                    $ticket, $recipientId,
                    t($isInternal
                        ? 'tickets_notify_internal_comment_title'
                        : 'tickets_notify_comment_title', ['id' => $ticketId]),
                    t('tickets_notify_comment_message', [
                        'subject' => renamedTicketSubject((string)($ticket->subject ?? ''))]),
                    'ticket_comment:' . $ticketId . ':' . $updateSuffix . ':' . $recipientId
                );
            }
        }

        if (!$saved) {
            flash('ticket_msg', t('msg_ticket_update_error'), 'alert alert-danger');
        } elseif ($photoResult['failed'] !== []) {
            flash('ticket_msg', t('msg_ticket_attachments_partial_failed', [
                'files' => implode('، ', $photoResult['failed']),
            ]), 'alert alert-warning');
        } else {
            flash('ticket_msg', t($isInternal ? 'msg_ticket_internal_saved' : 'msg_ticket_comment_saved'));
        }
        redirect($showUrl);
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
            redirect(url('tickets/index'));
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('tickets/index'));
        }

        $ticketId = isset($_POST['ticket_id']) ? (int)$_POST['ticket_id'] : 0;
        $team     = $this->sanitizeDepartmentForSection(
            $this->normalizeDepartment((string)($_POST['team'] ?? '')) ?? ''
        );
        $comment  = trim((string)($_POST['comment'] ?? ''));

        if ($ticketId <= 0 || $team === '') {
            flash('ticket_msg', t('msg_ticket_escalation_incomplete'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_escalate'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }

        // إحالة لقسم آخر تلغي طلب اعتماد إغلاق معلّقاً ووصف الحل:
        // لا يملكها إلا صاحب قرار الاعتماد نفسه، مثل تحديث الحالة،
        // وإلا ألغى طالب الإغلاق قرار مديره المنتظر بنفسه
        if ((int)($ticket->closure_approval_manager_id ?? 0) > 0
            && !$this->isClosureDecider($ticket)) {
            flash('ticket_msg', t('tickets_closure_already_pending'),
                'alert alert-warning');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }

        // التصعيد لقسم يخالف مكان التذكرة ممنوع: المكان هو المرجع،
        // وإلا اختفت التذكرة عن مسؤول قسم مكانها.
        if (function_exists('departmentTicketPlaceSections')
            && function_exists('departmentScopeDepartmentSection')) {
            if (empty($ticket->places) && method_exists($this->ticketModel, 'getPlacesForTicket')) {
                try {
                    $ticket->places = $this->ticketModel->getPlacesForTicket($ticketId);
                } catch (Throwable $e) {
                    $ticket->places = [];
                }
            }
            $placeSections = departmentTicketPlaceSections($ticket);
            $teamSection = departmentScopeDepartmentSection($team);
            if (count($placeSections) === 1 && $teamSection !== null
                && $teamSection !== $placeSections[0]) {
                flash('access_denied', t('msg_ticket_department_isolation'), 'alert alert-danger');
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
        }

        // التصعيد يغيّر القسم وحالة البلاغ نفسها لـ Escalated
        // بضربة وحدة، مو بس سطر بالخط الزمني وحالته تبقى قديمة
        $oldStatusRaw = trim((string)($ticket->status ?? ''));
        $oldStatus = $this->normalizeTicketStatus($oldStatusRaw) ?? $oldStatusRaw;
        $oldTeam = trim((string)($ticket->team ?? ''));
        $oldTeamCode = function_exists('mapTicketDepartmentCode') && $oldTeam !== ''
            ? mapTicketDepartmentCode($oldTeam) : $oldTeam;
        if ($oldStatus === 'Escalated' && $oldTeamCode === $team) {
            flash('ticket_msg', t('tickets_department_same'), 'alert alert-warning');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        $assigneeId = !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null;
        if (method_exists($this->ticketModel, 'updateTeam')) {
            $escalated = $this->ticketModel->updateTeam($ticketId, $team, 'Escalated');
            if (!$escalated) {
                flash('ticket_msg', t('msg_ticket_update_error'), 'alert alert-danger');
                redirect(url('tickets/show', ['id' => $ticketId]));
                exit;
            }
        } else {
            flash('ticket_msg', t('msg_ticket_escalation_disabled'), 'alert alert-warning');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }

        // إحالة بلاغ محلول/مغلق إعادة فتح له: طلب تقييم لم يُجب
        // عنه يُلغى مثل إعادة الفتح من تحديث الحالة، فلا يبقى
        // نموذج تقييم ظاهراً على بلاغ لم يعد محلولاً.
        if (in_array($oldStatus, ['Closed', 'Resolved'], true)) {
            try {
                if (defined('APPROOT') && is_file(APPROOT . '/models/TicketSurvey.php')) {
                    require_once APPROOT . '/models/TicketSurvey.php';
                    (new TicketSurvey())->invalidatePendingForReopenedTicket($ticketId);
                }
            } catch (Throwable $e) {
                error_log('[Tickets rating escalate] ' . $e->getMessage());
            }
        }

        if (method_exists($this->ticketModel, 'addUpdate')) {
            $this->ticketModel->addUpdate([
                'ticket_id'       => $ticketId,
                'user_id'         => (int)($_SESSION['user_id'] ?? 0),
                'old_status'      => $oldStatus,
                'new_status'      => 'Escalated',
                'comment'         => ($comment !== '') ? $comment : ('أُحيل البلاغ إلى: ' . (function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel((string)$team) : $team)),
                'old_assignee_id' => $assigneeId,
                'new_assignee_id' => $assigneeId,
                'is_internal'     => 0,
            ]);
        }

        if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }
        if (class_exists('ActionLog')) {
            $subj = renamedTicketSubject((string)($ticket->subject ?? "بلاغ #{$ticketId}"));
            ActionLog::record([
                'module'      => 'tickets',
                'action_type' => 'update',
                'item_id'     => $ticketId,
                'item_name'   => "إحالة بلاغ #{$ticketId}: {$subj}",
                'location_id' => !empty($ticket->asset_location_id) ? (int)$ticket->asset_location_id : null,
                'note'        => 'إحالة البلاغ إلى قسم (' . (function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel((string)$team) : $team) . ')' . ($comment !== '' ? " — {$comment}" : ''),
            ]);
        }

        // تنبيه مسؤولي القسم الجديد مركزياً عند تحويل القسم فعلاً
        if ($oldTeamCode !== $team) {
            $me = (int)($_SESSION['user_id'] ?? 0);
            $deptLabel = function_exists('ticketDepartmentLabel')
                ? ticketDepartmentLabel((string)$team) : (string)$team;
            foreach ($this->departmentManagerRecipients((string)$team, $ticket, $me) as $recipientId) {
                $this->notifyTicketEvent(
                    'ticket_department_transferred', $ticket, $recipientId,
                    t('tickets_notify_department_title', ['id' => $ticketId]),
                    t('tickets_notify_department_message', [
                        'subject' => renamedTicketSubject((string)($ticket->subject ?? '')),
                        'department' => $deptLabel]),
                    'ticket_department:' . $ticketId . ':' . $team . ':'
                        . $recipientId . ':' . time(),
                    ['level' => 'warning']
                );
            }
        }

        flash('ticket_msg', t('msg_ticket_escalated'));
        redirect(url('tickets/show', ['id' => $ticketId]));
        exit;
    }

    /**
     * تعديل عنوان/وصف البلاغ خادمياً (الواجهة مرحلة لاحقة):
     * صلاحية tickets.edit وCSRF وحدث سجل، بدون تخزين نص الوصف
     * القديم/الجديد بسجل الحركات العام.
     */
    public function edit_details()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('tickets/index'));
            exit;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('tickets/index'));
        }
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $ticket = $ticketId > 0 ? $this->ticketModel->getTicketById($ticketId) : null;
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_edit'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }
        $canEdit = (function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('can') && can('tickets.edit'));
        if (!$canEdit) {
            flash('access_denied', t('msg_ticket_no_perm_edit'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        $subject = renamedTicketSubject(trim((string)($_POST['subject'] ?? '')));
        $description = trim((string)($_POST['description'] ?? ''));
        if ($subject === '' || $description === ''
            || mb_strlen($subject) > 190 || mb_strlen($description) > 10000) {
            flash('ticket_msg', t('msg_ticket_incomplete'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        $oldSubject = (string)($ticket->subject ?? '');
        $oldDescription = (string)($ticket->description ?? '');
        if ($subject === $oldSubject && $description === $oldDescription) {
            flash('ticket_msg', t('msg_ticket_details_saved'));
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        $saved = method_exists($this->ticketModel, 'updateSubjectDescription')
            && $this->ticketModel->updateSubjectDescription($ticketId, $subject, $description);
        if (!$saved) {
            flash('ticket_msg', t('msg_ticket_update_error'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        $me = (int)($_SESSION['user_id'] ?? 0);
        if (method_exists($this->ticketModel, 'addUpdate')) {
            $this->ticketModel->addUpdate([
                'ticket_id' => $ticketId, 'user_id' => $me,
                'old_status' => (string)($ticket->status ?? ''),
                'new_status' => (string)($ticket->status ?? ''),
                'comment' => t('tickets_details_edited_note'),
                'old_assignee_id' => !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null,
                'new_assignee_id' => !empty($ticket->assigned_to) ? (int)$ticket->assigned_to : null,
                'is_internal' => 0,
            ]);
        }
        if (!class_exists('ActionLog') && defined('APPROOT')
            && is_file(APPROOT . '/models/ActionLog.php')) {
            require_once APPROOT . '/models/ActionLog.php';
        }
        if (class_exists('ActionLog')) {
            ActionLog::recordDiff(
                ['module' => 'tickets', 'action_type' => 'update',
                 'item_id' => $ticketId,
                 'item_name' => 'بلاغ #' . $ticketId . ': ' . $subject,
                 'location_id' => !empty($ticket->asset_location_id)
                     ? (int)$ticket->asset_location_id : null,
                 'note' => 'تعديل عنوان/وصف البلاغ'],
                ['subject' => renamedTicketSubject($oldSubject),
                 'description_length' => (string)mb_strlen($oldDescription)],
                ['subject' => $subject,
                 'description_length' => (string)mb_strlen($description)],
                ['subject' => 'عنوان البلاغ',
                 'description_length' => 'طول الوصف (حرف)']
            );
        }
        flash('ticket_msg', t('msg_ticket_details_saved'));
        redirect(url('tickets/show', ['id' => $ticketId]));
        exit;
    }

    public function upload()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('tickets/index'));
            exit;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf(url('tickets/index'));
        }

        $ticketId = isset($_POST['ticket_id']) ? (int)$_POST['ticket_id'] : 0;
        if ($ticketId <= 0) {
            redirect(url('tickets/index'));
            exit;
        }

        $ticket = $this->ticketModel->getTicketById($ticketId);
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_upload'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }

        if (!$this->hasPostedTicketFiles()) {
            flash('ticket_msg', t('msg_ticket_no_files'), 'alert alert-warning');
            redirect(url('tickets/show', ['id' => $ticketId]) . '#ticket-attachments');
            exit;
        }
        $fileError = $this->validateTicketFiles();
        if ($fileError !== '') {
            flash('ticket_msg', $fileError, 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]) . '#ticket-attachments');
            exit;
        }
        // خيار داخلي للطاقم بس بالخادم، مثل تعليق المحادثة
        $isInternal = (($_POST['visibility'] ?? '') === 'internal')
            && $this->canSeeInternalComments($ticket);
        $result = $this->saveTicketFiles($ticketId, false, $isInternal);

        if ($result['saved'] > 0 && $result['failed'] === []) {
            flash('ticket_msg', t('msg_ticket_attachments_uploaded'));
        } elseif ($result['saved'] > 0) {
            flash('ticket_msg', t('msg_ticket_attachments_partial_failed', [
                'files' => implode('، ', $result['failed']),
            ]), 'alert alert-warning');
        } elseif ($result['failed'] !== []) {
            flash('ticket_msg', t('msg_ticket_attachments_failed', [
                'files' => implode('، ', $result['failed']),
            ]), 'alert alert-warning');
        } else {
            flash('ticket_msg', t('msg_ticket_no_file_uploaded'), 'alert alert-warning');
        }

        redirect(url('tickets/show', ['id' => $ticketId]) . '#ticket-attachments');
        exit;
    }

    /** تقديم مرفق تذكرة عبر المتحكم فقط بعد التحقق من الوصول للتذكرة */
    public function attachment()
    {
        $deny = function (int $code, string $text): void {
            http_response_code($code);
            header('Content-Type: text/plain; charset=UTF-8');
            header('X-Content-Type-Options: nosniff');
            echo $text;
            exit;
        };
        $id = (int)($_GET['id'] ?? 0);
        $att = ($id > 0 && method_exists($this->ticketModel, 'getAttachmentById'))
            ? $this->ticketModel->getAttachmentById($id) : null;
        if (!$att) $deny(404, 'Not found');
        $field = fn(string $k) => is_array($att) ? ($att[$k] ?? null) : ($att->$k ?? null);
        $ticketId = (int)$field('ticket_id');
        $ticket = $ticketId > 0 ? $this->ticketModel->getTicketById($ticketId) : null;
        if (!$ticket) $deny(404, 'Not found');
        if (!$this->canAccessTicket($ticket)) $deny(403, 'Forbidden');
        // مرفق داخلي أو مرفق تعليق داخلي: ما ينفتح لغير الطاقم
        // ولو عرف رابطه، حتى لو عمود داخليته صفر
        if ((!empty($field('is_internal')) || !empty($field('update_is_internal')))
            && !$this->canSeeInternalComments($ticket)) {
            $deny(404, 'Not found');
        }
        $full = $this->resolveTicketAttachmentPath((string)$field('file_path'), $ticketId);
        if ($full === null || !is_file($full)) $deny(404, 'Not found');
        $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION));
        $mimeMap = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png',
            'webp' => 'image/webp', 'gif' => 'image/gif',
            'pdf' => 'application/pdf', 'txt' => 'text/plain; charset=UTF-8',
        ];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';
        $disposition = isset($mimeMap[$ext]) ? 'inline' : 'attachment';
        $downloadName = trim((string)($field('original_name') ?? ''));
        if ($downloadName === '') $downloadName = basename($full);
        $downloadName = (string)preg_replace('/["\r\n\\\\]/', '_', $downloadName);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($full));
        header('Content-Disposition: ' . $disposition . '; filename="' . $downloadName
            . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }

    /** حل مسار مرفق: الجديد storage/tickets أو القديم public/uploads/tickets، باحتواء صارم */
    private function resolveTicketAttachmentPath(string $path, int $ticketId): ?string
    {
        $path = str_replace('\\', '/', trim($path));
        $root = defined('APPROOT') ? dirname(APPROOT) : dirname(__DIR__, 2);
        if (preg_match('#(^|/)storage/tickets/ticket_(\d+)/([A-Za-z0-9._-]+)$#', $path, $m)) {
            $dir = $root . '/storage/tickets/ticket_' . $ticketId . '/';
        } elseif (preg_match('#(^|/)(?:public/)?uploads/tickets/ticket_(\d+)/([A-Za-z0-9._-]+)$#', $path, $m)) {
            $dir = $root . '/public/uploads/tickets/ticket_' . $ticketId . '/';
        } else {
            return null;
        }
        if ((int)$m[2] !== $ticketId) return null;
        $base = $m[3];
        if ($base === '.' || $base === '..' || basename($base) !== $base) return null;
        $realDir = realpath($dir);
        $realFile = realpath($dir . $base);
        if ($realDir === false || $realFile === false) return null;
        if (strpos($realFile, rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR) !== 0) return null;
        return $realFile;
    }

    /** تعليم مكان واحد في التذكرة كمنجز/قيد الانتظار (POST + CSRF) */
    public function toggle_place()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('tickets/index'));
            exit;
        }
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        // فشل CSRF يرجع لصفحة البلاغ نفسها برسالة واضحة يقدر يعيد
        // المحاولة منها، مو لقائمة البلاغات كأن الزر طرده برا
        if (function_exists('verify_csrf')) {
            verify_csrf($ticketId > 0
                ? url('tickets/show', ['id' => $ticketId])
                : url('tickets/index'));
        }

        // النوع المرسل تلميح بس: الموديل يحسم النوع الفعلي من صف
        // المكان، فمكان أعيد تصنيفه ما يكسر الزر بنوع قديم، ومعرّف
        // صف الربط (junction_id) يطابق الصف نفسه لو وصل
        $placeType = in_array(($_POST['place_type'] ?? ''),
            ['lab', 'classroom', 'warehouse', 'office', 'warehouses_offices'], true)
            ? (string)$_POST['place_type'] : '';
        $placeId = (int)($_POST['place_id'] ?? 0);
        $junctionId = (int)($_POST['junction_id'] ?? 0);
        $status = in_array(($_POST['status'] ?? ''), ['done', 'pending'], true)
            ? (string)$_POST['status'] : '';

        $ticket = $ticketId > 0 ? $this->ticketModel->getTicketById($ticketId) : null;
        if (!$this->canAccessTicket($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_edit'), 'alert alert-danger');
            redirect(url('tickets/index'));
            exit;
        }
        if (!$this->canToggleTicketPlace($ticket)) {
            flash('access_denied', t('msg_ticket_no_perm_edit'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }
        if ($status === '' || ($placeId <= 0 && $junctionId <= 0)
            || ($placeType === '' && $junctionId <= 0)
            || !method_exists($this->ticketModel, 'setPlaceStatus')) {
            flash('ticket_msg', t('msg_ticket_place_not_found'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }

        $place = $this->ticketModel->setPlaceStatus(
            $ticketId, $placeType, $placeId, $status, $junctionId);
        if (!$place) {
            flash('ticket_msg', t('msg_ticket_place_not_found'), 'alert alert-danger');
            redirect(url('tickets/show', ['id' => $ticketId]));
            exit;
        }

        $placeLabel = (string)($place->label ?? ('#' . (int)($place->place_id ?? $placeId)));
        $note = ($status === 'done' ? 'تم إنجاز المكان: ' : 'أُعيد المكان إلى قائمة غير المنجزة: ') . $placeLabel;
        // التعليم انحفظ خلاص: فشل سجل النشاط ما يقلبه خطأ بالعرض
        try {
            if (method_exists($this->ticketModel, 'addUpdate')) {
                $this->ticketModel->addUpdate([
                    'ticket_id'  => $ticketId,
                    'user_id'    => (int)($_SESSION['user_id'] ?? 0),
                    'old_status' => (string)($ticket->status ?? ''),
                    'new_status' => (string)($ticket->status ?? ''),
                    'comment'    => $note,
                ]);
            }
            if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'tickets',
                    'action_type' => 'update',
                    'item_id'     => $ticketId,
                    'item_name'   => 'بلاغ #' . $ticketId . ': ' . renamedTicketSubject((string)($ticket->subject ?? '')),
                    'location_id' => !empty($ticket->asset_location_id) ? (int)$ticket->asset_location_id : null,
                    'note'        => $note,
                ]);
            }
        } catch (Throwable $e) {
            error_log('[Tickets toggle_place activity] ' . $e->getMessage());
        }

        flash('ticket_msg', t('msg_ticket_place_updated'));
        redirect(url('tickets/show', ['id' => $ticketId]));
        exit;
    }

    /**
     * AJAX: تحذير تكرار — تذاكر مفتوحة لنفس الأماكن ونفس القسم/عنوان مشابه.
     * تحذير فقط ولا يمنع الإنشاء أبداً. POST + CSRF + نطاق الأماكن والتذاكر.
     */
    public function duplicates()
    {
        header('Content-Type: application/json; charset=utf-8');
        $deny = function (int $code): void {
            http_response_code($code);
            echo json_encode(['ok' => false, 'duplicates' => []]);
            exit;
        };
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') $deny(405);
        $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
        $postToken = (string)($_POST['csrf_token'] ?? '');
        if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) $deny(403);
        if (function_exists('can') && !can('tickets.create')
            && !(function_exists('isSuperAdmin') && isSuperAdmin())) $deny(403);

        $postedLabIds = is_array($_POST['lab_ids'] ?? null) ? $_POST['lab_ids'] : [];
        $postedRoomIds = is_array($_POST['classroom_ids'] ?? null) ? $_POST['classroom_ids'] : [];
        $postedWoIds = is_array($_POST['warehouse_office_ids'] ?? null) ? $_POST['warehouse_office_ids'] : [];
        // أماكن خارج النطاق تُتجاهل بصمت هنا (التحذير لا يسرّب ولا يمنع)
        $available = $this->getPlacesForForm();
        $validLabs = array_map(fn($l) => (int)$l->id, $available['labs']);
        $validRooms = array_map(fn($r) => (int)$r->id, $available['classrooms']);
        $validWo = array_map(fn($r) => (int)$r->id, $available['warehouses_offices'] ?? []);
        $postedLabIds = array_values(array_intersect(array_map('intval', $postedLabIds), $validLabs));
        $postedRoomIds = array_values(array_intersect(array_map('intval', $postedRoomIds), $validRooms));
        $postedWoIds = array_values(array_intersect(array_map('intval', $postedWoIds), $validWo));
        [$places] = $this->resolvePlaces($postedLabIds, $postedRoomIds, $available, $postedWoIds);
        if ($places === []) {
            echo json_encode(['ok' => true, 'duplicates' => []]);
            exit;
        }
        $team = $this->normalizeDepartment((string)($_POST['team'] ?? '')) ?? trim((string)($_POST['team'] ?? ''));
        $subject = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 190);
        $rows = method_exists($this->ticketModel, 'findOpenDuplicates')
            ? $this->ticketModel->findOpenDuplicates($places, $team, $subject)
            : [];

        $selectedKeys = array_map(fn($p) => $p['type'] . ':' . $p['id'], $places);
        $out = [];
        foreach ((array)$rows as $r) {
            $matched = [];
            foreach (($r->places ?? []) as $p) {
                if (in_array($p->place_type . ':' . $p->place_id, $selectedKeys, true)) $matched[] = (string)$p->label;
            }
            $out[] = [
                'id' => (int)$r->id,
                'ticket_no' => (string)($r->ticket_no ?? ('TCK-' . str_pad((string)(int)$r->id, 6, '0', STR_PAD_LEFT))),
                'subject' => renamedTicketSubject((string)($r->subject ?? '')),
                'status' => (string)($r->status ?? ''),
                'team' => function_exists('ticketDepartmentLabel') ? ticketDepartmentLabel((string)($r->team ?? '')) : (string)($r->team ?? ''),
                'created_at' => (string)($r->created_at ?? ''),
                'places' => array_values(array_unique($matched)),
                'url' => absoluteUrl('tickets/show', ['id' => (int)$r->id]),
            ];
        }
        echo json_encode(['ok' => true, 'duplicates' => $out], JSON_UNESCAPED_UNICODE);
        exit;
    }
}