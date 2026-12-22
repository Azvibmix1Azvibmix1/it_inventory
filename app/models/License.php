<?php

class License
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
            $this->db->query("CREATE TABLE IF NOT EXISTS `software_licenses` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(190) NOT NULL,
                `vendor` VARCHAR(120) NULL,
                `license_key` VARCHAR(255) NULL,
                `total_seats` INT NOT NULL DEFAULT 1,
                `purchase_date` DATE NULL,
                `expiry_date` DATE NULL,
                `notes` TEXT NULL,
                `created_by` INT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `license_assignments` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `license_id` INT NOT NULL,
                `asset_id` INT NOT NULL,
                `assigned_by` INT NULL,
                `assigned_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uniq_lic_asset` (`license_id`, `asset_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
        } catch (Throwable $e) {}
    }

    public function getAll(string $q = '', string $status = ''): array
    {
        try {
            $sql = "SELECT l.*,
                           (SELECT COUNT(*) FROM license_assignments la WHERE la.license_id = l.id) AS used_seats,
                           DATEDIFF(l.expiry_date, CURDATE()) AS days_left
                    FROM software_licenses l
                    WHERE 1=1";

            if ($q !== '') {
                $sql .= " AND (l.name LIKE :q1 OR l.vendor LIKE :q2 OR l.license_key LIKE :q3)";
            }

            $sql .= " ORDER BY l.id DESC";

            $this->db->query($sql);
            if ($q !== '') {
                $kw = Database::likeContains($q);
                $this->db->bind(':q1', $kw);
                $this->db->bind(':q2', $kw);
                $this->db->bind(':q3', $kw);
            }

            $rows = $this->db->resultSet() ?: [];

            if ($status !== '') {
                $rows = array_values(array_filter($rows, function ($r) use ($status) {
                    $used  = (int)($r->used_seats ?? 0);
                    $total = (int)($r->total_seats ?? 1);
                    $days  = $r->days_left !== null ? (int)$r->days_left : null;

                    if ($status === 'expired') {
                        return $days !== null && $days < 0;
                    }
                    if ($status === 'soon') {
                        return $days !== null && $days >= 0 && $days <= 30;
                    }
                    if ($status === 'full') {
                        return $used >= $total;
                    }
                    if ($status === 'available') {
                        return $used < $total && ($days === null || $days >= 0);
                    }
                    return true;
                }));
            }

            return $rows;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getById(int $id)
    {
        $this->db->query("SELECT l.*,
                                 (SELECT COUNT(*) FROM license_assignments la WHERE la.license_id = l.id) AS used_seats,
                                 DATEDIFF(l.expiry_date, CURDATE()) AS days_left
                          FROM software_licenses l
                          WHERE l.id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    public function add(array $data): int
    {
        $this->db->query("INSERT INTO software_licenses
                          (name, vendor, license_key, total_seats, purchase_date, expiry_date, notes, created_by)
                          VALUES (:name, :vendor, :lkey, :seats, :pdate, :edate, :notes, :uid)");
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':vendor', $data['vendor'] !== '' ? $data['vendor'] : null);
        $this->db->bind(':lkey', $data['license_key'] !== '' ? $data['license_key'] : null);
        $this->db->bind(':seats', max(1, (int)$data['total_seats']));
        $this->db->bind(':pdate', !empty($data['purchase_date']) ? $data['purchase_date'] : null);
        $this->db->bind(':edate', !empty($data['expiry_date']) ? $data['expiry_date'] : null);
        $this->db->bind(':notes', $data['notes'] !== '' ? $data['notes'] : null);
        $this->db->bind(':uid', !empty($data['created_by']) ? (int)$data['created_by'] : null);
        $this->db->execute();

        if (method_exists($this->db, 'lastInsertId')) {
            return (int)$this->db->lastInsertId();
        }
        $this->db->query("SELECT LAST_INSERT_ID() AS id");
        $row = $this->db->single();
        return (int)($row->id ?? 0);
    }

    public function update(int $id, array $data): bool
    {
        $this->db->query("UPDATE software_licenses
                          SET name = :name,
                              vendor = :vendor,
                              license_key = :lkey,
                              total_seats = :seats,
                              purchase_date = :pdate,
                              expiry_date = :edate,
                              notes = :notes
                          WHERE id = :id");
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':vendor', $data['vendor'] !== '' ? $data['vendor'] : null);
        $this->db->bind(':lkey', $data['license_key'] !== '' ? $data['license_key'] : null);
        $this->db->bind(':seats', max(1, (int)$data['total_seats']));
        $this->db->bind(':pdate', !empty($data['purchase_date']) ? $data['purchase_date'] : null);
        $this->db->bind(':edate', !empty($data['expiry_date']) ? $data['expiry_date'] : null);
        $this->db->bind(':notes', $data['notes'] !== '' ? $data['notes'] : null);
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function delete(int $id): bool
    {
        $this->db->query("DELETE FROM license_assignments WHERE license_id = :lid");
        $this->db->bind(':lid', $id);
        $this->db->execute();

        $this->db->query("DELETE FROM software_licenses WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function getAssignments(int $licenseId): array
    {
        try {
            $this->db->query("SELECT la.id AS assignment_id, la.assigned_at,
                                     a.id AS asset_id, a.asset_tag, a.brand, a.model, a.type, a.serial_no,
                                     loc.name_ar AS location_name,
                                     u.name AS assigned_by_name
                              FROM license_assignments la
                              JOIN assets a ON la.asset_id = a.id
                              LEFT JOIN locations loc ON a.location_id = loc.id
                              LEFT JOIN users u ON la.assigned_by = u.id
                              WHERE la.license_id = :lid
                              ORDER BY la.id DESC");
            $this->db->bind(':lid', $licenseId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getUnassignedAssets(int $licenseId): array
    {
        try {
            $this->db->query("SELECT a.id, a.asset_tag, a.brand, a.model, a.type, a.serial_no,
                                     loc.name_ar AS location_name
                              FROM assets a
                              LEFT JOIN locations loc ON a.location_id = loc.id
                              WHERE LOWER(COALESCE(a.status, '')) NOT IN ('retired', 'مكهن')
                                AND a.id NOT IN (SELECT asset_id FROM license_assignments WHERE license_id = :lid)
                              ORDER BY a.id DESC");
            $this->db->bind(':lid', $licenseId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function assignToAsset(int $licenseId, int $assetId, ?int $userId): array
    {
        $lic = $this->getById($licenseId);
        if (!$lic) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_license_not_found') : 'هذا الترخيص غير موجود')];
        }

        $used  = (int)($lic->used_seats ?? 0);
        $total = (int)($lic->total_seats ?? 1);
        if ($used >= $total) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_license_seats_full', ['used' => $used, 'total' => $total]) : "جميع مقاعد الترخيص مستخدمة ({$used}/{$total})، يرجى تحرير مقعد من جهاز آخر أولاً")];
        }

        $this->db->query("SELECT id FROM license_assignments WHERE license_id = :lid AND asset_id = :aid LIMIT 1");
        $this->db->bind(':lid', $licenseId);
        $this->db->bind(':aid', $assetId);
        if ($this->db->single()) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_license_device_already_linked') : 'هذا الجهاز مرتبط بالترخيص نفسه سابقاً')];
        }

        $this->db->query("INSERT INTO license_assignments (license_id, asset_id, assigned_by)
                          VALUES (:lid, :aid, :uid)");
        $this->db->bind(':lid', $licenseId);
        $this->db->bind(':aid', $assetId);
        $this->db->bind(':uid', ($userId && $userId > 0) ? $userId : null);

        if ($this->db->execute()) {
            return ['ok' => true, 'message' => (function_exists('t') ? t('msg_license_linked') : 'تم ربط الترخيص بالجهاز')];
        }
        return ['ok' => false, 'message' => (function_exists('t') ? t('msg_license_link_failed') : 'تعذّر ربط الترخيص بالجهاز')];
    }

    public function unassign(int $assignmentId)
    {
        $this->db->query("SELECT la.*, a.asset_tag, a.brand, a.model, a.type
                          FROM license_assignments la
                          LEFT JOIN assets a ON la.asset_id = a.id
                          WHERE la.id = :id LIMIT 1");
        $this->db->bind(':id', $assignmentId);
        $row = $this->db->single();
        if (!$row) {
            return false;
        }

        $this->db->query("DELETE FROM license_assignments WHERE id = :id");
        $this->db->bind(':id', $assignmentId);
        if ($this->db->execute()) {
            return $row;
        }
        return false;
    }
}