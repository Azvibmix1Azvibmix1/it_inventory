<?php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class ReportsController extends Controller
{
    private $reportModel;
    private $officialReportModel;

    public function __construct()
    {
        // فتح تقرير بانتظار اعتمادك وحسمه لا يشترطان reports.view:
        // المسؤول المطلوب منه الاعتماد قد لا يملكها بدور مخصص،
        // والنموذج وقرار الاعتماد يتحققان من هويته بنفسهما.
        $routeKey = strtolower(trim(str_replace('\\', '/', (string)($_GET['page'] ?? '')), '/'));
        $approvalRoute = in_array($routeKey,
            ['reports/official_form', 'reports/official_approval_decision'], true)
            && (int)($_SESSION['user_id'] ?? 0) > 0;
        if ($approvalRoute) {
            $this->reportModel = $this->model('Report');
            return;
        }
        if (function_exists('requireCan')) {
            requireCan('reports.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.view', 'dashboard/index');
        } elseif (function_exists('isLoggedIn') && !isLoggedIn()) {
            redirect(url('login'));
            exit;
        }

        $this->reportModel = $this->model('Report');
    }

    /**
     * استخراج قيمة حقل من صف سواء كان مصفوفة أو كائناً
     */
    private function extractField($row, string $key)
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }
        if (is_object($row)) {
            return $row->$key ?? null;
        }
        return null;
    }

    /**
     * تصفية قائمة المواقع المنسدلة حسب نطاق المواقع المصرح به للدور
     */
    private function getScopedLocationsList(): array
    {
        $all = method_exists($this->reportModel, 'getLocationsList')
            ? ($this->reportModel->getLocationsList() ?: [])
            : [];

        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if (!is_array($allowedLocs)) {
            return $all;
        }

        if (empty($allowedLocs)) {
            return [];
        }

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
        return array_values(array_filter($all, function ($loc) use ($cleanIds) {
            $lid = (int)($this->extractField($loc, 'id') ?? 0);
            return $lid > 0 && in_array($lid, $cleanIds, true);
        }));
    }

    /**
     * تصفية بيانات التقرير (الصفوف والملخص) وفق نطاق المواقع والصلاحيات.
     * المطابقة بالمعرّفات فقط: لا اسم موقع (موقع آخر بنفس الاسم خارج
     * النطاق كان يتسرب) ولا اسم منشئ (موظف آخر بنفس الاسم). معرّفات
     * مواقع البلاغ (موقعه/جهازه/أماكنه) تأتي من النموذج، فتسري
     * القاعدة نفسها على العرض والطباعة والتصدير. $scopedLocations
     * يبقى بالواجهة للتوافق مع المستدعين، ولا يُستخدم للمطابقة.
     */
    /**
     * اسم المسؤول يطلع للطاقم (تعديل/تعيين أو مدير/مشرف، والمحاضر
     * مستثنى) ولمن عنده users.view وللمسؤول نفسه بس — نفس قاعدة
     * TicketsController::canSeeAssigneeName.
     */
    private function canSeeAssigneeNames(): bool
    {
        if (function_exists('isLecturer') && isLecturer()) {
            return false;
        }
        if ((function_exists('isSuperAdmin') && isSuperAdmin())
            || (function_exists('isManager') && isManager())) {
            return true;
        }
        return function_exists('can')
            && (can('tickets.edit') || can('tickets.assign') || can('users.view'));
    }

    /** حجب اسم/معرّف مسؤول غيرك عن غير المخولين بالصفوف المعروضة */
    private function maskReportAssignees(array $rows): array
    {
        if ($this->canSeeAssigneeNames()) {
            return $rows;
        }
        $me = (int)($_SESSION['user_id'] ?? 0);
        foreach ($rows as &$row) {
            if (!is_array($row)) {
                continue;
            }
            $assigneeId = (int)($row['assignee_id'] ?? ($row['assigned_to'] ?? 0));
            if ($me > 0 && $assigneeId === $me) {
                continue;
            }
            $row['assignee'] = $assigneeId > 0
                ? t('tickets_assignee_generic')
                : t('tickets_unassigned');
            $row['assignee_id'] = 0;
            $row['assigned_to'] = null;
        }
        unset($row);
        return $rows;
    }

    /** حجب مسؤولي لقطات/صفوف التقرير الرسمي بنفس قاعدة الشاشة */
    private function maskOfficialTicketAssignees(array $tickets): array
    {
        if ($this->canSeeAssigneeNames()) {
            return $tickets;
        }
        $me = (int)($_SESSION['user_id'] ?? 0);
        foreach ($tickets as &$ticket) {
            if (!is_array($ticket)) continue;
            $assigneeId = (int)($ticket['assignee_id'] ?? 0);
            if ($me > 0 && $assigneeId === $me) continue;
            $ticket['assignee'] = trim((string)($ticket['assignee'] ?? '')) !== ''
                ? t('tickets_assignee_generic') : '';
            $ticket['assignee_id'] = 0;
        }
        unset($ticket);
        return $tickets;
    }

    private function applyScopeToReportData(array $reportData, array $scopedLocations, bool $maskAssignees = true): array
    {
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

        $uid = (int)($_SESSION['user_id'] ?? 0);

        $cleanIds = is_array($allowedLocs)
            ? array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)))
            : [];

        $rawRows      = is_array($reportData['rows'] ?? null) ? $reportData['rows'] : [];
        // بدون قيد مواقع يبقى الكل، لكن الملخص والحجب يمران دائماً
        // عشان الملخص يطابق الصفوف النهائية بعد التحديد والفلاتر
        $filteredRows = $allowedLocs === null ? array_values($rawRows)
            : array_values(array_filter($rawRows, function ($row) use ($cleanIds, $uid) {
            $isOwn = false;
            if ($uid > 0) {
                foreach (['created_by', 'user_id', 'assigned_to', 'requested_for_user_id', 'manager_escalated_to'] as $ownerKey) {
                    if ((int)($this->extractField($row, $ownerKey) ?? 0) === $uid) {
                        $isOwn = true;
                        break;
                    }
                }
            }

            // نطاق شخصي (own): بلاغات الموظف فقط
            if (empty($cleanIds)) {
                return $isOwn;
            }

            // نطاق مواقع محددة (locations): بلاغات المواقع المصرح بها
            // بالمعرّف (موقع البلاغ/جهازه/أي مكان مرتبط) + بلاغات الموظف
            $rowLocIds = [];
            $scopeLocIds = $this->extractField($row, 'scope_location_ids');
            if (is_array($scopeLocIds)) {
                $rowLocIds = array_map('intval', $scopeLocIds);
            }
            foreach (['location_id', 'asset_location_id', 'lab_location_id', 'classroom_location_id'] as $locKey) {
                $rowLocIds[] = (int)($this->extractField($row, $locKey) ?? 0);
            }
            $inLocation = array_intersect(
                array_filter($rowLocIds, fn($v) => $v > 0), $cleanIds
            ) !== [];

            return $inLocation || $isOwn;
        }));

        if ($maskAssignees) {
            $filteredRows = $this->maskReportAssignees($filteredRows);
        }

        // إعادة احتساب الإحصائيات بما يتطابق مع الصفوف المصفّاة،
        // بالتعريف الموحّد ومن الحالة الخام قبل الترجمة:
        // open يشمل قيد المعالجة والمصعّد، وclosed = محلول/مقفل،
        // فـopen + closed = total. progress/escalated أجزاء من open.
        $summary = is_array($reportData['summary'] ?? null) ? $reportData['summary'] : [];
        $counts  = [
            'total'       => count($filteredRows),
            'open'        => 0,
            'progress'    => 0,
            'in_progress' => 0,
            'escalated'   => 0,
            'resolved'    => 0,
            'closed'      => 0,
            'high'        => 0,
            'urgent'      => 0,
            'critical'    => 0,
            'medium'      => 0,
            'low'         => 0,
        ];

        foreach ($filteredRows as $r) {
            $rawStatus = $this->extractField($r, 'status_raw');
            $st = (string)($rawStatus !== null && trim((string)$rawStatus) !== ''
                ? $rawStatus : ($this->extractField($r, 'status') ?? ''));
            $rawPriority = $this->extractField($r, 'priority_raw');
            $pr = mb_strtolower(trim((string)(
                $rawPriority !== null && trim((string)$rawPriority) !== ''
                    ? $rawPriority : ($this->extractField($r, 'priority') ?? ''))));

            $bucket = class_exists('Ticket')
                ? Ticket::statusBucket($st)
                : (in_array(mb_strtolower(trim($st)), ['closed', 'resolved', 'مقفلة', 'مغلقة', 'انحلّت', 'تم الحل'], true)
                    ? 'closed'
                    : (in_array(mb_strtolower(trim($st)), ['in progress', 'in_progress', 'جاري الشغل عليها', 'قيد المعالجة'], true)
                        ? 'progress' : 'open'));
            if ($bucket === 'closed') {
                $counts['closed']++;
                $canonical = class_exists('Ticket') ? Ticket::normalizeStatus($st) : null;
                if ($canonical === 'Resolved'
                    || in_array(mb_strtolower(trim($st)), ['resolved', 'انحلّت', 'تم الحل'], true)) {
                    $counts['resolved']++;
                }
            } else {
                $counts['open']++;
                if ($bucket === 'progress') {
                    $counts['progress']++;
                    $counts['in_progress']++;
                }
                if ($bucket === 'escalated') {
                    $counts['escalated']++;
                }
            }

            if (in_array($pr, ['high', 'عالية', 'عالي'], true)) {
                $counts['high']++;
            } elseif (in_array($pr, ['urgent', 'critical', 'عاجلة', 'حرجة', 'عالية جداً', 'عالية جدا', 'very high'], true)) {
                $counts['urgent']++;
                $counts['critical']++;
            } elseif (in_array($pr, ['medium', 'normal', 'متوسطة', 'متوسط', 'عادية'], true)) {
                $counts['medium']++;
            } elseif (in_array($pr, ['low', 'منخفضة', 'منخفض'], true)) {
                $counts['low']++;
            }
        }

        // كل مفاتيح العدّ تتحدث، بما فيها progress (كانت تبقى قديمة
        // لأن العدّ كان يكتب in_progress والملخص مفتاحه progress)
        $summary = array_merge($summary, $counts);

        $reportData['rows']    = $filteredRows;
        $reportData['summary'] = $summary;
        return $reportData;
    }

    /**
     * تجهيز فلاتر التقرير من GET أو POST (تحويل رسمي) مع التحقق من
     * عدم تجاوز الموقع المحدد لنطاق الدور. مفاتيح الواجهة:
     * location_id, status, priority, department, assigned_to,
     * date_from, date_to, q, selected_ids (CSV؛ الطباعة/Excel حتى 10000، والتقرير الرسمي 500).
     * assigned_to: '' الكل | 'unassigned'/'0' بدون مسؤول | رقم مسؤول.
     * غير المخول يشوف أسماء المسؤولين ما يقدر يفلتر إلا بنفسه/بدون.
     */
    private function buildScopedFilters(?array $source = null): array
    {
        $source = $source ?? $_GET;
        $scalar = function (string $key) use ($source): string {
            $value = $source[$key] ?? '';
            return is_scalar($value) ? trim((string)$value) : '';
        };

        $locFilter   = $scalar('location_id');
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

        if (is_array($allowedLocs) && $locFilter !== '') {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
            if (empty($cleanIds) || !in_array((int)$locFilter, $cleanIds, true)) {
                $locFilter = '';
            }
        }

        $assignedTo = $scalar('assigned_to');
        if ($assignedTo !== '' && $assignedTo !== 'unassigned'
            && $assignedTo !== '0' && (int)$assignedTo <= 0) {
            $assignedTo = '';
        }
        if (!$this->canSeeAssigneeNames() && $assignedTo !== ''
            && $assignedTo !== 'unassigned' && $assignedTo !== '0'
            && (int)$assignedTo !== (int)($_SESSION['user_id'] ?? 0)) {
            // لا تسريب لمعرّفات/أسماء مسؤولين آخرين عبر الفلتر
            $assignedTo = '';
        }

        $selectedIds = $this->parseReportSelectedIds($source['selected_ids'] ?? '', 10000);

        return [
            'location_id'          => $locFilter,
            'status'               => mb_substr($scalar('status'), 0, 60),
            'priority'             => mb_substr($scalar('priority'), 0, 60),
            'department'           => mb_substr($scalar('department'), 0, 100),
            'assigned_to'          => $assignedTo,
            'date_from'            => $this->officialValidDate($scalar('date_from')) ?? '',
            'date_to'              => $this->officialValidDate($scalar('date_to')) ?? '',
            'q'                    => mb_substr($scalar('q'), 0, 200),
            'selected_ids'         => implode(',', $selectedIds),
            // داخلي للنموذج/النطاق، يُحذف قبل تمرير الفلاتر للواجهة
            'allowed_location_ids' => $allowedLocs,
            'can_see_assignee'     => $this->canSeeAssigneeNames(),
        ];
    }

    /** أرقام محددة نظيفة (CSV/مصفوفة) بحد أقصى 500 */
    private function parseReportSelectedIds($raw, int $cap = 500): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[^0-9]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = is_scalar($value) ? (int)$value : 0;
            if ($id > 0 && !isset($ids[$id])) {
                $ids[$id] = $id;
            }
            if (count($ids) >= $cap) {
                break;
            }
        }
        return array_values($ids);
    }

    /** فلاتر الواجهة/الروابط بس، بدون مفاتيح داخلية أو قيم فاضية */
    private function publicReportFilters(array $filters, bool $dropEmpty = false): array
    {
        $public = [];
        foreach (['location_id', 'status', 'priority', 'department', 'assigned_to',
                  'date_from', 'date_to', 'q', 'selected_ids'] as $key) {
            $value = (string)($filters[$key] ?? '');
            if ($dropEmpty && $value === '') {
                continue;
            }
            $public[$key] = $value;
        }
        return $public;
    }

    /** جلب التقرير وتطبيق نطاق المواقع والحجب وإعادة حساب الملخص */
    private function prepareReportData(array $filters, array $locations, bool $maskAssignees = true): array
    {
        $reportData = $this->reportModel->getTicketsReport($filters);
        return $this->applyScopeToReportData($reportData, $locations, $maskAssignees);
    }

    /**
     * خيارات المسؤولين والأقسام من صفوف ضمن النطاق (بدون فلتر
     * القسم/المسؤول/البحث/التحديد حتى ما تنكمش القوائم على نفسها).
     * غير المخول: نفسه و«بدون مسؤول» بس، بدون أسماء/معرّفات غيره.
     */
    private function reportFilterOptions(array $filters, array $locations): array
    {
        $optionFilters = $filters;
        $optionFilters['department'] = '';
        $optionFilters['assigned_to'] = '';
        $optionFilters['q'] = '';
        $optionFilters['selected_ids'] = '';
        $rows = $this->prepareReportData($optionFilters, $locations, false)['rows'] ?? [];

        $canSee = $this->canSeeAssigneeNames();
        $me = (int)($_SESSION['user_id'] ?? 0);
        $assignees = [];
        $hasUnassigned = false;
        $departments = [];
        foreach ($rows as $row) {
            $assigneeId = (int)($row['assignee_id'] ?? 0);
            if ($assigneeId <= 0) {
                $hasUnassigned = true;
            } elseif ($canSee || $assigneeId === $me) {
                $name = trim((string)($row['assignee'] ?? ''));
                if ($name !== '' && !isset($assignees[$assigneeId])) {
                    $assignees[$assigneeId] = ['id' => $assigneeId, 'name' => $name];
                }
            }
            $code = trim((string)($row['department'] ?? ''));
            // أكواد قديمة وجديدة لنفس القسم خيار واحد، والفلتر يشملها كلها
            $mapped = $code !== '' && function_exists('mapTicketDepartmentCode')
                ? mapTicketDepartmentCode($code) : mb_strtolower($code);
            if ($code !== '' && !isset($departments[$mapped])) {
                $departments[$mapped] = [
                    'code' => $mapped,
                    'label' => (string)($row['department_label'] ?? $code),
                ];
            }
        }
        $assignees = array_values($assignees);
        usort($assignees, fn($a, $b) => strcmp($a['name'], $b['name']));
        if ($hasUnassigned) {
            $assignees[] = ['id' => 0, 'name' => t('tickets_unassigned')];
        }
        $departments = array_values($departments);
        usort($departments, fn($a, $b) => strcmp($a['label'], $b['label']));

        return ['assignees' => $assignees, 'departments' => $departments];
    }

    private function canExportReports(): bool
    {
        return !function_exists('can') || can('reports.export');
    }

    public function index()
    {
        $filters    = $this->buildScopedFilters();
        // تحديد ضخم رجع من خطأ «أكثر من 500» محفوظ بالجلسة بدل الرابط
        // حتى ما يصير الرابط أطول من حد الخادم (414).
        if (($filters['selected_ids'] ?? '') === ''
            && !empty($_SESSION['reports_selected_ids_restore'])
            && is_array($_SESSION['reports_selected_ids_restore'])) {
            $filters['selected_ids'] = implode(',', $this->parseReportSelectedIds(
                $_SESSION['reports_selected_ids_restore'], 10000
            ));
        }
        unset($_SESSION['reports_selected_ids_restore']);
        $locations  = $this->getScopedLocationsList();
        $reportData = $this->prepareReportData($filters, $locations);
        $options    = $this->reportFilterOptions($filters, $locations);

        $this->view('reports/index', [
            'filters'   => $this->publicReportFilters($filters),
            'summary'   => $reportData['summary'],
            'rows'      => $reportData['rows'],
            'locations' => $locations,
            'assignees' => $options['assignees'],
            'departments' => $options['departments'],
            'canCreateOfficial' => $this->canCreateOfficial(),
            'canExport' => $this->canExportReports(),
            'selectedIds' => $this->parseReportSelectedIds($filters['selected_ids'], 10000),
        ]);
    }

    public function repeatFaults()
    {
        $groups = [];
        $threshold = 3;
        $windowDays = 90;
        try {
            if (!class_exists('RepeatFault') && defined('APPROOT')
                && is_file(APPROOT . '/models/RepeatFault.php')) {
                require_once APPROOT . '/models/RepeatFault.php';
            }
            if (class_exists('RepeatFault')) {
                $model = new RepeatFault();
                $threshold = $model->threshold();
                $windowDays = $model->windowDays();
                $groups = $model->groupsForCurrentUser(true, 200);
            }
        } catch (Throwable $e) {
            error_log('[Reports repeat faults] ' . $e->getMessage());
        }
        $this->view('reports/repeat_faults', [
            'groups' => $groups,
            'threshold' => $threshold,
            'window_days' => $windowDays,
        ]);
    }

    // ============================================================
    // التقرير الأسبوعي للإدارة
    // ============================================================

    private function weeklyPeriod(): array
    {
        $raw = is_scalar($_GET['week_start'] ?? null) ? trim((string)$_GET['week_start']) : '';
        $date = $this->officialValidDate($raw);
        $base = $date !== null ? new DateTimeImmutable($date) : new DateTimeImmutable('today');
        // الأسبوع يبدأ الأحد؛ أي تاريخ مختار يُرجع لبداية أسبوعه.
        $start = $base->modify('-' . (int)$base->format('w') . ' days')->setTime(0, 0);
        return [
            'start' => $start,
            'end' => $start->modify('+7 days'),
            'prev_start' => $start->modify('-7 days'),
        ];
    }

    private function weeklyTs($value): ?int
    {
        $value = trim((string)($value ?? ''));
        if ($value === '' || str_starts_with($value, '0000-00-00')) return null;
        $ts = strtotime($value);
        return $ts === false ? null : $ts;
    }

    private function weeklyTicketBucket(array $tickets, int $from, int $to): array
    {
        $out = ['opened' => 0, 'closed' => 0, 'delayed' => 0, 'open_at_end' => 0,
            'sla_breach' => 0, 'sla_compliance' => null, 'avg_hours' => null];
        $hours = [];
        foreach ($tickets as $ticket) {
            $created = $this->weeklyTs($ticket->created_at ?? null);
            if ($created === null) continue;
            $closedAt = $this->weeklyTs($ticket->closed_at ?? null);
            $isClosed = class_exists('Ticket') && Ticket::isClosedStatus($ticket->status ?? '');
            if ($isClosed && $closedAt === null) {
                $closedAt = $this->weeklyTs($ticket->updated_at ?? null) ?? $created;
            }
            if (!$isClosed) $closedAt = null;
            if ($created >= $from && $created < $to) $out['opened']++;
            $sla = function_exists('slaHoursForTicket')
                ? max(1, slaHoursForTicket((string)($ticket->team ?? ''), (string)($ticket->priority ?? ''))) : 72;
            // العمر الفعّال بدون زمن التعليق المتراكم
            $holdSeconds = max(0, (int)($ticket->on_hold_seconds ?? 0));
            if ($closedAt !== null && $closedAt >= $from && $closedAt < $to) {
                $out['closed']++;
                $elapsed = max(0, ($closedAt - $created
                    - min($holdSeconds, max(0, $closedAt - $created))) / 3600);
                $hours[] = $elapsed;
                if ($elapsed > $sla) $out['sla_breach']++;
            }
            // الأسبوع الحالي لا يُحسب حتى نهايته المستقبلية: التأخير والمفتوح حتى الآن فقط
            $asOf = min($to, time());
            // أسبوع مستقبلي لم يبدأ: مفتوحه ومتأخره صفر، لا أرقام اليوم.
            $openAtEnd = $from <= time() && $created < $asOf
                && ($closedAt === null || $closedAt >= $asOf);
            if ($openAtEnd) {
                $out['open_at_end']++;
                // المعلّق ما يُحسب متأخراً، وزمن تعليقه ما يُحسب عليه.
                // حد الدقة: on_hold_seconds مجموع متراكم بلا فترات،
                // فتعليق مكتمل بدأ وانتهى بعد نهاية فترة سابقة لا
                // يمكن فصله عنه إن لم يكن البلاغ معلّقاً الآن. ما
                // يمكن حسمه يُحسم: تعليق حالي بدأ بعد نهاية الفترة
                // المعروضة لا يُطرح زمنه ولا يجعل البلاغ «معلّقاً»
                // بنهايتها، والمتراكم قبله وحده قد يضم ما بعدها.
                $holdSince = $this->weeklyTs($ticket->on_hold_since ?? null);
                $holdStartedAfterPeriod = $holdSince !== null && $holdSince >= $to;
                $isOnHold = class_exists('Ticket')
                    && Ticket::normalizeStatus($ticket->status ?? '') === 'On Hold'
                    && !$holdStartedAfterPeriod;
                $holdUntil = $holdStartedAfterPeriod ? 0 : $holdSeconds;
                if ($holdSince !== null && !$holdStartedAfterPeriod) {
                    $holdUntil += max(0, $asOf - $holdSince);
                }
                // المطروح لا يتجاوز عمر البلاغ حتى نهاية الفترة
                $holdUntil = min($holdUntil, max(0, $asOf - $created));
                if (!$isOnHold && ($asOf - $created - $holdUntil) / 3600 > $sla) {
                    $out['delayed']++;
                }
            }
        }
        if ($out['closed'] > 0) {
            $out['sla_compliance'] = (int)round(($out['closed'] - $out['sla_breach']) / $out['closed'] * 100);
            $out['avg_hours'] = round(array_sum($hours) / count($hours), 1);
        }
        return $out;
    }

    private function weeklySatisfaction(array $rows, int $from, int $to): array
    {
        $ratings = [];
        foreach ($rows as $row) {
            $ts = $this->weeklyTs($row->submitted_at ?? null);
            if ($ts !== null && $ts >= $from && $ts < $to) $ratings[] = (int)$row->rating;
        }
        $count = count($ratings);
        return [
            'count' => $count,
            'avg' => $count ? round(array_sum($ratings) / $count, 1) : null,
            'rate' => $count ? (int)round(count(array_filter($ratings, fn($r) => $r >= 4)) / $count * 100) : null,
            'low' => count(array_filter($ratings, fn($r) => $r <= 2)),
        ];
    }

    private function weeklyVisiblePlaceKeys(): array
    {
        $keys = [];
        $section = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
        $can = fn($key) => function_exists('can') && can($key);
        try {
            if ($can('labs.view') && ($section === null || $section === 'labs')) {
                $labModel = $this->model('Lab');
                $allowed = method_exists($labModel, 'allowedLocationIdsForCurrentUser')
                    ? $labModel->allowedLocationIdsForCurrentUser() : null;
                foreach ((array)$labModel->getAll('', '', $allowed) as $lab) {
                    $keys['lab:' . (int)$lab->id] = true;
                }
            }
        } catch (Throwable $e) { error_log('[Weekly places labs] ' . $e->getMessage()); }
        try {
            if ($can('classrooms.view') && ($section === null || $section === 'classrooms')) {
                $roomModel = $this->model('Classroom');
                $allowed = $this->officialClassroomAllowedLocs($roomModel);
                foreach ((array)$roomModel->getAll('', '', $allowed, ['classroom']) as $room) {
                    $keys['classroom:' . (int)$room->id] = true;
                }
            }
        } catch (Throwable $e) { error_log('[Weekly places classrooms] ' . $e->getMessage()); }
        return $keys;
    }

    private function weeklyUsage(array $placeKeys, string $from, string $toExclusive): array
    {
        $empty = ['total' => 0, 'confirmed' => 0, 'pending' => 0, 'rejected' => 0,
            'cancelled' => 0, 'confirmed_hours' => 0.0];
        $out = ['current' => $empty, 'previous' => $empty];
        if ($placeKeys === []) return $out;
        try {
            $bookingModel = $this->model('Booking');
            $prevFrom = date('Y-m-d', strtotime($from . ' -7 days'));
            $rows = $bookingModel->listBookingsForAnalytics([
                'date_from' => $prevFrom,
                'date_to' => date('Y-m-d', strtotime($toExclusive . ' -1 day')),
                'mine_user_id' => (function_exists('isLecturer') && isLecturer())
                    ? (int)($_SESSION['user_id'] ?? 0) : 0,
            ], 50000);
            foreach ((array)$rows as $row) {
                $key = (string)$row->place_type . ':' . (int)$row->place_id;
                if (!isset($placeKeys[$key])) continue;
                $bucket = (string)$row->booking_date >= $from ? 'current' : 'previous';
                $status = Booking::normalizeStatus((string)$row->status);
                $out[$bucket]['total']++;
                if (isset($out[$bucket][$status])) $out[$bucket][$status]++;
                if ($status === 'confirmed') {
                    $start = strtotime((string)$row->booking_date . ' ' . (string)$row->start_time);
                    $end = strtotime((string)$row->booking_date . ' ' . (string)$row->end_time);
                    if ($start !== false && $end !== false && $end > $start) {
                        $out[$bucket]['confirmed_hours'] += ($end - $start) / 3600;
                    }
                }
            }
            foreach (['current', 'previous'] as $bucket) {
                $out[$bucket]['confirmed_hours'] = round($out[$bucket]['confirmed_hours'], 1);
            }
        } catch (Throwable $e) { error_log('[Weekly usage] ' . $e->getMessage()); }
        return $out;
    }

    private function weeklyReadiness(): array
    {
        $buildings = [];
        $section = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
        $can = fn($key) => function_exists('can') && can($key);
        $add = function (string $campus, string $building, int $readiness) use (&$buildings): void {
            $campus = trim($campus) !== '' ? trim($campus) : t('building_readiness_no_campus');
            $building = trim($building) !== '' ? trim($building) : t('building_readiness_no_building');
            $key = $campus . "\0" . $building;
            if (!isset($buildings[$key])) {
                $buildings[$key] = ['campus' => $campus, 'building' => $building,
                    'places' => 0, 'sum' => 0, 'ready' => 0];
            }
            $buildings[$key]['places']++;
            $buildings[$key]['sum'] += $readiness;
            if ($readiness >= 90) $buildings[$key]['ready']++;
        };
        try {
            if ($can('labs.view') && ($section === null || $section === 'labs')) {
                $labModel = $this->model('Lab');
                $allowed = method_exists($labModel, 'allowedLocationIdsForCurrentUser')
                    ? $labModel->allowedLocationIdsForCurrentUser() : null;
                $labs = (array)$labModel->getAll('', '', $allowed);
                if (!class_exists('InspectionTour') && defined('APPROOT')
                    && is_file(APPROOT . '/models/InspectionTour.php')) {
                    require_once APPROOT . '/models/InspectionTour.php';
                }
                $tourReadiness = class_exists('InspectionTour')
                    ? (new InspectionTour())->latestTourReadiness('lab',
                        array_map(fn($l) => (int)$l->id, $labs))
                    : [];
                foreach ($labs as $lab) {
                    $building = '';
                    if (class_exists('Location')) {
                        [$building] = Location::parseBuildingPrefix((string)($lab->name ?? ''));
                    }
                    $tourInfo = $tourReadiness[(int)$lab->id] ?? null;
                    $add((string)($lab->campus ?? ''), $building,
                        $tourInfo !== null ? (int)$tourInfo['readiness']
                            : ((int)($lab->devices_total ?? 0) > 0 ? 100 : 0));
                }
            }
        } catch (Throwable $e) { error_log('[Weekly readiness labs] ' . $e->getMessage()); }
        try {
            if ($can('classrooms.view') && ($section === null || $section === 'classrooms')) {
                $roomModel = $this->model('Classroom');
                $allowed = $this->officialClassroomAllowedLocs($roomModel);
                foreach ((array)$roomModel->getAll('', '', $allowed, ['classroom']) as $room) {
                    [$building] = Classroom::normalizeIdentity(
                        (string)($room->building ?? ''), (string)($room->name ?? ''));
                    $add((string)($room->campus ?? ''), $building, Classroom::roomReadiness($room));
                }
            }
        } catch (Throwable $e) { error_log('[Weekly readiness classrooms] ' . $e->getMessage()); }
        $rows = [];
        $totalPlaces = 0; $totalSum = 0;
        foreach ($buildings as $row) {
            $row['readiness'] = $row['places'] ? (int)round($row['sum'] / $row['places']) : 0;
            $row['status'] = $row['readiness'] >= 90 ? 'ready'
                : ($row['readiness'] >= 60 ? 'attention' : 'critical');
            $rows[] = $row;
            $totalPlaces += $row['places'];
            $totalSum += (float)($row['sum'] ?? 0); // المجموع الخام قبل تقريب كل مبنى
            unset($rows[count($rows) - 1]['sum']);
        }
        // نفس ترتيب خريطة الجاهزية: المقر الرئيسي أولاً ثم المقرات
        // أبجدياً، والمباني طبيعياً و«دون مبنى» أخيراً.
        usort($rows, function ($a, $b) {
            $cmp = Location::compareCampusNames((string)$a['campus'], (string)$b['campus']);
            return $cmp !== 0 ? $cmp : Location::compareBuildingNames(
                (string)$a['building'], (string)$b['building']);
        });
        return ['buildings' => $rows, 'places' => $totalPlaces,
            'readiness' => $totalPlaces ? (int)round($totalSum / $totalPlaces) : null];
    }

    private function weeklyData(): array
    {
        $period = $this->weeklyPeriod();
        $start = $period['start']; $end = $period['end']; $prev = $period['prev_start'];
        $tickets = [];
        try {
            $ticketModel = $this->model('Ticket');
            $tickets = (array)$ticketModel->getAll();
        } catch (Throwable $e) { error_log('[Weekly tickets] ' . $e->getMessage()); }
        $visibleIds = [];
        foreach ($tickets as $ticket) $visibleIds[(int)$ticket->id] = true;

        $surveyRows = [];
        try {
            $surveyModel = $this->model('TicketSurvey');
            $surveyRows = array_values(array_filter(
                $surveyModel->submittedBetween($prev->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')),
                fn($row) => isset($visibleIds[(int)$row->ticket_id])
            ));
        } catch (Throwable $e) { error_log('[Weekly surveys] ' . $e->getMessage()); }

        $teams = [];
        foreach ($tickets as $ticket) {
            $code = trim((string)($ticket->team ?? ''));
            $label = $code !== '' && function_exists('ticketDepartmentLabel')
                ? ticketDepartmentLabel($code) : ($code !== '' ? $code : t('weekly_report_no_team'));
            $key = mb_strtolower($label);
            if (!isset($teams[$key])) $teams[$key] = ['label' => $label, 'tickets' => []];
            $teams[$key]['tickets'][] = $ticket;
        }
        $teamRows = [];
        foreach ($teams as $team) {
            $cur = $this->weeklyTicketBucket($team['tickets'], $start->getTimestamp(), $end->getTimestamp());
            $old = $this->weeklyTicketBucket($team['tickets'], $prev->getTimestamp(), $start->getTimestamp());
            if ($cur['opened'] + $cur['closed'] + $cur['open_at_end'] === 0) continue;
            $teamRows[] = ['label' => $team['label'], 'current' => $cur, 'previous' => $old];
        }
        usort($teamRows, fn($a, $b) => [$b['current']['closed'], $b['current']['opened']]
            <=> [$a['current']['closed'], $a['current']['opened']]);

        $repeat = ['active' => 0, 'active_capped' => false, 'new_latest' => 0, 'groups' => []];
        try {
            $repeatModel = $this->model('RepeatFault');
            $groups = $repeatModel->groupsForCurrentUser(true, 500);
            $repeat['active'] = count($groups);
            $repeat['active_capped'] = count($groups) >= 500;
            foreach ($groups as $group) {
                $latest = $this->weeklyTs($group['latest_at'] ?? null);
                if ($latest !== null && $latest >= $start->getTimestamp() && $latest < $end->getTimestamp()) {
                    $repeat['new_latest']++;
                    if (count($repeat['groups']) < 10) $repeat['groups'][] = $group;
                }
            }
        } catch (Throwable $e) { error_log('[Weekly repeat] ' . $e->getMessage()); }

        return [
            'week_start' => $start->format('Y-m-d'),
            'week_end' => $end->modify('-1 day')->format('Y-m-d'),
            'prev_start' => $prev->format('Y-m-d'),
            'prev_end' => $start->modify('-1 day')->format('Y-m-d'),
            'current' => $this->weeklyTicketBucket($tickets, $start->getTimestamp(), $end->getTimestamp()),
            'previous' => $this->weeklyTicketBucket($tickets, $prev->getTimestamp(), $start->getTimestamp()),
            'satisfaction' => [
                'current' => $this->weeklySatisfaction($surveyRows, $start->getTimestamp(), $end->getTimestamp()),
                'previous' => $this->weeklySatisfaction($surveyRows, $prev->getTimestamp(), $start->getTimestamp()),
            ],
            'usage' => $this->weeklyUsage($this->weeklyVisiblePlaceKeys(),
                $start->format('Y-m-d'), $end->format('Y-m-d')),
            'readiness' => $this->weeklyReadiness(),
            'teams' => $teamRows,
            'repeat' => $repeat,
            'can_export' => $this->canExportReports(),
            'generated_at' => date('Y-m-d H:i'),
            'generated_by' => (string)($_SESSION['user_name'] ?? t('reports_system_user')),
        ];
    }

    public function weekly()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.weekly', 'reports/index');
        }
        $data = $this->weeklyData();
        $data['print_mode'] = false;
        $this->view('reports/weekly', $data);
    }

    public function weeklyPrint()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.weekly', 'reports/index');
            requireCan('reports.export', 'reports/weekly');
        }
        $data = $this->weeklyData();
        $data['print_mode'] = true;
        $this->view('reports/weekly', $data);
    }

    public function weeklyExport()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.weekly', 'reports/index');
            requireCan('reports.export', 'reports/weekly');
        }
        $data = $this->weeklyData();
        $cur = $data['current']; $old = $data['previous'];
        $sat = $data['satisfaction']['current']; $satOld = $data['satisfaction']['previous'];
        $use = $data['usage']['current']; $useOld = $data['usage']['previous'];
        $summary = [
            [t('weekly_report_title')],
            [t('weekly_report_period'), $data['week_start'], $data['week_end']],
            [t('weekly_report_previous_period'), $data['prev_start'], $data['prev_end']],
            [t('bookings_analytics_generated_at'), $data['generated_at']],
            [t('bookings_analytics_generated_by'), $data['generated_by']],
            [],
            [t('weekly_report_metric'), t('weekly_report_current'), t('weekly_report_previous')],
            [t('weekly_report_opened'), $cur['opened'], $old['opened']],
            [t('weekly_report_closed'), $cur['closed'], $old['closed']],
            [t('weekly_report_delayed'), $cur['delayed'], $old['delayed']],
            [t('weekly_report_open_at_end'), $cur['open_at_end'], $old['open_at_end']],
            [t('weekly_report_sla_compliance'), $cur['sla_compliance'] === null ? '' : $cur['sla_compliance'] . '%',
                $old['sla_compliance'] === null ? '' : $old['sla_compliance'] . '%'],
            [t('weekly_report_avg_hours'), $cur['avg_hours'] ?? '', $old['avg_hours'] ?? ''],
            [t('weekly_report_satisfaction_avg'), $sat['avg'] ?? '', $satOld['avg'] ?? ''],
            [t('weekly_report_satisfaction_rate'), $sat['rate'] === null ? '' : $sat['rate'] . '%',
                $satOld['rate'] === null ? '' : $satOld['rate'] . '%'],
            [t('weekly_report_usage_total'), $use['total'], $useOld['total']],
            [t('weekly_report_usage_confirmed'), $use['confirmed'], $useOld['confirmed']],
            [t('weekly_report_usage_hours'), $use['confirmed_hours'], $useOld['confirmed_hours']],
            [t('weekly_report_repeat_active'), $data['repeat']['active'], ''],
            [t('weekly_report_readiness'), $data['readiness']['readiness'] === null ? '' : $data['readiness']['readiness'] . '%', ''],
        ];
        $teamRows = [[t('weekly_report_team'), t('weekly_report_opened'), t('weekly_report_closed'),
            t('weekly_report_delayed'), t('weekly_report_sla_compliance'), t('weekly_report_avg_hours')]];
        foreach ($data['teams'] as $team) {
            $c = $team['current'];
            $teamRows[] = [$team['label'], $c['opened'], $c['closed'], $c['delayed'],
                $c['sla_compliance'] === null ? '' : $c['sla_compliance'] . '%', $c['avg_hours'] ?? ''];
        }
        $buildingRows = [[t('building_readiness_campus'), t('building_readiness_building'),
            t('building_readiness_percent'), t('building_readiness_state'), t('weekly_report_places')]];
        foreach ($data['readiness']['buildings'] as $building) {
            $buildingRows[] = [$building['campus'], $building['building'], $building['readiness'] . '%',
                t('building_readiness_status_' . $building['status']), $building['places']];
        }
        $repeatRows = [[t('weekly_report_repeat_place'), t('weekly_report_repeat_count'),
            t('weekly_report_repeat_open'), t('weekly_report_repeat_latest')]];
        foreach ($data['repeat']['groups'] as $group) {
            $repeatRows[] = [(string)($group['name'] ?? ''), (int)($group['ticket_count'] ?? 0),
                (int)($group['open_count'] ?? 0), substr((string)($group['latest_at'] ?? ''), 0, 10)];
        }
        $sheets = [
            ['name' => t('weekly_report_sheet_summary'), 'rows' => $summary, 'widths' => [34, 20, 20], 'header_row' => 7],
            ['name' => t('weekly_report_sheet_teams'), 'rows' => $teamRows, 'widths' => [30, 16, 16, 16, 20, 20]],
            ['name' => t('weekly_report_sheet_buildings'), 'rows' => $buildingRows, 'widths' => [28, 24, 16, 18, 16]],
            ['name' => t('weekly_report_sheet_repeat'), 'rows' => $repeatRows, 'widths' => [36, 18, 18, 18]],
        ];
        $rtl = !function_exists('currentLang') || currentLang() === 'ar';
        $xlsx = ExcelExport::build($sheets, $rtl);
        if (class_exists('ActionLog')) {
            try {
                ActionLog::record(['module' => 'reports', 'action_type' => 'export', 'item_id' => 0,
                    'item_name' => t('weekly_report_title'),
                    'note' => t('weekly_report_export_log', [
                        'format' => $xlsx !== null ? 'XLSX' : 'CSV', 'week' => $data['week_start']])]);
            } catch (Throwable $e) {}
        }
        ExcelExport::send($xlsx, $sheets, 'weekly_management_report_' . $data['week_start']);
    }

    public function printReport()
    {
        // الطباعة تعرض نفس صفوف التصدير، فتشترط صلاحية التصدير نفسها
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'reports/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.export', 'reports/index');
        }
        $isPost = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
        $source = $isPost ? $_POST : $_GET;
        if ($isPost && function_exists('verify_csrf')) {
            verify_csrf(url('reports/index'));
        }
        if (empty($source['selected_ids']) && !empty($source['selected_ticket_ids'])) {
            $source['selected_ids'] = $source['selected_ticket_ids'];
        }
        $filters    = $this->buildScopedFilters($source);
        $locations  = $this->getScopedLocationsList();
        // نفس فلاتر الصفحة وتحديدها بالضبط، وملخص من الصفوف النهائية
        $reportData = $this->prepareReportData($filters, $locations);

        $this->view('reports/print', [
            'filters' => $this->publicReportFilters($filters),
            'summary' => $reportData['summary'],
            'rows'    => $reportData['rows'],
        ]);
    }

    public function export()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'reports/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.export', 'reports/index');
        }

        $isPost = (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST');
        $source = $isPost ? $_POST : $_GET;
        if ($isPost && function_exists('verify_csrf')) {
            verify_csrf(url('reports/index'));
        }
        if (empty($source['selected_ids']) && !empty($source['selected_ticket_ids'])) {
            $source['selected_ids'] = $source['selected_ticket_ids'];
        }
        $filters    = $this->buildScopedFilters($source);
        $locations  = $this->getScopedLocationsList();
        // نفس فلاتر الصفحة وتحديدها بالضبط
        $reportData = $this->prepareReportData($filters, $locations);

        $rows = [
            [t('reports_university') . ' — ' . t('reports_title')],
            [
                t('reports_issue_date') . ' ' . date('Y-m-d H:i'),
                t('reports_prepared_by_label') . ' ' . (string)($_SESSION['user_name'] ?? t('reports_system_user')),
            ],
            [],
            [
                t('reports_ticket_no'), t('reports_subject'), t('reports_location'),
                t('reports_creator'), t('tickets_col_assignee'), t('tickets_col_team'),
                t('reports_priority'), t('reports_status'), t('reports_ticket_date'),
            ],
        ];
        foreach (($reportData['rows'] ?? []) as $row) {
            $rows[] = [
                is_numeric($row['id'] ?? null) ? (int)$row['id'] : (string)($row['id'] ?? ''),
                (string)($row['subject'] ?? ''),
                (string)($row['location'] ?? ''),
                (string)($row['creator'] ?? ''),
                trim((string)($row['assignee'] ?? '')) !== ''
                    ? (string)$row['assignee'] : t('tickets_unassigned'),
                (string)($row['department_label'] ?? ($row['department'] ?? '')),
                (string)($row['priority'] ?? ''),
                (string)($row['status'] ?? ''),
                (string)($row['date'] ?? ''),
            ];
        }
        $sheets = [[
            'name'       => t('reports_export_sheet'),
            'rows'       => $rows,
            'widths'     => [14, 44, 28, 22, 22, 20, 14, 16, 18],
            'header_row' => 4,
        ]];
        $rtl  = !function_exists('currentLang') || currentLang() === 'ar';
        $xlsx = ExcelExport::build($sheets, $rtl);

        if (class_exists('ActionLog')) {
            try {
                ActionLog::record([
                    'module'      => 'tickets',
                    'action_type' => 'export',
                    'item_id'     => 0,
                    'item_name'   => t('reports_export_sheet'),
                    'location_id' => $filters['location_id'] !== '' ? (int)$filters['location_id'] : null,
                    'note'        => t('reports_export_log', [
                        'format' => $xlsx !== null ? 'XLSX' : 'CSV',
                        'count'  => count($reportData['rows'] ?? []),
                    ]),
                ]);
            } catch (Throwable $e) {
            }
        }

        ExcelExport::send(
            $xlsx, $sheets, 'tickets_official_report_' . date('Y-m-d'), $rows
        );
    }

    // ============================================================
    // التقارير الرسمية (Official Reports)
    // ============================================================

    private function officialModel()
    {
        if ($this->officialReportModel === null) {
            $this->officialReportModel = $this->model('OfficialReport');
        }
        return $this->officialReportModel;
    }

    /**
     * صلاحية إنشاء/تعديل التقارير الرسمية: reports.create
     * (ترث منح reports.export عند ترحيل الصلاحيات v5).
     */
    private function canCreateOfficial(): bool
    {
        if (!function_exists('can')) {
            return true;
        }
        // reports.create ترث منح reports.export عند الترحيل، فلا حاجة لبديل
        return can('reports.create');
    }

    private function requireOfficialCreate(): void
    {
        if ($this->canCreateOfficial()) {
            return;
        }
        if (function_exists('requireCan')) {
            requireCan('reports.create', 'reports/official');
        }
        redirect(url('reports/official'));
    }

    /**
     * وصول المستخدم لهذا التقرير بصفته المسؤول المطلوب منه الاعتماد
     * فقط (خارج قسمه وليس منشئه): يفتح ويحسم، ولا يعدّل ولا يحذف
     * ولا ينسخ، فلا يكسر عزل الأقسام ولا يعتمد محتوى عدّله بنفسه.
     */
    private function officialApproverOnly($report): bool
    {
        if (!$report) {
            return false;
        }
        $formData = (array)($this->extractField($report, 'form_data_list') ?? []);
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0 || (int)($formData['signature_admin_user_id'] ?? 0) !== $uid) {
            return false;
        }
        if (function_exists('canAccessDepartmentOfficialReport')) {
            return !canAccessDepartmentOfficialReport($report, false);
        }
        if ((int)($this->extractField($report, 'created_by') ?? 0) === $uid) {
            return false;
        }
        return !((function_exists('isManager') && isManager())
            || (function_exists('isSuperAdmin') && isSuperAdmin()));
    }

    private function officialTypes(): array
    {
        $types = $this->officialModel()->types();
        return is_array($types) ? $types : [];
    }

    /** تاريخ صالح بصيغة Y-m-d أو null */
    private function officialValidDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($dt === false || $dt->format('Y-m-d') !== $value) {
            return null;
        }
        return $value;
    }

    /** تقسيم نص حر (فواصل/أسطر) إلى قائمة نظيفة بدون تكرار */
    private function officialSplitList(string $text): array
    {
        $parts = preg_split('/[\r\n,،;؛]+/u', $text) ?: [];
        return $this->officialDedupeList($parts);
    }

    private function officialDedupeList(array $items): array
    {
        $out  = [];
        $seen = [];
        foreach ($items as $item) {
            $item = trim((string)$item);
            if ($item === '') {
                continue;
            }
            $key = class_exists('OfficialReport') ? OfficialReport::reportTextKey($item) : mb_strtolower($item);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $item;
        }
        return $out;
    }

    /** المعامل المسجلة لمنتقي التقرير: id/الاسم/المقر/عدد الأجهزة */
    private function officialLabsPickerData(): array
    {
        // منتقي المعامل لا يظهر إلا لمن يرى المعامل، ولا لمسؤول القاعات.
        if ((function_exists('can') && !can('labs.view'))
            || (function_exists('departmentScopeSection')
                && departmentScopeSection() !== null
                && departmentScopeSection() !== 'labs')) {
            return [];
        }
        $labs = [];
        try {
            $labModel = $this->model('Lab');
            if (method_exists($labModel, 'getAll')) {
                foreach (($labModel->getAll('', '', method_exists($labModel, 'allowedLocationIdsForCurrentUser') ? $labModel->allowedLocationIdsForCurrentUser() : null) ?: []) as $lab) {
                    $id = (int)$this->extractField($lab, 'id');
                    $name = trim((string)($this->extractField($lab, 'name') ?? ''));
                    if ($id <= 0 || $name === '') {
                        continue;
                    }
                    $labs[] = [
                        'id' => $id,
                        'name' => $name,
                        'campus' => trim((string)($this->extractField($lab, 'campus') ?? '')),
                        'devices_total' => max(0, (int)($this->extractField($lab, 'devices_total') ?? 0)),
                    ];
                }
            }
        } catch (Throwable $e) {
            return [];
        }
        return $labs;
    }

    /** نطاق دور القاعات الخام: mode (all|locations|own) + جذور المواقع — نفس ClassroomsController */
    private function officialClassroomRoleScope(): array
    {
        if ((function_exists('isSuperAdmin') && isSuperAdmin()) || !class_exists('RolePermission')) {
            return ['mode' => 'all', 'location_ids' => []];
        }
        try {
            $role = function_exists('normalizedUserRole')
                ? normalizedUserRole()
                : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user'));
            return (new RolePermission())->getRoleScope((string)$role);
        } catch (Throwable $e) {
            // فشل قراءة النطاق: إغلاق لا فتح
            return ['mode' => 'locations', 'location_ids' => []];
        }
    }

    /**
     * نطاق مواقع القاعات لمنتقي التقرير — نفس منطق ClassroomsController::allowedLocs:
     * null = الكل (يشمل وضع «عهدتي فقط» own فلا يخفي القاعات) | [] = لا شيء |
     * [ids] = مواقع محددة وفروعها + مواقع قاعات مبنى مصرح به.
     */
    private function officialClassroomAllowedLocs($roomModel): ?array
    {
        $scope = $this->officialClassroomRoleScope();
        if (($scope['mode'] ?? 'all') !== 'locations') {
            return null;
        }
        $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowed === null) {
            return null;
        }
        if ($allowed === []) {
            return [];
        }
        $extra = method_exists($roomModel, 'classroomLocationIdsForBuildingScope')
            ? $roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? [])
            : [];
        return array_values(array_unique(array_merge(array_map('intval', $allowed), array_map('intval', (array)$extra))));
    }

    /**
     * القاعات المسجلة لمنتقي التقرير: id/الاسم/المقر/المبنى/السعة/الجاهزية.
     * بدون صلاحية classrooms.view لا تظهر قاعات جديدة للاختيار (لقطة
     * محفوظة بالتقرير تبقى ظاهرة بالنموذج حتى لا تضيع عند الحفظ).
     */
    private function officialClassroomsPickerData(): array
    {
        if ((function_exists('can') && !can('classrooms.view'))
            || (function_exists('departmentScopeSection')
                && departmentScopeSection() !== null
                && departmentScopeSection() !== 'classrooms')) {
            return [];
        }
        $rooms = [];
        try {
            $roomModel = $this->model('Classroom');
            if (!method_exists($roomModel, 'getAll')) {
                return [];
            }
            $allowedLocs = $this->officialClassroomAllowedLocs($roomModel);
            foreach (($roomModel->getAll('', '', $allowedLocs) ?: []) as $room) {
                $id = (int)$this->extractField($room, 'id');
                $name = trim((string)($this->extractField($room, 'name') ?? ''));
                if ($id <= 0 || $name === '') {
                    continue;
                }
                // الجاهزية على عناصر التجهيز بس، بنود الجولة برا النسبة
                $itemsTotal = max(0, (int)($this->extractField($room, 'readiness_total')
                    ?? $this->extractField($room, 'items_total') ?? 0));
                $workingItems = max(0, (int)($this->extractField($room, 'readiness_working')
                    ?? $this->extractField($room, 'working_items') ?? 0));
                $rooms[] = [
                    'id' => $id,
                    'name' => $name,
                    'campus' => trim((string)($this->extractField($room, 'campus') ?? '')),
                    'building' => trim((string)($this->extractField($room, 'building') ?? '')),
                    'capacity' => max(0, (int)($this->extractField($room, 'capacity') ?? 0)),
                    // قاعة بلا عناصر: جاهزية غير معروفة (null) لا صفر مضلل
                    'readiness' => $itemsTotal > 0
                        ? (class_exists('Classroom') && method_exists('Classroom', 'readiness')
                            ? Classroom::readiness($workingItems, $itemsTotal)
                            : (int)round(min($workingItems, $itemsTotal) * 100 / $itemsTotal))
                        : null,
                ];
            }
        } catch (Throwable $e) {
            return [];
        }
        return $rooms;
    }

    /** المستودعات والمكاتب لمنتقي التقرير بنفس نطاق صفحة الأماكن */
    private function officialPlacesPickerData(): array
    {
        if ((function_exists('can') && !can('warehouses_offices.view'))
            || (function_exists('departmentScopeSection')
                && departmentScopeSection() !== null
                && departmentScopeSection() !== 'warehouses_offices')) {
            return [];
        }
        $rooms = [];
        try {
            $roomModel = $this->model('Classroom');
            if (!method_exists($roomModel, 'getAll') || !class_exists('Classroom')) {
                return [];
            }
            $allowedLocs = $this->officialClassroomAllowedLocs($roomModel);
            foreach (($roomModel->getAll('', '', $allowedLocs, Classroom::WAREHOUSE_OFFICE_TYPES) ?: []) as $room) {
                $id = (int)$this->extractField($room, 'id');
                $name = trim((string)($this->extractField($room, 'name') ?? ''));
                $placeType = Classroom::normalizePlaceType((string)($this->extractField($room, 'place_type') ?? ''));
                if ($id <= 0 || $name === '' || !in_array($placeType, ['warehouse', 'office'], true)) {
                    continue;
                }
                $rooms[] = [
                    'id' => $id,
                    'name' => $name,
                    'campus' => trim((string)($this->extractField($room, 'campus') ?? '')),
                    'building' => trim((string)($this->extractField($room, 'building') ?? '')),
                    'place_type' => $placeType,
                    'capacity' => max(0, (int)($this->extractField($room, 'capacity') ?? 0)),
                    'items_total' => max(0, (int)($this->extractField($room, 'items_total') ?? 0)),
                ];
            }
        } catch (Throwable $e) {
            return [];
        }
        return $rooms;
    }

    /** استخراج حقل من كائن صورة مع بدائل محتملة لأسماء الأعمدة */
    private function officialPhotoField($photo, array $keys, $default = null)
    {
        foreach ($keys as $key) {
            $val = $this->extractField($photo, $key);
            if ($val !== null) {
                return $val;
            }
        }
        return $default;
    }

    private function officialPhotoPath($photo): string
    {
        return (string)$this->officialPhotoField($photo, ['path', 'file_path', 'photo_path', 'image_path'], '');
    }

    private function officialPhotoSort($photo): int
    {
        return (int)$this->officialPhotoField($photo, ['sort_order', 'sort', 'sort_no'], 0);
    }

    /** تحويل قيم php.ini مثل 2M / 512K / 1G إلى بايت (0 أو -1 = بلا حد عملياً) */
    private function officialIniBytes(string $name): int
    {
        $raw = trim((string)ini_get($name));
        if ($raw === '' || $raw === '-1' || $raw === '0') {
            return 0;
        }
        $unit = strtolower(substr($raw, -1));
        $value = (float)$raw;
        $multiplier = ['k' => 1024, 'm' => 1024 ** 2, 'g' => 1024 ** 3][$unit] ?? 1;
        return max(0, (int)round($value * $multiplier));
    }

    private function officialFormatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024) {
            $mb = $bytes / (1024 * 1024);
            return rtrim(rtrim(number_format($mb, 1, '.', ''), '0'), '.') . ' MB';
        }
        return max(1, (int)round($bytes / 1024)) . ' KB';
    }

    /**
     * حدود رفع الصور الفعلية: حد التطبيق 5MB للصورة و20 صورة،
     * مقيداً بحدود الخادم حتى يتحقق المتصفح قبل الإرسال.
     */
    private function officialUploadLimits(): array
    {
        $appMaxFile = 5 * 1024 * 1024;
        $iniMaxFile = $this->officialIniBytes('upload_max_filesize');
        $maxFile = $iniMaxFile > 0 ? min($appMaxFile, $iniMaxFile) : $appMaxFile;

        $postMax = $this->officialIniBytes('post_max_size');
        // هامش لحقول النموذج وحدود multipart حتى لا يصل الطلب لحد post_max
        $reserve = 256 * 1024;
        $maxTotalPhotos = $postMax > 0 ? max(1, $postMax - $reserve) : 0;

        $maxFileUploads = (int)ini_get('max_file_uploads');
        return [
            'max_file_bytes' => $maxFile,
            'max_file_label' => $this->officialFormatBytes($maxFile),
            'post_max_bytes' => $postMax,
            'post_max_label' => $postMax > 0 ? $this->officialFormatBytes($postMax) : '',
            'max_total_photo_bytes' => $maxTotalPhotos,
            'max_total_label' => $maxTotalPhotos > 0 ? $this->officialFormatBytes($maxTotalPhotos) : $this->officialFormatBytes($appMaxFile * 20),
            'max_photos' => 20,
            'max_file_uploads' => $maxFileUploads > 0 ? $maxFileUploads : 0,
        ];
    }

    /** حفظ مدخلات النموذج بالجلسة عند خطأ خادم لإعادة تعبئتها كاملة */
    private function officialRememberOldInput(int $id): void
    {
        $fields = [
            'type', 'subject', 'semester', 'date_from', 'date_to', 'org_line',
            'campuses', 'campuses_extra', 'manual_campuses_json', 'selected_lab_ids', 'selected_classroom_ids', 'selected_warehouse_office_ids',
            'work_details', 'labs', 'body', 'team_users', 'team_extra',
            'form_entity', 'form_building', 'form_lab', 'form_request_no',
            'form_manufacturer', 'form_model', 'form_quantity', 'form_device_status',
            'form_recommendation', 'form_description', 'form_device_rows',
            'form_technician_name', 'form_admin_name',
            'form_entity_exams', 'form_exam_semester', 'form_exam_type',
            'form_exam_start', 'form_exam_end',
            'form_technician_name_exams', 'form_admin_name_exams',
            'form_branch', 'form_inspection_date', 'form_findings',
            'signature_mode', 'signature_admin_user_id', 'signature_drawn_data',
            'signature_drawn_cleared', 'signature_save_as_mine',
            'photo_captions', 'caption', 'photo_order', 'delete_photo', 'selected_ticket_ids',
        ];
        $clean = function ($value, int $depth = 0) use (&$clean) {
            if (is_array($value)) {
                if ($depth >= 3) {
                    return [];
                }
                $out = [];
                foreach (array_slice($value, 0, 10000, true) as $key => $item) {
                    $out[$key] = $clean($item, $depth + 1);
                }
                return $out;
            }
            return mb_substr((string)$value, 0, 1000000);
        };
        $data = [];
        foreach ($fields as $field) {
            if (array_key_exists($field, $_POST)) {
                $data[$field] = $clean($_POST[$field]);
            }
        }
        $_SESSION['official_report_old_input'] = [
            'id' => $id,
            'saved_at' => time(),
            'data' => $data,
        ];
    }

    /** استهلاك المدخلات المحفوظة إن طابقت هذا النموذج ولم تنتهِ صلاحيتها */
    private function officialConsumeOldInput(int $id): array
    {
        $old = $_SESSION['official_report_old_input'] ?? null;
        if (!is_array($old) || (int)($old['id'] ?? -1) !== $id) {
            return [];
        }
        unset($_SESSION['official_report_old_input']);
        if (time() - (int)($old['saved_at'] ?? 0) > 1800) {
            return [];
        }
        return is_array($old['data'] ?? null) ? $old['data'] : [];
    }

    /** خطأ حفظ: احفظ المدخلات أولاً ثم ارجع للنموذج نفسه */
    private function officialSaveError(int $id, string $message): void
    {
        $this->officialRememberOldInput($id);
        flash('official_msg', $message, 'alert alert-danger');
        redirect(url('reports/official_form', $id > 0 ? ['id' => $id] : []));
    }

    /** مجلد الصور الجديد خارج public حتى لا تُفتح برابط مباشر */
    private function officialPhotoStorageDir(): string
    {
        return dirname(APPROOT) . '/storage/official-reports/';
    }

    /**
     * تحويل file_path المخزن إلى مسار قرص آمن.
     * الجديد: storage/official-reports/<file>، والقديم: uploads/reports/<file>.
     */
    private function officialResolvePhotoPath(string $path): ?string
    {
        $path = str_replace('\\', '/', trim($path));
        if (preg_match('#(^|/)storage/official-reports/([A-Za-z0-9._-]+)$#', $path, $m)) {
            $base = $m[2];
            $dir = $this->officialPhotoStorageDir();
        } elseif (preg_match('#(^|/)uploads/reports/([A-Za-z0-9._-]+)$#', $path, $m)) {
            $base = $m[2];
            $dir = dirname(APPROOT) . '/public/uploads/reports/';
        } else {
            return null;
        }
        if ($base === '.' || $base === '..' || basename($base) !== $base) {
            return null;
        }
        return $dir . $base;
    }

    /**
     * حذف ملف صورة من القرص بأمان من موقع التخزين الجديد خارج public
     * أو موقع الصور القديمة، وباسم ملف بسيط بدون مسارات.
     */
    private function officialUnlinkPhoto(string $path): void
    {
        $full = $this->officialResolvePhotoPath($path);
        if ($full !== null && is_file($full)) {
            @unlink($full);
        }
    }

    private function officialLog(string $action, int $reportId, string $subject, string $note = ''): void
    {
        if (!class_exists('ActionLog')) {
            return;
        }
        ActionLog::record([
            'module'      => 'reports',
            'action_type' => $action,
            'item_id'     => $reportId,
            'item_name'   => $subject,
            'note'        => $note !== '' ? $note : null,
        ]);
    }

    /** هل المستخدم مسؤول إدارة فعلي نشط يصلح لاعتماد الإدارة؟ يرجع صف المستخدم أو null. */
    private function officialAdminApprover(int $userId)
    {
        if ($userId <= 0) {
            return null;
        }
        try {
            $userModel = $this->model('User');
            $signer = method_exists($userModel, 'getUserById')
                ? $userModel->getUserById($userId) : null;
            if (!$signer) {
                return null;
            }
            $role = mb_strtolower(trim((string)($this->extractField($signer, 'role') ?? '')));
            $activeRaw = $this->extractField($signer, 'is_active');
            $ok = ($activeRaw === null || (int)$activeRaw === 1)
                && in_array($role, ['super_admin', 'superadmin', 'admin', 'manager',
                    'labs_manager', 'classrooms_manager', 'warehouses_offices_manager'], true);
            return $ok ? $signer : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    private function officialUserDisplayName($user): string
    {
        $name = trim((string)($this->extractField($user, 'name') ?? ''));
        if ($name === '') {
            $name = trim((string)($this->extractField($user, 'username') ?? ''));
        }
        return $name;
    }

    /**
     * بصمة محتوى التقرير لكشف التعديل الجوهري بعد الاعتماد:
     * أي تغيير بالمحتوى أو الصور يلغي الاعتماد ويرجعه للمسؤول،
     * فلا يبقى توقيع على محتوى تغيّر بعد ختمه.
     */
    private function officialContentFingerprint(array $parts): string
    {
        $list = function ($value): array {
            $items = [];
            foreach ((array)$value as $item) {
                $item = trim((string)$item);
                if ($item !== '') {
                    $items[] = $item;
                }
            }
            $items = array_values(array_unique($items));
            sort($items);
            return $items;
        };
        $formData = OfficialReport::normalizeFormData((array)($parts['form_data'] ?? []));
        foreach (['signature_admin_user_id', 'signature_admin_data', 'signature_admin_status',
                  'signature_admin_name', 'signature_admin_requested_at',
                  'signature_admin_decided_at', 'signature_admin_reject_reason'] as $adminKey) {
            unset($formData[$adminKey]);
        }
        $canonical = [
            'type' => trim((string)($parts['type'] ?? '')),
            'subject' => trim((string)($parts['subject'] ?? '')),
            'semester' => trim((string)($parts['semester'] ?? '')),
            'date_from' => trim((string)($parts['date_from'] ?? '')),
            'date_to' => trim((string)($parts['date_to'] ?? '')),
            'campuses' => $list($parts['campuses'] ?? []),
            'labs' => trim(str_replace("\r\n", "\n", (string)($parts['labs'] ?? ''))),
            'selected_labs' => OfficialReport::normalizeSelectedLabs($parts['selected_labs'] ?? []),
            'selected_classrooms' => OfficialReport::normalizeSelectedClassrooms($parts['selected_classrooms'] ?? []),
            'selected_places' => OfficialReport::normalizeSelectedWarehousesOffices($parts['selected_places'] ?? []),
            'selected_tickets' => OfficialReport::normalizeSelectedTickets($parts['selected_tickets'] ?? []),
            'org_line' => trim((string)($parts['org_line'] ?? '')),
            'body' => trim(str_replace("\r\n", "\n", (string)($parts['body'] ?? ''))),
            'team' => $list($parts['team'] ?? []),
            'form_data' => $formData,
        ];
        return hash('sha256', json_encode($canonical, JSON_UNESCAPED_UNICODE) ?: '');
    }

    private function officialExistingFingerprint($existing): string
    {
        return $this->officialContentFingerprint([
            'type' => $this->extractField($existing, 'type'),
            'subject' => $this->extractField($existing, 'subject'),
            'semester' => $this->extractField($existing, 'semester'),
            'date_from' => $this->extractField($existing, 'date_from'),
            'date_to' => $this->extractField($existing, 'date_to'),
            'campuses' => $this->extractField($existing, 'campuses_list'),
            'labs' => $this->extractField($existing, 'labs'),
            'selected_labs' => $this->extractField($existing, 'selected_labs_list'),
            'selected_classrooms' => $this->extractField($existing, 'selected_classrooms_list'),
            'selected_places' => $this->extractField($existing, 'selected_warehouses_offices_list'),
            'selected_tickets' => $this->extractField($existing, 'selected_tickets_list'),
            'org_line' => $this->extractField($existing, 'org_line'),
            'body' => $this->extractField($existing, 'body'),
            'team' => $this->extractField($existing, 'team_list'),
            'form_data' => $this->extractField($existing, 'form_data_list'),
        ]);
    }

    /** بريد اعتماد الإدارة إن توفر SMTP؛ الجرس محسوب من حالة الطلب نفسها. */
    private function officialApprovalEmail(int $recipientId, int $reportId, string $subjectText, string $bodyText): void
    {
        if ($recipientId <= 0 || $reportId <= 0) {
            return;
        }
        try {
            $userModel = $this->model('User');
            $user = method_exists($userModel, 'getUserById')
                ? $userModel->getUserById($recipientId) : null;
            $email = trim((string)($this->extractField($user, 'email') ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            if (!function_exists('send_html_email') && defined('APPROOT')
                && is_file(APPROOT . '/helpers/mail_helper.php')) {
                require_once APPROOT . '/helpers/mail_helper.php';
            }
            if (!function_exists('send_html_email')) {
                return;
            }
            $link = function_exists('absoluteUrl')
                ? absoluteUrl('reports/official_form', ['id' => $reportId]) : '';
            $html = '<p dir="rtl">' . htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8') . '</p>'
                . ($link !== '' ? '<p dir="rtl"><a href="'
                    . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>' : '');
            send_html_email($email, $subjectText, $html);
        } catch (Throwable $e) {
            error_log('[ReportsController::officialApprovalEmail] ' . $e->getMessage());
        }
    }

    /** أرقام تذاكر نظيفة من نص CSV أو مصفوفة (تحويل من قائمة التذاكر أو النموذج) */
    private function officialParseTicketIds($raw, int $cap = 500): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[^0-9]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = is_scalar($value) ? (int)$value : 0;
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
            if (count($ids) >= $cap) {
                break;
            }
        }
        return $ids;
    }

    /** عنوان التقرير من حالة البلاغات وفترة الفلتر (عربي كقالب الخطاب) */
    private function officialTitleFromTickets(bool $allClosed, string $dateFrom, string $dateTo): string
    {
        $period = '';
        if ($dateFrom !== '' && $dateTo !== '') {
            $period = 'الفترة من ' . $dateFrom . ' إلى ' . $dateTo;
        } elseif ($dateFrom !== '') {
            $period = 'الفترة من ' . $dateFrom;
        } elseif ($dateTo !== '') {
            $period = 'الفترة حتى ' . $dateTo;
        }
        if ($allClosed) {
            return $period !== ''
                ? 'أعمال منجزة من بلاغات ' . $period
                : 'أعمال منجزة من التذاكر';
        }
        return $period !== '' ? 'تقرير بلاغات ' . $period : 'تقرير بلاغات';
    }

    /**
     * تعبئة مسبقة لمعالج التقرير من تذاكر محددة (قائمة البلاغات أو
     * صفحة التقارير): أي حالة، مفتوحة أو منجزة، وتُتحقق الأرقام
     * هنا بالنطاق وعزل القسم فلا تتسرب تذكرة لا يراها المستخدم.
     * $meta اختياري: title/date_from/date_to من فلاتر صفحة التقارير.
     */
    private function officialPrefillFromTickets(array $ticketIds, array $meta = []): array
    {
        if (empty($ticketIds)) {
            return [];
        }
        $tickets = $this->officialModel()->getTicketsForOfficialReport($ticketIds, 500);
        if (empty($tickets)) {
            return [];
        }
        $dates = [];
        $labIds = [];
        $classroomIds = [];
        $placeIds = [];
        $campuses = [];
        $team = [];
        $allClosed = true;
        $canSeeAssignee = $this->canSeeAssigneeNames();
        $me = (int)($_SESSION['user_id'] ?? 0);
        foreach ($tickets as $ticket) {
            $isClosed = class_exists('Ticket')
                ? Ticket::isClosedStatus($ticket['status'] ?? '')
                : in_array(trim((string)($ticket['status'] ?? '')),
                    OfficialReport::COMPLETED_TICKET_STATUSES, true);
            if (!$isClosed) {
                $allClosed = false;
            }
            $date = substr((string)($ticket['created_at'] ?? ''), 0, 10);
            if ($date === '') {
                $date = (string)($ticket['closed_at'] ?? '');
            }
            if ($date !== '') {
                $dates[] = $date;
            }
            foreach ((array)($ticket['places'] ?? []) as $place) {
                if (($place['type'] ?? '') === 'lab' && (int)($place['id'] ?? 0) > 0) {
                    $labIds[] = (int)$place['id'];
                }
                if (($place['type'] ?? '') === 'classroom' && (int)($place['id'] ?? 0) > 0) {
                    $classroomIds[] = (int)$place['id'];
                }
                if (in_array(($place['type'] ?? ''), ['warehouse', 'office'], true) && (int)($place['id'] ?? 0) > 0) {
                    $placeIds[] = (int)$place['id'];
                }
                if (trim((string)($place['campus'] ?? '')) !== '') {
                    $campuses[] = trim((string)$place['campus']);
                }
            }
            // فريق العمل من المسؤولين، بدون تسريب اسم مسؤول غيرك
            // لمن ما يقدر يشوف أسماء المسؤولين أصلاً
            if (trim((string)($ticket['assignee'] ?? '')) !== ''
                && ($canSeeAssignee || (int)($ticket['assignee_id'] ?? 0) === $me)) {
                $team[] = trim((string)$ticket['assignee']);
            }
        }
        sort($dates);
        $filterFrom = $this->officialValidDate((string)($meta['date_from'] ?? '')) ?? '';
        $filterTo = $this->officialValidDate((string)($meta['date_to'] ?? '')) ?? '';
        $dateFrom = $filterFrom !== '' ? $filterFrom : ($dates[0] ?? '');
        $dateTo = $filterTo !== '' ? $filterTo : ($dates ? $dates[count($dates) - 1] : '');
        if ($dateFrom !== '' && $dateTo !== '' && $dateTo < $dateFrom) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        $title = mb_substr(trim((string)($meta['title'] ?? '')), 0, 255);
        if ($title === '') {
            $title = $this->officialTitleFromTickets($allClosed, $filterFrom, $filterTo);
        }
        return [
            'ticket_ids' => array_map(fn($ticket) => (int)$ticket['id'], $tickets),
            // صفوف البلاغات نفسها لدمجها بقائمة النموذج (المفتوحة
            // ما تظهر بقائمة المنجزة، فلازم تطلع محددة هنا)
            'tickets' => $tickets,
            // موضوع الخطاب عربي دائماً كقالب الخطاب وصفحة الطباعة
            'subject' => $title,
            'type' => 'tickets',
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'lab_ids' => array_values(array_unique($labIds)),
            'classroom_ids' => array_values(array_unique($classroomIds)),
            'warehouse_office_ids' => array_values(array_unique($placeIds)),
            'campuses' => $this->officialDedupeList($campuses),
            // تفاصيل العمل تبقى فارغة للنص المختلف الذي يكتبه المستخدم؛
            // البلاغات والأماكن تظهر مرة واحدة في أقسامها المستقلة
            'work_details' => '',
            'team' => $this->officialDedupeList($team),
        ];
    }

    /** مجلد تخزين صور التقرير جاهزاً للكتابة أو null عند الفشل */
    private function officialEnsurePhotoStorageDir(): ?string
    {
        $dir = $this->officialPhotoStorageDir();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            return null;
        }
        if (!is_file($dir . 'index.html')) {
            @file_put_contents($dir . 'index.html', '');
        }
        if (!is_file($dir . '.htaccess')) {
            @file_put_contents($dir . '.htaccess', "Require all denied\n");
        }
        return $dir;
    }

    /**
     * مسار قرص آمن لمرفق تذكرة: التخزين الخاص الجديد
     * storage/tickets/ticket_<id>/<file> أو القديم uploads/tickets/...،
     * باحتواء realpath داخل قاعدة التخزين (انظر OfficialReport).
     */
    private function officialResolveTicketAttachmentPath(string $path, int $ticketId): ?string
    {
        return OfficialReport::resolveTicketAttachmentPath($path, $ticketId);
    }

    /**
     * تحويل بضغطة من صفحة التقارير لتقرير رسمي معبّى: يقبل
     * selected_ticket_ids[] وحقول فلاتر الصفحة؛ بدون تحديد يستخدم
     * كل البلاغات المطابقة للفلاتر ضمن النطاق. الحد 500: التجاوز
     * أو الفراغ يرجع لصفحة التقارير بنفس الفلاتر ورسالة واضحة.
     * النجاح يحفظ التعبئة بالجلسة ويحوّل لنموذج التقرير الرسمي.
     */
    public function officialFromTickets()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('reports/index'));
            return;
        }

        $filters = $this->buildScopedFilters($_POST);
        $backFilters = $this->publicReportFilters($filters, true);
        unset($backFilters['selected_ids']); // التحديد الضخم ما يرجع بالرابط
        $backUrl = url('reports/index', $backFilters);
        if (function_exists('verify_csrf')) {
            verify_csrf($backUrl);
        }
        if (function_exists('requireCan')) {
            requireCan('reports.create', 'reports/index', $backFilters);
        } elseif (!$this->canCreateOfficial()) {
            flash('reports_msg', 'عذراً، ليست لديك صلاحية إنشاء تقرير رسمي.', 'alert alert-danger');
            redirect($backUrl);
            return;
        }

        $selectedIds = $this->parseReportSelectedIds(
            $_POST['selected_ticket_ids'] ?? [], 10000
        );
        if ($selectedIds === [] && isset($_POST['selected_ids'])) {
            $selectedIds = $this->parseReportSelectedIds($_POST['selected_ids'], 10000);
        }
        if (count($selectedIds) > 500) {
            // التحديد كامل يرجع بالجلسة، ما يضيع ولا يطوّل الرابط (414)
            $_SESSION['reports_selected_ids_restore'] = $selectedIds;
            flash('reports_msg', 'الحد الأقصى 500 بلاغ للتقرير الرسمي الواحد؛ يرجى تقليل التحديد والمحاولة مرة أخرى.', 'alert alert-danger');
            redirect($backUrl);
            return;
        }

        $locations = $this->getScopedLocationsList();
        if ($selectedIds !== []) {
            // تحقق بالنطاق وعزل القسم وأي حالة قبل التعبئة
            $tickets = $this->officialModel()->getTicketsForOfficialReport($selectedIds, 500);
            $ids = array_map(fn($ticket) => (int)$ticket['id'], $tickets);
            $allClosed = $tickets !== [];
            foreach ($tickets as $ticket) {
                $isClosed = class_exists('Ticket')
                    ? Ticket::isClosedStatus($ticket['status'] ?? '')
                    : in_array(trim((string)($ticket['status'] ?? '')),
                        OfficialReport::COMPLETED_TICKET_STATUSES, true);
                if (!$isClosed) {
                    $allClosed = false;
                    break;
                }
            }
        } else {
            $reportData = $this->prepareReportData($filters, $locations);
            $rows = $reportData['rows'] ?? [];
            if (count($rows) > 500) {
                flash('reports_msg', 'البلاغات المطابقة للفلاتر أكثر من 500، وهو الحد الأقصى للتقرير الرسمي الواحد؛ يرجى تضييق عوامل التصفية والمحاولة مرة أخرى.', 'alert alert-danger');
                redirect($backUrl);
                return;
            }
            $ids = array_map(fn($row) => (int)($row['ticket_id'] ?? 0), $rows);
            $ids = array_values(array_filter($ids, fn($v) => $v > 0));
            $allClosed = $rows !== [];
            foreach ($rows as $row) {
                $bucket = class_exists('Ticket')
                    ? Ticket::statusBucket($row['status_raw'] ?? '')
                    : 'open';
                if ($bucket !== 'closed') {
                    $allClosed = false;
                    break;
                }
            }
        }

        if ($ids === []) {
            flash('reports_msg', 'لا توجد بلاغات محددة أو مطابقة لعوامل التصفية لتحويلها إلى تقرير رسمي.', 'alert alert-danger');
            redirect($backUrl);
            return;
        }

        $_SESSION['official_report_prefill'] = [
            'ids' => $ids,
            'title' => $this->officialTitleFromTickets(
                $allClosed, (string)$filters['date_from'], (string)$filters['date_to']
            ),
            'date_from' => (string)$filters['date_from'],
            'date_to' => (string)$filters['date_to'],
            'created_at' => time(),
        ];
        redirect(url('reports/official_form'));
    }

    public function officialIndex()
    {
        $types = $this->officialTypes();

        $type = trim((string)($_GET['type'] ?? ''));
        if ($type !== '' && !isset($types[$type])) {
            $type = '';
        }

        $filters = [
            'type'      => $type,
            'q'         => trim((string)($_GET['q'] ?? '')),
            'date_from' => $this->officialValidDate((string)($_GET['date_from'] ?? '')) ?? '',
            'date_to'   => $this->officialValidDate((string)($_GET['date_to'] ?? '')) ?? '',
        ];

        $reports = $this->officialModel()->getAll($filters);

        $faultDays = (int)($_GET['fault_days'] ?? 90);
        if (!in_array($faultDays, [30, 90, 180, 365], true)) {
            $faultDays = 90;
        }

        $this->view('reports/official_index', [
            'reports'   => is_array($reports) ? $reports : [],
            'filters'   => $filters,
            'types'     => $types,
            'canCreate' => $this->canCreateOfficial(),
            'faultMap'  => $this->officialModel()->getFaultMap($faultDays),
            'faultDays' => $faultDays,
        ]);
    }

    public function officialForm()
    {
        $model  = $this->officialModel();
        // المسؤول المطلوب منه الاعتماد يفتح التقرير ليحسمه بنفسه ولو
        // بلا صلاحية إنشاء تقارير؛ الحفظ نفسه يبقى مقيداً بالصلاحية
        $formId = (int)($_GET['id'] ?? 0);
        $isNamedApprover = false;
        $approverOnly = false;
        if ($formId > 0) {
            $peek = $model->getById($formId);
            $peekForm = $peek ? (array)($this->extractField($peek, 'form_data_list') ?? []) : [];
            $isNamedApprover = (int)($peekForm['signature_admin_user_id'] ?? 0) > 0
                && (int)($peekForm['signature_admin_user_id'] ?? 0) === (int)($_SESSION['user_id'] ?? 0);
            $approverOnly = $peek ? $this->officialApproverOnly($peek) : false;
        }
        if (!$isNamedApprover) {
            // الباب المفتوح بلا reports.view للمسؤول المطلوب بس
            if (function_exists('can') && !can('reports.view')) {
                redirect(url('dashboard/index'));
                return;
            }
            $this->requireOfficialCreate();
        }

        $types  = $this->officialTypes();
        $id     = (int)($_GET['id'] ?? 0);
        $report = null;
        $photos = [];

        if ($id > 0) {
            $report = $model->getById($id);
            if (!$report) {
                flash('official_msg', t('official_not_found'), 'alert alert-danger');
                redirect(url('reports/official'));
                return;
            }
            $photos = $model->getPhotos($id);
            $photos = is_array($photos) ? $photos : [];
        }

        $labs = $this->officialLabsPickerData();
        $classrooms = $this->officialClassroomsPickerData();
        $places = $this->officialPlacesPickerData();
        $campuses = [];
        if ((!function_exists('can') || can('labs.view'))
            && !(function_exists('departmentScopeSection')
                && departmentScopeSection() !== null
                && departmentScopeSection() !== 'labs')) {
            try {
                $labModel = $this->model('Lab');
                if (method_exists($labModel, 'getCampuses')) {
                    $campuses = $labModel->getCampuses(method_exists($labModel, 'allowedLocationIdsForCurrentUser') ? $labModel->allowedLocationIdsForCurrentUser() : null) ?: [];
                }
            } catch (Throwable $e) {
                $campuses = [];
            }
        }
        // مقرات المعامل والقاعات معاً حتى يظهر مقر قاعة بلا معامل
        $campuses = $this->officialDedupeList(array_merge(
            (array)$campuses,
            array_column($labs, 'campus'),
            array_column($classrooms, 'campus'),
            array_column($places, 'campus')
        ));

        $users = [];
        try {
            $userModel = $this->model('User');
            if (method_exists($userModel, 'getUsers')) {
                foreach (($userModel->getUsers() ?: []) as $u) {
                    $uid  = (int)$this->extractField($u, 'id');
                    $name = trim((string)($this->extractField($u, 'name') ?? ''));
                    if ($name === '') {
                        $name = trim((string)($this->extractField($u, 'username') ?? ''));
                    }
                    if ($uid > 0 && $name !== '') {
                        $activeRaw = $this->extractField($u, 'is_active');
                        $users[] = [
                            'id' => $uid,
                            'name' => $name,
                            'role' => mb_strtolower(trim((string)($this->extractField($u, 'role') ?? ''))),
                            // NULL تعني نشطاً ببقية النظام (COALESCE(is_active,1))
                            'is_active' => $activeRaw === null ? 1 : (int)$activeRaw,
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
            $users = [];
        }

        // قوالب جاهزة لكل نوع مع إبقاء العناصر النائبة كما هي
        $placeholders = [
            'subject'   => '{subject}',
            'semester'  => '{semester}',
            'campuses'  => '{campuses}',
            'labs'      => '{labs}',
            'classrooms' => '{classrooms}',
            'warehouses_offices' => '{warehouses_offices}',
            'date_from' => '{date_from}',
            'date_to'   => '{date_to}',
            'org_line'  => '{org_line}',
        ];
        $templates = [];
        foreach (array_keys($types) as $key) {
            try {
                $templates[$key] = (string)$model->templateBody($key, $placeholders);
            } catch (Throwable $e) {
                $templates[$key] = '';
            }
        }

        $oldInput = $this->officialConsumeOldInput($id);
        $clearDraft = !empty($_SESSION['official_report_clear_draft']);
        unset($_SESSION['official_report_clear_draft']);

        // تذاكر منجزة قابلة للسحب (بنطاق رؤية المستخدم) + تعبئة التحويل
        // من قائمة التذاكر أو صفحة التقارير لتقرير جديد فقط، بأي حالة
        $completedTickets = $model->getCompletedTickets([], 200);
        $prefill = [];
        // تعبئة صفحة التقارير بالجلسة تُستهلك مرة وحدة؛ رابط
        // from_tickets الصريح يغلبها لو اجتمعا
        $sessionPrefill = null;
        if ($id <= 0 && isset($_SESSION['official_report_prefill'])) {
            $sessionPrefill = $_SESSION['official_report_prefill'];
            unset($_SESSION['official_report_prefill']);
            if (!is_array($sessionPrefill)
                || time() - (int)($sessionPrefill['created_at'] ?? 0) > 1800) {
                $sessionPrefill = null;
            }
        }
        if ($id <= 0 && empty($oldInput) && isset($_GET['from_tickets'])) {
            $prefill = $this->officialPrefillFromTickets(
                $this->officialParseTicketIds((string)$_GET['from_tickets'])
            );
        } elseif ($id <= 0 && empty($oldInput) && is_array($sessionPrefill)) {
            $prefill = $this->officialPrefillFromTickets(
                $this->officialParseTicketIds($sessionPrefill['ids'] ?? []),
                [
                    'title' => (string)($sessionPrefill['title'] ?? ''),
                    'date_from' => (string)($sessionPrefill['date_from'] ?? ''),
                    'date_to' => (string)($sessionPrefill['date_to'] ?? ''),
                ]
            );
        }
        // بلاغات التعبئة (وفيها مفتوحة) لازم تظهر محددة بالنموذج:
        // تندمج أول القائمة وبدون تكرار مع المنجزة
        if (!empty($prefill['tickets']) && is_array($prefill['tickets'])) {
            $prefillIds = array_map(
                fn($ticket) => (int)$ticket['id'], $prefill['tickets']
            );
            $completedTickets = array_merge(
                $prefill['tickets'],
                array_values(array_filter(
                    $completedTickets,
                    fn($ticket) => !in_array((int)($ticket['id'] ?? 0), $prefillIds, true)
                ))
            );
        }
        $completedTickets = $this->maskOfficialTicketAssignees($completedTickets);
        if ($report && isset($report->selected_tickets_list) && is_array($report->selected_tickets_list)) {
            $report->selected_tickets_list = $this->maskOfficialTicketAssignees(
                $report->selected_tickets_list
            );
        }

        if ($approverOnly || ($isNamedApprover && !$this->canCreateOfficial())) {
            // المسؤول من خارج القسم يقرأ التقرير ويحسمه بس: قوائم
            // الاختيار (مستخدمون/بلاغات/أماكن) ما تنعرض له
            $labs = $classrooms = $places = $users = $completedTickets = [];
            $campuses = [];
        }

        $this->view('reports/official_form', [
            'report'    => $report,
            'photos'    => $photos,
            'campuses'  => $campuses,
            'labs'      => $labs,
            'classrooms' => $classrooms,
            'places' => $places,
            'users'     => $users,
            'types'     => $types,
            'templates' => $templates,
            'canCreate' => $this->canCreateOfficial(),
            'oldInput'  => $oldInput,
            'uploadLimits' => $this->officialUploadLimits(),
            'clearDraft' => $clearDraft,
            'completedTickets' => $completedTickets,
            'prefill' => $prefill,
        ]);
    }

    public function officialSave()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('reports/official'));
            return;
        }

        // تجاوز post_max_size يجعل PHP يفرّغ $_POST و$_FILES بالكامل،
        // فيبدو الخطأ كأنه CSRF. اكشفه أولاً برسالة واضحة؛ المسودة
        // المحلية لا تُحذف إلا بعد نجاح الحفظ فعلياً.
        $limits = $this->officialUploadLimits();
        $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($limits['post_max_bytes'] > 0
            && $contentLength > $limits['post_max_bytes']
            && empty($_POST) && empty($_FILES)) {
            flash('official_msg', t('official_post_too_large', ['limit' => $limits['post_max_label']]), 'alert alert-danger');
            $backUrl = url('reports/official_form');
            $referer = (string)($_SERVER['HTTP_REFERER'] ?? '');
            $refererQuery = parse_url($referer, PHP_URL_QUERY);
            $refererPath = (string)(parse_url($referer, PHP_URL_PATH) ?? '');
            if (is_string($refererQuery)) {
                parse_str($refererQuery, $refererParams);
                // الرابط النظيف ما فيه page=، فنتحقق من آخر المسار أيضاً
                $fromForm = ($refererParams['page'] ?? '') === 'reports/official_form'
                    || str_ends_with(rtrim($refererPath, '/'), '/reports/official_form');
                if ($fromForm) {
                    $backId = (int)($refererParams['id'] ?? 0);
                    $backUrl = url('reports/official_form', $backId > 0 ? ['id' => $backId] : []);
                }
            }
            redirect($backUrl);
            return;
        }

        $id = (int)($_POST['id'] ?? 0);
        $formUrl = url('reports/official_form', $id > 0 ? ['id' => $id] : []);
        if (function_exists('verify_csrf')) {
            verify_csrf($formUrl);
        }
        $this->requireOfficialCreate();

        $model = $this->officialModel();
        $types = $this->officialTypes();

        $existing = null;
        if ($id > 0) {
            $existing = $model->getById($id);
            if (!$existing || $this->officialApproverOnly($existing)) {
                flash('official_msg', t('official_not_found'), 'alert alert-danger');
                redirect(url('reports/official'));
                return;
            }
        }

        $subject = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 255);
        if ($subject === '') {
            $this->officialSaveError($id, t('official_subject_required'));
            return;
        }

        $type = trim((string)($_POST['type'] ?? ''));
        if (!isset($types[$type])) {
            $type = isset($types['custom']) ? 'custom' : (string)array_key_first($types);
        }

        $dateFromRaw = trim((string)($_POST['date_from'] ?? ''));
        $dateToRaw   = trim((string)($_POST['date_to'] ?? ''));
        $dateFrom    = $this->officialValidDate($dateFromRaw);
        $dateTo      = $this->officialValidDate($dateToRaw);
        if (($dateFromRaw !== '' && $dateFrom === null)
            || ($dateToRaw !== '' && $dateTo === null)
            || ($dateFrom !== null && $dateTo !== null && $dateTo < $dateFrom)) {
            $this->officialSaveError($id, t('official_date_invalid'));
            return;
        }

        $semester = mb_substr(trim((string)($_POST['semester'] ?? '')), 0, 100);
        // تفاصيل العمل نص حر مستقل عن اختيار المعامل (labs للتوافق مع النماذج القديمة)
        // حد واسع: تفاصيل عمل 500 بلاغ ما تنقص بصمت عند الحفظ
        $workDetails = mb_substr(trim((string)($_POST['work_details'] ?? $_POST['labs'] ?? '')), 0, 1000000);

        // المعامل المختارة من المسجلة: لقطة (id/الاسم/المقر/الأجهزة) وقت الحفظ
        $selectedLabIds = [];
        if (is_array($_POST['selected_lab_ids'] ?? null)) {
            foreach ($_POST['selected_lab_ids'] as $labId) {
                $labId = (int)$labId;
                if ($labId > 0 && !in_array($labId, $selectedLabIds, true)) {
                    $selectedLabIds[] = $labId;
                }
            }
        }
        $selectedLabs = [];
        foreach ($this->officialLabsPickerData() as $lab) {
            if (in_array((int)$lab['id'], $selectedLabIds, true)) {
                $selectedLabs[] = $lab;
            }
        }
        // معمل محفوظ بالتقرير وحُذف/تغير لاحقاً: أبقِ لقطته إن بقي محدداً بالنموذج
        if ($existing) {
            $currentIds = array_map(fn($lab) => (int)$lab['id'], $selectedLabs);
            foreach ((array)($existing->selected_labs_list ?? []) as $snapshotLab) {
                $snapshotId = (int)($snapshotLab['id'] ?? 0);
                if ($snapshotId > 0
                    && in_array($snapshotId, $selectedLabIds, true)
                    && !in_array($snapshotId, $currentIds, true)) {
                    $selectedLabs[] = $snapshotLab;
                }
            }
        }
        // القاعات المختارة من المسجلة: لقطة (id/الاسم/المقر/المبنى/السعة/الجاهزية) وقت الحفظ
        $selectedClassroomIds = [];
        if (is_array($_POST['selected_classroom_ids'] ?? null)) {
            foreach ($_POST['selected_classroom_ids'] as $classroomId) {
                $classroomId = (int)$classroomId;
                if ($classroomId > 0 && !in_array($classroomId, $selectedClassroomIds, true)) {
                    $selectedClassroomIds[] = $classroomId;
                }
            }
        }
        $selectedClassrooms = [];
        foreach ($this->officialClassroomsPickerData() as $room) {
            if (in_array((int)$room['id'], $selectedClassroomIds, true)) {
                $selectedClassrooms[] = $room;
            }
        }
        // قاعة محفوظة بالتقرير وحُذفت/خرجت من النطاق لاحقاً: أبقِ لقطتها إن بقيت محددة بالنموذج
        if ($existing) {
            $currentClassroomIds = array_map(fn($room) => (int)$room['id'], $selectedClassrooms);
            foreach ((array)($existing->selected_classrooms_list ?? []) as $snapshotRoom) {
                $snapshotId = (int)($snapshotRoom['id'] ?? 0);
                if ($snapshotId > 0
                    && in_array($snapshotId, $selectedClassroomIds, true)
                    && !in_array($snapshotId, $currentClassroomIds, true)) {
                    $selectedClassrooms[] = $snapshotRoom;
                }
            }
        }
        // المستودعات والمكاتب المختارة: لقطة بنوعها الفعلي وقت الحفظ
        $selectedPlaceIds = [];
        if (is_array($_POST['selected_warehouse_office_ids'] ?? null)) {
            foreach ($_POST['selected_warehouse_office_ids'] as $placeId) {
                $placeId = (int)$placeId;
                if ($placeId > 0 && !in_array($placeId, $selectedPlaceIds, true)) {
                    $selectedPlaceIds[] = $placeId;
                }
            }
        }
        $selectedPlaces = [];
        foreach ($this->officialPlacesPickerData() as $room) {
            if (in_array((int)$room['id'], $selectedPlaceIds, true)) {
                $selectedPlaces[] = $room;
            }
        }
        if ($existing) {
            $currentPlaceIds = array_map(fn($room) => (int)$room['id'], $selectedPlaces);
            foreach ((array)($existing->selected_warehouses_offices_list ?? []) as $snapshotRoom) {
                $snapshotId = (int)($snapshotRoom['id'] ?? 0);
                if ($snapshotId > 0
                    && in_array($snapshotId, $selectedPlaceIds, true)
                    && !in_array($snapshotId, $currentPlaceIds, true)) {
                    $selectedPlaces[] = $snapshotRoom;
                }
            }
        }
        $selectedLabs = OfficialReport::normalizeSelectedLabs($selectedLabs);
        $selectedClassrooms = OfficialReport::normalizeSelectedClassrooms($selectedClassrooms);
        $selectedPlaces = OfficialReport::normalizeSelectedWarehousesOffices($selectedPlaces);
        $orgLine  = mb_substr(trim((string)($_POST['org_line'] ?? '')), 0, 190);
        if ($orgLine === '') {
            $orgLine = 'إدارة المعامل والوسائل التعليمية';
        }

        // المقرات: اختيار متعدد + نص حر
        $campuses = [];
        if (is_array($_POST['campuses'] ?? null)) {
            $campuses = array_merge($campuses, $_POST['campuses']);
        }
        $campuses = array_merge($campuses, $this->officialSplitList((string)($_POST['campuses_extra'] ?? '')));
        // اختيار معمل أو قاعة يعبّي مقره تلقائياً حتى لو لم يُعلَّم يدوياً
        $campuses = array_merge($campuses, array_column($selectedLabs, 'campus'));
        $campuses = array_merge($campuses, array_column($selectedClassrooms, 'campus'));
        $campuses = array_merge($campuses, array_column($selectedPlaces, 'campus'));
        $campuses = $this->officialDedupeList($campuses);

        // فريق العمل: مستخدمون مختارون (تُحفظ أسماؤهم) + أسماء حرة سطراً بسطر
        $team = [];
        if (is_array($_POST['team_users'] ?? null)) {
            try {
                $userModel = $this->model('User');
                foreach ($_POST['team_users'] as $uid) {
                    $uid = (int)$uid;
                    if ($uid <= 0 || !method_exists($userModel, 'getUserById')) {
                        continue;
                    }
                    $u = $userModel->getUserById($uid);
                    if (!$u) {
                        continue;
                    }
                    $name = trim((string)($this->extractField($u, 'name') ?? ''));
                    if ($name === '') {
                        $name = trim((string)($this->extractField($u, 'username') ?? ''));
                    }
                    if ($name !== '') {
                        $team[] = $name;
                    }
                }
            } catch (Throwable $e) {
                // تجاهل: تُكمل الأسماء الحرة
            }
        }
        $teamExtra = preg_split('/\r\n|\r|\n/', (string)($_POST['team_extra'] ?? '')) ?: [];
        $team = $this->officialDedupeList(array_merge($team, $teamExtra));

        // ---- التذاكر المختارة بأي حالة: تحقق بالنطاق + لقطة حديثة ----
        // ما لا يراه المستخدم يُسقط، إلا إن كان بلقطة التقرير
        // المحفوظة وبقي محدداً بالنموذج (تذكرة حُذفت مثلاً): تبقى
        // لقطته حتى لا تضيع الطباعة، ويقدر يلغي تحديده لحذفها.
        $postedTicketIds = $this->officialParseTicketIds($_POST['selected_ticket_ids'] ?? [], 10000);
        if (count($postedTicketIds) > 500) {
            $this->officialSaveError($id, 'الحد الأقصى 500 بلاغ للتقرير الرسمي الواحد؛ يرجى تقليل التحديد والمحاولة مرة أخرى.');
            return;
        }
        $freshTickets = [];
        if (!empty($postedTicketIds)) {
            foreach ($model->getTicketsForOfficialReport($postedTicketIds, 500) as $ticket) {
                $freshTickets[(int)$ticket['id']] = $ticket;
            }
        }
        $previousTicketIds = [];
        $preservedTickets = [];
        if ($existing) {
            foreach ((array)($existing->selected_tickets_list ?? []) as $snapshotTicket) {
                $snapshotId = (int)($snapshotTicket['id'] ?? 0);
                if ($snapshotId > 0) {
                    $previousTicketIds[] = $snapshotId;
                    if (in_array($snapshotId, $postedTicketIds, true) && !isset($freshTickets[$snapshotId])) {
                        $preservedTickets[] = $snapshotTicket;
                    }
                }
            }
        }
        // اللقطة المخزنة تحتفظ باسم المسؤول الحقيقي؛ الحجب للعرض
        // والطباعة حسب صلاحية المشاهد، لا يُكتب فوق البيانات.
        $selectedTickets = OfficialReport::normalizeSelectedTickets(
            array_merge(array_values($freshTickets), $preservedTickets)
        );
        // عنوان/نص مولّد قديم «أعمال منجزة» ما يبقى إذا صار بين
        // البلاغات مفتوح؛ النص المخصص المختلف ما يُلمس.
        if (!empty($selectedTickets)) {
            $hasOpenTicket = false;
            foreach ($selectedTickets as $selectedTicket) {
                $closed = class_exists('Ticket')
                    ? Ticket::isClosedStatus($selectedTicket['status'] ?? '')
                    : in_array(trim((string)($selectedTicket['status'] ?? '')),
                        OfficialReport::COMPLETED_TICKET_STATUSES, true);
                if (!$closed) { $hasOpenTicket = true; break; }
            }
            if ($hasOpenTicket) {
                if ($subject === 'أعمال منجزة من التذاكر') {
                    $subject = 'تقرير بلاغات';
                } elseif (str_starts_with($subject, 'أعمال منجزة من بلاغات ')) {
                    $subject = 'تقرير بلاغات ' . substr($subject, strlen('أعمال منجزة من بلاغات '));
                }
            }
        }

        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '') {
            try {
                $body = (string)$model->templateBody($type, [
                    'subject'   => $subject,
                    'semester'  => $semester,
                    // القالب لا يسرد الأماكن؛ تظهر مرة واحدة في قسمها المستقل
                    'campuses'  => $campuses !== [] ? '1' : '',
                    'labs'      => $selectedLabs !== [] ? '1' : '',
                    'classrooms' => $selectedClassrooms !== [] ? '1' : '',
                    'warehouses_offices' => $selectedPlaces !== [] ? '1' : '',
                    'date_from' => $dateFrom ?? '',
                    'date_to'   => $dateTo ?? '',
                    'org_line'  => $orgLine,
                ]);
            } catch (Throwable $e) {
                $body = '';
            }
        }

        $combinedPlaces = [];
        foreach (OfficialReport::combinedSelectedPlaces($selectedLabs, $selectedClassrooms, $selectedPlaces) as $campusPlaces) {
            $combinedPlaces = array_merge($combinedPlaces, $campusPlaces);
        }
        [$body, $workDetails] = OfficialReport::cleanReportNarrative(
            $body,
            $workDetails,
            $selectedTickets,
            $combinedPlaces,
            [
                'subject' => $subject,
                'type' => $type,
                'has_meta' => $semester !== '' || $dateFrom !== null || $dateTo !== null,
            ]
        );

        // شرح الصورة لا يعيد موضوع بلاغ ولا شرحاً سبق ظهوره
        $ticketCaptionKeys = [];
        foreach ($selectedTickets as $selectedTicket) {
            $ticketCaptionKeys[OfficialReport::reportTextKey((string)$selectedTicket['subject'])] = true;
        }
        $seenCaptionKeys = [];
        $cleanPhotoCaption = function (string $caption) use (&$seenCaptionKeys, $ticketCaptionKeys): string {
            $caption = mb_substr(trim($caption), 0, 255);
            $key = OfficialReport::reportTextKey($caption);
            if ($key === '' || isset($ticketCaptionKeys[$key]) || isset($seenCaptionKeys[$key])) {
                return '';
            }
            $seenCaptionKeys[$key] = true;
            return $caption;
        };

        // ---- الصور الحالية وتعديلاتها (عند التحرير) ----
        $existingPhotos = [];
        if ($id > 0) {
            foreach (($model->getPhotos($id) ?: []) as $p) {
                $pid = (int)$this->extractField($p, 'id');
                if ($pid > 0) {
                    $existingPhotos[$pid] = $p;
                }
            }
        }

        $deletePhotoIds = [];
        if (is_array($_POST['delete_photo'] ?? null)) {
            foreach ($_POST['delete_photo'] as $pid) {
                $pid = (int)$pid;
                if ($pid > 0 && isset($existingPhotos[$pid])) {
                    $deletePhotoIds[$pid] = true;
                }
            }
        }

        $captionEdits = is_array($_POST['caption'] ?? null) ? $_POST['caption'] : [];
        $cleanExistingCaptions = [];
        foreach ($existingPhotos as $pid => $p) {
            if (isset($deletePhotoIds[$pid]) || !array_key_exists($pid, $captionEdits)) {
                continue;
            }
            $cleanExistingCaptions[$pid] = $cleanPhotoCaption((string)$captionEdits[$pid]);
        }

        // ---- التحقق من الصور الجديدة قبل الحفظ ----
        $captions = is_array($_POST['photo_captions'] ?? null) ? $_POST['photo_captions'] : [];
        $uploads  = [];
        $files    = $_FILES['photos'] ?? null;
        if (is_array($files) && isset($files['tmp_name'])) {
            $tmpNames = is_array($files['tmp_name']) ? $files['tmp_name'] : [$files['tmp_name']];
            $errors   = is_array($files['error'] ?? null) ? $files['error'] : [($files['error'] ?? UPLOAD_ERR_NO_FILE)];
            $sizes    = is_array($files['size'] ?? null) ? $files['size'] : [($files['size'] ?? 0)];
            $names    = is_array($files['name'] ?? null) ? $files['name'] : [($files['name'] ?? '')];
            $totalUploadBytes = 0;
            $largestUploadName = '';
            $largestUploadBytes = -1;

            $mimeMap = [
                'image/png'  => 'png',
                'image/jpeg' => 'jpg',
                'image/webp' => 'webp',
            ];

            foreach ($tmpNames as $i => $tmpPath) {
                $err = (int)($errors[$i] ?? UPLOAD_ERR_NO_FILE);
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $size = (int)($sizes[$i] ?? 0);
                $fileName = basename((string)($names[$i] ?? ''));
                if ($fileName === '') {
                    $fileName = '#' . ((int)$i + 1);
                }
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || $size > $limits['max_file_bytes']) {
                    $this->officialSaveError($id, t('official_photo_too_large_file', [
                        'file' => $fileName,
                        'limit' => $limits['max_file_label'],
                    ]));
                    return;
                }
                $tmpPath = (string)$tmpPath;
                if ($err !== UPLOAD_ERR_OK || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
                    $this->officialSaveError($id, t('official_photo_invalid_file', ['file' => $fileName]));
                    return;
                }
                $info = @getimagesize($tmpPath);
                $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
                if (!isset($mimeMap[$mime])) {
                    $this->officialSaveError($id, t('official_photo_invalid_file', ['file' => $fileName]));
                    return;
                }
                $totalUploadBytes += $size;
                if ($size > $largestUploadBytes) {
                    $largestUploadBytes = $size;
                    $largestUploadName = $fileName;
                }
                $uploads[] = [
                    'tmp'     => $tmpPath,
                    'ext'     => $mimeMap[$mime],
                    'caption' => $cleanPhotoCaption((string)($captions[$i] ?? '')),
                ];
            }
        }

        if (!empty($uploads)
            && $limits['max_total_photo_bytes'] > 0
            && ($totalUploadBytes ?? 0) > $limits['max_total_photo_bytes']) {
            $this->officialSaveError($id, t('official_photo_total_too_large', [
                'file' => $largestUploadName ?? '',
                'limit' => $limits['max_total_label'],
            ]));
            return;
        }

        $remainingPhotos = count($existingPhotos) - count($deletePhotoIds);
        if ($remainingPhotos + count($uploads) > 20) {
            $this->officialSaveError($id, t('official_photo_count_limit', ['count' => 20]));
            return;
        }

        // ---- تخطيط نسخ صور التذاكر المختارة (قبل الحفظ لحساب الحد) ----
        // تُنسخ الملفات فعلياً لمجلد صور التقرير بأسماء جديدة، ولا تُمس
        // أصول التذاكر. المنع من التكرار بمصدر المرفق المحفوظ على الصورة؛
        // صورة منسوخة عُلّمت للحذف بهذا الحفظ لا تُعاد نسخها بنفس الحفظ.
        $ticketPhotoCopies = [];
        $ticketPhotoNotice = '';
        if (!empty($freshTickets)) {
            $alreadyCopied = [];
            foreach ($existingPhotos as $existingPhoto) {
                $sourceId = (int)($this->officialPhotoField($existingPhoto, ['source_ticket_attachment_id'], 0));
                if ($sourceId > 0) {
                    $alreadyCopied[$sourceId] = true;
                }
            }
            $capacity = 20 - $remainingPhotos - count($uploads);
            $skippedNew = 0;
            $skippedCapacity = 0;
            $ticketMimeMap = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
            foreach ($model->getTicketAttachments(array_keys($freshTickets)) as $attachment) {
                $attachmentId = (int)($attachment->id ?? 0);
                $attachmentTicketId = (int)($attachment->ticket_id ?? 0);
                if ($attachmentId <= 0 || isset($alreadyCopied[$attachmentId])
                    || !isset($freshTickets[$attachmentTicketId])) {
                    continue;
                }
                $isNewTicket = !in_array($attachmentTicketId, $previousTicketIds, true);
                $sourcePath = $this->officialResolveTicketAttachmentPath(
                    (string)($attachment->file_path ?? ''),
                    $attachmentTicketId
                );
                $info = $sourcePath !== null ? @getimagesize($sourcePath) : false;
                $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
                if ($sourcePath === null || !isset($ticketMimeMap[$mime])
                    || (int)@filesize($sourcePath) > 5 * 1024 * 1024) {
                    // غير صورة مدعومة أو أكبر من 5MB: تخطٍّ مع تنبيه عند أول سحب
                    if ($isNewTicket) {
                        $skippedNew++;
                    }
                    continue;
                }
                if ($capacity <= 0) {
                    $skippedCapacity++;
                    continue;
                }
                $capacity--;
                $ticketPhotoCopies[] = [
                    'src' => $sourcePath,
                    'ext' => $ticketMimeMap[$mime],
                    'caption' => '',
                    'source_id' => $attachmentId,
                ];
            }
            $noticeParts = [];
            if ($skippedCapacity > 0) {
                $noticeParts[] = t('official_tickets_photos_skipped_limit', ['count' => $skippedCapacity]);
            }
            if ($skippedNew > 0) {
                $noticeParts[] = t('official_tickets_photos_skipped', ['count' => $skippedNew]);
            }
            $ticketPhotoNotice = implode(' ', $noticeParts);
        }

        // ---- التوقيع على التقرير ----
        // لقطة صورة التوقيع تنحفظ مع التقرير نفسه، فلا تتأثر التقارير
        // السابقة بتبديل/حذف التوقيع المحفوظ لاحقاً.
        $currentUserId = (int)($_SESSION['user_id'] ?? 0);
        $creatorId = $existing
            ? (int)($this->extractField($existing, 'created_by') ?? $currentUserId)
            : $currentUserId;
        $existingFormData = $existing ? (array)($this->extractField($existing, 'form_data_list') ?? []) : [];
        $signatureMode = (string)($_POST['signature_mode'] ?? 'none');
        if (!in_array($signatureMode, ['saved', 'drawn', 'none'], true)) {
            $signatureMode = 'none';
        }
        $signatureTechData = '';
        $pendingSignatureBinary = null;
        if ($signatureMode === 'drawn') {
            $drawn = function_exists('signatureValidateDataUri')
                ? signatureValidateDataUri((string)($_POST['signature_drawn_data'] ?? '')) : '';
            // رسم جديد من صاحب التقرير نفسه، أو إبقاء توقيع التقرير
            // الحالي عند التحرير بدون رسم جديد/من محرّر آخر؛ وزر المسح
            // الصريح من صاحب التقرير يحذف الموجود فعلاً
            if ($drawn !== '' && $currentUserId === $creatorId) {
                $signatureTechData = $drawn;
            } elseif (!empty($_POST['signature_drawn_cleared']) && $currentUserId === $creatorId) {
                $signatureTechData = '';
            } else {
                $signatureTechData = (string)($existingFormData['signature_tech_data'] ?? '');
            }
            if ($drawn !== '' && $currentUserId === $creatorId
                && !empty($_POST['signature_save_as_mine'])) {
                $binary = base64_decode(substr(strstr($drawn, ','), 1), true);
                if ($binary !== false) {
                    // الاستبدال بعد نجاح حفظ التقرير، لا قبله
                    $pendingSignatureBinary = $binary;
                }
            }
        } elseif ($signatureMode === 'saved') {
            // لقطة محفوظة أصلاً بالتقرير تبقى كما هي عند التعديل؛
            // لا تتغير بحذف/تبديل التوقيع المحفوظ لاحقاً
            $existingTechData = (string)($existingFormData['signature_tech_data'] ?? '');
            if ($existing && ($existingFormData['signature_mode'] ?? '') === 'saved'
                && $existingTechData !== '') {
                $signatureTechData = $existingTechData;
            } elseif ($currentUserId === $creatorId && function_exists('signatureDataUri')) {
                // التوقيع المحفوظ لصاحب التقرير نفسه فقط؛ محرّر آخر لا يوقّع باسمه
                $signatureTechData = signatureDataUri($currentUserId);
            } else {
                $signatureTechData = $existingTechData;
            }
            if ($signatureTechData === '') {
                // «محفوظ» بلا توقيع فعلي: الوضع الصادق «بدون توقيع»
                $signatureMode = 'none';
            }
        }
        // ---- اعتماد الإدارة بفعل المسؤول نفسه ----
        // اختيار المسؤول طلب اعتماد لا ختم فوري: التقرير ينتظر،
        // والمسؤول وحده يعتمد فيُختم توقيعه أو يرفض بسبب.
        $formDataInput = [
            // قسم الاختبارات هو مصدر الجهة والأسماء لنوعه فقط؛
            // الحقول المخفية بالقسم الفني لا ترجع قيمة مسحها المستخدم
            'entity' => trim((string)($_POST[$type === 'exams' ? 'form_entity_exams' : 'form_entity'] ?? '')),
            'building' => trim((string)($_POST['form_building'] ?? '')),
            'lab' => trim((string)($_POST['form_lab'] ?? '')),
            'request_no' => trim((string)($_POST['form_request_no'] ?? '')),
            'manufacturer' => trim((string)($_POST['form_manufacturer'] ?? '')),
            'model' => trim((string)($_POST['form_model'] ?? '')),
            'quantity' => trim((string)($_POST['form_quantity'] ?? '')),
            'device_status' => trim((string)($_POST['form_device_status'] ?? '')),
            'recommendation' => trim((string)($_POST['form_recommendation'] ?? '')),
            'description' => trim((string)($_POST['form_description'] ?? '')),
            'exam_semester' => trim((string)($_POST['form_exam_semester'] ?? '')),
            'exam_type' => trim((string)($_POST['form_exam_type'] ?? '')),
            'exam_start' => trim((string)($_POST['form_exam_start'] ?? '')),
            'exam_end' => trim((string)($_POST['form_exam_end'] ?? '')),
            'branch' => trim((string)($_POST['form_branch'] ?? '')),
            'inspection_date' => trim((string)($_POST['form_inspection_date'] ?? '')),
            'findings' => trim((string)($_POST['form_findings'] ?? '')),
            'technician_name' => trim((string)($_POST[$type === 'exams' ? 'form_technician_name_exams' : 'form_technician_name'] ?? '')),
            'admin_name' => trim((string)($_POST[$type === 'exams' ? 'form_admin_name_exams' : 'form_admin_name'] ?? '')),
            'device_rows' => trim((string)($_POST['form_device_rows'] ?? '')),
            'signature_mode' => $signatureMode,
            'signature_tech_data' => $signatureTechData,
        ];
        $signatureAdminUserId = max(0, (int)($_POST['signature_admin_user_id'] ?? 0));
        $existingAdminId = (int)($existingFormData['signature_admin_user_id'] ?? 0);
        $existingAdminState = $existing
            ? OfficialReport::adminApprovalState($existingFormData) : '';
        $approvalStatus = '';
        $approvalName = '';
        $approvalRequestedAt = '';
        $approvalDecidedAt = '';
        $approvalRejectReason = '';
        $signatureAdminData = '';
        $approvalNotifyApprover = false;
        $approvalInvalidApprover = false;
        if ($signatureAdminUserId > 0) {
            $approver = $this->officialAdminApprover($signatureAdminUserId);
            $sameApprover = $existing && $signatureAdminUserId === $existingAdminId;
            if (!$approver && !($sameApprover && $existingAdminState === 'approved')) {
                // مسؤول غير صالح (ليس مسؤولاً/غير نشط): لا طلب ولا ختم.
                // المعتمد سابقاً يبقى ولو تعطّل المسؤول بعد اعتماده
                $approvalInvalidApprover = true;
                $signatureAdminUserId = 0;
            } else {
                $approvalName = $approver
                    ? $this->officialUserDisplayName($approver)
                    : (string)($existingFormData['signature_admin_name'] ?? '');
                // تعديل جوهري بعد الاعتماد يلغيه ويرجع الطلب للمسؤول
                $photoChanged = !empty($uploads) || !empty($deletePhotoIds)
                    || !empty($ticketPhotoCopies);
                if (!$photoChanged && $existing) {
                    $captionEditsNow = is_array($_POST['caption'] ?? null) ? $_POST['caption'] : [];
                    $orderEditsNow = is_array($_POST['photo_order'] ?? null) ? $_POST['photo_order'] : [];
                    foreach ($existingPhotos as $pidNow => $photoNow) {
                        if (array_key_exists($pidNow, $captionEditsNow)
                            && trim((string)$captionEditsNow[$pidNow])
                                !== trim((string)$this->officialPhotoField($photoNow, ['caption'], ''))) {
                            $photoChanged = true;
                            break;
                        }
                        if (array_key_exists($pidNow, $orderEditsNow)
                            && (int)$orderEditsNow[$pidNow]
                                !== (int)$this->officialPhotoField($photoNow, ['sort_order'], 0)) {
                            $photoChanged = true;
                            break;
                        }
                    }
                }
                $materialChange = $photoChanged;
                if (!$materialChange && $existing) {
                    $newFingerprint = $this->officialContentFingerprint([
                        'type' => $type, 'subject' => $subject, 'semester' => $semester,
                        'date_from' => $dateFrom, 'date_to' => $dateTo,
                        'campuses' => $campuses, 'labs' => $workDetails,
                        'selected_labs' => $selectedLabs,
                        'selected_classrooms' => $selectedClassrooms,
                        'selected_places' => $selectedPlaces,
                        'selected_tickets' => $selectedTickets,
                        'org_line' => $orgLine, 'body' => $body, 'team' => $team,
                        'form_data' => $formDataInput,
                    ]);
                    $materialChange = $newFingerprint !== $this->officialExistingFingerprint($existing);
                }
                if ($sameApprover && $existingAdminState === 'approved' && !$materialChange) {
                    // اعتماد قائم على نفس المحتوى: اللقطة تبقى كما هي
                    $approvalStatus = 'approved';
                    $signatureAdminData = (string)($existingFormData['signature_admin_data'] ?? '');
                    $approvalRequestedAt = (string)($existingFormData['signature_admin_requested_at'] ?? '');
                    $approvalDecidedAt = (string)($existingFormData['signature_admin_decided_at'] ?? '');
                    if ($approvalName === '') {
                        $approvalName = (string)($existingFormData['signature_admin_name'] ?? '');
                    }
                } elseif ($sameApprover && $existingAdminState === 'pending' && !$materialChange) {
                    // طلب قائم بلا تغيير: يبقى منتظراً بلا تنبيه جديد
                    $approvalStatus = 'pending';
                    $approvalRequestedAt = (string)($existingFormData['signature_admin_requested_at'] ?? '');
                    if ($approvalRequestedAt === '') {
                        $approvalRequestedAt = date('Y-m-d H:i:s');
                    }
                } else {
                    // طلب جديد: أول اختيار، أو مسؤول آخر، أو إعادة بعد
                    // رفض، أو تعديل جوهري بعد اعتماد/أثناء الانتظار
                    $approvalStatus = 'pending';
                    $approvalRequestedAt = date('Y-m-d H:i:s');
                    $approvalNotifyApprover = $signatureAdminUserId !== $currentUserId;
                }
            }
        }
        $formDataInput['signature_admin_user_id'] = $signatureAdminUserId;
        $formDataInput['signature_admin_data'] = $signatureAdminData;
        $formDataInput['signature_admin_status'] = $approvalStatus;
        $formDataInput['signature_admin_name'] = $approvalName;
        $formDataInput['signature_admin_requested_at'] = $approvalRequestedAt;
        $formDataInput['signature_admin_decided_at'] = $approvalDecidedAt;
        $formDataInput['signature_admin_reject_reason'] = $approvalRejectReason;

        // ---- حفظ التقرير ----
        $data = [
            'type'       => $type,
            'subject'    => $subject,
            'semester'   => $semester,
            'date_from'  => $dateFrom,
            'date_to'    => $dateTo,
            'campuses'   => $campuses,
            'labs'       => $workDetails,
            'selected_labs' => $selectedLabs,
            'selected_classrooms' => $selectedClassrooms,
            'selected_warehouses_offices' => $selectedPlaces,
            'selected_tickets' => $selectedTickets,
            'org_line'   => $orgLine,
            'body'       => $body,
            'team'       => $team,
            'form_data'  => $formDataInput,
            'created_by' => $existing
                ? (int)($this->extractField($existing, 'created_by') ?? ($_SESSION['user_id'] ?? 0))
                : (int)($_SESSION['user_id'] ?? 0),
        ];

        $isUpdate = $id > 0;
        if ($isUpdate) {
            // لو حسم المسؤول الاعتماد أثناء تحريرك، لا يدهس حفظك قراره
            $ok = (bool)$model->update($id, $data,
                (string)($this->extractField($existing, 'form_data') ?? ''));
            $reportId = $id;
        } else {
            $reportId = (int)$model->create($data);
            $ok = $reportId > 0;
        }

        if (!$ok) {
            $this->officialSaveError($id, t('official_save_error'));
            return;
        }

        if ($pendingSignatureBinary !== null && function_exists('signatureSaveBinary')) {
            signatureSaveBinary($currentUserId, $pendingSignatureBinary, 'drawn');
        }

        // ---- حذف/تعديل الصور الحالية ----
        $photoFailed = false;

        foreach (array_keys($deletePhotoIds) as $pid) {
            $deleted = $model->deletePhoto($pid);
            $path = $deleted ? $this->officialPhotoPath($deleted) : $this->officialPhotoPath($existingPhotos[$pid]);
            if ($path !== '' && (int)$model->countPhotoPathRefs($path) === 0) {
                $this->officialUnlinkPhoto($path);
            }
        }

        $orderEdits   = is_array($_POST['photo_order'] ?? null) ? $_POST['photo_order'] : [];
        foreach ($existingPhotos as $pid => $p) {
            if (isset($deletePhotoIds[$pid])) {
                continue;
            }
            if (!array_key_exists($pid, $captionEdits) && !array_key_exists($pid, $orderEdits)) {
                continue;
            }
            $newCaption = array_key_exists($pid, $captionEdits)
                ? ($cleanExistingCaptions[$pid] ?? '')
                : (string)$this->officialPhotoField($p, ['caption'], '');
            $newSort = array_key_exists($pid, $orderEdits)
                ? (int)$orderEdits[$pid]
                : $this->officialPhotoSort($p);
            $model->updatePhoto($pid, $newCaption, $newSort);
        }

        // ---- رفع الصور الجديدة ----
        $sortCursor = 0;
        foreach ($existingPhotos as $p) {
            $sortCursor = max($sortCursor, $this->officialPhotoSort($p));
        }
        if (!empty($uploads)) {
            $dir = $this->officialEnsurePhotoStorageDir();
            if ($dir === null) {
                $photoFailed = true;
            } else {
                foreach ($uploads as $up) {
                    $fileName = 'report_' . bin2hex(random_bytes(10)) . '.' . $up['ext'];
                    if (!move_uploaded_file($up['tmp'], $dir . $fileName)) {
                        $photoFailed = true;
                        continue;
                    }
                    $photoId = (int)$model->addPhoto(
                        $reportId,
                        'storage/official-reports/' . $fileName,
                        $up['caption'],
                        ++$sortCursor
                    );
                    if ($photoId <= 0) {
                        @unlink($dir . $fileName);
                        $photoFailed = true;
                    }
                }
            }
        }

        // ---- نسخ صور التذاكر المختارة (الأصول تبقى مكانها) ----
        if (!empty($ticketPhotoCopies)) {
            $dir = $this->officialEnsurePhotoStorageDir();
            if ($dir === null) {
                $photoFailed = true;
            } else {
                foreach ($ticketPhotoCopies as $copy) {
                    $fileName = 'report_' . bin2hex(random_bytes(10)) . '.' . $copy['ext'];
                    if (!@copy($copy['src'], $dir . $fileName)) {
                        $photoFailed = true;
                        continue;
                    }
                    $photoId = (int)$model->addPhoto(
                        $reportId,
                        'storage/official-reports/' . $fileName,
                        $copy['caption'],
                        ++$sortCursor,
                        (int)$copy['source_id']
                    );
                    if ($photoId <= 0) {
                        @unlink($dir . $fileName);
                        $photoFailed = true;
                    }
                }
            }
        }

        $this->officialLog(
            $isUpdate ? 'update' : 'create',
            $reportId,
            $subject,
            ($isUpdate ? 'تم تعديل تقرير رسمي' : 'تم إنشاء تقرير رسمي')
                . (!empty($selectedTickets) ? ' — بلاغات منجزة: ' . count($selectedTickets) : '')
        );

        if ($approvalNotifyApprover && $approvalStatus === 'pending') {
            $this->officialApprovalEmail(
                $signatureAdminUserId,
                $reportId,
                t('signature_approval_email_subject', ['subject' => $subject]),
                t('signature_approval_email_body', ['subject' => $subject])
            );
            $this->officialLog('update', $reportId, $subject,
                'طلب اعتماد إدارة بانتظار المسؤول: ' . $approvalName);
        }

        $_SESSION['official_report_clear_draft'] = 1;
        if ($photoFailed) {
            flash('official_msg', t('official_save_error'), 'alert alert-danger');
        } elseif ($ticketPhotoNotice !== '') {
            flash('official_msg', t('official_saved') . ' ' . $ticketPhotoNotice, 'alert alert-warning');
        } elseif ($approvalInvalidApprover) {
            flash('official_msg', t('official_saved') . ' ' . t('signature_approval_invalid_approver'), 'alert alert-warning');
        } elseif ($approvalStatus === 'pending' && $approvalNotifyApprover) {
            flash('official_msg', t('official_saved') . ' ' . t('signature_approval_requested', ['name' => $approvalName]), 'alert alert-success');
        } else {
            flash('official_msg', t('official_saved'), 'alert alert-success');
        }
        redirect(url('reports/official_form', ['id' => $reportId]));
    }

    /**
     * حسم اعتماد الإدارة بفعل المسؤول نفسه فقط:
     * لا المنشئ ولا محرّر آخر ولا المشرف العام يعتمد باسم غيره.
     * الاعتماد يختم توقيع المسؤول المحفوظ لقطةً مع تاريخه،
     * والرفض بسبب يرجع لصاحب التقرير بتنبيه وبريد.
     */
    public function officialApprovalDecision()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('reports/official'));
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $formUrl = url('reports/official_form', $id > 0 ? ['id' => $id] : []);
        if (function_exists('verify_csrf')) {
            verify_csrf($formUrl);
        }
        // معاينة حساب آخر للقراءة فقط، ولا اعتماد باسم صاحبها
        if (!empty($_SESSION['impersonator'])) {
            flash('official_msg', t('signature_approval_not_yours'), 'alert alert-danger');
            redirect($formUrl);
            return;
        }
        $model = $this->officialModel();
        $report = $id > 0 ? $model->getById($id) : null;
        if (!$report) {
            flash('official_msg', t('official_not_found'), 'alert alert-danger');
            redirect(url('reports/official'));
            return;
        }
        $formData = (array)($this->extractField($report, 'form_data_list') ?? []);
        $approverId = (int)($formData['signature_admin_user_id'] ?? 0);
        $currentUserId = (int)($_SESSION['user_id'] ?? 0);
        if ($approverId <= 0 || $currentUserId !== $approverId) {
            flash('official_msg', t('signature_approval_not_yours'), 'alert alert-danger');
            redirect($formUrl);
            return;
        }
        if (OfficialReport::adminApprovalState($formData) !== 'pending') {
            flash('official_msg', t('signature_approval_not_pending'), 'alert alert-warning');
            redirect($formUrl);
            return;
        }
        $approver = $this->officialAdminApprover($currentUserId);
        if (!$approver) {
            flash('official_msg', t('signature_approval_invalid_approver'), 'alert alert-danger');
            redirect($formUrl);
            return;
        }
        $decision = trim((string)($_POST['decision'] ?? ''));
        $subject = (string)($this->extractField($report, 'subject') ?? '');
        $creatorId = (int)($this->extractField($report, 'created_by') ?? 0);
        $now = date('Y-m-d H:i:s');
        if ($decision === 'approve') {
            $signature = function_exists('signatureDataUri')
                ? signatureDataUri($currentUserId) : '';
            if ($signature === '') {
                flash('official_msg', t('signature_approval_no_signature'), 'alert alert-warning');
                redirect($formUrl);
                return;
            }
            $formData['signature_admin_status'] = 'approved';
            $formData['signature_admin_data'] = $signature;
            $formData['signature_admin_name'] = $this->officialUserDisplayName($approver);
            $formData['signature_admin_decided_at'] = $now;
            $formData['signature_admin_reject_reason'] = '';
        } elseif ($decision === 'reject') {
            $reason = mb_substr(trim((string)($_POST['reject_reason'] ?? '')), 0, 500);
            if ($reason === '') {
                flash('official_msg', t('signature_approval_reason_required'), 'alert alert-warning');
                redirect($formUrl);
                return;
            }
            $formData['signature_admin_status'] = 'rejected';
            $formData['signature_admin_data'] = '';
            $formData['signature_admin_name'] = $this->officialUserDisplayName($approver);
            $formData['signature_admin_decided_at'] = $now;
            $formData['signature_admin_reject_reason'] = $reason;
        } else {
            redirect($formUrl);
            return;
        }
        $expectedRaw = (string)($this->extractField($report, 'form_data') ?? '');
        if (!$model->updateFormDataConditional($id, $formData, $expectedRaw, $report)) {
            flash('official_msg', t('signature_approval_not_pending'), 'alert alert-warning');
            redirect($formUrl);
            return;
        }
        $approved = $decision === 'approve';
        $this->officialLog('update', $id, $subject, $approved
            ? 'اعتماد الإدارة بتوقيع المسؤول نفسه: ' . $formData['signature_admin_name']
            : 'رفض اعتماد الإدارة من المسؤول: ' . $formData['signature_admin_reject_reason']);
        if ($creatorId > 0 && $creatorId !== $currentUserId) {
            $this->officialApprovalEmail(
                $creatorId,
                $id,
                t($approved ? 'signature_approval_approved_subject' : 'signature_approval_rejected_subject',
                    ['subject' => $subject]),
                t($approved ? 'signature_approval_approved_body' : 'signature_approval_rejected_body', [
                    'subject' => $subject,
                    'name' => $formData['signature_admin_name'],
                    'reason' => $formData['signature_admin_reject_reason'],
                ])
            );
        }
        flash('official_msg',
            t($approved ? 'signature_approval_approved' : 'signature_approval_rejected'),
            $approved ? 'alert alert-success' : 'alert alert-warning');
        redirect($formUrl);
    }

    public function officialDelete()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('reports/official'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('reports/official'));
        }
        $this->requireOfficialCreate();

        $model = $this->officialModel();
        $id    = (int)($_POST['id'] ?? 0);

        $report = $id > 0 ? $model->getById($id) : null;
        if (!$report || $this->officialApproverOnly($report)) {
            flash('official_msg', t('official_not_found'), 'alert alert-danger');
            redirect(url('reports/official'));
            return;
        }
        $subject = (string)($this->extractField($report, 'subject') ?? '');

        $paths = $model->delete($id);
        if (is_array($paths)) {
            foreach ($paths as $path) {
                $path = (string)$path;
                if ($path !== '' && (int)$model->countPhotoPathRefs($path) === 0) {
                    $this->officialUnlinkPhoto($path);
                }
            }
        }

        $this->officialLog('delete', $id, $subject, 'تم حذف تقرير رسمي');
        flash('official_msg', t('official_deleted'), 'alert alert-success');
        redirect(url('reports/official'));
    }

    public function officialDuplicate()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('reports/official'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('reports/official'));
        }
        $this->requireOfficialCreate();

        $model = $this->officialModel();
        $id    = (int)($_POST['id'] ?? 0);

        $report = $id > 0 ? $model->getById($id) : null;
        if (!$report || $this->officialApproverOnly($report)) {
            flash('official_msg', t('official_not_found'), 'alert alert-danger');
            redirect(url('reports/official'));
            return;
        }

        $newId = (int)$model->duplicate($id, (int)($_SESSION['user_id'] ?? 0));
        if ($newId <= 0) {
            flash('official_msg', t('official_save_error'), 'alert alert-danger');
            redirect(url('reports/official'));
            return;
        }

        $this->officialLog(
            'create',
            $newId,
            (string)($this->extractField($report, 'subject') ?? ''),
            'تم نسخ تقرير رسمي #' . $id
        );
        flash('official_msg', t('official_duplicated'), 'alert alert-success');
        redirect(url('reports/official_form', ['id' => $newId]));
    }

    /**
     * تقديم صورة تقرير رسمي عبر المتحكم فقط:
     * تسجيل دخول + reports.view + عزل قسم التقرير، والملفات الجديدة
     * خارج public والقديمة تُقرأ من موقعها عبر نفس المسار المحمي.
     */
    public function officialPhoto()
    {
        if (function_exists('can') && !can('reports.view')) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Forbidden';
            return;
        }
        $photoId = (int)($_GET['id'] ?? 0);
        $model = $this->officialModel();
        $photo = $photoId > 0 ? $model->getPhoto($photoId) : null;
        // عزل القسم على الصورة نفسها: لا تُقدَّم صورة تقرير لا يقدر
        // المستخدم يفتحه (مسؤول القاعات لا يشوف صور تقارير المعامل والعكس).
        // getById يطبق عزل القسم ويرجع null لغير المسموح، فنرد 404 بلا تسريب.
        $reportId = $photo ? (int)$this->officialPhotoField($photo, ['report_id'], 0) : 0;
        if ($photo && ($reportId <= 0 || !$model->getById($reportId))) {
            $photo = null;
        }
        $full = $photo ? $this->officialResolvePhotoPath($this->officialPhotoPath($photo)) : null;
        if ($full === null || !is_file($full)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Not found';
            return;
        }
        $info = @getimagesize($full);
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Not found';
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($full));
        header('Content-Disposition: inline; filename="' . basename($full) . '"');
        header('Cache-Control: private, max-age=3600');
        header('X-Content-Type-Options: nosniff');
        readfile($full);
        exit;
    }

    public function officialPrint()
    {
        $model = $this->officialModel();
        $id    = (int)($_GET['id'] ?? 0);

        $report = $id > 0 ? $model->getById($id) : null;
        if (!$report) {
            flash('official_msg', t('official_not_found'), 'alert alert-danger');
            redirect(url('reports/official'));
            return;
        }

        $photos = $model->getPhotos($id);
        if (isset($report->selected_tickets_list) && is_array($report->selected_tickets_list)) {
            $report->selected_tickets_list = $this->maskOfficialTicketAssignees(
                $report->selected_tickets_list
            );
        }

        $this->view('reports/official_print', [
            'report' => $report,
            'photos' => is_array($photos) ? $photos : [],
            'types'  => $this->officialTypes(),
        ]);
    }
}
