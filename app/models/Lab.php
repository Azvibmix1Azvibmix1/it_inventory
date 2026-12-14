<?php

class Lab
{
    private $db;
    private static bool $schemaChecked = false;

    /** حقول مجموعة الأجهزة القابلة للحفظ */
    public const GROUP_FIELDS = [
        'device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network',
        'device_count', 'monitor_type', 'monitor_count', 'upgrade_status',
        'windows', 'software', 'notes',
    ];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureTables();
    }

    public function ensureTables(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `labs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(190) NOT NULL,
                `campus` VARCHAR(190) NOT NULL DEFAULT '',
                `location_id` INT NULL,
                `notes` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_lab_campus_name` (`campus`, `name`),
                KEY `idx_lab_location` (`location_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->db->query("CREATE TABLE IF NOT EXISTS `lab_device_groups` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `lab_id` INT UNSIGNED NOT NULL,
                `device_type` VARCHAR(190) NOT NULL DEFAULT '',
                `cpu` VARCHAR(190) NOT NULL DEFAULT '',
                `gpu` VARCHAR(190) NOT NULL DEFAULT '',
                `ram` VARCHAR(100) NOT NULL DEFAULT '',
                `storage` VARCHAR(100) NOT NULL DEFAULT '',
                `psu` VARCHAR(100) NOT NULL DEFAULT '',
                `os` VARCHAR(190) NOT NULL DEFAULT '',
                `network` VARCHAR(100) NOT NULL DEFAULT '',
                `device_count` INT NOT NULL DEFAULT 0,
                `monitor_type` VARCHAR(190) NOT NULL DEFAULT '',
                `monitor_count` INT NOT NULL DEFAULT 0,
                `upgrade_status` VARCHAR(190) NOT NULL DEFAULT '',
                `windows` VARCHAR(190) NOT NULL DEFAULT '',
                `software` TEXT NULL,
                `notes` TEXT NULL,
                `spec_hash` CHAR(40) NOT NULL DEFAULT '',
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY `idx_group_lab` (`lab_id`),
                UNIQUE KEY `uq_group_lab_hash` (`lab_id`, `spec_hash`),
                CONSTRAINT `fk_lab_group_lab` FOREIGN KEY (`lab_id`) REFERENCES `labs` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[Lab::ensureTables] ' . $e->getMessage());
        }
    }

    /** بصمة هوية المجموعة: المواصفات الأساسية بدون الأعداد والحالات المتغيرة */
    public static function specHash(array $g): string
    {
        $parts = [];
        foreach (['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'monitor_type'] as $f) {
            $parts[] = mb_strtolower(trim((string)($g[$f] ?? '')));
        }
        return sha1(implode('|', $parts));
    }

    public function getAll(string $q = '', string $campus = ''): array
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = "(l.name LIKE :q OR l.campus LIKE :q OR EXISTS (
                SELECT 1 FROM lab_device_groups g2 WHERE g2.lab_id = l.id
                AND (g2.device_type LIKE :q OR g2.cpu LIKE :q)))";
            $params[':q'] = '%' . $q . '%';
        }
        if ($campus !== '') {
            $where[] = "l.campus = :campus";
            $params[':campus'] = $campus;
        }
        $sql = "SELECT l.*,
                       loc.name_ar AS location_name,
                       COUNT(g.id) AS groups_count,
                       COALESCE(SUM(g.device_count), 0) AS devices_total,
                       COALESCE(SUM(g.monitor_count), 0) AS monitors_total
                FROM labs l
                LEFT JOIN locations loc ON loc.id = l.location_id
                LEFT JOIN lab_device_groups g ON g.lab_id = l.id"
            . ($where ? " WHERE " . implode(' AND ', $where) : "")
            . " GROUP BY l.id ORDER BY l.campus ASC, l.name ASC";
        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            // locations قد لا تكون موجودة في بعض النسخ: أعد المحاولة بدونها
            try {
                $sql2 = str_replace(
                    ["loc.name_ar AS location_name,", "LEFT JOIN locations loc ON loc.id = l.location_id"],
                    ["NULL AS location_name,", ""],
                    $sql
                );
                $this->db->query($sql2);
                foreach ($params as $k => $v) {
                    $this->db->bind($k, $v);
                }
                return $this->db->resultSet() ?: [];
            } catch (Throwable $e2) {
                error_log('[Lab::getAll] ' . $e2->getMessage());
                return [];
            }
        }
    }

    public function getCampuses(): array
    {
        try {
            $this->db->query("SELECT DISTINCT campus FROM labs WHERE campus <> '' ORDER BY campus ASC");
            return array_map(fn($r) => (string)$r->campus, $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            return [];
        }
    }

    public function getById(int $id)
    {
        $this->db->query("SELECT l.*, loc.name_ar AS location_name,
                                 (SELECT COALESCE(SUM(device_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS devices_total,
                                 (SELECT COALESCE(SUM(monitor_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS monitors_total
                          FROM labs l LEFT JOIN locations loc ON loc.id = l.location_id
                          WHERE l.id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        try {
            return $this->db->single();
        } catch (Throwable $e) {
            $this->db->query("SELECT l.*, NULL AS location_name,
                                     (SELECT COALESCE(SUM(device_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS devices_total,
                                     (SELECT COALESCE(SUM(monitor_count),0) FROM lab_device_groups WHERE lab_id = l.id) AS monitors_total
                              FROM labs l WHERE l.id = :id LIMIT 1");
            $this->db->bind(':id', $id);
            return $this->db->single();
        }
    }

    public function findByCampusName(string $campus, string $name)
    {
        $this->db->query("SELECT * FROM labs WHERE campus = :c AND name = :n LIMIT 1");
        $this->db->bind(':c', trim($campus));
        $this->db->bind(':n', trim($name));
        return $this->db->single();
    }

    public function create(array $data): int
    {
        $this->db->query("INSERT INTO labs (name, campus, location_id, notes)
                          VALUES (:name, :campus, :loc, :notes)");
        $this->db->bind(':name', trim((string)$data['name']));
        $this->db->bind(':campus', trim((string)($data['campus'] ?? '')));
        $loc = (int)($data['location_id'] ?? 0);
        $this->db->bind(':loc', $loc > 0 ? $loc : null);
        $notes = trim((string)($data['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): bool
    {
        $this->db->query("UPDATE labs SET name = :name, campus = :campus,
                                 location_id = :loc, notes = :notes
                          WHERE id = :id");
        $this->db->bind(':name', trim((string)$data['name']));
        $this->db->bind(':campus', trim((string)($data['campus'] ?? '')));
        $loc = (int)($data['location_id'] ?? 0);
        $this->db->bind(':loc', $loc > 0 ? $loc : null);
        $notes = trim((string)($data['notes'] ?? ''));
        $this->db->bind(':notes', $notes !== '' ? $notes : null);
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function delete(int $id): bool
    {
        // المجموعات تُحذف تلقائياً عبر ON DELETE CASCADE
        $this->db->query("DELETE FROM labs WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    // ---------- مجموعات الأجهزة ----------

    public function getGroups(int $labId): array
    {
        $this->db->query("SELECT * FROM lab_device_groups WHERE lab_id = :id
                          ORDER BY device_count DESC, device_type ASC, id ASC");
        $this->db->bind(':id', $labId);
        return $this->db->resultSet() ?: [];
    }

    public function getGroupById(int $id)
    {
        $this->db->query("SELECT * FROM lab_device_groups WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    private function bindGroup(array $g): void
    {
        foreach (self::GROUP_FIELDS as $f) {
            if ($f === 'device_count' || $f === 'monitor_count') {
                $this->db->bind(':' . $f, max(0, (int)($g[$f] ?? 0)));
            } elseif ($f === 'software' || $f === 'notes') {
                $v = trim((string)($g[$f] ?? ''));
                $this->db->bind(':' . $f, $v !== '' ? $v : null);
            } else {
                $this->db->bind(':' . $f, mb_substr(trim((string)($g[$f] ?? '')), 0, 190));
            }
        }
        $this->db->bind(':spec_hash', self::specHash($g));
    }

    public function addGroup(int $labId, array $g): int
    {
        $cols = implode(', ', self::GROUP_FIELDS);
        $vals = ':' . implode(', :', self::GROUP_FIELDS);
        $this->db->query("INSERT INTO lab_device_groups (lab_id, {$cols}, spec_hash)
                          VALUES (:lab_id, {$vals}, :spec_hash)
                          ON DUPLICATE KEY UPDATE
                            device_count = VALUES(device_count),
                            monitor_count = VALUES(monitor_count),
                            upgrade_status = VALUES(upgrade_status),
                            windows = VALUES(windows),
                            software = VALUES(software),
                            notes = VALUES(notes),
                            id = LAST_INSERT_ID(id)");
        $this->db->bind(':lab_id', $labId);
        $this->bindGroup($g);
        $this->db->execute();
        return (int)$this->db->lastInsertId();
    }

    public function updateGroup(int $id, array $g): bool
    {
        $sets = implode(', ', array_map(fn($f) => "{$f} = :{$f}", self::GROUP_FIELDS));
        $this->db->query("UPDATE lab_device_groups SET {$sets}, spec_hash = :spec_hash WHERE id = :id");
        $this->bindGroup($g);
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    public function deleteGroup(int $id): bool
    {
        $this->db->query("DELETE FROM lab_device_groups WHERE id = :id");
        $this->db->bind(':id', $id);
        return (bool)$this->db->execute();
    }

    /** تعديل سريع لعدد الأجهزة (+1/-1) بدون النزول تحت الصفر */
    public function adjustGroupCount(int $id, int $delta): ?int
    {
        $this->db->query("UPDATE lab_device_groups
                          SET device_count = GREATEST(0, device_count + :d)
                          WHERE id = :id");
        $this->db->bind(':d', $delta);
        $this->db->bind(':id', $id);
        $this->db->execute();
        $g = $this->getGroupById($id);
        return $g ? (int)$g->device_count : null;
    }

    /** كل المجموعات مع بيانات معملها (للتصدير) */
    public function getAllGroupsWithLab(): array
    {
        try {
            $this->db->query("SELECT l.campus, l.name AS lab_name, g.*
                              FROM labs l
                              LEFT JOIN lab_device_groups g ON g.lab_id = l.id
                              ORDER BY l.campus ASC, l.name ASC, g.device_count DESC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}
