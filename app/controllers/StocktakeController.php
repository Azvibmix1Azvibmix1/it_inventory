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
        if (function_exists('requireCan')) {
            requireCan('stocktake.view', 'dashboard/index');
        } elseif (function_exists('requirePermission')) {
            requirePermission('stocktake.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }

        $this->stocktakeModel = class_exists('Stocktake') ? new Stocktake() : $this->model('Stocktake');
        $this->locationModel  = $this->model('Location');
    }

    /**
     * جلب المواقع المسموح بها للدور الحالي لتعبئة القائمة المنسدلة
     */
    private function getScopedLocations(): array
    {
        $all = method_exists($this->locationModel, 'getAll') ? ($this->locationModel->getAll() ?: []) : [];
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;

        if (is_array($allowedLocs)) {
            if (empty($allowedLocs)) {
                return [];
            }
            $clean = array_map('intval', $allowedLocs);
            return array_values(array_filter($all, fn($l) => in_array((int)($l->id ?? 0), $clean, true)));
        }

        return $all;
    }

    /**
     * التحقق من أن جلسة الجرد تقع ضمن نطاق مواقع المستخدم أو من إنشائه
     */
    private function canAccessSession($session): bool
    {
        if (!$session) {
            return false;
        }
        if (function_exists('isSuperAdmin') && isSuperAdmin()) {
            return true;
        }

        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowedLocs === null) {
            return true;
        }

        $uid       = (int)($_SESSION['user_id'] ?? 0);
        $createdBy = (int)($session->created_by ?? 0);
        $locId     = (int)($session->location_id ?? 0);

        if (empty($allowedLocs)) {
            return ($uid > 0 && $createdBy === $uid);
        }

        $cleanAllowed = array_map('intval', $allowedLocs);
        if ($locId > 0) {
            return in_array($locId, $cleanAllowed, true);
        }

        return ($uid > 0 && $createdBy === $uid);
    }

    public function index()
    {
        $sessions = $this->stocktakeModel->getSessions() ?: [];

        // تصفية جلسات الجرد المعروضة حسب نطاق مواقع الدور
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if (is_array($allowedLocs)) {
            $sessions = array_values(array_filter($sessions, fn($s) => $this->canAccessSession($s)));
        }

        $locations = $this->getScopedLocations();

        $this->view('stocktake/index', [
            'sessions'  => $sessions,
            'locations' => $locations,
        ]);
    }

    public function create()
    {
        if (function_exists('requireCan')) {
            requireCan('stocktake.create', 'stocktake/index');
        }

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

        // التحقق من نطاق المواقع عند إنشاء جلسة جرد جديدة
        $allowedLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if (is_array($allowedLocs)) {
            $cleanAllowed = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));
            if (empty($cleanAllowed)) {
                flash('stocktake_msg', t('msg_stocktake_own_scope'), 'alert alert-danger');
                redirect('index.php?page=stocktake/index');
                return;
            }
            if ($locId <= 0 || !in_array($locId, $cleanAllowed, true)) {
                flash('stocktake_msg', t('msg_stocktake_choose_location'), 'alert alert-danger');
                redirect('index.php?page=stocktake/index');
                return;
            }
        }

        if ($title === '') {
            $title = 'جرد ميداني — ' . date('Y-m-d');
        }

        $newId = $this->stocktakeModel->createSession($title, $locId > 0 ? $locId : null, $uid);
        if ($newId > 0) {
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module'      => 'assets',
                    'action_type' => 'create',
                    'item_id'     => (int)$newId,
                    'item_name'   => 'بدء جلسة جرد: ' . $title,
                    'location_id' => $locId > 0 ? $locId : null,
                    'note'        => 'اننشئت جلسة جرد ميداني جديدة',
                ]);
            }

            redirect('index.php?page=stocktake/scan&id=' . (int)$newId);
            return;
        }

        flash('stocktake_msg', t('msg_stocktake_create_failed'), 'alert alert-danger');
        redirect('index.php?page=stocktake/index');
    }

    public function scan($id = null)
    {
        if (function_exists('requireCan')) {
            requireCan('stocktake.view', 'stocktake/index');
        }

        $id = (int)($id ?? $_GET['id'] ?? 0);
        if ($id <= 0) {
            redirect('index.php?page=stocktake/index');
            return;
        }

        $session = $this->stocktakeModel->getSessionById($id);
        if (!$session) {
            flash('stocktake_msg', t('msg_stocktake_not_found'), 'alert alert-danger');
            redirect('index.php?page=stocktake/index');
            return;
        }

        if (!$this->canAccessSession($session)) {
            flash('stocktake_msg', t('msg_stocktake_out_of_scope'), 'alert alert-danger');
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
        if (ob_get_level() > 0) {
            ob_end_clean();
        }

        $canEdit = function_exists('can')
            ? can('stocktake.edit')
            : (function_exists('isSuperAdmin') && isSuperAdmin());

        if (!$canEdit) {
            header('Content-Type: application/json; charset=utf-8', true, 403);
            echo json_encode([
                'ok'      => false,
                'type'    => 'error',
                'message' => t('msg_stocktake_no_perm_scan')
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['ok' => false, 'type' => 'error', 'message' => t('msg_stocktake_scan_incomplete')], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $sessionToken = (string)($_SESSION['_csrf_token'] ?? '');
        $postToken    = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
        if ($sessionToken === '' || $postToken === '' || !hash_equals($sessionToken, $postToken)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'type' => 'error', 'message' => t('msg_stocktake_scan_incomplete')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $sessionId = (int)($_POST['session_id'] ?? 0);
        $code      = trim((string)($_POST['code'] ?? ''));
        $uid       = (int)($_SESSION['user_id'] ?? 0);

        if ($sessionId <= 0 || $code === '') {
            echo json_encode(['ok' => false, 'type' => 'error', 'message' => t('msg_stocktake_scan_incomplete')], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $session = $this->stocktakeModel->getSessionById($sessionId);
        if (!$session || !$this->canAccessSession($session)) {
            header('Content-Type: application/json; charset=utf-8', true, 403);
            echo json_encode([
                'ok'      => false,
                'type'    => 'error',
                'message' => t('msg_stocktake_session_scope')
            ], JSON_UNESCAPED_UNICODE);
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
        if (function_exists('requireCan')) {
            requireCan('stocktake.complete', 'stocktake/index');
        }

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

        if (!$this->canAccessSession($session)) {
            flash('stocktake_msg', t('msg_stocktake_no_perm_complete_scope'), 'alert alert-danger');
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
                    'location_name' => $session->location_name ?? 'كل المواقع',
                    'note'          => "اعتمدنا وسكّرنا الجرد — انجرد ({$scannedCnt}) جهاز، وباقي/مفقود ({$missingCnt})",
                ]);
            }

            flash('stocktake_msg', t('msg_stocktake_completed'));
        }

        redirect('index.php?page=stocktake/scan&id=' . $sessionId);
    }
}