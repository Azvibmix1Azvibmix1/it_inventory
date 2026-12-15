<?php

if (!class_exists('TicketSurvey') && defined('APPROOT') && is_file(APPROOT . '/models/TicketSurvey.php')) {
    require_once APPROOT . '/models/TicketSurvey.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class SurveysController extends Controller
{
    private $surveyModel;

    public function __construct()
    {
        $this->surveyModel = new TicketSurvey();
    }

    /**
     * لوحة تحليل رضا المستفيدين (للإدارة وفريق الدعم)
     */
    public function index()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }

        $stats = $this->surveyModel->getAllWithStats();
        $this->view('surveys/index', $stats);
    }

    /**
     * صفحة تقييم المستفيد (تفتح من الإيميل أو من التذكرة مباشرة)
     */
    public function rate()
    {
        $token       = trim((string)($_GET['token'] ?? ''));
        $preselected = (int)($_GET['stars'] ?? 0);

        $survey = $this->surveyModel->getByToken($token);
        if (!$survey) {
            $this->view('surveys/rate', [
                'invalid' => true,
            ]);
            return;
        }

        // إذا ضغط المستخدم على نجمة مباشرة من الإيميل ولم يكن قد قيّم مسبقاً، نحفظ التقييم المبدئي فوراً
        if ($preselected >= 1 && $preselected <= 5 && $survey->rating === null) {
            $this->surveyModel->submitRating($token, $preselected, '');
            $survey = $this->surveyModel->getByToken($token);
            $this->logSurveySubmission($survey, $preselected, '');
        }

        $this->view('surveys/rate', [
            'invalid'     => false,
            'survey'      => $survey,
            'preselected' => $preselected,
            'saved'       => false,
        ]);
    }

    /**
     * حفظ التقييم والملاحظات النصية
     */
    public function submit()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect('index.php');
            return;
        }

        $token   = trim((string)($_POST['token'] ?? ''));
        $rating  = (int)($_POST['rating'] ?? 0);
        $comment = trim((string)($_POST['comment'] ?? ''));

        $survey = $this->surveyModel->getByToken($token);
        if (!$survey || $rating < 1 || $rating > 5) {
            $this->view('surveys/rate', [
                'invalid' => !$survey,
                'survey'  => $survey,
                'error'   => 'الرجاء اختيار تقييم من 1 إلى 5 نجوم.',
            ]);
            return;
        }

        if ($this->surveyModel->submitRating($token, $rating, $comment)) {
            $updated = $this->surveyModel->getByToken($token);
            $this->logSurveySubmission($updated, $rating, $comment);

            $this->view('surveys/rate', [
                'invalid' => false,
                'survey'  => $updated,
                'saved'   => true,
            ]);
            return;
        }

        $this->view('surveys/rate', [
            'invalid' => false,
            'survey'  => $survey,
            'error'   => 'تعذر حفظ التقييم، حاول مرة أخرى.',
        ]);
    }

    private function logSurveySubmission($survey, int $rating, string $comment): void
    {
        if (!class_exists('ActionLog') || !$survey) {
            return;
        }

        $tid = (int)($survey->ticket_id ?? 0);
        ActionLog::record([
            'module'      => 'tickets',
            'action_type' => 'update',
            'item_id'     => $tid,
            'item_name'   => 'تقييم تذكرة #' . $tid,
            'user_name'   => (string)($survey->user_name ?: 'مستفيد'),
            'note'        => "تقييم الرضا: ({$rating}/5 نجوم)" . ($comment !== '' ? " — ملاحظة: {$comment}" : ''),
        ]);
    }
}