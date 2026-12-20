<?php

class Location
{
  private $db;

  public function __construct()
  {
    $this->db = new Database();
  }

  // جلب كل المواقع
  public function getAll()
  {
    $this->db->query("SELECT * FROM locations ORDER BY type, name_ar");
    return $this->db->resultSet();
  }

  // جلب المواقع الأساسية (parent null)
  public function getMainLocations()
  {
    $this->db->query("SELECT * FROM locations WHERE parent_id IS NULL ORDER BY name_ar");
    return $this->db->resultSet();
  }

  // جلب موقع واحد
  public function getLocationById($id)
  {
    $this->db->query("SELECT * FROM locations WHERE id = :id");
    $this->db->bind(':id', (int)$id);
    return $this->db->single();
  }

  // إضافة موقع
  public function add($data)
  {
    $this->db->query("INSERT INTO locations (name_ar, name_en, type, parent_id)
                      VALUES (:name_ar, :name_en, :type, :parent_id)");
    $this->db->bind(':name_ar', $data['name_ar']);
    $this->db->bind(':name_en', $data['name_en']);
    $this->db->bind(':type', $data['type']);
    $this->db->bind(':parent_id', $data['parent_id']);
    return $this->db->execute();
  }

  // تعديل موقع
  public function update($data)
  {
    $this->db->query("UPDATE locations
                      SET name_ar = :name_ar, name_en = :name_en, type = :type, parent_id = :parent_id
                      WHERE id = :id");
    $this->db->bind(':name_ar', $data['name_ar']);
    $this->db->bind(':name_en', $data['name_en']);
    $this->db->bind(':type', $data['type']);
    $this->db->bind(':parent_id', $data['parent_id']);
    $this->db->bind(':id', (int)$data['id']);
    return $this->db->execute();
  }

  // حذف موقع
// حذف موقع بأمان (يعيد false إذا كان مرتبطاً بعناصر أخرى)
  public function delete($id)
  {
    $id = (int)$id;

    // منع الحذف إذا كان له مواقع فرعية
    $this->db->query("SELECT 1 FROM locations WHERE parent_id = :id LIMIT 1");
    $this->db->bind(':id', $id);
    if ($this->db->single()) {
      return false;
    }

    try {
      $this->db->query("DELETE FROM locations WHERE id = :id");
      $this->db->bind(':id', $id);
      return $this->db->execute();
    } catch (PDOException $e) {
      return false;
    }
  }

  /**
   * ===========================
   * ✅ وظائف الهيكل (Children)
   * ===========================
   */
  public function getChildren($parentId)
  {
    $this->db->query("SELECT * FROM locations WHERE parent_id = :pid ORDER BY id DESC");
    $this->db->bind(':pid', (int)$parentId);
    return $this->db->resultSet();
  }

  /**
   * ============================================
   *  صلاحيات المواقع (Role + User permissions)
   * ============================================
   */
  public function getRolePerms($locationId)
  {
    $this->db->query("SELECT role, can_manage, can_add_children, can_edit, can_delete
                      FROM locations_permissions
                      WHERE location_id = :loc AND role IS NOT NULL");
    $this->db->bind(':loc', (int)$locationId);
    $rows = $this->db->resultSet();

    $out = [];
    foreach ($rows as $r) {
      $out[$r->role] = [
        'can_manage'       => (int)$r->can_manage,
        'can_add_children' => (int)$r->can_add_children,
        'can_edit'         => (int)$r->can_edit,
        'can_delete'       => (int)$r->can_delete,
      ];
    }
    return $out;
  }

  public function saveRolePerms($locationId, $role, $perms)
  {
    $this->db->query("
      INSERT INTO locations_permissions (location_id, role, can_manage, can_add_children, can_edit, can_delete)
      VALUES (:loc, :role, :m, :a, :e, :d)
      ON DUPLICATE KEY UPDATE
        can_manage = VALUES(can_manage),
        can_add_children = VALUES(can_add_children),
        can_edit = VALUES(can_edit),
        can_delete = VALUES(can_delete)
    ");
    $this->db->bind(':loc', (int)$locationId);
    $this->db->bind(':role', $role);
    $this->db->bind(':m', (int)($perms['can_manage'] ?? 0));
    $this->db->bind(':a', (int)($perms['can_add_children'] ?? 0));
    $this->db->bind(':e', (int)($perms['can_edit'] ?? 0));
    $this->db->bind(':d', (int)($perms['can_delete'] ?? 0));
    return $this->db->execute();
  }

  /**
   * نجيب المستخدمين (استخدمنا SELECT * لتفادي مشاكل اختلاف الأعمدة)
   */
  public function getUsersLite()
  {
    $this->db->query("
      SELECT id, username, name, email, role, is_active
      FROM users
      ORDER BY id DESC
    ");
    return $this->db->resultSet();
  }

  public function getUserPerms($locationId)
  {
    $this->db->query("
      SELECT lp.user_id,
             lp.can_manage, lp.can_add_children, lp.can_edit, lp.can_delete,
             u.id, u.username, u.name, u.email, u.role, u.is_active
      FROM locations_permissions lp
      JOIN users u ON u.id = lp.user_id
      WHERE lp.location_id = :loc AND lp.user_id IS NOT NULL
      ORDER BY u.id DESC
    ");
    $this->db->bind(':loc', (int)$locationId);
    return $this->db->resultSet();
  }
  public function addOrUpdateUserPerm($locationId, $userId, $perms)
  {
    $this->db->query("
      INSERT INTO locations_permissions (location_id, user_id, can_manage, can_add_children, can_edit, can_delete)
      VALUES (:loc, :uid, :m, :a, :e, :d)
      ON DUPLICATE KEY UPDATE
        can_manage = VALUES(can_manage),
        can_add_children = VALUES(can_add_children),
        can_edit = VALUES(can_edit),
        can_delete = VALUES(can_delete)
    ");
    $this->db->bind(':loc', (int)$locationId);
    $this->db->bind(':uid', (int)$userId);
    $this->db->bind(':m', (int)($perms['can_manage'] ?? 0));
    $this->db->bind(':a', (int)($perms['can_add_children'] ?? 0));
    $this->db->bind(':e', (int)($perms['can_edit'] ?? 0));
    $this->db->bind(':d', (int)($perms['can_delete'] ?? 0));
    return $this->db->execute();
  }

  public function removeUserPerm($locationId, $userId)
  {
    $this->db->query("DELETE FROM locations_permissions WHERE location_id = :loc AND user_id = :uid");
    $this->db->bind(':loc', (int)$locationId);
    $this->db->bind(':uid', (int)$userId);
    return $this->db->execute();
  }

  /**
   * ===========================
   *  Audit / سجل التعديلات
   * ===========================
   */
  public function audit($locationId, $userId, $action, $details = null)
  {
    $this->db->query("INSERT INTO locations_audit (location_id, user_id, action, details)
                      VALUES (:loc, :uid, :act, :det)");
    $this->db->bind(':loc', (int)$locationId);
    $this->db->bind(':uid', $userId ? (int)$userId : null);
    $this->db->bind(':act', $action);
    $this->db->bind(':det', $details);
    return $this->db->execute();
  }

  public function getAudit($locationId, $limit = 20)
  {
    $limit = (int)$limit;
    if ($limit <= 0) $limit = 20;
    $limit = min(500, $limit);

    $this->db->query("
      SELECT a.*,
             u.name AS user_name,
             u.username AS user_username,
             u.email AS user_email
      FROM locations_audit a
      LEFT JOIN users u ON u.id = a.user_id
      WHERE a.location_id = :loc
      ORDER BY a.id DESC
      LIMIT :limit
    ");
    $this->db->bind(':loc', (int)$locationId);
    $this->db->bind(':limit', $limit);
    return $this->db->resultSet();
  }

  // ✅ ملخص مخزون قطع الغيار في موقع محدد
// ملخص مخزون قطع الغيار في موقع محدد
  public function getSpareStockSummary($locationId)
  {
    $this->db->query("
      SELECT
        COUNT(*) AS items_count,
        COALESCE(SUM(quantity), 0) AS total_qty,
        COALESCE(SUM(CASE WHEN " . (class_exists('SparePart') ? SparePart::outOfStockSql() : '(COALESCE(quantity, 0) <= 0)') . " THEN 1 ELSE 0 END), 0) AS zero_count,
        COALESCE(SUM(CASE WHEN " . (class_exists('SparePart') ? SparePart::lowStockSql() : '(COALESCE(quantity, 0) > 0 AND quantity <= COALESCE(min_quantity, 0))') . " THEN 1 ELSE 0 END), 0) AS low_count
      FROM spare_parts
      WHERE location_id = :loc
    ");
    $this->db->bind(':loc', (int)$locationId);
    return $this->db->single();
  }

// ✅ قائمة قطع الغيار الخاصة بموقع محدد
public function getSpareStocksByLocation($locationId)
{
  $this->db->query("
    SELECT
      id,
      name,
      part_number,
      quantity,
      min_quantity,
      description,
      created_at
    FROM spare_parts
    WHERE location_id = :loc
    ORDER BY name ASC
  ");
  $this->db->bind(':loc', (int)$locationId);
  return $this->db->resultSet();
}





  // ============================================================
  // شجرة المباني: مقر ← مبنى ← قاعة/معمل
  // اسم المبنى يجي بصيغ مختلفة (BLD-19 / مبنى 19 / 19 / مباني A2-11 / G)
  // فنوحّده هنا مرة وحدة، والقاعات والمعامل والمواقع كلها تستخدمه.
  // ============================================================

  /** توحيد اسم مبنى لعرض واحد ثابت */
  public static function normalizeBuildingName(string $building): string
  {
    $b = trim(preg_replace('/\s+/u', ' ', $building) ?? $building);
    if ($b === '') return '';
    $b = strtr($b, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
    if (preg_match('/^(?:bld|building|bldg)[\s\-_]*([A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)(?:\.0+)?$/iu', $b, $m)) {
      return 'مبنى ' . strtoupper($m[1]);
    }
    if (preg_match('/^مبان[يى]\s+(.+)$/u', $b, $m)) {
      $suffix = trim($m[1]);
      if (preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/', $suffix)) {
        $suffix = strtoupper($suffix);
      }
      return 'مبنى ' . $suffix;
    }
    if (preg_match('/^مبن[يى]\s*[-]?\s*(.+)$/u', $b, $m)) {
      $suffix = trim($m[1]);
      if (preg_match('/^(\d+)\.0+$/', $suffix, $num)) {
        $suffix = (string)(int)$num[1];
      } elseif (preg_match('/^[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*$/', $suffix)) {
        $suffix = strtoupper($suffix);
      }
      return 'مبنى ' . $suffix;
    }
    if (preg_match('/^\d+(?:\.0+)?$/', $b)) {
      return 'مبنى ' . (int)$b;
    }
    // مبنى بحرف واحد (G / أ) أو كود مبنى مجرد (A2-11): الحقل نفسه
    // مخصص للمبنى، فالعرض الموحد يسبقه بـ«مبنى» مثل بقية الصيغ.
    if (preg_match('/^[A-Za-z]$/', $b)) {
      return 'مبنى ' . strtoupper($b);
    }
    if (preg_match('/^[\x{0621}-\x{063A}\x{0641}-\x{064A}]$/u', $b)) {
      return 'مبنى ' . $b;
    }
    if (preg_match('/^[A-Za-z]\d+(?:-\d+)*$/', $b)) {
      return 'مبنى ' . strtoupper($b);
    }
    return $b;
  }

  /** مفتاح مطابقة مبنى: الصيغ المختلفة لنفس المبنى تعطي نفس المفتاح */
  public static function buildingKey(string $building): string
  {
    return self::normalizeMergeName(self::normalizeBuildingName($building));
  }

  /**
   * مطابقة هوية مبنى كاملة بعد التوحيد، بدون مطابقة نصية جزئية:
   * «مبنى 1» لا يطابق «مبنى 19»، بينما BLD-19 يطابق «مبنى 19».
   */
  public static function buildingNamesMatch(string $a, string $b): bool
  {
    $keyA = self::buildingKey($a);
    return $keyA !== '' && $keyA === self::buildingKey($b);
  }

  /**
   * صيغ بادئة مبنى للبحث: بحث «مبنى G» يلقى معملاً محفوظاً
   * «G - F1-8»، وبحث «BLD-19» يلقى «مبنى 19 - ...» والعكس.
   * ترجع [] إذا نص البحث مو اسم مبنى بصيغة معروفة.
   */
  public static function buildingSearchPrefixes(string $query): array
  {
    $q = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
    if ($q === '') return [];
    $buildingLike = preg_match('/^(?:مبان[يى]|مبن[يى]|bld|building|bldg)(?:\s|[-_0-9A-Za-z\x{0621}-\x{063A}\x{0641}-\x{064A}]|$)/iu', $q)
      || preg_match('/^[A-Za-z]$/', $q)
      || preg_match('/^[\x{0621}-\x{063A}\x{0641}-\x{064A}]$/u', $q)
      || preg_match('/^[A-Za-z]\d+(?:-\d+)*$/', $q)
      || preg_match('/^\d+(?:\.0+)?$/', $q);
    if (!$buildingLike) return [];
    $normalized = self::normalizeBuildingName($q);
    $suffix = trim(preg_replace('/^مبن[يى]\s+/u', '', $normalized) ?? $normalized);
    $prefixes = [$normalized, $suffix, 'مباني ' . $suffix];
    if (preg_match('/^\d+$/', $suffix)) {
      $prefixes[] = 'BLD-' . $suffix;
      $prefixes[] = 'BLD' . $suffix;
    }
    return array_values(array_unique(array_filter($prefixes, fn($p) => trim((string)$p) !== '')));
  }

  /**
   * صيانة شجرة المباني كاملة (مزامنة كل المقرات ودمج عقد مبنى
   * مكررة وحذفها) عملية كتابة وحذف، فلا تكفي صلاحية إنشاء قاعة
   * أو معمل ولا نطاق موقع محدود. يلزم تعديل وحذف المواقع مع
   * نطاق غير مقيد، وخارج وضع معاينة حساب آخر.
   */
  public static function canMaintainBuildingTree(): bool
  {
    if (!empty($_SESSION['impersonator'])
        || !function_exists('can')
        || !can('locations.edit')
        || !can('locations.delete')
        || !function_exists('getAllowedLocationIds')) {
      return false;
    }
    try {
      return getAllowedLocationIds() === null;
    } catch (Throwable $e) {
      return false;
    }
  }

  /**
   * فصل بادئة المبنى من اسم معمل/قاعة: «مبنى 3 - معمل 101» و
   * «BLD-19 - قاعة 1» و«مباني A2-11 - قاعة 001» و«G - F1-8»
   * و«أ - معمل 101». ترجع [اسم المبنى الموحد، بقية الاسم]
   * أو ['', الاسم كما هو].
   */
  public static function parseBuildingPrefix(string $name): array
  {
    $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
    if ($name === '') return ['', ''];
    $patterns = [
      '/^(مبان[يى]\s+[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)\s*[-–—:]\s*(.+)$/u',
      '/^(مبن[يى]\s*[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)\s*[-–—:]\s*(.+)$/u',
      '/^((?:bld|building|bldg)[\s\-_]*[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*)\s*[-–—:]\s*(.+)$/iu',
      // مبنى باسم عربي: «مبنى التصاميم والفنون - معمل 1» (فاصل بمسافات)
      '/^(مبان[يى]\s+.+?)\s+[-–—]\s+(.+)$/u',
      '/^(مبن[يى]\s+.+?)\s+[-–—]\s+(.+)$/u',
      // كود مبنى مجرد بصيغة A2-11 قبل فاصل بمسافات. الجزء الثاني
      // برقمين على الأقل حتى لا نلتهم كود معمل مثل F1-8 لو تبعه وصف.
      '/^([A-Za-z]\d+-\d{2,})\s+[-–—]\s+(.+)$/u',
      // مبنى بحرف واحد: «G - F1-8» و«أ - معمل 101». نشترط مسافات
      // حول الشرطة حتى لا نفصل أكواداً ملتصقة مثل G-F1-8 أو F1-8.
      '/^([A-Za-z]|[\x{0621}-\x{063A}\x{0641}-\x{064A}])\s+[-–—]\s+(.+)$/u',
    ];
    foreach ($patterns as $pattern) {
      if (preg_match($pattern, $name, $m)) {
        $rest = trim($m[2]);
        if ($rest !== '') {
          return [self::normalizeBuildingName(trim($m[1])), $rest];
        }
      }
    }
    return ['', $name];
  }

  private static array $buildingCache = [];

  /**
   * عقدة مبنى تحت مقر: يعيد استخدام الموجودة بنفس المفتاح
   * (BLD-19 = مبنى 19) أو ينشئها بنوع Building. المكررات
   * الباقية تندمج بالعقدة المعتمدة مع حفظ صلاحياتها ومراجعها.
   */
  public function ensureBuildingLocation(?int $campusId, string $building, bool $allowMergeDuplicates = false): ?int
  {
    $name = self::normalizeBuildingName($building);
    if ($campusId === null || $campusId <= 0 || $name === '') return $campusId;
    $cacheKey = $campusId . '|' . self::buildingKey($name) . '|' . ($allowMergeDuplicates ? 'merge' : 'keep');
    if (isset(self::$buildingCache[$cacheKey])) {
      return self::$buildingCache[$cacheKey];
    }
    try {
      $this->db->query("SELECT * FROM locations WHERE parent_id = :p ORDER BY id ASC");
      $this->db->bind(':p', $campusId);
      $matches = [];
      foreach ($this->db->resultSet() ?: [] as $row) {
        if (in_array((string)($row->type ?? ''), ['Classroom', 'Lab', 'College'], true)) continue;
        if (self::buildingKey((string)($row->name_ar ?? '')) === self::buildingKey($name)) {
          $matches[] = $row;
        }
      }
      if ($matches === []) {
        $this->db->query("INSERT INTO locations (name_ar, name_en, type, parent_id)
                          VALUES (:n, '', 'Building', :p)");
        $this->db->bind(':n', $name);
        $this->db->bind(':p', $campusId);
        $this->db->execute();
        return self::$buildingCache[$cacheKey] = (int)$this->db->lastInsertId();
      }
      // المعتمدة: الاسم الموحد بالضبط أولاً، ثم الأقدم
      usort($matches, function ($a, $b) use ($name) {
        $score = fn($r) => [trim((string)$r->name_ar) === $name ? 0 : 1,
                             (string)($r->type ?? '') === 'Building' ? 0 : 1,
                             (int)$r->id];
        return $score($a) <=> $score($b);
      });
      $keep = $matches[0];
      $keepId = (int)$keep->id;
      if ($allowMergeDuplicates
          && (trim((string)$keep->name_ar) !== $name || (string)($keep->type ?? '') !== 'Building')) {
        $this->db->query("UPDATE locations SET name_ar = :n, type = 'Building' WHERE id = :id");
        $this->db->bind(':n', $name);
        $this->db->bind(':id', $keepId);
        $this->db->execute();
      }
      if ($allowMergeDuplicates) {
        foreach (array_slice($matches, 1) as $dup) {
          $this->absorbDuplicateBuilding((int)$dup->id, $keepId);
        }
      }
      return self::$buildingCache[$cacheKey] = $keepId;
    } catch (Throwable $e) {
      error_log('[Location::ensureBuildingLocation] ' . $e->getMessage());
      return $campusId;
    }
  }

  /**
   * دمج عقدة مبنى مكررة بالمعتمدة: أبناؤها يتنقلون (إعادة أبوة بس،
   * معرفاتهم ومراجعهم ثابتة)، صلاحياتها ونطاقاتها ومراجعها تنتقل،
   * ثم تنحذف. أي تعارض يلغي الدمج كامل ويخلي المكررة مثل ما هي.
   */
  private function absorbDuplicateBuilding(int $dupId, int $keepId): bool
  {
    if ($dupId <= 0 || $keepId <= 0 || $dupId === $keepId) return false;
    $dup = $this->getLocationById($dupId);
    $keep = $this->getLocationById($keepId);
    if (!$dup || !$keep) return false;
    $pdo = $this->db->getConnection();
    $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
    try {
      if ($ownTx) $this->db->beginTransaction();
      $this->db->query("UPDATE locations SET parent_id = :keep WHERE parent_id = :dup");
      $this->db->bind(':keep', $keepId);
      $this->db->bind(':dup', $dupId);
      $this->db->execute();
      $this->mergeLocationPermissions($dupId, $keepId);
      $this->mergeGenericLocationRefs($dupId, $keepId);
      $this->db->query("DELETE FROM locations WHERE id = :id");
      $this->db->bind(':id', $dupId);
      $this->db->execute();
      // سجل داخل نفس المعاملة إن وجد جدول التدقيق، حتى لا يضيع
      // أثر الدمج والحذف لو تعذر سجل الإجراءات العام بعد الالتزام.
      if ($this->mergeTableExists('locations_audit')) {
        $this->audit($keepId, (int)($_SESSION['user_id'] ?? 0),
          'merge_duplicate_building',
          'دمج مبنى مكرر #' . $dupId . ' (' . trim((string)($dup->name_ar ?? '')) . ')'
          . ' داخل #' . $keepId . ' (' . trim((string)($keep->name_ar ?? '')) . ') وحذف المكرر');
      }
      if ($ownTx) $this->db->commit();
    } catch (Throwable $e) {
      if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
        try { $this->db->rollBack(); } catch (Throwable $ignored) {}
      }
      error_log('[Location::absorbDuplicateBuilding] ' . $e->getMessage());
      return false;
    }
    // سجل الإجراءات العام بعد الالتزام فقط: إنشاء جدوله عند الحاجة
    // DDL قد ينهي معاملة خارجية ضمنياً لو سجلنا قبل الالتزام.
    if (!$ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
      error_log('[Location::absorbDuplicateBuilding] merged duplicate building #'
        . $dupId . ' into #' . $keepId . ' inside an outer transaction');
      return true;
    }
    try {
      if (!class_exists('ActionLog') && defined('APPROOT')
          && is_file(APPROOT . '/models/ActionLog.php')) {
        require_once APPROOT . '/models/ActionLog.php';
      }
      if (class_exists('ActionLog')) {
        ActionLog::record([
          'module' => 'locations',
          'action_type' => 'merge',
          'item_id' => $keepId,
          'item_name' => trim((string)($keep->name_ar ?? '')),
          'location_id' => $keepId,
          'location_name' => trim((string)($keep->name_ar ?? '')),
          'note' => 'دمج مبنى مكرر #' . $dupId . ' ('
            . trim((string)($dup->name_ar ?? '')) . ') داخل مبنى #'
            . $keepId . ' (' . trim((string)($keep->name_ar ?? ''))
            . ') وحذف عقدة المبنى المكررة أثناء صيانة شجرة المباني',
          'before_data' => [
            'duplicate_location_id' => $dupId,
            'duplicate_name' => trim((string)($dup->name_ar ?? '')),
            'duplicate_parent_id' => (int)($dup->parent_id ?? 0),
          ],
          'after_data' => [
            'kept_location_id' => $keepId,
            'kept_name' => trim((string)($keep->name_ar ?? '')),
            'kept_parent_id' => (int)($keep->parent_id ?? 0),
          ],
        ]);
      }
    } catch (Throwable $e) {
      error_log('[Location::absorbDuplicateBuilding log] ' . $e->getMessage());
    }
    return true;
  }

  // ============================================================
  // دمج موقعين: نقل الشجرة والمراجع، ودمج الأبناء بنفس الاسم
  // ============================================================

  private ?array $mergeSchema = null;

  private function mergeIdent(string $name): string
  {
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
      throw new InvalidArgumentException('invalid_identifier');
    }
    return '`' . $name . '`';
  }

  private function mergeSchema(): array
  {
    if ($this->mergeSchema !== null) return $this->mergeSchema;
    $this->db->query("SELECT c.TABLE_NAME AS tbl, c.COLUMN_NAME AS col
                      FROM INFORMATION_SCHEMA.COLUMNS c
                      JOIN INFORMATION_SCHEMA.TABLES t
                        ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
                       AND t.TABLE_TYPE = 'BASE TABLE'
                      WHERE c.TABLE_SCHEMA = DATABASE()");
    $schema = [];
    foreach ($this->db->resultSet() ?: [] as $row) {
      $schema[(string)$row->tbl][(string)$row->col] = true;
    }
    return $this->mergeSchema = $schema;
  }

  private function mergeTableExists(string $table): bool
  {
    $schema = $this->mergeSchema();
    return isset($schema[$table]);
  }

  private function mergeColumnExists(string $table, string $column): bool
  {
    $schema = $this->mergeSchema();
    return isset($schema[$table][$column]);
  }

  private function mergeIdList(array $ids): string
  {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
    return $ids ? implode(',', $ids) : '0';
  }

  private function mergeCount(string $sql): int
  {
    try {
      $this->db->query($sql);
      $row = $this->db->single();
      return (int)($row->cnt ?? 0);
    } catch (Throwable $e) {
      return 0;
    }
  }

  private function mergeRows(string $sql, array $binds = []): array
  {
    $this->db->query($sql);
    foreach ($binds as $key => $value) $this->db->bind($key, $value);
    return $this->db->resultSet() ?: [];
  }

  private function mergeExec(string $sql, array $binds = []): int
  {
    $this->db->query($sql);
    foreach ($binds as $key => $value) $this->db->bind($key, $value);
    $this->db->execute();
    return (int)$this->db->rowCount();
  }

  public static function normalizeMergeName(string $name): string
  {
    $name = mb_strtolower(trim($name));
    $name = str_replace(["\u{0640}", 'إ', 'أ', 'آ', 'ى', 'ة'], ['', 'ا', 'ا', 'ا', 'ي', 'ه'], $name);
    $name = preg_replace('/[\x{064B}-\x{065F}\x{0670}]/u', '', $name) ?? $name;
    $name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name) ?? $name;
    return trim(preg_replace('/\s+/u', ' ', $name) ?? $name);
  }

  private function mergeTree(bool $lock = false): array
  {
    $rows = $this->mergeRows("SELECT * FROM locations ORDER BY id ASC" . ($lock ? " FOR UPDATE" : ""));
    $byId = [];
    $children = [];
    foreach ($rows as $row) {
      $id = (int)$row->id;
      $byId[$id] = $row;
      $children[(int)($row->parent_id ?? 0)][] = $id;
    }
    foreach ($children as &$ids) {
      usort($ids, function ($a, $b) use ($byId) {
        return [(string)($byId[$a]->name_ar ?? ''), $a] <=> [(string)($byId[$b]->name_ar ?? ''), $b];
      });
    }
    unset($ids);
    return ['by_id' => $byId, 'children' => $children];
  }

  private function mergeSubtreeIds(array $tree, int $rootId): array
  {
    $out = [];
    $queue = [$rootId];
    while ($queue) {
      $id = (int)array_shift($queue);
      if ($id <= 0 || isset($out[$id]) || !isset($tree['by_id'][$id])) continue;
      $out[$id] = true;
      foreach (($tree['children'][$id] ?? []) as $childId) $queue[] = (int)$childId;
    }
    return array_map('intval', array_keys($out));
  }

  private function mergeTypesCompatible(string $a, string $b): bool
  {
    $a = trim($a) !== '' ? trim($a) : 'Other';
    $b = trim($b) !== '' ? trim($b) : 'Other';
    if ($a === $b || $a === 'Other' || $b === 'Other') return true;
    $structural = ['College', 'Building', 'Department', 'Office'];
    return in_array($a, $structural, true) && in_array($b, $structural, true);
  }

  private function buildMergePlan(int $sourceId, int $targetId, ?array $tree = null): array
  {
    $tree = $tree ?: $this->mergeTree();
    $byId = $tree['by_id'];
    if ($sourceId <= 0 || $targetId <= 0 || !isset($byId[$sourceId], $byId[$targetId])) {
      throw new InvalidArgumentException('not_found');
    }
    if ($sourceId === $targetId) throw new InvalidArgumentException('same');
    $sourceSubtree = $this->mergeSubtreeIds($tree, $sourceId);
    $targetSubtree = $this->mergeSubtreeIds($tree, $targetId);
    if (in_array($targetId, $sourceSubtree, true) || in_array($sourceId, $targetSubtree, true)) {
      throw new InvalidArgumentException('ancestor');
    }

    $mapping = [$sourceId => $targetId];
    $pairs = [['source_id' => $sourceId, 'target_id' => $targetId, 'depth' => 0]];
    $walk = function (int $srcParent, int $dstParent, int $depth) use (&$walk, &$mapping, &$pairs, $tree, $byId): void {
      $available = array_values($tree['children'][$dstParent] ?? []);
      foreach (($tree['children'][$srcParent] ?? []) as $srcChild) {
        $srcChild = (int)$srcChild;
        $srcRow = $byId[$srcChild];
        $srcName = self::normalizeMergeName((string)($srcRow->name_ar ?? ''));
        $match = 0;
        $matchScore = -1;
        foreach ($available as $dstChild) {
          $dstRow = $byId[(int)$dstChild];
          if ($srcName === '' || self::normalizeMergeName((string)($dstRow->name_ar ?? '')) !== $srcName) continue;
          if (!$this->mergeTypesCompatible((string)($srcRow->type ?? ''), (string)($dstRow->type ?? ''))) continue;
          $score = ((string)($srcRow->type ?? '') === (string)($dstRow->type ?? '')) ? 2 : 1;
          if ($score > $matchScore) {
            $match = (int)$dstChild;
            $matchScore = $score;
          }
        }
        if ($match > 0) {
          $available = array_values(array_diff($available, [$match]));
          $mapping[$srcChild] = $match;
          $pairs[] = ['source_id' => $srcChild, 'target_id' => $match, 'depth' => $depth];
          $walk($srcChild, $match, $depth + 1);
        } else {
          $mapping[$srcChild] = $srcChild;
          $walk($srcChild, $srcChild, $depth + 1);
        }
      }
    };
    $walk($sourceId, $targetId, 1);

    $deduped = [];
    $moved = [];
    foreach ($mapping as $src => $dst) {
      if ((int)$src === $sourceId) continue;
      if ((int)$src === (int)$dst) $moved[] = (int)$src;
      else $deduped[] = (int)$src;
    }
    return [
      'tree' => $tree,
      'source' => $byId[$sourceId],
      'target' => $byId[$targetId],
      'source_subtree' => $sourceSubtree,
      'target_subtree' => $targetSubtree,
      'mapping' => $mapping,
      'pairs' => $pairs,
      'deduped_ids' => $deduped,
      'moved_ids' => $moved,
    ];
  }

  private function mergeReferenceColumns(): array
  {
    $out = [];
    foreach ($this->mergeSchema() as $table => $columns) {
      foreach (array_keys($columns) as $column) {
        if ($column === 'location_id' || str_ends_with($column, '_location_id')) {
          $out[] = ['table' => $table, 'column' => $column];
        }
      }
    }
    return $out;
  }

  private function mergeEntityIds(string $table, array $locationIds): array
  {
    if (!$this->mergeTableExists($table) || !$this->mergeColumnExists($table, 'location_id')) return [];
    $rows = $this->mergeRows("SELECT id FROM " . $this->mergeIdent($table)
      . " WHERE location_id IN (" . $this->mergeIdList($locationIds) . ")");
    return array_map(fn($r) => (int)$r->id, $rows);
  }

  public function mergePreview(int $sourceId, int $targetId): array
  {
    $plan = $this->buildMergePlan($sourceId, $targetId);
    $ids = $plan['source_subtree'];
    $idList = $this->mergeIdList($ids);
    $labIds = $this->mergeEntityIds('labs', $ids);
    $roomIds = $this->mergeEntityIds('classrooms', $ids);
    $countTable = function (string $table, string $column = 'location_id') use ($idList): int {
      if (!$this->mergeTableExists($table) || !$this->mergeColumnExists($table, $column)) return 0;
      return $this->mergeCount("SELECT COUNT(*) AS cnt FROM " . $this->mergeIdent($table)
        . " WHERE " . $this->mergeIdent($column) . " IN ({$idList})");
    };

    $tickets = 0;
    if ($this->mergeTableExists('tickets')) {
      $conds = [];
      if ($this->mergeColumnExists('tickets', 'location_id')) $conds[] = "t.location_id IN ({$idList})";
      if ($this->mergeTableExists('assets') && $this->mergeColumnExists('tickets', 'asset_id')) {
        $conds[] = "EXISTS (SELECT 1 FROM assets a WHERE a.id = t.asset_id AND a.location_id IN ({$idList}))";
      }
      if ($labIds && $this->mergeColumnExists('tickets', 'lab_id')) {
        $conds[] = "t.lab_id IN (" . $this->mergeIdList($labIds) . ")";
      }
      if ($roomIds && $this->mergeColumnExists('tickets', 'classroom_id')) {
        $conds[] = "t.classroom_id IN (" . $this->mergeIdList($roomIds) . ")";
      }
      if ($this->mergeTableExists('ticket_places')) {
        $placeConds = [];
        if ($labIds) $placeConds[] = "(tp.place_type = 'lab' AND tp.place_id IN (" . $this->mergeIdList($labIds) . "))";
        if ($roomIds) $placeConds[] = "(tp.place_type IN ('classroom','warehouse','office') AND tp.place_id IN (" . $this->mergeIdList($roomIds) . "))";
        if ($placeConds) $conds[] = "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id AND (" . implode(' OR ', $placeConds) . "))";
      }
      if ($conds) $tickets = $this->mergeCount("SELECT COUNT(DISTINCT t.id) AS cnt FROM tickets t WHERE " . implode(' OR ', $conds));
    }

    $placeCount = function (string $table, bool $distinctTour = false) use ($labIds, $roomIds): int {
      if (!$this->mergeTableExists($table)) return 0;
      $conds = [];
      if ($labIds) $conds[] = "(place_type = 'lab' AND place_id IN (" . $this->mergeIdList($labIds) . "))";
      if ($roomIds) $conds[] = "(place_type IN ('classroom','warehouse','office') AND place_id IN (" . $this->mergeIdList($roomIds) . "))";
      if (!$conds) return 0;
      $expr = $distinctTour && $this->mergeColumnExists($table, 'tour_id') ? 'COUNT(DISTINCT tour_id)' : 'COUNT(*)';
      return $this->mergeCount("SELECT {$expr} AS cnt FROM " . $this->mergeIdent($table)
        . " WHERE " . implode(' OR ', $conds));
    };

    $reports = 0;
    if ($this->mergeTableExists('official_reports')) {
      $sourceName = trim((string)($plan['source']->name_ar ?? ''));
      $woField = $this->mergeColumnExists('official_reports', 'selected_warehouses_offices')
        ? ', selected_warehouses_offices' : '';
      foreach ($this->mergeRows("SELECT campuses, selected_labs, selected_classrooms{$woField} FROM official_reports") as $row) {
        $hit = false;
        foreach ([['selected_labs', $labIds], ['selected_classrooms', $roomIds],
                  ['selected_warehouses_offices', $roomIds]] as [$field, $entityIds]) {
          $decoded = json_decode((string)($row->$field ?? ''), true);
          if (!is_array($decoded)) continue;
          foreach ($decoded as $item) {
            $itemId = is_array($item) ? (int)($item['id'] ?? 0) : (int)$item;
            if (in_array($itemId, $entityIds, true)) $hit = true;
          }
        }
        $campuses = json_decode((string)($row->campuses ?? ''), true);
        if (!is_array($campuses)) {
          $campuses = preg_split('/[،,\r\n]+/u', (string)($row->campuses ?? '')) ?: [];
        }
        if (in_array($sourceName, array_map(fn($v) => trim((string)$v), $campuses), true)) $hit = true;
        if ($hit) $reports++;
      }
    }

    $scopeUsers = 0;
    $scopeRoles = 0;
    if ($this->mergeTableExists('locations_permissions')) {
      $scopeUsers = $this->mergeCount("SELECT COUNT(DISTINCT user_id) AS cnt FROM locations_permissions
        WHERE location_id IN ({$idList}) AND user_id IS NOT NULL");
    }
    if ($this->mergeTableExists('role_location_scopes')) {
      $scopeRoles = $countTable('role_location_scopes');
    }

    $categorized = ['assets', 'labs', 'classrooms', 'spare_parts', 'locations_permissions', 'role_location_scopes'];
    $otherRefs = 0;
    foreach ($this->mergeReferenceColumns() as $ref) {
      if (in_array($ref['table'], $categorized, true)) continue;
      $otherRefs += $countTable($ref['table'], $ref['column']);
    }

    $duplicateLabs = $this->mergeDuplicateEntityPreview('labs', $plan, $labIds);
    $duplicateRooms = $this->mergeDuplicateEntityPreview('classrooms', $plan, $roomIds);
    $counts = [
      'direct_children' => count($plan['tree']['children'][$sourceId] ?? []),
      'subtree_locations' => count($ids),
      'deduped_locations' => count($plan['deduped_ids']),
      'moved_locations' => count($plan['moved_ids']),
      'assets' => $countTable('assets'),
      'labs' => count($labIds),
      'classrooms' => count($roomIds),
      'tickets' => $tickets,
      'spare_parts' => $countTable('spare_parts'),
      'bookings' => $placeCount('bookings'),
      'tours' => $placeCount('inspection_items', true),
      'reports' => $reports,
      'scope_users' => $scopeUsers,
      'scope_roles' => $scopeRoles,
      'other_refs' => $otherRefs,
      'duplicate_labs' => $duplicateLabs['count'],
      'duplicate_classrooms' => $duplicateRooms['count'],
      'booking_conflicts' => $duplicateLabs['booking_conflicts'] + $duplicateRooms['booking_conflicts'],
    ];
    $treeFingerprint = [];
    foreach ($plan['tree']['by_id'] as $id => $row) {
      $treeFingerprint[] = [$id, (int)($row->parent_id ?? 0), (string)($row->name_ar ?? ''), (string)($row->type ?? '')];
    }
    $fingerprint = hash('sha256', json_encode([$sourceId, $targetId, $treeFingerprint, $counts], JSON_UNESCAPED_UNICODE));
    return [
      'source' => $plan['source'],
      'target' => $plan['target'],
      'counts' => $counts,
      'deduped' => array_map(fn($id) => [
        'source' => $plan['tree']['by_id'][$id],
        'target' => $plan['tree']['by_id'][$plan['mapping'][$id]],
      ], $plan['deduped_ids']),
      'fingerprint' => $fingerprint,
    ];
  }

  private function mergeDuplicateEntityPreview(string $table, array $plan, array $sourceEntityIds): array
  {
    if (!$this->mergeTableExists($table)) return ['count' => 0, 'booking_conflicts' => 0];
    $type = $table === 'labs' ? 'lab' : 'classroom';
    $targetEntityIds = $this->mergeEntityIds($table, $plan['target_subtree']);
    $pairs = [];
    // نفس موقع الهدف بعد دمج ابن مكرر
    foreach ($plan['pairs'] as $pair) {
      $src = $this->mergeEntityIds($table, [(int)$pair['source_id']]);
      $dst = $this->mergeEntityIds($table, [(int)$pair['target_id']]);
      foreach ($src as $srcId) foreach ($dst as $dstId) if ($srcId !== $dstId) $pairs[$srcId . ':' . $dstId] = [$srcId, $dstId];
    }
    // أو نفس هوية المقر/المبنى/الاسم بعد نقل المقر
    $sourceRoot = trim((string)($plan['source']->name_ar ?? ''));
    $targetRoot = trim((string)($plan['target']->name_ar ?? ''));
    if ((int)($plan['source']->parent_id ?? 0) === 0 && $sourceRoot !== '' && $targetRoot !== '') {
      $srcRows = $this->mergeRows("SELECT * FROM " . $this->mergeIdent($table) . " WHERE campus = :campus", [':campus' => $sourceRoot]);
      foreach ($srcRows as $srcRow) {
        $sql = "SELECT id FROM " . $this->mergeIdent($table) . " WHERE campus = :campus AND name = :name";
        $binds = [':campus' => $targetRoot, ':name' => (string)$srcRow->name];
        if ($table === 'classrooms') {
          $sql .= " AND building = :building";
          $binds[':building'] = (string)($srcRow->building ?? '');
        }
        foreach ($this->mergeRows($sql, $binds) as $dstRow) {
          if ((int)$srcRow->id !== (int)$dstRow->id) {
            $pairs[(int)$srcRow->id . ':' . (int)$dstRow->id] = [(int)$srcRow->id, (int)$dstRow->id];
          }
        }
      }
    }
    // قاعة ما تندمج مع مستودع/مكتب ولو تشابه الاسم والمبنى
    if ($table === 'classrooms' && $pairs) {
      $types = [];
      foreach ($this->mergeRows("SELECT id, place_type FROM classrooms") as $r) {
        $types[(int)$r->id] = in_array((string)($r->place_type ?? ''), ['warehouse', 'office'], true)
          ? (string)$r->place_type : 'classroom';
      }
      $pairs = array_filter($pairs, fn($pair) =>
        ($types[$pair[0]] ?? 'classroom') === ($types[$pair[1]] ?? 'classroom'));
    }
    $conflicts = 0;
    if ($pairs && $this->mergeTableExists('bookings')) {
      foreach ($pairs as [$srcId, $dstId]) {
        $pairType = $type;
        if ($table === 'classrooms') {
          $row = $this->mergeRows("SELECT place_type FROM classrooms WHERE id = :id LIMIT 1",
            [':id' => $srcId])[0] ?? null;
          $pairType = in_array((string)($row->place_type ?? ''), ['warehouse', 'office'], true)
            ? (string)$row->place_type : 'classroom';
        }
        $conflicts += $this->mergeCount("SELECT COUNT(*) AS cnt FROM bookings a
          JOIN bookings b ON b.place_type = a.place_type AND b.booking_date = a.booking_date
            AND b.status = 'confirmed' AND a.status = 'confirmed'
            AND b.start_time < a.end_time AND b.end_time > a.start_time
          WHERE a.place_type = '{$pairType}' AND a.place_id = {$srcId} AND b.place_id = {$dstId}");
      }
    }
    return ['count' => count($pairs), 'booking_conflicts' => $conflicts];
  }


  private function mergeLocationPermissions(int $sourceId, int $targetId): void
  {
    if ($this->mergeTableExists('role_location_scopes')) {
      $this->mergeExec("DELETE s FROM role_location_scopes s
        JOIN role_location_scopes t ON t.role_slug = s.role_slug AND t.location_id = :target
        WHERE s.location_id = :source", [':target' => $targetId, ':source' => $sourceId]);
      $this->mergeExec("UPDATE role_location_scopes SET location_id = :target WHERE location_id = :source",
        [':target' => $targetId, ':source' => $sourceId]);
    }
    if (!$this->mergeTableExists('locations_permissions')) return;
    $flagCols = array_values(array_filter(
      ['can_manage', 'can_add_children', 'can_edit', 'can_delete'],
      fn($col) => $this->mergeColumnExists('locations_permissions', $col)
    ));
    $sourceRows = $this->mergeRows("SELECT * FROM locations_permissions WHERE location_id = :id", [':id' => $sourceId]);
    foreach ($sourceRows as $row) {
      $role = trim((string)($row->role ?? ''));
      $userId = (int)($row->user_id ?? 0);
      $where = $userId > 0 ? "user_id = :identity" : "role = :identity";
      $identity = $userId > 0 ? $userId : $role;
      if ($identity === '' || $identity === 0) continue;
      $existing = $this->mergeRows(
        "SELECT * FROM locations_permissions WHERE location_id = :loc AND {$where} LIMIT 1",
        [':loc' => $targetId, ':identity' => $identity]
      );
      if ($existing) {
        $targetRow = $existing[0];
        if ($flagCols) {
          $sets = [];
          $binds = [':loc' => $targetId, ':identity' => $identity];
          foreach ($flagCols as $i => $col) {
            $sets[] = $this->mergeIdent($col) . " = GREATEST(COALESCE(" . $this->mergeIdent($col) . ",0), :flag{$i})";
            $binds[':flag' . $i] = (int)($row->$col ?? 0);
          }
          $this->mergeExec("UPDATE locations_permissions SET " . implode(',', $sets)
            . " WHERE location_id = :loc AND {$where}", $binds);
        }
      } else {
        $this->mergeExec("UPDATE locations_permissions SET location_id = :target
          WHERE location_id = :source AND {$where}",
          [':target' => $targetId, ':source' => $sourceId, ':identity' => $identity]);
      }
    }
    $this->mergeExec("DELETE FROM locations_permissions WHERE location_id = :id", [':id' => $sourceId]);
  }

  private function mergeGenericLocationRefs(int $sourceId, int $targetId): void
  {
    foreach ($this->mergeReferenceColumns() as $ref) {
      $table = $ref['table'];
      $column = $ref['column'];
      if (in_array($table, ['role_location_scopes', 'locations_permissions'], true)) continue;
      $tbl = $this->mergeIdent($table);
      $col = $this->mergeIdent($column);
      $this->mergeExec("UPDATE IGNORE {$tbl} SET {$col} = :target WHERE {$col} = :source",
        [':target' => $targetId, ':source' => $sourceId]);
      $remaining = $this->mergeCount("SELECT COUNT(*) AS cnt FROM {$tbl} WHERE {$col} = {$sourceId}");
      if ($remaining > 0) {
        throw new RuntimeException('location_ref_conflict:' . $table . '.' . $column);
      }
    }
    // نطاق جرد قطع الغيار المحفوظ JSON: بدّل الرقم واشل التكرار، وخل -1 مثل ما هو
    if ($this->mergeTableExists('spare_stocktake_sessions')
        && $this->mergeColumnExists('spare_stocktake_sessions', 'scope_json')) {
      foreach ($this->mergeRows("SELECT id, scope_json FROM spare_stocktake_sessions WHERE scope_json IS NOT NULL AND scope_json <> ''") as $row) {
        $decoded = json_decode((string)$row->scope_json, true);
        if (!is_array($decoded)) continue;
        $changed = false;
        $next = [];
        foreach ($decoded as $value) {
          $value = (int)$value;
          if ($value === $sourceId) {
            $value = $targetId;
            $changed = true;
          }
          if (!in_array($value, $next, true)) $next[] = $value;
        }
        if ($changed) {
          $this->mergeExec("UPDATE spare_stocktake_sessions SET scope_json = :scope WHERE id = :id",
            [':scope' => json_encode($next), ':id' => (int)$row->id]);
        }
      }
    }
  }

  private function mergeNotes($a, $b): ?string
  {
    $parts = array_values(array_unique(array_filter([
      trim((string)($a ?? '')), trim((string)($b ?? '')),
    ], fn($v) => $v !== '')));
    return $parts ? implode("\n", $parts) : null;
  }

  private function mergePlaceRefs(string $type, int $sourceId, int $targetId, $targetEntity): void
  {
    if ($this->mergeTableExists('bookings')) {
      $sets = ['place_id = :target'];
      $binds = [':target' => $targetId, ':source' => $sourceId, ':type' => $type];
      foreach (['place_name' => 'name', 'campus' => 'campus', 'building' => 'building'] as $col => $field) {
        if ($this->mergeColumnExists('bookings', $col)) {
          $sets[] = $this->mergeIdent($col) . " = :snap_{$col}";
          $binds[':snap_' . $col] = (string)($targetEntity->$field ?? '');
        }
      }
      $this->mergeExec("UPDATE bookings SET " . implode(',', $sets)
        . " WHERE place_type = :type AND place_id = :source", $binds);
    }
    if ($this->mergeTableExists('ticket_places')) {
      // نفس البلاغ مرتبط بالمكانين: حالة «خلص» تغلب، والمكرر ينحذف
      $this->mergeExec("UPDATE ticket_places dst
        JOIN ticket_places src ON src.ticket_id = dst.ticket_id
          AND src.place_type = dst.place_type AND src.place_id = :source
        SET dst.status = CASE WHEN src.status = 'done' THEN 'done' ELSE dst.status END
        WHERE dst.place_type = :type AND dst.place_id = :target",
        [':source' => $sourceId, ':target' => $targetId, ':type' => $type]);
      $this->mergeExec("DELETE src FROM ticket_places src
        JOIN ticket_places dst ON dst.ticket_id = src.ticket_id
          AND dst.place_type = src.place_type AND dst.place_id = :target
        WHERE src.place_type = :type AND src.place_id = :source",
        [':source' => $sourceId, ':target' => $targetId, ':type' => $type]);
      $this->mergeExec("UPDATE ticket_places SET place_id = :target
        WHERE place_type = :type AND place_id = :source",
        [':source' => $sourceId, ':target' => $targetId, ':type' => $type]);
    }
    if ($this->mergeTableExists('inspection_items')) {
      $rows = $this->mergeRows("SELECT * FROM inspection_items WHERE place_type = :type AND place_id = :source",
        [':type' => $type, ':source' => $sourceId]);
      foreach ($rows as $row) {
        $existing = $this->mergeRows("SELECT * FROM inspection_items
          WHERE tour_id = :tour AND place_type = :type AND place_id = :target AND item_key = :item LIMIT 1",
          [':tour' => (int)$row->tour_id, ':type' => $type, ':target' => $targetId, ':item' => (string)$row->item_key]);
        if ($existing) {
          $keep = $existing[0];
          $status = (string)$keep->status;
          if ($status === 'pending' && (string)$row->status !== 'pending') $status = (string)$row->status;
          $this->mergeExec("UPDATE inspection_items SET status = :status, notes = :notes,
              ticket_id = COALESCE(ticket_id, :ticket), checked_by = COALESCE(checked_by, :checked_by),
              checked_by_name = CASE WHEN checked_by_name = '' THEN :checked_name ELSE checked_by_name END,
              checked_at = COALESCE(checked_at, :checked_at)
            WHERE id = :id", [
              ':status' => $status,
              ':notes' => $this->mergeNotes($keep->notes ?? null, $row->notes ?? null),
              ':ticket' => !empty($row->ticket_id) ? (int)$row->ticket_id : null,
              ':checked_by' => !empty($row->checked_by) ? (int)$row->checked_by : null,
              ':checked_name' => (string)($row->checked_by_name ?? ''),
              ':checked_at' => $row->checked_at ?? null,
              ':id' => (int)$keep->id,
            ]);
          $this->mergeExec("DELETE FROM inspection_items WHERE id = :id", [':id' => (int)$row->id]);
        } else {
          $this->mergeExec("UPDATE inspection_items SET place_id = :target, place_name = :name,
              campus = :campus, building = :building WHERE id = :id", [
              ':target' => $targetId,
              ':name' => (string)($targetEntity->name ?? ''),
              ':campus' => (string)($targetEntity->campus ?? ''),
              ':building' => (string)($targetEntity->building ?? ''),
              ':id' => (int)$row->id,
            ]);
        }
      }
    }
    if ($this->mergeTableExists('archive_items')) {
      $this->mergeExec("UPDATE archive_items SET entity_id = :target, entity_name = :name
        WHERE entity_type = :type AND entity_id = :source",
        [':target' => $targetId, ':source' => $sourceId, ':type' => $type,
         ':name' => (string)($targetEntity->name ?? '')]);
    }
    if ($this->mergeTableExists('system_actions')) {
      $module = $type === 'lab' ? 'labs'
        : (in_array($type, ['warehouse', 'office'], true) ? 'places' : 'classrooms');
      $this->mergeExec("UPDATE system_actions SET item_id = :target
        WHERE module = :module AND item_id = :source",
        [':target' => $targetId, ':source' => $sourceId, ':module' => $module]);
    }
    $this->mergeOfficialSnapshots($type, $sourceId, $targetId, $targetEntity);
  }

  private function mergeOfficialSnapshots(string $type, int $sourceId, int $targetId, $targetEntity): void
  {
    if (!$this->mergeTableExists('official_reports')) return;
    $field = $type === 'lab' ? 'selected_labs'
      : (in_array($type, ['warehouse', 'office'], true)
          ? 'selected_warehouses_offices' : 'selected_classrooms');
    if (!$this->mergeColumnExists('official_reports', $field)) return;
    if ($this->mergeColumnExists('official_reports', 'selected_tickets')) {
      foreach ($this->mergeRows("SELECT id, selected_tickets FROM official_reports
                                WHERE selected_tickets IS NOT NULL AND selected_tickets <> ''") as $row) {
        $decoded = json_decode((string)$row->selected_tickets, true);
        if (!is_array($decoded)) continue;
        $changed = false;
        foreach ($decoded as &$ticket) {
          if (!is_array($ticket) || !is_array($ticket['places'] ?? null)) continue;
          $seenPlaces = [];
          $places = [];
          foreach ($ticket['places'] as $place) {
            if (is_array($place) && (string)($place['type'] ?? '') === $type
                && (int)($place['id'] ?? 0) === $sourceId) {
              $place['id'] = $targetId;
              $place['name'] = (string)($targetEntity->name ?? ($place['name'] ?? ''));
              $place['campus'] = (string)($targetEntity->campus ?? ($place['campus'] ?? ''));
              $changed = true;
            }
            $key = is_array($place) ? (string)($place['type'] ?? '') . ':' . (int)($place['id'] ?? 0) : (string)$place;
            if (isset($seenPlaces[$key])) { $changed = true; continue; }
            $seenPlaces[$key] = true;
            $places[] = $place;
          }
          $ticket['places'] = $places;
        }
        unset($ticket);
        if ($changed) {
          $this->mergeExec("UPDATE official_reports SET selected_tickets = :snapshot WHERE id = :id",
            [':snapshot' => json_encode($decoded, JSON_UNESCAPED_UNICODE), ':id' => (int)$row->id]);
        }
      }
    }
    foreach ($this->mergeRows("SELECT id, " . $this->mergeIdent($field) . " AS snapshot FROM official_reports
                              WHERE " . $this->mergeIdent($field) . " IS NOT NULL AND " . $this->mergeIdent($field) . " <> ''") as $row) {
      $decoded = json_decode((string)$row->snapshot, true);
      if (!is_array($decoded)) continue;
      $changed = false;
      $next = [];
      $seen = [];
      foreach ($decoded as $item) {
        if (is_array($item) && (int)($item['id'] ?? 0) === $sourceId) {
          $item['id'] = $targetId;
          $item['name'] = (string)($targetEntity->name ?? ($item['name'] ?? ''));
          $item['campus'] = (string)($targetEntity->campus ?? ($item['campus'] ?? ''));
          if ($type !== 'lab') $item['building'] = (string)($targetEntity->building ?? ($item['building'] ?? ''));
          if (in_array($type, ['warehouse', 'office'], true)) $item['place_type'] = $type;
          $changed = true;
        } elseif (!is_array($item) && (int)$item === $sourceId) {
          $item = $targetId;
          $changed = true;
        }
        $key = is_array($item) ? (string)($item['id'] ?? json_encode($item)) : (string)$item;
        if (isset($seen[$key])) {
          $changed = true;
          continue;
        }
        $seen[$key] = true;
        $next[] = $item;
      }
      if ($changed) {
        $this->mergeExec("UPDATE official_reports SET " . $this->mergeIdent($field) . " = :snapshot WHERE id = :id",
          [':snapshot' => json_encode($next, JSON_UNESCAPED_UNICODE), ':id' => (int)$row->id]);
      }
    }
  }

  private function mergeGenericEntityRefs(string $type, int $sourceId, int $targetId): void
  {
    $suffix = $type === 'lab' ? '_lab_id' : '_classroom_id';
    $exact = $type === 'lab' ? 'lab_id' : 'classroom_id';
    foreach ($this->mergeSchema() as $table => $columns) {
      if (in_array($table, ['labs', 'classrooms', 'lab_device_groups', 'classroom_items'], true)) continue;
      foreach (array_keys($columns) as $column) {
        if ($column !== $exact && !str_ends_with($column, $suffix)) continue;
        $tbl = $this->mergeIdent($table);
        $col = $this->mergeIdent($column);
        $this->mergeExec("UPDATE IGNORE {$tbl} SET {$col} = :target WHERE {$col} = :source",
          [':target' => $targetId, ':source' => $sourceId]);
        if ($this->mergeCount("SELECT COUNT(*) AS cnt FROM {$tbl} WHERE {$col} = {$sourceId}") > 0) {
          throw new RuntimeException('entity_ref_conflict:' . $table . '.' . $column);
        }
      }
    }
  }

  private function mergeLabEntity(int $sourceId, int $targetId): void
  {
    if ($sourceId === $targetId) return;
    $source = $this->mergeRows("SELECT * FROM labs WHERE id = :id LIMIT 1", [':id' => $sourceId])[0] ?? null;
    $target = $this->mergeRows("SELECT * FROM labs WHERE id = :id LIMIT 1", [':id' => $targetId])[0] ?? null;
    if (!$source || !$target) return;
    if ($this->mergeTableExists('lab_device_groups')) {
      foreach ($this->mergeRows("SELECT * FROM lab_device_groups WHERE lab_id = :id", [':id' => $sourceId]) as $group) {
        $existing = [];
        if (trim((string)($group->spec_hash ?? '')) !== '') {
          $existing = $this->mergeRows("SELECT * FROM lab_device_groups WHERE lab_id = :lab AND spec_hash = :hash LIMIT 1",
            [':lab' => $targetId, ':hash' => (string)$group->spec_hash]);
        }
        if ($existing) {
          $keep = $existing[0];
          $sets = ['device_count = device_count + :devices', 'monitor_count = monitor_count + :monitors'];
          $binds = [':devices' => (int)$group->device_count, ':monitors' => (int)$group->monitor_count, ':id' => (int)$keep->id];
          foreach (['device_type','cpu','gpu','ram','storage','psu','os','network','monitor_type','upgrade_status','windows','software'] as $field) {
            if (!$this->mergeColumnExists('lab_device_groups', $field)) continue;
            $sets[] = $this->mergeIdent($field) . " = CASE WHEN COALESCE(" . $this->mergeIdent($field) . ",'') = '' THEN :fill_{$field} ELSE " . $this->mergeIdent($field) . " END";
            $binds[':fill_' . $field] = (string)($group->$field ?? '');
          }
          if ($this->mergeColumnExists('lab_device_groups', 'spec_id')) {
            $sets[] = "spec_id = COALESCE(spec_id, :spec_id)";
            $binds[':spec_id'] = !empty($group->spec_id) ? (int)$group->spec_id : null;
          }
          if ($this->mergeColumnExists('lab_device_groups', 'notes')) {
            $sets[] = "notes = :notes";
            $binds[':notes'] = $this->mergeNotes($keep->notes ?? null, $group->notes ?? null);
          }
          $this->mergeExec("UPDATE lab_device_groups SET " . implode(',', $sets) . " WHERE id = :id", $binds);
          $this->mergeExec("DELETE FROM lab_device_groups WHERE id = :id", [':id' => (int)$group->id]);
        } else {
          $this->mergeExec("UPDATE lab_device_groups SET lab_id = :target WHERE id = :id",
            [':target' => $targetId, ':id' => (int)$group->id]);
        }
      }
    }
    $this->mergePlaceRefs('lab', $sourceId, $targetId, $target);
    $this->mergeGenericEntityRefs('lab', $sourceId, $targetId);
    $this->mergeExec("UPDATE labs SET notes = :notes,
        location_id = COALESCE(location_id, :source_location) WHERE id = :id",
      [':notes' => $this->mergeNotes($target->notes ?? null, $source->notes ?? null),
       ':source_location' => !empty($source->location_id) ? (int)$source->location_id : null,
       ':id' => $targetId]);
    $this->mergeExec("DELETE FROM labs WHERE id = :id", [':id' => $sourceId]);
  }

  private function mergeClassroomEntity(int $sourceId, int $targetId): void
  {
    if ($sourceId === $targetId) return;
    $source = $this->mergeRows("SELECT * FROM classrooms WHERE id = :id LIMIT 1", [':id' => $sourceId])[0] ?? null;
    $target = $this->mergeRows("SELECT * FROM classrooms WHERE id = :id LIMIT 1", [':id' => $targetId])[0] ?? null;
    if (!$source || !$target) return;
    $normType = fn($r) => in_array((string)($r->place_type ?? ''), ['warehouse', 'office'], true)
      ? (string)$r->place_type : 'classroom';
    $actualType = $normType($source);
    if ($actualType !== $normType($target)) return; // أنواع مختلفة ما تندمج
    if ($this->mergeTableExists('classroom_items')) {
      $severity = ['working' => 0, 'needs_maintenance' => 1, 'missing' => 2, 'damaged' => 3];
      foreach ($this->mergeRows("SELECT * FROM classroom_items WHERE classroom_id = :id", [':id' => $sourceId]) as $item) {
        $existing = $this->mergeRows("SELECT * FROM classroom_items
          WHERE classroom_id = :room AND item_type = :type AND serial = :serial LIMIT 1",
          [':room' => $targetId, ':type' => (string)$item->item_type, ':serial' => (string)($item->serial ?? '')]);
        if ($existing) {
          $keep = $existing[0];
          $status = ($severity[(string)$item->status] ?? 0) > ($severity[(string)$keep->status] ?? 0)
            ? (string)$item->status : (string)$keep->status;
          $sets = ['quantity = quantity + :qty', 'status = :status', 'notes = :notes'];
          $binds = [':qty' => (int)$item->quantity, ':status' => $status,
            ':notes' => $this->mergeNotes($keep->notes ?? null, $item->notes ?? null), ':id' => (int)$keep->id];
          if ($this->mergeColumnExists('classroom_items', 'brand_model')) {
            $sets[] = "brand_model = CASE WHEN COALESCE(brand_model,'') = '' THEN :brand ELSE brand_model END";
            $binds[':brand'] = (string)($item->brand_model ?? '');
          }
          if ($this->mergeColumnExists('classroom_items', 'spec_id')) {
            $sets[] = "spec_id = COALESCE(spec_id, :spec_id)";
            $binds[':spec_id'] = !empty($item->spec_id) ? (int)$item->spec_id : null;
          }
          $this->mergeExec("UPDATE classroom_items SET " . implode(',', $sets) . " WHERE id = :id", $binds);
          $this->mergeExec("DELETE FROM classroom_items WHERE id = :id", [':id' => (int)$item->id]);
        } else {
          $this->mergeExec("UPDATE classroom_items SET classroom_id = :target WHERE id = :id",
            [':target' => $targetId, ':id' => (int)$item->id]);
        }
      }
    }
    $this->mergePlaceRefs($actualType, $sourceId, $targetId, $target);
    $this->mergeGenericEntityRefs('classroom', $sourceId, $targetId);
    $this->mergeExec("UPDATE classrooms SET capacity = GREATEST(capacity, :capacity), notes = :notes,
        location_id = COALESCE(location_id, :source_location) WHERE id = :id",
      [':capacity' => (int)($source->capacity ?? 0),
       ':notes' => $this->mergeNotes($target->notes ?? null, $source->notes ?? null),
       ':source_location' => !empty($source->location_id) ? (int)$source->location_id : null,
       ':id' => $targetId]);
    $this->mergeExec("DELETE FROM classrooms WHERE id = :id", [':id' => $sourceId]);
  }


  private function mergeFinalRootName(array $plan, int $locationId): string
  {
    $byId = $plan['tree']['by_id'];
    $mapping = $plan['mapping'];
    $current = $mapping[$locationId] ?? $locationId;
    $guard = 0;
    while ($guard++ < 100 && isset($byId[$current])) {
      $parent = (int)($byId[$current]->parent_id ?? 0);
      if ($parent <= 0) return trim((string)($byId[$current]->name_ar ?? ''));
      $current = $mapping[$parent] ?? $parent;
      // أب خارج شجرة المصدر: اصعد بالشجرة الأصلية
      if (!isset($mapping[$parent])) {
        while ($guard++ < 100 && isset($byId[$current])) {
          $next = (int)($byId[$current]->parent_id ?? 0);
          if ($next <= 0) return trim((string)($byId[$current]->name_ar ?? ''));
          $current = $next;
        }
      }
    }
    return trim((string)($plan['target']->name_ar ?? ''));
  }

  private function alignMergedEntities(array $plan, array $affectedLabIds, array $affectedRoomIds): array
  {
    $stats = ['merged_labs' => 0, 'merged_classrooms' => 0];
    $source = $plan['source'];
    $target = $plan['target'];
    $sourceIsRoot = (int)($source->parent_id ?? 0) === 0;
    $sourceName = trim((string)($source->name_ar ?? ''));
    $buildingMerge = (string)($source->type ?? '') === 'Building'
      && (string)($target->type ?? '') === 'Building';

    if ($this->mergeTableExists('labs')) {
      $ids = $affectedLabIds;
      if ($sourceIsRoot) {
        foreach ($this->mergeRows("SELECT id FROM labs WHERE campus = :campus", [':campus' => $sourceName]) as $row) {
          $ids[] = (int)$row->id;
        }
      }
      foreach (array_values(array_unique($ids)) as $labId) {
        $lab = $this->mergeRows("SELECT * FROM labs WHERE id = :id LIMIT 1", [':id' => $labId])[0] ?? null;
        if (!$lab) continue;
        $desiredCampus = !empty($lab->location_id)
          ? $this->mergeFinalRootName($plan, (int)$lab->location_id)
          : trim((string)($target->name_ar ?? ''));
        if ($desiredCampus === '') continue;
        $duplicate = $this->mergeRows("SELECT * FROM labs WHERE campus = :campus AND name = :name AND id <> :id LIMIT 1",
          [':campus' => $desiredCampus, ':name' => (string)$lab->name, ':id' => $labId])[0] ?? null;
        if ($duplicate) {
          $this->mergeLabEntity($labId, (int)$duplicate->id);
          $stats['merged_labs']++;
        } elseif ((string)$lab->campus !== $desiredCampus) {
          $this->mergeExec("UPDATE labs SET campus = :campus WHERE id = :id",
            [':campus' => $desiredCampus, ':id' => $labId]);
        }
      }
      // معملان على نفس موقع الهدف بعد دمج ابن مكرر: ادمج الكيانات نفسها
      $finalLocIds = array_values(array_unique(array_map(
        fn($id) => (int)($plan['mapping'][$id] ?? $id), $plan['source_subtree']
      )));
      $groups = [];
      foreach ($this->mergeRows("SELECT * FROM labs WHERE location_id IN (" . $this->mergeIdList($finalLocIds) . ") ORDER BY id ASC") as $lab) {
        $groups[(int)$lab->location_id][] = $lab;
      }
      foreach ($groups as $labs) {
        if (count($labs) < 2) continue;
        $keeper = $labs[0];
        foreach ($labs as $lab) {
          if (in_array((int)$lab->id, $affectedLabIds, true)) continue;
          $keeper = $lab;
          break;
        }
        foreach ($labs as $lab) {
          if ((int)$lab->id === (int)$keeper->id) continue;
          $this->mergeLabEntity((int)$lab->id, (int)$keeper->id);
          $stats['merged_labs']++;
        }
      }
    }

    if ($this->mergeTableExists('classrooms')) {
      $ids = $affectedRoomIds;
      if ($sourceIsRoot) {
        foreach ($this->mergeRows("SELECT id FROM classrooms WHERE campus = :campus", [':campus' => $sourceName]) as $row) {
          $ids[] = (int)$row->id;
        }
      }
      foreach (array_values(array_unique($ids)) as $roomId) {
        $room = $this->mergeRows("SELECT * FROM classrooms WHERE id = :id LIMIT 1", [':id' => $roomId])[0] ?? null;
        if (!$room) continue;
        $desiredCampus = !empty($room->location_id)
          ? $this->mergeFinalRootName($plan, (int)$room->location_id)
          : trim((string)($target->name_ar ?? ''));
        if ($desiredCampus === '') continue;
        $desiredBuilding = $buildingMerge && in_array($roomId, $affectedRoomIds, true)
          ? trim((string)($target->name_ar ?? '')) : (string)($room->building ?? '');
        $typeCond = $this->mergeColumnExists('classrooms', 'place_type')
          ? " AND COALESCE(NULLIF(place_type,''),'classroom') = :ptype" : '';
        $dupBinds = [':campus' => $desiredCampus, ':building' => $desiredBuilding,
           ':name' => (string)$room->name, ':id' => $roomId];
        if ($typeCond !== '') {
          $dupBinds[':ptype'] = in_array((string)($room->place_type ?? ''), ['warehouse', 'office'], true)
            ? (string)$room->place_type : 'classroom';
        }
        $duplicate = $this->mergeRows("SELECT * FROM classrooms
          WHERE campus = :campus AND building = :building AND name = :name AND id <> :id{$typeCond} LIMIT 1",
          $dupBinds)[0] ?? null;
        if ($duplicate) {
          $this->mergeClassroomEntity($roomId, (int)$duplicate->id);
          $stats['merged_classrooms']++;
        } elseif ((string)$room->campus !== $desiredCampus || (string)($room->building ?? '') !== $desiredBuilding) {
          $this->mergeExec("UPDATE classrooms SET campus = :campus, building = :building WHERE id = :id",
            [':campus' => $desiredCampus, ':building' => $desiredBuilding, ':id' => $roomId]);
        }
      }
      $finalLocIds = array_values(array_unique(array_map(
        fn($id) => (int)($plan['mapping'][$id] ?? $id), $plan['source_subtree']
      )));
      $groups = [];
      foreach ($this->mergeRows("SELECT * FROM classrooms WHERE location_id IN (" . $this->mergeIdList($finalLocIds) . ") ORDER BY id ASC") as $room) {
        $gType = in_array((string)($room->place_type ?? ''), ['warehouse', 'office'], true)
          ? (string)$room->place_type : 'classroom';
        $groups[(int)$room->location_id . ':' . $gType][] = $room;
      }
      foreach ($groups as $rooms) {
        if (count($rooms) < 2) continue;
        $keeper = $rooms[0];
        foreach ($rooms as $room) {
          if (in_array((int)$room->id, $affectedRoomIds, true)) continue;
          $keeper = $room;
          break;
        }
        foreach ($rooms as $room) {
          if ((int)$room->id === (int)$keeper->id) continue;
          $this->mergeClassroomEntity((int)$room->id, (int)$keeper->id);
          $stats['merged_classrooms']++;
        }
      }
    }

    // لقطات المقر بالحجوزات/الجولات/التقارير: وحّد اسم مقر المصدر
    // باسم الهدف النهائي حتى ما تنقسم الفلاتر بعد الدمج. نص الخطاب
    // الرسمي نفسه ما ينلمس.
    if ($sourceIsRoot && $sourceName !== '') {
      $finalCampus = $this->mergeFinalRootName($plan, (int)$target->id);
      if ($finalCampus !== '' && $finalCampus !== $sourceName) {
        foreach (['bookings', 'inspection_items', 'inspection_tours'] as $table) {
          if ($this->mergeTableExists($table) && $this->mergeColumnExists($table, 'campus')) {
            $this->mergeExec("UPDATE " . $this->mergeIdent($table) . " SET campus = :target WHERE campus = :source",
              [':target' => $finalCampus, ':source' => $sourceName]);
          }
        }
        if ($this->mergeTableExists('official_reports') && $this->mergeColumnExists('official_reports', 'campuses')) {
          foreach ($this->mergeRows("SELECT id, campuses FROM official_reports WHERE campuses IS NOT NULL AND campuses <> ''") as $row) {
            $decoded = json_decode((string)$row->campuses, true);
            if (!is_array($decoded)) {
              $decoded = preg_split('/[،,\r\n]+/u', (string)$row->campuses) ?: [];
            }
            $next = [];
            $changed = false;
            foreach ($decoded as $campus) {
              $campus = trim((string)$campus);
              if ($campus === $sourceName) {
                $campus = $finalCampus;
                $changed = true;
              }
              if ($campus !== '' && !in_array($campus, $next, true)) $next[] = $campus;
            }
            if ($changed) {
              $this->mergeExec("UPDATE official_reports SET campuses = :campuses WHERE id = :id",
                [':campuses' => json_encode($next, JSON_UNESCAPED_UNICODE), ':id' => (int)$row->id]);
            }
          }
        }
      }
    }
    return $stats;
  }

  public function mergeLocations(int $sourceId, int $targetId, ?int $userId = null, string $expectedFingerprint = ''): array
  {
    $preview = $this->mergePreview($sourceId, $targetId);
    if ($expectedFingerprint !== '' && !hash_equals($preview['fingerprint'], $expectedFingerprint)) {
      throw new InvalidArgumentException('stale_preview');
    }
    $this->db->beginTransaction();
    try {
      $tree = $this->mergeTree(true);
      $plan = $this->buildMergePlan($sourceId, $targetId, $tree);
      // بصمة الشجرة داخل القفل: لو تغيّرت بعد المعاينة وقّف
      $lockedPreviewCounts = $preview['counts'];
      $treeFingerprint = [];
      foreach ($tree['by_id'] as $id => $row) {
        $treeFingerprint[] = [$id, (int)($row->parent_id ?? 0), (string)($row->name_ar ?? ''), (string)($row->type ?? '')];
      }
      $lockedFingerprint = hash('sha256', json_encode(
        [$sourceId, $targetId, $treeFingerprint, $lockedPreviewCounts], JSON_UNESCAPED_UNICODE
      ));
      if ($expectedFingerprint !== '' && !hash_equals($lockedFingerprint, $expectedFingerprint)) {
        throw new InvalidArgumentException('stale_preview');
      }

      $affectedLabIds = $this->mergeEntityIds('labs', $plan['source_subtree']);
      $affectedRoomIds = $this->mergeEntityIds('classrooms', $plan['source_subtree']);

      // 1) صلاحيات ونطاقات، ثم كل مراجع location_id بالمخطط الفعلي
      foreach ($plan['pairs'] as $pair) {
        $this->mergeLocationPermissions((int)$pair['source_id'], (int)$pair['target_id']);
      }
      foreach ($plan['pairs'] as $pair) {
        $this->mergeGenericLocationRefs((int)$pair['source_id'], (int)$pair['target_id']);
      }

      // 2) أكمل بيانات الهدف الناقصة من المصدر، وانقل الأبناء غير المكررين
      foreach ($plan['pairs'] as $pair) {
        $src = $plan['tree']['by_id'][(int)$pair['source_id']];
        $dst = $plan['tree']['by_id'][(int)$pair['target_id']];
        $sets = [];
        $binds = [':id' => (int)$pair['target_id']];
        if (trim((string)($dst->name_en ?? '')) === '' && trim((string)($src->name_en ?? '')) !== '') {
          $sets[] = 'name_en = :name_en';
          $binds[':name_en'] = (string)$src->name_en;
        }
        if (((string)($dst->type ?? '') === 'Other' || trim((string)($dst->type ?? '')) === '')
            && trim((string)($src->type ?? '')) !== '' && (string)$src->type !== 'Other') {
          $sets[] = 'type = :type';
          $binds[':type'] = (string)$src->type;
        }
        if ($sets) {
          $this->mergeExec("UPDATE locations SET " . implode(',', $sets) . " WHERE id = :id", $binds);
        }
      }
      foreach ($plan['moved_ids'] as $movedId) {
        $oldParent = (int)($plan['tree']['by_id'][$movedId]->parent_id ?? 0);
        $newParent = (int)($plan['mapping'][$oldParent] ?? $targetId);
        if ($newParent !== $oldParent) {
          $this->mergeExec("UPDATE locations SET parent_id = :parent WHERE id = :id",
            [':parent' => $newParent, ':id' => (int)$movedId]);
        }
      }

      // 3) وحّد هوية المعامل/القاعات حتى المزامنة ما ترجع تنشئ المصدر
      $entityStats = $this->alignMergedEntities($plan, $affectedLabIds, $affectedRoomIds);

      // 4) احذف عقد المصدر المكررة من الأعمق للأعلى
      $deletePairs = $plan['pairs'];
      usort($deletePairs, fn($a, $b) => (int)$b['depth'] <=> (int)$a['depth']);
      foreach ($deletePairs as $pair) {
        $this->mergeExec("DELETE FROM locations WHERE id = :id", [':id' => (int)$pair['source_id']]);
      }

      $stats = array_merge($preview['counts'], $entityStats, [
        'source_name' => (string)($plan['source']->name_ar ?? ''),
        'target_name' => (string)($plan['target']->name_ar ?? ''),
      ]);
      if ($this->mergeTableExists('locations_audit')) {
        try {
          $this->audit($targetId, $userId, 'merge_locations', json_encode([
            'source_id' => $sourceId,
            'source_name' => $stats['source_name'],
            'target_id' => $targetId,
            'target_name' => $stats['target_name'],
            'counts' => $preview['counts'],
            'merged_labs' => $entityStats['merged_labs'],
            'merged_classrooms' => $entityStats['merged_classrooms'],
          ], JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) {
          error_log('[Location::mergeLocations audit] ' . $e->getMessage());
        }
      }
      $this->db->commit();
      // سجل الإجراءات بعد الالتزام: إنشاء جدوله عند الحاجة DDL
      // ممكن ينهي المعاملة ضمنياً لو صار داخلها
      try {
        if (class_exists('ActionLog')) ActionLog::record([
          'module' => 'assets',
          'action_type' => 'merge',
          'item_id' => $targetId,
          'item_name' => 'موقع: ' . $stats['target_name'],
          'location_id' => $targetId,
          'location_name' => $stats['target_name'],
          'user_id' => $userId,
          'note' => 'دمج موقع «' . $stats['source_name'] . '» (#' . $sourceId . ') داخل «'
            . $stats['target_name'] . '» (#' . $targetId . ')',
          'before_data' => ['source_id' => $sourceId, 'source_name' => $stats['source_name']],
          'after_data' => ['target_id' => $targetId, 'target_name' => $stats['target_name'], 'counts' => $preview['counts']],
        ]);
      } catch (Throwable $e) {
        error_log('[Location::mergeLocations action log] ' . $e->getMessage());
      }
      return $stats;
    } catch (Throwable $e) {
      try { $this->db->rollBack(); } catch (Throwable $ignored) {}
      throw $e;
    }
  }

}
