<?php

if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
    require_once APPROOT . '/models/Setting.php';
}

/**
 * تقييم رضا المستفيد بعد حل البلاغ أو إغلاقه.
 * كل إغلاق بعد إعادة فتح له دورة مستقلة، والتقييمات السابقة تبقى
 * سجلاً تاريخياً. الجدول وترقياته تُنشأ تلقائياً دون SQL يدوي.
 */
class TicketSurvey
{
    private $db;
    private ?array $ticketColumns = null;

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTable();
    }

    public function ensureTable(): void
    {
        static $checked = false;
        if ($checked) return;
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_ticket_survey_schema_v2_checked'] ?? 0)) < 3600) {
            $checked = true;
            return;
        }
        try {
            // استعلامات التقييم تنضم لجدول المستفيدين؛ لو لم يُنشأ
            // بعد (قاعدة جديدة لم تُفتح فيها صفحة المستفيدين/QR)
            // فشل كل استعلام بصمت واختفى التقييم كله.
            if (!class_exists('Beneficiary') && defined('APPROOT')
                && is_file(APPROOT . '/models/Beneficiary.php')) {
                require_once APPROOT . '/models/Beneficiary.php';
            }
            if (class_exists('Beneficiary')) {
                new Beneficiary();
            }
            $this->db->query("CREATE TABLE IF NOT EXISTS `ticket_surveys` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `ticket_id` INT NOT NULL,
                `token` VARCHAR(64) NOT NULL,
                `user_id` INT NULL,
                `beneficiary_id` INT NULL,
                `technician_id` INT NULL,
                `team` VARCHAR(120) NULL,
                `cycle_no` INT NOT NULL DEFAULT 1,
                `status` VARCHAR(20) NOT NULL DEFAULT 'active',
                `recipient_email` VARCHAR(190) NULL,
                `rating` TINYINT NULL,
                `comment` TEXT NULL,
                `sent_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `submitted_at` DATETIME NULL,
                `low_alerted_at` DATETIME NULL,
                UNIQUE KEY `uniq_survey_token` (`token`),
                KEY `idx_survey_ticket_cycle` (`ticket_id`, `cycle_no`),
                KEY `idx_survey_user_pending` (`user_id`, `status`, `rating`),
                KEY `idx_survey_beneficiary_pending` (`beneficiary_id`, `status`, `rating`),
                KEY `idx_survey_technician` (`technician_id`, `submitted_at`),
                KEY `idx_survey_team` (`team`, `submitted_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // ترقية الجدول القديم في المكان نفسه: كان يفرض تقييماً واحداً
            // لكل بلاغ، فيمنع دورة جديدة بعد إعادة الفتح والإغلاق.
            $columns = $this->tableColumns('ticket_surveys');
            $add = [
                'beneficiary_id' => 'INT NULL',
                'technician_id' => 'INT NULL',
                'team' => 'VARCHAR(120) NULL',
                'cycle_no' => 'INT NOT NULL DEFAULT 1',
                'status' => "VARCHAR(20) NOT NULL DEFAULT 'active'",
                'low_alerted_at' => 'DATETIME NULL',
            ];
            foreach ($add as $column => $definition) {
                if (!in_array($column, $columns, true)) {
                    $this->db->query("ALTER TABLE `ticket_surveys` ADD COLUMN `{$column}` {$definition}");
                    $this->db->execute();
                }
            }
            $this->db->query("SHOW INDEX FROM `ticket_surveys` WHERE Key_name = 'uniq_ticket_survey'");
            if ($this->db->single()) {
                $this->db->query("ALTER TABLE `ticket_surveys` DROP INDEX `uniq_ticket_survey`");
                $this->db->execute();
            }
            foreach ([
                'idx_survey_ticket_cycle' => '(`ticket_id`, `cycle_no`)',
                'idx_survey_user_pending' => '(`user_id`, `status`, `rating`)',
                'idx_survey_beneficiary_pending' => '(`beneficiary_id`, `status`, `rating`)',
                'idx_survey_technician' => '(`technician_id`, `submitted_at`)',
                'idx_survey_team' => '(`team`, `submitted_at`)',
            ] as $index => $definition) {
                $this->db->query("SHOW INDEX FROM `ticket_surveys` WHERE Key_name = :idx");
                $this->db->bind(':idx', $index);
                if (!$this->db->single()) {
                    $this->db->query("ALTER TABLE `ticket_surveys` ADD INDEX `{$index}` {$definition}");
                    $this->db->execute();
                }
            }
            // صفوف قديمة قُيّمت قبل عمود الحالة تُعد مكتملة، وبيانات
            // الفني/الفريق تُستكمل من البلاغ الحالي قدر الإمكان.
            $this->db->query("UPDATE ticket_surveys SET status = 'submitted'
                              WHERE rating IS NOT NULL AND status = 'active'");
            $this->db->execute();
            $ticketCols = $this->ticketColumns();
            if (in_array('assigned_to', $ticketCols, true) && in_array('team', $ticketCols, true)) {
                $this->db->query("UPDATE ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
                                  SET s.technician_id = COALESCE(s.technician_id, t.assigned_to),
                                      s.team = COALESCE(NULLIF(s.team, ''), t.team),
                                      s.beneficiary_id = COALESCE(s.beneficiary_id, " .
                    (in_array('beneficiary_id', $ticketCols, true) ? 't.beneficiary_id' : 'NULL') . ")
                                  WHERE s.technician_id IS NULL OR s.team IS NULL OR s.team = ''" .
                    (in_array('beneficiary_id', $ticketCols, true) ? ' OR s.beneficiary_id IS NULL' : ''));
                $this->db->execute();
            }
            $checked = true;
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_ticket_survey_schema_v2_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[TicketSurvey::ensureTable] ' . $e->getMessage());
        }
    }

    private function tableColumns(string $table): array
    {
        if (!in_array($table, ['ticket_surveys', 'tickets', 'beneficiaries', 'users'], true)) {
            return [];
        }
        try {
            $this->db->query("SHOW COLUMNS FROM `{$table}`");
            return array_map(
                fn($c) => is_object($c) ? (string)$c->Field : (string)($c['Field'] ?? ''),
                $this->db->resultSet() ?: []
            );
        } catch (Throwable $e) {
            return [];
        }
    }

    private function ticketColumns(): array
    {
        if ($this->ticketColumns === null) {
            $this->ticketColumns = $this->tableColumns('tickets');
        }
        return $this->ticketColumns;
    }

    private function hasTicketPlaces(): bool
    {
        try {
            $this->db->query("SHOW TABLES LIKE 'ticket_places'");
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function isClosedStatus($status): bool
    {
        $status = mb_strtolower(trim((string)$status));
        return in_array($status, [
            'closed', 'resolved', 'مغلق', 'مغلقة', 'مقفل',
            'تم الحل', 'انحل', 'محلولة', 'محلول',
        ], true);
    }

    /**
     * إنشاء دورة تقييم عند الانتقال إلى محلول/مغلق.
     * المستفيد هو المطلوب له البلاغ، ثم المبلّغ عبر QR، ثم المنشئ؛
     * ولا يُطلب التقييم ممن نفّذ العمل نفسه.
     */
    public function triggerForClosedTicket(int $ticketId): array
    {
        if ($ticketId <= 0) {
            return ['ok' => false, 'message' => 'رقم البلاغ غير صحيح'];
        }
        $info = $this->resolveTicketAndRecipient($ticketId);
        if (!$info) {
            return ['ok' => false, 'message' => 'لم يتم العثور على بيانات البلاغ'];
        }
        if (!self::isClosedStatus($info['status'] ?? '')) {
            return ['ok' => false, 'message' => 'البلاغ ليس محلولاً أو مغلقاً'];
        }
        if (empty($info['user_id']) && empty($info['beneficiary_id'])) {
            return ['ok' => true, 'token' => '', 'message' => 'لا يوجد مستفيد مؤهل للتقييم'];
        }

        $latest = $this->getByTicketId($ticketId);
        $token = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $token);

        try {
            if ($latest && ($latest->status ?? 'active') === 'active' && $latest->rating === null) {
                // إعادة إرسال الدورة المعلّقة نفسها برابط جديد، دون دورة مكررة.
                $this->db->query("UPDATE ticket_surveys
                                  SET token = :tok, user_id = :uid,
                                      beneficiary_id = :bid, technician_id = :tech,
                                      team = :team, recipient_email = :email,
                                      sent_at = NOW()
                                  WHERE id = :id AND status = 'active' AND rating IS NULL");
                $this->bindSurvey($tokenHash, $info);
                $this->db->bind(':id', (int)$latest->id);
                $this->db->execute();
                if ((int)$this->db->rowCount() < 1) {
                    return ['ok' => true, 'token' => '', 'message' => 'تم تسجيل التقييم سابقاً'];
                }
            } else {
                $cycle = $latest ? max(1, (int)($latest->cycle_no ?? 1)) + 1 : 1;
                $this->db->query("INSERT INTO ticket_surveys
                    (ticket_id, token, user_id, beneficiary_id, technician_id, team,
                     cycle_no, status, recipient_email)
                    VALUES (:tid, :tok, :uid, :bid, :tech, :team, :cycle, 'active', :email)");
                $this->db->bind(':tid', $ticketId);
                $this->bindSurvey($tokenHash, $info);
                $this->db->bind(':cycle', $cycle);
                $this->db->execute();
            }
        } catch (Throwable $e) {
            error_log('[TicketSurvey::trigger] ' . $e->getMessage());
            return ['ok' => false, 'message' => 'تعذّر إنشاء طلب التقييم'];
        }

        $email = trim((string)($info['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->sendSurveyEmail($email, $ticketId, $info['subject'], $info['user_name'], $token);
        }
        return ['ok' => true, 'token' => $token, 'message' => 'تم إنشاء طلب التقييم'];
    }

    private function bindSurvey(string $tokenHash, array $info): void
    {
        $this->db->bind(':tok', $tokenHash);
        $this->db->bind(':uid', !empty($info['user_id']) ? (int)$info['user_id'] : null);
        $this->db->bind(':bid', !empty($info['beneficiary_id']) ? (int)$info['beneficiary_id'] : null);
        $this->db->bind(':tech', !empty($info['technician_id']) ? (int)$info['technician_id'] : null);
        $this->db->bind(':team', trim((string)($info['team'] ?? '')) !== '' ? (string)$info['team'] : null);
        $this->db->bind(':email', trim((string)($info['email'] ?? '')) !== '' ? (string)$info['email'] : null);
    }

    /** إعادة فتح البلاغ تلغي طلباً لم يُجب عنه، وتبقي التقييم السابق سجلاً. */
    public function invalidatePendingForReopenedTicket(int $ticketId): void
    {
        if ($ticketId <= 0) return;
        try {
            $this->db->query("UPDATE ticket_surveys SET status = 'superseded'
                              WHERE ticket_id = :tid AND status = 'active' AND rating IS NULL");
            $this->db->bind(':tid', $ticketId);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[TicketSurvey::invalidatePending] ' . $e->getMessage());
        }
    }

    public function getByTicketId(int $ticketId)
    {
        try {
            $this->db->query("SELECT * FROM ticket_surveys WHERE ticket_id = :tid
                              ORDER BY cycle_no DESC, id DESC LIMIT 1");
            $this->db->bind(':tid', $ticketId);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** كل دورات بلاغ واحد، الأحدث أولاً، دون كشف رمز الرابط. */
    public function historyForTicket(int $ticketId): array
    {
        try {
            $this->db->query("SELECT s.id, s.ticket_id, s.user_id, s.beneficiary_id,
                                     COALESCE(s.technician_id, t.assigned_to) AS technician_id, s.team, s.cycle_no, s.status,
                                     s.rating, s.comment, s.sent_at, s.submitted_at,
                                     t.status AS ticket_status,
                                     u.name AS user_name, b.name AS beneficiary_name,
                                     tech.name AS technician_name
                              FROM ticket_surveys s
                              LEFT JOIN tickets t ON t.id = s.ticket_id
                              LEFT JOIN users u ON u.id = s.user_id
                              LEFT JOIN beneficiaries b ON b.id = s.beneficiary_id
                              LEFT JOIN users tech ON tech.id = s.technician_id
                              WHERE s.ticket_id = :tid
                              ORDER BY s.cycle_no DESC, s.id DESC");
            $this->db->bind(':tid', $ticketId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * حالة التقييم لصفحة البلاغ وصفحة QR.
     * $viewerUserId/$viewerBeneficiaryId يحددان صاحب الطلب؛ غيره يرى
     * النتيجة فقط إن سمحت له صفحة البلاغ أصلاً بالوصول.
     */
    public function stateForTicket(int $ticketId, int $viewerUserId = 0, int $viewerBeneficiaryId = 0): array
    {
        $history = $this->historyForTicket($ticketId);
        $latest = $history[0] ?? null;
        $canRate = false;
        if ($latest && ($latest->status ?? '') === 'active' && $latest->rating === null
            && self::isClosedStatus($latest->ticket_status ?? '')) {
            $canRate = ($viewerUserId > 0 && (int)($latest->user_id ?? 0) === $viewerUserId)
                || ($viewerBeneficiaryId > 0 && (int)($latest->beneficiary_id ?? 0) === $viewerBeneficiaryId);
            if ($viewerUserId > 0 && (int)($latest->technician_id ?? 0) === $viewerUserId) {
                $canRate = false;
            }
            // مستفيد QR هو الفني نفسه: لا تقييم ذاتي ولو viewer=0
            if ($viewerBeneficiaryId > 0
                && (int)($latest->beneficiary_id ?? 0) === $viewerBeneficiaryId
                && $this->beneficiaryIsTechnician(
                    $viewerBeneficiaryId, (int)($latest->technician_id ?? 0))) {
                $canRate = false;
            }
        }
        return ['latest' => $latest, 'history' => $history, 'can_rate' => $canRate];
    }

    /** خريطة أحدث تقييم لعدة بلاغات (صفحة QR)، دون رموز روابط. */
    public function latestForTickets(array $ticketIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ticketIds), fn($id) => $id > 0)));
        if ($ids === []) return [];
        try {
            $holders = [];
            foreach ($ids as $i => $id) $holders[] = ':tid' . $i;
            $this->db->query("SELECT s.id, s.ticket_id, s.user_id, s.beneficiary_id,
                                     s.technician_id, s.cycle_no, s.status, s.rating,
                                     s.comment, s.submitted_at
                              FROM ticket_surveys s
                              WHERE s.ticket_id IN (" . implode(',', $holders) . ")
                              ORDER BY s.ticket_id, s.cycle_no DESC, s.id DESC");
            foreach ($ids as $i => $id) $this->db->bind(':tid' . $i, $id);
            $out = [];
            foreach (($this->db->resultSet() ?: []) as $row) {
                if (!isset($out[(int)$row->ticket_id])) $out[(int)$row->ticket_id] = $row;
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getByToken(string $token)
    {
        $token = trim($token);
        if ($token === '') return null;
        try {
            $cols = $this->ticketColumns();
            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');
            $statusCol = in_array('status', $cols, true) ? 't.status' : "'Closed'";
            $assignedCol = in_array('assigned_to', $cols, true) ? 't.assigned_to' : 'NULL';
            $select = "SELECT s.*, t.`{$titleCol}` AS ticket_subject,
                              {$statusCol} AS ticket_status,
                              {$assignedCol} AS ticket_assigned_to,
                              COALESCE(u.name, b.name) AS user_name
                       FROM ticket_surveys s
                       LEFT JOIN tickets t ON s.ticket_id = t.id
                       LEFT JOIN users u ON s.user_id = u.id
                       LEFT JOIN beneficiaries b ON s.beneficiary_id = b.id
                       WHERE s.token = :tok LIMIT 1";

            $this->db->query($select);
            $this->db->bind(':tok', hash('sha256', $token));
            $row = $this->db->single();
            if ($row) return $row;

            // روابط قديمة قبل التجزئة تُرقّى فور أول استخدام.
            if (!preg_match('/^[a-f0-9]{48}$/', $token)) return null;
            $this->db->query($select);
            $this->db->bind(':tok', $token);
            $legacy = $this->db->single();
            if ($legacy && hash_equals((string)$legacy->token, $token)) {
                try {
                    $this->db->query("UPDATE ticket_surveys SET token = :tok WHERE id = :id");
                    $this->db->bind(':tok', hash('sha256', $token));
                    $this->db->bind(':id', (int)$legacy->id);
                    $this->db->execute();
                } catch (Throwable $e) {
                    error_log('[TicketSurvey::getByToken upgrade] ' . $e->getMessage());
                }
                return $legacy;
            }
            return null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * حفظ مرة واحدة فقط للدورة. يرجع رمز نتيجة لعرض رسالة دقيقة.
     * الجلسة المسجلة لا تستطيع التقييم نيابة عن مستفيد آخر، والفني
     * لا يقيّم عمله حتى لو وصل إليه الرابط.
     */
    public function submitRatingResult(string $token, int $rating, string $comment = ''): string
    {
        if ($rating < 1 || $rating > 5) return 'invalid_rating';
        $survey = $this->getByToken($token);
        if (!$survey) return 'invalid';
        $check = $this->submissionBlockReason($survey);
        if ($check !== '') return $check;
        return $this->saveRating((int)$survey->id, $rating, $comment) ? 'saved' : 'already';
    }

    public function submitRating(string $token, int $rating, string $comment = ''): bool
    {
        return $this->submitRatingResult($token, $rating, $comment) === 'saved';
    }

    /** إرسال من صفحة البلاغ/QR دون الحاجة إلى رابط البريد. */
    public function submitForTicketResult(int $ticketId, int $rating, string $comment,
                                          int $viewerUserId = 0, int $viewerBeneficiaryId = 0): string
    {
        if ($rating < 1 || $rating > 5) return 'invalid_rating';
        $state = $this->stateForTicket($ticketId, $viewerUserId, $viewerBeneficiaryId);
        $latest = $state['latest'] ?? null;
        if (!$latest) return 'invalid';
        if (empty($state['can_rate'])) {
            return $latest->rating !== null ? 'already' : 'forbidden';
        }
        // حالة البلاغ الحالية شرط إضافي حتى لا يُقيّم بعد إعادة الفتح.
        $info = $this->resolveTicketAndRecipient($ticketId);
        if (!$info || !self::isClosedStatus($info['status'] ?? '')) return 'reopened';
        return $this->saveRating((int)$latest->id, $rating, $comment) ? 'saved' : 'already';
    }

    private function submissionBlockReason($survey): string
    {
        if (($survey->status ?? 'active') !== 'active') {
            return $survey->rating !== null ? 'already' : 'reopened';
        }
        if ($survey->rating !== null) return 'already';
        if (!self::isClosedStatus($survey->ticket_status ?? '')) return 'reopened';

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $beneficiaryId = (int)($_SESSION['qr_reporter']['beneficiary_id'] ?? 0);
        $technicianId = (int)($survey->technician_id ?? $survey->ticket_assigned_to ?? 0);
        if ($uid > 0 && $technicianId === $uid) return 'self';
        // طلب مستفيد QR هو الفني نفسه لا يُجاب ولو وصل الرابط إليه
        if ((int)($survey->beneficiary_id ?? 0) > 0
            && $this->beneficiaryIsTechnician(
                (int)$survey->beneficiary_id, $technicianId)) {
            return 'self';
        }
        if ($uid > 0 && (int)($survey->user_id ?? 0) !== $uid) return 'forbidden';
        if ($beneficiaryId > 0 && (int)($survey->beneficiary_id ?? 0) !== $beneficiaryId) {
            return 'forbidden';
        }
        return '';
    }

    private function saveRating(int $surveyId, int $rating, string $comment): bool
    {
        try {
            $this->db->query("UPDATE ticket_surveys
                              SET rating = :r, comment = :c,
                                  submitted_at = NOW(), status = 'submitted'
                              WHERE id = :id AND status = 'active' AND rating IS NULL");
            $this->db->bind(':r', $rating);
            $comment = mb_substr(trim($comment), 0, 2000);
            $this->db->bind(':c', $comment !== '' ? $comment : null);
            $this->db->bind(':id', $surveyId);
            return (bool)$this->db->execute() && (int)$this->db->rowCount() > 0;
        } catch (Throwable $e) {
            error_log('[TicketSurvey::saveRating] ' . $e->getMessage());
            return false;
        }
    }

    /** طلبات تقييم معلّقة لصاحبها لجرس التنبيهات. */
    public function pendingForUser(int $userId, int $limit = 10): array
    {
        if ($userId <= 0) return [];
        try {
            $cols = $this->ticketColumns();
            $titleCol = in_array('subject', $cols, true) ? 'subject' : 'id';
            $this->db->query("SELECT s.id, s.ticket_id, s.sent_at, t.`{$titleCol}` AS ticket_subject
                              FROM ticket_surveys s JOIN tickets t ON t.id = s.ticket_id
                              WHERE s.user_id = :uid AND s.status = 'active' AND s.rating IS NULL
                                AND COALESCE(s.technician_id, 0) <> :uid2
                                AND LOWER(COALESCE(t.status, '')) IN ('closed','resolved','مغلق','مغلقة','مقفل','تم الحل','انحل','محلولة','محلول')
                              ORDER BY s.sent_at DESC LIMIT " . max(1, min(25, $limit)));
            $this->db->bind(':uid', $userId);
            $this->db->bind(':uid2', $userId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * تقييمات منخفضة حديثة لتنبيه المدير/مسؤول القسم/المدير المباشر.
     * النطاق يطبق في SQL، ولا تصل التعليقات إلى الجرس.
     */
    public function lowRatingsForManager(int $limit = 10): array
    {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $role = function_exists('currentUserRole')
            ? mb_strtolower(trim((string)currentUserRole()))
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        $isManager = in_array($role, ['super_admin', 'superadmin', 'manager'], true)
            || (function_exists('departmentScopeSection') && departmentScopeSection() !== null);
        if ($uid <= 0) return [];
        try {
            $cols = $this->ticketColumns();
            $titleCol = in_array('subject', $cols, true) ? 'subject' : 'id';
            $binds = [':since' => date('Y-m-d H:i:s', strtotime('-30 days'))];
            $scope = $this->departmentScopeSql($binds, 'dept_low_rating');
            $managerScope = '';
            if (!$isManager) {
                // المدير المباشر للفني يرى تقييم فريقه فقط.
                $managerScope = " AND EXISTS (SELECT 1 FROM users mgr_tech
                                               WHERE mgr_tech.id = COALESCE(s.technician_id, t.assigned_to)
                                                 AND mgr_tech.manager_id = :mgr_uid)";
                $binds[':mgr_uid'] = $uid;
            }
            $this->db->query("SELECT s.id, s.ticket_id, s.rating, s.submitted_at,
                                     t.`{$titleCol}` AS ticket_subject,
                                     tech.name AS technician_name
                              FROM ticket_surveys s
                              JOIN tickets t ON t.id = s.ticket_id
                              LEFT JOIN users tech ON tech.id = COALESCE(s.technician_id, t.assigned_to)
                              WHERE s.status = 'submitted' AND s.rating BETWEEN 1 AND 2
                                AND s.submitted_at >= :since
                                {$scope} {$managerScope}
                              ORDER BY s.submitted_at DESC LIMIT " . max(1, min(25, $limit)));
            foreach ($binds as $key => $value) $this->db->bind($key, $value);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    private function departmentScopeSql(array &$binds, string $prefix): string
    {
        if (!function_exists('departmentTicketScopeSql')) return '';
        $cols = $this->ticketColumns();
        return departmentTicketScopeSql('t', $binds, $prefix, [
            'ticket_places' => $this->hasTicketPlaces(),
            'lab_id' => in_array('lab_id', $cols, true),
            'classroom_id' => in_array('classroom_id', $cols, true),
            'team' => in_array('team', $cols, true),
            'source' => in_array('source', $cols, true),
            'reporter' => in_array('reporter_email', $cols, true)
                && in_array('reporter_phone', $cols, true),
            'beneficiary_id' => in_array('beneficiary_id', $cols, true),
            'owner_columns' => array_values(array_intersect(
                ['created_by', 'user_id', 'requested_for_user_id', 'assigned_to'], $cols
            )),
        ]);
    }

    /**
     * إحصاءات صفحة التقارير ولوحة المتابعة ضمن عزل القسم.
     * التجميع بحسب الفريق والفني من لقطة وقت الإغلاق، فلا تتغير
     * النتائج إذا أعيد إسناد البلاغ بعد التقييم.
     */
    public function getAllWithStats(int $limit = 100): array
    {
        $rows = [];
        try {
            $cols = $this->ticketColumns();
            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');
            $binds = [];
            $scope = $this->departmentScopeSql($binds, 'dept_survey');
            $this->db->query("SELECT s.id, s.ticket_id, s.user_id, s.beneficiary_id,
                                     COALESCE(s.technician_id, t.assigned_to) AS technician_id, s.team, s.cycle_no, s.status,
                                     s.recipient_email, s.rating, s.comment,
                                     s.sent_at, s.submitted_at,
                                     t.`{$titleCol}` AS ticket_subject,
                                     COALESCE(u.name, b.name) AS user_name,
                                     tech.name AS technician_name
                              FROM ticket_surveys s
                              JOIN tickets t ON t.id = s.ticket_id
                              LEFT JOIN users u ON u.id = s.user_id
                              LEFT JOIN beneficiaries b ON b.id = s.beneficiary_id
                              LEFT JOIN users tech ON tech.id = COALESCE(s.technician_id, t.assigned_to)
                              WHERE s.status <> 'superseded' {$scope}
                              ORDER BY COALESCE(s.submitted_at, s.sent_at) DESC, s.id DESC
                              LIMIT " . max(1, min(500, $limit)));
            foreach ($binds as $key => $value) $this->db->bind($key, $value);
            $rows = $this->db->resultSet() ?: [];

            // التجميعات من كل السجل ضمن النطاق، لا من صفوف العرض المحدودة.
            $aggBinds = [];
            $aggScope = $this->departmentScopeSql($aggBinds, 'dept_survey_agg');
            $this->db->query("SELECT s.rating, s.team, COALESCE(s.technician_id, t.assigned_to) AS technician_id,
                                     tech.name AS technician_name
                              FROM ticket_surveys s
                              JOIN tickets t ON t.id = s.ticket_id
                              LEFT JOIN users tech ON tech.id = COALESCE(s.technician_id, t.assigned_to)
                              WHERE s.status = 'submitted' AND s.rating IS NOT NULL {$aggScope}");
            foreach ($aggBinds as $key => $value) $this->db->bind($key, $value);
            $submitted = $this->db->resultSet() ?: [];
            {

                $countBinds = [];
                $countScope = $this->departmentScopeSql($countBinds, 'dept_survey_count');
                $this->db->query("SELECT COUNT(*) AS cnt FROM ticket_surveys s
                                  JOIN tickets t ON t.id = s.ticket_id
                                  WHERE s.status <> 'superseded' {$countScope}");
                foreach ($countBinds as $key => $value) $this->db->bind($key, $value);
                $totalSentAll = (int)($this->db->single()->cnt ?? count($rows));
            }
        } catch (Throwable $e) {
            error_log('[TicketSurvey::getAllWithStats] ' . $e->getMessage());
            $submitted = array_values(array_filter($rows, fn($r) => $r->rating !== null));
            $totalSentAll = count($rows);
        }

        $sum = array_sum(array_map(fn($r) => (int)$r->rating, $submitted));
        $satisfied = count(array_filter($submitted, fn($r) => (int)$r->rating >= 4));
        $distribution = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
        foreach ($submitted as $row) {
            if (isset($distribution[(int)$row->rating])) $distribution[(int)$row->rating]++;
        }

        $aggregate = static function (array $items, callable $keyFn, callable $labelFn): array {
            $groups = [];
            foreach ($items as $item) {
                $key = (string)$keyFn($item);
                if ($key === '' || $key === '0') continue;
                if (!isset($groups[$key])) {
                    $groups[$key] = ['key' => $key, 'label' => (string)$labelFn($item),
                        'count' => 0, 'sum' => 0, 'satisfied' => 0, 'low' => 0];
                }
                $rating = (int)$item->rating;
                $groups[$key]['count']++;
                $groups[$key]['sum'] += $rating;
                if ($rating >= 4) $groups[$key]['satisfied']++;
                if ($rating <= 2) $groups[$key]['low']++;
            }
            foreach ($groups as &$group) {
                $group['avg'] = $group['count'] ? round($group['sum'] / $group['count'], 1) : 0.0;
                $group['satisfaction'] = $group['count']
                    ? (int)round($group['satisfied'] / $group['count'] * 100) : 0;
                unset($group['sum'], $group['satisfied']);
            }
            unset($group);
            $groups = array_values($groups);
            usort($groups, fn($a, $b) => [$b['count'], $b['avg']] <=> [$a['count'], $a['avg']]);
            return $groups;
        };

        return [
            'surveys' => $rows,
            'total_sent' => $totalSentAll ?? count($rows),
            'total_submitted' => count($submitted),
            'avg_rating' => $submitted ? round($sum / count($submitted), 1) : 0.0,
            'satisfaction_rate' => $submitted ? (int)round($satisfied / count($submitted) * 100) : 0,
            'low_count' => count(array_filter($submitted, fn($r) => (int)$r->rating <= 2)),
            'distribution' => $distribution,
            'by_team' => $aggregate(
                $submitted,
                fn($r) => trim((string)($r->team ?? '')),
                fn($r) => function_exists('ticketDepartmentLabel')
                    ? ticketDepartmentLabel((string)$r->team) : (string)$r->team
            ),
            'by_technician' => $aggregate(
                $submitted,
                fn($r) => (string)(int)($r->technician_id ?? 0),
                fn($r) => trim((string)($r->technician_name ?? '')) !== ''
                    ? (string)$r->technician_name : ('#' . (int)$r->technician_id)
            ),
        ];
    }


    /** تقييمات مرسلة بين تاريخين ضمن عزل القسم؛ الكنترولر يصفّي بمعرّفات البلاغات الظاهرة. */
    public function submittedBetween(string $from, string $toExclusive): array
    {
        try {
            $this->ensureTable();
            $binds = [':from_dt' => $from, ':to_dt' => $toExclusive];
            $scope = $this->departmentScopeSql($binds, 'dept_survey_weekly');
            $this->db->query("SELECT s.ticket_id, s.rating, s.team,
                                     COALESCE(s.technician_id, t.assigned_to) AS technician_id,
                                     tech.name AS technician_name, s.submitted_at
                              FROM ticket_surveys s
                              JOIN tickets t ON t.id = s.ticket_id
                              LEFT JOIN users tech ON tech.id = COALESCE(s.technician_id, t.assigned_to)
                              WHERE s.status = 'submitted' AND s.rating IS NOT NULL
                                AND s.submitted_at >= :from_dt AND s.submitted_at < :to_dt {$scope}
                              ORDER BY s.submitted_at ASC, s.id ASC");
            foreach ($binds as $key => $value) $this->db->bind($key, $value);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[TicketSurvey::submittedBetween] ' . $e->getMessage());
            return [];
        }
    }

    /** متوسط تقييم فني واحد فقط، لبطاقة لوحته دون بيانات غيره. */
    public function statsForTechnician(int $technicianId): array
    {
        $empty = ['count' => 0, 'avg' => 0.0, 'satisfaction' => 0, 'low' => 0];
        if ($technicianId <= 0) return $empty;
        try {
            $this->db->query("SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating,
                                     SUM(CASE WHEN rating >= 4 THEN 1 ELSE 0 END) AS satisfied,
                                     SUM(CASE WHEN rating <= 2 THEN 1 ELSE 0 END) AS low_count
                              FROM ticket_surveys
                              WHERE technician_id = :tech AND status = 'submitted'
                                AND rating IS NOT NULL");
            $this->db->bind(':tech', $technicianId);
            $row = $this->db->single();
            $count = (int)($row->cnt ?? 0);
            return [
                'count' => $count,
                'avg' => $count ? round((float)$row->avg_rating, 1) : 0.0,
                'satisfaction' => $count ? (int)round((int)$row->satisfied / $count * 100) : 0,
                'low' => (int)($row->low_count ?? 0),
            ];
        } catch (Throwable $e) {
            return $empty;
        }
    }

    /**
     * تقييمات مجموعة فنيين محددة (فريق المدير المباشر) مع عزل
     * القسم نفسه في تقارير التقييم، فلا تتسرب تقييمات قسم آخر.
     * يرجع [technician_id => stats].
     */
    public function statsForTechnicians(array $technicianIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $technicianIds), fn($v) => $v > 0)));
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = ['count' => 0, 'avg' => 0.0, 'satisfaction' => 0, 'low' => 0];
        }
        if ($ids === []) return $out;
        try {
            $binds = [];
            $scope = $this->departmentScopeSql($binds, 'dept_survey_team');
            $holders = [];
            foreach ($ids as $i => $id) {
                $key = ':tech' . $i;
                $holders[] = $key;
                $binds[$key] = $id;
            }
            $this->db->query("SELECT COALESCE(s.technician_id, t.assigned_to) AS technician_id,
                                     COUNT(*) AS cnt, AVG(s.rating) AS avg_rating,
                                     SUM(CASE WHEN s.rating >= 4 THEN 1 ELSE 0 END) AS satisfied,
                                     SUM(CASE WHEN s.rating <= 2 THEN 1 ELSE 0 END) AS low_count
                              FROM ticket_surveys s
                              JOIN tickets t ON t.id = s.ticket_id
                              WHERE s.status = 'submitted' AND s.rating IS NOT NULL
                                AND COALESCE(s.technician_id, t.assigned_to) IN ("
                                . implode(',', $holders) . ") {$scope}
                              GROUP BY COALESCE(s.technician_id, t.assigned_to)");
            foreach ($binds as $key => $value) $this->db->bind($key, $value);
            foreach (($this->db->resultSet() ?: []) as $row) {
                $id = (int)($row->technician_id ?? 0);
                if (!isset($out[$id])) continue;
                $count = (int)($row->cnt ?? 0);
                $out[$id] = [
                    'count' => $count,
                    'avg' => $count ? round((float)$row->avg_rating, 1) : 0.0,
                    'satisfaction' => $count
                        ? (int)round((int)$row->satisfied / $count * 100) : 0,
                    'low' => (int)($row->low_count ?? 0),
                ];
            }
        } catch (Throwable $e) {
            error_log('[TicketSurvey::statsForTechnicians] ' . $e->getMessage());
        }
        return $out;
    }

    /** تطبيع رقم جوال للمقارنة: آخر 9 أرقام (05.. و9665.. و+9665.. واحد). */
    private static function phoneKey(string $raw): string
    {
        $raw = strtr(trim($raw), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
            '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';
        return strlen($digits) >= 9 ? substr($digits, -9) : '';
    }

    /** هل تتطابق بيانات تواصل طرفين (بريد أو جوال)؟ */
    private static function contactsMatch(array $a, array $b): bool
    {
        $emails = [];
        $phones = [];
        foreach ($a as $value) {
            $value = mb_strtolower(trim((string)$value));
            if ($value === '') continue;
            if (str_contains($value, '@')) $emails[$value] = true;
            $key = self::phoneKey($value);
            if ($key !== '') $phones[$key] = true;
        }
        foreach ($b as $value) {
            $value = mb_strtolower(trim((string)$value));
            if ($value === '') continue;
            if (str_contains($value, '@') && isset($emails[$value])) return true;
            $key = self::phoneKey($value);
            if ($key !== '' && isset($phones[$key])) return true;
        }
        return false;
    }

    /**
     * هل مستفيد QR هو الفني المسؤول نفسه؟ المستفيد بلا حساب،
     * فالمطابقة ببريد/جوال حساب الفني. تمنع تقييم الفني لعمله
     * إن بلّغ بالباركود ثم أُسند إليه البلاغ وحلّه.
     */
    public function beneficiaryIsTechnician(int $beneficiaryId, int $technicianId): bool
    {
        if ($beneficiaryId <= 0 || $technicianId <= 0) return false;
        static $cache = [];
        $cacheKey = $beneficiaryId . ':' . $technicianId;
        if (array_key_exists($cacheKey, $cache)) return $cache[$cacheKey];
        $match = false;
        try {
            $userCols = $this->tableColumns('users');
            $phoneCol = in_array('phone', $userCols, true) ? 'u.phone' : "'' AS phone";
            $this->db->query("SELECT b.email AS b_email, b.whatsapp AS b_whatsapp,
                                     u.email AS u_email, {$phoneCol}
                              FROM beneficiaries b, users u
                              WHERE b.id = :bid AND u.id = :uid LIMIT 1");
            $this->db->bind(':bid', $beneficiaryId);
            $this->db->bind(':uid', $technicianId);
            $row = $this->db->single();
            if ($row) {
                $match = self::contactsMatch(
                    [$row->b_email ?? '', $row->b_whatsapp ?? ''],
                    [$row->u_email ?? '', $row->phone ?? '']
                );
            }
        } catch (Throwable $e) {
            error_log('[TicketSurvey::beneficiaryIsTechnician] ' . $e->getMessage());
            $match = false;
        }
        return $cache[$cacheKey] = $match;
    }

    private function resolveTicketAndRecipient(int $ticketId): ?array
    {
        try {
            $cols = $this->ticketColumns();
            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');
            $has = fn(string $col): bool => in_array($col, $cols, true);
            $select = [
                't.id',
                "t.`{$titleCol}` AS subj",
                $has('status') ? 't.status' : "'Closed' AS status",
                $has('team') ? 't.team' : "'' AS team",
                $has('created_by') ? 't.created_by' : 'NULL AS created_by',
                $has('requested_for_user_id') ? 't.requested_for_user_id' : 'NULL AS requested_for_user_id',
                $has('assigned_to') ? 't.assigned_to' : 'NULL AS assigned_to',
                $has('beneficiary_id') ? 't.beneficiary_id' : 'NULL AS beneficiary_id',
                $has('reporter_email') ? 't.reporter_email' : "'' AS reporter_email",
                'creator.name AS creator_name', 'creator.email AS creator_email',
                'requested.name AS requested_name', 'requested.email AS requested_email',
                'beneficiary.name AS beneficiary_name', 'beneficiary.email AS beneficiary_email',
            ];
            $this->db->query('SELECT ' . implode(', ', $select) . '
                              FROM tickets t
                              LEFT JOIN users creator ON creator.id = ' .
                ($has('created_by') ? 't.created_by' : 'NULL') . '
                              LEFT JOIN users requested ON requested.id = ' .
                ($has('requested_for_user_id') ? 't.requested_for_user_id' : 'NULL') . '
                              LEFT JOIN beneficiaries beneficiary ON beneficiary.id = ' .
                ($has('beneficiary_id') ? 't.beneficiary_id' : 'NULL') . '
                              WHERE t.id = :id LIMIT 1');
            $this->db->bind(':id', $ticketId);
            $row = $this->db->single();
            if (!$row) return null;

            $technicianId = (int)($row->assigned_to ?? 0);
            $beneficiaryId = (int)($row->beneficiary_id ?? 0);
            $requestedId = (int)($row->requested_for_user_id ?? 0);
            $creatorId = (int)($row->created_by ?? 0);

            // مستفيد QR إن كان هو الفني نفسه (نفس البريد/الجوال)
            // لا يقيّم عمله: يسقط من الترشيح ويمر للمطلوب له/المنشئ.
            if ($beneficiaryId > 0
                && $this->beneficiaryIsTechnician($beneficiaryId, $technicianId)) {
                $beneficiaryId = 0;
            }

            // المطلوب له البلاغ هو المستفيد الفعلي، حتى لو أنشأه موظف
            // أو نفّذه المنشئ نفسه. QR يبقى مستفيداً بلا حساب.
            if ($beneficiaryId > 0) {
                $userId = 0;
                $name = trim((string)($row->beneficiary_name ?? ''));
                $email = trim((string)($row->beneficiary_email ?? ''));
                if ($email === '') $email = trim((string)($row->reporter_email ?? ''));
            } elseif ($requestedId > 0 && $requestedId !== $technicianId) {
                $userId = $requestedId;
                $name = trim((string)($row->requested_name ?? ''));
                $email = trim((string)($row->requested_email ?? ''));
            } elseif ($creatorId > 0 && $creatorId !== $technicianId) {
                $userId = $creatorId;
                $name = trim((string)($row->creator_name ?? ''));
                $email = trim((string)($row->creator_email ?? ''));
                if ($email === '') $email = trim((string)($row->reporter_email ?? ''));
            } else {
                $userId = 0;
                $beneficiaryId = 0;
                $name = '';
                $email = '';
            }

            return [
                'user_id' => $userId,
                'beneficiary_id' => $beneficiaryId,
                'technician_id' => $technicianId,
                'team' => trim((string)($row->team ?? '')),
                'status' => (string)($row->status ?? ''),
                'user_name' => $name !== '' ? $name : 'المستفيد',
                'email' => $email,
                'subject' => renamedTicketSubject((string)($row->subj ?? ('بلاغ #' . $ticketId))),
            ];
        } catch (Throwable $e) {
            error_log('[TicketSurvey::resolve] ' . $e->getMessage());
            return null;
        }
    }

    private function sendSurveyEmail(string $to, int $ticketId, string $subjectTitle, string $userName, string $token): bool
    {
        $mailFile = defined('APPROOT') ? APPROOT . '/helpers/mail_helper.php' : '';
        if ($mailFile !== '' && is_file($mailFile)) require_once $mailFile;

        $surveyUrl = absoluteUrl('surveys/rate', ['token' => $token]);
        $starsHtml = '';
        $labels = [1 => 'غير راضٍ إطلاقاً', 2 => 'غير راضٍ', 3 => 'مقبول', 4 => 'جيد جداً', 5 => 'ممتاز'];
        foreach ($labels as $num => $label) {
            $link = absoluteUrl('surveys/rate', ['token' => $token, 'stars' => $num]);
            $starsHtml .= "<a href='" . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . "' style='display:inline-block;margin:4px;padding:10px 14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;text-decoration:none;color:#0f172a;font-weight:bold;font-size:13px;'>⭐ {$num} ({$label})</a>";
        }
        $body = "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;line-height:1.8;color:#1e293b;'>"
            . '<h3>مرحباً بك ' . htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') . '،</h3>'
            . '<p>تم حل بلاغ الدعم الفني الخاص بك رقم <strong>#' . $ticketId . '</strong> بعنوان: <strong>'
            . htmlspecialchars($subjectTitle, ENT_QUOTES, 'UTF-8') . '</strong>.</p>'
            . '<p>يُرجى تقييم الخدمة مرة واحدة للمساهمة في تطوير الدعم الفني في جامعة جدة:</p>'
            . "<div style='margin:16px 0;'>{$starsHtml}</div>"
            . "<p style='font-size:12px;color:#64748b;'>أو فتح رابط التقييم مباشرة: <a href='"
            . htmlspecialchars($surveyUrl, ENT_QUOTES, 'UTF-8') . "'>"
            . htmlspecialchars($surveyUrl, ENT_QUOTES, 'UTF-8') . '</a></p></div>';

        // الدالة الفعلية في mail_helper.php وترجع مصفوفة فيها ok
        // (نفس توصيل RepeatFault)، لا دوال sendMail غير الموجودة.
        if (!function_exists('send_html_email')) return false;
        try {
            $result = send_html_email($to, "تقييم الخدمة — بلاغ دعم فني #{$ticketId}", $body);
            return !empty($result['ok']);
        } catch (Throwable $e) {
            error_log('[TicketSurvey::sendSurveyEmail] ' . $e->getMessage());
            return false;
        }
    }
}
