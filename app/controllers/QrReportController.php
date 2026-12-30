<?php

if (!class_exists('QrReporter') && defined('APPROOT') && is_file(APPROOT . '/models/QrReporter.php')) {
    require_once APPROOT . '/models/QrReporter.php';
}
if (!class_exists('Classroom') && defined('APPROOT') && is_file(APPROOT . '/models/Classroom.php')) {
    require_once APPROOT . '/models/Classroom.php';
}
if (!class_exists('Beneficiary') && defined('APPROOT') && is_file(APPROOT . '/models/Beneficiary.php')) {
    require_once APPROOT . '/models/Beneficiary.php';
}
if (!class_exists('Ticket') && defined('APPROOT') && is_file(APPROOT . '/models/Ticket.php')) {
    require_once APPROOT . '/models/Ticket.php';
}
if (!class_exists('TicketSurvey') && defined('APPROOT') && is_file(APPROOT . '/models/TicketSurvey.php')) {
    require_once APPROOT . '/models/TicketSurvey.php';
}
if (!class_exists('TicketTemplate') && defined('APPROOT') && is_file(APPROOT . '/models/TicketTemplate.php')) {
    require_once APPROOT . '/models/TicketTemplate.php';
}

/**
 * بلاغ مشكلة قاعة بالباركود على الباب.
 * المسح يفتح صفحة القاعة. وضع التجربة للعرض: رقم واتساب (+ الاسم اختياري)
 * ودخول مباشر بدون أي رمز. أو بريد + رمز تحقق، حسب الإعدادات.
 * بعد التحقق الجلسة محدودة: صفحة التذاكر فقط (الحارس في public/index.php).
 */
class QrReportController extends Controller
{
    private $reporterModel;
    private $roomModel;
    private $ticketModel;
    private $beneficiaryModel;

    /** مشاكل جاهزة: مفتاح ثابت => مفتاح لغة */
    public const PROBLEMS = [
        'projector' => 'qr_problem_projector',
        'board'     => 'qr_problem_board',
        'ac'        => 'qr_problem_ac',
        'lighting'  => 'qr_problem_lighting',
        'cleaning'  => 'qr_problem_cleaning',
        'computer'  => 'qr_problem_computer',
        'other'     => 'qr_problem_other',
    ];

    /** مشاكل عامة للمستودع/المكتب: بدون بروجكتر/سبورة/جاهزية قاعة */
    public const PROBLEMS_PLACE = [
        'equipment' => 'qr_problem_equipment',
        'computer'  => 'qr_problem_computer_place',
        'printer'   => 'qr_problem_printer',
        'ac'        => 'qr_problem_ac',
        'lighting'  => 'qr_problem_lighting',
        'cleaning'  => 'qr_problem_cleaning',
        'other'     => 'qr_problem_other',
    ];

    private function placeTypeOf($room): string
    {
        return $room ? Classroom::normalizePlaceType((string)($room->place_type ?? 'classroom')) : 'classroom';
    }

    private function problemsForRoom($room): array
    {
        return $this->placeTypeOf($room) === 'classroom' ? self::PROBLEMS : self::PROBLEMS_PLACE;
    }

    public function __construct()
    {
        $this->reporterModel = new QrReporter();
        $this->roomModel = new Classroom();
        $this->ticketModel = new Ticket();
        $this->beneficiaryModel = new Beneficiary();
    }

    /** قالب يناسب هذا المكان: عام أو لقسم المكان، وبدون بروجكتر/سبورة خارج القاعات */
    private function templateFitsRoom($template, $room): bool
    {
        $isClassroom = $this->placeTypeOf($room) === 'classroom';
        if (!$isClassroom && in_array((string)($template->code ?? ''), ['projector', 'smart_board'], true)) {
            return false;
        }
        if (!function_exists('departmentScopeDepartmentSection')) return true;
        $dept = trim((string)($template->department ?? ''));
        // معامل الحاسب تخدم حاسب/شبكة/برامج الفصول والمكاتب أيضاً،
        // وعزل بلاغها بالمكان؛ إخفاؤها كان يلغي قوالب الباركود الثلاثة
        if (in_array($dept, ['computer_labs', 'copiers', 'maintenance'], true)) {
            return true;
        }
        $section = departmentScopeDepartmentSection($dept);
        return $section === null || $section === ($isClassroom ? 'classrooms' : 'warehouses_offices');
    }

    private function render(array $data): void
    {
        $data['problems'] = $this->problemsForRoom($data['room'] ?? null);
        $templates = (($data['step'] ?? '') === 'tickets' && class_exists('TicketTemplate'))
            ? (new TicketTemplate())->all(true, true) : [];
        $room = $data['room'] ?? null;
        $data['ticket_templates'] = array_values(array_filter(
            $templates, fn($template) => $this->templateFitsRoom($template, $room)));
        require APPROOT . '/views/qr/report.php';
    }

    private function reporterSession(): ?array
    {
        $r = $_SESSION['qr_reporter'] ?? null;
        if (!is_array($r) || trim((string)($r['email'] ?? '')) === '') {
            return null;
        }
        if ((int)($r['expires_at'] ?? 0) < time()) {
            unset($_SESSION['qr_reporter']);
            return null;
        }
        return $r;
    }

    /** هوية المبلّغ: واتساب أو بريد حسب القناة */
    private function identityParts(string $identity, string $channel): array
    {
        return $channel === 'whatsapp_demo'
            ? [$identity, '']
            : ['', $identity];
    }

    private function renderBlocked($room, string $identity = ''): void
    {
        unset($_SESSION['qr_reporter'], $_SESSION['qr_pending']);
        $this->render($this->pageData($room, 'email', [
            'email' => $identity,
            'error' => t('qr_msg_blocked'),
        ]));
    }

    private function roomOr404(int $id)
    {
        $room = $id > 0 ? $this->roomModel->getById($id) : null;
        if (!$room) {
            http_response_code(404);
            $this->render(['step' => 'not_found', 'room' => null]);
            exit;
        }
        $room->place_type = $this->placeTypeOf($room);
        // الجاهزية مفهوم قاعة بس؛ المستودع/المكتب بلاغ عام بدونها
        $room->readiness = $room->place_type === 'classroom'
            ? Classroom::roomReadiness($room) : null;
        return $room;
    }

    /** تحديثات بلاغات المبلّغ الظاهرة له بس (الداخلية محجوبة بالنموذج) */
    private function myTicketsWithUpdates(string $identity): array
    {
        $tickets = $this->reporterModel->ticketsForReporter($identity);
        $updates = [];
        if ($tickets !== [] && method_exists($this->ticketModel, 'getVisibleUpdatesForTickets')) {
            $updates = $this->ticketModel->getVisibleUpdatesForTickets(
                array_map(fn($t) => (int)$t->id, $tickets));
        }
        $ratings = [];
        $surveyModel = null;
        if ($tickets !== [] && class_exists('TicketSurvey')) {
            try {
                $surveyModel = new TicketSurvey();
                $ratings = $surveyModel->latestForTickets(
                    array_map(fn($t) => (int)$t->id, $tickets));
            } catch (Throwable $e) {
                $ratings = [];
                $surveyModel = null;
            }
        }
        $beneficiaryId = (int)($_SESSION['qr_reporter']['beneficiary_id'] ?? 0);
        foreach ($tickets as $t) {
            $t->visible_updates = $updates[(int)$t->id] ?? [];
            $rating = $ratings[(int)$t->id] ?? null;
            $t->rating = $rating;
            $t->can_rate = $rating
                && ($rating->status ?? '') === 'active'
                && $rating->rating === null
                && $beneficiaryId > 0
                && (int)($rating->beneficiary_id ?? 0) === $beneficiaryId
                && TicketSurvey::isClosedStatus($t->status ?? '')
                // الفني لا يقيّم عمله ولو بلّغ هو بالباركود
                && !($surveyModel && $surveyModel->beneficiaryIsTechnician(
                    $beneficiaryId, (int)($rating->technician_id ?? 0)));
        }
        return $tickets;
    }

    private function pageData($room, string $step, array $extra = []): array
    {
        return array_merge([
            'step' => $step,
            'room' => $room,
            'open_tickets' => $room ? $this->reporterModel->openTicketsForPlace((int)$room->id, $this->placeTypeOf($room)) : [],
            'reporter' => $this->reporterSession(),
            'my_tickets' => [],
            'email' => '',
            'mode' => QrReporter::verificationMode(),
            'error' => '',
            'notice' => '',
        ], $extra);
    }

    /** صفحة القاعة من الباركود: index.php?page=qr/classroom&id=.. */
    public function classroom(): void
    {
        $room = $this->roomOr404((int)($_GET['id'] ?? 0));
        $reporter = $this->reporterSession();
        if ($reporter !== null) {
            [$wa, $em] = $this->identityParts((string)$reporter['email'], (string)($reporter['channel'] ?? 'email'));
            if ($this->beneficiaryModel->isBlocked($wa, $em)) {
                $this->renderBlocked($room);
                return;
            }
            // مسح قاعة ثانية وهو متحقق: التذكرة الجديدة لهذي القاعة
            $_SESSION['qr_reporter']['classroom_id'] = (int)$room->id;
            $_SESSION['qr_reporter']['place_id'] = (int)$room->id;
            $_SESSION['qr_reporter']['place_type'] = $this->placeTypeOf($room);
            $this->render($this->pageData($room, 'tickets', [
                'my_tickets' => $this->myTicketsWithUpdates((string)$reporter['email']),
            ]));
            return;
        }
        $pending = $_SESSION['qr_pending'] ?? null;
        if (is_array($pending) && (int)($pending['classroom_id'] ?? 0) === (int)$room->id
            && trim((string)($pending['email'] ?? '')) !== '') {
            $this->render($this->pageData($room, 'code', [
                'email' => (string)$pending['email'],
            ]));
            return;
        }
        $this->render($this->pageData($room, 'email'));
    }

    /** إرسال رمز التحقق للبريد */
    public function sendCode(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('qr/classroom', ['id' => '']) . (int)($_GET['id'] ?? 0));
            return;
        }
        $room = $this->roomOr404((int)($_POST['place_id'] ?? $_POST['classroom_id'] ?? 0));
        verify_csrf(url('qr/classroom', ['id' => '']) . (int)$room->id);

        $mode = QrReporter::verificationMode();
        if ($mode === 'whatsapp_official') {
            $this->render($this->pageData($room, 'email', ['error' => t('qr_msg_whatsapp_official')]));
            return;
        }
        $isWhatsapp = $mode === 'whatsapp_demo';
        if ($isWhatsapp) {
            $email = QrReporter::normalizeWhatsapp((string)($_POST['whatsapp'] ?? $_POST['email'] ?? ''));
            if ($email === '') {
                $this->render($this->pageData($room, 'email', [
                    'email' => trim((string)($_POST['whatsapp'] ?? '')),
                    'error' => t('qr_msg_whatsapp_invalid'),
                ]));
                return;
            }
            // وضع التجربة دخول مباشر بدون رمز، فهو أكثر نقطة مكشوفة:
            // حدّ دخول قبل إنشاء أي سجل مستفيد/مبلّغ. سخي لشبكة قاعة
            // مشتركة (30 دخولاً بالساعة من العنوان) و10 لنفس الرقم،
            // والجلسة نفسها تعيش 8 ساعات فالدخول المتكرر مو طبيعي.
            if (function_exists('rateLimitHit')) {
                $byIp = rateLimitHit('qr_demo_ip', QrReporter::clientIp(), 30, 3600);
                $byNumber = $byIp['allowed']
                    ? rateLimitHit('qr_demo_number', $email, 10, 3600)
                    : $byIp;
                if (!$byNumber['allowed']) {
                    $this->render($this->pageData($room, 'email', [
                        'email' => $email,
                        'error' => t('qr_msg_rate_limited', [
                            'minutes' => rateLimitRetryMinutes((int)$byNumber['retry_after']),
                        ]),
                    ]));
                    return;
                }
            }
            // وضع تجربة للعرض: بدون رسالة وبدون رمز، دخول مباشر لصفحة التذاكر
            $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
            $beneficiary = $this->beneficiaryModel->enterFromQr($email, '', $name, (int)$room->id);
            if ($beneficiary === null) {
                $this->renderBlocked($room, $email);
                return;
            }
            if ($name === '') {
                $name = trim((string)($beneficiary->name ?? ''));
            }
            $reporter = $this->reporterModel->upsertReporter($email, $email, 'whatsapp_demo', $name);
            unset($_SESSION['qr_pending']);
            if (function_exists('regenerateSessionId')) {
                regenerateSessionId(true);
            } elseif (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
            }
            $_SESSION['qr_reporter'] = [
                'id' => (int)($reporter->id ?? 0),
                'beneficiary_id' => (int)($beneficiary->id ?? 0),
                'email' => $email,
                'channel' => 'whatsapp_demo',
                'name' => $name,
                'classroom_id' => (int)$room->id,
                'place_id' => (int)$room->id,
                'place_type' => $this->placeTypeOf($room),
                'verified_at' => time(),
                'expires_at' => time() + 8 * 3600,
            ];
            redirect(url('qr/tickets'));
            return;
        } else {
            $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            if (!QrReporter::emailAllowed($email)) {
                $domains = QrReporter::allowedDomains();
                $this->render($this->pageData($room, 'email', [
                    'email' => $email,
                    'error' => $domains === []
                        ? t('qr_msg_email_invalid')
                        : t('qr_msg_email_domain', ['domain' => implode('، ', $domains)]),
                ]));
                return;
            }
        }

        if ($this->beneficiaryModel->isBlocked('', $email)) {
            $this->renderBlocked($room, $email);
            return;
        }
        $limitError = $this->reporterModel->sendLimitError($email, QrReporter::clientIp());
        if ($limitError !== '') {
            $this->render($this->pageData($room, 'email', [
                'email' => $email,
                'error' => t($limitError),
            ]));
            return;
        }

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $channel = 'email';
        $codeId = $this->reporterModel->storeCode($email, $code, (int)$room->id, QrReporter::clientIp(), $channel);
        if ($codeId <= 0 || !$this->sendCodeEmail($email, $code, $room)) {
            if ($codeId > 0) {
                $this->reporterModel->deleteCode($codeId);
            }
            $this->render($this->pageData($room, 'email', [
                'email' => $email,
                'error' => t('qr_msg_send_failed'),
            ]));
            return;
        }

        $_SESSION['qr_pending'] = [
            'email' => $email,
            'channel' => $channel,
            'classroom_id' => (int)$room->id,
            'place_id' => (int)$room->id,
            'place_type' => $this->placeTypeOf($room),
        ];
        $this->render($this->pageData($room, 'code', [
            'email' => $email,
            'notice' => t('qr_msg_code_sent', ['email' => $email]),
        ]));
    }

    private function sendCodeEmail(string $email, string $code, $room): bool
    {
        $subject = t('qr_email_subject');
        $roomLabel = trim((string)$room->campus . ' - ' . (string)$room->building . ' - ' . (string)$room->name, ' -');
        $html = '<!DOCTYPE html><html lang="ar" dir="rtl"><body style="font-family:Tahoma,Arial,sans-serif;direction:rtl;text-align:right;">'
            . '<p>' . htmlspecialchars(t('qr_email_intro', ['room' => $roomLabel]), ENT_QUOTES, 'UTF-8') . '</p>'
            . '<p style="font-size:32px;font-weight:bold;letter-spacing:6px;" dir="ltr">' . $code . '</p>'
            . '<p>' . htmlspecialchars(t('qr_email_expiry'), ENT_QUOTES, 'UTF-8') . '</p>'
            . '</body></html>';

        $mailHelper = APPROOT . '/helpers/mail_helper.php';
        if (is_file($mailHelper)) {
            require_once $mailHelper;
        }
        if (function_exists('send_html_email')) {
            $result = send_html_email($email, $subject, $html);
            if (!empty($result['ok'])) {
                return true;
            }
            error_log('[QrReport mail] ' . (string)($result['error'] ?? 'unknown'));
            return false;
        }
        $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n";
        return @mail($email, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers);
    }

    /** التحقق من الرمز وبدء جلسة المبلّغ المحدودة */
    public function verify(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('qr/classroom', ['id' => '']) . (int)($_GET['id'] ?? 0));
            return;
        }
        $room = $this->roomOr404((int)($_POST['place_id'] ?? $_POST['classroom_id'] ?? 0));
        verify_csrf(url('qr/classroom', ['id' => '']) . (int)$room->id);

        $pending = $_SESSION['qr_pending'] ?? null;
        $channel = is_array($pending) ? (string)($pending['channel'] ?? 'email') : 'email';
        $email = is_array($pending) ? trim((string)($pending['email'] ?? '')) : '';
        if ($channel !== 'whatsapp_demo') {
            $email = mb_strtolower($email);
        }
        $code = preg_replace('/\D+/', '', (string)($_POST['code'] ?? '')) ?? '';
        $identityOk = $channel === 'whatsapp_demo'
            ? QrReporter::normalizeWhatsapp($email) === $email && $email !== ''
            : QrReporter::emailAllowed($email);
        if ($email === '' || !$identityOk) {
            unset($_SESSION['qr_pending']);
            $this->render($this->pageData($room, 'email', ['error' => t('qr_msg_code_expired')]));
            return;
        }

        // حدّ فشل التحقق عبر الرموز المتعاقبة: كل رمز جديد كان
        // يصفّر عدّاد محاولاته الخمس، فنجمع الفشل على البريد
        // والعنوان بنافذة 15 دقيقة فوق حدّ الرمز الواحد الموجود.
        if (function_exists('rateLimitStatus')) {
            $failStatus = rateLimitStatus('qr_verify_fail_email', $email, 15, 900);
            if ($failStatus['allowed']) {
                $failStatus = rateLimitStatus('qr_verify_fail_ip', QrReporter::clientIp(), 30, 900);
            }
            if (!$failStatus['allowed']) {
                unset($_SESSION['qr_pending']);
                $this->render($this->pageData($room, 'email', [
                    'email' => $email,
                    'error' => t('qr_msg_rate_limited', [
                        'minutes' => rateLimitRetryMinutes((int)$failStatus['retry_after']),
                    ]),
                ]));
                return;
            }
        }

        $error = $this->reporterModel->verifyCode($email, $code);
        if ($error !== '') {
            if (function_exists('rateLimitHit')
                && in_array($error, ['qr_msg_code_wrong', 'qr_msg_code_locked'], true)) {
                rateLimitHit('qr_verify_fail_email', $email, 15, 900);
                rateLimitHit('qr_verify_fail_ip', QrReporter::clientIp(), 30, 900);
            }
            $step = $error === 'qr_msg_code_wrong' ? 'code' : 'email';
            if ($step === 'email') {
                unset($_SESSION['qr_pending']);
            }
            $this->render($this->pageData($room, $step, [
                'email' => $email,
                'error' => t($error),
            ]));
            return;
        }

        [$wa, $em] = $this->identityParts($email, $channel);
        $beneficiary = $this->beneficiaryModel->enterFromQr($wa, $em, '', (int)$room->id);
        if ($beneficiary === null) {
            $this->renderBlocked($room, $email);
            return;
        }
        $reporter = $this->reporterModel->upsertReporter($email, $channel === 'whatsapp_demo' ? $email : '', $channel);
        unset($_SESSION['qr_pending']);
        // جلسة جديدة بعد التحقق، وبدون أي صلاحية بالموقع غير التذاكر
        if (function_exists('regenerateSessionId')) {
            regenerateSessionId(true);
        } elseif (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['qr_reporter'] = [
            'id' => (int)($reporter->id ?? 0),
            'beneficiary_id' => (int)($beneficiary->id ?? 0),
            'email' => $email,
            'channel' => $channel,
            'name' => trim((string)($beneficiary->name ?? '')),
            'classroom_id' => (int)$room->id,
            'place_id' => (int)$room->id,
            'place_type' => $this->placeTypeOf($room),
            'verified_at' => time(),
            'expires_at' => time() + 8 * 3600,
        ];
        redirect(url('qr/tickets'));
    }

    /** صفحة التذاكر الوحيدة للمبلّغ: بلاغ جديد + تذاكره */
    public function tickets(): void
    {
        $reporter = $this->reporterSession();
        if ($reporter === null) {
            redirect(url('qr/classroom', ['id' => '']) . (int)($_GET['id'] ?? 0));
            return;
        }
        $roomId = (int)($_GET['id'] ?? $reporter['place_id'] ?? $reporter['classroom_id'] ?? 0);
        $room = $this->roomOr404($roomId);
        [$wa, $em] = $this->identityParts((string)$reporter['email'], (string)($reporter['channel'] ?? 'email'));
        if ($this->beneficiaryModel->isBlocked($wa, $em)) {
            $this->renderBlocked($room);
            return;
        }
        $_SESSION['qr_reporter']['classroom_id'] = (int)$room->id;
        $_SESSION['qr_reporter']['place_id'] = (int)$room->id;
        $_SESSION['qr_reporter']['place_type'] = $this->placeTypeOf($room);
        $this->render($this->pageData($room, 'tickets', [
            'my_tickets' => $this->myTicketsWithUpdates((string)$reporter['email']),
            'notice' => trim((string)($_GET['done'] ?? '')) !== ''
                ? t($this->placeTypeOf($room) === 'classroom' ? 'qr_msg_ticket_created_no' : 'qr_msg_ticket_created_no_place', ['no' => trim((string)$_GET['done'])])
                : '',
        ]));
    }

    /** رفع بلاغ: يروح مباشرة لقسم القاعات ومربوط بالقاعة */
    public function create(): void
    {
        $reporter = $this->reporterSession();
        if ($reporter === null) {
            redirect(url('qr/classroom', ['id' => '']) . (int)($_POST['place_id'] ?? $_POST['classroom_id'] ?? 0));
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('qr/tickets'));
            return;
        }
        $room = $this->roomOr404((int)($_POST['place_id'] ?? $_POST['classroom_id'] ?? $reporter['place_id'] ?? $reporter['classroom_id'] ?? 0));
        verify_csrf(url('qr/tickets'));
        [$wa, $em] = $this->identityParts((string)$reporter['email'], (string)($reporter['channel'] ?? 'email'));
        if ($this->beneficiaryModel->isBlocked($wa, $em)) {
            $this->renderBlocked($room);
            return;
        }

        // إغراق البلاغات والصور: 10 بلاغات بالساعة للمبلّغ الواحد
        // و30 من العنوان (قاعة كاملة على شبكة واحدة ما تنحجب)
        if (function_exists('rateLimitHit')) {
            $byReporter = rateLimitHit('qr_ticket_reporter', (string)$reporter['email'], 10, 3600);
            $byIp = $byReporter['allowed']
                ? rateLimitHit('qr_ticket_ip', QrReporter::clientIp(), 30, 3600)
                : $byReporter;
            if (!$byIp['allowed']) {
                $this->render($this->pageData($room, 'tickets', [
                    'my_tickets' => $this->myTicketsWithUpdates((string)$reporter['email']),
                    'error' => t('qr_msg_rate_limited', [
                        'minutes' => rateLimitRetryMinutes((int)$byIp['retry_after']),
                    ]),
                ]));
                return;
            }
        }

        $problems = $this->problemsForRoom($room);
        $problem = (string)($_POST['problem'] ?? '');
        if (!isset($problems[$problem])) {
            $problem = 'other';
        }
        $template = null;
        $templateId = (int)($_POST['template_id'] ?? 0);
        if ($templateId > 0 && class_exists('TicketTemplate')) {
            $candidate = (new TicketTemplate())->find($templateId, true);
            if ($candidate && !empty($candidate->show_in_qr) && $this->templateFitsRoom($candidate, $room)) {
                $template = $candidate;
            }
        }
        $description = mb_substr(trim((string)($_POST['description'] ?? '')), 0, 2000);
        if ($description === '' && $template) {
            $description = (string)$template->description;
        }
        $postedSubject = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 190);
        $phone = mb_substr(preg_replace('/[^0-9+]/', '', (string)($_POST['phone'] ?? '')) ?? '', 0, 50);
        $problemLabel = $template ? (string)$template->name : t($problems[$problem]);
        $roomLabel = trim((string)$room->campus . ' - ' . (string)$room->building . ' - ' . (string)$room->name, ' -');

        // صورة اختيارية: تحقق قبل إنشاء التذكرة حتى لا تضيع الصورة بصمت
        $photoError = $this->validatePhoto();
        if ($photoError !== '') {
            $this->render($this->pageData($room, 'tickets', [
                'my_tickets' => $this->myTicketsWithUpdates((string)$reporter['email']),
                'error' => $photoError,
            ]));
            return;
        }

        $fullDescription = $problemLabel . ' — ' . $roomLabel;
        if ($description !== '') {
            $fullDescription .= "\n" . $description;
        }
        $isWhatsapp = ($reporter['channel'] ?? '') === 'whatsapp_demo';
        if ($isWhatsapp) {
            $phone = (string)$reporter['email']; // رقم الواتساب المتحقق منه
        }
        // جوال/بريد المبلّغ ما ينزرع بالوصف أبداً: الوصف ينشاف
        // لغير الطاقم، والتواصل محفوظ بحقوله الخاصة المحجوبة
        // عنهم (reporter_phone/reporter_email/contact_info)
        if (trim((string)($reporter['name'] ?? '')) !== '') {
            $fullDescription .= "\n" . t('qr_ticket_name_line', ['name' => (string)$reporter['name']]);
        }

        // مستفيد بدون حساب/صلاحية: ينشأ/يتحدث من هوية البلاغ ويرتبط بالتذكرة
        $beneficiary = $this->beneficiaryModel->enterFromQr(
            $isWhatsapp ? $phone : ($phone !== '' ? QrReporter::normalizeWhatsapp($phone) : ''),
            $isWhatsapp ? '' : (string)$reporter['email'],
            trim((string)($reporter['name'] ?? '')),
            (int)$room->id
        );
        if ($beneficiary === null) {
            $this->renderBlocked($room);
            return;
        }
        $_SESSION['qr_reporter']['beneficiary_id'] = (int)$beneficiary->id;

        $placeType = $this->placeTypeOf($room);
        $isClassroom = $placeType === 'classroom';
        $placeTeam = $isClassroom
            ? QrReporter::classroomsDepartmentCode()
            : QrReporter::warehousesOfficesDepartmentCode();
        $team = $placeTeam;
        if ($template && function_exists('departmentScopeDepartmentSection')) {
            $placeSection = $isClassroom ? 'classrooms' : 'warehouses_offices';
            // قالب عام أو لقسم المكان نفسه يوجّه البلاغ؛ قالب قسم آخر
            // لا يكسر عزل القاعات والمستودعات والمكاتب في بلاغ الباركود.
            // آلات التصوير والصيانة يخدمان كل الأماكن فيوجّهان دائماً.
            $templateDept = trim((string)$template->department);
            if ($templateDept !== ''
                && (departmentScopeDepartmentSection($templateDept) === $placeSection
                    || in_array($templateDept,
                        ['copiers', 'maintenance', 'computer_labs'], true))) {
                $team = $templateDept;
            }
        }
        if (!$template && in_array($problem, ['ac', 'lighting'], true)) {
            // تكييف/إضاءة من مشاكل الباركود الجاهزة يروحان للصيانة
            $team = 'maintenance';
        }
        if (!$template && $problem === 'computer') {
            // حاسب الفصل/المكتب لمعامل الحاسب، لا لآلات التصوير افتراضياً
            $team = 'computer_labs';
        }
        if (!$template && $problem === 'printer') {
            $team = 'copiers';
        }
        $subject = renamedTicketSubject($postedSubject !== '' ? $postedSubject
            : ($template ? (string)$template->subject
                : t('qr_ticket_subject', ['problem' => $problemLabel, 'room' => (string)$room->name])));
        $ticketId = $this->ticketModel->add([
            'beneficiary_id' => (int)$beneficiary->id,
            'created_by' => $this->reporterModel->systemUserId(),
            // المستودع/المكتب ما يعبّي classroom_id أبداً
            'classroom_id' => $isClassroom ? (int)$room->id : null,
            'places' => [['type' => $placeType, 'id' => (int)$room->id]],
            'subject' => $subject,
            'description' => $fullDescription,
            'contact_info' => $phone !== '' ? $phone : (string)$reporter['email'],
            'team' => $team,
            'priority' => $template ? (string)$template->priority : 'Medium',
            'reporter_email' => $isWhatsapp ? '' : (string)$reporter['email'],
            'reporter_phone' => $phone,
            'source' => $isClassroom
                ? ($isWhatsapp ? 'qr_whatsapp_demo' : 'qr_classroom')
                : ($isWhatsapp ? 'qr_' . $placeType . '_whatsapp_demo' : 'qr_' . $placeType),
        ]);
        if (!is_int($ticketId) || $ticketId <= 0) {
            $this->render($this->pageData($room, 'tickets', [
                'my_tickets' => $this->myTicketsWithUpdates((string)$reporter['email']),
                'error' => t('qr_msg_ticket_failed'),
            ]));
            return;
        }

        $this->reporterModel->savePhone((string)$reporter['email'], $phone);
        $photoSaved = $this->savePhoto($ticketId);
        $ticketNo = 'TCK-' . str_pad((string)$ticketId, 6, '0', STR_PAD_LEFT);
        redirect(url('qr/tickets', $photoSaved ? ['done' => $ticketNo] : ['done' => $ticketNo, 'photo_failed' => 1]));
    }

    private function validatePhoto(): string
    {
        $file = $_FILES['photo'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return '';
        }
        if ((int)$file['error'] !== UPLOAD_ERR_OK) {
            return t('qr_msg_photo_failed');
        }
        if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
            return t('qr_msg_photo_big');
        }
        $info = @getimagesize((string)($file['tmp_name'] ?? ''));
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return t('qr_msg_photo_invalid');
        }
        return '';
    }

    private function savePhoto(int $ticketId): bool
    {
        $file = $_FILES['photo'] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return true;
        }
        $info = @getimagesize((string)($file['tmp_name'] ?? ''));
        $mime = is_array($info) ? (string)($info['mime'] ?? '') : '';
        $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? '';
        if ($ext === '') {
            return false;
        }
        $root = defined('APPROOT') ? dirname(APPROOT) : dirname(__DIR__, 2);
        $baseDir = $root . '/storage/tickets/';
        $uploadDir = $baseDir . 'ticket_' . $ticketId . '/';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }
        if (is_dir($baseDir)) {
            if (!is_file($baseDir . '.htaccess')) {
                @file_put_contents($baseDir . '.htaccess', "Require all denied\n");
            }
            if (!is_file($baseDir . 'index.html')) {
                @file_put_contents($baseDir . 'index.html', '');
            }
        }
        $newName = 'qr_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!is_dir($uploadDir) || !@move_uploaded_file((string)$file['tmp_name'], $uploadDir . $newName)) {
            return false;
        }
        $stored = $this->ticketModel->addAttachment([
            'ticket_id' => $ticketId,
            'file_path' => 'storage/tickets/ticket_' . $ticketId . '/' . $newName,
            'original_name' => basename((string)($file['name'] ?? $newName)),
            'uploaded_by' => 0,
        ]);
        if (!$stored) {
            @unlink($uploadDir . $newName);
            return false;
        }
        return true;
    }


    /** تقييم بلاغ QR بعد حله، مرة واحدة لكل دورة إغلاق. */
    public function rate(): void
    {
        $reporter = $this->reporterSession();
        if ($reporter === null) {
            redirect(url('qr/classroom', ['id' => '']) . (int)($_POST['place_id'] ?? $_POST['classroom_id'] ?? 0));
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('qr/tickets'));
            return;
        }
        $room = $this->roomOr404((int)($_POST['place_id'] ?? $_POST['classroom_id'] ?? $reporter['place_id'] ?? $reporter['classroom_id'] ?? 0));
        verify_csrf(url('qr/tickets'));
        [$wa, $em] = $this->identityParts((string)$reporter['email'], (string)($reporter['channel'] ?? 'email'));
        if ($this->beneficiaryModel->isBlocked($wa, $em)) {
            $this->renderBlocked($room);
            return;
        }
        $ticketId = (int)($_POST['ticket_id'] ?? 0);
        $rating = (int)($_POST['rating'] ?? 0);
        $comment = trim((string)($_POST['comment'] ?? ''));
        $beneficiaryId = (int)($reporter['beneficiary_id'] ?? 0);
        // البلاغ يجب أن يكون ضمن بلاغات هذا المبلّغ أصلاً.
        $ownIds = array_map(fn($t) => (int)$t->id,
            $this->reporterModel->ticketsForReporter((string)$reporter['email']));
        $result = in_array($ticketId, $ownIds, true) && class_exists('TicketSurvey')
            ? (new TicketSurvey())->submitForTicketResult($ticketId, $rating, $comment, 0, $beneficiaryId)
            : 'forbidden';
        if ($result === 'saved') {
            if (!class_exists('ActionLog') && defined('APPROOT')
                && is_file(APPROOT . '/models/ActionLog.php')) {
                require_once APPROOT . '/models/ActionLog.php';
            }
            if (class_exists('ActionLog')) {
                ActionLog::record([
                    'module' => 'tickets', 'action_type' => 'update',
                    'item_id' => $ticketId, 'item_name' => 'تقييم بلاغ #' . $ticketId,
                    'user_name' => trim((string)($reporter['name'] ?? '')) !== ''
                        ? (string)$reporter['name'] : 'مستفيد',
                    'note' => "تقييم الرضا: ({$rating}/5 نجوم)"
                        . ($comment !== '' ? " — ملاحظة: {$comment}" : ''),
                ]);
            }
            $notice = t('surveys_rate_saved_title');
            $error = '';
        } else {
            $errors = [
                'already' => t('surveys_rate_already'),
                'reopened' => t('surveys_rate_reopened'),
                'forbidden' => t('surveys_rate_forbidden'),
                'invalid_rating' => t('surveys_rate_invalid_rating'),
            ];
            $notice = '';
            $error = $errors[$result] ?? t('surveys_rate_failed');
        }
        $this->render($this->pageData($room, 'tickets', [
            'my_tickets' => $this->myTicketsWithUpdates((string)$reporter['email']),
            'notice' => $notice,
            'error' => $error,
        ]));
    }

    public function logout(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('qr/tickets'));
            return;
        }
        verify_csrf(url('qr/tickets'));
        $roomId = (int)($_SESSION['qr_reporter']['classroom_id'] ?? $_GET['id'] ?? 0);
        unset($_SESSION['qr_reporter'], $_SESSION['qr_pending']);
        redirect(url('qr/classroom', ['id' => $roomId]));
    }
}
