<?php

if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
    require_once APPROOT . '/models/Setting.php';
}

/** تنبيه العطل المتكرر: المكان نفسه أو الجهاز نفسه خلال فترة مضبوطة. */
class RepeatFault
{
    private $db;
    private array $settings;

    public function __construct()
    {
        $this->db = new Database();
        $this->settings = class_exists('Setting') ? (new Setting())->all() : [];
    }

    public function enabled(): bool
    {
        return ($this->settings['notify_repeat_fault'] ?? '1') === '1';
    }

    public function threshold(): int
    {
        return max(2, min(20, (int)($this->settings['repeat_fault_threshold'] ?? 3)));
    }

    public function windowDays(): int
    {
        return max(7, min(365, (int)($this->settings['repeat_fault_window_days'] ?? 90)));
    }

    private function ensureTable(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `repeat_fault_alerts` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `entity_key` VARCHAR(80) NOT NULL,
            `ticket_id` INT UNSIGNED NOT NULL,
            `ticket_count` INT UNSIGNED NOT NULL,
            `alerted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_repeat_fault_ticket` (`entity_key`, `ticket_id`),
            KEY `idx_repeat_fault_entity_time` (`entity_key`, `alerted_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->execute();
    }

    private function hasTable(string $table): bool
    {
        try {
            $this->db->query('SHOW TABLES LIKE :t');
            $this->db->bind(':t', $table);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function columns(string $table): array
    {
        if (!in_array($table, ['tickets', 'labs', 'classrooms', 'assets', 'users'], true)) return [];
        try {
            $this->db->query("SHOW COLUMNS FROM `{$table}`");
            return array_map(fn($c) => (string)(is_object($c) ? $c->Field : ($c['Field'] ?? '')), $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * كل المجموعات الحالية. التجميع بالمعرّف الصريح فقط، والبلاغ الواحد
     * يُحسب مرة واحدة للمكان حتى لو وُجد الربط الجديد والعمود القديم.
     */
    public function groups(int $limit = 100): array
    {
        if (!$this->enabled()) return [];
        try {
            $ticketCols = $this->columns('tickets');
            if (!in_array('created_at', $ticketCols, true)) return [];
            $hasPlaces = $this->hasTable('ticket_places');
            $parts = [];
            if ($hasPlaces) {
                $parts[] = "SELECT tp.place_type AS entity_type, tp.place_id AS entity_id, t.id AS ticket_id,
                    t.subject, t.status, t.team, t.created_at
                    FROM ticket_places tp JOIN tickets t ON t.id = tp.ticket_id
                    WHERE tp.place_type IN ('lab','classroom','warehouse','office')
                      AND t.created_at >= DATE_SUB(NOW(), INTERVAL :days1 DAY)";
            }
            if (in_array('lab_id', $ticketCols, true)) {
                $parts[] = "SELECT 'lab', t.lab_id, t.id, t.subject, t.status, t.team, t.created_at
                    FROM tickets t WHERE t.lab_id IS NOT NULL
                      AND t.created_at >= DATE_SUB(NOW(), INTERVAL :days2 DAY)";
            }
            if (in_array('classroom_id', $ticketCols, true)) {
                $parts[] = "SELECT 'classroom', t.classroom_id, t.id, t.subject, t.status, t.team, t.created_at
                    FROM tickets t WHERE t.classroom_id IS NOT NULL
                      AND t.created_at >= DATE_SUB(NOW(), INTERVAL :days3 DAY)";
            }
            if (in_array('asset_id', $ticketCols, true)) {
                $parts[] = "SELECT 'asset', t.asset_id, t.id, t.subject, t.status, t.team, t.created_at
                    FROM tickets t WHERE t.asset_id IS NOT NULL
                      AND t.created_at >= DATE_SUB(NOW(), INTERVAL :days4 DAY)";
            }
            if ($parts === []) return [];

            $openSql = class_exists('Ticket') ? Ticket::openStatusSql('x.status') : "LOWER(COALESCE(x.status,'')) NOT IN ('closed','resolved')";
            $sql = "SELECT entity_type, entity_id,
                        COUNT(DISTINCT ticket_id) AS ticket_count,
                        COUNT(DISTINCT CASE WHEN {$openSql} THEN ticket_id END) AS open_count,
                        MIN(created_at) AS first_at, MAX(created_at) AS latest_at,
                        MAX(ticket_id) AS latest_ticket_id,
                        GROUP_CONCAT(DISTINCT ticket_id ORDER BY created_at DESC SEPARATOR ',') AS ticket_ids,
                        MAX(team) AS team
                    FROM (" . implode(' UNION ALL ', $parts) . ") x
                    GROUP BY entity_type, entity_id
                    HAVING COUNT(DISTINCT ticket_id) >= :threshold
                    ORDER BY ticket_count DESC, latest_at DESC
                    LIMIT " . max(1, min(500, $limit));
            $this->db->query($sql);
            foreach ([1,2,3,4] as $i) {
                if (strpos($sql, ':days' . $i) !== false) $this->db->bind(':days' . $i, $this->windowDays());
            }
            $this->db->bind(':threshold', $this->threshold());
            $rows = $this->db->resultSet() ?: [];
            $out = [];
            foreach ($rows as $row) {
                $group = $this->decorate($row);
                if ($group !== null) $out[] = $group;
            }
            return $out;
        } catch (Throwable $e) {
            error_log('[RepeatFault groups] ' . $e->getMessage());
            return [];
        }
    }

    private function decorate($row): ?array
    {
        $type = (string)$row->entity_type;
        $id = (int)$row->entity_id;
        $name = '';
        $locationId = 0;
        $url = '';
        try {
            if ($type === 'lab') {
                $cols = $this->columns('labs');
                $loc = in_array('location_id', $cols, true) ? 'location_id' : 'NULL AS location_id';
                $campus = in_array('campus', $cols, true) ? 'campus' : "'' AS campus";
                $this->db->query("SELECT name, {$campus}, {$loc} FROM labs WHERE id=:id LIMIT 1");
                $this->db->bind(':id', $id);
                $place = $this->db->single();
                if (!$place) return null;
                $name = trim((string)($place->campus ?? '') . ' - ' . (string)$place->name, ' -');
                $locationId = (int)($place->location_id ?? 0);
                $url = function_exists('url') ? url('labs/show', ['id' => $id]) : '';
            } elseif (in_array($type, ['classroom','warehouse','office'], true)) {
                $cols = $this->columns('classrooms');
                $loc = in_array('location_id', $cols, true) ? 'location_id' : 'NULL AS location_id';
                $campus = in_array('campus', $cols, true) ? 'campus' : "'' AS campus";
                $building = in_array('building', $cols, true) ? 'building' : "'' AS building";
                $this->db->query("SELECT name, {$campus}, {$building}, {$loc} FROM classrooms WHERE id=:id LIMIT 1");
                $this->db->bind(':id', $id);
                $place = $this->db->single();
                if (!$place) return null;
                $name = trim(implode(' - ', array_filter([
                    trim((string)($place->campus ?? '')), trim((string)($place->building ?? '')), trim((string)$place->name)
                ])));
                $locationId = (int)($place->location_id ?? 0);
                $url = function_exists('url') ? url($type === 'classroom' ? 'classrooms/show' : 'places/show', ['id' => $id]) : '';
            } elseif ($type === 'asset') {
                $cols = $this->columns('assets');
                $loc = in_array('location_id', $cols, true) ? 'location_id' : 'NULL AS location_id';
                $this->db->query("SELECT asset_tag, brand, model, type, {$loc} FROM assets WHERE id=:id LIMIT 1");
                $this->db->bind(':id', $id);
                $asset = $this->db->single();
                if (!$asset) return null;
                $name = trim(implode(' ', array_filter([
                    trim((string)($asset->brand ?? '')), trim((string)($asset->model ?? '')),
                    trim((string)($asset->type ?? '')), trim((string)($asset->asset_tag ?? ''))
                ])));
                $locationId = (int)($asset->location_id ?? 0);
                $url = function_exists('url') ? url('assets/show', ['id' => $id]) : '';
            } else {
                return null;
            }
        } catch (Throwable $e) {
            return null;
        }
        $section = function_exists('departmentScopeSectionForPlaceType')
            ? departmentScopeSectionForPlaceType($type) : null;
        if ($section === null && function_exists('departmentScopeTextSection')) {
            $section = departmentScopeTextSection((string)($row->team ?? ''));
        }
        return [
            'key' => $type . ':' . $id,
            'entity_type' => $type,
            'entity_id' => $id,
            'name' => $name !== '' ? $name : ('#' . $id),
            'location_id' => $locationId,
            'section' => $section,
            'team' => (string)($row->team ?? ''),
            'ticket_count' => (int)$row->ticket_count,
            'open_count' => (int)($row->open_count ?? 0),
            'first_at' => (string)$row->first_at,
            'latest_at' => (string)$row->latest_at,
            'latest_ticket_id' => (int)$row->latest_ticket_id,
            'ticket_ids' => array_values(array_filter(array_map('intval', explode(',', (string)$row->ticket_ids)))),
            'url' => $url,
            'threshold' => $this->threshold(),
            'window_days' => $this->windowDays(),
        ];
    }

    /** هل المستخدم الحالي مدير/مشرف/مسؤول قسم يخصه التنبيه؟ */
    public function currentUserCanSee(array $group, bool $report = false): bool
    {
        if (function_exists('isLecturer') && isLecturer()) return false;
        if (function_exists('can') && !can('tickets.view')) return false;
        if ($report && function_exists('can') && !can('reports.view')) return false;

        $role = function_exists('normalizedUserRole') ? normalizedUserRole() : mb_strtolower((string)($_SESSION['user_role'] ?? ''));
        $isGeneralManager = in_array($role, ['manager','superadmin','super_admin','admin'], true)
            || (function_exists('isManager') && isManager())
            || (function_exists('isSuperAdmin') && isSuperAdmin());
        $mySection = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
        if (!$isGeneralManager && ($mySection === null || $mySection !== ($group['section'] ?? null))) {
            // التقرير متاح لمن لديه reports.view ضمن قسمه؛ غير مسؤول القسم
            // لا يرى مجموعات قسم آخر، والمدير العام يرى الكل.
            if (!$report || $mySection !== null) return false;
            // موظف تقارير بلا عزل قسم: نطاق المواقع تحت يحسم.
        }
        if (function_exists('getAllowedLocationIds')) {
            $allowed = getAllowedLocationIds();
            if (is_array($allowed)) {
                $locationId = (int)($group['location_id'] ?? 0);
                if ($locationId <= 0 || !in_array($locationId, array_map('intval', $allowed), true)) return false;
            }
        }
        return true;
    }

    public function groupsForCurrentUser(bool $report = false, int $limit = 100): array
    {
        return array_values(array_filter($this->groups($limit), fn($g) => $this->currentUserCanSee($g, $report)));
    }

    public function groupsForTicket(int $ticketId): array
    {
        if ($ticketId <= 0) return [];
        return array_values(array_filter($this->groupsForCurrentUser(false, 500),
            fn($g) => in_array($ticketId, $g['ticket_ids'], true)));
    }

    /** خريطة بلاغ => مجموعات، لقائمة البلاغات دون استعلام لكل صف. */
    public function mapForTickets(array $ticketIds): array
    {
        $wanted = array_flip(array_filter(array_map('intval', $ticketIds)));
        $map = [];
        if ($wanted === []) return $map;
        foreach ($this->groupsForCurrentUser(false, 500) as $group) {
            foreach ($group['ticket_ids'] as $tid) {
                if (isset($wanted[$tid])) $map[$tid][] = $group;
            }
        }
        return $map;
    }

    public function groupForEntity(string $type, int $id): ?array
    {
        foreach ($this->groupsForCurrentUser(false, 500) as $group) {
            if ($group['entity_type'] === $type && (int)$group['entity_id'] === $id) return $group;
        }
        return null;
    }

    /** عند إنشاء بلاغ: بريد مرة واحدة للمجموعة خلال فترة النافذة. */
    public function processTicket(int $ticketId): void
    {
        if (!$this->enabled() || $ticketId <= 0) return;
        try {
            $groups = array_values(array_filter($this->groups(500),
                fn($g) => in_array($ticketId, $g['ticket_ids'], true)));
            if ($groups === []) return;
            $this->ensureTable();
            foreach ($groups as $group) {
                $this->db->query("SELECT id FROM repeat_fault_alerts
                    WHERE entity_key=:k AND alerted_at >= DATE_SUB(NOW(), INTERVAL :days DAY)
                    ORDER BY alerted_at DESC LIMIT 1");
                $this->db->bind(':k', $group['key']);
                $this->db->bind(':days', $this->windowDays());
                if ($this->db->single()) continue;

                $this->db->query("INSERT IGNORE INTO repeat_fault_alerts
                    (entity_key, ticket_id, ticket_count) VALUES (:k,:tid,:cnt)");
                $this->db->bind(':k', $group['key']);
                $this->db->bind(':tid', $ticketId);
                $this->db->bind(':cnt', (int)$group['ticket_count']);
                $this->db->execute();
                if (method_exists($this->db, 'rowCount') && (int)$this->db->rowCount() < 1) continue;
                $this->emailRecipients($group, $ticketId);
            }
        } catch (Throwable $e) {
            error_log('[RepeatFault process] ' . $e->getMessage());
        }
    }

    private function emailRecipients(array $group, int $ticketId): void
    {
        $mailFile = defined('APPROOT') ? APPROOT . '/helpers/mail_helper.php' : '';
        if ($mailFile !== '' && is_file($mailFile)) require_once $mailFile;
        if (!function_exists('sendMail')) return;
        $sectionRole = [
            'labs' => 'labs_manager',
            'classrooms' => 'classrooms_manager',
            'warehouses_offices' => 'warehouses_offices_manager',
        ][(string)($group['section'] ?? '')] ?? '';
        try {
            $cols = $this->columns('users');
            $statusSql = in_array('status', $cols, true)
                ? "AND LOWER(COALESCE(status,'')) NOT IN ('disabled','inactive','pending')" : '';
            $this->db->query("SELECT DISTINCT id, name, email, role FROM users
                WHERE email IS NOT NULL AND email <> '' {$statusSql}
                  AND (LOWER(role) IN ('manager','superadmin','super_admin','admin')
                       OR (:section_role <> '' AND LOWER(role)=:section_role2))");
            $this->db->bind(':section_role', $sectionRole);
            $this->db->bind(':section_role2', $sectionRole);
            $users = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return;
        }
        $subject = function_exists('t')
            ? t('repeat_fault_email_subject', ['name' => $group['name']])
            : 'تنبيه عطل متكرر: ' . $group['name'];
        $link = function_exists('absoluteUrl') ? absoluteUrl('reports/repeat_faults') : '';
        $body = function_exists('t')
            ? t('repeat_fault_email_body', [
                'name' => $group['name'], 'count' => (int)$group['ticket_count'],
                'days' => $this->windowDays(), 'ticket' => $ticketId, 'link' => $link,
            ])
            : "تكرر العطل في {$group['name']} بعدد {$group['ticket_count']} بلاغات خلال {$this->windowDays()} يوماً.\n{$link}";
        foreach ($users as $user) {
            $email = trim((string)($user->email ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                try { sendMail($email, $subject, $body); } catch (Throwable $e) {}
            }
        }
    }
}
