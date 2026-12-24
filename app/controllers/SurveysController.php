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
            requireCan('ratings.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }

        $stats = $this->surveyModel->getAllWithStats();
        $stats['can_rating_comments'] = function_exists('can') && can('ratings.comments');
        if (empty($stats['can_rating_comments'])) {
            foreach ((array)($stats['surveys'] ?? []) as $row) {
                $row->comment = null;
            }
        }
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

        // النجمة من رابط الإيميل تنعرض مختارة بس، والحفظ يكون بزر الإرسال
        // (POST + CSRF) عشان فتح الرابط أو معاينته ما يحفظ تقييم من نفسه.

        $this->view('surveys/rate', [
            'invalid'     => false,
            'survey'      => $survey,
            'token'       => $token,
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
            redirect(url('dashboard/index'));
            return;
        }

        $token   = trim((string)($_POST['token'] ?? ''));
        if (function_exists('verify_csrf')) {
            verify_csrf(url('surveys/rate', ['token' => '']) . urlencode($token));
        }
        $rating  = (int)($_POST['rating'] ?? 0);
        $comment = trim((string)($_POST['comment'] ?? ''));

        // رابط عام بدون حساب: حدّ إرسال لكل رابط وعنوان عشان
        // ما يتحول التقييم لحلقة كتابة (10 بالساعة للرابط الواحد)
        if (function_exists('rateLimitHit')) {
            $byToken = rateLimitHit('survey_submit_token', hash('sha256', $token), 10, 3600);
            $byIp = $byToken['allowed']
                ? rateLimitHit('survey_submit_ip', rateLimitClientIp(), 60, 3600)
                : $byToken;
            if (!$byIp['allowed']) {
                $survey = $this->surveyModel->getByToken($token);
                $this->view('surveys/rate', [
                    'invalid' => !$survey,
                    'survey'  => $survey,
                    'token'   => $token,
                    'error'   => t('msg_rate_limited', [
                        'minutes' => rateLimitRetryMinutes((int)$byIp['retry_after']),
                    ]),
                ]);
                return;
            }
        }

        $survey = $this->surveyModel->getByToken($token);
        if (!$survey || $rating < 1 || $rating > 5) {
            $this->view('surveys/rate', [
                'invalid' => !$survey,
                'survey'  => $survey,
                'token'   => $token,
                'error'   => t('surveys_rate_invalid_rating'),
            ]);
            return;
        }

        $result = $this->surveyModel->submitRatingResult($token, $rating, $comment);
        $updated = $this->surveyModel->getByToken($token) ?: $survey;
        if ($result === 'saved') {
            $this->logSurveySubmission($updated, $rating, $comment);
        }
        $errors = [
            'already' => t('surveys_rate_already'),
            'reopened' => t('surveys_rate_reopened'),
            'self' => t('surveys_rate_self'),
            'forbidden' => t('surveys_rate_forbidden'),
            'invalid_rating' => t('surveys_rate_invalid_rating'),
        ];
        $this->view('surveys/rate', [
            'invalid' => false,
            'survey'  => $updated,
            'token'   => $token,
            'saved'   => $result === 'saved',
            'error'   => $result === 'saved' ? '' : ($errors[$result] ?? t('surveys_rate_failed')),
        ]);
    }

    /** تقييم من صفحة البلاغ للمستفيد المسجل، مرة واحدة للدورة. */
    public function submitTicket()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('tickets/index'));
            return;
        }
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        if (function_exists('verify_csrf')) {
            verify_csrf(url('tickets/show', ['id' => $ticketId]));
        }
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = trim((string)($_POST['comment'] ?? ''));
        $result = $this->surveyModel->submitForTicketResult(
            $ticketId, $rating, $comment, (int)($_SESSION['user_id'] ?? 0), 0
        );
        if ($result === 'saved') {
            $survey = $this->surveyModel->getByTicketId($ticketId);
            if ($survey) {
                $survey->user_name = (string)($_SESSION['user_name'] ?? '');
                $this->logSurveySubmission($survey, $rating, $comment);
            }
            flash('ticket_msg', t('surveys_rate_saved_title'));
        } else {
            $errors = [
                'already' => t('surveys_rate_already'),
                'reopened' => t('surveys_rate_reopened'),
                'self' => t('surveys_rate_self'),
                'forbidden' => t('surveys_rate_forbidden'),
                'invalid_rating' => t('surveys_rate_invalid_rating'),
            ];
            flash('ticket_msg', $errors[$result] ?? t('surveys_rate_failed'), 'alert alert-warning');
        }
        redirect(url('tickets/show', ['id' => $ticketId]) . '#ticket-rating');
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
            'item_name'   => 'تقييم بلاغ #' . $tid,
            'user_name'   => (string)($survey->user_name ?: 'مستفيد'),
            'note'        => "تقييم الرضا: ({$rating}/5 نجوم)" . ($comment !== '' ? " — ملاحظة: {$comment}" : ''),
        ]);
    }
}