<?php

class ReportsController extends Controller
{
    private $reportModel;

    public function __construct()
    {
        if (function_exists('isLoggedIn') && !isLoggedIn()) {
            header('Location: index.php?page=login');
            exit;
        }
        $this->reportModel = $this->model('Report');
    }

    public function index()
    {
        $filters = [
            'location_id' => trim((string)($_GET['location_id'] ?? '')),
            'status'      => trim((string)($_GET['status'] ?? '')),
            'priority'    => trim((string)($_GET['priority'] ?? '')),
            'date_from'   => trim((string)($_GET['date_from'] ?? '')),
            'date_to'     => trim((string)($_GET['date_to'] ?? '')),
            'q'           => trim((string)($_GET['q'] ?? '')),
        ];

        $reportData = $this->reportModel->getTicketsReport($filters);
        $locations  = $this->reportModel->getLocationsList();

        $this->view('reports/index', [
            'filters'   => $filters,
            'summary'   => $reportData['summary'],
            'rows'      => $reportData['rows'],
            'locations' => $locations,
        ]);
    }

    public function export()
    {
        $filters = [
            'location_id' => trim((string)($_GET['location_id'] ?? '')),
            'status'      => trim((string)($_GET['status'] ?? '')),
            'priority'    => trim((string)($_GET['priority'] ?? '')),
            'date_from'   => trim((string)($_GET['date_from'] ?? '')),
            'date_to'     => trim((string)($_GET['date_to'] ?? '')),
            'q'           => trim((string)($_GET['q'] ?? '')),
        ];

        $reportData = $this->reportModel->getTicketsReport($filters);
        $filename   = 'tickets_official_report_' . date('Y-m-d') . '.csv';

        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, ['جامعة جدة — التقرير الرسمي لبلاغات وتذاكر الدعم الفني']);
        fputcsv($out, ['تاريخ الإصدار: ' . date('Y-m-d H:i'), 'أُعد بواسطة: ' . ($_SESSION['user_name'] ?? 'مستخدم')]);
        fputcsv($out, []);
        fputcsv($out, ['رقم التذكرة', 'موضوع البلاغ', 'الموقع / المعمل', 'مقدم البلاغ', 'الأولوية', 'الحالة', 'تاريخ البلاغ']);

        foreach (($reportData['rows'] ?? []) as $row) {
            fputcsv($out, [
                $row['id'],
                $row['subject'],
                $row['location'],
                $row['creator'],
                $row['priority'],
                $row['status'],
                $row['date'],
            ]);
        }

        fclose($out);
        exit;
    }
}