<?php

class Report
{
    private $db;
    private array $columnsCache = [];

    public function __construct()
    {
        $this->db = new Database();
    }

    private function getColumns(string $table): array
    {
        $allowed = ['tickets', 'locations', 'users', 'ticket_places'];
        if (!in_array($table, $allowed, true)) {
            return [];
        }
        if (isset($this->columnsCache[$table])) {
            return $this->columnsCache[$table];
        }

        $cols = [];
        try {
            $this->db->query("SHOW COLUMNS FROM `{$table}`");
            $rows = $this->db->resultSet();
            foreach ($rows as $r) {
                $field = is_object($r) ? ($r->Field ?? '') : ($r['Field'] ?? '');
                if ($field !== '') {
                    $cols[] = $field;
                }
            }
        } catch (Throwable $e) {
            $cols = [];
        }

        $this->columnsCache[$table] = $cols;
        return $cols;
    }

    private function pickCol(string $table, array $candidates): ?string
    {
        $cols = $this->getColumns($table);
        foreach ($candidates as $c) {
            if (in_array($c, $cols, true)) {
                return $c;
            }
        }
        return null;
    }

    public function getLocationsList(): array
    {
        $nameCol = $this->pickCol('locations', ['name_ar', 'name', 'title']);
        if (!$nameCol) return [];

        try {
            $this->db->query("SELECT id, `{$nameCol}` AS label FROM locations ORDER BY `{$nameCol}` ASC");
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * جلب بيانات التقرير الرسمي للتذاكر حسب الفلاتر
     */
    public function getTicketsReport(array $f): array
    {
        $titleCol  = $this->pickCol('tickets', ['subject', 'title', 'issue']);
        $statusCol = $this->pickCol('tickets', ['status', 'state']);
        $prioCol   = $this->pickCol('tickets', ['priority', 'urgency']);
        $locCol    = $this->pickCol('tickets', ['location_id']);
        $userCol   = $this->pickCol('tickets', ['user_id', 'created_by']);
        $dateCol   = $this->pickCol('tickets', ['created_at']);

        $locNameCol  = $this->pickCol('locations', ['name_ar', 'name', 'title']);
        $userNameCol = $this->pickCol('users', ['name', 'username']);

        $select = [
            "t.id AS id",
            $titleCol  ? "t.`{$titleCol}` AS subject"   : "'-' AS subject",
            $statusCol ? "t.`{$statusCol}` AS status"   : "'-' AS status",
            $prioCol   ? "t.`{$prioCol}` AS priority"   : "'normal' AS priority",
            $dateCol   ? "t.`{$dateCol}` AS created_at" : "'' AS created_at",
            ($locCol && $locNameCol)   ? "COALESCE(l.`{$locNameCol}`, 'مو محدد') AS location_name" : "'مو محدد' AS location_name",
            ($userCol && $userNameCol) ? "COALESCE(u.`{$userNameCol}`, 'مو معروف') AS creator_name" : "'مو معروف' AS creator_name",
        ];

        $joins = [];
        if ($locCol && $locNameCol) {
            $joins[] = "LEFT JOIN locations l ON t.`{$locCol}` = l.id";
        }
        if ($userCol && $userNameCol) {
            $joins[] = "LEFT JOIN users u ON t.`{$userCol}` = u.id";
        }

        $where  = ["1=1"];
        $params = [];

        if (!empty($f['location_id']) && $locCol) {
            $where[] = "t.`{$locCol}` = :location_id";
            $params[':location_id'] = (int)$f['location_id'];
        }
        if (!empty($f['status']) && $statusCol) {
            $where[] = "t.`{$statusCol}` = :status";
            $params[':status'] = $f['status'];
        }
        if (!empty($f['priority']) && $prioCol) {
            $where[] = "t.`{$prioCol}` = :priority";
            $params[':priority'] = $f['priority'];
        }
        if (!empty($f['date_from']) && $dateCol) {
            $where[] = "DATE(t.`{$dateCol}`) >= :date_from";
            $params[':date_from'] = $f['date_from'];
        }
        if (!empty($f['date_to']) && $dateCol) {
            $where[] = "DATE(t.`{$dateCol}`) <= :date_to";
            $params[':date_to'] = $f['date_to'];
        }
        if (!empty($f['q']) && $titleCol) {
            $where[] = "(t.`{$titleCol}` LIKE :q1 OR t.id = :qid)";
            $params[':q1']  = Database::likeContains((string)$f['q']);
            $params[':qid'] = (int)preg_replace('/\D+/', '', $f['q']);
        }

        $ticketCols = $this->getColumns('tickets');
        $departmentScope = function_exists('departmentTicketScopeSql')
            ? departmentTicketScopeSql('t', $params, 'dept_report', [
                'ticket_places' => $this->getColumns('ticket_places') !== [],
                'lab_id' => in_array('lab_id', $ticketCols, true),
                'classroom_id' => in_array('classroom_id', $ticketCols, true),
                'team' => in_array('team', $ticketCols, true),
                'source' => in_array('source', $ticketCols, true),
                'reporter' => in_array('reporter_email', $ticketCols, true)
                    && in_array('reporter_phone', $ticketCols, true),
                'beneficiary_id' => in_array('beneficiary_id', $ticketCols, true),
                'owner_columns' => array_values(array_filter(
                    ['created_by', 'user_id', 'requested_for_user_id', 'assigned_to'],
                    fn($col) => in_array($col, $ticketCols, true)
                )),
            ]) : '';

        $sql = "SELECT " . implode(', ', $select)
             . " FROM tickets t " . implode(' ', $joins)
             . " WHERE " . implode(' AND ', $where)
             . $departmentScope
             . " ORDER BY t.id DESC";

        $rows = [];
        try {
            $this->db->query($sql);
            foreach ($params as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            $rows = [];
        }

        $total    = count($rows);
        $open     = 0;
        $progress = 0;
        $closed   = 0;
        $formattedRows = [];

        foreach ($rows as $r) {
            $st = mb_strtolower(trim((string)($r->status ?? '')));
            if (in_array($st, ['open', 'new', 'pending', 'مفتوحة', 'جديدة'], true)) {
                $open++;
            } elseif (in_array($st, ['in_progress', 'processing', 'قيد المعالجة', 'جاري العمل'], true)) {
                $progress++;
            } else {
                $closed++;
            }

            $formattedRows[] = [
                'id'       => '#' . $r->id,
                'subject'  => $r->subject ?? '-',
                'location' => $r->location_name ?? 'مو محدد',
                'creator'  => $r->creator_name ?? 'مو معروف',
                'priority' => $this->translatePriority((string)($r->priority ?? '')),
                'status'   => $this->translateStatus((string)($r->status ?? '')),
                'date'     => !empty($r->created_at) ? date('Y-m-d', strtotime((string)$r->created_at)) : '-',
            ];
        }

        return [
            'summary' => [
                'total'    => $total,
                'open'     => $open,
                'progress' => $progress,
                'closed'   => $closed,
            ],
            'rows' => $formattedRows,
        ];
    }

    private function translateStatus(string $st): string
    {
        $map = [
            'open'        => 'مفتوحة',
            'new'         => 'جديدة',
            'pending'     => 'ينتظر',
            'in_progress' => 'جاري الشغل عليها',
            'resolved'    => 'انحلّت',
            'closed'      => 'مقفلة',
        ];
        $key = mb_strtolower(trim($st));
        return $map[$key] ?? ($st !== '' ? $st : '-');
    }

    private function translatePriority(string $p): string
    {
        $map = [
            'low'    => 'منخفضة',
            'medium' => 'متوسطة',
            'normal' => 'عادية',
            'high'   => 'عالية',
            'urgent' => 'عاجلة',
        ];
        $key = mb_strtolower(trim($p));
        return $map[$key] ?? ($p !== '' ? $p : 'عادية');
    }
}