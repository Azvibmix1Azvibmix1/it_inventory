<?php
// app/models/SparePart.php

class SparePart
{
  private $db;

  public function __construct()
  {
    $this->db = new Database();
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
    $this->db->query("
      INSERT INTO spare_parts
        (name, part_number, quantity, min_quantity, location_id, description, created_at)
      VALUES
        (:name, :part_num, :qty, :min_qty, :location_id, :desc, NOW())
    ");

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
