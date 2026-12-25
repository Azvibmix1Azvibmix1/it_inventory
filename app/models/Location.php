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

  // حذف موقع بأمان: يعيد true بس لو انحذف صف فعلاً، وfalse لو
  // العقدة مربوطة بأي مرجع (أبناء، أجهزة، قطع غيار وحركاتها
  // وجردها، معامل/قاعات، بلاغات، نطاقات) بدل ترك مراجع يتيمة.
  public function delete($id)
  {
    $id = (int)$id;
    if ($id <= 0) return false;
    $pdo = $this->db->getConnection();
    $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
    try {
      if ($ownTx) $this->db->beginTransaction();
      $this->db->query("SELECT id FROM locations WHERE id = :id LIMIT 1 FOR UPDATE");
      $this->db->bind(':id', $id);
      if (!$this->db->single()) {
        if ($ownTx) $this->db->rollBack();
        return false;
      }
      if ($this->locationDeleteBlocked($id)) {
        if ($ownTx) $this->db->rollBack();
        return false;
      }
      // صلاحيات/سجل العقدة نفسها يروح معها (مو مرجع خارجي يمنع)
      foreach (['locations_permissions', 'locations_audit'] as $tbl) {
        if ($this->mergeTableExists($tbl)) {
          $this->mergeExec("DELETE FROM " . $this->mergeIdent($tbl)
            . " WHERE location_id = :id", [':id' => $id]);
        }
      }
      $deleted = $this->mergeExec("DELETE FROM locations WHERE id = :id", [':id' => $id]);
      if ($ownTx) $this->db->commit();
      return $deleted > 0;
    } catch (Throwable $e) {
      if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
        try { $this->db->rollBack(); } catch (Throwable $ignored) {}
      }
      error_log('[Location::delete] ' . $e->getMessage());
      return false;
    }
  }

  /** أي مرجع يمنع حذف عقدة الموقع؟ يشمل نطاق جرد قطع الغيار JSON */
  private function locationDeleteBlocked(int $id): bool
  {
    if ($this->mergeCount("SELECT COUNT(*) AS cnt FROM locations WHERE parent_id = {$id}") > 0) {
      return true;
    }
    foreach ($this->mergeReferenceColumns() as $ref) {
      if (in_array($ref['table'], ['locations', 'locations_permissions', 'locations_audit', 'system_actions'], true)) {
        continue;
      }
      $count = $this->mergeCount("SELECT COUNT(*) AS cnt FROM "
        . $this->mergeIdent($ref['table']) . " WHERE "
        . $this->mergeIdent($ref['column']) . " = {$id}");
      if ($count > 0) return true;
    }
    if ($this->mergeTableExists('spare_stocktake_sessions')
        && $this->mergeColumnExists('spare_stocktake_sessions', 'scope_json')) {
      foreach ($this->mergeRows("SELECT scope_json FROM spare_stocktake_sessions
                                  WHERE scope_json IS NOT NULL AND scope_json <> ''") as $row) {
        $decoded = json_decode((string)$row->scope_json, true);
        if (is_array($decoded) && in_array($id, array_map('intval', $decoded), true)) {
          return true;
        }
      }
    }
    return false;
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

  private static ?array $mergeSchemaCache = null;
  private ?array $duplicateLabIdentitiesCache = null;

  private function mergeIdent(string $name): string
  {
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
      throw new InvalidArgumentException('invalid_identifier');
    }
    return '`' . $name . '`';
  }

  private function mergeSchema(): array
  {
    // كاش على مستوى الطلب: إنشاء Location جديد لكل صف استيراد كان
    // يعيد استعلام INFORMATION_SCHEMA الثقيل عشرات المرات ويعلّق
    // المعاينة. المخطط ما يتغير أثناء الطلب الواحد.
    if (self::$mergeSchemaCache !== null) return self::$mergeSchemaCache;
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
    return self::$mergeSchemaCache = $schema;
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

  /**
   * مقارنة طبيعية للأسماء العربية والإنجليزية: الأرقام بقيمتها
   * (2 قبل 10، وتُحوّل الأرقام العربية المشرقية)، والحروف العربية
   * بترتيبها الأبجدي بعد توحيد صور الهمزة والتاء المربوطة والألف
   * المقصورة. تُستخدم لترتيب المقرات والمباني والأماكن بثبات في
   * الشاشة والطباعة والتصدير بدل ترتيب نسبة الجاهزية أو البايتات.
   */
  public static function compareNaturalNames(string $a, string $b): int
  {
    $chunksA = self::naturalSortChunks($a);
    $chunksB = self::naturalSortChunks($b);
    $count = max(count($chunksA), count($chunksB));
    for ($i = 0; $i < $count; $i++) {
      if (!isset($chunksA[$i])) return -1;
      if (!isset($chunksB[$i])) return 1;
      [$aNumber, $aText] = $chunksA[$i];
      [$bNumber, $bText] = $chunksB[$i];
      if ($aNumber && $bNumber) {
        $aDigits = ltrim($aText, '0');
        $bDigits = ltrim($bText, '0');
        $cmp = strlen($aDigits) <=> strlen($bDigits);
        if ($cmp === 0) $cmp = strcmp($aDigits, $bDigits) <=> 0;
        if ($cmp !== 0) return $cmp;
        continue;
      }
      if ($aNumber !== $bNumber) return $aNumber ? -1 : 1;
      $cmp = self::compareNaturalText($aText, $bText);
      if ($cmp !== 0) return $cmp;
    }
    return strcmp(trim($a), trim($b)) <=> 0;
  }

  private static function naturalSortChunks(string $name): array
  {
    $name = strtr($name, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
      '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
    $name = self::normalizeMergeName($name);
    if ($name === '') return [];
    preg_match_all('/\d+|[^\d]+/u', $name, $matches);
    $chunks = [];
    foreach ($matches[0] ?? [] as $chunk) {
      $chunk = trim($chunk);
      if ($chunk === '') continue;
      $chunks[] = [ctype_digit($chunk), $chunk];
    }
    return $chunks;
  }

  private static function compareNaturalText(string $a, string $b): int
  {
    $aLatin = (bool)preg_match('/^[a-z]/', $a);
    $bLatin = (bool)preg_match('/^[a-z]/', $b);
    // أكواد المباني اللاتينية (A2-11 وG) قبل الأسماء العربية.
    if ($aLatin !== $bLatin) return $aLatin ? -1 : 1;
    if ($aLatin) return strcasecmp($a, $b) <=> 0;
    return strcmp(self::arabicSortRank($a), self::arabicSortRank($b)) <=> 0;
  }

  private static function arabicSortRank(string $text): string
  {
    static $order = null;
    if ($order === null) {
      $order = [];
      foreach (mb_str_split('ابتثجحخدذرزسشصضطظعغفقكلمنهوي') as $i => $letter) {
        $order[$letter] = $i;
      }
      $order['ؤ'] = $order['و'];
      $order['ئ'] = $order['ي'];
      $order['ء'] = -1;
    }
    $rank = '';
    foreach (mb_str_split($text) as $char) {
      if ($char === ' ') {
        $rank .= '00';
      } elseif (isset($order[$char])) {
        $rank .= sprintf('%02d', $order[$char] + 1);
      } else {
        // أي حرف آخر بعد الحروف العربية المعروفة، بترتيب ثابت.
        $rank .= '99' . sprintf('%06d', mb_ord($char));
      }
    }
    return $rank;
  }

  /**
   * ترتيب المقرات: المقر الرئيسي أولاً بصوره كلها، ثم بقية المقرات
   * أبجدياً مع تجاهل «ال» التعريف، و«دون مقر» أخيراً دائماً.
   */
  public static function compareCampusNames(string $a, string $b): int
  {
    $rank = function (string $name): int {
      $key = self::normalizeMergeName($name);
      if ($key === '' || in_array($key, ['دون مقر', 'no campus'], true)) return 2;
      if (preg_match('/^(?:المقر الرئيسي|مقر رئيسي|main campus)(?:\s|$)/u', $key)) return 0;
      return 1;
    };
    $cmp = $rank($a) <=> $rank($b);
    if ($cmp !== 0) return $cmp;
    $stripArticle = function (string $name): string {
      $words = explode(' ', self::normalizeMergeName($name));
      foreach ($words as &$word) {
        if (mb_strlen($word) > 3 && str_starts_with($word, 'ال')) {
          $word = mb_substr($word, 2);
        }
      }
      unset($word);
      return implode(' ', $words);
    };
    $cmp = self::compareNaturalNames($stripArticle($a), $stripArticle($b));
    return $cmp !== 0 ? $cmp : self::compareNaturalNames($a, $b);
  }

  /**
   * ترتيب المباني طبيعياً برقمها أو كودها أو حرفها
   * (1 ثم 2 ثم 10 ثم A2-11 ثم G ثم أ)، و«دون مبنى» أخيراً دائماً.
   */
  public static function compareBuildingNames(string $a, string $b): int
  {
    $suffix = function (string $name): ?string {
      $key = self::normalizeMergeName($name);
      if ($key === '' || in_array($key, ['دون مبنى', 'دون مبني', 'no building'], true)) {
        return null;
      }
      $normalized = self::normalizeBuildingName($name);
      $normalized = preg_replace('/^مبن[يى]\s+/u', '', $normalized) ?? $normalized;
      return trim($normalized);
    };
    $aSuffix = $suffix($a);
    $bSuffix = $suffix($b);
    if ($aSuffix === null || $bSuffix === null) {
      return ($aSuffix === null) <=> ($bSuffix === null);
    }
    $cmp = self::compareNaturalNames($aSuffix, $bSuffix);
    return $cmp !== 0 ? $cmp : self::compareNaturalNames($a, $b);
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

  public function mergePreview(int $sourceId, int $targetId, ?array $tree = null): array
  {
    $plan = $this->buildMergePlan($sourceId, $targetId, $tree);
    $ids = $plan['source_subtree'];
    $idList = $this->mergeIdList($ids);
    $labIds = $this->mergeEntityIds('labs', $ids);
    $roomIds = $this->mergeEntityIds('classrooms', $ids);
    // التنفيذ يوحّد أيضاً كيانات مقر المصدر اللي موقعها خارج الشجرة
    // أو بلا موقع: تدخل المعاينة والبصمة، فما يندمج شي برا المعاينة
    if ((int)($plan['source']->parent_id ?? 0) === 0) {
      $sourceCampus = trim((string)($plan['source']->name_ar ?? ''));
      if ($sourceCampus !== '') {
        foreach (['labs' => &$labIds, 'classrooms' => &$roomIds] as $tbl => &$entityIds) {
          if (!$this->mergeTableExists($tbl) || !$this->mergeColumnExists($tbl, 'campus')) continue;
          foreach ($this->mergeRows("SELECT id FROM " . $this->mergeIdent($tbl)
              . " WHERE campus = :campus", [':campus' => $sourceCampus]) as $row) {
            $entityIds[] = (int)$row->id;
          }
        }
        unset($entityIds);
      }
    }
    $labIds = array_values(array_unique(array_map('intval', $labIds)));
    $roomIds = array_values(array_unique(array_map('intval', $roomIds)));
    sort($labIds);
    sort($roomIds);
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
    $importPlan = $this->mergeImportMappingPlan($plan);
    $scopeWidening = $this->mergeScopeWidening($plan);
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
      'import_mappings' => count($importPlan),
      'scope_widening_users' => $scopeWidening['users'],
      'scope_widening_roles' => $scopeWidening['roles'],
    ];
    $treeFingerprint = [];
    foreach ($plan['tree']['by_id'] as $id => $row) {
      $treeFingerprint[] = [$id, (int)($row->parent_id ?? 0), (string)($row->name_ar ?? ''), (string)($row->type ?? '')];
    }
    // البصمة على الهويات نفسها مو الأعداد بس: تبديل كيان/نطاق/ربط
    // استيراد بآخر بنفس العدد بعد المعاينة يوقف الدمج ويطلب معاينة جديدة
    $fingerprint = hash('sha256', json_encode([
      $sourceId, $targetId, $treeFingerprint, $counts, $plan['mapping'],
      $labIds, $roomIds, $duplicateLabs['pairs'], $duplicateRooms['pairs'],
      $scopeWidening['identities'], $importPlan,
    ], JSON_UNESCAPED_UNICODE));
    return [
      'source' => $plan['source'],
      'target' => $plan['target'],
      'counts' => $counts,
      'deduped' => array_map(fn($id) => [
        'source' => $plan['tree']['by_id'][$id],
        'target' => $plan['tree']['by_id'][$plan['mapping'][$id]],
      ], $plan['deduped_ids']),
      'fingerprint' => $fingerprint,
      'affected_lab_ids' => $labIds,
      'affected_room_ids' => $roomIds,
      'duplicate_pairs' => [
        'labs' => $duplicateLabs['pairs'],
        'classrooms' => $duplicateRooms['pairs'],
      ],
      'import_mappings' => $importPlan,
      'scope_widening' => $scopeWidening,
    ];
  }

  /**
   * أزواج الكيانات المكررة اللي التنفيذ بيندمجها فعلاً، بنفس منطق
   * alignMergedEntities حرفياً: هوية المقر/المبنى/الاسم/النوع بعد
   * النقل، أو نفس موقع الهدف النهائي. التنفيذ ما يدمج إلا هالأزواج.
   */
  private function mergeDuplicateEntityPreview(string $table, array $plan, array $sourceEntityIds): array
  {
    if (!$this->mergeTableExists($table)) {
      return ['count' => 0, 'booking_conflicts' => 0, 'pairs' => []];
    }
    $type = $table === 'labs' ? 'lab' : 'classroom';
    $pairs = [];
    $buildingMerge = (string)($plan['source']->type ?? '') === 'Building'
      && (string)($plan['target']->type ?? '') === 'Building';
    $normType = fn($r) => in_array((string)($r->place_type ?? ''), ['warehouse', 'office'], true)
      ? (string)$r->place_type : 'classroom';
    foreach ($sourceEntityIds as $entityId) {
      $entity = $this->mergeRows("SELECT * FROM " . $this->mergeIdent($table)
        . " WHERE id = :id LIMIT 1", [':id' => (int)$entityId])[0] ?? null;
      if (!$entity) continue;
      $desiredCampus = !empty($entity->location_id)
        ? $this->mergeFinalRootName($plan, (int)$entity->location_id)
        : trim((string)($plan['target']->name_ar ?? ''));
      if ($desiredCampus === '') continue;
      $sql = "SELECT * FROM " . $this->mergeIdent($table)
        . " WHERE campus = :campus AND name = :name AND id <> :id";
      $binds = [':campus' => $desiredCampus, ':name' => (string)$entity->name,
                ':id' => (int)$entityId];
      if ($table === 'classrooms') {
        $desiredBuilding = $buildingMerge && in_array((int)$entityId, $sourceEntityIds, true)
          ? trim((string)($plan['target']->name_ar ?? ''))
          : (string)($entity->building ?? '');
        $sql .= " AND building = :building";
        $binds[':building'] = $desiredBuilding;
      }
      foreach ($this->mergeRows($sql . " ORDER BY id ASC", $binds) as $dstRow) {
        if ($table === 'classrooms' && $normType($entity) !== $normType($dstRow)) continue;
        $pairs[(int)$entityId . ':' . (int)$dstRow->id] = [(int)$entityId, (int)$dstRow->id];
        break; // التنفيذ يدمج بأول مكرر بس
      }
    }
    // نفس موقع الهدف النهائي بعد دمج ابن مكرر: المتأثر يندمج بالباقي،
    // وكيانات الهدف القائمة أصلاً ما تندمج ببعضها برا المعاينة
    $finalLocIds = array_values(array_unique(array_map(
      fn($id) => (int)($plan['mapping'][$id] ?? $id), $plan['source_subtree']
    )));
    $groups = [];
    foreach ($this->mergeRows("SELECT * FROM " . $this->mergeIdent($table)
        . " WHERE location_id IN (" . $this->mergeIdList($finalLocIds) . ") ORDER BY id ASC") as $row) {
      $key = (int)$row->location_id . ($table === 'classrooms' ? ':' . $normType($row) : '');
      $groups[$key][] = $row;
    }
    foreach ($groups as $rows) {
      if (count($rows) < 2) continue;
      $keeper = $rows[0];
      foreach ($rows as $row) {
        if (!in_array((int)$row->id, $sourceEntityIds, true)) { $keeper = $row; break; }
      }
      foreach ($rows as $row) {
        if ((int)$row->id === (int)$keeper->id) continue;
        if (!in_array((int)$row->id, $sourceEntityIds, true)) continue;
        $pairs[(int)$row->id . ':' . (int)$keeper->id] = [(int)$row->id, (int)$keeper->id];
      }
    }
    $pairs = array_values($pairs);
    usort($pairs, fn($a, $b) => $a <=> $b);
    $conflicts = 0;
    if ($pairs && $this->mergeTableExists('bookings')) {
      foreach ($pairs as [$srcId, $dstId]) {
        $pairType = $type;
        if ($table === 'classrooms') {
          $row = $this->mergeRows("SELECT place_type FROM classrooms WHERE id = :id LIMIT 1",
            [':id' => $srcId])[0] ?? null;
          $pairType = $row ? $normType($row) : 'classroom';
        }
        $conflicts += $this->mergeCount("SELECT COUNT(*) AS cnt FROM bookings a
          JOIN bookings b ON b.place_type = a.place_type AND b.booking_date = a.booking_date
            AND b.status IN ('pending', 'confirmed') AND a.status IN ('pending', 'confirmed')
            AND b.start_time < a.end_time AND b.end_time > a.start_time
          WHERE a.place_type = '{$pairType}' AND a.place_id = {$srcId} AND b.place_id = {$dstId}");
      }
    }
    return ['count' => count($pairs), 'booking_conflicts' => $conflicts, 'pairs' => $pairs];
  }

  /** اسم مقر عقدة بالشجرة الأصلية قبل الدمج */
  private function mergeOriginalRootName(array $plan, int $locationId): string
  {
    $byId = $plan['tree']['by_id'];
    $current = $locationId;
    $guard = 0;
    while ($guard++ < 100 && isset($byId[$current])) {
      $parent = (int)($byId[$current]->parent_id ?? 0);
      if ($parent <= 0) return trim((string)($byId[$current]->name_ar ?? ''));
      $current = $parent;
    }
    return '';
  }

  /**
   * روابط استيراد محفوظة وجهتها مقر/مبنى بيندمج: خطتها بالمعاينة
   * (قديم ← جديد) وتنفيذها بنفس المعاملة، حتى ملف بنفس النمط ما
   * يرجع ينشئ المقر/المبنى المحذوف. مفتاح المجموعة (هوية الملف
   * الأصلية) ما يتغير.
   */
  private function mergeImportMappingPlan(array $plan): array
  {
    if (!$this->mergeTableExists('import_mappings')) return [];
    $sourceIsRoot = (int)($plan['source']->parent_id ?? 0) === 0;
    $sourceCampus = trim((string)($plan['source']->name_ar ?? ''));
    $finalCampus = $this->mergeFinalRootName($plan, (int)$plan['target']->id);
    $buildingRenames = [];
    foreach ($plan['pairs'] as $pair) {
      $src = $plan['tree']['by_id'][(int)$pair['source_id']] ?? null;
      $dst = $plan['tree']['by_id'][(int)$pair['target_id']] ?? null;
      if (!$src || !$dst || (string)($src->type ?? '') !== 'Building') continue;
      $buildingRenames[] = [
        'from_key' => self::buildingKey((string)($src->name_ar ?? '')),
        'from_campus' => $this->mergeOriginalRootName($plan, (int)$pair['source_id']),
        'to_building' => trim((string)($dst->name_ar ?? '')),
        'to_campus' => $this->mergeFinalRootName($plan, (int)$pair['target_id']),
      ];
    }
    if (!$sourceIsRoot && $buildingRenames === []) return [];
    $out = [];
    foreach ($this->mergeRows("SELECT * FROM import_mappings ORDER BY id ASC") as $row) {
      $campus = trim((string)($row->campus ?? ''));
      $building = trim((string)($row->building ?? ''));
      $newCampus = $campus;
      $newBuilding = $building;
      if ($sourceIsRoot && $campus === $sourceCampus && $finalCampus !== '') {
        $newCampus = $finalCampus;
      }
      foreach ($buildingRenames as $rename) {
        if ($building === '' || $rename['from_key'] === ''
            || self::buildingKey($building) !== $rename['from_key']) continue;
        // يطابق بس لو مقر الربط هو مقر المبنى المصدر، أو تغيّر له
        // بقاعدة دمج المقر فوق — مبنى بنفس الاسم بمقر ثانٍ ما ينلمس
        $campusMatches = $campus === $rename['from_campus']
          || ($sourceIsRoot && $campus === $sourceCampus && $newCampus === $rename['to_campus']);
        if (!$campusMatches) continue;
        $newBuilding = $rename['to_building'];
        if ($rename['to_campus'] !== '') $newCampus = $rename['to_campus'];
      }
      if ($newCampus === $campus && $newBuilding === $building) continue;
      $out[] = [
        'id' => (int)$row->id,
        'pattern_key' => (string)($row->pattern_key ?? ''),
        'group_key' => (string)($row->group_key ?? ''),
        'campus' => $campus,
        'building' => $building,
        'default_action' => (string)($row->default_action ?? ''),
        'new_campus' => $newCampus,
        'new_building' => $newBuilding,
      ];
    }
    return $out;
  }

  /**
   * توسيع نطاق صامت ما يمشي: نطاق على شجرة المصدر ينتقل لعقدة
   * الهدف، فيشمل فروع الهدف القائمة أصلاً. نعدّ الهويات المتأثرة
   * للمعاينة والبصمة، والتأكيد يطلب إقراراً صريحاً بالمتحكم.
   */
  private function mergeScopeWidening(array $plan): array
  {
    $identities = [];
    $users = [];
    $roles = [];
    $idList = $this->mergeIdList($plan['source_subtree']);
    if ($this->mergeTableExists('role_location_scopes')) {
      foreach ($this->mergeRows("SELECT role_slug, location_id FROM role_location_scopes
                                  WHERE location_id IN ({$idList}) ORDER BY role_slug, location_id") as $row) {
        $slug = trim((string)($row->role_slug ?? ''));
        if ($slug === '') continue;
        $identities[] = ['role_scope', $slug, (int)$row->location_id,
                         (int)($plan['mapping'][(int)$row->location_id] ?? 0)];
        $roles[$slug] = true;
      }
    }
    if ($this->mergeTableExists('locations_permissions')) {
      foreach ($this->mergeRows("SELECT * FROM locations_permissions
                                  WHERE location_id IN ({$idList}) ORDER BY id ASC") as $row) {
        $userId = (int)($row->user_id ?? 0);
        $role = trim((string)($row->role ?? ''));
        if ($userId <= 0 && $role === '') continue;
        $identities[] = ['location_perm', $userId, $role, (int)$row->location_id,
                         (int)($plan['mapping'][(int)$row->location_id] ?? 0),
                         (int)($row->can_manage ?? 0), (int)($row->can_add_children ?? 0),
                         (int)($row->can_edit ?? 0), (int)($row->can_delete ?? 0)];
        if ($userId > 0) $users[$userId] = true;
        if ($role !== '') $roles[$role] = true;
      }
    }
    // التوسيع فعلي بس لو الهدف عنده فروع قائمة برا شجرة المصدر
    $targetHasOwn = array_diff($plan['target_subtree'], $plan['source_subtree']) !== [];
    if (!$targetHasOwn) {
      return ['users' => 0, 'roles' => 0, 'identities' => $identities];
    }
    return ['users' => count($users), 'roles' => count($roles), 'identities' => $identities];
  }

  /** هل الدمج يمس مستودعات/مكاتب؟ لفرض صلاحيتها فوق صلاحية المواقع */
  public function mergeInvolvesWarehousesOffices(int $sourceId, int $targetId): bool
  {
    try {
      $plan = $this->buildMergePlan($sourceId, $targetId);
    } catch (Throwable $e) {
      return false;
    }
    $subtreeIds = array_merge($plan['source_subtree'], $plan['target_subtree']);
    foreach ($subtreeIds as $locId) {
      $type = trim((string)($plan['tree']['by_id'][$locId]->type ?? ''));
      if (in_array($type, ['Warehouse', 'Office'], true)) return true;
    }
    if (!$this->mergeTableExists('classrooms')
        || !$this->mergeColumnExists('classrooms', 'place_type')) {
      return false;
    }
    $count = $this->mergeCount("SELECT COUNT(*) AS cnt FROM classrooms
      WHERE place_type IN ('warehouse', 'office')
        AND location_id IN (" . $this->mergeIdList($subtreeIds) . ")");
    if ($count > 0) return true;
    // كيانات مقر المصدر/الهدف برا الشجرة تندمج بالهوية أيضاً
    $campuses = array_values(array_unique(array_filter([
      trim((string)($plan['source']->name_ar ?? '')),
      trim((string)($plan['target']->name_ar ?? '')),
    ])));
    if ($campuses && $this->mergeColumnExists('classrooms', 'campus')) {
      foreach ($campuses as $campus) {
        $rows = $this->mergeRows("SELECT COUNT(*) AS cnt FROM classrooms
          WHERE place_type IN ('warehouse', 'office') AND campus = :campus",
          [':campus' => $campus]);
        if ((int)($rows[0]->cnt ?? 0) > 0) return true;
      }
    }
    return false;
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

  private function alignMergedEntities(
    array $plan, array $affectedLabIds, array $affectedRoomIds, array $allowedPairs = []
  ): array
  {
    $stats = ['merged_labs' => 0, 'merged_classrooms' => 0];
    $source = $plan['source'];
    $target = $plan['target'];
    $sourceIsRoot = (int)($source->parent_id ?? 0) === 0;
    $sourceName = trim((string)($source->name_ar ?? ''));
    $buildingMerge = (string)($source->type ?? '') === 'Building'
      && (string)($target->type ?? '') === 'Building';
    // ما يندمج إلا زوج ظهر بالمعاينة وبصمتها، مهما ظهر مكرر جديد
    $allowed = ['labs' => [], 'classrooms' => []];
    foreach ($allowed as $tbl => $_) {
      foreach (($allowedPairs[$tbl] ?? []) as $pair) {
        $allowed[$tbl][(int)$pair[0] . ':' . (int)$pair[1]] = true;
      }
    }
    $pairAllowed = fn(string $tbl, int $src, int $dst): bool =>
      isset($allowed[$tbl][$src . ':' . $dst]);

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
        $duplicate = $this->mergeRows("SELECT * FROM labs WHERE campus = :campus AND name = :name AND id <> :id ORDER BY id ASC LIMIT 1",
          [':campus' => $desiredCampus, ':name' => (string)$lab->name, ':id' => $labId])[0] ?? null;
        if ($duplicate && $pairAllowed('labs', (int)$labId, (int)$duplicate->id)) {
          $this->mergeLabEntity($labId, (int)$duplicate->id);
          $stats['merged_labs']++;
        } elseif ($duplicate) {
          throw new InvalidArgumentException('stale_preview');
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
          if (!$pairAllowed('labs', (int)$lab->id, (int)$keeper->id)) continue;
          $exists = $this->mergeRows("SELECT id FROM labs WHERE id = :id LIMIT 1",
            [':id' => (int)$lab->id]);
          if (!$exists) continue;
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
          WHERE campus = :campus AND building = :building AND name = :name AND id <> :id{$typeCond}
          ORDER BY id ASC LIMIT 1",
          $dupBinds)[0] ?? null;
        if ($duplicate && $pairAllowed('classrooms', (int)$roomId, (int)$duplicate->id)) {
          $this->mergeClassroomEntity($roomId, (int)$duplicate->id);
          $stats['merged_classrooms']++;
        } elseif ($duplicate) {
          throw new InvalidArgumentException('stale_preview');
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
          if (!$pairAllowed('classrooms', (int)$room->id, (int)$keeper->id)) continue;
          $exists = $this->mergeRows("SELECT id FROM classrooms WHERE id = :id LIMIT 1",
            [':id' => (int)$room->id]);
          if (!$exists) continue;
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
    // بلا بصمة معاينة ما فيه دمج: تأكيد مباشر كان يتجاوز المعاينة كلها
    if (trim($expectedFingerprint) === '') {
      throw new InvalidArgumentException('stale_preview');
    }
    $this->db->beginTransaction();
    try {
      $tree = $this->mergeTree(true);
      // إعادة حساب المعاينة كاملة داخل القفل وبنفس الشجرة المقفلة:
      // أي تغيير بالكيانات/الأزواج/النطاقات/روابط الاستيراد بعد
      // المعاينة يغيّر البصمة ويوقف الدمج بدل ما يندمج برا المعاينة
      $preview = $this->mergePreview($sourceId, $targetId, $tree);
      if (!hash_equals($preview['fingerprint'], $expectedFingerprint)) {
        throw new InvalidArgumentException('stale_preview');
      }
      $plan = $this->buildMergePlan($sourceId, $targetId, $tree);
      $affectedLabIds = $preview['affected_lab_ids'];
      $affectedRoomIds = $preview['affected_room_ids'];
      // قفل صفوف الكيانات المتأثرة والمكررة الهدف بترتيب ثابت:
      // حجز/حذف/تبديل نوع بنفس اللحظة ينتظر، فما يبقى رابط يتيم
      foreach (['labs' => $affectedLabIds, 'classrooms' => $affectedRoomIds] as $tbl => $entityIds) {
        if (!$this->mergeTableExists($tbl)) continue;
        $lockIds = $entityIds;
        foreach (($preview['duplicate_pairs'][$tbl] ?? []) as $pair) {
          $lockIds[] = (int)$pair[0];
          $lockIds[] = (int)$pair[1];
        }
        $lockIds = array_values(array_unique(array_map('intval', $lockIds)));
        sort($lockIds);
        if ($lockIds) {
          $this->mergeRows("SELECT id FROM " . $this->mergeIdent($tbl)
            . " WHERE id IN (" . $this->mergeIdList($lockIds) . ") ORDER BY id ASC FOR UPDATE");
        }
      }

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
      $entityStats = $this->alignMergedEntities(
        $plan, $affectedLabIds, $affectedRoomIds, $preview['duplicate_pairs']);
      foreach ($preview['import_mappings'] as $mapping) {
        $this->mergeExec("UPDATE import_mappings SET campus = :campus, building = :building
                          WHERE id = :id AND campus = :old_campus AND building = :old_building",
          [':campus' => $mapping['new_campus'], ':building' => $mapping['new_building'],
           ':id' => (int)$mapping['id'], ':old_campus' => $mapping['campus'],
           ':old_building' => $mapping['building']]);
      }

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

  // ============================================================
  // أماكن مكررة عبر الأنواع: قاعة أنشأها حصر وهي معمل قائم
  // (مبنى 8 بعسفان: الملف سمّى المعامل «قاعة رقم 1..9»).
  // الهوية = مقر متوافق + مبنى موحد + رقم مكان صريح، فلا نطابق
  // أسماء حرة ولا أكواد مثل F1-8. التنظيف معاينة ثم معاملة واحدة:
  // الروابط تنتقل للمعمل والعناصر تُحفظ بملاحظاته قبل حذف القاعة.
  // ============================================================

  /** رقم مكان صريح من «قاعة رقم 1»/«معمل 001»/«Lab 2»/رقم مجرد */
  public static function placeRoomNumber(string $name): ?int
  {
    [, $clean] = self::parseBuildingPrefix(trim($name));
    $clean = strtr(trim($clean), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
      '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
    $clean = preg_replace('/\s+/u', ' ', $clean) ?? $clean;
    if (preg_match('/^(?:قاعة|قاعه|معمل|مختبر|classroom|room|lab|laboratory)\s*(?:رقم|no\.?|#)?\s*0*(\d+)$/iu', $clean, $m)
        || preg_match('/^0*(\d+)$/', $clean, $m)) {
      $number = (int)$m[1];
      return $number > 0 ? $number : null;
    }
    return null;
  }

  /** توافق مقرين: نفس الاسم بعد التوحيد أو نفس المعرّف المميز */
  public static function campusesMatch(string $a, string $b): bool
  {
    $ka = self::normalizeMergeName($a);
    $kb = self::normalizeMergeName($b);
    if ($ka === '' || $kb === '') return false;
    if ($ka === $kb) return true;
    // «الفيصلية» بالملف هي «المقر الرئيسي طالبات» بالنظام،
    // و«عسفان» هي «المقر الرئيسي عسفان». المطابقة بهالمعرّفات
    // ما تكفي وحدها أبداً: يلزمها نفس المبنى ونفس رقم المكان.
    $aliasGroups = [
      ['عسفان', 'asfan'],
      ['فيصليه', 'فيصلية', 'طالبات', 'faysalyah', 'faisaliyah'],
    ];
    foreach ($aliasGroups as $group) {
      $hitA = $hitB = false;
      foreach ($group as $alias) {
        $aliasKey = self::normalizeMergeName($alias);
        if ($aliasKey !== '' && str_contains(' ' . $ka . ' ', ' ' . $aliasKey . ' ')) $hitA = true;
        if ($aliasKey !== '' && str_contains(' ' . $kb . ' ', ' ' . $aliasKey . ' ')) $hitB = true;
      }
      if ($hitA && $hitB) return true;
    }
    return false;
  }

  /** نوع مكان صريح من الاسم: STORE/مستودع أو لوبي/مكتب، وإلا null */
  public static function inferredWarehouseOfficeType(string $name, string $notes = ''): ?string
  {
    $text = self::normalizeMergeName($name);
    if (in_array($text, ['store', 'storage', 'warehouse', 'مستودع', 'مخزن'], true)
        || str_contains($text, 'مستودع') || str_contains($text, 'مخزن')) {
      return 'warehouse';
    }
    if (in_array($text, ['lobby', 'office', 'لوبي', 'مكتب'], true)
        || str_contains($text, 'لوبي')
        || preg_match('/^مكتب(?:\s|$)/u', $text)) {
      return 'office';
    }
    // عمود type بالحصر انحفظ ملاحظة أحياناً («مستودع»/«مكتب» وحده)
    foreach (preg_split('/[—\-|،,\r\n]+/u', $notes) ?: [] as $part) {
      $partKey = self::normalizeMergeName(trim($part));
      if (in_array($partKey, ['store', 'storage', 'warehouse', 'مستودع', 'مخزن'], true)) return 'warehouse';
      if (in_array($partKey, ['lobby', 'office', 'لوبي', 'مكتب'], true)) return 'office';
    }
    return null;
  }

  /** شجرة مواقع بخرائط أب/جذر/مبنى لهوية المعامل والقاعات */
  private function duplicatePlaceTree(bool $lock = false): array
  {
    // بلا فحص INFORMATION_SCHEMA: محاولة مباشرة بأعمدة الهوية بس
    try {
      $rows = $this->mergeRows("SELECT id, name_ar, type, parent_id FROM locations ORDER BY id ASC" . ($lock ? " FOR UPDATE" : ""));
    } catch (Throwable $e) {
      if ($lock) throw $e;
      return [];
    }
    $byId = [];
    foreach ($rows as $row) $byId[(int)$row->id] = $row;
    return $byId;
  }

  private function duplicatePlaceAncestors(array $byId, int $locationId): array
  {
    $out = [];
    $current = $locationId;
    $guard = 0;
    while ($current > 0 && isset($byId[$current]) && $guard++ < 100) {
      $out[] = $current;
      $current = (int)($byId[$current]->parent_id ?? 0);
    }
    return $out;
  }

  /** إثراء معمل/قاعة بالمقر والمبنى والرقم من الحقول والشجرة */
  private function duplicatePlaceIdentity($row, string $kind, array $byId): array
  {
    $locationId = (int)($row->location_id ?? 0);
    $ancestors = $this->duplicatePlaceAncestors($byId, $locationId);
    $rootName = '';
    $treeBuilding = '';
    foreach ($ancestors as $ancestorId) {
      $ancestor = $byId[$ancestorId];
      if ((int)($ancestor->parent_id ?? 0) === 0) {
        $rootName = trim((string)($ancestor->name_ar ?? ''));
      }
      if ($treeBuilding === '' && (string)($ancestor->type ?? '') === 'Building') {
        $treeBuilding = self::normalizeBuildingName((string)($ancestor->name_ar ?? ''));
      }
    }
    [$prefixBuilding, $cleanName] = self::parseBuildingPrefix((string)($row->name ?? ''));
    $building = $kind === 'classroom'
      ? self::normalizeBuildingName((string)($row->building ?? ''))
      : $prefixBuilding;
    if ($building === '') $building = $treeBuilding;
    if ($building === '' && $prefixBuilding !== '') $building = $prefixBuilding;
    $campus = trim((string)($row->campus ?? ''));
    if ($campus === '') $campus = $rootName;
    return [
      'id' => (int)$row->id,
      'kind' => $kind,
      'name' => trim((string)($row->name ?? '')),
      'clean_name' => $cleanName,
      'campus' => $campus,
      'building' => $building,
      'number' => self::placeRoomNumber((string)($row->name ?? '')),
      'place_type' => $kind === 'lab' ? 'lab'
        : (in_array((string)($row->place_type ?? ''), ['warehouse', 'office'], true)
            ? (string)$row->place_type : 'classroom'),
      'location_id' => $locationId,
      'ancestor_ids' => $ancestors,
      'capacity' => (int)($row->capacity ?? 0),
      'notes' => (string)($row->notes ?? ''),
      'row' => $row,
    ];
  }

  private function duplicatePlaceInScope(array $place, ?array $allowedLocationIds): bool
  {
    if ($allowedLocationIds === null) return true;
    if ($allowedLocationIds === []) return false;
    $allowed = array_map('intval', $allowedLocationIds);
    foreach ((array)($place['ancestor_ids'] ?? []) as $ancestorId) {
      if (in_array((int)$ancestorId, $allowed, true)) return true;
    }
    return false;
  }

  /** كل المعامل بهوياتها، لفحص الاستيراد والتنظيف من مصدر واحد */
  private function duplicateLabIdentities(bool $lock = false): array
  {
    // معاينة الاستيراد تسأل عن كل قاعة: الهويات تنجلب مرة وحدة
    // بنفس الطلب، بدل SELECT لكل صف. القفل (التنظيف) يتجاوز
    // الكاش دائماً حتى يقرأ أحدث حالة داخل المعاملة.
    if (!$lock && $this->duplicateLabIdentitiesCache !== null) {
      return $this->duplicateLabIdentitiesCache;
    }
    $byId = $this->duplicatePlaceTree($lock);
    $out = [];
    try {
      $rows = $this->mergeRows(
        "SELECT id, name, campus, location_id, capacity, notes FROM labs ORDER BY id ASC"
        . ($lock ? " FOR UPDATE" : ""));
    } catch (Throwable $e) {
      if ($lock) throw $e;
      return $this->duplicateLabIdentitiesCache = [];
    }
    foreach ($rows as $row) {
      $out[] = $this->duplicatePlaceIdentity($row, 'lab', $byId);
    }
    if (!$lock) $this->duplicateLabIdentitiesCache = $out;
    return $out;
  }

  /** إبطال كاش هويات المعامل بعد إنشاء/تعديل معمل بنفس الطلب */
  public function clearDuplicateLabCache(): void
  {
    $this->duplicateLabIdentitiesCache = null;
  }

  /** معامل تطابق مقراً ومبنى ورقم مكان (قد تكون أكثر من واحد) */
  public function findLabsMatchingPlace(string $campus, string $building, string $name): array
  {
    $number = self::placeRoomNumber($name);
    $buildingKey = self::buildingKey($building);
    if ($number === null || $buildingKey === '' || trim($campus) === '') return [];
    $matches = [];
    foreach ($this->duplicateLabIdentities() as $lab) {
      if ((int)($lab['number'] ?? 0) !== $number) continue;
      if (self::buildingKey((string)$lab['building']) !== $buildingKey) continue;
      if (!self::campusesMatch($campus, (string)$lab['campus'])) continue;
      unset($lab['row']);
      $matches[] = $lab;
    }
    return $matches;
  }

  private function duplicatePlaceCounts(int $roomId, int $locationId): array
  {
    $counts = ['items' => 0, 'tickets' => 0, 'bookings' => 0, 'tours' => 0,
      'beneficiaries' => 0, 'qr_codes' => 0, 'location_refs' => 0,
      'official_reports' => 0, 'other_refs' => 0];
    if ($this->mergeTableExists('classroom_items')) {
      $counts['items'] = $this->mergeCount(
        "SELECT COUNT(*) AS cnt FROM classroom_items WHERE classroom_id = {$roomId}");
    }
    if ($this->mergeTableExists('tickets')) {
      $conds = [];
      if ($this->mergeColumnExists('tickets', 'classroom_id')) $conds[] = "t.classroom_id = {$roomId}";
      if ($this->mergeTableExists('ticket_places')) {
        $conds[] = "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id
          AND tp.place_type = 'classroom' AND tp.place_id = {$roomId})";
      }
      if ($conds) {
        $counts['tickets'] = $this->mergeCount(
          "SELECT COUNT(DISTINCT t.id) AS cnt FROM tickets t WHERE " . implode(' OR ', $conds));
      }
    }
    foreach (['bookings' => 'bookings', 'inspection_items' => 'tours'] as $table => $key) {
      if ($this->mergeTableExists($table)) {
        $expr = $table === 'inspection_items' ? 'COUNT(DISTINCT tour_id)' : 'COUNT(*)';
        $counts[$key] = $this->mergeCount(
          "SELECT {$expr} AS cnt FROM {$table} WHERE place_type = 'classroom' AND place_id = {$roomId}");
      }
    }
    if ($this->mergeTableExists('beneficiaries')
        && $this->mergeColumnExists('beneficiaries', 'last_classroom_id')) {
      $counts['beneficiaries'] = $this->mergeCount(
        "SELECT COUNT(*) AS cnt FROM beneficiaries WHERE last_classroom_id = {$roomId}");
    }
    if ($this->mergeTableExists('qr_verification_codes')
        && $this->mergeColumnExists('qr_verification_codes', 'classroom_id')) {
      $counts['qr_codes'] = $this->mergeCount(
        "SELECT COUNT(*) AS cnt FROM qr_verification_codes WHERE classroom_id = {$roomId}");
    }
    if ($locationId > 0) {
      foreach ($this->mergeReferenceColumns() as $ref) {
        if (in_array($ref['table'], ['labs', 'classrooms'], true)) continue;
        $counts['location_refs'] += $this->mergeCount(
          "SELECT COUNT(*) AS cnt FROM " . $this->mergeIdent($ref['table'])
          . " WHERE " . $this->mergeIdent($ref['column']) . " = {$locationId}");
      }
    }
    if ($this->mergeTableExists('official_reports')
        && $this->mergeColumnExists('official_reports', 'selected_classrooms')) {
      foreach ($this->mergeRows(
          "SELECT selected_classrooms FROM official_reports
           WHERE selected_classrooms IS NOT NULL AND selected_classrooms <> ''") as $row) {
        $decoded = json_decode((string)$row->selected_classrooms, true);
        if (!is_array($decoded)) continue;
        foreach ($decoded as $item) {
          $itemId = is_array($item) ? (int)($item['id'] ?? 0) : (int)$item;
          if ($itemId === $roomId) { $counts['official_reports']++; break; }
        }
      }
    }
    // مراجع classroom_id بجداول ما نعرف دلالتها: توقف الحذف بدل تخمين
    $known = ['classrooms', 'classroom_items', 'tickets', 'beneficiaries', 'qr_verification_codes'];
    foreach ($this->mergeSchema() as $table => $columns) {
      if (in_array($table, $known, true)) continue;
      foreach (array_keys($columns) as $column) {
        if ($column !== 'classroom_id' && !str_ends_with($column, '_classroom_id')) continue;
        $counts['other_refs'] += $this->mergeCount(
          "SELECT COUNT(*) AS cnt FROM " . $this->mergeIdent($table)
          . " WHERE " . $this->mergeIdent($column) . " = {$roomId}");
      }
    }
    return $counts;
  }

  private function duplicateBookingConflicts(int $roomId, int $labId): int
  {
    if (!$this->mergeTableExists('bookings')) return 0;
    return $this->mergeCount(
      "SELECT COUNT(*) AS cnt FROM bookings a
       JOIN bookings b ON b.place_type = 'lab' AND b.place_id = {$labId}
         AND b.booking_date = a.booking_date
         AND b.status IN ('pending', 'confirmed') AND a.status IN ('pending', 'confirmed')
         AND b.start_time < a.end_time AND b.end_time > a.start_time
       WHERE a.place_type = 'classroom' AND a.place_id = {$roomId}");
  }

  /**
   * معاينة تنظيف الأماكن المكررة/المصنفة غلط ضمن نطاق المواقع.
   * duplicates: قاعة لها معمل بنفس الهوية. reclassify: STORE/لوبي
   * محفوظة قاعة. review: قاعة مرقمة بمبنى فيه مكررات مؤكدة لكن
   * بلا معمل مقابل (قاعة 9 بمبنى 8) — ما تنحذف ولا تتحول إلا
   * باختيار صريح من المشرف.
   */
  public function duplicatePlacePreview(?array $allowedLocationIds = null, bool $lock = false): array
  {
    $empty = ['duplicates' => [], 'reclassify' => [], 'review' => [],
      'counts' => ['duplicates' => 0, 'reclassify' => 0, 'review' => 0, 'blocked' => 0],
      'fingerprint' => hash('sha256', '[]')];
    if (!$this->mergeTableExists('classrooms')) return $empty;
    $byId = $this->duplicatePlaceTree($lock);
    $labs = [];
    if ($this->mergeTableExists('labs')) {
      foreach ($this->mergeRows("SELECT * FROM labs ORDER BY id ASC" . ($lock ? " FOR UPDATE" : "")) as $row) {
        $labs[] = $this->duplicatePlaceIdentity($row, 'lab', $byId);
      }
    }
    $rooms = [];
    foreach ($this->mergeRows("SELECT * FROM classrooms ORDER BY id ASC" . ($lock ? " FOR UPDATE" : "")) as $row) {
      $rooms[] = $this->duplicatePlaceIdentity($row, 'classroom', $byId);
    }
    $childCounts = [];
    foreach ($byId as $loc) {
      $parentId = (int)($loc->parent_id ?? 0);
      if ($parentId > 0) $childCounts[$parentId] = ($childCounts[$parentId] ?? 0) + 1;
    }
    $duplicates = [];
    $reclassify = [];
    $reviewCandidates = [];
    $duplicateBuildings = [];
    foreach ($rooms as $room) {
      if ((string)$room['place_type'] !== 'classroom') continue;
      if (!$this->duplicatePlaceInScope($room, $allowedLocationIds)) continue;
      $roomId = (int)$room['id'];
      $locationId = (int)$room['location_id'];
      $publicRoom = $room;
      unset($publicRoom['row']);
      $inferred = self::inferredWarehouseOfficeType((string)$room['name'], (string)$room['notes']);
      if ($inferred !== null) {
        $mergeTarget = null;
        foreach ($rooms as $other) {
          if ((int)$other['id'] === $roomId || (string)$other['place_type'] !== $inferred) continue;
          if (self::normalizeMergeName((string)$other['name']) === self::normalizeMergeName((string)$room['name'])
              && self::buildingKey((string)$other['building']) === self::buildingKey((string)$room['building'])
              && self::campusesMatch((string)$room['campus'], (string)$other['campus'])) {
            $mergeTarget = (int)$other['id'];
            break;
          }
        }
        $counts = $this->duplicatePlaceCounts($roomId, $locationId);
        $blocked = null;
        if ($counts['other_refs'] > 0 && $mergeTarget !== null) $blocked = 'other_refs';
        if ($inferred === 'warehouse' && $this->mergeTableExists('bookings')) {
          $future = $this->mergeCount(
            "SELECT COUNT(*) AS cnt FROM bookings WHERE place_type = 'classroom'
             AND place_id = {$roomId} AND status IN ('pending', 'confirmed') AND booking_date >= CURDATE()");
          if ($future > 0) $blocked = 'future_bookings';
        }
        $reclassify[] = ['room' => $publicRoom, 'target_type' => $inferred,
          'merge_target_id' => $mergeTarget, 'counts' => $counts, 'blocked' => $blocked];
        continue;
      }
      $number = $room['number'];
      if ($number === null || trim((string)$room['campus']) === ''
          || self::buildingKey((string)$room['building']) === '') {
        continue;
      }
      $matches = [];
      foreach ($labs as $lab) {
        if ((int)($lab['number'] ?? 0) !== (int)$number) continue;
        if (self::buildingKey((string)$lab['building']) !== self::buildingKey((string)$room['building'])) continue;
        if (!self::campusesMatch((string)$room['campus'], (string)$lab['campus'])) continue;
        $matches[] = $lab;
      }
      if ($matches !== []) {
        $lab = $matches[0];
        $publicLab = $lab;
        unset($publicLab['row']);
        $counts = $this->duplicatePlaceCounts($roomId, $locationId);
        $blocked = null;
        if (count($matches) > 1) $blocked = 'multiple_labs';
        elseif ($counts['other_refs'] > 0) $blocked = 'other_refs';
        elseif ($locationId > 0 && ($childCounts[$locationId] ?? 0) > 0) $blocked = 'location_children';
        elseif ($this->duplicateBookingConflicts($roomId, (int)$lab['id']) > 0) $blocked = 'booking_conflict';
        $duplicates[] = ['room' => $publicRoom, 'lab' => $publicLab,
          'lab_matches' => count($matches), 'counts' => $counts, 'blocked' => $blocked];
        $duplicateBuildings[self::normalizeMergeName((string)$room['campus'])
          . '|' . self::buildingKey((string)$room['building'])] = true;
      } else {
        $reviewCandidates[] = ['room' => $publicRoom];
      }
    }
    $review = [];
    foreach ($reviewCandidates as $candidate) {
      $room = $candidate['room'];
      $key = self::normalizeMergeName((string)$room['campus'])
        . '|' . self::buildingKey((string)$room['building']);
      // نفس المبنى بمعرّف مقر متوافق (عسفان/المقر الرئيسي عسفان)
      $sameBuilding = isset($duplicateBuildings[$key]);
      if (!$sameBuilding) {
        foreach ($duplicates as $dup) {
          if (self::buildingKey((string)$dup['room']['building']) === self::buildingKey((string)$room['building'])
              && self::campusesMatch((string)$room['campus'], (string)$dup['room']['campus'])) {
            $sameBuilding = true;
            break;
          }
        }
      }
      if ($sameBuilding) {
        $roomId = (int)$room['id'];
        $locationId = (int)$room['location_id'];
        $candidate['counts'] = $this->duplicatePlaceCounts($roomId, $locationId);
        $candidate['blocked'] = $candidate['counts']['other_refs'] > 0 ? 'other_refs'
          : (($locationId > 0 && ($childCounts[$locationId] ?? 0) > 0)
              ? 'location_children' : null);
        $review[] = $candidate;
      }
    }
    $blockedCount = 0;
    foreach (array_merge($duplicates, $reclassify, $review) as $entry) {
      if (!empty($entry['blocked'])) $blockedCount++;
    }
    $fingerprintData = [];
    foreach ($duplicates as $entry) {
      $fingerprintData[] = ['d', (int)$entry['room']['id'], (int)$entry['lab']['id'],
        $entry['counts'], $entry['blocked']];
    }
    foreach ($reclassify as $entry) {
      $fingerprintData[] = ['r', (int)$entry['room']['id'], $entry['target_type'],
        $entry['merge_target_id'], $entry['counts'], $entry['blocked']];
    }
    foreach ($review as $entry) {
      $fingerprintData[] = ['v', (int)$entry['room']['id'], $entry['counts'], $entry['blocked']];
    }
    return [
      'duplicates' => $duplicates,
      'reclassify' => $reclassify,
      'review' => $review,
      'counts' => ['duplicates' => count($duplicates), 'reclassify' => count($reclassify),
        'review' => count($review), 'blocked' => $blockedCount],
      'fingerprint' => hash('sha256', json_encode($fingerprintData, JSON_UNESCAPED_UNICODE)),
    ];
  }

  /** ملخص عناصر القاعة نصاً يبقى بملاحظات المعمل بعد حذف النسخة */
  private function duplicateItemsSummary(array $room): string
  {
    $marker = '[تنظيف مكان مكرر #' . (int)$room['id'] . ']';
    $lines = [$marker . ' ' . (string)$room['campus'] . ' — ' . (string)$room['building']
      . ' — ' . (string)$room['name']
      . ((int)$room['capacity'] > 0 ? ' (السعة ' . (int)$room['capacity'] . ')' : '')];
    if (trim((string)$room['notes']) !== '') $lines[] = 'ملاحظات القاعة: ' . trim((string)$room['notes']);
    if ($this->mergeTableExists('classroom_items')) {
      foreach ($this->mergeRows(
          "SELECT * FROM classroom_items WHERE classroom_id = :id ORDER BY id ASC",
          [':id' => (int)$room['id']]) as $item) {
        $parts = [(string)($item->item_type ?? ''), 'العدد ' . (int)($item->quantity ?? 0),
          (string)($item->status ?? '')];
        foreach (['brand_model', 'serial', 'notes'] as $field) {
          if (trim((string)($item->$field ?? '')) !== '') $parts[] = trim((string)$item->$field);
        }
        $lines[] = '- ' . implode(' | ', array_filter($parts, fn($p) => trim((string)$p) !== ''));
      }
    }
    return implode("\n", $lines);
  }

  /** لقطات التقارير الرسمية: نقل قاعة مكررة لمعملها أو لنوعها الجديد */
  private function duplicateOfficialSnapshots(array $room, string $targetType, int $targetId, string $targetName): void
  {
    if (!$this->mergeTableExists('official_reports')) return;
    $roomId = (int)$room['id'];
    if ($this->mergeColumnExists('official_reports', 'selected_tickets')) {
      foreach ($this->mergeRows(
          "SELECT id, selected_tickets FROM official_reports
           WHERE selected_tickets IS NOT NULL AND selected_tickets <> ''") as $row) {
        $decoded = json_decode((string)$row->selected_tickets, true);
        if (!is_array($decoded)) continue;
        $changed = false;
        foreach ($decoded as &$ticket) {
          if (!is_array($ticket) || !is_array($ticket['places'] ?? null)) continue;
          $seen = [];
          $places = [];
          foreach ($ticket['places'] as $place) {
            if (is_array($place) && (string)($place['type'] ?? '') === 'classroom'
                && (int)($place['id'] ?? 0) === $roomId) {
              $place['type'] = $targetType;
              $place['id'] = $targetId;
              $place['name'] = $targetName;
              $place['campus'] = (string)$room['campus'];
              $place['building'] = (string)$room['building'];
              $changed = true;
            }
            $key = is_array($place)
              ? (string)($place['type'] ?? '') . ':' . (int)($place['id'] ?? 0) : (string)$place;
            if (isset($seen[$key])) { $changed = true; continue; }
            $seen[$key] = true;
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
    $targetField = $targetType === 'lab' ? 'selected_labs' : 'selected_warehouses_offices';
    if (!$this->mergeColumnExists('official_reports', 'selected_classrooms')
        || !$this->mergeColumnExists('official_reports', $targetField)) {
      return;
    }
    foreach ($this->mergeRows(
        "SELECT id, selected_classrooms, " . $this->mergeIdent($targetField) . " AS target_snapshot
         FROM official_reports WHERE selected_classrooms IS NOT NULL AND selected_classrooms <> ''") as $row) {
      $source = json_decode((string)$row->selected_classrooms, true);
      if (!is_array($source)) continue;
      $moved = null;
      $nextSource = [];
      foreach ($source as $item) {
        $itemId = is_array($item) ? (int)($item['id'] ?? 0) : (int)$item;
        if ($itemId === $roomId) { $moved = $item; continue; }
        $nextSource[] = $item;
      }
      if ($moved === null) continue;
      $target = json_decode((string)($row->target_snapshot ?? ''), true);
      if (!is_array($target)) $target = [];
      $exists = false;
      foreach ($target as $item) {
        $itemId = is_array($item) ? (int)($item['id'] ?? 0) : (int)$item;
        if ($itemId === $targetId) $exists = true;
      }
      if (!$exists) {
        $snapshot = is_array($moved) ? $moved : ['id' => $targetId];
        $snapshot['id'] = $targetId;
        $snapshot['name'] = $targetName;
        $snapshot['campus'] = (string)$room['campus'];
        $snapshot['building'] = (string)$room['building'];
        if ($targetType !== 'lab') $snapshot['place_type'] = $targetType;
        $target[] = $snapshot;
      }
      $this->mergeExec(
        "UPDATE official_reports SET selected_classrooms = :source, "
        . $this->mergeIdent($targetField) . " = :target WHERE id = :id",
        [':source' => json_encode($nextSource, JSON_UNESCAPED_UNICODE),
         ':target' => json_encode($target, JSON_UNESCAPED_UNICODE), ':id' => (int)$row->id]);
    }
  }

  /** نقل روابط قاعة لنوع/معرف هدف مع حل تعارضات الربط والجولات */
  private function duplicateMovePlaceRefs(array $room, string $targetType, int $targetId, string $targetName): void
  {
    $roomId = (int)$room['id'];
    if ($this->mergeTableExists('bookings')) {
      $sets = ['place_type = :type', 'place_id = :target'];
      $binds = [':type' => $targetType, ':target' => $targetId, ':source' => $roomId];
      foreach (['place_name' => $targetName, 'campus' => (string)$room['campus'],
                'building' => (string)$room['building']] as $column => $value) {
        if ($this->mergeColumnExists('bookings', $column)) {
          $sets[] = $this->mergeIdent($column) . ' = :snap_' . $column;
          $binds[':snap_' . $column] = $value;
        }
      }
      $this->mergeExec(
        "UPDATE bookings SET " . implode(', ', $sets)
        . " WHERE place_type = 'classroom' AND place_id = :source", $binds);
    }
    if ($this->mergeTableExists('ticket_places')) {
      $this->mergeExec(
        "UPDATE ticket_places dst
         JOIN ticket_places src ON src.ticket_id = dst.ticket_id
           AND src.place_type = 'classroom' AND src.place_id = :source
         SET dst.status = CASE WHEN src.status = 'done' THEN 'done' ELSE dst.status END
         WHERE dst.place_type = :type AND dst.place_id = :target",
        [':source' => $roomId, ':type' => $targetType, ':target' => $targetId]);
      $this->mergeExec(
        "DELETE src FROM ticket_places src
         JOIN ticket_places dst ON dst.ticket_id = src.ticket_id
           AND dst.place_type = :type AND dst.place_id = :target
         WHERE src.place_type = 'classroom' AND src.place_id = :source",
        [':source' => $roomId, ':type' => $targetType, ':target' => $targetId]);
      $this->mergeExec(
        "UPDATE ticket_places SET place_type = :type, place_id = :target
         WHERE place_type = 'classroom' AND place_id = :source",
        [':type' => $targetType, ':target' => $targetId, ':source' => $roomId]);
    }
    if ($this->mergeTableExists('inspection_items')) {
      foreach ($this->mergeRows(
          "SELECT * FROM inspection_items WHERE place_type = 'classroom' AND place_id = :source",
          [':source' => $roomId]) as $item) {
        $existing = $this->mergeRows(
          "SELECT * FROM inspection_items WHERE tour_id = :tour AND place_type = :type
             AND place_id = :target AND item_key = :item LIMIT 1",
          [':tour' => (int)$item->tour_id, ':type' => $targetType,
           ':target' => $targetId, ':item' => (string)$item->item_key]);
        if ($existing) {
          $keep = $existing[0];
          $status = (string)$keep->status;
          if ($status === 'pending' && (string)$item->status !== 'pending') $status = (string)$item->status;
          $this->mergeExec(
            "UPDATE inspection_items SET status = :status, notes = :notes,
               ticket_id = COALESCE(ticket_id, :ticket),
               checked_by = COALESCE(checked_by, :checked_by),
               checked_by_name = CASE WHEN checked_by_name = '' THEN :checked_name ELSE checked_by_name END,
               checked_at = COALESCE(checked_at, :checked_at)
             WHERE id = :id",
            [':status' => $status,
             ':notes' => $this->mergeNotes($keep->notes ?? null, $item->notes ?? null),
             ':ticket' => !empty($item->ticket_id) ? (int)$item->ticket_id : null,
             ':checked_by' => !empty($item->checked_by) ? (int)$item->checked_by : null,
             ':checked_name' => (string)($item->checked_by_name ?? ''),
             ':checked_at' => $item->checked_at ?? null, ':id' => (int)$keep->id]);
          $this->mergeExec("DELETE FROM inspection_items WHERE id = :id", [':id' => (int)$item->id]);
        } else {
          $this->mergeExec(
            "UPDATE inspection_items SET place_type = :type, place_id = :target,
               place_name = :name, campus = :campus, building = :building WHERE id = :id",
            [':type' => $targetType, ':target' => $targetId, ':name' => $targetName,
             ':campus' => (string)$room['campus'], ':building' => (string)$room['building'],
             ':id' => (int)$item->id]);
        }
      }
    }
    if ($this->mergeTableExists('archive_items')) {
      $this->mergeExec(
        "UPDATE archive_items SET entity_type = :type, entity_id = :target, entity_name = :name
         WHERE entity_type = 'classroom' AND entity_id = :source",
        [':type' => $targetType, ':target' => $targetId, ':name' => $targetName, ':source' => $roomId]);
    }
    $this->duplicateOfficialSnapshots($room, $targetType, $targetId, $targetName);
  }

  /** دمج قاعة مكررة بمعملها ثم حذفها وعقدة موقعها إن فرغت */
  private function duplicateMergeRoomIntoLab(array $room, array $lab): void
  {
    $roomId = (int)$room['id'];
    $labId = (int)$lab['id'];
    if ($this->duplicateBookingConflicts($roomId, $labId) > 0) {
      throw new RuntimeException('booking_conflict');
    }
    $labRow = $this->mergeRows("SELECT * FROM labs WHERE id = :id LIMIT 1", [':id' => $labId])[0] ?? null;
    if (!$labRow) throw new RuntimeException('lab_not_found');
    $marker = '[تنظيف مكان مكرر #' . $roomId . ']';
    if (!str_contains((string)($labRow->notes ?? ''), $marker)) {
      $this->mergeExec("UPDATE labs SET notes = :notes WHERE id = :id",
        [':notes' => $this->mergeNotes($labRow->notes ?? null, $this->duplicateItemsSummary($room)),
         ':id' => $labId]);
    }
    $this->duplicateMovePlaceRefs($room, 'lab', $labId, (string)$lab['name']);
    if ($this->mergeTableExists('tickets')
        && $this->mergeColumnExists('tickets', 'classroom_id')) {
      $ticketIds = array_map(fn($r) => (int)$r->id, $this->mergeRows(
        "SELECT id FROM tickets WHERE classroom_id = :room", [':room' => $roomId]));
      if ($this->mergeColumnExists('tickets', 'lab_id')) {
        $this->mergeExec(
          "UPDATE tickets SET lab_id = COALESCE(NULLIF(lab_id, 0), :lab), classroom_id = NULL
           WHERE classroom_id = :room",
          [':lab' => $labId, ':room' => $roomId]);
      } else {
        $this->mergeExec("UPDATE tickets SET classroom_id = NULL WHERE classroom_id = :room",
          [':room' => $roomId]);
      }
      // قسم البلاغ يتبع مكانه: لو ما بقى له مكان غير المعامل صار معامل
      if ($ticketIds && $this->mergeColumnExists('tickets', 'team')) {
        foreach ($ticketIds as $ticketId) {
          $otherPlaces = 0;
          if ($this->mergeTableExists('ticket_places')) {
            $otherPlaces = $this->mergeCount(
              "SELECT COUNT(*) AS cnt FROM ticket_places WHERE ticket_id = {$ticketId}
               AND place_type IN ('classroom', 'warehouse', 'office')");
          }
          if ($otherPlaces === 0) {
            $this->mergeExec(
              "UPDATE tickets SET team = 'labs' WHERE id = :id
               AND LOWER(TRIM(team)) IN ('classrooms', 'classroom')",
              [':id' => $ticketId]);
          }
        }
      }
    }
    if ($this->mergeTableExists('beneficiaries')
        && $this->mergeColumnExists('beneficiaries', 'last_classroom_id')) {
      $this->mergeExec(
        "UPDATE beneficiaries SET last_classroom_id = NULL WHERE last_classroom_id = :room",
        [':room' => $roomId]);
    }
    if ($this->mergeTableExists('qr_verification_codes')
        && $this->mergeColumnExists('qr_verification_codes', 'classroom_id')) {
      $this->mergeExec(
        "UPDATE qr_verification_codes SET classroom_id = 0 WHERE classroom_id = :room",
        [':room' => $roomId]);
    }
    if ($this->mergeTableExists('system_actions')) {
      $this->mergeExec(
        "UPDATE system_actions SET module = 'labs', item_id = :lab
         WHERE module = 'classrooms' AND item_id = :room",
        [':lab' => $labId, ':room' => $roomId]);
    }
    $sourceLocationId = (int)$room['location_id'];
    $targetLocationId = (int)($labRow->location_id ?? 0);
    if ($sourceLocationId > 0 && $targetLocationId > 0 && $sourceLocationId !== $targetLocationId) {
      $this->mergeLocationPermissions($sourceLocationId, $targetLocationId);
      $this->mergeGenericLocationRefs($sourceLocationId, $targetLocationId);
    }
    $this->mergeExec("DELETE FROM classrooms WHERE id = :id", [':id' => $roomId]);
    if ($sourceLocationId > 0 && $sourceLocationId !== $targetLocationId) {
      $children = $this->mergeCount(
        "SELECT COUNT(*) AS cnt FROM locations WHERE parent_id = {$sourceLocationId}");
      if ($children === 0) {
        $this->mergeExec("DELETE FROM locations WHERE id = :id", [':id' => $sourceLocationId]);
      }
    }
  }

  /** إعادة تصنيف قاعة لمستودع/مكتب بنفس الصف أو دمجها بهدف قائم */
  private function duplicateReclassifyRoom(array $room, string $targetType, ?int $mergeTargetId): void
  {
    $roomId = (int)$room['id'];
    if (($mergeTargetId === null || $mergeTargetId <= 0)
        && $this->mergeColumnExists('classrooms', 'place_type')) {
      $target = $this->mergeRows(
        "SELECT id FROM classrooms WHERE campus = :campus AND building = :building
           AND name = :name AND place_type = :type AND id <> :id LIMIT 1",
        [':campus' => (string)$room['campus'], ':building' => (string)$room['building'],
         ':name' => (string)$room['name'], ':type' => $targetType, ':id' => $roomId])[0] ?? null;
      if ($target) $mergeTargetId = (int)$target->id;
    }
    if ($mergeTargetId !== null && $mergeTargetId > 0 && $mergeTargetId !== $roomId) {
      // وحّد نوع المصدر أولاً: دمج القاعات يرفض الأنواع المختلفة،
      // والروابط تنتقل لنوع الهدف قبل دمج العناصر والسجلين
      $this->duplicateMovePlaceRefs($room, $targetType, $roomId, (string)$room['name']);
      if ($this->mergeColumnExists('classrooms', 'place_type')) {
        $this->mergeExec("UPDATE classrooms SET place_type = :type WHERE id = :id",
          [':type' => $targetType, ':id' => $roomId]);
      }
      if ($this->mergeTableExists('tickets')
          && $this->mergeColumnExists('tickets', 'classroom_id')) {
        $this->mergeExec("UPDATE tickets SET classroom_id = NULL WHERE classroom_id = :room",
          [':room' => $roomId]);
      }
      $this->mergeClassroomEntity($roomId, $mergeTargetId);
      return;
    }
    $this->duplicateMovePlaceRefs($room, $targetType, $roomId, (string)$room['name']);
    if ($this->mergeColumnExists('classrooms', 'place_type')) {
      $this->mergeExec("UPDATE classrooms SET place_type = :type WHERE id = :id",
        [':type' => $targetType, ':id' => $roomId]);
    }
    if ((int)$room['location_id'] > 0 && $this->mergeTableExists('locations')) {
      $this->mergeExec("UPDATE locations SET type = :type WHERE id = :id",
        [':type' => $targetType === 'warehouse' ? 'Warehouse' : 'Office',
         ':id' => (int)$room['location_id']]);
    }
    if ($this->mergeTableExists('tickets')
        && $this->mergeColumnExists('tickets', 'classroom_id')) {
      // المستودع/المكتب بلا عمود قديم: classroom_id يبقى NULL لهما
      $this->mergeExec("UPDATE tickets SET classroom_id = NULL WHERE classroom_id = :room",
        [':room' => $roomId]);
    }
    if ($this->mergeTableExists('system_actions')) {
      $this->mergeExec(
        "UPDATE system_actions SET module = 'places'
         WHERE module = 'classrooms' AND item_id = :room",
        [':room' => $roomId]);
    }
  }

  /** تحويل قاعة مراجعة (رقم 9) لمعمل جديد باختيار صريح */
  private function duplicateConvertRoomToLab(array $room): int
  {
    $number = (int)($room['number'] ?? 0);
    $labName = trim((string)$room['building']) !== ''
      ? (string)$room['building'] . ' - معمل ' . $number
      : 'معمل ' . $number;
    $existing = $this->mergeRows(
      "SELECT * FROM labs WHERE campus = :campus AND name = :name LIMIT 1",
      [':campus' => (string)$room['campus'], ':name' => $labName])[0] ?? null;
    if ($existing) {
      $lab = $this->duplicatePlaceIdentity($existing, 'lab', $this->duplicatePlaceTree());
      $this->duplicateMergeRoomIntoLab($room, $lab);
      return (int)$existing->id;
    }
    $this->mergeExec(
      "INSERT INTO labs (name, campus, location_id, notes) VALUES (:name, :campus, :loc, :notes)",
      [':name' => $labName, ':campus' => (string)$room['campus'],
       ':loc' => (int)$room['location_id'] > 0 ? (int)$room['location_id'] : null,
       ':notes' => null]);
    $labId = (int)$this->db->lastInsertId();
    if ((int)$room['location_id'] > 0 && $this->mergeTableExists('locations')) {
      $this->mergeExec("UPDATE locations SET name_ar = :name, type = 'Lab' WHERE id = :id",
        [':name' => 'معمل ' . $number, ':id' => (int)$room['location_id']]);
    }
    $labRow = $this->mergeRows("SELECT * FROM labs WHERE id = :id LIMIT 1", [':id' => $labId])[0];
    $lab = $this->duplicatePlaceIdentity($labRow, 'lab', $this->duplicatePlaceTree());
    $this->duplicateMergeRoomIntoLab($room, $lab);
    return $labId;
  }

  /**
   * تنفيذ التنظيف بمعاملة واحدة وبصمة معاينة. $reviewActions:
   * [classroom_id => keep|classroom|lab|warehouse|office]،
   * والافتراضي keep فلا يتحول رقم 9 من نفسه أبداً.
   */
  public function cleanupDuplicatePlaces(
    array $reviewActions,
    string $expectedFingerprint,
    ?int $userId = null,
    ?array $allowedLocationIds = null
  ): array {
    $pdo = $this->db->getConnection();
    $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
    if ($ownTx) $this->db->beginTransaction();
    try {
      $preview = $this->duplicatePlacePreview($allowedLocationIds, true);
      if ($expectedFingerprint !== ''
          && !hash_equals($preview['fingerprint'], $expectedFingerprint)) {
        throw new InvalidArgumentException('stale_preview');
      }
      $stats = ['merged_duplicates' => 0, 'reclassified' => 0,
        'converted_review' => 0, 'kept_review' => 0, 'blocked' => 0];
      foreach ($preview['duplicates'] as $entry) {
        if (!empty($entry['blocked'])) { $stats['blocked']++; continue; }
        $this->duplicateMergeRoomIntoLab($entry['room'], $entry['lab']);
        $stats['merged_duplicates']++;
      }
      foreach ($preview['reclassify'] as $entry) {
        if (!empty($entry['blocked'])) { $stats['blocked']++; continue; }
        $this->duplicateReclassifyRoom(
          $entry['room'], (string)$entry['target_type'],
          $entry['merge_target_id'] !== null ? (int)$entry['merge_target_id'] : null);
        $stats['reclassified']++;
      }
      foreach ($preview['review'] as $entry) {
        $action = strtolower(trim((string)($reviewActions[(int)$entry['room']['id']] ?? 'keep')));
        if (!in_array($action, ['lab', 'warehouse', 'office'], true)) {
          $stats['kept_review']++;
          continue;
        }
        if (!empty($entry['blocked'])) { $stats['blocked']++; continue; }
        if ($action === 'lab') {
          $this->duplicateConvertRoomToLab($entry['room']);
        } else {
          $this->duplicateReclassifyRoom($entry['room'], $action, null);
        }
        $stats['converted_review']++;
      }
      if ($this->mergeTableExists('locations_audit')) {
        try {
          $this->audit(0, $userId, 'cleanup_duplicate_places',
            json_encode($stats, JSON_UNESCAPED_UNICODE));
        } catch (Throwable $e) {
          error_log('[Location::cleanupDuplicatePlaces audit] ' . $e->getMessage());
        }
      }
      if ($ownTx) $this->db->commit();
      return $stats;
    } catch (Throwable $e) {
      if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
        try { $this->db->rollBack(); } catch (Throwable $ignored) {}
      }
      throw $e;
    }
  }


}
