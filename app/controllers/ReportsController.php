<?php

if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class ReportsController extends Controller
{
    private $reportModel;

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
}