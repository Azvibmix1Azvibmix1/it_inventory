<?php
// app/models/SparePart.php

class SparePart
{
  private $db;
  private static bool $schemaChecked = false;
  private static bool $schemaReady = false;
  private static bool $compatSchemaChecked = false;
  private static bool $compatSchemaReady = false;
  private static bool $stocktakeSchemaChecked = false;
  private static bool $stocktakeSchemaReady = false;
  private $compatScopeCache = null;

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
        && (time() - (int)($_SESSION['_spare_schema_checked_v2'] ?? 0)) < 3600) {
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
      // آخر تحديث ما يعتمد على تعريف العمود بقاعدة البيانات:
      // نضمن وجوده ونلمسه صراحة بكل تعديل (updated_at = NOW()).
      // best-effort: فشله ما يوقف حفظ التصنيف/المواصفات، واللمس
      // الصريح يتحقق من وجود العمود قبل استخدامه.
      $this->addColumnIfMissing(
        'updated_at',
        'TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
      );
      self::$schemaChecked = true;
      self::$schemaReady = $ok;
      if ($ok && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_spare_schema_checked_v2'] = time();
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
    if (!in_array($column, ['category', 'specs', 'updated_at'], true)) {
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

  /** لمس آخر تحديث صراحة لو العمود موجود، بدون اعتماد على ON UPDATE */
  private function updatedAtTouchSql(): string
  {
    static $exists = null;
    if ($exists === null) {
      $exists = $this->columnExists('spare_parts', 'updated_at');
    }
    return $exists ? ', updated_at = NOW()' : '';
  }

  private function touchPartUpdatedAt(int $partId): void
  {
    if ($partId <= 0 || $this->updatedAtTouchSql() === '') {
      return;
    }
    try {
      $this->db->query('UPDATE spare_parts SET updated_at = NOW() WHERE id = :id LIMIT 1');
      $this->db->bind(':id', $partId);
      $this->db->execute();
    } catch (Throwable $e) {}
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

  /** مواصفات معروفة بس (من أي تصنيف)، عشان ما تتراكم مفاتيح غريبة */
  public static function knownSpecs($raw): array
  {
    $known = [];
    foreach (self::SPEC_FIELDS as $fields) {
      foreach (array_keys($fields) as $field) {
        $known[$field] = true;
      }
    }
    $out = [];
    foreach (self::decodeSpecs($raw) as $field => $value) {
      if (isset($known[$field])) {
        $out[$field] = $value;
      }
    }
    return $out;
  }

  /**
   * دمج مواصفات جديدة فوق القديمة بدون مسح صامت عند تغيير التصنيف:
   * حقول التصنيف القديم تبقى محفوظة، وحقول التصنيف الجديد المرسلة
   * تدمج فوقها. الحقل المرسل فاضياً من التصنيف الحالي ينحذف عمداً
   * (المستخدم مسحه بنفسه)، واللي ما انرسل أصلاً يبقى مثل ما هو.
   */
  public static function mergeSpecs($oldRaw, string $category, $newRaw): array
  {
    $merged = self::knownSpecs($oldRaw);
    if (is_string($newRaw)) {
      $decoded = json_decode(trim($newRaw), true);
      $newRaw = is_array($decoded) ? $decoded : [];
    }
    $submitted = is_array($newRaw) ? $newRaw : [];
    $cleaned = self::decodeSpecs($submitted);
    foreach (array_keys(self::SPEC_FIELDS[$category] ?? []) as $field) {
      if (!array_key_exists($field, $submitted)) {
        continue;
      }
      if (isset($cleaned[$field])) {
        $merged[$field] = $cleaned[$field];
      } else {
        unset($merged[$field]);
      }
    }
    // حقول التصنيف الحالي أولاً بالعرض، وبعدها المحفوظة من تصنيف سابق
    $out = [];
    foreach (array_keys(self::SPEC_FIELDS[$category] ?? []) as $field) {
      if (isset($merged[$field])) {
        $out[$field] = $merged[$field];
        unset($merged[$field]);
      }
    }
    return $out + $merged;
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

  private function categoryAndSpecsJson(array $data, $existingSpecs = null): array
  {
    $category = self::normalizeCategory($data['category'] ?? '');
    if ($category === '') {
      $category = 'other';
    }
    // الأساس: مواصفات القطعة المحفوظة + اللي حفظها النموذج من
    // تصنيف سابق، وبعدها حقول التصنيف الحالي المرسلة تدمج فوقها.
    $base = array_merge(
      self::knownSpecs($existingSpecs),
      self::knownSpecs($data['preserved_specs'] ?? [])
    );
    $specs = self::mergeSpecs($base, $category, $data['specs'] ?? []);
    $json = $specs === [] ? null
      : json_encode($specs, JSON_UNESCAPED_UNICODE);
    return [$category, $json === false ? null : $json];
  }

  /** كمية صالحة: عدد صحيح صفر أو أكثر، لا سالب ولا كسر */
  public static function isValidQuantity($value): bool
  {
    if (is_int($value)) {
      return $value >= 0 && $value <= 2000000000;
    }
    if (!is_string($value)) {
      return false;
    }
    $value = trim($value);
    return preg_match('/^\d{1,10}$/', $value) === 1
      && (int)$value <= 2000000000;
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
    if (!self::isValidQuantity($data['quantity'] ?? null)
        || !self::isValidQuantity($data['min_quantity'] ?? null)) {
      return false;
    }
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
    if (!self::isValidQuantity($data['quantity'] ?? null)
        || !self::isValidQuantity($data['min_quantity'] ?? null)) {
      return false;
    }
    // مواصفات القطعة الحالية من القاعدة نفسها (مو من النموذج)
    // عشان تغيير التصنيف ما يمسحها: تندمج تحت حقول التصنيف الجديد.
    $existingSpecs = null;
    if ($this->ensureSchema()) {
      try {
        $this->db->query("SELECT specs FROM spare_parts WHERE id = :id LIMIT 1");
        $this->db->bind(':id', (int)($data['id'] ?? 0));
        $row = $this->db->single();
        $existingSpecs = $row->specs ?? null;
      } catch (Throwable $e) {
        $existingSpecs = null;
      }
    }
    [$category, $specsJson] = $this->categoryAndSpecsJson($data, $existingSpecs);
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
            specs = :specs{$this->updatedAtTouchSql()}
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
            description = :desc{$this->updatedAtTouchSql()}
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

    // إنشاء جدول التوافق قبل المعاملة: CREATE يسبب commit ضمني بـ MySQL
    $hasCompat = false;
    try { $hasCompat = $this->ensureCompatSchema(); } catch (Throwable $e) {}
    try {
      $this->db->beginTransaction();

      if ($hasCompat) {
        $this->db->query("DELETE FROM spare_part_compat WHERE part_id = :id");
        $this->db->bind(':id', $id);
        $this->db->execute();
      }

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
        COALESCE(SUM(CASE WHEN " . self::outOfStockSql() . " THEN 1 ELSE 0 END), 0) AS out_count,
        COALESCE(SUM(CASE WHEN " . self::lowStockSql() . " THEN 1 ELSE 0 END), 0) AS low_count
      FROM spare_parts
      WHERE location_id = :loc
    ");
    $this->db->bind(':loc', (int)$locationId);
    return $this->db->single();
  }

  /* =========================
     Quick adjust
  ========================= */

  /**
   * توريد/صرف ذري: الصرف أكبر من الرصيد ينرفض كاملاً — لا كمية
   * تنقص جزئياً، لا رصيد سالب، ولا حركة وهمية تنسجل.
   * لو مررت $note تنسجل الحركة بنفس المعاملة مع تعديل الكمية.
   * يرجع ['ok'=>bool, 'error'=>''|'invalid'|'not_found'|'insufficient'|'db',
   *       'before'=>int, 'after'=>int]
   */
  public function adjustQuantity($id, $delta, $locationId = null, $note = null, $createdBy = null): array
  {
    $id = (int)$id;
    $delta = (int)$delta;
    if ($id <= 0 || $delta === 0) {
      return ['ok' => false, 'error' => 'invalid', 'before' => 0, 'after' => 0];
    }
    // جدول الحركات ينبني قبل المعاملة (DDL يسبب commit ضمني)
    if ($note !== null) {
      $this->ensureStocktakeSchema();
    }
    try {
      $this->db->beginTransaction();
      $this->db->query("SELECT quantity FROM spare_parts WHERE id = :id LIMIT 1 FOR UPDATE");
      $this->db->bind(':id', $id);
      $part = $this->db->single();
      if (!$part) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'not_found', 'before' => 0, 'after' => 0];
      }
      $before = (int)$part->quantity;
      $after = $before + $delta;
      if ($after < 0) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'insufficient', 'before' => $before, 'after' => $before];
      }
      if ($after > 2000000000) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'invalid', 'before' => $before, 'after' => $before];
      }
      $this->db->query("UPDATE spare_parts SET quantity = :qty" . $this->updatedAtTouchSql() . " WHERE id = :id LIMIT 1");
      $this->db->bind(':qty', $after);
      $this->db->bind(':id', $id);
      $this->db->execute();
      if ($note !== null) {
        $this->db->query("
          INSERT INTO spare_movements (spare_part_id, location_id, delta, note, created_by, created_at)
          VALUES (:pid, :loc, :delta, :note, :uid, NOW())
        ");
        $this->db->bind(':pid', $id);
        $this->db->bind(':loc', !empty($locationId) ? (int)$locationId : null);
        $this->db->bind(':delta', $delta);
        $this->db->bind(':note', (string)$note);
        $this->db->bind(':uid', !empty($createdBy) ? (int)$createdBy : null);
        $this->db->execute();
      }
      $this->db->commit();
      return ['ok' => true, 'error' => '', 'before' => $before, 'after' => $after];
    } catch (Throwable $e) {
      try { $this->db->rollBack(); } catch (Throwable $t) {}
      error_log('[SparePart::adjustQuantity] ' . $e->getMessage());
      return ['ok' => false, 'error' => 'db', 'before' => 0, 'after' => 0];
    }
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
  $this->db->query("UPDATE spare_parts SET location_id = :to_loc" . $this->updatedAtTouchSql() . " WHERE id = :id LIMIT 1");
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
        COALESCE(NULLIF(u.name, ''), NULLIF(u.username, ''), 'غير معروف') AS user_name,
        COALESCE(NULLIF(l.name_ar, ''), NULLIF(l.name_en, ''), 'غير محدد') AS location_name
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
        'location' => (string)($r->location_name ?? 'غير محدد'),
        'user'     => (string)($r->user_name ?? 'غير معروف'),
        'note'     => (string)($r->note ?? ''),
      ];
    }
    return $out;
  }

  /* =========================
     توافق القطعة مع أنواع الأجهزة
     spare_part_compat: part_id + spec_id (نوع جهاز) + note
     الربط يدوي مؤكد بس؛ الاقتراحات ما تنحفظ إلا بضغطة تأكيد.
  ========================= */

  public function ensureCompatSchema(): bool
  {
    if (self::$compatSchemaChecked) {
      return self::$compatSchemaReady;
    }
    if (session_status() === PHP_SESSION_ACTIVE
        && (time() - (int)($_SESSION['_spare_compat_schema_checked'] ?? 0)) < 3600) {
      self::$compatSchemaChecked = true;
      self::$compatSchemaReady = true;
      return true;
    }
    try {
      if (!$this->tableExists('spare_parts') || !$this->tableExists('device_specs')) {
        return false;
      }
      $this->db->query("CREATE TABLE IF NOT EXISTS `spare_part_compat` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `part_id` INT UNSIGNED NOT NULL,
        `spec_id` INT UNSIGNED NOT NULL,
        `note` VARCHAR(255) NOT NULL DEFAULT '',
        `created_by` INT UNSIGNED NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY `uq_spare_compat_part_spec` (`part_id`, `spec_id`),
        KEY `idx_spare_compat_spec` (`spec_id`),
        KEY `idx_spare_compat_part` (`part_id`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
      $ok = (bool)$this->db->execute() && $this->tableExists('spare_part_compat');
      self::$compatSchemaChecked = true;
      self::$compatSchemaReady = $ok;
      if ($ok && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_spare_compat_schema_checked'] = time();
      }
      return $ok;
    } catch (Throwable $e) {
      error_log('[SparePart::ensureCompatSchema] ' . $e->getMessage());
      return false;
    }
  }

  private function columnExists(string $table, string $column): bool
  {
    try {
      $this->db->query("SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t
                          AND COLUMN_NAME = :c LIMIT 1");
      $this->db->bind(':t', $table);
      $this->db->bind(':c', $column);
      return (bool)$this->db->single();
    } catch (Throwable $e) {
      return false;
    }
  }

  /**
   * نطاق عدّ أجهزة التوافق للمستخدم الحالي — نفس قواعد صفحات الأقسام:
   * - الأصول: كل المواقع | مواقع محددة وفروعها + عهدتي | عهدتي فقط.
   * - المعامل/القاعات: التقييد عند اختيار مواقع محددة بس (وضع «عهدتي»
   *   ما يخفيها)، والقاعات تشمل قاعات مبنى مصرح به.
   * - كل قسم بصلاحية عرضه؛ بدونها عدّاده صفر ولا يُحسب أصلاً.
   * partial = العدد ما يمثل كل المواقع/الأقسام، فينعرض موسوماً كذا.
   */
  public function compatCountScope(): array
  {
    if (is_array($this->compatScopeCache)) {
      return $this->compatScopeCache;
    }
    $can = static fn(string $perm): bool => !function_exists('can') || can($perm);
    $assetLocs = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
    $mode = 'all';
    $rootIds = [];
    try {
      if (!(function_exists('isSuperAdmin') && isSuperAdmin())) {
        if (!class_exists('RolePermission') && defined('APPROOT')
            && is_file(APPROOT . '/models/RolePermission.php')) {
          require_once APPROOT . '/models/RolePermission.php';
        }
        if (class_exists('RolePermission')) {
          $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user'));
          $roleScope = (new RolePermission())->getRoleScope((string)$role);
          $mode = (string)($roleScope['mode'] ?? 'all');
          $rootIds = array_map('intval', (array)($roleScope['location_ids'] ?? []));
        } elseif (is_array($assetLocs)) {
          // ما قدرنا نقرأ النطاق: إغلاق لا فتح
          $mode = 'locations';
        }
      }
    } catch (Throwable $e) {
      $mode = 'locations';
      $rootIds = [];
    }

    $labLocs = null;
    $roomLocs = null;
    if ($mode === 'locations') {
      $labLocs = [];
      try {
        if (!class_exists('Lab') && defined('APPROOT') && is_file(APPROOT . '/models/Lab.php')) {
          require_once APPROOT . '/models/Lab.php';
        }
        if (class_exists('Lab')) {
          $labLocs = (new Lab())->allowedLocationIdsForCurrentUser();
        }
      } catch (Throwable $e) {
        $labLocs = [];
      }
      if ($assetLocs === null) {
        $roomLocs = null;
      } elseif ($assetLocs === []) {
        $roomLocs = [];
      } else {
        $extra = [];
        try {
          if (!class_exists('Classroom') && defined('APPROOT')
              && is_file(APPROOT . '/models/Classroom.php')) {
            require_once APPROOT . '/models/Classroom.php';
          }
          if (class_exists('Classroom')) {
            $extra = (new Classroom())->classroomLocationIdsForBuildingScope($rootIds);
          }
        } catch (Throwable $e) {
          $extra = [];
        }
        $roomLocs = array_values(array_unique(array_merge(array_map('intval', $assetLocs), $extra)));
      }
    }

    $scope = [
      'can_labs' => $can('labs.view'),
      'can_classrooms' => $can('classrooms.view'),
      'can_places' => $can('warehouses_offices.view'),
      'can_assets' => $can('assets.view'),
      'lab_locs' => $labLocs,
      'room_locs' => $roomLocs,
      'asset_locs' => $assetLocs,
      'uid' => (int)($_SESSION['user_id'] ?? 0),
    ];
    $scope['partial'] = !$scope['can_labs'] || !$scope['can_classrooms'] || !$scope['can_places'] || !$scope['can_assets']
      || $labLocs !== null || $roomLocs !== null || $assetLocs !== null;
    return $this->compatScopeCache = $scope;
  }

  /** شرط موقع معمل/قاعة بعدّ التوافق: موقعه داخل النطاق، أو غير مزامَن ومقرّه كاملاً مصرح */
  private function compatPlaceScopeSql(string $alias, string $table, ?array $locs, array &$binds, string $prefix): string
  {
    if ($locs === null) {
      return '';
    }
    $clean = array_values(array_unique(array_filter(array_map('intval', $locs), fn($v) => $v > 0)));
    if ($clean === []) {
      return ' AND 1=0';
    }
    $inList = function (string $tag) use (&$binds, $prefix, $clean): string {
      $ph = [];
      foreach ($clean as $i => $lid) {
        $key = ':' . $prefix . '_' . $tag . $i;
        $ph[] = $key;
        $binds[$key] = $lid;
      }
      return implode(',', $ph);
    };
    $conds = [];
    if ($this->columnExists($table, 'location_id')) {
      $conds[] = "{$alias}.location_id IN (" . $inList('loc') . ')';
      if ($this->columnExists($table, 'campus') && $this->tableExists('locations')) {
        $conds[] = "(({$alias}.location_id IS NULL OR {$alias}.location_id = 0)"
          . " AND EXISTS (SELECT 1 FROM locations {$prefix}_root"
          . " WHERE ({$prefix}_root.parent_id IS NULL OR {$prefix}_root.parent_id = 0)"
          . " AND TRIM({$prefix}_root.name_ar) = TRIM({$alias}.campus)"
          . " AND {$prefix}_root.id IN (" . $inList('root') . ')))';
      }
    }
    return $conds === [] ? ' AND 1=0' : ' AND (' . implode(' OR ', $conds) . ')';
  }

  /**
   * أعداد أجهزة النوع ضمن نطاق المستخدم وصلاحيات أقسامه:
   * معامل/قاعات/أصول (صفر لو الجدول أو العمود ناقص أو بلا صلاحية القسم).
   * مجموعات المعامل كميات مجمعة بلا أرقام تسلسلية، فما تنخصم منها
   * نسخة مكررة مع أصل/قاعة؛ الخصم المؤكد بالتسلسلي بين الأصول
   * والقاعات بس (dedupeCompatCounts).
   */
  private function specCountSql(string $alias, array $scope, array &$binds): array
  {
    $labs = '0';
    if (!empty($scope['can_labs']) && $this->tableExists('lab_device_groups')
        && $this->columnExists('lab_device_groups', 'spec_id')) {
      if ($this->tableExists('labs')) {
        $placeSql = $this->compatPlaceScopeSql('lb', 'labs', $scope['lab_locs'], $binds, 'cmp_lab');
        $labs = "(SELECT COALESCE(SUM(g.device_count),0) FROM lab_device_groups g"
          . " JOIN labs lb ON lb.id = g.lab_id WHERE g.spec_id = {$alias}.id{$placeSql})";
      } elseif ($scope['lab_locs'] === null) {
        $labs = "(SELECT COALESCE(SUM(g.device_count),0) FROM lab_device_groups g WHERE g.spec_id = {$alias}.id)";
      }
    }

    $assets = '0';
    if (!empty($scope['can_assets']) && $this->tableExists('assets')
        && $this->columnExists('assets', 'spec_id')) {
      $assetSql = '';
      if (is_array($scope['asset_locs'])) {
        $clean = array_values(array_unique(array_filter(array_map('intval', $scope['asset_locs']), fn($v) => $v > 0)));
        if ($clean === []) {
          if ($this->columnExists('assets', 'assigned_to')) {
            $binds[':cmp_asset_uid'] = (int)$scope['uid'];
            $assetSql = ' AND a.assigned_to = :cmp_asset_uid';
          } else {
            $assetSql = ' AND 1=0';
          }
        } else {
          $conds = [];
          if ($this->columnExists('assets', 'location_id')) {
            $ph = [];
            foreach ($clean as $i => $lid) {
              $ph[] = ':cmp_asset_loc' . $i;
              $binds[':cmp_asset_loc' . $i] = $lid;
            }
            $conds[] = 'a.location_id IN (' . implode(',', $ph) . ')';
          }
          if ($this->columnExists('assets', 'assigned_to')) {
            $binds[':cmp_asset_uid'] = (int)$scope['uid'];
            $conds[] = 'a.assigned_to = :cmp_asset_uid';
          }
          $assetSql = $conds === [] ? ' AND 1=0' : ' AND (' . implode(' OR ', $conds) . ')';
        }
      }
      $assets = "(SELECT COUNT(*) FROM assets a WHERE a.spec_id = {$alias}.id{$assetSql})";
    }

    $rooms = '0';
    $places = '0';
    if ($this->tableExists('classroom_items')
        && $this->columnExists('classroom_items', 'spec_id')) {
      $unlinked = $this->columnExists('classroom_items', 'spec_unlinked')
        ? ' AND (ci.spec_unlinked IS NULL OR ci.spec_unlinked = 0)' : '';
      if ($this->tableExists('classrooms')) {
        $hasPt = $this->columnExists('classrooms', 'place_type');
        $mk = function (string $typeCond, string $prefix) use ($alias, $scope, &$binds, $unlinked): string {
          $placeSql = $this->compatPlaceScopeSql('cr', 'classrooms', $scope['room_locs'], $binds, $prefix);
          return "(SELECT COALESCE(SUM(CASE WHEN ci.quantity > 0 THEN ci.quantity ELSE 0 END),0)"
            . " FROM classroom_items ci JOIN classrooms cr ON cr.id = ci.classroom_id"
            . " WHERE ci.spec_id = {$alias}.id{$unlinked} AND {$typeCond}{$placeSql})";
        };
        if (!empty($scope['can_classrooms'])) {
          $rooms = $mk($hasPt ? "COALESCE(NULLIF(cr.place_type,''),'classroom') = 'classroom'" : '1=1', 'cmp_room');
        }
        if (!empty($scope['can_places']) && $hasPt) {
          $places = $mk("cr.place_type IN ('warehouse','office')", 'cmp_place');
        }
      } elseif (!empty($scope['can_classrooms']) && $scope['room_locs'] === null) {
        $rooms = "(SELECT COALESCE(SUM(CASE WHEN ci.quantity > 0 THEN ci.quantity ELSE 0 END),0)"
          . " FROM classroom_items ci WHERE ci.spec_id = {$alias}.id{$unlinked})";
      }
    }
    return [$labs, $assets, $rooms, $places];
  }

  /** هل الأصل داخل نطاق العدّ؟ (نفس شرط SQL فوق، لخصم التكرار) */
  private function compatAssetVisible($row, array $scope): bool
  {
    if (empty($scope['can_assets'])) return false;
    if ($scope['asset_locs'] === null) return true;
    if ((int)$scope['uid'] > 0 && (int)($row->assigned_to ?? 0) === (int)$scope['uid']) return true;
    $locId = (int)($row->location_id ?? 0);
    return $locId > 0 && in_array($locId, array_map('intval', (array)$scope['asset_locs']), true);
  }

  /** هل القاعة داخل نطاق العدّ؟ $campusRootIds: اسم المقر => معرف موقع جذره */
  private function compatRoomVisible($row, array $scope, array $campusRootIds): bool
  {
    $isPlace = in_array((string)($row->place_type ?? 'classroom'), ['warehouse', 'office'], true);
    if ($isPlace ? empty($scope['can_places']) : empty($scope['can_classrooms'])) return false;
    if ($scope['room_locs'] === null) return true;
    $allowed = array_map('intval', (array)$scope['room_locs']);
    $locId = (int)($row->location_id ?? 0);
    if ($locId > 0) return in_array($locId, $allowed, true);
    $rootId = (int)($campusRootIds[trim((string)($row->campus ?? ''))] ?? 0);
    return $rootId > 0 && in_array($rootId, $allowed, true);
  }

  /**
   * خصم النسخ المكررة المؤكدة من عدّادات الصفوف: نفس الرقم التسلسلي
   * الحقيقي ونفس النوع بأصل وعنصر قاعة (أو أصلين/عنصرين) ينحسب مرة
   * وحدة ضمن ما يشوفه المستخدم، والزائدة تنخصم من عدّاد مصدرها —
   * نفس قاعدة DeviceSpec::duplicateExtras بصفحة أنواع الأجهزة.
   */
  private function dedupeCompatCounts(array $rows, array $scope): array
  {
    if ($rows === []) return $rows;
    $specIds = [];
    $rowById = [];
    foreach ($rows as $row) {
      $sid = (int)($row->spec_id ?? $row->id ?? 0);
      $row->duplicate_deduct = 0;
      if ($sid > 0) {
        $specIds[$sid] = $sid;
        $rowById[$sid] = $row;
      }
    }
    if ($specIds === []) return $rows;
    try {
      if (!class_exists('DeviceSpec') && defined('APPROOT')
          && is_file(APPROOT . '/models/DeviceSpec.php')) {
        require_once APPROOT . '/models/DeviceSpec.php';
      }
      if (!class_exists('DeviceSpec') || !method_exists('DeviceSpec', 'duplicateExtras')) {
        return $rows;
      }
      $in = implode(',', array_map('intval', $specIds));
      $occurrences = [];
      if (!empty($scope['can_assets']) && $this->tableExists('assets')
          && $this->columnExists('assets', 'spec_id')
          && $this->columnExists('assets', 'serial_no')) {
        $locCol = $this->columnExists('assets', 'location_id') ? 'location_id' : 'NULL AS location_id';
        $asgCol = $this->columnExists('assets', 'assigned_to') ? 'assigned_to' : 'NULL AS assigned_to';
        $this->db->query("SELECT id, spec_id, serial_no, {$locCol}, {$asgCol} FROM assets"
          . " WHERE spec_id IN ({$in})");
        foreach ($this->db->resultSet() ?: [] as $a) {
          if (!$this->compatAssetVisible($a, $scope)) continue;
          $occurrences[] = [
            'kind' => 'asset', 'spec_id' => (int)$a->spec_id,
            'serial' => trim((string)($a->serial_no ?? '')),
            'asset_id' => (int)$a->id, 'item_id' => 0, 'quantity' => 1,
          ];
        }
      }
      if ((!empty($scope['can_classrooms']) || !empty($scope['can_places']))
          && $this->tableExists('classroom_items')
          && $this->tableExists('classrooms')
          && $this->columnExists('classroom_items', 'spec_id')
          && $this->columnExists('classroom_items', 'serial')) {
        $campusRootIds = [];
        if (is_array($scope['room_locs']) && $this->tableExists('locations')) {
          $this->db->query("SELECT id, name_ar FROM locations"
            . " WHERE parent_id IS NULL OR parent_id = 0");
          foreach ($this->db->resultSet() ?: [] as $loc) {
            $campusRootIds[trim((string)$loc->name_ar)] = (int)$loc->id;
          }
        }
        $unlinked = $this->columnExists('classroom_items', 'spec_unlinked')
          ? ' AND (ci.spec_unlinked IS NULL OR ci.spec_unlinked = 0)' : '';
        $locCol = $this->columnExists('classrooms', 'location_id') ? 'cr.location_id AS location_id' : 'NULL AS location_id';
        $campusCol = $this->columnExists('classrooms', 'campus') ? 'cr.campus AS campus' : "'' AS campus";
        $ptCol = $this->columnExists('classrooms', 'place_type') ? 'cr.place_type AS place_type' : "'classroom' AS place_type";
        $this->db->query("SELECT ci.id, ci.classroom_id, ci.spec_id, ci.serial, ci.quantity,"
          . " {$locCol}, {$campusCol}, {$ptCol}"
          . " FROM classroom_items ci JOIN classrooms cr ON cr.id = ci.classroom_id"
          . " WHERE ci.spec_id IN ({$in}){$unlinked}");
        foreach ($this->db->resultSet() ?: [] as $ci) {
          if (!$this->compatRoomVisible($ci, $scope, $campusRootIds)) continue;
          $occurrences[] = [
            'kind' => in_array((string)($ci->place_type ?? ''), ['warehouse', 'office'], true) ? 'place' : 'classroom',
            'spec_id' => (int)$ci->spec_id,
            'serial' => trim((string)($ci->serial ?? '')),
            'asset_id' => 0, 'item_id' => (int)$ci->id,
            'classroom_id' => (int)$ci->classroom_id,
            'quantity' => max(0, (int)$ci->quantity),
          ];
        }
      }
      foreach ((DeviceSpec::duplicateExtras($occurrences)['extras'] ?? []) as $extra) {
        $row = $rowById[(int)($extra['spec_id'] ?? 0)] ?? null;
        if ($row === null) continue;
        $row->duplicate_deduct++;
        if (($extra['kind'] ?? '') === 'asset') {
          $row->assets_count = max(0, (int)($row->assets_count ?? 0) - 1);
        } elseif (($extra['kind'] ?? '') === 'place') {
          $row->place_devices = max(0, (int)($row->place_devices ?? 0) - 1);
        } else {
          $row->classroom_devices = max(0, (int)($row->classroom_devices ?? 0) - 1);
        }
      }
    } catch (Throwable $e) {
      error_log('[SparePart::dedupeCompatCounts] ' . $e->getMessage());
    }
    return $rows;
  }

  /** أنواع الأجهزة المتوافقة المؤكدة لقطعة، مع أعداد أجهزتها ضمن نطاق المستخدم */
  public function getCompatForPart(int $partId): array
  {
    if ($partId <= 0 || !$this->ensureCompatSchema()) {
      return [];
    }
    try {
      $scope = $this->compatCountScope();
      $binds = [];
      [$labs, $assets, $rooms, $places] = $this->specCountSql('ds', $scope, $binds);
      $this->db->query("
        SELECT c.id AS compat_id, c.note AS compat_note, c.created_at AS compat_created_at,
               ds.id AS spec_id, ds.name, ds.brand, ds.type, ds.cpu, ds.gpu,
               ds.ram, ds.storage, ds.psu, ds.network,
               {$labs} AS labs_devices, {$assets} AS assets_count,
               {$rooms} AS classroom_devices, {$places} AS place_devices
        FROM spare_part_compat c
        INNER JOIN device_specs ds ON ds.id = c.spec_id
        WHERE c.part_id = :pid
        ORDER BY ds.name ASC
      ");
      $this->db->bind(':pid', $partId);
      foreach ($binds as $k => $v) $this->db->bind($k, $v);
      return $this->dedupeCompatCounts($this->db->resultSet() ?: [], $scope);
    } catch (Throwable $e) {
      return [];
    }
  }

  /**
   * قطع الغيار المتوافقة المؤكدة مع نوع جهاز، مع المخزون.
   * $allowedLocationIds: null = الكل، مصفوفة = مواقعها + بلا موقع.
   */
  public function getCompatPartsForSpec(int $specId, ?array $allowedLocationIds = null): array
  {
    if ($specId <= 0 || !$this->ensureCompatSchema()) {
      return [];
    }
    try {
      $scopeSql = '';
      $binds = [];
      if (is_array($allowedLocationIds) && $allowedLocationIds !== []) {
        $ph = [];
        foreach (array_values(array_unique(array_map('intval', $allowedLocationIds))) as $i => $lid) {
          if ($lid <= 0) continue;
          $ph[] = ':compat_loc' . $i;
          $binds[':compat_loc' . $i] = $lid;
        }
        if ($ph !== []) {
          $scopeSql = ' AND (sp.location_id IS NULL OR sp.location_id = 0 OR sp.location_id IN ('
            . implode(',', $ph) . '))';
        }
      }
      $this->db->query("
        SELECT c.id AS compat_id, c.note AS compat_note,
               sp.id, sp.name, sp.part_number, sp.quantity, sp.min_quantity,
               sp.location_id, sp.description,
               l.name_ar AS location_name_ar, l.name_en AS location_name_en
        FROM spare_part_compat c
        INNER JOIN spare_parts sp ON sp.id = c.part_id
        LEFT JOIN locations l ON l.id = sp.location_id
        WHERE c.spec_id = :sid{$scopeSql}
        ORDER BY sp.name ASC
      ");
      $this->db->bind(':sid', $specId);
      foreach ($binds as $k => $v) {
        $this->db->bind($k, $v);
      }
      $rows = $this->db->resultSet() ?: [];
      // التصنيف/المواصفات قد لا يكونان موجودين قبل ترحيلهما
      if ($rows !== [] && $this->columnExists('spare_parts', 'category')) {
        $hasSpecs = $this->columnExists('spare_parts', 'specs');
        $this->db->query('SELECT id, category' . ($hasSpecs ? ', specs' : '')
          . ' FROM spare_parts WHERE id IN ('
          . implode(',', array_map(fn($r) => (int)$r->id, $rows)) . ')');
        $extra = [];
        foreach (($this->db->resultSet() ?: []) as $r) {
          $extra[(int)$r->id] = $r;
        }
        foreach ($rows as $r) {
          $r->category = $extra[(int)$r->id]->category ?? '';
          $r->specs = $extra[(int)$r->id]->specs ?? null;
        }
      }
      return $rows;
    } catch (Throwable $e) {
      return [];
    }
  }

  /**
   * روابط التوافق المؤكدة لفلتر القائمة، بدون إنشاء الجدول عند العرض.
   * يرجع صفاً لكل ربط: القطعة + نوع الجهاز، والكنترولر يقصر العدّ
   * والنتائج على قطع نطاق المستخدم.
   */
  public function getCompatLinksForFilter(): array
  {
    try {
      if (!$this->tableExists('spare_part_compat')
          || !$this->tableExists('device_specs')) {
        return [];
      }
      $this->db->query("
        SELECT c.part_id, c.spec_id, ds.name AS spec_name,
               ds.brand AS spec_brand, ds.type AS spec_type
        FROM spare_part_compat c
        INNER JOIN device_specs ds ON ds.id = c.spec_id
        ORDER BY ds.name ASC, c.part_id ASC
      ");
      return $this->db->resultSet() ?: [];
    } catch (Throwable $e) {
      return [];
    }
  }

  /** كل أنواع الأجهزة للاختيار والاقتراحات، مع أعدادها */
  public function getDeviceSpecsForCompat(): array
  {
    if (!$this->tableExists('device_specs')) {
      return [];
    }
    try {
      $scope = $this->compatCountScope();
      $binds = [];
      [$labs, $assets, $rooms, $places] = $this->specCountSql('ds', $scope, $binds);
      $this->db->query("
        SELECT ds.id AS spec_id, ds.name, ds.brand, ds.type, ds.cpu, ds.gpu,
               ds.ram, ds.storage, ds.psu, ds.network, ds.notes,
               {$labs} AS labs_devices, {$assets} AS assets_count,
               {$rooms} AS classroom_devices, {$places} AS place_devices
        FROM device_specs ds
        ORDER BY ds.name ASC
        LIMIT 1000
      ");
      foreach ($binds as $k => $v) $this->db->bind($k, $v);
      return $this->dedupeCompatCounts($this->db->resultSet() ?: [], $scope);
    } catch (Throwable $e) {
      return [];
    }
  }

  /** ربط مؤكد يدوياً (أو تأكيد اقتراح). يتحقق من وجود الطرفين. */
  public function addCompat(int $partId, int $specId, string $note = '', ?int $createdBy = null): bool
  {
    if ($partId <= 0 || $specId <= 0 || !$this->ensureCompatSchema()) {
      return false;
    }
    try {
      $this->db->query('SELECT id FROM spare_parts WHERE id = :id LIMIT 1');
      $this->db->bind(':id', $partId);
      if (!$this->db->single()) {
        return false;
      }
      $this->db->query('SELECT id FROM device_specs WHERE id = :id LIMIT 1');
      $this->db->bind(':id', $specId);
      if (!$this->db->single()) {
        return false;
      }
      $this->db->query("
        INSERT INTO spare_part_compat (part_id, spec_id, note, created_by)
        VALUES (:pid, :sid, :note, :uid)
        ON DUPLICATE KEY UPDATE note = VALUES(note)
      ");
      $this->db->bind(':pid', $partId);
      $this->db->bind(':sid', $specId);
      $this->db->bind(':note', mb_substr(trim($note), 0, 255));
      $this->db->bind(':uid', $createdBy !== null && $createdBy > 0 ? $createdBy : null);
      $ok = (bool)$this->db->execute();
      if ($ok) $this->touchPartUpdatedAt($partId);
      return $ok;
    } catch (Throwable $e) {
      return false;
    }
  }

  public function removeCompat(int $partId, int $specId): bool
  {
    if ($partId <= 0 || $specId <= 0 || !$this->ensureCompatSchema()) {
      return false;
    }
    try {
      $this->db->query('DELETE FROM spare_part_compat WHERE part_id = :pid AND spec_id = :sid LIMIT 1');
      $this->db->bind(':pid', $partId);
      $this->db->bind(':sid', $specId);
      $ok = (bool)$this->db->execute();
      if ($ok) $this->touchPartUpdatedAt($partId);
      return $ok;
    } catch (Throwable $e) {
      return false;
    }
  }

  /** تنظيف نص مطابقة الاقتراحات: حروف صغيرة ومسافات موحدة */
  private static function compatNorm($value): string
  {
    $v = mb_strtolower(trim((string)$value));
    $v = str_replace(['m.2', 'm-2'], 'm2', $v);
    return trim(preg_replace('/\s+/u', ' ', $v) ?? '');
  }

  /**
   * اقتراحات توافق من تصنيف القطعة ومواصفاتها مقابل مواصفات نوع الجهاز.
   * اقتراح بس — ما يرتبط شي إلا بتأكيد المستخدم.
   * كل نتيجة: ['spec' => object, 'reasons' => [['key'=>..,'value'=>..]], 'score'=>int]
   */
  public static function suggestCompatSpecs($part, string $category, array $specsList, array $linkedSpecIds = []): array
  {
    $category = self::normalizeCategory($category);
    $partSpecs = self::decodeSpecs(is_object($part) ? ($part->specs_array ?? $part->specs ?? null) : ($part['specs'] ?? null));
    $partName = self::compatNorm(is_object($part) ? ($part->name ?? '') : ($part['name'] ?? ''));
    $linked = array_map('intval', $linkedSpecIds);
    $out = [];

    $generation = '';
    if ($category === 'memory') {
      $genRaw = self::compatNorm(($partSpecs['generation'] ?? '') . ' ' . $partName);
      if (preg_match('/\b(lpddr[45]|ddr[345])\b/', $genRaw, $m)) {
        $generation = $m[1];
      }
    }
    $interface = self::compatNorm($partSpecs['interface'] ?? '');
    $storageType = self::compatNorm($partSpecs['storage_type'] ?? '');
    $wattage = 0;
    if ($category === 'power' && preg_match('/(\d{2,4})/', (string)($partSpecs['wattage'] ?? ''), $m)) {
      $wattage = (int)$m[1];
    }
    $speed = self::compatNorm($partSpecs['speed'] ?? '');
    $formFactor = self::compatNorm($partSpecs['form_factor'] ?? '');
    $component = self::compatNorm($partSpecs['component_type'] ?? '');

    foreach ($specsList as $spec) {
      $sid = (int)($spec->spec_id ?? $spec->id ?? 0);
      if ($sid <= 0 || in_array($sid, $linked, true)) {
        continue;
      }
      $ram = self::compatNorm($spec->ram ?? '');
      $storage = self::compatNorm($spec->storage ?? '');
      $psu = self::compatNorm($spec->psu ?? '');
      $network = self::compatNorm($spec->network ?? '');
      $reasons = [];
      $score = 0;

      if ($category === 'memory' && $generation !== ''
          && preg_match('/\b' . preg_quote($generation, '/') . '\b/', $ram)) {
        $reasons[] = ['key' => 'ram_generation', 'value' => mb_strtoupper($generation)];
        $score += 50;
      }
      if ($category === 'storage') {
        $wantsNvme = str_contains($interface, 'nvme') || str_contains($interface, 'm2')
          || str_contains($storageType, 'nvme');
        $wantsSata = str_contains($interface, 'sata');
        $specNvme = str_contains($storage, 'nvme') || str_contains($storage, 'm2')
          || str_contains($storage, 'pcie');
        $specSata = str_contains($storage, 'sata') || str_contains($storage, 'hdd');
        if ($wantsNvme && $specNvme) {
          $reasons[] = ['key' => 'storage_interface', 'value' => 'NVMe / M.2'];
          $score += 50;
        } elseif ($wantsSata && $specSata) {
          $reasons[] = ['key' => 'storage_interface', 'value' => 'SATA'];
          $score += 50;
        } elseif ($storageType === 'hdd' && str_contains($storage, 'hdd')) {
          $reasons[] = ['key' => 'storage_type', 'value' => 'HDD'];
          $score += 40;
        } elseif ($storageType === 'ssd' && str_contains($storage, 'ssd') && !$specNvme) {
          $reasons[] = ['key' => 'storage_type', 'value' => 'SSD'];
          $score += 30;
        }
      }
      if ($category === 'power' && $wattage > 0
          && preg_match('/(\d{2,4})\s*w/', $psu, $m) && (int)$m[1] > 0
          && $wattage >= (int)$m[1]) {
        $reasons[] = ['key' => 'psu_wattage', 'value' => $wattage . 'W ≥ ' . (int)$m[1] . 'W'];
        $score += 40;
      }
      if ($category === 'network' && $speed !== '') {
        $speedAliases = [
          '1gbps' => ['1gbps', '1000mbps', 'gigabit', '1gbe'],
          '2.5gbps' => ['2.5gbps', '2500mbps'],
          '10gbps' => ['10gbps', '10000mbps'],
          '100mbps' => ['100mbps', 'fast ethernet'],
        ];
        foreach (($speedAliases[$speed] ?? [$speed]) as $alias) {
          if (str_contains(str_replace(' ', '', $network), str_replace(' ', '', $alias))) {
            $reasons[] = ['key' => 'network_speed', 'value' => (string)($partSpecs['speed'] ?? $speed)];
            $score += 40;
            break;
          }
        }
      }
      if ($category === 'internal') {
        if ($formFactor === 'm.2' || $formFactor === 'm2') {
          if (str_contains($storage, 'nvme') || str_contains($storage, 'm2')) {
            $reasons[] = ['key' => 'form_factor', 'value' => 'M.2'];
            $score += 40;
          }
        }
        $field = $component === 'gpu' ? self::compatNorm($spec->gpu ?? '')
          : ($component === 'cpu' ? self::compatNorm($spec->cpu ?? '') : '');
        if ($field !== '') {
          foreach (preg_split('/[^a-z0-9]+/', $partName) ?: [] as $token) {
            if (mb_strlen($token) >= 4 && str_contains($field, $token)) {
              $reasons[] = ['key' => 'component_match', 'value' => mb_strtoupper($component)];
              $score += 30;
              break;
            }
          }
        }
      }
      if ($category === 'screen') {
        $size = self::compatNorm($partSpecs['size'] ?? '');
        $hay = self::compatNorm(($spec->name ?? '') . ' ' . ($spec->type ?? '') . ' ' . ($spec->notes ?? ''));
        if ($size !== '' && str_contains($hay, $size)) {
          $reasons[] = ['key' => 'screen_size', 'value' => (string)($partSpecs['size'] ?? $size)];
          $score += 30;
        }
      }

      if ($reasons !== []) {
        $devices = (int)($spec->labs_devices ?? 0) + (int)($spec->assets_count ?? 0)
          + (int)($spec->classroom_devices ?? 0) + (int)($spec->place_devices ?? 0);
        $out[] = ['spec' => $spec, 'reasons' => $reasons, 'score' => $score, 'devices' => $devices];
      }
    }
    usort($out, fn($a, $b) => ($b['score'] <=> $a['score'])
      ?: (($b['devices'] <=> $a['devices'])
      ?: strnatcasecmp((string)($a['spec']->name ?? ''), (string)($b['spec']->name ?? ''))));
    return array_slice($out, 0, 12);
  }


  /* =========================
     جرد مخزون قطع الغيار
     جلسة جرد + بنودها: الكمية المسجلة لقطة عند البدء، والفعلي
     ينحفظ تقدماً، وما تتعدل الكميات إلا عند إنهاء الجلسة.
  ========================= */

  public function ensureStocktakeSchema(): bool
  {
    if (self::$stocktakeSchemaChecked) {
      return self::$stocktakeSchemaReady;
    }
    if (session_status() === PHP_SESSION_ACTIVE
        && (time() - (int)($_SESSION['_spare_stocktake_schema_checked_v2'] ?? 0)) < 3600) {
      self::$stocktakeSchemaChecked = true;
      self::$stocktakeSchemaReady = true;
      return true;
    }
    try {
      if (!$this->tableExists('spare_parts')) {
        return false;
      }
      $this->db->query("CREATE TABLE IF NOT EXISTS `spare_movements` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `spare_part_id` INT UNSIGNED NOT NULL,
        `location_id` INT UNSIGNED NULL,
        `delta` INT NOT NULL DEFAULT 0,
        `note` VARCHAR(255) NOT NULL DEFAULT '',
        `created_by` INT UNSIGNED NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY `idx_spare_movements_part` (`spare_part_id`),
        KEY `idx_spare_movements_created` (`created_at`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
      $this->db->execute();

      $this->db->query("CREATE TABLE IF NOT EXISTS `spare_stocktake_sessions` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `status` VARCHAR(20) NOT NULL DEFAULT 'open',
        `category_filter` VARCHAR(30) NOT NULL DEFAULT '',
        `location_id` INT NULL,
        `scope_json` TEXT NULL,
        `note` VARCHAR(255) NOT NULL DEFAULT '',
        `total_items` INT UNSIGNED NOT NULL DEFAULT 0,
        `counted_items` INT UNSIGNED NOT NULL DEFAULT 0,
        `matched_items` INT UNSIGNED NOT NULL DEFAULT 0,
        `short_items` INT UNSIGNED NOT NULL DEFAULT 0,
        `over_items` INT UNSIGNED NOT NULL DEFAULT 0,
        `short_qty` INT UNSIGNED NOT NULL DEFAULT 0,
        `over_qty` INT UNSIGNED NOT NULL DEFAULT 0,
        `version` INT UNSIGNED NOT NULL DEFAULT 1,
        `created_by` INT UNSIGNED NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        `completed_by` INT UNSIGNED NULL,
        `completed_at` TIMESTAMP NULL DEFAULT NULL,
        KEY `idx_spare_stocktake_status` (`status`),
        KEY `idx_spare_stocktake_created` (`created_at`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
      $this->db->execute();

      $this->db->query("CREATE TABLE IF NOT EXISTS `spare_stocktake_items` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        `session_id` INT UNSIGNED NOT NULL,
        `part_id` INT UNSIGNED NOT NULL,
        `part_name` VARCHAR(255) NOT NULL DEFAULT '',
        `part_number` VARCHAR(100) NOT NULL DEFAULT '',
        `category` VARCHAR(30) NOT NULL DEFAULT 'other',
        `location_id` INT UNSIGNED NULL,
        `location_name` VARCHAR(255) NOT NULL DEFAULT '',
        `expected_qty` INT NOT NULL DEFAULT 0,
        `actual_qty` INT NULL,
        `difference` INT NULL,
        `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
        `applied_delta` INT NOT NULL DEFAULT 0,
        `movement_id` INT UNSIGNED NULL,
        `counted_by` INT UNSIGNED NULL,
        `counted_at` TIMESTAMP NULL DEFAULT NULL,
        UNIQUE KEY `uq_spare_stocktake_session_part` (`session_id`, `part_id`),
        KEY `idx_spare_stocktake_items_session` (`session_id`),
        KEY `idx_spare_stocktake_items_part` (`part_id`)
      ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
      $ok = (bool)$this->db->execute()
        && $this->tableExists('spare_stocktake_sessions')
        && $this->tableExists('spare_stocktake_items');
      // ترحيل تلقائي: عمود نسخة الجلسة للقفل المتفائل (صفحة قديمة
      // ما تمسح حفظ زميلها). الجلسات الموجودة تبدأ من 1.
      if ($ok && !$this->columnExists('spare_stocktake_sessions', 'version')) {
        $this->db->query("ALTER TABLE `spare_stocktake_sessions`
          ADD COLUMN `version` INT UNSIGNED NOT NULL DEFAULT 1");
        $ok = (bool)$this->db->execute()
          && $this->columnExists('spare_stocktake_sessions', 'version');
      }
      self::$stocktakeSchemaChecked = true;
      self::$stocktakeSchemaReady = $ok;
      if ($ok && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_spare_stocktake_schema_checked_v2'] = time();
      }
      return $ok;
    } catch (Throwable $e) {
      error_log('[SparePart::ensureStocktakeSchema] ' . $e->getMessage());
      return false;
    }
  }

  /** ملخص بنود جلسة: مطابق/ناقص/زائد من المعدود بس */
  private function stocktakeSummaryFromItems(array $items): array
  {
    $summary = [
      'total' => count($items), 'counted' => 0, 'uncounted' => 0,
      'matched' => 0, 'short' => 0, 'over' => 0,
      'short_qty' => 0, 'over_qty' => 0,
    ];
    foreach ($items as $item) {
      if (($item->actual_qty ?? null) === null) {
        $summary['uncounted']++;
        continue;
      }
      $diff = (int)($item->difference ?? ((int)$item->actual_qty - (int)($item->expected_qty ?? 0)));
      $summary['counted']++;
      if ($diff === 0) {
        $summary['matched']++;
      } elseif ($diff < 0) {
        $summary['short']++;
        $summary['short_qty'] += abs($diff);
      } else {
        $summary['over']++;
        $summary['over_qty'] += $diff;
      }
    }
    return $summary;
  }

  private function updateStocktakeSummary(int $sessionId, array $summary): void
  {
    // كل حفظ/إنهاء يرفع نسخة الجلسة: أي صفحة مفتوحة من قبل
    // تصير قديمة وينرفض حفظها بدل ما يمسح شغل غيرها.
    $this->db->query("UPDATE spare_stocktake_sessions
      SET total_items = :total, counted_items = :counted,
          matched_items = :matched, short_items = :short,
          over_items = :over, short_qty = :short_qty, over_qty = :over_qty,
          version = version + 1
      WHERE id = :id LIMIT 1");
    $this->db->bind(':total', (int)$summary['total']);
    $this->db->bind(':counted', (int)$summary['counted']);
    $this->db->bind(':matched', (int)$summary['matched']);
    $this->db->bind(':short', (int)$summary['short']);
    $this->db->bind(':over', (int)$summary['over']);
    $this->db->bind(':short_qty', (int)$summary['short_qty']);
    $this->db->bind(':over_qty', (int)$summary['over_qty']);
    $this->db->bind(':id', $sessionId);
    $this->db->execute();
  }

  /**
   * بدء جلسة جرد بلقطة القطع الممررة (مفلترة ومقيدة بالنطاق بالكنترولر).
   * $meta: category_filter, location_id (0=الكل، -1=بلا موقع), scope_ids (?array), note, created_by
   * يرجع ['ok'=>bool, 'session_id'=>int,
   *        'error'=>''|'overlap'|'schema'|'db',
   *        'overlap_session_id'=>int, 'overlap_count'=>int]
   * جلسة مفتوحة تغطي أي قطعة من هذي تمنع البدء: جردين بنفس الوقت
   * على نفس القطع يطبقون تسويات فوق بعض ويمسحون حركات بعض.
   */
  public function createStocktakeSession(array $parts, array $meta): array
  {
    $fail = ['ok' => false, 'session_id' => 0, 'error' => 'db',
             'overlap_session_id' => 0, 'overlap_count' => 0];
    if ($parts === [] || !$this->ensureStocktakeSchema()) {
      $fail['error'] = 'schema';
      return $fail;
    }
    $partIds = [];
    foreach ($parts as $part) {
      $pid = (int)($part->id ?? 0);
      if ($pid > 0) {
        $partIds[$pid] = true;
      }
    }
    $partIds = array_keys($partIds);
    if ($partIds === []) {
      $fail['error'] = 'schema';
      return $fail;
    }
    $locked = false;
    try {
      // قفل اسمي يمنع بدء جلستين متداخلتين بنفس اللحظة: بدون
      // جلسة مفتوحة أصلاً ما فيه صف ينقفل بـ FOR UPDATE.
      $this->db->query("SELECT GET_LOCK('spare_stocktake_start', 5) AS got");
      $lockRow = $this->db->single();
      $locked = (int)($lockRow->got ?? 0) === 1;
      if (!$locked) {
        return $fail;
      }
      $scopeIds = $meta['scope_ids'] ?? null;
      $scopeJson = is_array($scopeIds)
        ? json_encode(array_values(array_unique(array_map('intval', $scopeIds))))
        : null;
      $this->db->beginTransaction();

      $placeholders = implode(',', array_fill(0, count($partIds), '?'));
      $this->db->query("
        SELECT s.id AS session_id, COUNT(DISTINCT i.part_id) AS overlap_count
        FROM spare_stocktake_sessions s
        INNER JOIN spare_stocktake_items i ON i.session_id = s.id
        WHERE s.status = 'open' AND i.part_id IN ({$placeholders})
        GROUP BY s.id
        ORDER BY s.id ASC
        LIMIT 1
      ");
      foreach ($partIds as $i => $pid) {
        $this->db->bind($i + 1, $pid);
      }
      $overlap = $this->db->single();
      if ($overlap) {
        $this->db->rollBack();
        return ['ok' => false, 'session_id' => 0, 'error' => 'overlap',
                'overlap_session_id' => (int)$overlap->session_id,
                'overlap_count' => (int)$overlap->overlap_count];
      }

      $this->db->query("INSERT INTO spare_stocktake_sessions
        (status, category_filter, location_id, scope_json, note, total_items, created_by)
        VALUES ('open', :category, :location_id, :scope_json, :note, :total, :created_by)");
      $this->db->bind(':category', self::normalizeCategory($meta['category_filter'] ?? ''));
      $locationFilter = (int)($meta['location_id'] ?? 0);
      $this->db->bind(':location_id', $locationFilter !== 0 ? $locationFilter : null);
      $this->db->bind(':scope_json', $scopeJson);
      $this->db->bind(':note', mb_substr(trim((string)($meta['note'] ?? '')), 0, 255));
      $this->db->bind(':total', count($parts));
      $createdBy = (int)($meta['created_by'] ?? 0);
      $this->db->bind(':created_by', $createdBy > 0 ? $createdBy : null);
      $this->db->execute();
      $sessionId = (int)$this->db->lastInsertId();
      if ($sessionId <= 0) {
        throw new RuntimeException('stocktake session insert failed');
      }

      foreach ($parts as $part) {
        $locName = trim((string)($part->location_name_ar ?? ''));
        if ($locName === '') {
          $locName = trim((string)($part->location_name_en ?? ''));
        }
        $this->db->query("INSERT INTO spare_stocktake_items
          (session_id, part_id, part_name, part_number, category,
           location_id, location_name, expected_qty)
          VALUES (:session_id, :part_id, :part_name, :part_number, :category,
                  :location_id, :location_name, :expected_qty)");
        $this->db->bind(':session_id', $sessionId);
        $this->db->bind(':part_id', (int)($part->id ?? 0));
        $this->db->bind(':part_name', mb_substr((string)($part->name ?? ''), 0, 255));
        $this->db->bind(':part_number', mb_substr((string)($part->part_number ?? ''), 0, 100));
        $category = self::normalizeCategory($part->category_key ?? ($part->category ?? ''));
        $this->db->bind(':category', $category !== '' ? $category : 'other');
        $partLoc = (int)($part->location_id ?? 0);
        $this->db->bind(':location_id', $partLoc > 0 ? $partLoc : null);
        $this->db->bind(':location_name', mb_substr($locName, 0, 255));
        $this->db->bind(':expected_qty', max(0, (int)($part->quantity ?? 0)));
        $this->db->execute();
      }
      $this->db->commit();
      return ['ok' => true, 'session_id' => $sessionId, 'error' => '',
              'overlap_session_id' => 0, 'overlap_count' => 0];
    } catch (Throwable $e) {
      try { $this->db->rollBack(); } catch (Throwable $t) {}
      error_log('[SparePart::createStocktakeSession] ' . $e->getMessage());
      return $fail;
    } finally {
      if ($locked) {
        try {
          $this->db->query("SELECT RELEASE_LOCK('spare_stocktake_start') AS released");
          $this->db->single();
        } catch (Throwable $t) {}
      }
    }
  }

  public function getStocktakeSessions(int $limit = 100): array
  {
    if (!$this->ensureStocktakeSchema()) {
      return [];
    }
    $limit = max(1, min(500, $limit));
    try {
      $this->db->query("
        SELECT s.*,
               COALESCE(NULLIF(cu.name,''), NULLIF(cu.username,''), '') AS creator_name,
               COALESCE(NULLIF(fu.name,''), NULLIF(fu.username,''), '') AS completer_name,
               COALESCE(NULLIF(l.name_ar,''), NULLIF(l.name_en,''), '') AS filter_location_name
        FROM spare_stocktake_sessions s
        LEFT JOIN users cu ON cu.id = s.created_by
        LEFT JOIN users fu ON fu.id = s.completed_by
        LEFT JOIN locations l ON l.id = s.location_id
        ORDER BY s.id DESC
        LIMIT :limit
      ");
      $this->db->bind(':limit', $limit);
      return $this->db->resultSet() ?: [];
    } catch (Throwable $e) {
      return [];
    }
  }

  public function getStocktakeSession(int $sessionId)
  {
    if ($sessionId <= 0 || !$this->ensureStocktakeSchema()) {
      return null;
    }
    try {
      $this->db->query("
        SELECT s.*,
               COALESCE(NULLIF(cu.name,''), NULLIF(cu.username,''), '') AS creator_name,
               COALESCE(NULLIF(fu.name,''), NULLIF(fu.username,''), '') AS completer_name,
               COALESCE(NULLIF(l.name_ar,''), NULLIF(l.name_en,''), '') AS filter_location_name
        FROM spare_stocktake_sessions s
        LEFT JOIN users cu ON cu.id = s.created_by
        LEFT JOIN users fu ON fu.id = s.completed_by
        LEFT JOIN locations l ON l.id = s.location_id
        WHERE s.id = :id
        LIMIT 1
      ");
      $this->db->bind(':id', $sessionId);
      return $this->db->single() ?: null;
    } catch (Throwable $e) {
      return null;
    }
  }

  public function getStocktakeItems(int $sessionId): array
  {
    if ($sessionId <= 0 || !$this->ensureStocktakeSchema()) {
      return [];
    }
    try {
      $this->db->query("
        SELECT i.*,
               sp.id AS current_part_id,
               sp.quantity AS current_qty,
               sp.location_id AS current_location_id,
               COALESCE(NULLIF(cl.name_ar,''), NULLIF(cl.name_en,''), '') AS current_location_name,
               COALESCE(NULLIF(u.name,''), NULLIF(u.username,''), '') AS counted_by_name
        FROM spare_stocktake_items i
        LEFT JOIN spare_parts sp ON sp.id = i.part_id
        LEFT JOIN locations cl ON cl.id = sp.location_id
        LEFT JOIN users u ON u.id = i.counted_by
        WHERE i.session_id = :session_id
        ORDER BY i.category ASC, i.part_name ASC, i.id ASC
      ");
      $this->db->bind(':session_id', $sessionId);
      return $this->db->resultSet() ?: [];
    } catch (Throwable $e) {
      return [];
    }
  }

  /**
   * حفظ تقدم العد: $counts[part_id] = كمية فعلية أو null (ما انعدت).
   * اللقطة (expected_qty) ثابتة من بدء الجلسة وما تتحدث أبداً،
   * والفرق دائماً الفعلي ناقص اللقطة — حركات المخزون أثناء العد
   * ما تنمسح ولا تغيّر أساس المقارنة.
   * $expectedVersion نسخة الجلسة اللي شافتها الصفحة: لو تغيرت
   * (زميل حفظ بعدها) ينرفض الحفظ كاملاً بدل ما يمسح شغله.
   */
  public function saveStocktakeCounts(int $sessionId, array $counts, ?int $userId, ?int $expectedVersion = null): array
  {
    if ($sessionId <= 0 || !$this->ensureStocktakeSchema()) {
      return ['ok' => false, 'error' => 'schema'];
    }
    try {
      $this->db->beginTransaction();
      $this->db->query("SELECT * FROM spare_stocktake_sessions WHERE id = :id LIMIT 1 FOR UPDATE");
      $this->db->bind(':id', $sessionId);
      $session = $this->db->single();
      if (!$session) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'not_found'];
      }
      if ((string)$session->status !== 'open') {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'closed'];
      }
      $version = (int)($session->version ?? 1);
      if ($expectedVersion === null || $expectedVersion !== $version) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'stale', 'version' => $version];
      }

      $saved = 0;
      foreach ($counts as $partId => $actual) {
        $partId = (int)$partId;
        if ($partId <= 0) {
          continue;
        }
        $this->db->query("
          SELECT i.id, i.expected_qty
          FROM spare_stocktake_items i
          WHERE i.session_id = :session_id AND i.part_id = :part_id
          LIMIT 1 FOR UPDATE
        ");
        $this->db->bind(':session_id', $sessionId);
        $this->db->bind(':part_id', $partId);
        $item = $this->db->single();
        if (!$item) {
          continue;
        }
        $expected = (int)$item->expected_qty;
        if ($actual === null) {
          $difference = null;
          $status = 'pending';
        } else {
          $actual = max(0, (int)$actual);
          $difference = $actual - $expected;
          $status = $difference === 0 ? 'matched' : ($difference < 0 ? 'short' : 'over');
        }
        // expected_qty ما يدخل بالتحديث: اللقطة ثابتة
        $this->db->query("UPDATE spare_stocktake_items
          SET actual_qty = :actual,
              difference = :difference, status = :status,
              counted_by = :counted_by,
              counted_at = " . ($actual === null ? 'NULL' : 'NOW()') . "
          WHERE id = :id LIMIT 1");
        $this->db->bind(':actual', $actual);
        $this->db->bind(':difference', $difference);
        $this->db->bind(':status', $status);
        $this->db->bind(':counted_by', $actual !== null && $userId !== null && $userId > 0 ? $userId : null);
        $this->db->bind(':id', (int)$item->id);
        $this->db->execute();
        $saved++;
      }

      $this->db->query("SELECT actual_qty, expected_qty, difference
                        FROM spare_stocktake_items WHERE session_id = :session_id");
      $this->db->bind(':session_id', $sessionId);
      $summary = $this->stocktakeSummaryFromItems($this->db->resultSet() ?: []);
      $this->updateStocktakeSummary($sessionId, $summary);
      $this->db->commit();
      return ['ok' => true, 'saved' => $saved, 'summary' => $summary,
              'version' => $version + 1];
    } catch (Throwable $e) {
      try { $this->db->rollBack(); } catch (Throwable $t) {}
      error_log('[SparePart::saveStocktakeCounts] ' . $e->getMessage());
      return ['ok' => false, 'error' => 'db'];
    }
  }

  /**
   * إنهاء الجرد وتطبيق التسويات بدون مسح حركات صارت أثناء العد:
   * النهائي = المعدود + (الحالي - اللقطة)، فالتوريد/الصرف اللي
   * صار بعد بدء الجرد يبقى محسوب، وحركة التسوية المسجلة هي
   * النهائي ناقص الحالي (= المعدود ناقص اللقطة).
   * لو النهائي بيصير سالب لأي قطعة ينوقف الإنهاء كاملاً بدون
   * أي تعديل. اللي ما انعد يبقى مثل ما هو، واللقطة ما تتغير.
   */
  public function finishStocktake(int $sessionId, ?int $userId, ?int $expectedVersion = null): array
  {
    if ($sessionId <= 0 || !$this->ensureStocktakeSchema()) {
      return ['ok' => false, 'error' => 'schema'];
    }
    try {
      $this->db->beginTransaction();
      $this->db->query("SELECT * FROM spare_stocktake_sessions WHERE id = :id LIMIT 1 FOR UPDATE");
      $this->db->bind(':id', $sessionId);
      $session = $this->db->single();
      if (!$session) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'not_found'];
      }
      if ((string)$session->status !== 'open') {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'closed'];
      }
      $version = (int)($session->version ?? 1);
      if ($expectedVersion === null || $expectedVersion !== $version) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'stale', 'version' => $version];
      }

      $this->db->query("
        SELECT i.*, sp.id AS current_part_id, sp.quantity AS current_qty,
               sp.location_id AS current_location_id
        FROM spare_stocktake_items i
        LEFT JOIN spare_parts sp ON sp.id = i.part_id
        WHERE i.session_id = :session_id
        ORDER BY i.id ASC
        FOR UPDATE
      ");
      $this->db->bind(':session_id', $sessionId);
      $items = $this->db->resultSet() ?: [];
      $counted = array_filter($items, fn($i) => ($i->actual_qty ?? null) !== null);
      if ($counted === []) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'none_counted'];
      }

      // فحص مسبق قبل أي تعديل: نهائي سالب يعني انصرف بعد العد
      // أكثر من المعدود، والتطبيق بيخلي الرصيد سالب أو يمسح صرف.
      $negativeParts = [];
      foreach ($items as $item) {
        if (($item->actual_qty ?? null) === null
            || ($item->current_part_id ?? null) === null) {
          continue;
        }
        $final = (int)$item->actual_qty
          + ((int)$item->current_qty - (int)$item->expected_qty);
        if ($final < 0) {
          $negativeParts[] = (string)$item->part_name;
        }
      }
      if ($negativeParts !== []) {
        $this->db->rollBack();
        return ['ok' => false, 'error' => 'negative_final',
                'parts' => $negativeParts, 'version' => $version];
      }

      $adjustments = [];
      $skippedDeleted = 0;
      foreach ($items as $item) {
        if (($item->actual_qty ?? null) === null) {
          continue;
        }
        if (($item->current_part_id ?? null) === null) {
          // القطعة انحذفت أثناء الجرد: ما فيه كمية نعدلها
          $skippedDeleted++;
          $this->db->query("UPDATE spare_stocktake_items
            SET status = 'skipped', applied_delta = 0 WHERE id = :id LIMIT 1");
          $this->db->bind(':id', (int)$item->id);
          $this->db->execute();
          $item->status = 'skipped';
          continue;
        }
        $snapshot = (int)$item->expected_qty;
        $before = (int)$item->current_qty;
        $actual = max(0, (int)$item->actual_qty);
        $final = $actual + ($before - $snapshot);
        $delta = $final - $before;
        $movementId = null;
        if ($delta !== 0) {
          $this->db->query("UPDATE spare_parts SET quantity = :qty" . $this->updatedAtTouchSql() . " WHERE id = :id LIMIT 1");
          $this->db->bind(':qty', $final);
          $this->db->bind(':id', (int)$item->part_id);
          $this->db->execute();

          $locId = (int)($item->current_location_id ?? 0);
          $this->db->query("INSERT INTO spare_movements
            (spare_part_id, location_id, delta, note, created_by, created_at)
            VALUES (:pid, :loc, :delta, :note, :uid, NOW())");
          $this->db->bind(':pid', (int)$item->part_id);
          $this->db->bind(':loc', $locId > 0 ? $locId : null);
          $this->db->bind(':delta', $delta);
          $this->db->bind(':note', 'جرد مخزون #' . $sessionId);
          $this->db->bind(':uid', $userId !== null && $userId > 0 ? $userId : null);
          $this->db->execute();
          $movementId = (int)$this->db->lastInsertId();
          $adjustments[] = [
            'part_id' => (int)$item->part_id,
            'part_name' => (string)$item->part_name,
            'location_id' => $locId > 0 ? $locId : null,
            'before' => $before, 'delta' => $delta, 'after' => $final,
          ];
        }
        $difference = $actual - $snapshot;
        $status = $difference === 0 ? 'matched' : ($difference < 0 ? 'short' : 'over');
        // expected_qty (اللقطة) ما يتحدث: يبقى أساس المقارنة التاريخي
        $this->db->query("UPDATE spare_stocktake_items
          SET difference = :difference, status = :status,
              applied_delta = :applied, movement_id = :movement_id
          WHERE id = :id LIMIT 1");
        $this->db->bind(':difference', $difference);
        $this->db->bind(':status', $status);
        $this->db->bind(':applied', $delta);
        $this->db->bind(':movement_id', $movementId);
        $this->db->bind(':id', (int)$item->id);
        $this->db->execute();
        $item->difference = $difference;
        $item->status = $status;
      }

      $summaryItems = array_values(array_filter(
        $items, fn($i) => (string)($i->status ?? '') !== 'skipped'
      ));
      $summary = $this->stocktakeSummaryFromItems($summaryItems);
      $summary['total'] = count($items);
      $summary['skipped_deleted'] = $skippedDeleted;
      $this->updateStocktakeSummary($sessionId, $summary);
      $this->db->query("UPDATE spare_stocktake_sessions
        SET status = 'completed', completed_by = :uid, completed_at = NOW()
        WHERE id = :id LIMIT 1");
      $this->db->bind(':uid', $userId !== null && $userId > 0 ? $userId : null);
      $this->db->bind(':id', $sessionId);
      $this->db->execute();
      $this->db->commit();
      return [
        'ok' => true, 'summary' => $summary, 'adjustments' => $adjustments,
        'version' => $version + 1,
      ];
    } catch (Throwable $e) {
      try { $this->db->rollBack(); } catch (Throwable $t) {}
      error_log('[SparePart::finishStocktake] ' . $e->getMessage());
      return ['ok' => false, 'error' => 'db'];
    }
  }

  public function cancelStocktake(int $sessionId, ?int $userId, ?int $expectedVersion = null): bool
  {
    if ($sessionId <= 0 || $expectedVersion === null || !$this->ensureStocktakeSchema()) {
      return false;
    }
    try {
      $this->db->query("UPDATE spare_stocktake_sessions
        SET status = 'cancelled', completed_by = :uid, completed_at = NOW(),
            version = version + 1
        WHERE id = :id AND status = 'open' AND version = :version LIMIT 1");
      $this->db->bind(':uid', $userId !== null && $userId > 0 ? $userId : null);
      $this->db->bind(':id', $sessionId);
      $this->db->bind(':version', $expectedVersion);
      $this->db->execute();
      return $this->db->rowCount() > 0;
    } catch (Throwable $e) {
      return false;
    }
  }

  /**
   * التعريف الموحّد الوحيد لمخزون قطع الغيار بكل الموقع:
   * «قرب تخلص» (low) = فيه كمية بس وصلت حد التنبيه أو أقل
   * (0 < qty <= min)، و«خلصت» (out) = qty <= 0 لحالها.
   * النافدة ما تنحسب قرب تخلص أبداً، فالشارة واللوحة وصفحة
   * القطع والجرس ولوحة الإدارة كلها تمر من هنا.
   */
  public static function isLowStock($quantity, $minQuantity): bool
  {
    $qty = (int)$quantity;
    return $qty > 0 && $qty <= (int)$minQuantity;
  }

  public static function isOutOfStock($quantity): bool
  {
    return (int)$quantity <= 0;
  }

  /** سلة القطعة: out | low | ok */
  public static function stockBucket($quantity, $minQuantity): string
  {
    if (self::isOutOfStock($quantity)) return 'out';
    return self::isLowStock($quantity, $minQuantity) ? 'low' : 'ok';
  }

  /** عمود كمية آمن للتضمين بنص SQL (اسم أو alias.اسم بس) */
  private static function stockSqlColumn(string $column, string $fallback): string
  {
    return preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column) === 1
      ? $column : $fallback;
  }

  /** شرط SQL «قرب تخلص» بدون AND بادئة */
  public static function lowStockSql(string $qtyColumn = 'quantity', string $minColumn = 'min_quantity'): string
  {
    $qty = self::stockSqlColumn($qtyColumn, 'quantity');
    $min = self::stockSqlColumn($minColumn, 'min_quantity');
    return "(COALESCE({$qty}, 0) > 0 AND {$qty} <= COALESCE({$min}, 0))";
  }

  /** شرط SQL «خلصت» بدون AND بادئة */
  public static function outOfStockSql(string $qtyColumn = 'quantity'): string
  {
    $qty = self::stockSqlColumn($qtyColumn, 'quantity');
    return "(COALESCE({$qty}, 0) <= 0)";
  }

  /**
   * مصدر نطاق مواقع قطع الغيار الوحيد لكل الأسطح.
   * null = بلا قصر (كل المواقع أو وضع «عهدتي فقط» كما بصفحة القطع)،
   * ومصفوفة = المواقع المسموحة وفروعها + مستودعات/مكاتب أي مبنى
   * هو جذر النطاق حتى لو عقدتها ليست فرعاً مباشراً لعقدة المبنى.
   * القطع بلا موقع يضيفها كل مستدعٍ لقاعدته (تظهر بكل النطاقات).
   */
  public static function scopedLocationIds(): ?array
  {
    static $cacheKey = null;
    static $cacheValue = null;
    if (!function_exists('getAllowedLocationIds')) {
      return null;
    }
    $allowed = getAllowedLocationIds();
    if (!is_array($allowed) || $allowed === []) {
      return null;
    }
    $allowed = array_values(array_unique(array_filter(
      array_map('intval', $allowed), fn($v) => $v > 0
    )));
    if ($allowed === []) {
      return null;
    }
    $key = implode(',', $allowed);
    if ($cacheKey === $key && is_array($cacheValue)) {
      return $cacheValue;
    }
    $extra = [];
    try {
      if (!class_exists('Classroom') && defined('APPROOT')
          && is_file(APPROOT . '/models/Classroom.php')) {
        require_once APPROOT . '/models/Classroom.php';
      }
      if (class_exists('Classroom')) {
        $extra = (new Classroom())->classroomLocationIdsForBuildingScope(
          $allowed, ['warehouse', 'office']
        ) ?: [];
      }
    } catch (Throwable $e) {
      $extra = [];
    }
    $cacheKey = $key;
    $cacheValue = array_values(array_unique(array_merge(
      $allowed, array_map('intval', $extra)
    )));
    return $cacheValue;
  }

  /** هل موقع قطعة داخل النطاق الموحد؟ بلا موقع = نعم بكل النطاقات. */
  public static function locationInScope(?int $locId): bool
  {
    if (!$locId || $locId <= 0) {
      return true;
    }
    $scoped = self::scopedLocationIds();
    return $scoped === null || in_array($locId, $scoped, true);
  }

  /**
   * نطاق مواقع القطع بنفس قاعدة صفحة القطع واللوحة بالضبط:
   * مواقع محددة = مواقعها + القطع بلا موقع؛ الكل أو «عهدتي فقط»
   * ([]) = بلا قصر. يرجع شرط SQL يبدأ بـ AND أو فاضي، والروابط بـ$binds.
   * $forDigest لملخص البريد يبقى شاملاً مثل تنبيهات الجرس.
   */
  public static function locationScopeSql(array &$binds, string $prefix = 'sp_scope', bool $forDigest = false, string $column = 'location_id'): string
  {
    if ($forDigest) {
      return '';
    }
    $clean = self::scopedLocationIds();
    if ($clean === null || $clean === []) {
      return '';
    }
    $col = self::stockSqlColumn($column, 'location_id');
    $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'sp_scope';
    $holders = [];
    foreach ($clean as $i => $locId) {
      $key = ':' . $prefix . '_' . $i;
      $holders[] = $key;
      $binds[$key] = $locId;
    }
    return " AND (COALESCE({$col}, 0) = 0 OR {$col} IN (" . implode(', ', $holders) . ')) ';
  }

  /** هل المستخدم الحالي عنده عرض قطع الغيار؟ (بلا جلسة = بلا قصر) */
  public static function currentUserCanView(): bool
  {
    if (empty($_SESSION['user_id']) || !function_exists('can')) {
      return true;
    }
    return (bool)can('spare_parts.view');
  }

  /**
   * عدد شارة القائمة الجانبية: «قرب تخلص» بس (النافدة برا)،
   * ضمن نطاق مواقع المستخدم وبصلاحية spare_parts.view،
   * فيطابق رقم اللوحة وصفحة القطع لنفس المستخدم.
   */
  public static function countLowStock(): int
  {
    if (!self::currentUserCanView()) {
      return 0;
    }
    $binds = [];
    $scope = self::locationScopeSql($binds, 'sp_badge');
    $db = new Database();
    $db->query("SELECT COUNT(*) AS cnt FROM spare_parts WHERE "
      . self::lowStockSql() . $scope);
    foreach ($binds as $k => $v) {
      $db->bind($k, $v);
    }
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
