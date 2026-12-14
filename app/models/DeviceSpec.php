<?php

/**
 * كتالوج مواصفات الأجهزة: بطاقة مواصفات واحدة لكل موديل،
 * تُربط بها الأصول (assets.spec_id) ومجموعات المعامل (lab_device_groups.spec_id).
 * الإنشاء تلقائي، ويوجد ملف SQL اختياري: database/device_specs_catalog.sql
 */
class DeviceSpec
{
    private $db;
    private static bool $schemaChecked = false;

    public const FIELDS = [
        'name', 'brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network', 'notes',
    ];

    /** حقول المواصفات القابلة للتجاوز على مستوى الأصل */
    public const SPEC_FIELDS = ['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'];

    public function __construct()
    {
        $this->db = new Database();
        $this->ensureSchema();
    }

    public function ensureSchema(): void
    {
        if (self::$schemaChecked) {
            return;
        }
        self::$schemaChecked = true;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `device_specs` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(190) NOT NULL,
                `brand` VARCHAR(190) NOT NULL DEFAULT '',
                `type` VARCHAR(190) NOT NULL DEFAULT '',
                `cpu` VARCHAR(190) NOT NULL DEFAULT '',
                `gpu` VARCHAR(190) NOT NULL DEFAULT '',
                `ram` VARCHAR(100) NOT NULL DEFAULT '',
                `storage` VARCHAR(100) NOT NULL DEFAULT '',
                `psu` VARCHAR(100) NOT NULL DEFAULT '',
                `os` VARCHAR(190) NOT NULL DEFAULT '',
                `network` VARCHAR(100) NOT NULL DEFAULT '',
                `notes` TEXT NULL,
                `spec_hash` CHAR(40) NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_device_spec_hash` (`spec_hash`),
                KEY `idx_device_spec_name` (`name`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            $this->db->execute();

            $this->addColumnIfMissing('assets', 'spec_id', 'INT UNSIGNED NULL');
            foreach (self::SPEC_FIELDS as $f) {
                $len = in_array($f, ['ram', 'storage', 'psu', 'network'], true) ? 100 : 190;
                $this->addColumnIfMissing('assets', $f, "VARCHAR({$len}) NOT NULL DEFAULT ''");
            }
            $this->addColumnIfMissing('lab_device_groups', 'spec_id', 'INT UNSIGNED NULL');
        } catch (Throwable $e) {
            error_log('[DeviceSpec::ensureSchema] ' . $e->getMessage());
        }
    }

    private function tableExists(string $table): bool
    {
        try {
            $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1");
            $this->db->bind(':t', $table);
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            return false;
        }
    }

    private function addColumnIfMissing(string $table, string $column, string $definition): void
    {
        if (!$this->tableExists($table)) {
            return;
        }
        $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1");
        $this->db->bind(':t', $table);
        $this->db->bind(':c', $column);
        if ($this->db->single()) {
            return;
        }
        $this->db->query("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        $this->db->execute();
    }

    /** تطبيع بيانات البطاقة من أي مصدر (أصل/مجموعة معمل/استيراد) */
    public static function normalize(array $d): array
    {
        $name = trim((string)($d['name'] ?? ''));
        if ($name === '') {
            $name = trim((string)($d['model'] ?? ($d['device_type'] ?? '')));
        }
        $brand = trim((string)($d['brand'] ?? ''));
        if ($name === '' && $brand !== '') {
            $name = $brand;
        }
        $out = [
            'name'  => mb_substr($name, 0, 190),
            'brand' => mb_substr($brand, 0, 190),
            'type'  => mb_substr(trim((string)($d['type'] ?? '')), 0, 190),
        ];
        foreach (self::SPEC_FIELDS as $f) {
            $len = in_array($f, ['ram', 'storage', 'psu', 'network'], true) ? 100 : 190;
            $out[$f] = mb_substr(trim((string)($d[$f] ?? '')), 0, $len);
        }
        $notes = trim((string)($d['notes'] ?? ''));
        $out['notes'] = $notes !== '' ? $notes : null;
        return $out;
    }

    public static function hashFor(array $d): string
    {
        $n = self::normalize($d);
        $parts = [];
        foreach (['name', 'brand', 'type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $f) {
            $parts[] = mb_strtolower(trim((string)$n[$f]));
        }
        return sha1(implode('|', $parts));
    }

    public function getAll(string $q = ''): array
    {
        $hasAssets = $this->tableExists('assets');
        $hasGroups = $this->tableExists('lab_device_groups');
        $assetsCount = $hasAssets
            ? "(SELECT COUNT(*) FROM assets a WHERE a.spec_id = ds.id)"
            : "0";
        $groupsCount = $hasGroups
            ? "(SELECT COUNT(*) FROM lab_device_groups g WHERE g.spec_id = ds.id)"
            : "0";
        $devicesCount = $hasGroups
            ? "(SELECT COALESCE(SUM(g.device_count),0) FROM lab_device_groups g WHERE g.spec_id = ds.id)"
            : "0";

        $sql = "SELECT ds.*,
                       {$assetsCount} AS assets_count,
                       {$groupsCount} AS groups_count,
                       {$devicesCount} AS devices_count
                FROM device_specs ds";
        $q = trim($q);
        if ($q !== '') {
            $sql .= " WHERE ds.name LIKE :q OR ds.brand LIKE :q OR ds.type LIKE :q
                      OR ds.cpu LIKE :q OR ds.gpu LIKE :q";
        }
        $sql .= " ORDER BY ds.name ASC, ds.id ASC";
        try {
            $this->db->query($sql);
            if ($q !== '') {
                $this->db->bind(':q', '%' . $q . '%');
            }
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[DeviceSpec::getAll] ' . $e->getMessage());
            return [];
        }
    }

    public function getById(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        $this->db->query("SELECT * FROM device_specs WHERE id = :id LIMIT 1");
        $this->db->bind(':id', $id);
        return $this->db->single() ?: null;
    }

    public function findByHash(string $hash)
    {
        $this->db->query("SELECT * FROM device_specs WHERE spec_hash = :h LIMIT 1");
        $this->db->bind(':h', $hash);
        return $this->db->single() ?: null;
    }

    private function bindFields(array $n): void
    {
        foreach (self::FIELDS as $f) {
            $this->db->bind(':' . $f, $n[$f]);
        }
        $this->db->bind(':spec_hash', self::hashFor($n));
    }

    public function create(array $data): int
    {
        $n = self::normalize($data);
        if ($n['name'] === '') {
            return 0;
        }
        $existing = $this->findByHash(self::hashFor($n));
        if ($existing) {
            return (int)$existing->id;
        }
        try {
            $cols = implode(', ', self::FIELDS);
            $vals = ':' . implode(', :', self::FIELDS);
            $this->db->query("INSERT INTO device_specs ({$cols}, spec_hash) VALUES ({$vals}, :spec_hash)");
            $this->bindFields($n);
            $this->db->execute();
            return (int)$this->db->lastInsertId();
        } catch (Throwable $e) {
            $existing = $this->findByHash(self::hashFor($n));
            return $existing ? (int)$existing->id : 0;
        }
    }

    /** إيجاد بطاقة مطابقة أو إنشاؤها، وتعبئة الحقول الفارغة في الموجودة */
    public function findOrCreate(array $data): int
    {
        $n = self::normalize($data);
        if ($n['name'] === '') {
            return 0;
        }
        $existing = $this->findByHash(self::hashFor($n));
        if (!$existing) {
            // مطابقة بالاسم فقط إذا كانت المواصفات الواردة فارغة جزئياً
            $this->db->query("SELECT * FROM device_specs WHERE LOWER(name) = :n ORDER BY id ASC LIMIT 1");
            $this->db->bind(':n', mb_strtolower($n['name']));
            $byName = $this->db->single() ?: null;
            $incomingSpecs = array_filter(array_intersect_key($n, array_flip(self::SPEC_FIELDS)), fn($v) => trim((string)$v) !== '');
            if ($byName && $incomingSpecs === []) {
                return (int)$byName->id;
            }
            return $this->create($n);
        }
        // تعبئة الفارغ فقط دون طمس بيانات البطاقة
        $fill = [];
        foreach (self::FIELDS as $f) {
            if (trim((string)($existing->$f ?? '')) === '' && trim((string)($n[$f] ?? '')) !== '') {
                $fill[$f] = $n[$f];
            }
        }
        if ($fill) {
            $sets = implode(', ', array_map(fn($f) => "`{$f}` = :{$f}", array_keys($fill)));
            try {
                $this->db->query("UPDATE device_specs SET {$sets} WHERE id = :id");
                foreach ($fill as $f => $v) {
                    $this->db->bind(':' . $f, $v);
                }
                $this->db->bind(':id', (int)$existing->id);
                $this->db->execute();
            } catch (Throwable $e) {
            }
        }
        return (int)$existing->id;
    }

    public function update(int $id, array $data): bool
    {
        $n = self::normalize($data);
        if ($id <= 0 || $n['name'] === '') {
            return false;
        }
        $hash = self::hashFor($n);
        $clash = $this->findByHash($hash);
        if ($clash && (int)$clash->id !== $id) {
            return false;
        }
        try {
            $sets = implode(', ', array_map(fn($f) => "`{$f}` = :{$f}", self::FIELDS));
            $this->db->query("UPDATE device_specs SET {$sets}, spec_hash = :spec_hash WHERE id = :id");
            $this->bindFields($n);
            $this->db->bind(':id', $id);
            if (!$this->db->execute()) {
                return false;
            }
        } catch (Throwable $e) {
            error_log('[DeviceSpec::update] ' . $e->getMessage());
            return false;
        }
        $this->propagate($id, $n);
        return true;
    }

    /** انعكاس تعديل البطاقة على المجموعات والأصول المرتبطة */
    private function propagate(int $id, array $n): void
    {
        if ($this->tableExists('lab_device_groups')) {
            try {
                $this->db->query("SELECT id, monitor_type FROM lab_device_groups WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $groups = $this->db->resultSet() ?: [];
                foreach ($groups as $g) {
                    $groupData = [
                        'device_type' => $n['name'], 'cpu' => $n['cpu'], 'gpu' => $n['gpu'],
                        'ram' => $n['ram'], 'storage' => $n['storage'], 'psu' => $n['psu'],
                        'os' => $n['os'], 'network' => $n['network'],
                        'monitor_type' => (string)($g->monitor_type ?? ''),
                    ];
                    $groupHash = class_exists('Lab') && method_exists('Lab', 'specHash')
                        ? Lab::specHash($groupData)
                        : sha1(implode('|', array_map(fn($v) => mb_strtolower(trim((string)$v)), $groupData)));
                    $this->db->query("UPDATE lab_device_groups SET
                        device_type = :device_type, cpu = :cpu, gpu = :gpu, ram = :ram,
                        storage = :storage, psu = :psu, os = :os, network = :network,
                        spec_hash = :spec_hash WHERE id = :gid");
                    foreach (['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $f) {
                        $this->db->bind(':' . $f, $groupData[$f]);
                    }
                    $this->db->bind(':spec_hash', $groupHash);
                    $this->db->bind(':gid', (int)$g->id);
                    try {
                        $this->db->execute();
                    } catch (Throwable $e) {
                        // تعارض بصمة داخل نفس المعمل: حدّث بدون البصمة
                        $this->db->query("UPDATE lab_device_groups SET
                            device_type = :device_type, cpu = :cpu, gpu = :gpu, ram = :ram,
                            storage = :storage, psu = :psu, os = :os, network = :network
                            WHERE id = :gid");
                        foreach (['device_type', 'cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $f) {
                            $this->db->bind(':' . $f, $groupData[$f]);
                        }
                        $this->db->bind(':gid', (int)$g->id);
                        $this->db->execute();
                    }
                }
            } catch (Throwable $e) {
                error_log('[DeviceSpec::propagate groups] ' . $e->getMessage());
            }
        }
        if ($this->tableExists('assets')) {
            try {
                // الموديل/الماركة/النوع من البطاقة، وقيم التجاوز الخاصة بالأصل تبقى
                $this->db->query("UPDATE assets SET model = :model,
                    brand = CASE WHEN :brand <> '' THEN :brand ELSE brand END,
                    type = CASE WHEN :type <> '' THEN :type ELSE type END
                    WHERE spec_id = :id");
                $this->db->bind(':model', $n['name']);
                $this->db->bind(':brand', $n['brand']);
                $this->db->bind(':type', $n['type']);
                $this->db->bind(':id', $id);
                $this->db->execute();
            } catch (Throwable $e) {
                error_log('[DeviceSpec::propagate assets] ' . $e->getMessage());
            }
        }
    }

    public function usageCounts(int $id): array
    {
        $out = ['assets' => 0, 'groups' => 0, 'devices' => 0];
        try {
            if ($this->tableExists('assets')) {
                $this->db->query("SELECT COUNT(*) AS c FROM assets WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $out['assets'] = (int)($this->db->single()->c ?? 0);
            }
            if ($this->tableExists('lab_device_groups')) {
                $this->db->query("SELECT COUNT(*) AS c, COALESCE(SUM(device_count),0) AS d
                                  FROM lab_device_groups WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $row = $this->db->single();
                $out['groups'] = (int)($row->c ?? 0);
                $out['devices'] = (int)($row->d ?? 0);
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    public function delete(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }
        try {
            if ($this->tableExists('assets')) {
                $this->db->query("UPDATE assets SET spec_id = NULL WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
            if ($this->tableExists('lab_device_groups')) {
                $this->db->query("UPDATE lab_device_groups SET spec_id = NULL WHERE spec_id = :id");
                $this->db->bind(':id', $id);
                $this->db->execute();
            }
            $this->db->query("DELETE FROM device_specs WHERE id = :id");
            $this->db->bind(':id', $id);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[DeviceSpec::delete] ' . $e->getMessage());
            return false;
        }
    }

    /** ربط مجموعة معمل ببطاقة الكتالوج (إنشاء عند الحاجة) */
    public function linkLabGroup(int $groupId, array $group): int
    {
        $specId = (int)($group['spec_id'] ?? 0);
        if ($specId <= 0 || !$this->getById($specId)) {
            $specId = $this->findOrCreate($group);
        }
        if ($specId > 0 && $groupId > 0 && $this->tableExists('lab_device_groups')) {
            try {
                $this->db->query("UPDATE lab_device_groups SET spec_id = :sid WHERE id = :id");
                $this->db->bind(':sid', $specId);
                $this->db->bind(':id', $groupId);
                $this->db->execute();
            } catch (Throwable $e) {
            }
        }
        return $specId;
    }

    /** تحويل مواصفات مجموعات المعامل الحالية إلى بطاقات كتالوج بدون تكرار */
    public function backfillFromLabGroups(): int
    {
        if (!$this->tableExists('lab_device_groups')) {
            return 0;
        }
        $linked = 0;
        try {
            $this->db->query("SELECT * FROM lab_device_groups
                              WHERE (spec_id IS NULL OR spec_id = 0) AND TRIM(device_type) <> ''");
            $groups = $this->db->resultSet() ?: [];
            foreach ($groups as $g) {
                $specId = $this->findOrCreate((array)$g);
                if ($specId > 0) {
                    $this->db->query("UPDATE lab_device_groups SET spec_id = :sid WHERE id = :id");
                    $this->db->bind(':sid', $specId);
                    $this->db->bind(':id', (int)$g->id);
                    if ($this->db->execute()) {
                        $linked++;
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[DeviceSpec::backfill] ' . $e->getMessage());
        }
        return $linked;
    }
}
