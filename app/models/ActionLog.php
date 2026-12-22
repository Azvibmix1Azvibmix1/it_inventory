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
        // فحص المخطط (CREATE/SHOW/INFORMATION_SCHEMA) بكل طلب ثقيل على
        // الاستضافة المشتركة: بعد نجاحه مرة، تخطاه ساعة داخل الجلسة.
        // الفشل ما ينحفظ نجاحاً، والجلسة الجديدة تعيد الفحص كامل.
        if (session_status() === PHP_SESSION_ACTIVE
            && (time() - (int)($_SESSION['_actionlog_schema_checked'] ?? 0)) < 3600) {
            return;
        }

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
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
            $this->db->execute();

            $this->db->query("SHOW COLUMNS FROM `system_actions`");
            $cols = array_map(
                fn($c) => is_object($c) ? $c->Field : ($c['Field'] ?? ''),
                $this->db->resultSet() ?: []
            );

            // إكمال أي أعمدة ناقصة لو الجدول موجود من نسخة قديمة ببنية مختلفة
            $wanted = [
                'module' => "VARCHAR(50) NOT NULL DEFAULT 'system'",
                'action_type' => "VARCHAR(50) NOT NULL DEFAULT 'update'",
                'item_id' => 'INT NULL',
                'item_name' => 'VARCHAR(255) NULL',
                'qty_before' => 'INT NULL',
                'qty_after' => 'INT NULL',
                'qty_delta' => 'INT NULL',
                'location_id' => 'INT NULL',
                'location_name' => 'VARCHAR(190) NULL',
                'user_id' => 'INT NULL',
                'user_name' => 'VARCHAR(190) NULL',
                'note' => 'TEXT NULL',
                'before_data' => 'LONGTEXT NULL',
                'after_data' => 'LONGTEXT NULL',
                'created_at' => 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP',
            ];
            foreach ($wanted as $col => $def) {
                if (!in_array($col, $cols, true)) {
                    $this->db->query("ALTER TABLE `system_actions` ADD COLUMN `{$col}` {$def}");
                    $this->db->execute();
                }
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_actionlog_schema_checked'] = time();
            }
        } catch (Throwable $e) {
            error_log('[ActionLog::ensureTable] ' . $e->getMessage());
        }
    }

    public static function record(array $data): bool
    {
        try {
            $inst  = new self();
            $uid   = $data['user_id'] ?? (!empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null);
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
            error_log('[ActionLog::record] ' . $e->getMessage());
            return false;
        }
    }

    public static function log(array $data): bool
    {
        return self::record($data);
    }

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

            $strOld = trim((string)($oldArr[$key] ?? ''));
            $strNew = trim((string)($newData[$key] ?? ''));

            if ($strOld === $strNew) {
                continue;
            }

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
            return false;
        }

        $meta['note']        = $meta['note'] ?? implode(' | ', $summary);
        $meta['before_data'] = $beforeDiff;
        $meta['after_data']  = $afterDiff;

        return self::record($meta);
    }

    /**
     * حركات عنصر واحد (مثل بلاغ) بترتيبها الزمني، لسجل النشاط الموحد
     * بصفحة العنصر. الحسم بمن يشوف وش عند الكنترولر، مو هنا.
     */
    public function getForItem(string $module, int $itemId, int $limit = 200): array
    {
        if ($module === '' || $itemId <= 0) return [];
        try {
            $this->db->query("SELECT id, module, action_type, item_id, item_name,
                                     user_id, user_name, note, before_data, after_data, created_at
                              FROM system_actions
                              WHERE module = :mod AND item_id = :iid
                              ORDER BY created_at ASC, id ASC
                              LIMIT :limit");
            $this->db->bind(':mod', $module);
            $this->db->bind(':iid', $itemId);
            $this->db->bind(':limit', max(1, min(500, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[ActionLog::getForItem] ' . $e->getMessage());
            return [];
        }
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
            if (!empty($filters['user_id'])) {
                $sql .= " AND user_id = :uid";
                $params[':uid'] = (int)$filters['user_id'];
            }
            if (!empty($filters['location_ids']) && is_array($filters['location_ids'])) {
                $cleanLocs = array_values(array_unique(array_filter(
                    array_map('intval', $filters['location_ids']), fn($v) => $v > 0)));
                $ownUid = (int)($filters['own_user_id'] ?? 0);
                if ($cleanLocs !== []) {
                    $placeholders = [];
                    foreach ($cleanLocs as $i => $lid) {
                        $placeholders[] = ':loc_' . $i;
                        $params[':loc_' . $i] = $lid;
                    }
                    $inList = implode(',', $placeholders);
                    if ($ownUid > 0) {
                        $sql .= " AND (location_id IN ({$inList}) OR user_id = :own_uid)";
                        $params[':own_uid'] = $ownUid;
                    } else {
                        $sql .= " AND location_id IN ({$inList})";
                    }
                } elseif ($ownUid > 0) {
                    // مواقع غير صالحة كلها: يبقى نطاقه الشخصي فقط مثل قبل
                    $sql .= " AND user_id = :own_uid";
                    $params[':own_uid'] = $ownUid;
                } else {
                    $sql .= " AND 1=0";
                }
            }
            if (!empty($filters['q'])) {
                $sql .= " AND (item_name LIKE :q1 OR note LIKE :q2 OR user_name LIKE :q3 OR location_name LIKE :q4)";
                $kw = Database::likeContains((string)$filters['q']);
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

            $sql .= " ORDER BY id DESC LIMIT :limit";
            $params[':limit'] = max(1, min(500, $limit));

            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[ActionLog::getFiltered] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * توافق كامل مع استدعاء ActionsController::index($filters, $role, $userId)
     */
    public function getFilteredActions($filters = [], $roleOrLimit = '', int $userId = 0): array
    {
        $limit = 150;
        $role  = '';
        if (is_array($filters) && isset($filters['limit'])) {
            $limit = max(1, min(500, (int)$filters['limit']));
            unset($filters['limit']);
        }

        if (is_int($roleOrLimit)) {
            $limit = $roleOrLimit;
        } elseif (is_string($roleOrLimit)) {
            $role = trim($roleOrLimit);
        }

        if (!is_array($filters)) {
            $filters = [
                'module'      => (string)$filters,
                'action_type' => $role,
            ];
            $role = '';
        }

        if (empty($filters['action_type']) && !empty($filters['action'])) {
            $filters['action_type'] = $filters['action'];
        }
        if (empty($filters['q']) && !empty($filters['search'])) {
            $filters['q'] = $filters['search'];
        }
        if (empty($filters['date_from']) && !empty($filters['from'])) {
            $filters['date_from'] = $filters['from'];
        }
        if (empty($filters['date_to']) && !empty($filters['to'])) {
            $filters['date_to'] = $filters['to'];
        }

        // تقييد السجلات حسب نطاق الدور إذا لم يكن مشرفاً عاماً أو مديراً أو مدققاً
        if ($role !== '') {
            $normRole = class_exists('RolePermission')
                ? RolePermission::normalizeRoleSlug($role)
                : mb_strtolower($role);

            if (!in_array($normRole, ['superadmin', 'super_admin', 'manager', 'auditor'], true)) {
                if (function_exists('getAllowedLocationIds')) {
                    $allowedLocs = getAllowedLocationIds();
                    if (is_array($allowedLocs)) {
                        if (empty($allowedLocs) && $userId > 0) {
                            $filters['user_id'] = $userId;
                        } elseif (!empty($allowedLocs)) {
                            $filters['location_ids'] = $allowedLocs;
                            $filters['own_user_id']  = $userId;
                        }
                    }
                } elseif ($userId > 0) {
                    $filters['user_id'] = $userId;
                }
            }
        }

        return $this->getFiltered($filters, $limit);
    }
    /**
     * جلب قائمة المستخدمين لفلتر صفحة الإجراءات (متوافق مع id/name و user_id/user_name)
     */
    public function getUsersForFilter($role = '', int $userId = 0): array
    {
        try {
            $this->db->query("SELECT DISTINCT
                                user_id AS id,
                                COALESCE(NULLIF(TRIM(user_name), ''), CONCAT('موظف #', user_id)) AS name,
                                user_id,
                                COALESCE(NULLIF(TRIM(user_name), ''), CONCAT('موظف #', user_id)) AS user_name
                              FROM system_actions
                              WHERE user_id IS NOT NULL AND user_id > 0
                              ORDER BY name ASC");
            $rows = $this->db->resultSet() ?: [];

            if (empty($rows)) {
                $this->db->query("SELECT id, name, id AS user_id, name AS user_name FROM users ORDER BY name ASC");
                $rows = $this->db->resultSet() ?: [];
            }

            return $rows;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * دوال مساعدة إضافية للفلاتر في حال استدعائها من الكنترولر
     */
    public function getModulesForFilter(): array
    {
        try {
            $this->db->query("SELECT DISTINCT module FROM system_actions WHERE module IS NOT NULL AND module != '' ORDER BY module ASC");
            return array_map(fn($r) => (string)$r->module, $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getActionTypesForFilter(): array
    {
        try {
            $this->db->query("SELECT DISTINCT action_type FROM system_actions WHERE action_type IS NOT NULL AND action_type != '' ORDER BY action_type ASC");
            return array_map(fn($r) => (string)$r->action_type, $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }
}