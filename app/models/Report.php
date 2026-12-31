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
     * صيغ الأولوية المخزنة تاريخياً لكل قيمة فلتر (إنجليزي/عربي/حالة
     * أحرف)، عشان فلتر High يطابق high و«عالية» معاً. null = قيمة
     * غير معروفة تُطابَق حرفياً (بدون حساسية أحرف).
     */
    private function priorityVariants(string $filter): ?array
    {
        $key = mb_strtolower(trim($filter));
        $groups = [
            'low'      => ['low', 'منخفضة', 'منخفض'],
            'medium'   => ['medium', 'normal', 'متوسطة', 'متوسط', 'عادية', 'عادي'],
            'normal'   => ['medium', 'normal', 'متوسطة', 'متوسط', 'عادية', 'عادي'],
            'high'     => ['high', 'عالية', 'عالي'],
            'urgent'   => ['urgent', 'عاجلة', 'عاجل'],
            'critical' => ['critical', 'حرجة', 'حرج', 'عالية جداً', 'عالية جدا', 'very high'],
            'منخفضة'   => ['low', 'منخفضة', 'منخفض'],
            'منخفض'    => ['low', 'منخفضة', 'منخفض'],
            'متوسطة'   => ['medium', 'normal', 'متوسطة', 'متوسط', 'عادية', 'عادي'],
            'متوسط'    => ['medium', 'normal', 'متوسطة', 'متوسط', 'عادية', 'عادي'],
            'عادية'    => ['medium', 'normal', 'متوسطة', 'متوسط', 'عادية', 'عادي'],
            'عالية'    => ['high', 'عالية', 'عالي'],
            'عالي'     => ['high', 'عالية', 'عالي'],
            'عاجلة'    => ['urgent', 'عاجلة', 'عاجل'],
            'عاجل'     => ['urgent', 'عاجلة', 'عاجل'],
            'حرجة'     => ['critical', 'حرجة', 'حرج', 'عالية جداً', 'عالية جدا', 'very high'],
            'حرج'      => ['critical', 'حرجة', 'حرج', 'عالية جداً', 'عالية جدا', 'very high'],
            'عالية جداً' => ['critical', 'حرجة', 'حرج', 'عالية جداً', 'عالية جدا', 'very high'],
            'عالية جدا'  => ['critical', 'حرجة', 'حرج', 'عالية جداً', 'عالية جدا', 'very high'],
            'very high'  => ['critical', 'حرجة', 'حرج', 'عالية جداً', 'عالية جدا', 'very high'],
        ];
        return $groups[$key] ?? null;
    }

    /** سلة أولوية موحدة لعدّ الملخص: low|medium|high|urgent|'' */
    private function priorityBucket(string $priority): string
    {
        $key = mb_strtolower(trim($priority));
        if (in_array($key, ['low', 'منخفضة', 'منخفض'], true)) return 'low';
        if (in_array($key, ['medium', 'normal', 'متوسطة', 'متوسط', 'عادية', 'عادي'], true)) return 'medium';
        if (in_array($key, ['high', 'عالية', 'عالي'], true)) return 'high';
        if (in_array($key, ['urgent', 'critical', 'عاجلة', 'عاجل', 'حرجة', 'حرج', 'عالية جداً', 'عالية جدا', 'very high'], true)) return 'urgent';
        return '';
    }

    /** اسم القسم للعرض من كود team المخزن (بدون تغيير القيمة المخزنة) */
    private function departmentLabel(string $code): string
    {
        $code = trim($code);
        if ($code === '') {
            return '—';
        }
        if (function_exists('ticketDepartmentLabel')) {
            return ticketDepartmentLabel($code);
        }
        return $code;
    }

    /** سطر مكان واحد: «المقر — المبنى - الاسم» بدون تكرار المبنى */
    private function placeLabel(string $name, string $campus = '', string $building = ''): string
    {
        $name = trim($name);
        $campus = trim($campus);
        $building = trim($building);
        if ($name === '') {
            return $campus;
        }
        if ($building !== '' && mb_stripos($name, $building) !== 0) {
            $name = $building . ' - ' . $name;
        }
        return $campus !== '' ? $campus . ' — ' . $name : $name;
    }

    /** أرقام محددة نظيفة من CSV/مصفوفة، بحد أقصى 10000 للعرض/الطباعة/Excel */
    private function parseSelectedIds($raw): array
    {
        if (is_string($raw)) {
            $raw = preg_split('/[^0-9]+/', $raw) ?: [];
        }
        if (!is_array($raw)) {
            return [];
        }
        $ids = [];
        foreach ($raw as $value) {
            $id = is_scalar($value) ? (int)$value : 0;
            if ($id > 0 && !isset($ids[$id])) {
                $ids[$id] = $id;
            }
            if (count($ids) >= 10000) {
                break;
            }
        }
        return array_values($ids);
    }

    /**
     * جلب بيانات تقرير البلاغات حسب الفلاتر. مفاتيح الفلاتر:
     * location_id, status, priority, department, assigned_to
     * ('' = الكل، 'unassigned'/'0' = بدون مسؤول، رقم = مسؤول بعينه)،
     * date_from, date_to, q, selected_ids (CSV، حد 10000).
     * مفتاح داخلي اختياري: can_see_assignee (بحث اسم المسؤول).
     * عزل القسم بالـSQL هنا، ونطاق المواقع/حجب المسؤول بالمتحكم،
     * والملخص يُعاد حسابه من الصفوف النهائية بعد كل الفلاتر.
     */
    public function getTicketsReport(array $f): array
    {
        $titleCol  = $this->pickCol('tickets', ['subject', 'title', 'issue']);
        $statusCol = $this->pickCol('tickets', ['status', 'state']);
        $prioCol   = $this->pickCol('tickets', ['priority', 'urgency']);
        $locCol    = $this->pickCol('tickets', ['location_id']);
        $userCol   = $this->pickCol('tickets', ['user_id', 'created_by']);
        $dateCol   = $this->pickCol('tickets', ['created_at']);
        $ticketColsEarly = $this->getColumns('tickets');
        $hasTicketNo = in_array('ticket_no', $ticketColsEarly, true);
        $hasTeam     = in_array('team', $ticketColsEarly, true);
        $hasAssignee = in_array('assigned_to', $ticketColsEarly, true);

        $locNameCol  = $this->pickCol('locations', ['name_ar', 'name', 'title']);
        $userNameCol = $this->pickCol('users', ['name', 'username']);

        $ownerSelect = [];
        foreach (['created_by', 'user_id', 'assigned_to', 'requested_for_user_id', 'manager_escalated_to'] as $ownerCol) {
            $ownerSelect[] = in_array($ownerCol, $ticketColsEarly, true)
                ? "t.`{$ownerCol}` AS {$ownerCol}" : "NULL AS {$ownerCol}";
        }

        $select = [
            "t.id AS id",
            $hasTicketNo ? "t.ticket_no AS ticket_no" : "NULL AS ticket_no",
            $hasTeam ? "t.team AS team" : "'' AS team",
            $locCol ? "t.`{$locCol}` AS location_id" : "NULL AS location_id",
            $statusCol ? "t.`{$statusCol}` AS status_raw" : "'' AS status_raw",
            $prioCol ? "t.`{$prioCol}` AS priority_raw" : "'' AS priority_raw",
            $titleCol  ? "t.`{$titleCol}` AS subject"   : "'-' AS subject",
            $statusCol ? "t.`{$statusCol}` AS status"   : "'-' AS status",
            $prioCol   ? "t.`{$prioCol}` AS priority"   : "'normal' AS priority",
            $dateCol   ? "t.`{$dateCol}` AS created_at" : "'' AS created_at",
            ($locCol && $locNameCol)   ? "COALESCE(l.`{$locNameCol}`, 'غير محدد') AS location_name" : "'غير محدد' AS location_name",
            ($userCol && $userNameCol) ? "COALESCE(u.`{$userNameCol}`, 'غير معروف') AS creator_name" : "'غير معروف' AS creator_name",
            ($hasAssignee && $userNameCol) ? "au.`{$userNameCol}` AS assignee_name" : "NULL AS assignee_name",
        ];
        $select = array_merge($select, $ownerSelect);

        // معرّفات وأسماء أماكن البلاغ: موقع جهازه وأماكنه القديمة
        // (lab_id/classroom_id)، وأماكن ticket_places تُجلب بعد
        // الاستعلام الرئيسي. فلتر الموقع يطابق أيّاً منها بالمعرّف.
        $scopeSelect = [];
        $scopeJoins = [];
        if (in_array('asset_id', $ticketColsEarly, true)
            && in_array('location_id', $this->getColumns('assets'), true)) {
            $scopeSelect[] = "ra.location_id AS asset_location_id";
            $scopeJoins[] = "LEFT JOIN assets ra ON ra.id = t.asset_id";
        } else {
            $scopeSelect[] = "NULL AS asset_location_id";
        }
        foreach ([['lab_id', 'labs', 'rl', 'lab'],
                  ['classroom_id', 'classrooms', 'rc', 'classroom']] as [$legacyCol, $placeTable, $alias, $prefix]) {
            $placeCols = $this->getColumns($placeTable);
            if (in_array($legacyCol, $ticketColsEarly, true) && $placeCols !== []) {
                $scopeSelect[] = in_array('location_id', $placeCols, true)
                    ? "{$alias}.location_id AS {$prefix}_location_id" : "NULL AS {$prefix}_location_id";
                foreach (['name', 'campus', 'building'] as $placeCol) {
                    $scopeSelect[] = in_array($placeCol, $placeCols, true)
                        ? "{$alias}.`{$placeCol}` AS {$prefix}_{$placeCol}"
                        : "NULL AS {$prefix}_{$placeCol}";
                }
                $scopeSelect[] = "t.`{$legacyCol}` AS {$prefix}_id";
                $scopeJoins[] = "LEFT JOIN {$placeTable} {$alias} ON {$alias}.id = t.`{$legacyCol}`";
            } else {
                $scopeSelect[] = "NULL AS {$prefix}_location_id";
                $scopeSelect[] = "NULL AS {$prefix}_name";
                $scopeSelect[] = "NULL AS {$prefix}_campus";
                $scopeSelect[] = "NULL AS {$prefix}_building";
                $scopeSelect[] = "NULL AS {$prefix}_id";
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
        if ($hasAssignee && $userNameCol) {
            $joins[] = "LEFT JOIN users au ON t.assigned_to = au.id";
        }

        $where  = ["1=1"];
        $params = [];

        // فلتر الموقع والبحث والتحديد تُطبق بعد تجميع الأماكن بالأسفل،
        // لأنها تطابق أماكن ticket_places وأسماءها لا عموداً واحداً.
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
                $where[] = "LOWER(TRIM(COALESCE(t.`{$statusCol}`, ''))) = LOWER(:status)";
                $params[':status'] = trim((string)$f['status']);
            }
        }
        if (!empty($f['priority']) && $prioCol) {
            $variants = $this->priorityVariants((string)$f['priority']);
            if ($variants !== null) {
                $holders = [];
                foreach ($variants as $i => $variant) {
                    $key = ':priority_' . $i;
                    $holders[] = $key;
                    $params[$key] = $variant;
                }
                $where[] = "LOWER(TRIM(COALESCE(t.`{$prioCol}`, ''))) IN ("
                    . implode(', ', array_map(
                        fn($h) => 'LOWER(' . $h . ')', $holders)) . ')';
            } else {
                $where[] = "LOWER(TRIM(COALESCE(t.`{$prioCol}`, ''))) = LOWER(:priority)";
                $params[':priority'] = trim((string)$f['priority']);
            }
        }
        if (isset($f['department']) && trim((string)$f['department']) !== '') {
            // القسم هو كود team المخزن، مطابقة تامة بدون حساسية أحرف
            if ($hasTeam) {
                $codes = function_exists('ticketDepartmentLegacyCodes')
                    ? ticketDepartmentLegacyCodes(trim((string)$f['department']))
                    : [trim((string)$f['department'])];
                $holders = [];
                foreach ($codes as $i => $deptCode) {
                    $holders[] = ':department_' . $i;
                    $params[':department_' . $i] = $deptCode;
                }
                $where[] = "LOWER(TRIM(COALESCE(t.team, ''))) IN ("
                    . implode(',', $holders) . ')';
            } else {
                $where[] = "1=0";
            }
        }
        if (isset($f['assigned_to']) && trim((string)$f['assigned_to']) !== '') {
            $assignedFilter = trim((string)$f['assigned_to']);
            if (!$hasAssignee) {
                $where[] = "1=0";
            } elseif ($assignedFilter === 'unassigned' || $assignedFilter === '0') {
                $where[] = "(t.assigned_to IS NULL OR t.assigned_to = 0)";
            } elseif ((int)$assignedFilter > 0) {
                $where[] = "t.assigned_to = :assigned_to";
                $params[':assigned_to'] = (int)$assignedFilter;
            } else {
                $where[] = "1=0";
            }
        }
        if (!empty($f['date_from']) && $dateCol) {
            $where[] = "DATE(t.`{$dateCol}`) >= :date_from";
            $params[':date_from'] = $f['date_from'];
        }
        if (!empty($f['date_to']) && $dateCol) {
            $where[] = "DATE(t.`{$dateCol}`) <= :date_to";
            $params[':date_to'] = $f['date_to'];
        }

        $ticketCols = $ticketColsEarly;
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
                'manager_escalated' => in_array('manager_escalated_to', $ticketCols, true),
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

        // أماكن البلاغات من ticket_places دفعة واحدة: المعرّفات لفلتر
        // الموقع والنطاق، والأسماء لعرض المكان الفعلي بدل «مو محدد»
        $placeLocIdsByTicket = [];
        $placesByTicket = [];
        if ($rows !== [] && $this->getColumns('ticket_places') !== []) {
            $ticketIds = array_values(array_unique(array_filter(
                array_map(fn($r) => (int)($r->id ?? 0), $rows), fn($v) => $v > 0
            )));
            $branches = [];
            foreach ([['lab', 'labs'], ['classroom', 'classrooms'], ['warehouse', 'classrooms'], ['office', 'classrooms']] as [$placeType, $placeTable]) {
                $placeCols = $this->getColumns($placeTable);
                if ($ticketIds === [] || $placeCols === []) {
                    continue;
                }
                $nameExpr = in_array('name', $placeCols, true) ? 'pl.name' : "''";
                $campusExpr = in_array('campus', $placeCols, true) ? 'pl.campus' : "''";
                $buildingExpr = in_array('building', $placeCols, true) ? 'pl.building' : "''";
                $locExpr = in_array('location_id', $placeCols, true) ? 'pl.location_id' : 'NULL';
                // قيد أرقام البلاغات داخل كل فرع، لا بعد UNION
                $branches[] = "SELECT tp.ticket_id AS ticket_id, tp.place_type AS place_type,"
                    . " tp.place_id AS place_id, {$locExpr} AS location_id,"
                    . " {$nameExpr} AS place_name, {$campusExpr} AS place_campus,"
                    . " {$buildingExpr} AS place_building"
                    . " FROM ticket_places tp JOIN {$placeTable} pl ON pl.id = tp.place_id"
                    . " WHERE tp.place_type = '{$placeType}'"
                    . ' AND tp.ticket_id IN (' . implode(',', $ticketIds) . ')';
            }
            if ($branches !== []) {
                try {
                    $this->db->query(implode(' UNION ALL ', $branches));
                    foreach (($this->db->resultSet() ?: []) as $placeRow) {
                        $tid = (int)$placeRow->ticket_id;
                        if (!empty($placeRow->location_id)) {
                            $placeLocIdsByTicket[$tid][] = (int)$placeRow->location_id;
                        }
                        $label = $this->placeLabel(
                            (string)($placeRow->place_name ?? ''),
                            (string)($placeRow->place_campus ?? ''),
                            (string)($placeRow->place_building ?? '')
                        );
                        if ($label !== '') {
                            $placesByTicket[$tid][(string)$placeRow->place_type . ':' . (int)$placeRow->place_id] = $label;
                        }
                    }
                } catch (Throwable $e) {
                    $placeLocIdsByTicket = [];
                    $placesByTicket = [];
                }
            }
        }

        $formattedRows = [];
        foreach ($rows as $r) {
            $tid = (int)($r->id ?? 0);
            // الأماكن الفعلية: ticket_places + القديمة، بدون تكرار
            $places = $placesByTicket[$tid] ?? [];
            foreach ([['lab', 'lab'], ['classroom', 'classroom']] as [$prefix, $type]) {
                $placeId = (int)($r->{$prefix . '_id'} ?? 0);
                $label = $this->placeLabel(
                    (string)($r->{$prefix . '_name'} ?? ''),
                    (string)($r->{$prefix . '_campus'} ?? ''),
                    (string)($r->{$prefix . '_building'} ?? '')
                );
                if ($label !== '' && !isset($places[$type . ':' . $placeId])
                    && !in_array($label, $places, true)) {
                    $places[$type . ':' . $placeId] = $label;
                }
            }
            $placesText = implode('، ', array_values($places));
            $locationName = trim((string)($r->location_name ?? ''));
            $department = trim((string)($r->team ?? ''));
            $ticketNo = trim((string)($r->ticket_no ?? ''));
            if ($ticketNo === '') {
                $ticketNo = 'TCK-' . str_pad((string)$tid, 6, '0', STR_PAD_LEFT);
            }

            $formattedRows[] = [
                'id'       => '#' . $tid,
                'ticket_id' => $tid,
                'ticket_no' => $ticketNo,
                'subject'  => renamedTicketSubject((string)($r->subject ?? '-')),
                // المكان الفعلي أولاً، وموقع البلاغ احتياطاً بس
                'location' => $placesText !== '' ? $placesText
                    : ($locationName !== '' ? $locationName : 'غير محدد'),
                'places_text' => $placesText,
                'creator'  => $r->creator_name ?? 'غير معروف',
                'assignee' => trim((string)($r->assignee_name ?? '')),
                'assignee_id' => isset($r->assigned_to) ? (int)$r->assigned_to : 0,
                'department' => $department,
                'department_label' => $this->departmentLabel($department),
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
                    $placeLocIdsByTicket[$tid] ?? []
                ), fn($v) => $v > 0))),
                'created_by'              => isset($r->created_by) ? (int)$r->created_by : null,
                'user_id'                 => isset($r->user_id) ? (int)$r->user_id : null,
                'assigned_to'             => isset($r->assigned_to) ? (int)$r->assigned_to : null,
                'requested_for_user_id'   => isset($r->requested_for_user_id)
                    ? (int)$r->requested_for_user_id : null,
                'manager_escalated_to'    => isset($r->manager_escalated_to)
                    ? (int)$r->manager_escalated_to : null,
            ];
        }

        // فلتر الموقع: يطابق موقع البلاغ/جهازه/أي مكان مرتبط بالمعرّف
        $locationFilter = (int)($f['location_id'] ?? 0);
        if ($locationFilter > 0) {
            $formattedRows = array_values(array_filter(
                $formattedRows,
                fn($row) => in_array($locationFilter, $row['scope_location_ids'], true)
            ));
        }

        // البحث: موضوع/رقم/منشئ/مسؤول/قسم/موقع وأماكن/حالة/أولوية.
        // اسم مسؤول غيرك ما يدخل البحث لمن ما يقدر يشوفه أصلاً.
        $q = trim((string)($f['q'] ?? ''));
        if ($q !== '') {
            $canSeeAssignee = !isset($f['can_see_assignee']) || (bool)$f['can_see_assignee'];
            $me = (int)($_SESSION['user_id'] ?? 0);
            $formattedRows = array_values(array_filter(
                $formattedRows,
                function ($row) use ($q, $canSeeAssignee, $me) {
                    $parts = [
                        (string)$row['subject'], (string)$row['ticket_id'],
                        (string)$row['ticket_no'], (string)$row['creator'],
                        (string)$row['department'], (string)$row['department_label'],
                        (string)$row['location'], (string)$row['places_text'],
                        (string)$row['status'], (string)$row['status_raw'],
                        (string)$row['priority'], (string)$row['priority_raw'],
                    ];
                    if ($canSeeAssignee || ($me > 0 && (int)$row['assignee_id'] === $me)) {
                        $parts[] = (string)$row['assignee'];
                    }
                    return mb_stripos(implode(' ', $parts), $q) !== false;
                }
            ));
        }

        // التحديد اليدوي يطبق بعد بقية الفلاتر (ونطاق القسم بالـSQL)
        $selectedIds = $this->parseSelectedIds($f['selected_ids'] ?? '');
        if ($selectedIds !== []) {
            $selectedSet = array_fill_keys($selectedIds, true);
            $formattedRows = array_values(array_filter(
                $formattedRows,
                fn($row) => isset($selectedSet[(int)$row['ticket_id']])
            ));
        }

        // الملخص من الصفوف النهائية دائماً، بالتعريف الموحّد:
        // open يشمل Open وقيد المعالجة والمصعّد، وclosed = محلول/مقفل،
        // فـopen + closed = total. progress/escalated أجزاء من open.
        $summary = [
            'total' => count($formattedRows), 'open' => 0, 'progress' => 0,
            'in_progress' => 0, 'escalated' => 0, 'resolved' => 0, 'closed' => 0,
            'high' => 0, 'urgent' => 0, 'critical' => 0, 'medium' => 0, 'low' => 0,
        ];
        foreach ($formattedRows as $row) {
            $bucket = class_exists('Ticket')
                ? Ticket::statusBucket($row['status_raw'])
                : (in_array(mb_strtolower(trim($row['status_raw'])),
                    ['closed', 'resolved'], true) ? 'closed' : 'open');
            if ($bucket === 'closed') {
                $summary['closed']++;
                $canonical = class_exists('Ticket')
                    ? Ticket::normalizeStatus($row['status_raw']) : null;
                if ($canonical === 'Resolved') {
                    $summary['resolved']++;
                }
            } else {
                $summary['open']++;
                if ($bucket === 'progress') {
                    $summary['progress']++;
                    $summary['in_progress']++;
                }
                if ($bucket === 'escalated') {
                    $summary['escalated']++;
                }
            }
            $priorityBucket = $this->priorityBucket($row['priority_raw']);
            if ($priorityBucket === 'urgent') {
                $summary['urgent']++;
                $summary['critical']++;
            } elseif ($priorityBucket !== '') {
                $summary[$priorityBucket]++;
            }
        }

        return [
            'summary' => $summary,
            'rows' => $formattedRows,
        ];
    }

    private function translateStatus(string $st): string
    {
        $canonical = class_exists('Ticket') ? Ticket::normalizeStatus($st) : null;
        $map = [
            'Open'        => 'مفتوحة',
            'In Progress' => 'قيد المعالجة',
            'On Hold'     => 'معلّق',
            'Escalated'   => 'محال إلى قسم آخر',
            'Resolved'    => 'تم الحل',
            'Closed'      => 'مغلقة',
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
            'critical' => 'عالية جداً', 'حرجة' => 'عالية جداً', 'حرج' => 'عالية جداً', 'عالية جدا' => 'عالية جداً', 'very high' => 'عالية جداً',
        ];
        $key = mb_strtolower(trim($p));
        return $map[$key] ?? ($p !== '' ? $p : 'عادية');
    }
}
