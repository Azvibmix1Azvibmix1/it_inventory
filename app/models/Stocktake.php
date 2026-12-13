<?php

class Stocktake
{
    private $db;

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTables();
    }

    public function ensureTables(): void
    {
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `stocktake_sessions` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `title` VARCHAR(190) NOT NULL,
                `location_id` INT NULL,
                `status` VARCHAR(30) NOT NULL DEFAULT 'active',
                `created_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `completed_at` DATETIME NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `stocktake_items` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `session_id` INT NOT NULL,
                `asset_id` INT NOT NULL,
                `asset_tag` VARCHAR(100) NULL,
                `is_misplaced` TINYINT(1) NOT NULL DEFAULT 0,
                `scanned_by` INT NULL,
                `scanned_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uniq_session_asset` (`session_id`, `asset_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
        } catch (Throwable $e) {}
    }

    public function createSession(string $title, ?int $locationId, ?int $userId): int
    {
        $this->db->query("INSERT INTO stocktake_sessions (title, location_id, status, created_by)
                          VALUES (:title, :loc, 'active', :uid)");
        $this->db->bind(':title', $title);
        $this->db->bind(':loc', ($locationId && $locationId > 0) ? $locationId : null);
        $this->db->bind(':uid', ($userId && $userId > 0) ? $userId : null);
        $this->db->execute();

        if (method_exists($this->db, 'lastInsertId')) {
            return (int)$this->db->lastInsertId();
        }
        $this->db->query("SELECT LAST_INSERT_ID() AS id");
        $row = $this->db->single();
        return (int)($row->id ?? 0);
    }

    public function getSessions(): array
    {
        try {
            $this->db->query("SELECT s.*,
                                     l.name_ar AS location_name,
                                     u.name AS creator_name,
                                     (SELECT COUNT(*) FROM stocktake_items si WHERE si.session_id = s.id) AS scanned_count
                              FROM stocktake_sessions s
                              LEFT JOIN locations l ON s.location_id = l.id
                              LEFT JOIN users u ON s.created_by = u.id
                              ORDER BY s.id DESC
                              LIMIT 50");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getSessionById(int $id)
    {
        $this->db->query("SELECT s.*,
                                 l.name_ar AS location_name,
                                 u.name AS creator_name
                          FROM stocktake_sessions s
                          LEFT JOIN locations l ON s.location_id = l.id
                          LEFT JOIN users u ON s.created_by = u.id
                          WHERE s.id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    /**
     * معالجة مسح رمز QR أو باركود أو رابط جهاز
     */
    public function scanCode(int $sessionId, string $rawCode, ?int $userId): array
    {
        $session = $this->getSessionById($sessionId);
        if (!$session) {
            return ['ok' => false, 'type' => 'error', 'message' => (function_exists('t') ? t('msg_stocktake_not_found') : 'جلسة الجرد غير موجودة')];
        }
        if (($session->status ?? '') !== 'active') {
            return ['ok' => false, 'type' => 'error', 'message' => (function_exists('t') ? t('msg_stocktake_session_closed') : 'هذه الجلسة مغلقة ومعتمدة مسبقاً')];
        }

        $code = trim($rawCode);
        if ($code === '') {
            return ['ok' => false, 'type' => 'error', 'message' => (function_exists('t') ? t('msg_stocktake_code_empty') : 'الرمز الممسوح فارغ')];
        }

        // 1) استخراج ID إذا كان الرمز عبارة عن رابط QR من ملصقات النظام (?page=assets/show&id=15)
        $assetIdFromUrl = 0;
        if (str_contains($code, 'id=')) {
            $queryStr = parse_url($code, PHP_URL_QUERY);
            if ($queryStr) {
                parse_str($queryStr, $params);
                $assetIdFromUrl = (int)($params['id'] ?? 0);
            }
        }

        // 2) البحث عن الجهاز في جدول assets
        if ($assetIdFromUrl > 0) {
            $this->db->query("SELECT a.*, l.name_ar AS location_name
                              FROM assets a
                              LEFT JOIN locations l ON a.location_id = l.id
                              WHERE a.id = :aid LIMIT 1");
            $this->db->bind(':aid', $assetIdFromUrl);
        } else {
            $this->db->query("SELECT a.*, l.name_ar AS location_name
                              FROM assets a
                              LEFT JOIN locations l ON a.location_id = l.id
                              WHERE a.asset_tag = :c1 OR a.serial_no = :c2
                              LIMIT 1");
            $this->db->bind(':c1', $code);
            $this->db->bind(':c2', $code);
        }

        $asset = $this->db->single();
        if (!$asset) {
            return [
                'ok'      => false,
                'type'    => 'error',
                'message' => (function_exists('t') ? t('msg_stocktake_device_not_found_code', ['code' => $code]) : 'لم يتم العثور على أي جهاز مطابق للرمز: ' . $code),
            ];
        }

        $assetId    = (int)$asset->id;
        $assetName  = trim(($asset->brand ?? '') . ' ' . ($asset->model ?? '')) ?: ($asset->type ?? (function_exists('t') ? t('msg_stocktake_device') : 'جهاز'));
        $assetTag   = (string)($asset->asset_tag ?? '');
        $assetLocId = (int)($asset->location_id ?? 0);
        $sessLocId  = (int)($session->location_id ?? 0);

        // هل الجهاز مسجل في موقع مختلف عن موقع الجلسة؟
        $isMisplaced = ($sessLocId > 0 && $assetLocId !== $sessLocId) ? 1 : 0;

        // 3) التأكد هل تم مسح الجهاز مسبقاً في نفس الجلسة
        $this->db->query("SELECT id FROM stocktake_items WHERE session_id = :sid AND asset_id = :aid LIMIT 1");
        $this->db->bind(':sid', $sessionId);
        $this->db->bind(':aid', $assetId);
        if ($this->db->single()) {
            return [
                'ok'      => true,
                'type'    => 'duplicate',
                'message' => (function_exists('t') ? t('msg_stocktake_already_scanned', ['name' => $assetName, 'tag' => $assetTag]) : "تم مسح هذا الجهاز مسبقاً: {$assetName} [{$assetTag}]"),
                'asset'   => [
                    'id'            => $assetId,
                    'name'          => $assetName,
                    'tag'           => $assetTag,
                    'serial'        => (string)($asset->serial_no ?? '-'),
                    'location_name' => (string)($asset->location_name ?? (function_exists('t') ? t('msg_stocktake_unspecified') : 'غير محدد')),
                    'is_misplaced'  => $isMisplaced,
                ],
            ];
        }

        // 4) تسجيل الجهاز في الجلسة
        $this->db->query("INSERT INTO stocktake_items (session_id, asset_id, asset_tag, is_misplaced, scanned_by)
                          VALUES (:sid, :aid, :tag, :mis, :uid)");
        $this->db->bind(':sid', $sessionId);
        $this->db->bind(':aid', $assetId);
        $this->db->bind(':tag', $assetTag);
        $this->db->bind(':mis', $isMisplaced);
        $this->db->bind(':uid', ($userId && $userId > 0) ? $userId : null);
        $this->db->execute();

        $msg = $isMisplaced
            ? (function_exists('t') ? t('msg_stocktake_scanned_wrong_location', ['location' => ($asset->location_name ?? t('msg_stocktake_unspecified'))]) : "تم المسح ⚠️ (تنبيه: الجهاز مسجل في موقع آخر: " . ($asset->location_name ?? 'غير محدد') . ")")
            : (function_exists('t') ? t('msg_stocktake_scanned_ok', ['name' => $assetName]) : "تم تسجيل الجهاز بنجاح: {$assetName}");

        return [
            'ok'      => true,
            'type'    => $isMisplaced ? 'warning' : 'success',
            'message' => $msg,
            'asset'   => [
                'id'            => $assetId,
                'name'          => $assetName,
                'tag'           => $assetTag,
                'serial'        => (string)($asset->serial_no ?? '-'),
                'location_name' => (string)($asset->location_name ?? (function_exists('t') ? t('msg_stocktake_unspecified') : 'غير محدد')),
                'is_misplaced'  => $isMisplaced,
            ],
        ];
    }

    public function getSessionSummary(int $sessionId): array
    {
        $session = $this->getSessionById($sessionId);
        if (!$session) {
            return ['scanned' => [], 'missing' => [], 'expected_count' => 0];
        }

        // الأجهزة التي تم مسحها
        $this->db->query("SELECT si.*, a.brand, a.model, a.type, a.serial_no, a.status,
                                 l.name_ar AS location_name, u.name AS scanner_name
                          FROM stocktake_items si
                          JOIN assets a ON si.asset_id = a.id
                          LEFT JOIN locations l ON a.location_id = l.id
                          LEFT JOIN users u ON si.scanned_by = u.id
                          WHERE si.session_id = :sid
                          ORDER BY si.id DESC");
        $this->db->bind(':sid', $sessionId);
        $scanned = $this->db->resultSet() ?: [];

        $scannedIds = array_map(fn($r) => (int)$r->asset_id, $scanned);

        // الأجهزة المتوقعة في هذا الموقع (الأجهزة الموجودة بالنظام ولم تُمسح بعد)
        $locId   = (int)($session->location_id ?? 0);
        $missing = [];
        if ($locId > 0) {
            $this->db->query("SELECT a.id, a.asset_tag, a.brand, a.model, a.type, a.serial_no, a.status
                              FROM assets a
                              WHERE a.location_id = :loc
                                AND LOWER(COALESCE(a.status, '')) NOT IN ('retired', 'مكهن')
                              ORDER BY a.id ASC");
            $this->db->bind(':loc', $locId);
        } else {
            $this->db->query("SELECT a.id, a.asset_tag, a.brand, a.model, a.type, a.serial_no, a.status, l.name_ar AS location_name
                              FROM assets a
                              LEFT JOIN locations l ON a.location_id = l.id
                              WHERE LOWER(COALESCE(a.status, '')) NOT IN ('retired', 'مكهن')
                              ORDER BY a.id ASC");
        }

        $allExpected = $this->db->resultSet() ?: [];
        foreach ($allExpected as $exp) {
            if (!in_array((int)$exp->id, $scannedIds, true)) {
                $missing[] = $exp;
            }
        }

        return [
            'scanned'        => $scanned,
            'missing'        => $missing,
            'expected_count' => count($allExpected),
        ];
    }

    public function completeSession(int $sessionId): bool
    {
        $this->db->query("UPDATE stocktake_sessions
                          SET status = 'completed', completed_at = NOW()
                          WHERE id = :id");
        $this->db->bind(':id', $sessionId);
        return (bool)$this->db->execute();
    }
}