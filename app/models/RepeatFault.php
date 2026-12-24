<?php

if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
    require_once APPROOT . '/models/Setting.php';
}

/** تنبيه العطل المتكرر: المكان نفسه أو الجهاز نفسه خلال فترة مضبوطة. */
class RepeatFault
{
    private $db;
    private array $settings;
    private array $columnsCache = [];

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
        if (isset($this->columnsCache[$table])) return $this->columnsCache[$table];
        try {
            $this->db->query("SHOW COLUMNS FROM `{$table}`");
            $cols = array_map(fn($c) => (string)(is_object($c) ? $c->Field : ($c['Field'] ?? '')), $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            $cols = [];
        }
        return $this->columnsCache[$table] = $cols;
    }

    /**
     * كل المجموعات الحالية. التجميع بالمعرّف الصريح فقط، والبلاغ الواحد
     * يُحسب مرة واحدة للمكان حتى لو وُجد الربط الجديد والعمود القديم.
     */
    public function groups(int $limit = 100, ?array $onlyTicketIds = null, ?array $onlyEntity = null): array
    {
        if (!$this->enabled()) return [];
        try {
            $ticketCols = $this->columns('tickets');
            if (!in_array('created_at', $ticketCols, true)) return [];
            $hasPlaces = $this->hasTable('ticket_places');
            $classroomCols = $this->hasTable('classrooms') ? $this->columns('classrooms') : [];
            $hasActualType = in_array('place_type', $classroomCols, true);
            $parts = [];
            if ($hasPlaces) {
                // توحيد صيغ النوع القديمة، ونوع المكان الفعلي الحالي يحسم
                // عائلة القاعة/المستودع/المكتب بعد إعادة التصنيف.
                $family = "'classroom','classrooms','room','warehouse','warehouses','office','offices','warehouses_offices','warehouse_office'";
                $actual = $hasActualType
                    ? "WHEN tp.place_type IN ({$family}) AND c.place_type IN ('classroom','warehouse','office') THEN c.place_type "
                    : '';
                $join = $hasActualType
                    ? "LEFT JOIN classrooms c ON c.id = tp.place_id AND tp.place_type IN ({$family})"
                    : '';
                $parts[] = "SELECT CASE {$actual}
                        WHEN tp.place_type IN ('lab','labs') THEN 'lab'
                        WHEN tp.place_type IN ('classroom','classrooms','room') THEN 'classroom'
                        WHEN tp.place_type IN ('warehouse','warehouses') THEN 'warehouse'
                        WHEN tp.place_type IN ('office','offices') THEN 'office'
                        ELSE NULL END AS entity_type,
                    tp.place_id AS entity_id, t.id AS ticket_id,
                    t.subject, t.status, t.team, t.created_at
                    FROM ticket_places tp JOIN tickets t ON t.id = tp.ticket_id {$join}
                    WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL :days1 DAY)";
            }
            if (in_array('lab_id', $ticketCols, true)) {
                $parts[] = "SELECT 'lab', t.lab_id, t.id, t.subject, t.status, t.team, t.created_at
                    FROM tickets t WHERE t.lab_id IS NOT NULL
                      AND t.created_at >= DATE_SUB(NOW(), INTERVAL :days2 DAY)";
            }
            if (in_array('classroom_id', $ticketCols, true)) {
                $legacyType = $hasActualType
                    ? "CASE WHEN c.place_type IN ('classroom','warehouse','office') THEN c.place_type ELSE 'classroom' END"
                    : "'classroom'";
                $legacyJoin = $hasActualType ? 'LEFT JOIN classrooms c ON c.id = t.classroom_id' : '';
                $parts[] = "SELECT {$legacyType}, t.classroom_id, t.id, t.subject, t.status, t.team, t.created_at
                    FROM tickets t {$legacyJoin} WHERE t.classroom_id IS NOT NULL
                      AND t.created_at >= DATE_SUB(NOW(), INTERVAL :days3 DAY)";
            }
            if (in_array('asset_id', $ticketCols, true)) {
                $parts[] = "SELECT 'asset', t.asset_id, t.id, t.subject, t.status, t.team, t.created_at
                    FROM tickets t WHERE t.asset_id IS NOT NULL
                      AND t.created_at >= DATE_SUB(NOW(), INTERVAL :days4 DAY)";
            }
            if ($parts === []) return [];

            $openSql = class_exists('Ticket') ? Ticket::openStatusSql('x.status') : "LOWER(COALESCE(x.status,'')) NOT IN ('closed','resolved')";
            $outerWhere = "entity_type IS NOT NULL AND entity_id IS NOT NULL AND entity_id > 0";
            $havingExtra = '';
            if ($onlyEntity !== null && count($onlyEntity) === 2) {
                $outerWhere .= " AND entity_type = :only_type AND entity_id = :only_id";
            }
            $onlyIds = $onlyTicketIds === null ? [] : array_values(array_filter(array_map('intval', $onlyTicketIds)));
            if ($onlyTicketIds !== null) {
                if ($onlyIds === []) return [];
                $havingExtra = " AND SUM(ticket_id IN (" . implode(',', $onlyIds) . ")) > 0";
            }
            try {
                $this->db->query('SET SESSION group_concat_max_len = 1000000');
                $this->db->execute();
            } catch (Throwable $e) {
            }
            $sql = "SELECT entity_type, entity_id,
                        COUNT(DISTINCT ticket_id) AS ticket_count,
                        COUNT(DISTINCT CASE WHEN {$openSql} THEN ticket_id END) AS open_count,
                        MIN(created_at) AS first_at, MAX(created_at) AS latest_at,
                        MAX(ticket_id) AS latest_ticket_id,
                        GROUP_CONCAT(DISTINCT ticket_id ORDER BY created_at DESC SEPARATOR ',') AS ticket_ids,
                        MAX(team) AS team
                    FROM (" . implode(' UNION ALL ', $parts) . ") x
                    WHERE {$outerWhere}
                    GROUP BY entity_type, entity_id
                    HAVING COUNT(DISTINCT ticket_id) >= :threshold{$havingExtra}
                    ORDER BY ticket_count DESC, latest_at DESC
                    LIMIT " . max(1, min(500, $limit));
            $this->db->query($sql);
            foreach ([1,2,3,4] as $i) {
                if (strpos($sql, ':days' . $i) !== false) $this->db->bind(':days' . $i, $this->windowDays());
            }
            $this->db->bind(':threshold', $this->threshold());
            if ($onlyEntity !== null && count($onlyEntity) === 2) {
                $this->db->bind(':only_type', (string)$onlyEntity[0]);
                $this->db->bind(':only_id', (int)$onlyEntity[1]);
            }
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
        if ($section === null && $type === 'asset') {
            // قسم الجهاز من أماكن بلاغاته إن اتفقت على قسم واحد.
            $ids = array_values(array_filter(array_map('intval', explode(',', (string)$row->ticket_ids))));
            if ($ids !== []) {
                try {
                    $sections = [];
                    if ($this->hasTable('ticket_places')) {
                        $this->db->query("SELECT DISTINCT place_type FROM ticket_places WHERE ticket_id IN (" . implode(',', $ids) . ")");
                        foreach ($this->db->resultSet() ?: [] as $r) {
                            $rawType = mb_strtolower(trim((string)$r->place_type));
                            $rawType = ['labs' => 'lab', 'classrooms' => 'classroom', 'room' => 'classroom',
                                'warehouses' => 'warehouse', 'offices' => 'office'][$rawType] ?? $rawType;
                            $sec = function_exists('departmentScopeSectionForPlaceType')
                                ? departmentScopeSectionForPlaceType($rawType) : null;
                            if ($sec !== null) $sections[$sec] = true;
                        }
                    }
                    $ticketCols = $this->columns('tickets');
                    $legacy = [];
                    if (in_array('lab_id', $ticketCols, true)) $legacy[] = "SUM(lab_id IS NOT NULL) AS labs_cnt";
                    if (in_array('classroom_id', $ticketCols, true)) $legacy[] = "SUM(classroom_id IS NOT NULL) AS rooms_cnt";
                    if ($legacy !== []) {
                        $this->db->query("SELECT " . implode(', ', $legacy) . " FROM tickets WHERE id IN (" . implode(',', $ids) . ")");
                        $r = $this->db->single();
                        if ((int)($r->labs_cnt ?? 0) > 0) $sections['labs'] = true;
                        if ((int)($r->rooms_cnt ?? 0) > 0) {
                            // النوع الفعلي قد يكون مستودعاً/مكتباً؛ لا نحسم
                            // قسماً من العمود القديم وحده عند غياب الربط.
                            if ($sections === []) $sections['classrooms'] = true;
                        }
                    }
                    if (count($sections) === 1) $section = array_key_first($sections);
                } catch (Throwable $e) {
                }
            }
        }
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

    /** قسم العزل من slug الدور (نفس departmentScopeSection). */
    private static function sectionForRole(string $role): ?string
    {
        return match ($role) {
            'classrooms_manager' => 'classrooms',
            'labs_manager' => 'labs',
            'warehouses_offices_manager' => 'warehouses_offices',
            default => null,
        };
    }

    /**
     * هل مستخدم بعينه يرى المجموعة؟ مصدر واحد للجرس والبريد:
     * صلاحية tickets.view مع استثناءات deny، عزل القسم، ونطاق
     * المواقع — فلا يصل بريد لمن لا يرى التنبيه في جرسته.
     */
    public function userCanSee(array $group, int $userId, string $role, bool $report = false): bool
    {
        if (!class_exists('RolePermission') && defined('APPROOT')
            && is_file(APPROOT . '/models/RolePermission.php')) {
            require_once APPROOT . '/models/RolePermission.php';
        }
        if (!class_exists('RolePermission') || $userId <= 0) return false;
        $role = RolePermission::normalizeRoleSlug($role);
        if ($role === 'lecturer') return false;
        try {
            $perms = new RolePermission();
            if (!$perms->userCan($userId, $role, 'tickets.view')) return false;
            if ($report && !$perms->userCan($userId, $role, 'reports.view')) return false;

            $isGeneralManager = in_array($role, ['manager', 'superadmin', 'admin'], true);
            $mySection = self::sectionForRole($role);
            if (!$isGeneralManager && ($mySection === null || $mySection !== ($group['section'] ?? null))) {
                // التقرير متاح لمن لديه reports.view ضمن قسمه؛ غير مسؤول القسم
                // لا يرى مجموعات قسم آخر، والمدير العام يرى الكل.
                if (!$report || $mySection !== null) return false;
                // موظف تقارير بلا عزل قسم: نطاقه العام فقط يرى الكل؛
                // نطاق own/المواقع لا يفتح له مجموعات خارج نطاقه.
                try {
                    $scopeMode = (string)($perms->getRoleScope($role)['mode'] ?? 'all');
                } catch (Throwable $e) {
                    $scopeMode = 'own';
                }
                if ($scopeMode === 'own') return false;
            }
            $allowed = $role === 'superadmin'
                ? null : $perms->getExpandedLocationIdsForRole($role);
            if (is_array($allowed)) {
                $locationId = (int)($group['location_id'] ?? 0);
                if ($locationId <= 0 || !in_array($locationId, array_map('intval', $allowed), true)) return false;
            }
        } catch (Throwable $e) {
            return false;
        }
        return true;
    }

    /** هل المستخدم الحالي مدير/مشرف/مسؤول قسم يخصه التنبيه؟ */
    public function currentUserCanSee(array $group, bool $report = false): bool
    {
        $role = function_exists('normalizedUserRole') ? normalizedUserRole() : mb_strtolower((string)($_SESSION['user_role'] ?? ''));
        return $this->userCanSee($group, (int)($_SESSION['user_id'] ?? 0), $role, $report);
    }

    public function groupsForCurrentUser(bool $report = false, int $limit = 100): array
    {
        // الحد بعد ترشيح الصلاحيات، لا قبله، حتى لا تحجب مجموعات
        // قسم آخر مجموعات المستخدم في الجرس أو التقرير.
        $visible = array_values(array_filter($this->groups(500), fn($g) => $this->currentUserCanSee($g, $report)));
        return array_slice($visible, 0, max(1, $limit));
    }

    public function groupsForTicket(int $ticketId): array
    {
        if ($ticketId <= 0) return [];
        return array_values(array_filter($this->groups(500, [$ticketId]),
            fn($g) => $this->currentUserCanSee($g) && in_array($ticketId, $g['ticket_ids'], true)));
    }

    /** خريطة بلاغ => مجموعات، لقائمة البلاغات دون استعلام لكل صف. */
    public function mapForTickets(array $ticketIds): array
    {
        $wanted = array_flip(array_filter(array_map('intval', $ticketIds)));
        $map = [];
        if ($wanted === []) return $map;
        foreach ($this->groups(500, array_keys($wanted)) as $group) {
            if (!$this->currentUserCanSee($group)) continue;
            foreach ($group['ticket_ids'] as $tid) {
                if (isset($wanted[$tid])) $map[$tid][] = $group;
            }
        }
        return $map;
    }

    public function groupForEntity(string $type, int $id): ?array
    {
        foreach ($this->groups(500, null, [$type, $id]) as $group) {
            if ($group['entity_type'] === $type && (int)$group['entity_id'] === $id
                && $this->currentUserCanSee($group)) return $group;
        }
        return null;
    }

    /** عند إنشاء بلاغ: بريد مرة واحدة للمجموعة خلال فترة النافذة. */
    public function processTicket(int $ticketId): void
    {
        if (!$this->enabled() || $ticketId <= 0) return;
        try {
            $groups = array_values(array_filter($this->groups(500, [$ticketId]),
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
                if (!$this->emailRecipients($group, $ticketId)) {
                    // لم يصل بريد: احذف الحجز حتى يعاد التنبيه مع
                    // البلاغ التالي بدل قمعه طوال فترة النافذة.
                    try {
                        $this->db->query("DELETE FROM repeat_fault_alerts WHERE entity_key=:k AND ticket_id=:tid");
                        $this->db->bind(':k', $group['key']);
                        $this->db->bind(':tid', $ticketId);
                        $this->db->execute();
                    } catch (Throwable $e) {
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[RepeatFault process] ' . $e->getMessage());
        }
    }

    private function emailRecipients(array $group, int $ticketId): bool
    {
        $mailFile = defined('APPROOT') ? APPROOT . '/helpers/mail_helper.php' : '';
        if ($mailFile !== '' && is_file($mailFile)) require_once $mailFile;
        if (!function_exists('send_html_email')) return false;
        $sectionRole = [
            'labs' => 'labs_manager',
            'classrooms' => 'classrooms_manager',
            'warehouses_offices' => 'warehouses_offices_manager',
        ][(string)($group['section'] ?? '')] ?? '';
        try {
            $cols = $this->columns('users');
            $statusSql = in_array('is_active', $cols, true) ? 'AND is_active = 1' : '';
            $this->db->query("SELECT DISTINCT id, name, email, role FROM users
                WHERE email IS NOT NULL AND email <> '' {$statusSql}
                  AND (LOWER(role) IN ('manager','superadmin','super_admin','admin')
                       OR (:section_role <> '' AND LOWER(role)=:section_role2))");
            $this->db->bind(':section_role', $sectionRole);
            $this->db->bind(':section_role2', $sectionRole);
            $users = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return false;
        }
        // نفس رؤية الجرس لكل مستلم: نطاق المواقع وtickets.view
        // واستثناءات deny، لا الدور وحده.
        $users = array_values(array_filter($users, fn($user) => $this->userCanSee(
            $group, (int)($user->id ?? 0), (string)($user->role ?? ''))));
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
        $html = "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;line-height:1.8;'>"
            . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')) . '</div>';
        $sentAny = false;
        foreach ($users as $user) {
            $email = trim((string)($user->email ?? ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                try {
                    $result = send_html_email($email, $subject, $html);
                    if (!empty($result['ok'])) $sentAny = true;
                } catch (Throwable $e) {
                }
            }
        }
        return $sentAny;
    }
}
