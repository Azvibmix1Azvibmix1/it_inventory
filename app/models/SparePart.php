<?php
// app/models/SparePart.php

class SparePart
{
  private $db;
  private static bool $schemaChecked = false;
  private static bool $schemaReady = false;

  /** تصنيفات القطعة: اختيار التصنيف يحدد حقول المواصفات اللي تظهر بالنموذج */
  public const CATEGORIES = [
    'memory', 'storage', 'power', 'network', 'screen',
    'cables', 'accessories', 'internal', 'consumable', 'other',
  ];

  /** أسماء قديمة للتصنيف تتحول للجديدة */
  public const CATEGORY_ALIASES = [
    'peripherals' => 'accessories',
    'components'  => 'internal',
    'consumables' => 'consumable',
  ];

  /**
   * حقول المواصفات لكل تصنيف: مفتاح الحقل => مفتاح ترجمة ومثال واقتراحات.
   * القيم تنحفظ JSON بعمود specs، وبس حقول التصنيف المختار تنقبل.
   */
  public const SPEC_FIELDS = [
    'memory' => [
      'capacity'   => ['label' => 'parts_spec_capacity',   'placeholder' => '8GB',     'options' => ['4GB', '8GB', '16GB', '32GB', '64GB']],
      'generation' => ['label' => 'parts_spec_generation', 'placeholder' => 'DDR4',    'options' => ['DDR3', 'DDR4', 'DDR5', 'LPDDR4', 'LPDDR5']],
      'frequency'  => ['label' => 'parts_spec_frequency',  'placeholder' => '3200MHz', 'options' => ['2400MHz', '2666MHz', '3200MHz', '3600MHz', '5200MHz']],
    ],
    'storage' => [
      'capacity'     => ['label' => 'parts_spec_capacity',     'placeholder' => '512GB',    'options' => ['128GB', '256GB', '512GB', '1TB', '2TB', '4TB']],
      'storage_type' => ['label' => 'parts_spec_storage_type', 'placeholder' => 'SSD',      'options' => ['SSD', 'HDD', 'NVMe SSD', 'eMMC']],
      'interface'    => ['label' => 'parts_spec_interface',    'placeholder' => 'SATA',     'options' => ['SATA', 'NVMe M.2', 'USB', 'SAS']],
    ],
    'power' => [
      'wattage'   => ['label' => 'parts_spec_wattage',   'placeholder' => '550W',    'options' => ['350W', '450W', '550W', '650W', '750W', '850W']],
      'connector' => ['label' => 'parts_spec_connector', 'placeholder' => '24-pin',  'options' => ['24-pin', '8-pin CPU', '6+2-pin PCIe', 'USB-C', 'Barrel']],
    ],
    'network' => [
      'speed' => ['label' => 'parts_spec_speed', 'placeholder' => '1Gbps', 'options' => ['100Mbps', '1Gbps', '2.5Gbps', '10Gbps']],
      'ports' => ['label' => 'parts_spec_ports', 'placeholder' => '8',     'options' => ['1', '4', '8', '16', '24', '48']],
    ],
    'screen' => [
      'size'       => ['label' => 'parts_spec_size',       'placeholder' => '24"',       'options' => ['19"', '21.5"', '24"', '27"', '32"']],
      'resolution' => ['label' => 'parts_spec_resolution', 'placeholder' => '1920x1080', 'options' => ['1366x768', '1920x1080', '2560x1440', '3840x2160']],
    ],
    'cables' => [
      'cable_type' => ['label' => 'parts_spec_cable_type', 'placeholder' => 'HDMI', 'options' => ['HDMI', 'DisplayPort', 'USB-C', 'USB-A', 'Cat6', 'Power']],
      'length'     => ['label' => 'parts_spec_length',     'placeholder' => '1.5m', 'options' => ['0.5m', '1m', '1.5m', '2m', '3m', '5m']],
    ],
    'accessories' => [
      'accessory_type' => ['label' => 'parts_spec_accessory_type', 'placeholder' => '', 'options' => []],
      'connection'     => ['label' => 'parts_spec_connection',     'placeholder' => 'USB', 'options' => ['USB', 'Bluetooth', 'Wireless', 'HDMI', '3.5mm']],
    ],
    'internal' => [
      'component_type' => ['label' => 'parts_spec_component_type', 'placeholder' => 'GPU',  'options' => ['CPU', 'GPU', 'Motherboard', 'Fan', 'Sound card']],
      'form_factor'    => ['label' => 'parts_spec_form_factor',    'placeholder' => 'ATX',  'options' => ['ATX', 'mATX', 'ITX', 'PCIe', 'M.2']],
    ],
    'consumable' => [
      'consumable_type' => ['label' => 'parts_spec_consumable_type', 'placeholder' => 'Toner', 'options' => ['Toner', 'Ink', 'Paper', 'Drum']],
      'color'           => ['label' => 'parts_spec_color',           'placeholder' => 'Black', 'options' => ['Black', 'Cyan', 'Magenta', 'Yellow']],
      'yield'           => ['label' => 'parts_spec_yield',           'placeholder' => '3000',  'options' => []],
    ],
    'other' => [
      'detail' => ['label' => 'parts_spec_detail', 'placeholder' => '', 'options' => []],
    ],
  ];

  public function __construct()
  {
    $this->db = new Database();
    $this->ensureSchema();
  }

  /**
   * عمودا التصنيف والمواصفات ينضافان تلقائياً لو ناقصين.
   * لو فشل الترحيل (صلاحيات مثلاً) ترجع false وعمليات الحفظ
   * تشتغل بدونهما بدل ما تنكسر.
   */
  public function ensureSchema(): bool
  {
    if (self::$schemaChecked) {
      return self::$schemaReady;
    }
    if (session_status() === PHP_SESSION_ACTIVE
        && (time() - (int)($_SESSION['_spare_schema_checked'] ?? 0)) < 3600) {
      self::$schemaChecked = true;
      self::$schemaReady = true;
      return true;
    }
    try {
      if (!$this->tableExists('spare_parts')) {
        return false;
      }
      $ok = $this->addColumnIfMissing('category', "VARCHAR(30) NOT NULL DEFAULT ''");
      $ok = $this->addColumnIfMissing('specs', 'TEXT NULL') && $ok;
      self::$schemaChecked = true;
      self::$schemaReady = $ok;
      if ($ok && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_spare_schema_checked'] = time();
      }
      return $ok;
    } catch (Throwable $e) {
      error_log('[SparePart::ensureSchema] ' . $e->getMessage());
      return false;
    }
  }

  private function tableExists(string $table): bool
  {
    $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.TABLES
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1");
    $this->db->bind(':t', $table);
    return (bool)$this->db->single();
  }

  private function addColumnIfMissing(string $column, string $definition): bool
  {
    if (!in_array($column, ['category', 'specs'], true)) {
      return false;
    }
    $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spare_parts'
                        AND COLUMN_NAME = :c LIMIT 1");
    $this->db->bind(':c', $column);
    if ($this->db->single()) {
      return true;
    }
    $this->db->query("ALTER TABLE `spare_parts` ADD COLUMN `{$column}` {$definition}");
    return (bool)$this->db->execute();
  }

  /** تصنيف صالح أو '' لو فاضي/مو معروف (المستدعي يستنتجه أو يخليه other) */
  public static function normalizeCategory($category): string
  {
    $category = mb_strtolower(trim((string)$category));
    $category = self::CATEGORY_ALIASES[$category] ?? $category;
    return in_array($category, self::CATEGORIES, true) ? $category : '';
  }

  /** مواصفات من JSON أو مصفوفة، قيم نصية نظيفة بس */
  public static function decodeSpecs($raw): array
  {
    if (is_string($raw)) {
      $raw = trim($raw);
      if ($raw === '') {
        return [];
      }
      $decoded = json_decode($raw, true);
      $raw = is_array($decoded) ? $decoded : [];
    }
    if (!is_array($raw)) {
      return [];
    }
    $out = [];
    foreach ($raw as $key => $value) {
      if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]*$/', $key) || !is_scalar($value)) {
        continue;
      }
      $value = trim(preg_replace('/\s+/u', ' ', (string)$value) ?? '');
      if ($value !== '') {
        $out[$key] = mb_substr($value, 0, 100);
      }
    }
    return $out;
  }

  /** بس حقول التصنيف المختار تنحفظ، وأي حقل ثاني ينرمي */
  public static function cleanSpecs(string $category, $raw): array
  {
    $fields = self::SPEC_FIELDS[$category] ?? [];
    $specs = self::decodeSpecs($raw);
    $out = [];
    foreach (array_keys($fields) as $field) {
      if (isset($specs[$field])) {
        $out[$field] = $specs[$field];
      }
    }
    return $out;
  }

  /** سطر مواصفات مختصر للبطاقة والبحث: 8GB · DDR4 · 3200MHz */
  public static function specSummary(string $category, $raw): string
  {
    $specs = self::decodeSpecs($raw);
    $parts = [];
    foreach (array_keys(self::SPEC_FIELDS[$category] ?? []) as $field) {
      if (isset($specs[$field])) {
        $parts[] = $specs[$field];
      }
    }
    foreach ($specs as $field => $value) {
      if (!in_array($value, $parts, true)) {
        $parts[] = $value;
      }
    }
    return implode(' · ', $parts);
  }

  private function categoryAndSpecsJson(array $data): array
  {
    $category = self::normalizeCategory($data['category'] ?? '');
    if ($category === '') {
      $category = 'other';
    }
    $specs = self::cleanSpecs($category, $data['specs'] ?? []);
    $json = $specs === [] ? null
      : json_encode($specs, JSON_UNESCAPED_UNICODE);
    return [$category, $json === false ? null : $json];
  }

  /* =========================
     Lists
  ========================= */

  // جلب جميع قطع الغيار (مع اسم الموقع)
  public function getParts()
  {
    $this->db->query("
      SELECT sp.*,
             l.name_ar AS location_name_ar,
             l.name_en AS location_name_en
      FROM spare_parts sp
      LEFT JOIN locations l ON sp.location_id = l.id
      ORDER BY sp.created_at DESC
    ");
    return $this->db->resultSet();
  }

  // جلب جميع قطع الغيار بدون Join
  public function getAll()
  {
    $this->db->query("SELECT * FROM spare_parts ORDER BY created_at DESC");
    return $this->db->resultSet();
  }

  // للاقتراحات (أسماء قطع مكررة/موجودة)
  public function getExistingTypes()
  {
    $this->db->query("SELECT DISTINCT name FROM spare_parts ORDER BY name ASC");
    return $this->db->resultSet();
  }

  /* =========================
     CRUD
  ========================= */

  public function add($data)
  {
    [$category, $specsJson] = $this->categoryAndSpecsJson($data);
    if ($this->ensureSchema()) {
      $this->db->query("
        INSERT INTO spare_parts
          (name, part_number, quantity, min_quantity, location_id, description, category, specs, created_at)
        VALUES
          (:name, :part_num, :qty, :min_qty, :location_id, :desc, :category, :specs, NOW())
      ");
      $this->db->bind(':category', $category);
      $this->db->bind(':specs', $specsJson);
    } else {
      $this->db->query("
        INSERT INTO spare_parts
          (name, part_number, quantity, min_quantity, location_id, description, created_at)
        VALUES
          (:name, :part_num, :qty, :min_qty, :location_id, :desc, NOW())
      ");
    }

    $this->db->bind(':name', trim($data['name'] ?? ''));
    $this->db->bind(':part_num', trim($data['part_number'] ?? ''));
    $this->db->bind(':qty', (int)($data['quantity'] ?? 0));
    $this->db->bind(':min_qty', (int)($data['min_quantity'] ?? 0));

    // إذا فاضي نخزن NULL
    $loc = $data['location_id'] ?? null;
    $this->db->bind(':location_id', !empty($loc) ? (int)$loc : null);

    $this->db->bind(':desc', trim($data['description'] ?? ''));

    return $this->db->execute();
  }



  public function update($data)
  {
    [$category, $specsJson] = $this->categoryAndSpecsJson($data);
    if ($this->ensureSchema()) {
      $this->db->query("
        UPDATE spare_parts
        SET name = :name,
            part_number = :part_num,
            quantity = :qty,
            min_quantity = :min_qty,
            location_id = :location_id,
            description = :desc,
            category = :category,
            specs = :specs
        WHERE id = :id
        LIMIT 1
      ");
      $this->db->bind(':category', $category);
      $this->db->bind(':specs', $specsJson);
    } else {
      $this->db->query("
        UPDATE spare_parts
        SET name = :name,
            part_number = :part_num,
            quantity = :qty,
            min_quantity = :min_qty,
            location_id = :location_id,
            description = :desc
        WHERE id = :id
        LIMIT 1
      ");
    }

    $this->db->bind(':name', trim($data['name'] ?? ''));
    $this->db->bind(':part_num', trim($data['part_number'] ?? ''));
    $this->db->bind(':qty', (int)($data['quantity'] ?? 0));
    $this->db->bind(':min_qty', (int)($data['min_quantity'] ?? 0));

    $loc = $data['location_id'] ?? null;
    $this->db->bind(':location_id', !empty($loc) ? (int)$loc : null);

    $this->db->bind(':desc', trim($data['description'] ?? ''));
    $this->db->bind(':id', (int)($data['id'] ?? 0));

    return $this->db->execute();
  }

public function delete($id)
  {
    $id = (int)$id;

    try {
      $this->db->beginTransaction();

      $this->db->query("DELETE FROM spare_movements WHERE spare_part_id = :id");
      $this->db->bind(':id', $id);
      $this->db->execute();

      $this->db->query("DELETE FROM spare_parts WHERE id = :id LIMIT 1");
      $this->db->bind(':id', $id);
      $ok = $this->db->execute();

      $this->db->commit();
      return (bool)$ok;
    } catch (Throwable $e) {
      try { $this->db->rollBack(); } catch (Throwable $t) {}
      return false;
    }
  }






  public function getCounts()
  {
    $this->db->query("SELECT COUNT(*) AS count FROM spare_parts");
    $row = $this->db->single();
    return (int)($row->count ?? 0);
  }

  /* =========================
     Location helpers
  ========================= */

  public function getSpareStocksByLocation($locationId)
  {
    $this->db->query("
      SELECT *
      FROM spare_parts
      WHERE location_id = :loc
      ORDER BY created_at DESC
    ");
    $this->db->bind(':loc', (int)$locationId);
    return $this->db->resultSet();
  }

  public function getSpareStockSummary($locationId)
  {
    $this->db->query("
      SELECT
        COUNT(*) AS total_items,
        COALESCE(SUM(quantity), 0) AS total_qty,
        COALESCE(SUM(CASE WHEN quantity <= 0 THEN 1 ELSE 0 END), 0) AS out_count,
        COALESCE(SUM(CASE WHEN quantity > 0 AND quantity <= min_quantity THEN 1 ELSE 0 END), 0) AS low_count
      FROM spare_parts
      WHERE location_id = :loc
    ");
    $this->db->bind(':loc', (int)$locationId);
    return $this->db->single();
  }

  /* =========================
     Quick adjust
  ========================= */

  public function adjustQuantity($id, $delta)
  {
    $this->db->query("
      UPDATE spare_parts
      SET quantity = CASE
        WHEN (quantity + :delta) < 0 THEN 0
        ELSE (quantity + :delta)
      END
      WHERE id = :id
      LIMIT 1
    ");
    $this->db->bind(':delta', (int)$delta);
    $this->db->bind(':id', (int)$id);
    return $this->db->execute();
  }

  /* =========================
     Movements (who did what)
     Requires table: spare_movements
  ========================= */

  


  public function getMovementsByLocation($locationId, $limit = 20)
{
  $limit = (int)$limit;
  if ($limit <= 0) $limit = 20;
  $limit = min(500, $limit);

  $this->db->query("
    SELECT 
      m.*,
      sp.name AS part_name,
      u.name AS user_name,
      u.username AS username
    FROM spare_movements m
    LEFT JOIN spare_parts sp ON sp.id = m.spare_part_id
    LEFT JOIN users u ON u.id = m.created_by
    WHERE m.location_id = :loc
    ORDER BY m.id DESC
    LIMIT :limit
  ");
  $this->db->bind(':loc', (int)$locationId);
  $this->db->bind(':limit', $limit);
  return $this->db->resultSet();
}

public function transferLocation($id, $toLocationId) {
  $this->db->query("UPDATE spare_parts SET location_id = :to_loc WHERE id = :id LIMIT 1");
  $this->db->bind(':to_loc', (int)$toLocationId);
  $this->db->bind(':id', (int)$id);
  return $this->db->execute();
}



/**
 * لو addMovement عندك مختلفة، خلها بهذا الشكل عشان تحفظ created_by + created_at
 */
public function addMovement($partId, $locationId, $delta, $note = '', $createdBy = null)
{
    $partId = (int)$partId;
    $locationId = !empty($locationId) ? (int)$locationId : null;
    $delta = (int)$delta;
    $note = (string)$note;
    $createdBy = !empty($createdBy) ? (int)$createdBy : null;

    $this->db->query("
        INSERT INTO spare_movements (spare_part_id, location_id, delta, note, created_by, created_at)
        VALUES (:pid, :loc, :delta, :note, :uid, NOW())
    ");

    $this->db->bind(':pid', $partId);
    $this->db->bind(':loc', $locationId);
    $this->db->bind(':delta', $delta);
    $this->db->bind(':note', $note);
    $this->db->bind(':uid', $createdBy);

    return $this->db->execute();
}

public function getMovementsByPart($partId, $limit = 200) {
  $partId = (int)$partId;
  $limit = max(1, min(500, (int)$limit));

  $sql = "
    SELECT
      m.id,
      m.created_at,
      m.delta,
      m.note,
      m.location_id,
      m.created_by,
      COALESCE(NULLIF(l.name_ar,''), NULLIF(l.name_en,''), CONCAT('موقع #', m.location_id)) AS location_name,
      COALESCE(NULLIF(u.name,''), NULLIF(u.username,''), CONCAT('User #', m.created_by)) AS user_name
    FROM spare_movements m
    LEFT JOIN locations l ON l.id = m.location_id
    LEFT JOIN users u ON u.id = m.created_by
    WHERE m.spare_part_id = :pid
    ORDER BY m.created_at DESC, m.id DESC
    LIMIT :limit
  ";

  $this->db->query($sql);
  $this->db->bind(':pid', $partId);
  $this->db->bind(':limit', $limit);
  return $this->db->resultSet();
}




public function getMovementsDetailed(int $sparePartId): array
  {
    $sparePartId = (int)$sparePartId;

    $sql = "
      SELECT
        sm.id,
        sm.spare_part_id,
        sm.location_id,
        sm.delta,
        sm.note,
        sm.created_by,
        sm.created_at,
        COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), u.email, '') AS user_name,
        COALESCE(NULLIF(l.name_ar, ''), NULLIF(l.name_en, ''), '') AS location_name,
        COALESCE(sp.name, '') AS part_name
      FROM spare_movements sm
      LEFT JOIN users u        ON u.id = sm.created_by
      LEFT JOIN locations l    ON l.id = sm.location_id
      LEFT JOIN spare_parts sp ON sp.id = sm.spare_part_id
      WHERE sm.spare_part_id = :pid
      ORDER BY sm.created_at DESC, sm.id DESC
      LIMIT 200
    ";

    $this->db->query($sql);
    $this->db->bind(':pid', $sparePartId);
    return $this->db->resultSet() ?: [];
  }

  /**
   * آخر حركة ومعدل الصرف الشهري لكل قطعة (صرف آخر 30 يوم).
   * يرجع مصفوفة مفهرسة برقم القطعة، وفاضية لو جدول الحركات مو موجود.
   */
  public function getMovementStats(): array
  {
    try {
      $this->db->query("
        SELECT spare_part_id,
               MAX(created_at) AS last_movement_at,
               COALESCE(SUM(CASE WHEN delta < 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                                 THEN -delta ELSE 0 END), 0) AS monthly_out
        FROM spare_movements
        GROUP BY spare_part_id
      ");
      $stats = [];
      foreach (($this->db->resultSet() ?: []) as $row) {
        $stats[(int)$row->spare_part_id] = [
          'last_movement_at' => (string)($row->last_movement_at ?? ''),
          'last_delta'       => null,
          'monthly_out'      => (int)($row->monthly_out ?? 0),
        ];
      }
      if ($stats !== []) {
        $this->db->query("
          SELECT m.spare_part_id, m.delta
          FROM spare_movements m
          INNER JOIN (
            SELECT spare_part_id, MAX(id) AS max_id
            FROM spare_movements GROUP BY spare_part_id
          ) latest ON latest.max_id = m.id
        ");
        foreach (($this->db->resultSet() ?: []) as $row) {
          $pid = (int)$row->spare_part_id;
          if (isset($stats[$pid])) {
            $stats[$pid]['last_delta'] = (int)$row->delta;
          }
        }
      }
      return $stats;
    } catch (Throwable $e) {
      return [];
    }
  }

  /**
   * توريد وصرف كل شهر لقطعة وحدة، مفهرسة بـ Y-m.
   * ترجع فاضية لو جدول الحركات مو موجود.
   */
  public function getMonthlyConsumption(int $partId, int $months = 6): array
  {
    $months = max(1, min(24, $months));
    try {
      $this->db->query("
        SELECT DATE_FORMAT(created_at, '%Y-%m') AS ym,
               COALESCE(SUM(CASE WHEN delta > 0 THEN delta ELSE 0 END), 0) AS qty_in,
               COALESCE(SUM(CASE WHEN delta < 0 THEN -delta ELSE 0 END), 0) AS qty_out
        FROM spare_movements
        WHERE spare_part_id = :pid
          AND created_at >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL :months MONTH), '%Y-%m-01')
        GROUP BY ym
        ORDER BY ym ASC
      ");
      $this->db->bind(':pid', $partId);
      $this->db->bind(':months', $months - 1);
      $out = [];
      foreach (($this->db->resultSet() ?: []) as $row) {
        $out[(string)$row->ym] = [
          'in'  => (int)($row->qty_in ?? 0),
          'out' => (int)($row->qty_out ?? 0),
        ];
      }
      return $out;
    } catch (Throwable $e) {
      return [];
    }
  }

  public function getPartById(int $id)
  {
    $this->db->query("SELECT * FROM spare_parts WHERE id = :id LIMIT 1");
    $this->db->bind(':id', $id);
    return $this->db->single();
  }

  public function getMovementsWithMeta(int $partId): array
  {
    $sql = "
      SELECT
        m.id,
        m.spare_part_id,
        m.location_id,
        m.delta,
        m.note,
        m.created_at,
        COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), 'مو معروف') AS user_name,
        COALESCE(NULLIF(l.name_ar, ''), NULLIF(l.name_en, ''), 'مو محدد') AS location_name
      FROM spare_movements m
      LEFT JOIN users u     ON u.id = m.created_by
      LEFT JOIN locations l ON l.id = m.location_id
      WHERE m.spare_part_id = :pid
      ORDER BY m.created_at DESC, m.id DESC
      LIMIT 200
    ";

    $this->db->query($sql);
    $this->db->bind(':pid', $partId);
    $rows = $this->db->resultSet();

    $out = [];
    foreach ($rows as $r) {
      $out[] = [
        'time'     => (string)($r->created_at ?? ''),
        'delta'    => (int)($r->delta ?? 0),
        'location' => (string)($r->location_name ?? 'مو محدد'),
        'user'     => (string)($r->user_name ?? 'مو معروف'),
        'note'     => (string)($r->note ?? ''),
      ];
    }
    return $out;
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
    $db = new Database();
    $db->query("SELECT COUNT(*) AS cnt FROM spare_parts");
    $row = $db->single();
    return (int)($row->cnt ?? 0);
  }

}
