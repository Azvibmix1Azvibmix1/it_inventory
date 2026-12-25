<?php

/**
 * طلبات اعتماد نقل العهدة من المدير المباشر لصاحب العهدة الحالي.
 * النقل نفسه لا يُنفَّذ إلا بعد الاعتماد؛ الجدول يُنشأ تلقائياً
 * مثل بقية جداول المزايا، فلا حاجة لSQL يدوي.
 */
class CustodyTransfer
{
    private $db;
    private bool $ready = false;
    private static bool $readyStatic = false;

    public function __construct()
    {
        $this->db = new Database();
    }

    public function ensureTable(): bool
    {
        if ($this->ready || self::$readyStatic) {
            $this->ready = true;
            return true;
        }
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `custody_transfers` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `asset_id` INT UNSIGNED NOT NULL,
                `from_user_id` INT UNSIGNED NOT NULL,
                `to_user_id` INT UNSIGNED NULL,
                `manager_id` INT UNSIGNED NOT NULL,
                `requested_by` INT UNSIGNED NULL,
                `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
                `decision_reason` VARCHAR(500) NOT NULL DEFAULT '',
                `decided_by` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `decided_at` DATETIME NULL,
                PRIMARY KEY (`id`),
                KEY `idx_custody_pending_manager` (`status`, `manager_id`),
                KEY `idx_custody_pending_asset` (`status`, `asset_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->execute();
            $this->ready = true;
            self::$readyStatic = true;
            return true;
        } catch (Throwable $e) {
            error_log('[CustodyTransfer ensureTable] ' . $e->getMessage());
            return false;
        }
    }

    /** الطلب المعلّق لجهاز (واحد كحد أقصى يفرضه المنطق، لا القاعدة). */
    public function pendingForAsset(int $assetId)
    {
        if (!$this->ensureTable()) return null;
        try {
            $this->db->query("SELECT * FROM custody_transfers
                              WHERE asset_id = :asset AND status = 'pending'
                              ORDER BY id DESC LIMIT 1");
            $this->db->bind(':asset', $assetId);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    public function getById(int $id)
    {
        if (!$this->ensureTable()) return null;
        try {
            $this->db->query('SELECT * FROM custody_transfers WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** إنشاء طلب؛ يرجع رقمه أو صفراً عند وجود معلّق أو فشل. */
    public function createPending(int $assetId, int $fromUserId, ?int $toUserId,
                                  int $managerId, int $requestedBy): int
    {
        if (!$this->ensureTable() || $this->pendingForAsset($assetId)) {
            return 0;
        }
        try {
            $this->db->query("INSERT INTO custody_transfers
                (asset_id, from_user_id, to_user_id, manager_id, requested_by, status)
                VALUES (:asset, :from_user, :to_user, :manager, :requested_by, 'pending')");
            $this->db->bind(':asset', $assetId);
            $this->db->bind(':from_user', $fromUserId);
            $this->db->bind(':to_user', $toUserId !== null && $toUserId > 0 ? $toUserId : null);
            $this->db->bind(':manager', $managerId);
            $this->db->bind(':requested_by', $requestedBy > 0 ? $requestedBy : null);
            $this->db->execute();
            $this->db->query('SELECT LAST_INSERT_ID() AS id');
            $row = $this->db->single();
            return (int)($row->id ?? 0);
        } catch (Throwable $e) {
            error_log('[CustodyTransfer createPending] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * طلبات بانتظار قرار مدير، مع اسم الجهاز والطرفين فقط
     * (أقل بيانات لازمة للقرار).
     */
    public function pendingForManager(int $managerId, int $limit = 50): array
    {
        if (!$this->ensureTable()) return [];
        try {
            $this->db->query("SELECT ct.*,
                    a.asset_tag, a.brand, a.model, a.type AS asset_type,
                    fu.name AS from_name, tu.name AS to_name,
                    ru.name AS requested_by_name
                FROM custody_transfers ct
                JOIN assets a ON a.id = ct.asset_id
                LEFT JOIN users fu ON fu.id = ct.from_user_id
                LEFT JOIN users tu ON tu.id = ct.to_user_id
                LEFT JOIN users ru ON ru.id = ct.requested_by
                WHERE ct.status = 'pending' AND ct.manager_id = :manager
                ORDER BY ct.created_at ASC, ct.id ASC
                LIMIT :limit");
            $this->db->bind(':manager', $managerId);
            $this->db->bind(':limit', max(1, min(200, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** كل الطلبات المعلّقة (للمشرف العام حتى لا يعلق طلب بلا مدير صالح). */
    public function pendingAll(int $limit = 50): array
    {
        if (!$this->ensureTable()) return [];
        try {
            $this->db->query("SELECT ct.*,
                    a.asset_tag, a.brand, a.model, a.type AS asset_type,
                    fu.name AS from_name, tu.name AS to_name,
                    ru.name AS requested_by_name
                FROM custody_transfers ct
                JOIN assets a ON a.id = ct.asset_id
                LEFT JOIN users fu ON fu.id = ct.from_user_id
                LEFT JOIN users tu ON tu.id = ct.to_user_id
                LEFT JOIN users ru ON ru.id = ct.requested_by
                WHERE ct.status = 'pending'
                ORDER BY ct.created_at ASC, ct.id ASC
                LIMIT :limit");
            $this->db->bind(':limit', max(1, min(200, $limit)));
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** نقل الطلب لمدير جديد إذا تغيّر مدير صاحب العهدة بعد الطلب. */
    public function reassignManager(int $id, int $managerId): bool
    {
        if (!$this->ensureTable()) return false;
        try {
            $this->db->query("UPDATE custody_transfers SET manager_id = :manager
                              WHERE id = :id AND status = 'pending'");
            $this->db->bind(':manager', $managerId);
            $this->db->bind(':id', $id);
            $this->db->execute();
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * حسم الطلب ذرياً بشرط بقائه معلّقاً وبقاء الجهاز بعهدة
     * صاحبه الأصلي؛ الاعتماد ينقل العهدة بنفس المعاملة.
     * يرجع: approved|rejected|cancelled|stale|failed
     */
    public function decide(int $id, bool $approve, string $reason, int $decidedBy): string
    {
        if (!$this->ensureTable()) return 'failed';
        $request = $this->getById($id);
        if (!$request || (string)$request->status !== 'pending') {
            return 'stale';
        }
        try {
            $this->db->beginTransaction();
            if ($approve) {
                $this->db->query("UPDATE assets SET assigned_to = :to_user
                                  WHERE id = :asset AND assigned_to = :from_user");
                $toUserId = (int)($request->to_user_id ?? 0);
                $this->db->bind(':to_user', $toUserId > 0 ? $toUserId : null);
                $this->db->bind(':asset', (int)$request->asset_id);
                $this->db->bind(':from_user', (int)$request->from_user_id);
                $this->db->execute();
                if ($this->db->rowCount() < 1) {
                    $this->db->rollBack();
                    $this->markCancelled($id, $decidedBy);
                    return 'stale';
                }
            }
            $this->db->query("UPDATE custody_transfers
                              SET status = :status, decision_reason = :reason,
                                  decided_by = :decided_by, decided_at = NOW()
                              WHERE id = :id AND status = 'pending'");
            $this->db->bind(':status', $approve ? 'approved' : 'rejected');
            $this->db->bind(':reason', mb_substr(trim($reason), 0, 500));
            $this->db->bind(':decided_by', $decidedBy > 0 ? $decidedBy : null);
            $this->db->bind(':id', $id);
            $this->db->execute();
            if ($this->db->rowCount() < 1) {
                $this->db->rollBack();
                return 'stale';
            }
            $this->db->commit();
            return $approve ? 'approved' : 'rejected';
        } catch (Throwable $e) {
            try { $this->db->rollBack(); } catch (Throwable $e2) {}
            error_log('[CustodyTransfer decide] ' . $e->getMessage());
            return 'failed';
        }
    }

    public function markCancelled(int $id, int $byUserId): bool
    {
        if (!$this->ensureTable()) return false;
        try {
            $this->db->query("UPDATE custody_transfers
                              SET status = 'cancelled', decided_by = :by_user,
                                  decided_at = NOW()
                              WHERE id = :id AND status = 'pending'");
            $this->db->bind(':by_user', $byUserId > 0 ? $byUserId : null);
            $this->db->bind(':id', $id);
            $this->db->execute();
            return $this->db->rowCount() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }
}
