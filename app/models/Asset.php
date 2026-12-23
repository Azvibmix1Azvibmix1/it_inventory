<?php

class Asset
{
  private $db;

  public function __construct()
  {
    $this->db = new Database();
    try {
      if (!class_exists('DeviceSpec') && defined('APPROOT') && is_file(APPROOT . '/models/DeviceSpec.php')) {
        require_once APPROOT . '/models/DeviceSpec.php';
      }
      if (class_exists('DeviceSpec')) {
        new DeviceSpec();
      }
    } catch (Throwable $e) {
    }
  }

  private ?bool $specAvailable = null;

  /** جدول الأنواع وعمود الربط موجودان؟ بدونهما لا JOIN حتى لا تطيح الصفحة */
  private function specAvailable(): bool
  {
    if ($this->specAvailable !== null) return $this->specAvailable;
    // نجاح مؤكد سابقاً بنفس الجلسة (ساعة): تخطَّ فحصي INFORMATION_SCHEMA.
    // الفشل/النقص ما ينحفظ، فيُعاد الفحص بالطلب التالي.
    if (session_status() === PHP_SESSION_ACTIVE
        && (time() - (int)($_SESSION['_asset_spec_available'] ?? 0)) < 3600) {
      return $this->specAvailable = true;
    }
    try {
      $this->db->query("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TABLES
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'device_specs'");
      $t = $this->db->single();
      if (!$t || (int)$t->c === 0) return $this->specAvailable = false;
      $this->db->query("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assets'
                          AND COLUMN_NAME = 'spec_id'");
      $c = $this->db->single();
      $this->specAvailable = ($c && (int)$c->c > 0);
      if ($this->specAvailable && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['_asset_spec_available'] = time();
      }
      return $this->specAvailable;
    } catch (Throwable $e) {
      return $this->specAvailable = false;
    }
  }

  private function specSelect(): string
  {
    if (!$this->specAvailable()) {
      return ", '' AS spec_name, '' AS spec_brand, '' AS spec_type,
               '' AS spec_cpu, '' AS spec_gpu, '' AS spec_ram,
               '' AS spec_storage, '' AS spec_psu, '' AS spec_os,
               '' AS spec_network";
    }
    return ", ds.name AS spec_name, ds.brand AS spec_brand, ds.type AS spec_type,
             ds.cpu AS spec_cpu, ds.gpu AS spec_gpu, ds.ram AS spec_ram,
             ds.storage AS spec_storage, ds.psu AS spec_psu, ds.os AS spec_os,
             ds.network AS spec_network";
  }

  private function specJoin(): string
  {
    return $this->specAvailable() ? 'LEFT JOIN device_specs ds ON ds.id = assets.spec_id' : '';
  }

  /* =========================
   * Dashboard helpers
   * ========================= */

  public function getCounts(bool $applyScope = true)
  {
    $params = [];
    $sql = "SELECT COUNT(*) as total FROM assets WHERE 1=1";
    if ($applyScope && function_exists('rbacAssetScopeSql')) {
      $sql .= rbacAssetScopeSql('assets', $params, 'ast_cnt');
    }

    $this->db->query($sql);
    foreach ($params as $k => $v) {
      $this->db->bind($k, $v);
    }

    $row = $this->db->single();
    return $row ? (int)$row->total : 0;
  }

  public function getAssetStats(bool $applyScope = true)
  {
    $params = [];
    $sql = "SELECT status, COUNT(*) as count FROM assets WHERE 1=1";
    if ($applyScope && function_exists('rbacAssetScopeSql')) {
      $sql .= rbacAssetScopeSql('assets', $params, 'ast_st');
    }
    $sql .= " GROUP BY status";

    $this->db->query($sql);
    foreach ($params as $k => $v) {
      $this->db->bind($k, $v);
    }

    return $this->db->resultSet();
  }

  /* =========================
   * Queries
   * ========================= */

  public function getAllAssets(bool $applyScope = true)
  {
    $params = [];
    $scopeSql = ($applyScope && function_exists('rbacAssetScopeSql'))
      ? rbacAssetScopeSql('assets', $params, 'ast_all')
      : '';

    $sql = "
      SELECT assets.*,
             locations.name_ar as location_name,
             users.name as assigned_name,
             users.email as assigned_email
             {$this->specSelect()}
      FROM assets
      LEFT JOIN locations ON assets.location_id = locations.id
      LEFT JOIN users ON assets.assigned_to = users.id
      {$this->specJoin()}
      WHERE 1=1 {$scopeSql}
      ORDER BY assets.created_at DESC, assets.id DESC
    ";

    $this->db->query($sql);
    foreach ($params as $k => $v) {
      $this->db->bind($k, $v);
    }

    return $this->db->resultSet();
  }

  /**
   * فلترة + صلاحيات مواقع (RBAC)
   * $filters:
   * - location_id (int)
   * - location_ids (array)
   * - q (string)
   *
   * $allowedLocationIds:
   * - null => يُجلب تلقائياً من getAllowedLocationIds() (وإذا كان null فهذا يعني كل المواقع)
   * - [] => نطاق شخصي (own): عهدة الموظف فقط
   * - [1,2,3] => نطاق مواقع محددة وفروعها + عهدة الموظف
   */
  public function getAssetsFiltered($filters = [], $allowedLocationIds = null)
  {
    $locationId  = (int)($filters['location_id'] ?? 0);
    $locationIds = $filters['location_ids'] ?? [];
    $q           = trim((string)($filters['q'] ?? ''));

    // تنظيف locationIds
    if (!is_array($locationIds)) {
      $locationIds = [];
    }
    $locationIds = array_values(array_unique(array_filter(array_map('intval', $locationIds), fn($v) => $v > 0)));

    // جلب نطاق المواقع تلقائياً من نظام الصلاحيات إذا لم يُمرَّر صراحةً
    if ($allowedLocationIds === null && function_exists('getAllowedLocationIds')) {
      $allowedLocationIds = getAllowedLocationIds();
    }

    $uid = (int)($_SESSION['user_id'] ?? 0);

    // إذا كان النطاق شخصياً (own) ولا يوجد مستخدم مسجل -> أرجع مصفوفة فارغة
    if (is_array($allowedLocationIds) && count($allowedLocationIds) === 0 && $uid <= 0) {
      return [];
    }

    $sql = "
      SELECT assets.*,
             locations.name_ar as location_name,
             users.name as assigned_name,
             users.email as assigned_email
             {$this->specSelect()}
      FROM assets
      LEFT JOIN locations ON assets.location_id = locations.id
      LEFT JOIN users ON assets.assigned_to = users.id
      {$this->specJoin()}
    ";

    $where  = [];
    $bindRb = false;

    // 1) تطبيق قيود نطاق الصلاحيات (RBAC Scope)
    if (is_array($allowedLocationIds)) {
      $cleanAllowed = array_values(array_unique(array_filter(array_map('intval', $allowedLocationIds), fn($v) => $v > 0)));

      if (empty($cleanAllowed)) {
        // نطاق own: عهدة المستخدم الحالية فقط
        $where[] = "assets.assigned_to = :rb_uid";
        $bindRb  = true;
      } else {
        // نطاق locations: المواقع المحددة وفروعها أو عهدة المستخدم الشخصية
        $placeholders = [];
        foreach ($cleanAllowed as $i => $lid) {
          $placeholders[] = ':loc' . $i;
        }
        if ($uid > 0) {
          $where[] = "(assets.location_id IN (" . implode(',', $placeholders) . ") OR assets.assigned_to = :rb_uid)";
          $bindRb  = true;
        } else {
          $where[] = "assets.location_id IN (" . implode(',', $placeholders) . ")";
        }
      }
    }

    // 2) فلتر الموقع من واجهة البحث (يدعم التوابع)
    if (!empty($locationIds)) {
      $ph = [];
      foreach ($locationIds as $i => $lid) {
        $ph[] = ':f_loc' . $i;
      }
      $where[] = "assets.location_id IN (" . implode(',', $ph) . ")";
    } elseif ($locationId > 0) {
      $where[] = "assets.location_id = :filter_loc";
    }

    // 3) فلتر البحث النصي
    $searchBindCount = 0;
    if ($q !== '') {
      $searchSql = "(
        assets.asset_tag LIKE :q1
        OR assets.serial_no LIKE :q2
        OR assets.mac_address LIKE :q3
        OR assets.host_name LIKE :q4
        OR assets.brand LIKE :q5
        OR assets.model LIKE :q6
        OR assets.type LIKE :q7
        OR assets.notes LIKE :q8";
      $searchBindCount = 8;
      if ($this->specAvailable()) {
        $searchSql .= "
        OR ds.name LIKE :q9
        OR ds.cpu LIKE :q10
        OR ds.gpu LIKE :q11
        OR ds.ram LIKE :q12
        OR ds.storage LIKE :q13
        OR ds.os LIKE :q14";
        $searchBindCount = 14;
      }
      $where[] = $searchSql . "
      )";
    }

    if (!empty($where)) {
      $sql .= " WHERE " . implode(" AND ", $where);
    }

    $sql .= " ORDER BY assets.created_at DESC, assets.id DESC";

    $this->db->query($sql);

    // bind صلاحيات المواقع
    if (is_array($allowedLocationIds)) {
      $cleanAllowed = array_values(array_unique(array_filter(array_map('intval', $allowedLocationIds), fn($v) => $v > 0)));
      foreach ($cleanAllowed as $i => $lid) {
        $this->db->bind(':loc' . $i, (int)$lid);
      }
    }

    if ($bindRb) {
      $this->db->bind(':rb_uid', $uid);
    }

    // bind فلتر الموقع
    if (!empty($locationIds)) {
      foreach ($locationIds as $i => $lid) {
        $this->db->bind(':f_loc' . $i, (int)$lid);
      }
    } elseif ($locationId > 0) {
      $this->db->bind(':filter_loc', $locationId);
    }

    // bind البحث النصي
    if ($q !== '') {
      $like = Database::likeContains($q);
      for ($qi = 1; $qi <= $searchBindCount; $qi++) {
        $this->db->bind(':q' . $qi, $like);
      }
    }

    return $this->db->resultSet();
  }

  public function getAssetsByUserId($userId)
  {
    $sql = "
      SELECT assets.*,
             locations.name_ar as location_name
      FROM assets
      LEFT JOIN locations ON assets.location_id = locations.id
      WHERE assets.assigned_to = :uid
      ORDER BY assets.created_at DESC, assets.id DESC
    ";
    $this->db->query($sql);
    $this->db->bind(':uid', (int)$userId);
    return $this->db->resultSet();
  }

  // توافق مع اسم قديم (لو موجود بأي مكان)
  public function getAssetsByUser($user_id)
  {
    return $this->getAssetsByUserId($user_id);
  }

  public function getAssetById($id)
  {
    $sql = "
      SELECT assets.*,
             locations.name_ar as location_name,
             users.name as assigned_name,
             users.email as assigned_email
             {$this->specSelect()}
      FROM assets
      LEFT JOIN locations ON assets.location_id = locations.id
      LEFT JOIN users ON assets.assigned_to = users.id
      {$this->specJoin()}
      WHERE assets.id = :id
      LIMIT 1
    ";
    $this->db->query($sql);
    $this->db->bind(':id', (int)$id);
    return $this->db->single();
  }

  /* =========================
   * Mutations
   * ========================= */

  public function add($data)
  {
    // جهّز TAG مؤقت لو ما انرسل
    $assetTag = trim($data['asset_tag'] ?? '');
    if ($assetTag === '') {
      $assetTag = 'TMP-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
    }

    // Normalize MAC
    $mac = trim($data['mac_address'] ?? ($data['mac'] ?? ''));
    $mac = strtoupper(str_replace([' ', ':'], ['', '-'], $mac));
    if ($mac !== '' && !preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac)) {
      $mac = '';
    }

    try {
      $this->db->beginTransaction();

      $sql = "INSERT INTO assets (
        asset_tag, serial_no, mac_address, host_name,
        model, brand, type,
        purchase_date, warranty_expiry,
        status, location_id, assigned_to,
        notes, created_by, spec_id, cpu, gpu, ram, storage, psu, os, network
      ) VALUES (
        :asset_tag, :serial_no, :mac_address, :host_name,
        :model, :brand, :type,
        :purchase_date, :warranty_expiry,
        :status, :location_id, :assigned_to,
        :notes, :created_by, :spec_id, :cpu, :gpu, :ram, :storage, :psu, :os, :network
      )";

      $this->db->query($sql);

      $this->db->bind(':asset_tag', $assetTag);
      $this->db->bind(':serial_no', trim($data['serial_no'] ?? ''));
      $this->db->bind(':mac_address', $mac !== '' ? $mac : null);
      $this->db->bind(':host_name', !empty($data['host_name']) ? trim($data['host_name']) : null);

      $this->db->bind(':model', trim($data['model'] ?? ''));
      $this->db->bind(':brand', trim($data['brand'] ?? ''));
      $this->db->bind(':type', trim($data['type'] ?? ''));

      $this->db->bind(':purchase_date', !empty($data['purchase_date']) ? $data['purchase_date'] : null);
      $this->db->bind(':warranty_expiry', !empty($data['warranty_expiry']) ? $data['warranty_expiry'] : null);

      $this->db->bind(':status', $data['status'] ?? 'Active');
      $this->db->bind(':location_id', !empty($data['location_id']) ? (int)$data['location_id'] : null);
      $this->db->bind(':assigned_to', !empty($data['assigned_to']) ? (int)$data['assigned_to'] : null);
      $this->db->bind(':notes', $data['notes'] ?? null);
      $this->db->bind(':created_by', !empty($data['created_by']) ? (int)$data['created_by'] : null);
      $specId = (int)($data['spec_id'] ?? 0);
      $this->db->bind(':spec_id', $specId > 0 ? $specId : null);
      foreach (['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $sf) {
        $v = trim((string)($data[$sf] ?? ''));
        $this->db->bind(':' . $sf, class_exists('DeviceSpec') ? DeviceSpec::normalizeField($sf, $v) : $v);
      }

      if (!$this->db->execute()) {
        $this->db->rollBack();
        return false;
      }

      $newId = (int)$this->db->lastInsertId();

      // Tag نهائي
      $finalTag = 'AST-' . str_pad((string)$newId, 6, '0', STR_PAD_LEFT);
      $this->db->query("UPDATE assets SET asset_tag = :tag WHERE id = :id");
      $this->db->bind(':tag', $finalTag);
      $this->db->bind(':id', $newId);

      if (!$this->db->execute()) {
        $this->db->rollBack();
        return false;
      }

      $this->db->commit();
      return $newId;

    } catch (Throwable $e) {
      error_log('[Asset::add] ' . $e->getMessage());
      try {
        $this->db->rollBack();
      } catch (Throwable $t) {}
      return false;
    }
  }

  public function macExists(string $mac, int $excludeId = 0): bool
  {
    $mac = strtoupper(trim($mac));
    $mac = strtoupper(str_replace([' ', ':'], ['', '-'], $mac));
    if ($mac === '') return false;

    $sql = "SELECT 1 FROM assets WHERE mac_address = :mac";
    if ($excludeId > 0) $sql .= " AND id <> :id";
    $sql .= " LIMIT 1";

    $this->db->query($sql);
    $this->db->bind(':mac', $mac);
    if ($excludeId > 0) $this->db->bind(':id', $excludeId);

    $row = $this->db->single();
    return !empty($row);
  }

  public function update($data)
  {
    // Backward compatibility
    if (empty($data['serial_no']) && !empty($data['serial_number'])) {
      $data['serial_no'] = $data['serial_number'];
    }

    // MAC normalize
    $mac = trim((string)($data['mac_address'] ?? ''));
    if ($mac === '' && !empty($data['mac'])) {
      $mac = trim((string)$data['mac']);
    }

    $mac = strtoupper(str_replace([' ', ':'], ['', '-'], $mac));
    if ($mac !== '' && !preg_match('/^([0-9A-F]{2}-){5}[0-9A-F]{2}$/', $mac)) {
      $mac = '';
    }

    $hostName = trim((string)($data['host_name'] ?? ''));

    // لا نحدّث asset_tag نهائيًا (مقفّل)
    $sql = "UPDATE assets SET
      serial_no = :serial_no,
      mac_address = :mac_address,
      host_name = :host_name,
      model = :model,
      brand = :brand,
      type = :type,
      purchase_date = :purchase_date,
      warranty_expiry = :warranty_expiry,
      status = :status,
      location_id = :location_id,
      assigned_to = :assigned_to,
      notes = :notes,
      spec_id = :spec_id,
      cpu = :cpu, gpu = :gpu, ram = :ram, storage = :storage,
      psu = :psu, os = :os, network = :network
    WHERE id = :id";

    $this->db->query($sql);

    $this->db->bind(':id', (int)$data['id']);
    $this->db->bind(':serial_no', trim((string)($data['serial_no'] ?? '')));
    $this->db->bind(':mac_address', $mac !== '' ? $mac : null);
    $this->db->bind(':host_name', $hostName !== '' ? $hostName : null);
    $this->db->bind(':model', trim((string)($data['model'] ?? '')));
    $this->db->bind(':brand', trim((string)($data['brand'] ?? '')));
    $this->db->bind(':type', trim((string)($data['type'] ?? '')));
    $this->db->bind(':purchase_date', !empty($data['purchase_date']) ? $data['purchase_date'] : null);
    $this->db->bind(':warranty_expiry', !empty($data['warranty_expiry']) ? $data['warranty_expiry'] : null);
    $this->db->bind(':status', $data['status'] ?? 'Active');
    $this->db->bind(':location_id', !empty($data['location_id']) ? (int)$data['location_id'] : null);
    $this->db->bind(':assigned_to', !empty($data['assigned_to']) ? (int)$data['assigned_to'] : null);
    $this->db->bind(':notes', $data['notes'] ?? null);
    $specId = (int)($data['spec_id'] ?? 0);
    $this->db->bind(':spec_id', $specId > 0 ? $specId : null);
    foreach (['cpu', 'gpu', 'ram', 'storage', 'psu', 'os', 'network'] as $sf) {
      $v = trim((string)($data[$sf] ?? ''));
      $this->db->bind(':' . $sf, class_exists('DeviceSpec') ? DeviceSpec::normalizeField($sf, $v) : $v);
    }

    return $this->db->execute();
  }

  public function delete($id)
  {
    $this->db->query('DELETE FROM assets WHERE id = :id');
    $this->db->bind(':id', (int)$id);
    return $this->db->execute();
  }

  public function changeStatus($id, $status)
  {
    $this->db->query('UPDATE assets SET status = :status WHERE id = :id');
    $this->db->bind(':id', (int)$id);
    $this->db->bind(':status', $status);
    return $this->db->execute();
  }

  public function assetTagExists(string $tag): bool
  {
    $this->db->query("SELECT 1 FROM assets WHERE asset_tag = :tag LIMIT 1");
    $this->db->bind(':tag', $tag);
    $row = $this->db->single();
    return !empty($row);
  }

  public function getById(int $id)
  {
    $sql = "SELECT a.*,
                   l.name_ar AS location_name
            FROM assets a
            LEFT JOIN locations l ON l.id = a.location_id
            WHERE a.id = :id
            LIMIT 1";
    $this->db->query($sql);
    $this->db->bind(':id', $id);
    return $this->db->single();
  }

  public function getByIds(array $ids)
  {
    if (empty($ids)) return [];

    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $sql = "SELECT a.*, l.name_ar AS location_name
            FROM assets a
            LEFT JOIN locations l ON l.id = a.location_id
            WHERE a.id IN ($placeholders)
            ORDER BY a.id ASC";

    $this->db->query($sql);

    // bind بالترتيب
    $i = 1;
    foreach ($ids as $id) {
      $this->db->bind($i, (int)$id);
      $i++;
    }

    return $this->db->resultSet();
  }

  public static function countAll()
  {
    // عدّاد القائمة الجانبية بنفس نطاق صفحة الأصول، لا إجمالي النظام
    $params = [];
    $scopeSql = function_exists('rbacAssetScopeSql')
      ? rbacAssetScopeSql('assets', $params, 'ast_count') : '';
    $db = new Database();
    $db->query('SELECT COUNT(*) AS cnt FROM assets WHERE 1=1 ' . $scopeSql);
    foreach ($params as $k => $v) {
      $db->bind($k, $v);
    }
    $row = $db->single();
    return (int)($row->cnt ?? 0);
  }
}