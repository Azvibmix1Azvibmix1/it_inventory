<?php

/** إجازات ومناوبات الموظفين، وتأثيرها في إسناد البلاغات. */
class EmployeeAvailability
{
    private $db;
    private bool $ready = false;

    public const TYPES = ['leave', 'shift'];

    public function __construct()
    {
        $this->db = new Database();
    }

    private function ensureTable(): bool
    {
        if ($this->ready) return true;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `employee_availability` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `type` VARCHAR(20) NOT NULL DEFAULT 'leave',
                `start_date` DATE NOT NULL,
                `end_date` DATE NOT NULL,
                `note` VARCHAR(255) NOT NULL DEFAULT '',
                `created_by` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_employee_availability_user_dates` (`user_id`, `start_date`, `end_date`),
                KEY `idx_employee_availability_dates_type` (`start_date`, `end_date`, `type`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->execute();
            $this->ready = true;
            return true;
        } catch (Throwable $e) {
            error_log('[EmployeeAvailability ensureTable] ' . $e->getMessage());
            return false;
        }
    }

    /** «اليوم» بتوقيت الرياض دائماً، لا بتوقيت سيرفر الاستضافة. */
    public static function todayRiyadh(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Riyadh')))->format('Y-m-d');
    }

    public static function cleanDate($value): ?string
    {
        $value = trim((string)$value);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $value : null;
    }

    public static function clean(array $data): ?array
    {
        $userId = (int)($data['user_id'] ?? 0);
        $type = in_array((string)($data['type'] ?? ''), self::TYPES, true)
            ? (string)$data['type'] : '';
        $start = self::cleanDate($data['start_date'] ?? '');
        $end = self::cleanDate($data['end_date'] ?? '');
        if ($userId <= 0 || $type === '' || $start === null || $end === null || $end < $start) {
            return null;
        }
        // حد عملي يمنع خطأ سنة كاملة من تعطيل الإسناد دون قصد.
        if ((strtotime($end) - strtotime($start)) > 366 * 86400) return null;
        return [
            'user_id' => $userId,
            'type' => $type,
            'start_date' => $start,
            'end_date' => $end,
            'note' => mb_substr(trim((string)($data['note'] ?? '')), 0, 255),
        ];
    }

    /** الموظفون النشطون الذين يمكن أن تُسند إليهم البلاغات. */
    public function employees(): array
    {
        try {
            $this->db->query("SELECT id, name, username, role, manager_id, is_active
                              FROM users
                              WHERE COALESCE(is_active, 1) = 1
                                AND LOWER(TRIM(COALESCE(role, ''))) <> 'lecturer'
                              ORDER BY name ASC, id ASC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function sectionForRole(string $role): ?string
    {
        return match (mb_strtolower(trim($role))) {
            'classrooms_manager' => 'classrooms',
            'labs_manager' => 'labs',
            'warehouses_offices_manager' => 'warehouses_offices',
            default => null,
        };
    }

    /**
     * نطاق رؤية التوفر: المشرف والمدير للجميع، ومسؤول القسم لنفسه
     * وتابعيه ومسؤولي قسمه، وبقية الموظفين لأنفسهم وفريق مديرهم المباشر.
     */
    public function visibleEmployees(int $actorId, string $actorRole, bool $all): array
    {
        $employees = $this->employees();
        if ($all) return $employees;
        $actor = null;
        foreach ($employees as $employee) {
            if ((int)$employee->id === $actorId) { $actor = $employee; break; }
        }
        if (!$actor) return [];
        $section = self::sectionForRole($actorRole);
        $managerId = (int)($actor->manager_id ?? 0);
        return array_values(array_filter($employees, static function ($employee) use ($actorId, $section, $managerId) {
            $id = (int)$employee->id;
            if ($id === $actorId) return true;
            if ((int)($employee->manager_id ?? 0) === $actorId) return true;
            if ($managerId > 0 && (int)$employee->id === $managerId) return true;
            if ($section !== null) {
                return self::sectionForRole((string)($employee->role ?? '')) === $section;
            }
            return $managerId > 0 && (int)($employee->manager_id ?? 0) === $managerId;
        }));
    }

    public function canManageEmployee(int $actorId, bool $all, $employee): bool
    {
        if (!$employee || $actorId <= 0) return false;
        if ($all) return true;
        return (int)($employee->manager_id ?? 0) === $actorId;
    }

    public function entriesForUsers(array $userIds, string $from, string $to): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($id) => $id > 0)));
        $from = self::cleanDate($from);
        $to = self::cleanDate($to);
        if ($userIds === [] || $from === null || $to === null || !$this->ensureTable()) return [];
        try {
            $placeholders = [];
            foreach ($userIds as $i => $id) $placeholders[] = ':uid' . $i;
            $this->db->query('SELECT a.*, u.name AS user_name, u.role AS user_role,
                                     u.manager_id AS user_manager_id, c.name AS created_by_name
                              FROM employee_availability a
                              JOIN users u ON u.id = a.user_id
                              LEFT JOIN users c ON c.id = a.created_by
                              WHERE a.user_id IN (' . implode(',', $placeholders) . ')
                                AND a.start_date <= :to_date AND a.end_date >= :from_date
                              ORDER BY a.start_date ASC, u.name ASC, a.id ASC');
            foreach ($userIds as $i => $id) $this->db->bind(':uid' . $i, $id);
            $this->db->bind(':from_date', $from);
            $this->db->bind(':to_date', $to);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[EmployeeAvailability entries] ' . $e->getMessage());
            return [];
        }
    }

    public function find(int $id): ?object
    {
        if ($id <= 0 || !$this->ensureTable()) return null;
        try {
            $this->db->query('SELECT a.*, u.name AS user_name, u.role AS user_role,
                                     u.manager_id AS user_manager_id
                              FROM employee_availability a
                              JOIN users u ON u.id = a.user_id
                              WHERE a.id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function save(array $data, int $createdBy): bool
    {
        $clean = self::clean($data);
        if ($clean === null || !$this->ensureTable()) return false;
        // لا سجلين متداخلين لنفس الموظف: إجازة ومناوبة بنفس اليوم متناقضتان،
        // والمكرر يبقى يمنع الإسناد حتى بعد حذف نسخته الأولى.
        if ($this->entriesForUsers([$clean['user_id']], $clean['start_date'], $clean['end_date']) !== []) {
            return false;
        }
        try {
            $this->db->query('INSERT INTO employee_availability
                (user_id,type,start_date,end_date,note,created_by)
                VALUES (:user_id,:type,:start_date,:end_date,:note,:created_by)');
            $this->db->bind(':user_id', $clean['user_id']);
            $this->db->bind(':type', $clean['type']);
            $this->db->bind(':start_date', $clean['start_date']);
            $this->db->bind(':end_date', $clean['end_date']);
            $this->db->bind(':note', $clean['note']);
            $this->db->bind(':created_by', $createdBy > 0 ? $createdBy : null);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[EmployeeAvailability save] ' . $e->getMessage());
            return false;
        }
    }

    public function delete(int $id): bool
    {
        if ($id <= 0 || !$this->ensureTable()) return false;
        try {
            $this->db->query('DELETE FROM employee_availability WHERE id = :id');
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** خريطة user_id => سجل اليوم، والإجازة تتقدم على المناوبة عند التعارض. */
    public function todayForUsers(array $userIds, ?string $date = null): array
    {
        $date = self::cleanDate($date ?? self::todayRiyadh()) ?? self::todayRiyadh();
        $out = [];
        foreach ($this->entriesForUsers($userIds, $date, $date) as $entry) {
            $id = (int)$entry->user_id;
            $current = $out[$id] ?? null;
            // الإجازة تتقدم على المناوبة، وبين إجازتين متداخلتين تظهر الأطول
            if ($current === null
                || ((string)$entry->type === 'leave' && (string)$current->type !== 'leave')
                || ((string)$entry->type === (string)$current->type
                    && (string)$entry->end_date > (string)$current->end_date)) {
                $out[$id] = $entry;
            }
        }
        return $out;
    }

    public function onLeaveToday(int $userId, ?string $date = null): ?object
    {
        $today = $this->todayForUsers([$userId], $date);
        $entry = $today[$userId] ?? null;
        return $entry && (string)$entry->type === 'leave' ? $entry : null;
    }

    public function upcomingForUser(int $userId, int $days = 7): array
    {
        $days = max(0, min(60, $days));
        $today = new DateTimeImmutable(self::todayRiyadh());
        return $this->entriesForUsers(
            [$userId], $today->format('Y-m-d'),
            $today->modify('+' . $days . ' days')->format('Y-m-d')
        );
    }

    /** عدد البلاغات المفتوحة لكل مرشح، لاختيار الأقل حملاً. */
    public function openTicketLoads(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds), fn($id) => $id > 0)));
        $loads = array_fill_keys($userIds, 0);
        if ($userIds === []) return $loads;
        try {
            $placeholders = [];
            foreach ($userIds as $i => $id) $placeholders[] = ':uid' . $i;
            // تعريف «المفتوح» نفسه المستخدم في بقية الموقع بكل صيغ الحالة القديمة
            $openSql = class_exists('Ticket') && method_exists('Ticket', 'openStatusSql')
                ? Ticket::openStatusSql('status')
                : "LOWER(TRIM(COALESCE(status, ''))) NOT IN ('closed','resolved','مغلق','مغلقة','تم الحل')";
            $this->db->query("SELECT assigned_to AS uid, COUNT(*) AS cnt
                              FROM tickets
                              WHERE assigned_to IN (" . implode(',', $placeholders) . ")
                                AND " . $openSql . "
                              GROUP BY assigned_to");
            foreach ($userIds as $i => $id) $this->db->bind(':uid' . $i, $id);
            foreach ($this->db->resultSet() ?: [] as $row) {
                $loads[(int)$row->uid] = (int)$row->cnt;
            }
        } catch (Throwable $e) {
            // غياب جدول/عمود قديم لا يمنع الاقتراح؛ يبقى الترتيب بالاسم.
        }
        return $loads;
    }

    /**
     * بديل مقترح من الفريق نفسه: نفس المدير المباشر أولاً، ثم قسم
     * مسؤول القسم نفسه، ثم الدور نفسه. يتجاوز الإجازة والمحاضر وغير النشط.
     */
    public function suggestAlternative($assignee, array $candidates, array $todayByUser): ?object
    {
        if (!$assignee) return null;
        $assigneeId = (int)($assignee->id ?? 0);
        $managerId = (int)($assignee->manager_id ?? 0);
        $section = self::sectionForRole((string)($assignee->role ?? ''));
        $role = mb_strtolower(trim((string)($assignee->role ?? '')));
        $eligible = [];
        foreach ($candidates as $candidate) {
            $id = (int)($candidate->id ?? 0);
            if ($id <= 0 || $id === $assigneeId) continue;
            if ((int)($candidate->is_active ?? 1) !== 1) continue;
            if (mb_strtolower(trim((string)($candidate->role ?? ''))) === 'lecturer') continue;
            $today = $todayByUser[$id] ?? null;
            if ($today && (string)$today->type === 'leave') continue;
            // مسؤول قسم آخر لا يُقترح بديلاً لمسؤول قسم، ولو شاركه المدير:
            // إسناد بلاغ القسم له ينرفض بعزل الأقسام عند الإرسال.
            $candidateSection = self::sectionForRole((string)($candidate->role ?? ''));
            if ($section !== null && $candidateSection !== null && $candidateSection !== $section) continue;
            $sameManager = $managerId > 0 && (int)($candidate->manager_id ?? 0) === $managerId;
            $isManager = $managerId > 0 && $id === $managerId;
            $sameSection = $section !== null
                && self::sectionForRole((string)($candidate->role ?? '')) === $section;
            $sameRole = $role !== '' && mb_strtolower(trim((string)($candidate->role ?? ''))) === $role;
            if (!$sameManager && !$isManager && !$sameSection && !$sameRole) continue;
            $candidate->availability_team_rank = $sameManager ? 0 : ($isManager ? 1 : ($sameSection ? 2 : 3));
            $eligible[] = $candidate;
        }
        if ($eligible === []) return null;
        $loads = $this->openTicketLoads(array_map(fn($u) => (int)$u->id, $eligible));
        foreach ($eligible as $candidate) {
            $candidate->open_ticket_load = (int)($loads[(int)$candidate->id] ?? 0);
        }
        usort($eligible, static function ($a, $b) {
            $byTeam = (int)$a->availability_team_rank <=> (int)$b->availability_team_rank;
            if ($byTeam !== 0) return $byTeam;
            $byLoad = (int)$a->open_ticket_load <=> (int)$b->open_ticket_load;
            return $byLoad !== 0 ? $byLoad
                : strcmp((string)($a->name ?? ''), (string)($b->name ?? ''));
        });
        return $eligible[0];
    }
}
