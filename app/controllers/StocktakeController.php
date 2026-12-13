<?php

if (!class_exists('Stocktake') && defined('APPROOT') && is_file(APPROOT . '/models/Stocktake.php')) {
    require_once APPROOT . '/models/Stocktake.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class StocktakeController extends Controller
{
    private $stocktakeModel;
    private $locationModel;

    public function __construct()
    {
        requireCan('stocktake.view', 'dashboard/index');
        $this->stocktakeModel = $this->model('Stocktake');
        $this->locationModel  = $this->model('Location');

        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $this->stocktakeModel = new Stocktake();
        $this->locationModel  = $this->model('Location');
    }

    public function index()
    {
        $sessions  = $this->stocktakeModel->getSessions();
        $locations = method_exists($this->locationModel, 'getAll') ? $this->locationModel->getAll() : [];

        $this->view('stocktake/index', [
            'sessions'  => $sessions,
            'locations' => $locations,
        ]);
    }

    public function create()
    {
        
        requireCan('stocktake.create', 'stocktake/index');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=stocktake/index');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=stocktake/index');
        }

        $title = trim((string)($_POST['title'] ?? ''));
        $locId = (int)($_POST['location_id'] ?? 0);
        $uid   = (int)($_SESSION['user_id'] ?? 0);

        if ($title === '') {
            $title = 'جرد ميداني — ' . date('Y-m-d');
        }

        $newId = $this->stocktakeModel->createSession($title, $locId > 0 ? $locId : null, $uid);
        if ($newId > 0) {
            redirect('index.php?page=stocktake/scan&id=' . $newId);
            return;
        }

        flash('stocktake_msg', 'تعذر إنشاء جلسة الجرد', 'alert alert-danger');
        redirect('index.php?page=stocktake/index');
    }

    public function scan($id = null)
    {
        requireCan('stocktake.view', 'stocktake/index');
        $id = (int)($id ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            redirect('index.php?page=stocktake/index');
            return;
        }

        $session = $this->stocktakeModel->getSessionById($id);
        if (!$session) {
            flash('stocktake_msg', 'جلسة الجرد غير موجودة', 'alert alert-danger');
            redirect('index.php?page=stocktake/index');
            return;
        }

        $summary = $this->stocktakeModel->getSessionSummary($id);

        $this->view('stocktake/scan', [
            'session' => $session,
            'summary' => $summary,
        ]);
    }

    public function processScan()
    {

    if (!can('stocktake.edit')) {
            header('Content-Type: application/json; charset=utf-8', true, 403);
            echo json_encode(['ok' => false, 'message' => 'لا تملك صلاحية مسح الأجهزة في الجرد (stocktake.edit)'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json; charset=utf-8');

        $sessionId = (int)($_POST['session_id'] ?? 0);
        $code      = trim((string)($_POST['code'] ?? ''));
        $uid       = (int)($_SESSION['user_id'] ?? 0);

        if ($sessionId <= 0 || $code === '') {
            echo json_encode(['ok' => false, 'type' => 'error', 'message' => 'بيانات المسح ناقصة'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $result  = $this->stocktakeModel->scanCode($sessionId, $code, $uid);
        $summary = $this->stocktakeModel->getSessionSummary($sessionId);

        $result['counts'] = [
            'scanned'  => count($summary['scanned']),
            'missing'  => count($summary['missing']),
            'expected' => (int)$summary['expected_count'],
        ];

        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    public function complete()
    {
        requireCan('stocktake.complete', 'stocktake/index');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php?page=stocktake/index');
            return;
        }

        if (function_exists('verify_csrf')) {
            verify_csrf('index.php?page=stocktake/index');
        }

        $sessionId = (int)($_POST['session_id'] ?? 0);
        $session   = $this->stocktakeModel->getSessionById($sessionId);
        if (!$session) {
            redirect('index.php?page=stocktake/index');
            return;
        }

        $summary = $this->stocktakeModel->getSessionSummary($sessionId);
        if ($this->stocktakeModel->completeSession($sessionId)) {
            if (class_exists('ActionLog')) {
                $scannedCnt = count($summary['scanned']);
                $missingCnt = count($summary['missing']);
                ActionLog::record([
                    'module'        => 'assets',
                    'action_type'   => 'update',
                    'item_id'       => $sessionId,
                    'item_name'     => 'جلسة جرد: ' . ($session->title ?? "#{$sessionId}"),
                    'location_id'   => !empty($session->location_id) ? (int)$session->location_id : null,
                    'location_name' => $session->location_name ?? 'جميع المواقع',
                    'note'          => "اعتماد وإغلاق الجرد — تم جرد ({$scannedCnt}) جهاز، ومتبقي/مفقود ({$missingCnt})",
                ]);
            }

            flash('stocktake_msg', 'تم اعتماد وإغلاق جلسة الجرد بنجاح وتسجيلها في صفحة الإجراءات');
        }

        redirect('index.php?page=stocktake/scan&id=' . $sessionId);
    }
}