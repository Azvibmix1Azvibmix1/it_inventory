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
    private function applyScopeToReportData(array $reportData, array $scopedLocations): array
    {
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowedLocs === null) {
            return $reportData;
        }

        $uid = (int)($_SESSION['user_id'] ?? 0);

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));

        $rawRows      = is_array($reportData['rows'] ?? null) ? $reportData['rows'] : [];
        $filteredRows = array_values(array_filter($rawRows, function ($row) use ($cleanIds, $uid) {
            $isOwn = false;
            if ($uid > 0) {
                foreach (['created_by', 'user_id', 'assigned_to', 'requested_for_user_id'] as $ownerKey) {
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
            } elseif (in_array($pr, ['urgent', 'critical', 'عاجلة', 'حرجة'], true)) {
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
     * تجهيز الفلاتر مع التحقق من عدم تجاوز الموقع المحدد لنطاق الدور
     */
    private function buildScopedFilters(): array
    {
        $locFilter   = trim((string)($_GET['location_id'] ?? ''));
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

        if (is_array($allowedLocs) && $locFilter !== '') {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
            if (empty($cleanIds) || !in_array((int)$locFilter, $cleanIds, true)) {
                $locFilter = '';
            }
        }

        return [
            'location_id'          => $locFilter,
            'status'               => trim((string)($_GET['status'] ?? '')),
            'priority'             => trim((string)($_GET['priority'] ?? '')),
            'date_from'            => trim((string)($_GET['date_from'] ?? '')),
            'date_to'              => trim((string)($_GET['date_to'] ?? '')),
            'q'                    => trim((string)($_GET['q'] ?? '')),
            'allowed_location_ids' => $allowedLocs,
        ];
    }

    public function index()
    {
        $filters    = $this->buildScopedFilters();
        $locations  = $this->getScopedLocationsList();
        $reportData = $this->reportModel->getTicketsReport($filters);
        $reportData = $this->applyScopeToReportData($reportData, $locations);

        $this->view('reports/index', [
            'filters'   => $filters,
            'summary'   => $reportData['summary'],
            'rows'      => $reportData['rows'],
            'locations' => $locations,
        ]);
    }

    public function printReport()
    {
        // الطباعة تعرض نفس صفوف التصدير، فتشترط صلاحية التصدير نفسها
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'reports/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('reports.export', 'reports/index');
        }
        $filters    = $this->buildScopedFilters();
        $locations  = $this->getScopedLocationsList();
        $reportData = $this->reportModel->getTicketsReport($filters);
        $reportData = $this->applyScopeToReportData($reportData, $locations);

        $this->view('reports/print', [
            'filters' => $filters,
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

        $filters    = $this->buildScopedFilters();
        $locations  = $this->getScopedLocationsList();
        $reportData = $this->reportModel->getTicketsReport($filters);
        $reportData = $this->applyScopeToReportData($reportData, $locations);

        $rows = [
            [t('reports_university') . ' — ' . t('reports_title')],
            [
                t('reports_issue_date') . ' ' . date('Y-m-d H:i'),
                t('reports_prepared_by_label') . ' ' . (string)($_SESSION['user_name'] ?? t('reports_system_user')),
            ],
            [],
            [
                t('reports_ticket_no'), t('reports_subject'), t('reports_location'),
                t('reports_creator'), t('reports_priority'), t('reports_status'),
                t('reports_ticket_date'),
            ],
        ];
        foreach (($reportData['rows'] ?? []) as $row) {
            $rows[] = [
                is_numeric($row['id'] ?? null) ? (int)$row['id'] : (string)($row['id'] ?? ''),
                (string)($row['subject'] ?? ''),
                (string)($row['location'] ?? ''),
                (string)($row['creator'] ?? ''),
                (string)($row['priority'] ?? ''),
                (string)($row['status'] ?? ''),
                (string)($row['date'] ?? ''),
            ];
        }
        $sheets = [[
            'name'       => t('reports_export_sheet'),
            'rows'       => $rows,
            'widths'     => [14, 44, 28, 22, 14, 16, 18],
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
            $key = mb_strtolower($item);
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
            'photo_captions', 'caption', 'photo_order', 'delete_photo', 'selected_ticket_ids',
        ];
        $clean = function ($value, int $depth = 0) use (&$clean) {
            if (is_array($value)) {
                if ($depth >= 3) {
                    return [];
                }
                $out = [];
                foreach (array_slice($value, 0, 500, true) as $key => $item) {
                    $out[$key] = $clean($item, $depth + 1);
                }
                return $out;
            }
            return mb_substr((string)$value, 0, 100000);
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

    /** أرقام تذاكر نظيفة من نص CSV أو مصفوفة (تحويل من قائمة التذاكر أو النموذج) */
    private function officialParseTicketIds($raw): array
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
            if (count($ids) >= 200) {
                break;
            }
        }
        return $ids;
    }

    /** أسطر أعمال التذاكر لنص الخطاب/تفاصيل العمل (عربي دائماً كقوالب الخطاب) */
    private function officialTicketWorkLines(array $snapshot): array
    {
        $lines = [];
        foreach ($snapshot as $ticket) {
            $places = [];
            foreach ((array)($ticket['places'] ?? []) as $place) {
                $label = OfficialReport::formatTicketPlace((array)$place);
                if ($label !== '') {
                    $places[] = $label;
                }
            }
            $line = '- ' . (string)($ticket['subject'] ?? '');
            if (!empty($places)) {
                $line .= ' (' . implode('، ', $places) . ')';
            }
            if (!empty($ticket['closed_at'])) {
                $line .= ' — ' . $ticket['closed_at'];
            }
            $lines[] = $line;
        }
        return $lines;
    }

    /**
     * تعبئة مسبقة لمعالج التقرير من تذاكر محددة بقائمة التذاكر
     * (?from_tickets=1,2,3): تُتحقق الأرقام هنا بالنطاق والحالة المنجزة،
     * فلا تتسرب تذكرة لا يراها المستخدم أو غير مغلقة.
     */
    private function officialPrefillFromTickets(array $ticketIds): array
    {
        if (empty($ticketIds)) {
            return [];
        }
        $tickets = $this->officialModel()->getCompletedTickets($ticketIds);
        if (empty($tickets)) {
            return [];
        }
        $dates = [];
        $labIds = [];
        $classroomIds = [];
        $placeIds = [];
        $campuses = [];
        $team = [];
        foreach ($tickets as $ticket) {
            $date = (string)($ticket['closed_at'] ?? '');
            if ($date === '') {
                $date = substr((string)($ticket['created_at'] ?? ''), 0, 10);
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
            if (trim((string)($ticket['assignee'] ?? '')) !== '') {
                $team[] = trim((string)$ticket['assignee']);
            }
        }
        sort($dates);
        return [
            'ticket_ids' => array_map(fn($ticket) => (int)$ticket['id'], $tickets),
            // موضوع الخطاب عربي دائماً كقالب الخطاب وصفحة الطباعة
            'subject' => 'أعمال منجزة من التذاكر',
            'date_from' => $dates[0] ?? '',
            'date_to' => $dates ? $dates[count($dates) - 1] : '',
            'lab_ids' => array_values(array_unique($labIds)),
            'classroom_ids' => array_values(array_unique($classroomIds)),
            'warehouse_office_ids' => array_values(array_unique($placeIds)),
            'campuses' => $this->officialDedupeList($campuses),
            // أسماء الأماكن (معامل وقاعات) تظهر أيضاً ضمن أسطر الأعمال
            'work_details' => implode("\n", $this->officialTicketWorkLines(
                OfficialReport::normalizeSelectedTickets($tickets)
            )),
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
        $this->requireOfficialCreate();

        $model  = $this->officialModel();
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
                        $users[] = ['id' => $uid, 'name' => $name];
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
        // من قائمة التذاكر لتقرير جديد فقط
        $completedTickets = $model->getCompletedTickets([], 200);
        $prefill = [];
        if ($id <= 0 && empty($oldInput) && isset($_GET['from_tickets'])) {
            $prefill = $this->officialPrefillFromTickets(
                $this->officialParseTicketIds((string)$_GET['from_tickets'])
            );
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
            if (!$existing) {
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
        $workDetails = mb_substr(trim((string)($_POST['work_details'] ?? $_POST['labs'] ?? '')), 0, 2000);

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

        // ---- التذاكر المنجزة المختارة: تحقق بالنطاق والحالة + لقطة ----
        // ما لا يراه المستخدم أو لم يعد منجزاً يُسقط، إلا إن كان بلقطة
        // التقرير المحفوظة وبقي محدداً بالنموذج (تذكرة حُذفت/أُعيد فتحها):
        // تبقى لقطته حتى لا تضيع الطباعة، ويقدر يلغي تحديده لحذفها.
        $postedTicketIds = $this->officialParseTicketIds($_POST['selected_ticket_ids'] ?? []);
        $freshTickets = [];
        if (!empty($postedTicketIds)) {
            foreach ($model->getCompletedTickets($postedTicketIds) as $ticket) {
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
        $selectedTickets = OfficialReport::normalizeSelectedTickets(
            array_merge(array_values($freshTickets), $preservedTickets)
        );
        if ($workDetails === '' && !empty($selectedTickets)) {
            $workDetails = mb_substr(
                implode("\n", $this->officialTicketWorkLines($selectedTickets)),
                0,
                10000
            );
        }

        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '') {
            try {
                $body = (string)$model->templateBody($type, [
                    'subject'   => $subject,
                    'semester'  => $semester,
                    'campuses'  => implode('، ', $campuses),
                    'labs'      => method_exists($model, 'formatSelectedLabs') ? $model->formatSelectedLabs($selectedLabs) : '',
                    'classrooms' => method_exists($model, 'formatSelectedClassrooms') ? $model->formatSelectedClassrooms($selectedClassrooms) : '',
                    'warehouses_offices' => method_exists($model, 'formatSelectedWarehousesOffices') ? $model->formatSelectedWarehousesOffices($selectedPlaces) : '',
                    'date_from' => $dateFrom ?? '',
                    'date_to'   => $dateTo ?? '',
                    'org_line'  => $orgLine,
                ]);
            } catch (Throwable $e) {
                $body = '';
            }
            if ($body !== '' && !empty($selectedTickets)) {
                $body .= "\n\nوقد شملت الأعمال المنجزة من التذاكر ما يلي:\n"
                    . implode("\n", $this->officialTicketWorkLines($selectedTickets));
            }
        }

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
                    'caption' => mb_substr(trim((string)($captions[$i] ?? '')), 0, 255),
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
                    'caption' => mb_substr((string)$freshTickets[$attachmentTicketId]['subject'], 0, 255),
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
            'created_by' => $existing
                ? (int)($this->extractField($existing, 'created_by') ?? ($_SESSION['user_id'] ?? 0))
                : (int)($_SESSION['user_id'] ?? 0),
        ];

        $isUpdate = $id > 0;
        if ($isUpdate) {
            $ok = (bool)$model->update($id, $data);
            $reportId = $id;
        } else {
            $reportId = (int)$model->create($data);
            $ok = $reportId > 0;
        }

        if (!$ok) {
            $this->officialSaveError($id, t('official_save_error'));
            return;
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

        $captionEdits = is_array($_POST['caption'] ?? null) ? $_POST['caption'] : [];
        $orderEdits   = is_array($_POST['photo_order'] ?? null) ? $_POST['photo_order'] : [];
        foreach ($existingPhotos as $pid => $p) {
            if (isset($deletePhotoIds[$pid])) {
                continue;
            }
            if (!array_key_exists($pid, $captionEdits) && !array_key_exists($pid, $orderEdits)) {
                continue;
            }
            $newCaption = array_key_exists($pid, $captionEdits)
                ? mb_substr(trim((string)$captionEdits[$pid]), 0, 255)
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
            ($isUpdate ? 'تعدّل تقرير رسمي' : 'اننشئ تقرير رسمي')
                . (!empty($selectedTickets) ? ' — بلاغات منجزة: ' . count($selectedTickets) : '')
        );

        $_SESSION['official_report_clear_draft'] = 1;
        if ($photoFailed) {
            flash('official_msg', t('official_save_error'), 'alert alert-danger');
        } elseif ($ticketPhotoNotice !== '') {
            flash('official_msg', t('official_saved') . ' ' . $ticketPhotoNotice, 'alert alert-warning');
        } else {
            flash('official_msg', t('official_saved'), 'alert alert-success');
        }
        redirect(url('reports/official_form', ['id' => $reportId]));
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
        if (!$report) {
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

        $this->officialLog('delete', $id, $subject, 'انحذف تقرير رسمي');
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
        if (!$report) {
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
            'اننسخ تقرير رسمي #' . $id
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

        $this->view('reports/official_print', [
            'report' => $report,
            'photos' => is_array($photos) ? $photos : [],
            'types'  => $this->officialTypes(),
        ]);
    }
}
