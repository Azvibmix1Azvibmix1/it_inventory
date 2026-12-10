<?php

class ActionLog
{
    private $db;

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTable();
    }

    /**
     * إنشاء جدول الإجراءات تلقائياً لو مو موجود
     */
    public function ensureTable(): void
    {
        try {
            $sql = "CREATE TABLE IF NOT EXISTS `system_actions` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT UNSIGNED NOT NULL DEFAULT 0,
                `user_name` VARCHAR(150) NOT NULL DEFAULT 'النظام',
                `module` VARCHAR(50) NOT NULL DEFAULT 'general',
                `action_type` VARCHAR(50) NOT NULL DEFAULT 'update',
                `item_id` INT UNSIGNED NULL,
                `item_name` VARCHAR(200) NOT NULL DEFAULT '-',
                `location_id` INT UNSIGNED NULL,
                `location_name` VARCHAR(150) NULL,
                `qty_before` INT NULL,
                `qty_change` INT NULL,
                `qty_after` INT NULL,
                `note` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX (`user_id`),
                INDEX (`module`),
                INDEX (`location_id`),
                INDEX (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
            $this->db->query($sql);
            $this->db->execute();
        } catch (Throwable $e) {
            // تجاهل في حال عدم وجود صلاحية CREATE
        }
    }

    /**
     * دالة سريعة لتسجيل أي إجراء من أي مكان في الموقع بسطر واحد
     */
    public static function record(array $payload): bool
    {
        try {
            $instance = new self();
            return $instance->insert($payload);
        } catch (Throwable $e) {
            return false;
        }
    }

    public function insert(array $p): bool
    {
        $userId   = (int)($p['user_id'] ?? ($_SESSION['user_id'] ?? 0));
        $userName = trim((string)($p['user_name'] ?? ($_SESSION['user_name'] ?? 'مستخدم')));
        if ($userName === '') $userName = 'مستخدم';

        $sql = "INSERT INTO system_actions
                (user_id, user_name, module, action_type, item_id, item_name, location_id, location_name, qty_before, qty_change, qty_after, note)
                VALUES
                (:user_id, :user_name, :module, :action_type, :item_id, :item_name, :location_id, :location_name, :qty_before, :qty_change, :qty_after, :note)";

        $this->db->query($sql);
        $this->db->bind(':user_id', $userId);
        $this->db->bind(':user_name', $userName);
        $this->db->bind(':module', $p['module'] ?? 'general');
        $this->db->bind(':action_type', $p['action_type'] ?? 'update');
        $this->db->bind(':item_id', !empty($p['item_id']) ? (int)$p['item_id'] : null);
        $this->db->bind(':item_name', trim((string)($p['item_name'] ?? '-')));
        $this->db->bind(':location_id', !empty($p['location_id']) ? (int)$p['location_id'] : null);
        $this->db->bind(':location_name', !empty($p['location_name']) ? trim((string)$p['location_name']) : null);
        $this->db->bind(':qty_before', isset($p['qty_before']) ? (int)$p['qty_before'] : null);
        $this->db->bind(':qty_change', isset($p['qty_change']) ? (int)$p['qty_change'] : null);
        $this->db->bind(':qty_after', isset($p['qty_after']) ? (int)$p['qty_after'] : null);
        $this->db->bind(':note', !empty($p['note']) ? trim((string)$p['note']) : null);

        return $this->db->execute();
    }

    /**
     * جلب الإجراءات حسب صلاحية المستخدم والفلاتر
     */
    public function getFilteredActions(array $filters, string $role, int $currentUserId, array $allowedLocationIds = []): array
    {
        $where  = ["1=1"];
        $params = [];

        $normRole = mb_strtolower(trim($role));

        // تطبيق الصلاحيات المدرجة
        if (in_array($normRole, ['super_admin', 'superadmin'], true)) {
            // السوبر أدمن يشوف كل شي في الموقع
        } elseif ($normRole === 'manager') {
            // المدير يشوف حركاته + حركات المواقع التابعة له (أو الكل لو ما تحددت له مواقع)
            if (!empty($allowedLocationIds)) {
                $inList = implode(',', array_map('intval', $allowedLocationIds));
                $where[] = "(user_id = :cur_uid OR location_id IN ({$inList}))";
                $params[':cur_uid'] = $currentUserId;
            }
        } else {
            // الموظف / الفني يشوف حركاته الشخصية فقط
            $where[] = "user_id = :cur_uid";
            $params[':cur_uid'] = $currentUserId;
        }

        // الفلاتر الاختيارية من الواجهة
        if (!empty($filters['module'])) {
            $where[] = "module = :module";
            $params[':module'] = $filters['module'];
        }
        if (!empty($filters['action_type'])) {
            $where[] = "action_type = :action_type";
            $params[':action_type'] = $filters['action_type'];
        }
        if (!empty($filters['user_id']) && in_array($normRole, ['super_admin', 'superadmin', 'manager'], true)) {
            $where[] = "user_id = :f_uid";
            $params[':f_uid'] = (int)$filters['user_id'];
        }
        if (!empty($filters['date_from'])) {
            $where[] = "DATE(created_at) >= :date_from";
            $params[':date_from'] = $filters['date_from'];
        }
        if (!empty($filters['date_to'])) {
            $where[] = "DATE(created_at) <= :date_to";
            $params[':date_to'] = $filters['date_to'];
        }
        if (!empty($filters['q'])) {
            $where[] = "(item_name LIKE :q1 OR note LIKE :q2 OR user_name LIKE :q3 OR location_name LIKE :q4)";
            $kw = '%' . $filters['q'] . '%';
            $params[':q1'] = $kw;
            $params[':q2'] = $kw;
            $params[':q3'] = $kw;
            $params[':q4'] = $kw;
        }

        $sql = "SELECT * FROM system_actions
                WHERE " . implode(' AND ', $where) . "
                ORDER BY id DESC
                LIMIT 300";

        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getUsersForFilter(): array
    {
        try {
            $this->db->query("SELECT DISTINCT user_id, user_name FROM system_actions WHERE user_id > 0 ORDER BY user_name ASC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}