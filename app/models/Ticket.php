<?php

class Ticket
{
    private $db;

    public function __construct()
    {
        $this->db = new Database;
    }

    /**
     * بناء شرط نطاق المواقع والصلاحيات (RBAC) للتذاكر
     * يفترض وجود الجدول tickets بالاسم المستعار t والجدول assets بالاسم المستعار a
     */
    private function buildRbacScopeSql(array &$binds, string $prefix = 'rb_t'): string
    {
        if (!function_exists('getAllowedLocationIds')) {
            return '';
        }

        $allowedLocs = getAllowedLocationIds();
        // null => كل المواقع (all أو superadmin)
        if ($allowedLocs === null) {
            return '';
        }

        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return ' AND 1=0 ';
        }

        $u1 = ':' . $prefix . '_u1';
        $u2 = ':' . $prefix . '_u2';
        $u3 = ':' . $prefix . '_u3';
        $binds[$u1] = $uid;
        $binds[$u2] = $uid;
        $binds[$u3] = $uid;

        $ownExpr = "(t.created_by = {$u1} OR t.requested_for_user_id = {$u2} OR t.assigned_to = {$u3})";

        $cleanLocs = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));

        // [] => نطاق شخصي (own): التذاكر التي أنشأها أو طُلبت له أو أُسندت إليه فقط
        if (empty($cleanLocs)) {
            return " AND {$ownExpr} ";
        }

        // [1,2,...] => نطاق مواقع محددة وفروعها + التذاكر المرتبطة بالموظف شخصياً
        $locPlaceholders = [];
        foreach ($cleanLocs as $idx => $lid) {
            $pKey              = ':' . $prefix . '_loc' . $idx;
            $locPlaceholders[] = $pKey;
            $binds[$pKey]      = $lid;
        }
        $inList = implode(',', $locPlaceholders);

        return " AND (a.location_id IN ({$inList}) OR {$ownExpr}) ";
    }

    /**
     * استعلام موحد لكل القوائم والتفاصيل
     * يرجع: اسم المنشئ، اسم المطلوب له، اسم المسؤول، ومعلومات الأصل وموقعه
     */
    private function baseSelectSql(): string
    {
        return "
            SELECT
              t.*,
              u.name AS user_name,
              u.email AS user_email,
              rf.name AS requested_for_name,
              au.name AS assigned_to_name,
              a.asset_tag,
              a.brand,
              a.model,
              a.location_id AS asset_location_id,

              /* عدّادات السجل/المرفقات */
              (SELECT COUNT(*) FROM ticket_updates tu WHERE tu.ticket_id = t.id) AS updates_count,
              (SELECT COUNT(*) FROM ticket_attachments ta WHERE ta.ticket_id = t.id) AS attachments_count

            FROM tickets t
            JOIN users u ON t.created_by = u.id
            LEFT JOIN users rf ON t.requested_for_user_id = rf.id
            LEFT JOIN users au ON t.assigned_to = au.id
            LEFT JOIN assets a ON t.asset_id = a.id
            WHERE 1=1
        ";
    }

    private function baseFromSql(): string
    {
        return "
            FROM tickets t
            JOIN users u ON t.created_by = u.id
            LEFT JOIN users rf ON t.requested_for_user_id = rf.id
            LEFT JOIN users au ON t.assigned_to = au.id
            LEFT JOIN assets a ON t.asset_id = a.id
            WHERE 1=1
        ";
    }

    private function applyFiltersToSql(string $baseSql, array $filters, array &$binds): string
    {
        $where = [];

        // q: بحث عام
        if (!empty($filters['q'])) {
            $where[] = "(t.ticket_no LIKE :q
                      OR t.subject LIKE :q
                      OR t.description LIKE :q
                      OR a.asset_tag LIKE :q
                      OR u.name LIKE :q
                      OR rf.name LIKE :q
                      OR au.name LIKE :q)";
            $binds[':q'] = '%' . $filters['q'] . '%';
        }

        if (!empty($filters['status'])) {
            $where[] = "t.status = :status";
            $binds[':status'] = $filters['status'];
        }

        if (!empty($filters['priority'])) {
            $where[] = "t.priority = :priority";
            $binds[':priority'] = $filters['priority'];
        }

        if (!empty($filters['team'])) {
            $where[] = "t.team = :team";
            $binds[':team'] = $filters['team'];
        }

        if (!empty($filters['assigned_to']) && (int)$filters['assigned_to'] > 0) {
            $where[] = "t.assigned_to = :assigned_to";
            $binds[':assigned_to'] = (int)$filters['assigned_to'];
        }

        if (!empty($where)) {
            $baseSql .= " AND " . implode(" AND ", $where);
        }

        return $baseSql;
    }

    private function applyLimitOffset(string $sql, int $limit, int $offset, array &$binds): string
    {
        if ($limit > 0) {
            $sql .= " LIMIT :limit OFFSET :offset";
            $binds[':limit'] = (int)$limit;
            $binds[':offset'] = max(0, (int)$offset);
        }
        return $sql;
    }

    // ---------------- Basic ----------------

    public function getAll(bool $applyScope = true)
    {
        $binds = [];
        $scope = $applyScope ? $this->buildRbacScopeSql($binds, 'rb_all') : '';
        $sql   = $this->baseSelectSql() . $scope . " ORDER BY t.created_at DESC";

        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet();
    }

    public function getAllTickets(bool $applyScope = true)
    {
        return $this->getAll($applyScope);
    }

    public function getCount(bool $applyScope = true)
    {
        $binds = [];
        $scope = $applyScope ? $this->buildRbacScopeSql($binds, 'rb_cnt') : '';
        $this->db->query("SELECT COUNT(*) as count FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id WHERE 1=1 {$scope}");
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        $result = $this->db->single();
        return (int)($result->count ?? 0);
    }

    public function getRecentTickets(bool $applyScope = true)
    {
        $binds = [];
        $scope = $applyScope ? $this->buildRbacScopeSql($binds, 'rb_rec') : '';
        $sql   = $this->baseSelectSql() . $scope . " ORDER BY t.created_at DESC LIMIT 5";

        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet();
    }

    public function add($data)
    {
        $this->db->query("
            INSERT INTO tickets (
                created_by,
                requested_for_user_id,
                assigned_to,
                asset_id,
                subject,
                description,
                contact_info,
                team,
                status,
                priority
            ) VALUES (
                :created_by,
                :requested_for_user_id,
                :assigned_to,
                :asset_id,
                :subject,
                :description,
                :contact_info,
                :team,
                'Open',
                :priority
            )
        ");

        $this->db->bind(':created_by', (int)($data['created_by'] ?? $data['user_id'] ?? 0));
        $this->db->bind(':requested_for_user_id', !empty($data['requested_for_user_id']) ? (int)$data['requested_for_user_id'] : null);
        $this->db->bind(':assigned_to', !empty($data['assigned_to']) ? (int)$data['assigned_to'] : null);
        $this->db->bind(':asset_id', !empty($data['asset_id']) ? (int)$data['asset_id'] : null);

        $this->db->bind(':subject', $data['subject'] ?? '');
        $this->db->bind(':description', $data['description'] ?? '');
        $this->db->bind(':contact_info', $data['contact_info'] ?? null);

        $this->db->bind(':team', $data['team'] ?? 'IT');
        $this->db->bind(':priority', $data['priority'] ?? 'Medium');

        $ok = $this->db->execute();
        if (!$ok) return false;

        // تعبئة ticket_no إن كان موجود
        if (method_exists($this->db, 'lastInsertId')) {
            $id = (int)$this->db->lastInsertId();
            if ($id > 0) {
                $this->db->query("
                    UPDATE tickets
                    SET ticket_no = CONCAT('TCK-', LPAD(id, 6, '0'))
                    WHERE id = :id AND (ticket_no IS NULL OR ticket_no = '')
                ");
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
        }

        return true;
    }

    public function getTicketsByUserId($user_id)
    {
        $sql = $this->baseSelectSql() . "
            AND (
                t.created_by = :uid
                OR t.requested_for_user_id = :uid
                OR t.assigned_to = :uid
            )
            ORDER BY t.created_at DESC
        ";
        $this->db->query($sql);
        $this->db->bind(':uid', (int)$user_id);
        return $this->db->resultSet();
    }

    public function getTicketsByManagerId($manager_id)
    {
        $binds = [':mid' => (int)$manager_id];
        $scope = $this->buildRbacScopeSql($binds, 'rb_mgr');
        $sql   = $this->baseSelectSql() . "
            AND (
                t.created_by = :mid
                OR t.requested_for_user_id = :mid
                OR t.assigned_to = :mid
                OR u.manager_id = :mid
                OR t.assigned_to IN (SELECT id FROM users WHERE manager_id = :mid)
                OR t.requested_for_user_id IN (SELECT id FROM users WHERE manager_id = :mid)
            )
            {$scope}
            ORDER BY t.created_at DESC
        ";
        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet();
    }

    public function getTicketById($id)
    {
        $sql = $this->baseSelectSql() . " AND t.id = :id LIMIT 1";
        $this->db->query($sql);
        $this->db->bind(':id', (int)$id);
        return $this->db->single();
    }

    // ---------------- Update ticket (closed_at handled) ----------------

    public function updateStatus($id, $status)
    {
        $status = (string)$status;

        if ($status === 'Closed' || $status === 'Resolved') {
            $this->db->query("UPDATE tickets SET status = :status, closed_at = NOW(), updated_at = NOW() WHERE id = :id");
        } else {
            $this->db->query("UPDATE tickets SET status = :status, closed_at = NULL, updated_at = NOW() WHERE id = :id");
        }

        $this->db->bind(':status', $status);
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    public function updateTeam($id, $team)
    {
        $this->db->query("UPDATE tickets SET team = :team, updated_at = NOW() WHERE id = :id");
        $this->db->bind(':team', $team);
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    public function updateAssignedTo($id, $assigned_to)
    {
        $this->db->query("UPDATE tickets SET assigned_to = :assigned_to, updated_at = NOW() WHERE id = :id");
        $this->db->bind(':assigned_to', !empty($assigned_to) ? (int)$assigned_to : null);
        $this->db->bind(':id', (int)$id);
        return $this->db->execute();
    }

    public function getDistinctTeams(): array
    {
        $this->db->query("SELECT DISTINCT team FROM tickets WHERE team IS NOT NULL AND team <> '' ORDER BY team ASC");
        $rows = $this->db->resultSet();
        $teams = [];
        foreach ($rows as $r) $teams[] = $r->team;
        return $teams;
    }

    // ---------------- Filters + Pagination ----------------

    public function countSearchAll(array $filters = []): int
    {
        $binds = [];
        $scope = $this->buildRbacScopeSql($binds, 'rb_csa');
        $sql   = "SELECT COUNT(DISTINCT t.id) AS cnt " . $this->baseFromSql() . $scope;
        $sql   = $this->applyFiltersToSql($sql, $filters, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        $row = $this->db->single();
        return (int)($row->cnt ?? 0);
    }

    public function countSearchByManagerId(int $managerId, array $filters = []): int
    {
        $binds = [':mid' => $managerId];
        $scope = $this->buildRbacScopeSql($binds, 'rb_csm');
        $sql   = "SELECT COUNT(DISTINCT t.id) AS cnt " . $this->baseFromSql() . "
            AND (
                t.created_by = :mid
                OR t.requested_for_user_id = :mid
                OR t.assigned_to = :mid
                OR u.manager_id = :mid
                OR t.assigned_to IN (SELECT id FROM users WHERE manager_id = :mid)
                OR t.requested_for_user_id IN (SELECT id FROM users WHERE manager_id = :mid)
            )
            {$scope}
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        $row = $this->db->single();
        return (int)($row->cnt ?? 0);
    }

    public function countSearchByUserId(int $userId, array $filters = []): int
    {
        $binds = [':uid' => $userId];
        $sql = "SELECT COUNT(DISTINCT t.id) AS cnt " . $this->baseFromSql() . "
            AND (
                t.created_by = :uid
                OR t.requested_for_user_id = :uid
                OR t.assigned_to = :uid
            )
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        $row = $this->db->single();
        return (int)($row->cnt ?? 0);
    }

    public function searchAllPaged(array $filters = [], int $limit = 15, int $offset = 0)
    {
        $binds = [];
        $scope = $this->buildRbacScopeSql($binds, 'rb_sap');
        $sql   = $this->baseSelectSql() . $scope;
        $sql   = $this->applyFiltersToSql($sql, $filters, $binds);
        $sql  .= " ORDER BY t.created_at DESC";
        $sql   = $this->applyLimitOffset($sql, $limit, $offset, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet();
    }

    public function searchByManagerIdPaged(int $managerId, array $filters = [], int $limit = 15, int $offset = 0)
    {
        $binds = [':mid' => $managerId];
        $scope = $this->buildRbacScopeSql($binds, 'rb_smp');
        $sql   = $this->baseSelectSql() . "
            AND (
                t.created_by = :mid
                OR t.requested_for_user_id = :mid
                OR t.assigned_to = :mid
                OR u.manager_id = :mid
                OR t.assigned_to IN (SELECT id FROM users WHERE manager_id = :mid)
                OR t.requested_for_user_id IN (SELECT id FROM users WHERE manager_id = :mid)
            )
            {$scope}
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);
        $sql .= " ORDER BY t.created_at DESC";
        $sql = $this->applyLimitOffset($sql, $limit, $offset, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet();
    }

    public function searchByUserIdPaged(int $userId, array $filters = [], int $limit = 15, int $offset = 0)
    {
        $binds = [':uid' => $userId];
        $sql = $this->baseSelectSql() . "
            AND (
                t.created_by = :uid
                OR t.requested_for_user_id = :uid
                OR t.assigned_to = :uid
            )
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);
        $sql .= " ORDER BY t.created_at DESC";
        $sql = $this->applyLimitOffset($sql, $limit, $offset, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet();
    }

    // ---------------- Timeline (Updates) ----------------

    public function getUpdatesByTicketId(int $ticketId): array
    {
        try {
            $this->db->query("
                SELECT
                  tu.*,
                  u.name AS user_name,
                  tu.new_status AS status
                FROM ticket_updates tu
                LEFT JOIN users u ON tu.user_id = u.id
                WHERE tu.ticket_id = :tid
                ORDER BY tu.created_at DESC
            ");
            $this->db->bind(':tid', $ticketId);
            return $this->db->resultSet();
        } catch (Throwable $e) {
            return [];
        }
    }

    public function addUpdate(array $data): bool
    {
        try {
            $ticketId = (int)($data['ticket_id'] ?? 0);
            $userId   = (int)($data['user_id'] ?? 0);

            $oldStatus = $data['old_status'] ?? null;
            $newStatus = $data['new_status'] ?? ($data['status'] ?? null);

            $oldAssignee = !empty($data['old_assignee_id']) ? (int)$data['old_assignee_id'] : null;
            $newAssignee = !empty($data['new_assignee_id']) ? (int)$data['new_assignee_id'] : null;

            $comment = (string)($data['comment'] ?? '');

            // تحديد نوع الحركة
            $action = 'update';
            if ($oldStatus !== null && $newStatus !== null && $oldStatus !== $newStatus) $action = 'status_change';
            if ($oldAssignee !== null && $newAssignee !== null && $oldAssignee !== $newAssignee) $action = 'assign_change';
            if ($comment !== '') $action = ($action === 'update') ? 'comment' : ($action . '+comment');

            $this->db->query("
                INSERT INTO ticket_updates
                  (ticket_id, user_id, action, comment, old_status, new_status, old_assignee_id, new_assignee_id)
                VALUES
                  (:ticket_id, :user_id, :action, :comment, :old_status, :new_status, :old_assignee_id, :new_assignee_id)
            ");

            $this->db->bind(':ticket_id', $ticketId);
            $this->db->bind(':user_id', $userId);
            $this->db->bind(':action', $action);
            $this->db->bind(':comment', $comment !== '' ? $comment : null);
            $this->db->bind(':old_status', $oldStatus);
            $this->db->bind(':new_status', $newStatus);
            $this->db->bind(':old_assignee_id', $oldAssignee);
            $this->db->bind(':new_assignee_id', $newAssignee);

            $ok = $this->db->execute();

            if ($ok) {
                $this->db->query("UPDATE tickets SET updated_at = NOW() WHERE id = :id");
                $this->db->bind(':id', $ticketId);
                $this->db->execute();
            }

            return (bool)$ok;
        } catch (Throwable $e) {
            return false;
        }
    }

    // ---------------- Attachments ----------------

    public function getAttachmentsByTicketId(int $ticketId): array
    {
        try {
            $this->db->query("
                SELECT ta.*, u.name AS uploaded_by_name
                FROM ticket_attachments ta
                LEFT JOIN users u ON ta.uploaded_by = u.id
                WHERE ta.ticket_id = :tid
                ORDER BY ta.created_at DESC
            ");
            $this->db->bind(':tid', $ticketId);
            return $this->db->resultSet();
        } catch (Throwable $e) {
            return [];
        }
    }

    public function addAttachment(array $data): bool
    {
        try {
            $this->db->query("
                INSERT INTO ticket_attachments (ticket_id, file_path, original_name, uploaded_by)
                VALUES (:ticket_id, :file_path, :original_name, :uploaded_by)
            ");
            $this->db->bind(':ticket_id', (int)($data['ticket_id'] ?? 0));
            $this->db->bind(':file_path', (string)($data['file_path'] ?? ''));
            $this->db->bind(':original_name', (string)($data['original_name'] ?? ''));
            $this->db->bind(':uploaded_by', (int)($data['uploaded_by'] ?? 0));

            $ok = $this->db->execute();

            if ($ok) {
                $this->db->query("UPDATE tickets SET updated_at = NOW() WHERE id = :id");
                $this->db->bind(':id', (int)($data['ticket_id'] ?? 0));
                $this->db->execute();
            }

            return (bool)$ok;
        } catch (Throwable $e) {
            return false;
        }
    }

    // ---------------- Static Dashboard Counters ----------------

    public static function countOpen(): int
    {
        $inst  = new self();
        $binds = [];
        $scope = $inst->buildRbacScopeSql($binds, 'rb_co');
        $inst->db->query("SELECT COUNT(*) AS cnt FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id WHERE t.status = 'Open' {$scope}");
        foreach ($binds as $k => $v) {
            $inst->db->bind($k, $v);
        }
        $row = $inst->db->single();
        return (int)($row->cnt ?? 0);
    }

    public static function countLowStock(): int
    {
        $db = new Database();
        $db->query("SELECT COUNT(*) AS cnt FROM spare_parts WHERE quantity <= COALESCE(min_quantity, 0)");
        $row = $db->single();
        return (int)($row->cnt ?? 0);
    }

    public static function countAll(): int
    {
        $inst  = new self();
        $binds = [];
        $scope = $inst->buildRbacScopeSql($binds, 'rb_ca');
        $inst->db->query("SELECT COUNT(*) AS cnt FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id WHERE 1=1 {$scope}");
        foreach ($binds as $k => $v) {
            $inst->db->bind($k, $v);
        }
        $row = $inst->db->single();
        return (int)($row->cnt ?? 0);
    }
}