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
            header('Location: index.php?page=login');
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
     * تصفية بيانات التقرير (الصفوف والملخص) وفق نطاق المواقع والصلاحيات
     */
    private function applyScopeToReportData(array $reportData, array $scopedLocations): array
    {
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowedLocs === null) {
            return $reportData;
        }

        $uid      = (int)($_SESSION['user_id'] ?? 0);
        $userName = mb_strtolower(trim((string)($_SESSION['user_name'] ?? '')));

        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));

        $allowedNames = [];
        foreach ($scopedLocations as $loc) {
            foreach (['name_ar', 'name_en', 'name', 'label'] as $nameKey) {
                $val = mb_strtolower(trim((string)($this->extractField($loc, $nameKey) ?? '')));
                if ($val !== '') {
                    $allowedNames[$val] = true;
                }
            }
        }

        $rawRows      = is_array($reportData['rows'] ?? null) ? $reportData['rows'] : [];
        $filteredRows = array_values(array_filter($rawRows, function ($row) use ($cleanIds, $allowedNames, $uid, $userName) {
            $createdBy  = (int)($this->extractField($row, 'created_by') ?? 0);
            $assignedTo = (int)($this->extractField($row, 'assigned_to') ?? 0);
            $reqFor     = (int)($this->extractField($row, 'requested_for_user_id') ?? 0);
            $creatorStr = mb_strtolower(trim((string)($this->extractField($row, 'creator') ?? '')));

            $isOwn = ($uid > 0 && ($createdBy === $uid || $assignedTo === $uid || $reqFor === $uid))
                || ($userName !== '' && $creatorStr !== '' && $creatorStr === $userName);

            // نطاق شخصي (own): بلاغات الموظف فقط
            if (empty($cleanIds)) {
                return $isOwn;
            }

            // نطاق مواقع محددة (locations): بلاغات المواقع المصرح بها + بلاغات الموظف
            $locId   = (int)($this->extractField($row, 'location_id') ?? 0);
            $locName = mb_strtolower(trim((string)($this->extractField($row, 'location') ?? '')));

            $inLocation = ($locId > 0 && in_array($locId, $cleanIds, true))
                || ($locName !== '' && isset($allowedNames[$locName]));

            return $inLocation || $isOwn;
        }));

        // إعادة احتساب الإحصائيات بما يتطابق مع الصفوف المصفّاة
        $summary = is_array($reportData['summary'] ?? null) ? $reportData['summary'] : [];
        $counts  = [
            'total'       => count($filteredRows),
            'open'        => 0,
            'in_progress' => 0,
            'resolved'    => 0,
            'closed'      => 0,
            'high'        => 0,
            'urgent'      => 0,
            'critical'    => 0,
            'medium'      => 0,
            'low'         => 0,
        ];

        foreach ($filteredRows as $r) {
            $st = mb_strtolower(trim((string)($this->extractField($r, 'status') ?? '')));
            $pr = mb_strtolower(trim((string)($this->extractField($r, 'priority') ?? '')));

            if (in_array($st, ['open', 'مفتوحة', 'مفتوح', 'جديدة'], true)) {
                $counts['open']++;
            } elseif (in_array($st, ['in_progress', 'in progress', 'قيد المعالجة', 'جاري العمل'], true)) {
                $counts['in_progress']++;
            } elseif (in_array($st, ['resolved', 'تم الحل'], true)) {
                $counts['resolved']++;
            } elseif (in_array($st, ['closed', 'مغلقة', 'مغلق'], true)) {
                $counts['closed']++;
            }

            if (in_array($pr, ['high', 'عالية', 'عالي'], true)) {
                $counts['high']++;
            } elseif (in_array($pr, ['urgent', 'critical', 'عاجلة', 'حرجة'], true)) {
                $counts['urgent']++;
                $counts['critical']++;
            } elseif (in_array($pr, ['medium', 'متوسطة', 'متوسط'], true)) {
                $counts['medium']++;
            } elseif (in_array($pr, ['low', 'منخفضة', 'منخفض'], true)) {
                $counts['low']++;
            }
        }

        foreach ($counts as $k => $v) {
            if (array_key_exists($k, $summary)) {
                $summary[$k] = $v;
            }
        }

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

        if (class_exists('ActionLog')) {
            $rowsCount = count($reportData['rows'] ?? []);
            ActionLog::record([
                'module'      => 'tickets',
                'action_type' => 'update',
                'item_id'     => 0,
                'item_name'   => 'تصدير تقرير البلاغات الرسمي (CSV)',
                'location_id' => $filters['location_id'] !== '' ? (int)$filters['location_id'] : null,
                'note'        => "تصدير ملف CSV يحتوي على ({$rowsCount}) سجل",
            ]);
        }

        $filename = 'tickets_official_report_' . date('Y-m-d') . '.csv';

        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, ['جامعة جدة — التقرير الرسمي لبلاغات وتذاكر الدعم الفني'], ',', '"', '');
        fputcsv($out, ['تاريخ الإصدار: ' . date('Y-m-d H:i'), 'أُعد بواسطة: ' . ($_SESSION['user_name'] ?? 'مستخدم')], ',', '"', '');
        fputcsv($out, [], ',', '"', '');
        fputcsv($out, ['رقم التذكرة', 'موضوع البلاغ', 'الموقع / المعمل', 'مقدم البلاغ', 'الأولوية', 'الحالة', 'تاريخ البلاغ'], ',', '"', '');

        foreach (($reportData['rows'] ?? []) as $row) {
            fputcsv($out, [
                $row['id'],
                $row['subject'],
                $row['location'],
                $row['creator'],
                $row['priority'],
                $row['status'],
                $row['date'],
            ], ',', '"', '');
        }

        fclose($out);
        exit;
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
        redirect('index.php?page=reports/official');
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
        $labs = [];
        try {
            $labModel = $this->model('Lab');
            if (method_exists($labModel, 'getAll')) {
                foreach (($labModel->getAll() ?: []) as $lab) {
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

    /**
     * حذف ملف صورة من القرص بأمان:
     * فقط داخل public/uploads/reports/ وباسم ملف بسيط بدون مسارات.
     */
    private function officialUnlinkPhoto(string $path): void
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '' || !preg_match('#(^|/)uploads/reports/([A-Za-z0-9._-]+)$#', $path, $m)) {
            return;
        }
        $base = $m[2];
        if ($base === '.' || $base === '..' || basename($base) !== $base) {
            return;
        }
        $full = dirname(APPROOT) . '/public/uploads/reports/' . $base;
        if (is_file($full)) {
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

        $this->view('reports/official_index', [
            'reports'   => is_array($reports) ? $reports : [],
            'filters'   => $filters,
            'types'     => $types,
            'canCreate' => $this->canCreateOfficial(),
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
                redirect('index.php?page=reports/official');
                return;
            }
            $photos = $model->getPhotos($id);
            $photos = is_array($photos) ? $photos : [];
        }

        $labs = $this->officialLabsPickerData();
        $campuses = [];
        try {
            $labModel = $this->model('Lab');
            if (method_exists($labModel, 'getCampuses')) {
                $campuses = $labModel->getCampuses() ?: [];
            }
        } catch (Throwable $e) {
            $campuses = [];
        }
        if (empty($campuses) && !empty($labs)) {
            $campuses = $this->officialDedupeList(array_column($labs, 'campus'));
        }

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

        $this->view('reports/official_form', [
            'report'    => $report,
            'photos'    => $photos,
            'campuses'  => $campuses,
            'labs'      => $labs,
            'users'     => $users,
            'types'     => $types,
            'templates' => $templates,
            'canCreate' => $this->canCreateOfficial(),
        ]);
    }

    public function officialSave()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect('index.php?page=reports/official');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=reports/official');
        }
        $this->requireOfficialCreate();

        $model = $this->officialModel();
        $types = $this->officialTypes();
        $id    = (int)($_POST['id'] ?? 0);

        $formUrl = 'index.php?page=reports/official_form' . ($id > 0 ? '&id=' . $id : '');

        $existing = null;
        if ($id > 0) {
            $existing = $model->getById($id);
            if (!$existing) {
                flash('official_msg', t('official_not_found'), 'alert alert-danger');
                redirect('index.php?page=reports/official');
                return;
            }
        }

        $subject = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 255);
        if ($subject === '') {
            flash('official_msg', t('official_subject_required'), 'alert alert-danger');
            redirect($formUrl);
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
            flash('official_msg', t('official_date_invalid'), 'alert alert-danger');
            redirect($formUrl);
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
        // اختيار معمل يعبّي مقره تلقائياً حتى لو لم يُعلَّم يدوياً
        $campuses = array_merge($campuses, array_column($selectedLabs, 'campus'));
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

        $body = trim((string)($_POST['body'] ?? ''));
        if ($body === '') {
            try {
                $body = (string)$model->templateBody($type, [
                    'subject'   => $subject,
                    'semester'  => $semester,
                    'campuses'  => implode('، ', $campuses),
                    'labs'      => method_exists($model, 'formatSelectedLabs') ? $model->formatSelectedLabs($selectedLabs) : '',
                    'date_from' => $dateFrom ?? '',
                    'date_to'   => $dateTo ?? '',
                    'org_line'  => $orgLine,
                ]);
            } catch (Throwable $e) {
                $body = '';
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
                if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE || $size > 5 * 1024 * 1024) {
                    flash('official_msg', t('official_photo_too_large'), 'alert alert-danger');
                    redirect($formUrl);
                    return;
                }
                $tmpPath = (string)$tmpPath;
                if ($err !== UPLOAD_ERR_OK || $tmpPath === '' || !is_uploaded_file($tmpPath)) {
                    flash('official_msg', t('official_photo_invalid'), 'alert alert-danger');
                    redirect($formUrl);
                    return;
                }
                $info = @getimagesize($tmpPath);
                $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
                if (!isset($mimeMap[$mime])) {
                    flash('official_msg', t('official_photo_invalid'), 'alert alert-danger');
                    redirect($formUrl);
                    return;
                }
                $uploads[] = [
                    'tmp'     => $tmpPath,
                    'ext'     => $mimeMap[$mime],
                    'caption' => mb_substr(trim((string)($captions[$i] ?? '')), 0, 255),
                ];
            }
        }

        $remainingPhotos = count($existingPhotos) - count($deletePhotoIds);
        if ($remainingPhotos + count($uploads) > 20) {
            flash('official_msg', t('official_photo_limit'), 'alert alert-danger');
            redirect($formUrl);
            return;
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
            flash('official_msg', t('official_save_error'), 'alert alert-danger');
            redirect($formUrl);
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
        if (!empty($uploads)) {
            $dir = dirname(APPROOT) . '/public/uploads/reports/';
            if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
                $photoFailed = true;
            } else {
                if (!is_file($dir . 'index.html')) {
                    @file_put_contents($dir . 'index.html', '');
                }
                if (!is_file($dir . '.htaccess')) {
                    @file_put_contents($dir . '.htaccess', "<FilesMatch \"\\.(php|phtml|phar)$\">\n    Require all denied\n</FilesMatch>\n");
                }

                $maxSort = 0;
                foreach ($existingPhotos as $p) {
                    $maxSort = max($maxSort, $this->officialPhotoSort($p));
                }

                foreach ($uploads as $idx => $up) {
                    $fileName = 'report_' . bin2hex(random_bytes(10)) . '.' . $up['ext'];
                    if (!move_uploaded_file($up['tmp'], $dir . $fileName)) {
                        $photoFailed = true;
                        continue;
                    }
                    $photoId = (int)$model->addPhoto(
                        $reportId,
                        'uploads/reports/' . $fileName,
                        $up['caption'],
                        $maxSort + $idx + 1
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
            $isUpdate ? 'تعديل تقرير رسمي' : 'إنشاء تقرير رسمي'
        );

        if ($photoFailed) {
            flash('official_msg', t('official_save_error'), 'alert alert-danger');
        } else {
            flash('official_msg', t('official_saved'), 'alert alert-success');
        }
        redirect('index.php?page=reports/official_form&id=' . $reportId);
    }

    public function officialDelete()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect('index.php?page=reports/official');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=reports/official');
        }
        $this->requireOfficialCreate();

        $model = $this->officialModel();
        $id    = (int)($_POST['id'] ?? 0);

        $report = $id > 0 ? $model->getById($id) : null;
        if (!$report) {
            flash('official_msg', t('official_not_found'), 'alert alert-danger');
            redirect('index.php?page=reports/official');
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

        $this->officialLog('delete', $id, $subject, 'حذف تقرير رسمي');
        flash('official_msg', t('official_deleted'), 'alert alert-success');
        redirect('index.php?page=reports/official');
    }

    public function officialDuplicate()
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect('index.php?page=reports/official');
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=reports/official');
        }
        $this->requireOfficialCreate();

        $model = $this->officialModel();
        $id    = (int)($_POST['id'] ?? 0);

        $report = $id > 0 ? $model->getById($id) : null;
        if (!$report) {
            flash('official_msg', t('official_not_found'), 'alert alert-danger');
            redirect('index.php?page=reports/official');
            return;
        }

        $newId = (int)$model->duplicate($id, (int)($_SESSION['user_id'] ?? 0));
        if ($newId <= 0) {
            flash('official_msg', t('official_save_error'), 'alert alert-danger');
            redirect('index.php?page=reports/official');
            return;
        }

        $this->officialLog(
            'create',
            $newId,
            (string)($this->extractField($report, 'subject') ?? ''),
            'نسخ تقرير رسمي #' . $id
        );
        flash('official_msg', t('official_duplicated'), 'alert alert-success');
        redirect('index.php?page=reports/official_form&id=' . $newId);
    }

    public function officialPrint()
    {
        $model = $this->officialModel();
        $id    = (int)($_GET['id'] ?? 0);

        $report = $id > 0 ? $model->getById($id) : null;
        if (!$report) {
            flash('official_msg', t('official_not_found'), 'alert alert-danger');
            redirect('index.php?page=reports/official');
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
