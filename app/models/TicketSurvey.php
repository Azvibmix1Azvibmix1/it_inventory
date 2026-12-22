<?php

if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
    require_once APPROOT . '/models/Setting.php';
}

class TicketSurvey
{
    private $db;

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTable();
    }

    public function ensureTable(): void
    {
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `ticket_surveys` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `ticket_id` INT NOT NULL,
                `token` VARCHAR(64) NOT NULL,
                `user_id` INT NULL,
                `recipient_email` VARCHAR(190) NULL,
                `rating` TINYINT NULL,
                `comment` TEXT NULL,
                `sent_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `submitted_at` DATETIME NULL,
                UNIQUE KEY `uniq_ticket_survey` (`ticket_id`),
                UNIQUE KEY `uniq_survey_token` (`token`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
        } catch (Throwable $e) {}
    }

    /**
     * إنشاء استبيان للتذكرة المغلقة وإرساله لبريد صاحب البلاغ تلقائياً
     */
    public function triggerForClosedTicket(int $ticketId): array
    {
        if ($ticketId <= 0) {
            return ['ok' => false, 'message' => 'رقم البلاغ غير صحيح'];
        }

        // التأكد من عدم إرسال استبيان مكرر لنفس التذكرة
        // (التوكن محفوظ مهشّماً، فما نقدر نرجّع نصه الأصلي)
        $existing = $this->getByTicketId($ticketId);
        if ($existing) {
            return ['ok' => true, 'token' => '', 'message' => 'تم إنشاء الاستبيان سابقاً'];
        }

        // جلب بيانات التذكرة وصاحبها بمرونة حسب أعمدة جدول tickets
        $ticketInfo = $this->resolveTicketAndRecipient($ticketId);
        if (!$ticketInfo) {
            return ['ok' => false, 'message' => 'لم يتم العثور على بيانات البلاغ'];
        }

        $token = bin2hex(random_bytes(24));

        // ينحفظ SHA-256 للتوكن بس (64 حرفاً، نفس عمود الجدول):
        // تسريب الجدول ما يعطي روابط تقييم جاهزة للاستخدام
        $this->db->query("INSERT INTO ticket_surveys (ticket_id, token, user_id, recipient_email)
                          VALUES (:tid, :tok, :uid, :email)");
        $this->db->bind(':tid', $ticketId);
        $this->db->bind(':tok', hash('sha256', $token));
        $this->db->bind(':uid', $ticketInfo['user_id'] ?: null);
        $this->db->bind(':email', $ticketInfo['email'] ?: null);
        $this->db->execute();

        // إرسال البريد الإلكتروني إذا توفر إيميل لصاحب التذكرة
        $email = trim((string)($ticketInfo['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->sendSurveyEmail($email, $ticketId, $ticketInfo['subject'], $ticketInfo['user_name'], $token);
        }

        return ['ok' => true, 'token' => $token, 'message' => 'تم إنشاء استبيان الرضا وإرساله'];
    }

    public function getByTicketId(int $ticketId)
    {
        try {
            $this->db->query("SELECT * FROM ticket_surveys WHERE ticket_id = :tid LIMIT 1");
            $this->db->bind(':tid', $ticketId);
            return $this->db->single();
        } catch (Throwable $e) {
            return null;
        }
    }

    public function getByToken(string $token)
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        try {
            $this->db->query("SHOW COLUMNS FROM `tickets`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : $c['Field'], $this->db->resultSet() ?: []);
            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');

            $select = "SELECT s.*, t.`{$titleCol}` AS ticket_subject, u.name AS user_name
                       FROM ticket_surveys s
                       LEFT JOIN tickets t ON s.ticket_id = t.id
                       LEFT JOIN users u ON s.user_id = u.id
                       WHERE s.token = :tok LIMIT 1";

            // الصيغة الحالية: التوكن مهشّم SHA-256 بالجدول
            $this->db->query($select);
            $this->db->bind(':tok', hash('sha256', $token));
            $row = $this->db->single();
            if ($row) {
                return $row;
            }

            // روابط قديمة قبل التجزئة: التوكن كان نصياً. نقارن
            // بزمن ثابت ونرقّي الصف للصيغة المهشّمة فوراً، فالرابط
            // القديم يبقى شغال ولا يبقى نص صريح بالجدول.
            if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
                return null; // تقديم الهاش نفسه كتوكن ما يمشي
            }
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

    public function submitRating(string $token, int $rating, string $comment = ''): bool
    {
        $rating = max(1, min(5, $rating));
        $survey = $this->getByToken($token);
        if (!$survey) {
            return false;
        }

        $this->db->query("UPDATE ticket_surveys
                          SET rating = :r,
                              comment = :c,
                              submitted_at = NOW()
                          WHERE id = :id");
        $this->db->bind(':r', $rating);
        $this->db->bind(':c', trim($comment) !== '' ? trim($comment) : null);
        $this->db->bind(':id', (int)$survey->id);
        return (bool)$this->db->execute();
    }

    public function getAllWithStats(): array
    {
        $rows = [];
        try {
            $this->db->query("SHOW COLUMNS FROM `tickets`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : $c['Field'], $this->db->resultSet() ?: []);
            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');

            $binds = [];
            $hasTicketPlaces = false;
            try {
                $this->db->query("SHOW TABLES LIKE 'ticket_places'");
                $hasTicketPlaces = (bool)$this->db->single();
            } catch (Throwable $e) {
                $hasTicketPlaces = false;
            }
            $departmentScope = function_exists('departmentTicketScopeSql')
                ? departmentTicketScopeSql('t', $binds, 'dept_survey', [
                    'ticket_places' => $hasTicketPlaces,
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
                ]) : '';
            $this->db->query("SELECT s.*, t.`{$titleCol}` AS ticket_subject, u.name AS user_name
                              FROM ticket_surveys s
                              LEFT JOIN tickets t ON s.ticket_id = t.id
                              LEFT JOIN users u ON s.user_id = u.id
                              WHERE 1=1 {$departmentScope}
                              ORDER BY COALESCE(s.submitted_at, s.sent_at) DESC
                              LIMIT 100");
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];
            foreach ($rows as $r) {
                $r->token = ''; // الهاش ما يطلع للواجهة أبداً
            }
        } catch (Throwable $e) {}

        $totalSent      = count($rows);
        $totalSubmitted = 0;
        $sumRatings     = 0;
        $satisfiedCount = 0; // تقييم 4 أو 5 نجوم
        $distribution   = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];

        foreach ($rows as $r) {
            if ($r->rating !== null) {
                $val = (int)$r->rating;
                $totalSubmitted++;
                $sumRatings += $val;
                if ($val >= 4) {
                    $satisfiedCount++;
                }
                if (isset($distribution[$val])) {
                    $distribution[$val]++;
                }
            }
        }

        $avgRating        = $totalSubmitted > 0 ? round($sumRatings / $totalSubmitted, 1) : 0.0;
        $satisfactionRate = $totalSubmitted > 0 ? (int)round(($satisfiedCount / $totalSubmitted) * 100) : 0;

        return [
            'surveys'           => $rows,
            'total_sent'        => $totalSent,
            'total_submitted'   => $totalSubmitted,
            'avg_rating'        => $avgRating,
            'satisfaction_rate' => $satisfactionRate,
            'distribution'      => $distribution,
        ];
    }

    private function resolveTicketAndRecipient(int $ticketId): ?array
    {
        try {
            $this->db->query("SHOW COLUMNS FROM `tickets`");
            $cols = array_map(fn($c) => is_object($c) ? $c->Field : $c['Field'], $this->db->resultSet() ?: []);

            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');
            $userCol  = in_array('user_id', $cols, true) ? 'user_id' : (in_array('created_by', $cols, true) ? 'created_by' : null);
            $emailCol = in_array('requester_email', $cols, true) ? 'requester_email' : (in_array('email', $cols, true) ? 'email' : null);

            $selectUser  = $userCol ? "t.`{$userCol}` AS uid" : "NULL AS uid";
            $selectEmail = $emailCol ? "t.`{$emailCol}` AS direct_email" : "NULL AS direct_email";
            $joinUser    = $userCol ? "LEFT JOIN users u ON t.`{$userCol}` = u.id" : "LEFT JOIN users u ON 1=0";

            $this->db->query("SELECT t.id, t.`{$titleCol}` AS subj, {$selectUser}, {$selectEmail},
                                     u.name AS u_name, u.email AS u_email
                              FROM tickets t
                              {$joinUser}
                              WHERE t.id = :id LIMIT 1");
            $this->db->bind(':id', $ticketId);
            $row = $this->db->single();
            if (!$row) {
                return null;
            }

            $finalEmail = trim((string)($row->direct_email ?? ''));
            if ($finalEmail === '') {
                $finalEmail = trim((string)($row->u_email ?? ''));
            }

            return [
                'user_id'   => (int)($row->uid ?? 0),
                'user_name' => (string)($row->u_name ?? 'المستفيد'),
                'email'     => $finalEmail,
                'subject'   => (string)($row->subj ?? ('بلاغ #' . $ticketId)),
            ];
        } catch (Throwable $e) {
            return null;
        }
    }

    private function sendSurveyEmail(string $to, int $ticketId, string $subjectTitle, string $userName, string $token): bool
    {
        $mailFile = defined('APPROOT') ? APPROOT . '/helpers/mail_helper.php' : '';
        if ($mailFile !== '' && is_file($mailFile)) {
            require_once $mailFile;
        }

        $scheme   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
        $baseUrl  = $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $basePath;
        $surveyUrl = absoluteUrl('surveys/rate', ['token' => $token]);

        $starsHtml = '';
        $labels = [1 => 'غير راضٍ إطلاقاً', 2 => 'غير راضٍ', 3 => 'مقبول', 4 => 'جيد جداً', 5 => 'ممتاز'];
        foreach ($labels as $num => $lbl) {
            $link = absoluteUrl('surveys/rate', ['token' => $token, 'stars' => $num]);
            $starsHtml .= "<a href='{$link}' style='display:inline-block;margin:4px;padding:10px 14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;text-decoration:none;color:#0f172a;font-weight:bold;font-size:13px;'>
                ⭐ {$num} ({$lbl})
            </a>";
        }

        $emailSubject = "تقييم الخدمة — بلاغ دعم فني #{$ticketId}";
        $body = "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;line-height:1.8;color:#1e293b;'>
            <h3>مرحباً بك {$userName}،</h3>
            <p>تم إغلاق بلاغ الدعم الفني الخاص بك رقم <strong>#{$ticketId}</strong> بعنوان: <strong>" . htmlspecialchars($subjectTitle) . "</strong>.</p>
            <p>يُرجى تقييم الخدمة للمساهمة في تطوير الدعم الفني في جامعة جدة. اختيار التقييم بنقرة واحدة:</p>
            <div style='margin:16px 0;'>{$starsHtml}</div>
            <p style='font-size:12px;color:#64748b;'>أو فتح رابط التقييم مباشرة: <a href='{$surveyUrl}'>{$surveyUrl}</a></p>
        </div>";

        if (function_exists('sendSystemMail')) {
            return (bool)sendSystemMail($to, $emailSubject, $body);
        }
        if (function_exists('sendMail')) {
            return (bool)sendMail($to, $emailSubject, $body);
        }
        if (function_exists('send_mail')) {
            return (bool)send_mail($to, $emailSubject, $body);
        }
        return false;
    }
}