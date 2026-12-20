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
        $allowed = ['tickets', 'locations', 'users', 'ticket_places', 'assets', 'labs', 'classrooms'];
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

        $ticketColsEarly = $this->getColumns('tickets');
        $ownerSelect = [];
        foreach (['created_by', 'user_id', 'assigned_to', 'requested_for_user_id'] as $ownerCol) {
            $ownerSelect[] = in_array($ownerCol, $ticketColsEarly, true)
                ? "t.`{$ownerCol}` AS {$ownerCol}" : "NULL AS {$ownerCol}";
        }

        $select = [
            "t.id AS id",
            $locCol ? "t.`{$locCol}` AS location_id" : "NULL AS location_id",
            $statusCol ? "t.`{$statusCol}` AS status_raw" : "'' AS status_raw",
            $prioCol ? "t.`{$prioCol}` AS priority_raw" : "'' AS priority_raw",
            $titleCol  ? "t.`{$titleCol}` AS subject"   : "'-' AS subject",
            $statusCol ? "t.`{$statusCol}` AS status"   : "'-' AS status",
            $prioCol   ? "t.`{$prioCol}` AS priority"   : "'normal' AS priority",
            $dateCol   ? "t.`{$dateCol}` AS created_at" : "'' AS created_at",
            ($locCol && $locNameCol)   ? "COALESCE(l.`{$locNameCol}`, 'مو محدد') AS location_name" : "'مو محدد' AS location_name",
            ($userCol && $userNameCol) ? "COALESCE(u.`{$userNameCol}`, 'مو معروف') AS creator_name" : "'مو معروف' AS creator_name",
        ];
        $select = array_merge($select, $ownerSelect);

        // معرّفات مواقع البلاغ لنطاق التقرير بالمعرّف فقط: موقع جهازه
        // وأماكنه القديمة (lab_id/classroom_id)، وأماكن ticket_places
        // تُجلب بعد الاستعلام الرئيسي. لا مطابقة بأسماء المواقع.
        $scopeSelect = [];
        $scopeJoins = [];
        if (in_array('asset_id', $ticketColsEarly, true)
            && in_array('location_id', $this->getColumns('assets'), true)) {
            $scopeSelect[] = "ra.location_id AS asset_location_id";
            $scopeJoins[] = "LEFT JOIN assets ra ON ra.id = t.asset_id";
        } else {
            $scopeSelect[] = "NULL AS asset_location_id";
        }
        foreach ([['lab_id', 'labs', 'rl', 'lab_location_id'],
                  ['classroom_id', 'classrooms', 'rc', 'classroom_location_id']] as [$legacyCol, $placeTable, $alias, $outCol]) {
            if (in_array($legacyCol, $ticketColsEarly, true)
                && in_array('location_id', $this->getColumns($placeTable), true)) {
                $scopeSelect[] = "{$alias}.location_id AS {$outCol}";
                $scopeJoins[] = "LEFT JOIN {$placeTable} {$alias} ON {$alias}.id = t.`{$legacyCol}`";
            } else {
                $scopeSelect[] = "NULL AS {$outCol}";
            }
        }
        $select = array_merge($select, $scopeSelect);

        $joins = $scopeJoins;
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
            // فلتر الحالة بالصيغ الرسمية ومرادفاتها المخزنة، مو مطابقة
            // حرفية تخلي in_progress ما يطابق In Progress أبداً.
            // «مقفلة/انحلّت» بالواجهة تعني Resolved + Closed معاً.
            $filterKey = mb_strtolower(trim((string)$f['status']));
            $variants = null;
            if (class_exists('Ticket')) {
                if ($filterKey === 'closed') {
                    $variants = array_merge(
                        Ticket::statusVariants('Resolved'),
                        Ticket::statusVariants('Closed')
                    );
                } elseif ($filterKey === 'progress') {
                    $variants = Ticket::statusVariants('In Progress');
                } else {
                    $canonical = Ticket::normalizeStatus($filterKey);
                    $variants = $canonical !== null
                        ? Ticket::statusVariants($canonical) : null;
                }
            }
            if ($variants !== null && $variants !== []) {
                $holders = [];
                foreach (array_values(array_unique($variants)) as $i => $variant) {
                    $key = ':status_' . $i;
                    $holders[] = $key;
                    $params[$key] = $variant;
                }
                $where[] = "LOWER(TRIM(COALESCE(t.`{$statusCol}`, ''))) IN ("
                    . implode(', ', array_map(
                        fn($h) => 'LOWER(' . $h . ')', $holders)) . ')';
            } else {
                $where[] = "t.`{$statusCol}` = :status";
                $params[':status'] = $f['status'];
            }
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

        // معرّفات مواقع أماكن البلاغات (ticket_places) دفعة واحدة
        $placeLocIdsByTicket = [];
        if ($rows !== [] && $this->getColumns('ticket_places') !== []) {
            $ticketIds = array_values(array_unique(array_filter(
                array_map(fn($r) => (int)($r->id ?? 0), $rows), fn($v) => $v > 0
            )));
            $branches = [];
            foreach ([['lab', 'labs'], ['classroom', 'classrooms'], ['warehouse', 'classrooms'], ['office', 'classrooms']] as [$placeType, $placeTable]) {
                if ($ticketIds !== []
                    && in_array('location_id', $this->getColumns($placeTable), true)) {
                    // قيد أرقام البلاغات داخل كل فرع، لا بعد UNION
                    $branches[] = "SELECT tp.ticket_id AS ticket_id, pl.location_id AS location_id"
                        . " FROM ticket_places tp JOIN {$placeTable} pl ON pl.id = tp.place_id"
                        . " WHERE tp.place_type = '{$placeType}' AND pl.location_id IS NOT NULL"
                        . ' AND tp.ticket_id IN (' . implode(',', $ticketIds) . ')';
                }
            }
            if ($branches !== []) {
                try {
                    $this->db->query(implode(' UNION ALL ', $branches));
                    foreach (($this->db->resultSet() ?: []) as $placeRow) {
                        $placeLocIdsByTicket[(int)$placeRow->ticket_id][] = (int)$placeRow->location_id;
                    }
                } catch (Throwable $e) {
                    $placeLocIdsByTicket = [];
                }
            }
        }

        $total     = count($rows);
        $open      = 0;
        $progress  = 0;
        $escalated = 0;
        $closed    = 0;
        $formattedRows = [];

        foreach ($rows as $r) {
            // التعريف الموحّد: open يشمل Open وقيد المعالجة والمصعّد،
            // وclosed = محلول/مقفل، فـopen + closed = total دايماً.
            // progress/escalated أجزاء من open للعرض، مو سلال منفصلة.
            $bucket = class_exists('Ticket')
                ? Ticket::statusBucket($r->status ?? '')
                : (in_array(mb_strtolower(trim((string)($r->status ?? ''))),
                    ['closed', 'resolved'], true) ? 'closed' : 'open');
            if ($bucket === 'closed') {
                $closed++;
            } else {
                $open++;
                if ($bucket === 'progress') $progress++;
                if ($bucket === 'escalated') $escalated++;
            }

            $formattedRows[] = [
                'id'       => '#' . $r->id,
                'subject'  => $r->subject ?? '-',
                'location' => $r->location_name ?? 'مو محدد',
                'creator'  => $r->creator_name ?? 'مو معروف',
                'priority' => $this->translatePriority((string)($r->priority ?? '')),
                'status'   => $this->translateStatus((string)($r->status ?? '')),
                'date'     => !empty($r->created_at) ? date('Y-m-d', strtotime((string)$r->created_at)) : '-',
                // خام للفلترة وإعادة العدّ بالنطاق: الحالة/الأولوية قبل
                // الترجمة ومعرّفات الموقع والمالكين، عشان ما يضيع العدّ
                // بين «In Progress» و«جاري الشغل عليها» مثل قبل
                'status_raw'              => (string)($r->status_raw ?? ($r->status ?? '')),
                'priority_raw'            => (string)($r->priority_raw ?? ($r->priority ?? '')),
                'location_id'             => isset($r->location_id) ? (int)$r->location_id : null,
                'asset_location_id'       => isset($r->asset_location_id) ? (int)$r->asset_location_id : null,
                'lab_location_id'         => isset($r->lab_location_id) ? (int)$r->lab_location_id : null,
                'classroom_location_id'   => isset($r->classroom_location_id) ? (int)$r->classroom_location_id : null,
                'scope_location_ids'      => array_values(array_unique(array_filter(array_merge(
                    [(int)($r->location_id ?? 0), (int)($r->asset_location_id ?? 0),
                     (int)($r->lab_location_id ?? 0), (int)($r->classroom_location_id ?? 0)],
                    $placeLocIdsByTicket[(int)($r->id ?? 0)] ?? []
                ), fn($v) => $v > 0))),
                'created_by'              => isset($r->created_by) ? (int)$r->created_by : null,
                'user_id'                 => isset($r->user_id) ? (int)$r->user_id : null,
                'assigned_to'             => isset($r->assigned_to) ? (int)$r->assigned_to : null,
                'requested_for_user_id'   => isset($r->requested_for_user_id)
                    ? (int)$r->requested_for_user_id : null,
            ];
        }

        return [
            'summary' => [
                'total'       => $total,
                'open'        => $open,
                'progress'    => $progress,
                'in_progress' => $progress,
                'escalated'   => $escalated,
                'closed'      => $closed,
            ],
            'rows' => $formattedRows,
        ];
    }

    private function translateStatus(string $st): string
    {
        $canonical = class_exists('Ticket') ? Ticket::normalizeStatus($st) : null;
        $map = [
            'Open'        => 'مفتوحة',
            'In Progress' => 'جاري الشغل عليها',
            'Escalated'   => 'مصعّد لقسم ثاني',
            'Resolved'    => 'انحلّت',
            'Closed'      => 'مقفلة',
        ];
        if ($canonical !== null && isset($map[$canonical])) {
            return $map[$canonical];
        }
        $key = mb_strtolower(trim($st));
        if ($key === 'pending') {
            return 'ينتظر';
        }
        return $st !== '' ? $st : '-';
    }

    private function translatePriority(string $p): string
    {
        $map = [
            'low'    => 'منخفضة',
            'medium' => 'متوسطة',
            'normal' => 'عادية',
            'high'   => 'عالية',
            'urgent' => 'عاجلة',
            'critical' => 'حرجة',
        ];
        $key = mb_strtolower(trim($p));
        return $map[$key] ?? ($p !== '' ? $p : 'عادية');
    }
}