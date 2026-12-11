<?php

class ActionLog
{
    private $db;
    private static bool $schemaChecked = false;

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTable();
    }

    public function ensureTable(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;

        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `system_actions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `module` VARCHAR(50) NOT NULL,
                `action_type` VARCHAR(50) NOT NULL,
                `item_id` INT NULL,
                `item_name` VARCHAR(255) NULL,
                `qty_before` INT NULL,
                `qty_after` INT NULL,
                `qty_delta` INT NULL,
                `location_id` INT NULL,
                `location_name` VARCHAR(190) NULL,
                `user_id` INT NULL,
                `user_name` VARCHAR(190) NULL,
                `note` TEXT NULL,
                `before_data` LONGTEXT NULL,
                `after_data` LONGTEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            // ترقية الجدول الحالي بإضافة أعمدة قبل/بعد إن لم تكن موجودة
            $this->db->query("SHOW COLUMNS FROM `system_actions`");
            $cols = array_map(
                fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''),
                $this->db->resultSet() ?: []
            );

            if (!in_array('before_data', $cols, true)) {
                $this->db->query("ALTER TABLE `system_actions` ADD COLUMN `before_data` LONGTEXT NULL AFTER `note`");
                $this->db->execute();
            }
            if (!in_array('after_data', $cols, true)) {
                $this->db->query("ALTER TABLE `system_actions` ADD COLUMN `after_data` LONGTEXT NULL AFTER `before_data`");
                $this->db->execute();
            }
        } catch (Throwable $e) {}
    }

    /**
     * تسجيل حركة عامة في سجل التدقيق
     */
    public static function record(array $data): bool
    {
        try {
            $inst = new self();
            $uid  = $data['user_id'] ?? (!empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
            $uName = $data['user_name'] ?? ($_SESSION['user_name'] ?? ($_SESSION['name'] ?? 'النظام'));

            $beforeJson = null;
            if (!empty($data['before_data'])) {
                $beforeJson = is_string($data['before_data'])
                    ? $data['before_data']
                    : json_encode($data['before_data'], JSON_UNESCAPED_UNICODE);
            }

            $afterJson = null;
            if (!empty($data['after_data'])) {
                $afterJson = is_string($data['after_data'])
                    ? $data['after_data']
                    : json_encode($data['after_data'], JSON_UNESCAPED_UNICODE);
            }

            $inst->db->query("INSERT INTO system_actions
                (module, action_type, item_id, item_name, qty_before, qty_after, qty_delta,
                 location_id, location_name, user_id, user_name, note, before_data, after_data)
                VALUES
                (:mod, :act, :iid, :iname, :qb, :qa, :qd, :lid, :lname, :uid, :uname, :note, :bdata, :adata)");

            $inst->db->bind(':mod', (string)($data['module'] ?? 'system'));
            $inst->db->bind(':act', (string)($data['action_type'] ?? 'update'));
            $inst->db->bind(':iid', isset($data['item_id']) ? (int)$data['item_id'] : null);
            $inst->db->bind(':iname', $data['item_name'] ?? null);
            $inst->db->bind(':qb', isset($data['qty_before']) ? (int)$data['qty_before'] : null);
            $inst->db->bind(':qa', isset($data['qty_after']) ? (int)$data['qty_after'] : null);
            $inst->db->bind(':qd', isset($data['qty_delta']) ? (int)$data['qty_delta'] : null);
            $inst->db->bind(':lid', isset($data['location_id']) ? (int)$data['location_id'] : null);
            $inst->db->bind(':lname', $data['location_name'] ?? null);
            $inst->db->bind(':uid', $uid);
            $inst->db->bind(':uname', (string)$uName);
            $inst->db->bind(':note', $data['note'] ?? null);
            $inst->db->bind(':bdata', $beforeJson);
            $inst->db->bind(':adata', $afterJson);

            return (bool)$inst->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * مقارنة تلقائية وتسجيل التعديلات بنظام (قبل / بعد)
     *
     * @param array        $meta        ['module', 'action_type', 'item_id', 'item_name', 'location_id', 'location_name']
     * @param object|array $oldRecord   السجل القديم من قاعدة البيانات قبل التحديث
     * @param array        $newData     البيانات الجديدة بعد التحديث
     * @param array        $fieldLabels خريطة أسماء الحقول بالعربي ['status' => 'الحالة', ...]
     * @param array        $valueMaps   اختياري: تحويل الأرقام لأسماء ['location_id' => [1 => 'معمل 1']]
     */
    public static function recordDiff(
        array $meta,
        $oldRecord,
        array $newData,
        array $fieldLabels,
        array $valueMaps = []
    ): bool {
        $oldArr = is_object($oldRecord) ? get_object_vars($oldRecord) : (array)$oldRecord;

        $beforeDiff = [];
        $afterDiff  = [];
        $summary    = [];

        foreach ($fieldLabels as $key => $label) {
            if (!array_key_exists($key, $newData)) {
                continue;
            }

            $rawOld = $oldArr[$key] ?? '';
            $rawNew = $newData[$key] ?? '';

            $strOld = trim((string)$rawOld);
            $strNew = trim((string)$rawNew);

            if ($strOld === $strNew) {
                continue; // لم يتغير هذا الحقل
            }

            // استبدال المعرفات بأسماء مقروءة إن وُجدت
            if (isset($valueMaps[$key])) {
                $dispOld = $valueMaps[$key][$strOld] ?? ($valueMaps[$key][(int)$strOld] ?? ($strOld !== '' ? $strOld : 'فارغ'));
                $dispNew = $valueMaps[$key][$strNew] ?? ($valueMaps[$key][(int)$strNew] ?? ($strNew !== '' ? $strNew : 'فارغ'));
            } else {
                $dispOld = $strOld !== '' ? $strOld : 'فارغ';
                $dispNew = $strNew !== '' ? $strNew : 'فارغ';
            }

            $beforeDiff[$label] = $dispOld;
            $afterDiff[$label]  = $dispNew;
            $summary[]          = "{$label}: ({$dispOld}) ➔ ({$dispNew})";
        }

        if (empty($beforeDiff)) {
            return false; // ما صار أي تغيير فعلي يستدعي التسجيل
        }

        $meta['note']        = $meta['note'] ?? implode(' | ', $summary);
        $meta['before_data'] = $beforeDiff;
        $meta['after_data']  = $afterDiff;

        return self::record($meta);
    }

    public function getFiltered(array $filters = [], int $limit = 150): array
    {
        try {
            $sql = "SELECT * FROM system_actions WHERE 1=1";
            $params = [];

            if (!empty($filters['module'])) {
                $sql .= " AND module = :mod";
                $params[':mod'] = $filters['module'];
            }
            if (!empty($filters['action_type'])) {
                $sql .= " AND action_type = :act";
                $params[':act'] = $filters['action_type'];
            }
            if (!empty($filters['q'])) {
                $sql .= " AND (item_name LIKE :q1 OR note LIKE :q2 OR user_name LIKE :q3 OR location_name LIKE :q4)";
                $kw = '%' . $filters['q'] . '%';
                $params[':q1'] = $kw;
                $params[':q2'] = $kw;
                $params[':q3'] = $kw;
                $params[':q4'] = $kw;
            }
            if (!empty($filters['date_from'])) {
                $sql .= " AND DATE(created_at) >= :df";
                $params[':df'] = $filters['date_from'];
            }
            if (!empty($filters['date_to'])) {
                $sql .= " AND DATE(created_at) <= :dt";
                $params[':dt'] = $filters['date_to'];
            }

            $sql .= " ORDER BY id DESC LIMIT " . max(1, min(500, $limit));

            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}