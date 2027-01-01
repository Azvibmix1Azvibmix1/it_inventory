<?php

if (!class_exists('Setting') && defined('APPROOT') && is_file(APPROOT . '/models/Setting.php')) {
    require_once APPROOT . '/models/Setting.php';
}

class NotificationCenter
{
    private $db;
    private array $settings;

    public function __construct()
    {
        $this->db = new Database();
        $this->settings = (new Setting())->all();
    }

    /**
     * هل يقدر المستخدم الحالي يشوف تنبيهات قسم معين؟
     * الجرس يتبع الصلاحيات: قطع الغيار بـspare_parts.view، وضمان الأجهزة
     * بـassets.view، وتذاكر SLA بـtickets.view — فمسؤول القاعات مثلاً ما
     * توصله تنبيهات قطع غيار أو ضمان. ملخص البريد ($forDigest) يبقى كاملاً
     * لأنه يروح لبريد مهيأ بالإعدادات، لا لجرس مستخدم.
     */
    private function canSeeAlerts(string $permKey, bool $forDigest): bool
    {
        if ($forDigest) {
            return true;
        }
        if (empty($_SESSION['user_id'])) {
            return true;
        }
        return !function_exists('can') || can($permKey);
    }

    /** جلب جميع التنبيهات النشطة داخل النظام حسب الإعدادات وصلاحيات المستخدم */
    public function getActiveAlerts(bool $forDigest = false): array
    {
        // تصعيد البلاغات المتأخرة لمدراء المسؤولين: يشتغل حتى لو
        // الجرس معطّل (البريد والعلامة مستقلان)، والمسح ذري بلا تكرار.
        // كاش الجلسة تحت يحدّ تكراره لكل مستخدم.
        $cacheUidEarly = (int)($_SESSION['user_id'] ?? 0);
        $alertsCached = !$forDigest && $cacheUidEarly > 0
            && session_status() === PHP_SESSION_ACTIVE
            && is_array($_SESSION['_alerts_cache'] ?? null)
            && (int)($_SESSION['_alerts_cache']['uid'] ?? 0) === $cacheUidEarly
            && (time() - (int)($_SESSION['_alerts_cache']['ts'] ?? 0)) < 60;
        if (!$alertsCached) {
            try {
                if (!class_exists('Ticket') && defined('APPROOT')
                    && is_file(APPROOT . '/models/Ticket.php')) {
                    require_once APPROOT . '/models/Ticket.php';
                }
                if (class_exists('Ticket')) {
                    (new Ticket())->escalateDelayedToManagers();
                }
            } catch (Throwable $e) {
            }
        }

        if (($this->settings['notifications_enabled'] ?? '1') !== '1') {
            return [];
        }

        // كاش جلسة قصير لتنبيهات الجرس: حسابها 4 فحوص + اكتشاف مخطط
        // بكل تحميل صفحة ثقيل على الاستضافة المشتركة وقد يقتل الصفحة
        // بعد الترويسة. حالة القراءة تُحسب طازجة تحت، فالكاش للخام بس.
        $cacheUid = (int)($_SESSION['user_id'] ?? 0);
        if (!$forDigest && $cacheUid > 0 && session_status() === PHP_SESSION_ACTIVE) {
            $cached = $_SESSION['_alerts_cache'] ?? null;
            if (is_array($cached)
                && (int)($cached['uid'] ?? 0) === $cacheUid
                && (time() - (int)($cached['ts'] ?? 0)) < 60
                && isset($cached['alerts']) && is_array($cached['alerts'])) {
                return $this->withReadState(array_merge(
                    $cached['alerts'], $this->checkNotificationEvents()));
            }
        }

        $alerts = [];

        if (($this->settings['notify_low_stock'] ?? '1') === '1'
            && $this->canSeeAlerts('spare_parts.view', $forDigest)) {
            $alerts = array_merge($alerts, $this->checkSpareParts($forDigest));
        }

        if (($this->settings['notify_sla'] ?? '1') === '1'
            && $this->canSeeAlerts('tickets.view', $forDigest)) {
            $alerts = array_merge($alerts, $this->checkTicketsSla($forDigest));
        }

        if (!$forDigest && $this->canSeeAlerts('tickets.view', $forDigest)) {
            $alerts = array_merge($alerts, $this->checkManagerEscalations());
            $alerts = array_merge($alerts, $this->checkClosureApprovals());
        }

        if (($this->settings['notify_followup'] ?? '1') === '1'
            && $this->canSeeAlerts('tickets.view', $forDigest)) {
            $alerts = array_merge($alerts, $this->checkTicketsFollowup($forDigest));
        }

        // حجوزاتي المتأثرة بصيانة + إلغاء/نقل من غيري: جرس صاحب
        // الحجز بس، مو ملخص البريد الإداري (فيه أسماء أصحاب حجوزات)
        if (!$forDigest && (int)($_SESSION['user_id'] ?? 0) > 0) {
            $alerts = array_merge($alerts, $this->checkCustodyTransfers());
            $alerts = array_merge($alerts, $this->checkOfficialApprovals());
            $alerts = array_merge($alerts, $this->checkBookingMaintenance());
            $alerts = array_merge($alerts, $this->checkTicketRatings());
            $alerts = array_merge($alerts, $this->checkRepeatFaults());
        }

        if (($this->settings['notify_warranty'] ?? '1') === '1'
            && $this->canSeeAlerts('assets.view', $forDigest)) {
            $days = max(1, (int)($this->settings['warranty_days'] ?? 30));
            $alerts = array_merge($alerts, $this->checkAssetsWarranty($days, $forDigest));
        }

        if (!$forDigest && $cacheUid > 0 && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_alerts_cache'] = ['ts' => time(), 'uid' => $cacheUid, 'alerts' => $alerts];
        }

        // أحداث مركزية مسجلة: تُجلب طازجة دائماً (مو من الكاش)
        // حتى يوصل إسناد/تعليق جديد للجرس بدون انتظار انتهاء الكاش
        if (!$forDigest) {
            $alerts = array_merge($alerts, $this->checkNotificationEvents());
        }
        return $this->withReadState($alerts);
    }

    /** تعليم حالة القراءة والترتيب على تنبيهات خام (طازجة أو من الكاش) */
    private function withReadState(array $alerts): array
    {
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid > 0 && $alerts) {
            $readKeys = $this->getReadKeys($uid);
            foreach ($alerts as &$a) {
                $a['read_key'] = $a['key'] . ':' . $a['level'];
                $a['is_read']  = in_array($a['read_key'], $readKeys, true);
            }
            unset($a);
        } else {
            foreach ($alerts as &$a) {
                $a['read_key'] = $a['key'] . ':' . $a['level'];
                $a['is_read']  = false;
            }
            unset($a);
        }

        // ترتيب التنبيهات: الأخطر (danger) أولاً ثم التحذير (warning)
        usort($alerts, function ($a, $b) {
            $rank = ['danger' => 0, 'warning' => 1, 'info' => 2];
            return ($rank[$a['level']] ?? 9) <=> ($rank[$b['level']] ?? 9);
        });

        return $alerts;
    }

    /**
     * 1) قطع الغيار بتعريفها الموحّد: «قرب تخلص» (0 < qty <= min)
     * تنبيه تحذير، و«خلصت» (qty <= 0) تنبيه خطر لحالها — النافدة
     * ما تنحسب قرب تخلص. الجرس يلتزم بنطاق مواقع المستخدم (نفس
     * صفحة القطع واللوحة، والصلاحية مفلترة بـcanSeeAlerts)،
     * وملخص البريد يبقى شاملاً.
     */
    private function checkSpareParts(bool $forDigest = false): array
    {
        $out = [];
        try {
            if (!class_exists('SparePart') && defined('APPROOT')
                && is_file(APPROOT . '/models/SparePart.php')) {
                require_once APPROOT . '/models/SparePart.php';
            }
            $binds = [];
            $scope = class_exists('SparePart')
                ? SparePart::locationScopeSql($binds, 'sp_bell', $forDigest) : '';
            $attention = class_exists('SparePart')
                ? '(' . SparePart::lowStockSql() . ' OR ' . SparePart::outOfStockSql() . ')'
                : '(COALESCE(quantity, 0) <= COALESCE(min_quantity, 0))';
            $this->db->query("SELECT id, name, part_number, quantity, min_quantity
                              FROM spare_parts
                              WHERE {$attention} {$scope}
                              ORDER BY quantity ASC
                              LIMIT 25");
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];

            foreach ($rows as $p) {
                $qty = (int)($p->quantity ?? 0);
                $min = (int)($p->min_quantity ?? 0);
                $isOut = class_exists('SparePart')
                    ? SparePart::isOutOfStock($qty) : ($qty <= 0);

                $out[] = [
                    'key'      => 'part_' . $p->id,
                    'category' => 'قطع الغيار',
                    'level'    => $isOut ? 'danger' : 'warning',
                    'icon'     => $isOut ? 'bi-x-octagon-fill' : 'bi-exclamation-triangle-fill',
                    'title'    => $isOut ? 'نفدت قطعة غيار: ' . $p->name : 'قطعة أوشكت على النفاد: ' . $p->name,
                    'message'  => $isOut
                        ? "الكمية الحالية 0 (والحد الأدنى {$min})"
                        : "المتوفر {$qty} فقط (والحد الأدنى {$min})",
                    'url'      => url('spareparts/index', ['status' => '']) . ($isOut ? 'out' : 'low'),
                ];
            }
        } catch (Throwable $e) {}
        return $out;
    }

    /** أعمدة جدول من قائمة بيضاء (لفحص مخطط نطاق المواقع)، [] عند غيابه */
    private function scopeTableColumns(string $table): array
    {
        if (!in_array($table, ['assets', 'labs', 'classrooms'], true)) {
            return [];
        }
        try {
            $this->db->query("SHOW COLUMNS FROM `{$table}`");
            return array_map(
                fn($c) => is_object($c) ? (string)$c->Field : (string)($c['Field'] ?? ''),
                $this->db->resultSet() ?: []
            );
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * نطاق رؤية بلاغات SLA بالجرس، بنفس قواعد قائمة البلاغات:
     * عزل القسم (قاعات/معامل) دائماً، ثم نطاق المواقع:
     * null = الكل | [] = بلاغاتي بس (منشئ/طالب/مسند، + بلاغات باركود
     * غير مسندة لمن يعالج البلاغات) | [ids] = بلاغات أجهزة/أماكن
     * (معمل/قاعة) تلك المواقع بالمعرّف + بلاغاتي. بدون مطابقة أسماء،
     * وغياب دوال النطاق يقفل ولا يفتح. ملخص البريد شامل كالعادة.
     */
    private function ticketBellScopeSql(array $cols, bool $hasTicketPlaces, array &$binds, bool $forDigest): string
    {
        if ($forDigest) {
            return '';
        }

        $departmentScope = function_exists('departmentTicketScopeSql')
            ? departmentTicketScopeSql('t', $binds, 'dept_notify', [
                'ticket_places' => $hasTicketPlaces,
                'lab_id' => in_array('lab_id', $cols, true),
                'classroom_id' => in_array('classroom_id', $cols, true),
                'team' => in_array('team', $cols, true),
                'source' => in_array('source', $cols, true),
                'reporter' => in_array('reporter_email', $cols, true)
                    && in_array('reporter_phone', $cols, true),
                'beneficiary_id' => in_array('beneficiary_id', $cols, true),
                'owner_columns' => array_values(array_intersect(
                    ['created_by', 'user_id', 'requested_for_user_id', 'assigned_to'], $cols
                )),
            ]) : '';

        if (!function_exists('getAllowedLocationIds')) {
            return $departmentScope . ' AND 1=0 ';
        }
        $allowedLocs = getAllowedLocationIds();
        if ($allowedLocs === null) {
            return $departmentScope;
        }

        $uid = (int)($_SESSION['user_id'] ?? 0);
        $ownCols = array_values(array_intersect(
            ['created_by', 'user_id', 'requested_for_user_id', 'assigned_to'], $cols
        ));
        if ($uid <= 0 || $ownCols === []) {
            $ownExpr = '1=0';
        } else {
            $ownParts = [];
            foreach ($ownCols as $i => $col) {
                $key = ':sla_own' . $i;
                $binds[$key] = $uid;
                $ownParts[] = "t.`{$col}` = {$key}";
            }
            $ownExpr = '(' . implode(' OR ', $ownParts) . ')';
        }

        $cleanLocs = array_values(array_unique(array_filter(
            array_map('intval', (array)$allowedLocs), fn($v) => $v > 0
        )));

        if ($cleanLocs === []) {
            // نطاق شخصي: بلاغاتي بس، + بركة باركود القاعات غير المسندة
            // لمن يعالج البلاغات (نفس قائمة البلاغات، والعزل فوقها)
            $qrPool = (in_array('assigned_to', $cols, true)
                && in_array('reporter_email', $cols, true)
                && function_exists('can') && can('tickets.edit'))
                ? " OR (t.assigned_to IS NULL AND t.reporter_email IS NOT NULL AND t.reporter_email <> '')"
                : '';
            return $departmentScope . " AND ({$ownExpr}{$qrPool}) ";
        }

        $inList = function (string $tag) use (&$binds, $cleanLocs): string {
            $holders = [];
            foreach ($cleanLocs as $i => $lid) {
                $key = ':sla_' . $tag . $i;
                $holders[] = $key;
                $binds[$key] = $lid;
            }
            return implode(',', $holders);
        };

        $conds = [$ownExpr];
        if (in_array('location_id', $cols, true)) {
            $conds[] = 't.location_id IN (' . $inList('tloc') . ')';
        }
        if (in_array('asset_id', $cols, true)
            && in_array('location_id', $this->scopeTableColumns('assets'), true)) {
            $conds[] = 'EXISTS (SELECT 1 FROM assets sla_a WHERE sla_a.id = t.asset_id'
                . ' AND sla_a.location_id IN (' . $inList('aloc') . '))';
        }
        foreach ([['lab', 'labs', 'lab_id'], ['classroom', 'classrooms', 'classroom_id'], ['warehouse', 'classrooms', ''], ['office', 'classrooms', '']] as [$type, $table, $legacyCol]) {
            if (!in_array('location_id', $this->scopeTableColumns($table), true)) {
                continue;
            }
            if ($hasTicketPlaces) {
                $typeKey = ':sla_place_' . $type;
                $binds[$typeKey] = $type;
                $conds[] = "EXISTS (SELECT 1 FROM ticket_places sla_tp_{$type}"
                    . " JOIN {$table} sla_pl_{$type} ON sla_pl_{$type}.id = sla_tp_{$type}.place_id"
                    . " WHERE sla_tp_{$type}.ticket_id = t.id"
                    . " AND sla_tp_{$type}.place_type = {$typeKey}"
                    . " AND sla_pl_{$type}.location_id IN (" . $inList('pl' . $type) . '))';
            }
            if (in_array($legacyCol, $cols, true)) {
                $conds[] = "EXISTS (SELECT 1 FROM {$table} sla_lg_{$type}"
                    . " WHERE sla_lg_{$type}.id = t.`{$legacyCol}`"
                    . " AND sla_lg_{$type}.location_id IN (" . $inList('lg' . $type) . '))';
            }
        }

        return $departmentScope . ' AND (' . implode(' OR ', $conds) . ') ';
    }

    /**
     * 2) فحص التذاكر المفتوحة التي اقتربت أو تجاوزت وقت SLA،
     * ضمن نطاق رؤية المستخدم (قسم/مواقع/شخصي) — لا عناوين بلاغات
     * خارج نطاقه. ملخص البريد ($forDigest) شامل.
     */
    private function checkTicketsSla(bool $forDigest = false): array
    {
        $out = [];
        try {
            // اكتشاف اسم عمود العنوان تلقائياً (مخطط الجدول نادراً يتغير:
            // كاش جلسة ساعة بدل SHOW COLUMNS بكل تحميل صفحة)
            $cols = null;
            if (session_status() === PHP_SESSION_ACTIVE) {
                // v2: كاش أقدم قد يخلو من أعمدة التعليق (on_hold_*) فيُتجاهل
                $schemaCache = $_SESSION['_tickets_schema_cache_v2'] ?? null;
                if (is_array($schemaCache)
                    && (time() - (int)($schemaCache['ts'] ?? 0)) < 3600
                    && isset($schemaCache['cols']) && is_array($schemaCache['cols'])) {
                    $cols = $schemaCache['cols'];
                }
            }
            if ($cols === null) {
                $this->db->query("SHOW COLUMNS FROM `tickets`");
                $cols = array_map(fn($c) => is_object($c) ? $c->Field : $c['Field'], $this->db->resultSet() ?: []);
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['_tickets_schema_cache_v2'] = ['ts' => time(), 'cols' => $cols];
                }
            }
            $titleCol = in_array('subject', $cols, true) ? 'subject' : (in_array('title', $cols, true) ? 'title' : 'id');
            $hasPrio  = in_array('priority', $cols, true);

            // أضيق حد تحذير بين كل قسم×أولوية لجلب المرشحين، ثم
            // يُحسب الحد لكل بلاغ حسب قسمه وأولويته
            $allSla = [];
            foreach (['classrooms', 'computer_labs', 'copiers', 'science_labs', 'maintenance', null] as $dept) {
                foreach (['Critical', 'High', 'Medium', 'Low'] as $prio) {
                    $allSla[] = function_exists('slaHoursForTicket')
                        ? slaHoursForTicket($dept, $prio, $this->settings) : 24;
                }
            }
            // بالثواني: حد ساعة واحدة تحذيره عند 45 دقيقة، لا ساعة كاملة
            $warnThresholdSeconds = max(1, (int)floor(min($allSla) * 3600 * 0.75));

            $selectPrio = $hasPrio ? "t.priority" : "'normal' AS priority";
            $binds = [];
            $hasTicketPlaces = false;
            try {
                $this->db->query("SHOW TABLES LIKE 'ticket_places'");
                $hasTicketPlaces = (bool)$this->db->single();
            } catch (Throwable $e) {
                $hasTicketPlaces = false;
            }
            // نطاق الرؤية كاملاً: قسم + مواقع/شخصي (لا تسريب عناوين)
            $scopeSql = $this->ticketBellScopeSql($cols, $hasTicketPlaces, $binds, $forDigest);
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            // «مفتوح» الموحّد: يشمل المصعّد، ويستبعد المحلول/المقفل بصيغهما
            $openSql = class_exists('Ticket')
                ? Ticket::openStatusSql()
                : "LOWER(COALESCE(t.status, '')) NOT IN ('closed', 'resolved')";
            $hasTeam = in_array('team', $cols, true);
            $hasHold = in_array('on_hold_since', $cols, true)
                && in_array('on_hold_seconds', $cols, true);
            $selectTeam = $hasTeam ? 't.team' : "'' AS team";
            $selectHold = $hasHold ? 't.on_hold_since, t.on_hold_seconds,' : '';
            $holdSql = class_exists('Ticket')
                ? Ticket::holdSecondsSql('t', 'NOW()', $hasHold) : '0';
            $notOnHold = class_exists('Ticket')
                ? "LOWER(TRIM(COALESCE(t.status, ''))) NOT IN ("
                    . implode(', ', array_map(
                        fn($v) => "'" . str_replace("'", "''", mb_strtolower(trim($v))) . "'",
                        Ticket::statusVariants('On Hold'))) . ')'
                : '1=1';
            // العمر الفعّال بدون زمن التعليق، والمعلّق برا الجرس أصلاً
            $this->db->query("SELECT t.id, t.`{$titleCol}` AS subj, t.status, {$selectPrio}, {$selectTeam}, t.created_at,
                                     {$selectHold}
                                     (TIMESTAMPDIFF(SECOND, t.created_at, NOW()) - {$holdSql}) AS elapsed_seconds
                              FROM tickets t
                              WHERE {$openSql}
                                AND {$notOnHold}
                                AND (TIMESTAMPDIFF(SECOND, t.created_at, NOW()) - {$holdSql}) >= :warn_s
                                {$scopeSql}
                              ORDER BY elapsed_seconds DESC
                              LIMIT 100");
            $binds[':warn_s'] = $warnThresholdSeconds;
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];

            foreach ($rows as $t) {
                $elapsedSeconds = (int)($t->elapsed_seconds ?? 0);
                $elapsed  = (int)floor($elapsedSeconds / 3600);
                $slaHours = function_exists('slaHoursForTicket')
                    ? slaHoursForTicket((string)($t->team ?? ''), (string)($t->priority ?? ''), $this->settings)
                    : max(1, (int)($this->settings['sla_hours'] ?? 24));
                if ($elapsedSeconds < (int)floor($slaHours * 3600 * 0.75)) {
                    continue;
                }
                $exceeded = ($elapsedSeconds >= $slaHours * 3600);

                $out[] = [
                    'key'      => 'ticket_' . $t->id,
                    'category' => 'بلاغات SLA',
                    'level'    => $exceeded ? 'danger' : 'warning',
                    'icon'     => 'bi-alarm-fill',
                    'title'    => ($exceeded ? 'بلاغ تجاوز الوقت المستهدف: #' : 'أوشك وقت SLA على الانتهاء: بلاغ #') . $t->id,
                    'message'  => renamedTicketSubject((string)($t->subj ?? '')) . " — مرّت {$elapsed} ساعة (والحد الأقصى {$slaHours} ساعة)",
                    'url'      => url('tickets/show', ['id' => '']) . (int)$t->id,
                ];
            }
            $out = array_slice($out, 0, 25);
        } catch (Throwable $e) {}
        return $out;
    }

    /** بلاغات متأخرة تصعّدت لي كمدير مباشر (جرس المدير بس) */
    private function checkManagerEscalations(): array
    {
        $out = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return $out;
        }
        try {
            $this->db->query("SHOW COLUMNS FROM `tickets` LIKE 'manager_escalated_to'");
            if (!$this->db->single()) {
                return $out;
            }
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            $openSql = class_exists('Ticket')
                ? Ticket::openStatusSql()
                : "LOWER(COALESCE(t.status, '')) NOT IN ('closed', 'resolved')";
            $this->db->query("SELECT t.id, t.subject, au.name AS assignee_name
                              FROM tickets t
                              LEFT JOIN users au ON au.id = t.assigned_to
                              WHERE t.manager_escalated_to = :uid AND {$openSql}
                              ORDER BY t.manager_escalated_at DESC
                              LIMIT 25");
            $this->db->bind(':uid', $uid);
            foreach (($this->db->resultSet() ?: []) as $t) {
                $out[] = [
                    'key'      => 'ticket_mgr_esc_' . $t->id,
                    'category' => function_exists('t') ? t('tickets_manager_escalated_category') : 'الإحالة إلى المدير المباشر',
                    'level'    => 'danger',
                    'icon'     => 'bi-arrow-up-right-circle-fill',
                    'title'    => function_exists('t')
                        ? t('tickets_manager_escalated_alert_title', ['id' => (int)$t->id])
                        : 'بلاغ متأخر أُحيل إليك: #' . (int)$t->id,
                    'message'  => function_exists('t')
                        ? t('tickets_manager_escalated_alert_message', [
                            'subject' => renamedTicketSubject((string)($t->subject ?? '')),
                            'assignee' => (string)($t->assignee_name ?? ''),
                        ])
                        : renamedTicketSubject((string)($t->subject ?? '')),
                    'url'      => url('tickets/show', ['id' => '']) . (int)$t->id,
                ];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /** بلاغات عاجلة بانتظار اعتماد إغلاقي كمدير مباشر. */
    private function checkClosureApprovals(): array
    {
        $out = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) return $out;
        if (function_exists('can') && !can('tickets.close_approve')) return $out;
        try {
            $this->db->query("SHOW COLUMNS FROM `tickets` LIKE 'closure_approval_manager_id'");
            if (!$this->db->single()) return $out;
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            $openSql = class_exists('Ticket')
                ? Ticket::openStatusSql()
                : "LOWER(COALESCE(t.status, '')) NOT IN ('closed', 'resolved')";
            $this->db->query("SELECT t.id, t.subject, au.name AS assignee_name
                              FROM tickets t
                              LEFT JOIN users au ON au.id = t.assigned_to
                              WHERE t.closure_approval_manager_id = :uid AND {$openSql}
                              ORDER BY t.closure_requested_at DESC
                              LIMIT 25");
            $this->db->bind(':uid', $uid);
            foreach (($this->db->resultSet() ?: []) as $t) {
                $out[] = [
                    'key' => 'ticket_closure_approval_' . $t->id,
                    'category' => function_exists('t') ? t('tickets_closure_category') : 'اعتماد إغلاق البلاغات',
                    'level' => 'warning',
                    'icon' => 'bi-patch-check-fill',
                    'title' => function_exists('t')
                        ? t('tickets_closure_alert_title', ['id' => (int)$t->id])
                        : 'بلاغ عاجل بانتظار اعتماد الإغلاق: #' . (int)$t->id,
                    'message' => function_exists('t')
                        ? t('tickets_closure_alert_message', [
                            'subject' => renamedTicketSubject((string)($t->subject ?? '')),
                            'assignee' => (string)($t->assignee_name ?? ''),
                        ])
                        : renamedTicketSubject((string)($t->subject ?? '')),
                    'url' => url('tickets/show', ['id' => '']) . (int)$t->id,
                ];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /** طلبات نقل عهدة بانتظار اعتمادي كمدير مباشر لصاحب العهدة. */
    private function checkCustodyTransfers(): array
    {
        $out = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) return $out;
        try {
            $this->db->query("SHOW TABLES LIKE 'custody_transfers'");
            if (!$this->db->single()) return $out;
            $this->db->query("SELECT ct.id, ct.asset_id, a.asset_tag, a.brand, a.model,
                                     fu.name AS from_name, tu.name AS to_name
                              FROM custody_transfers ct
                              JOIN assets a ON a.id = ct.asset_id
                              LEFT JOIN users fu ON fu.id = ct.from_user_id
                              LEFT JOIN users tu ON tu.id = ct.to_user_id
                              WHERE ct.status = 'pending' AND ct.manager_id = :uid
                              ORDER BY ct.created_at ASC
                              LIMIT 25");
            $this->db->bind(':uid', $uid);
            foreach (($this->db->resultSet() ?: []) as $row) {
                $assetName = trim((string)($row->brand ?? '') . ' ' . (string)($row->model ?? ''));
                if ($assetName === '') $assetName = (string)($row->asset_tag ?? '');
                $out[] = [
                    'key' => 'custody_transfer_' . $row->id,
                    'category' => function_exists('t') ? t('custody_category') : 'اعتماد نقل العهدة',
                    'level' => 'warning',
                    'icon' => 'bi-arrow-left-right',
                    'title' => function_exists('t')
                        ? t('custody_alert_title', ['asset' => $assetName])
                        : 'نقل عهدة بانتظار اعتمادك: ' . $assetName,
                    'message' => function_exists('t')
                        ? t('custody_alert_message', [
                            'from' => (string)($row->from_name ?? ''),
                            'to' => trim((string)($row->to_name ?? '')) !== ''
                                ? (string)$row->to_name
                                : (function_exists('t') ? t('custody_clear') : 'إخلاء العهدة'),
                        ])
                        : (string)($row->from_name ?? ''),
                    'url' => url('dashboard/my-day'),
                ];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /** طلبات اعتماد إدارة على تقارير رسمية: للمسؤول المطلوب، وحسمها لصاحب التقرير. */
    private function checkOfficialApprovals(): array
    {
        $out = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) return $out;
        try {
            $this->db->query("SHOW TABLES LIKE 'official_reports'");
            if (!$this->db->single()) return $out;
            // مطابقة معرّف المسؤول داخل JSON بحدود واضحة حتى لا يطابق 1 مع 12
            $this->db->query("SELECT r.id, r.subject, r.created_by, r.form_data,
                                     cu.name AS creator_name
                              FROM official_reports r
                              LEFT JOIN users cu ON cu.id = r.created_by
                              WHERE r.form_data LIKE :pending
                                AND (r.form_data LIKE :approver_comma
                                     OR r.form_data LIKE :approver_end)
                              ORDER BY r.id DESC
                              LIMIT 25");
            $this->db->bind(':pending', '%"signature_admin_status":"pending"%');
            $this->db->bind(':approver_comma', '%"signature_admin_user_id":' . $uid . ',%');
            $this->db->bind(':approver_end', '%"signature_admin_user_id":' . $uid . '}%');
            foreach (($this->db->resultSet() ?: []) as $row) {
                $pendingForm = json_decode((string)($row->form_data ?? ''), true);
                $pendingForm = is_array($pendingForm) ? $pendingForm : [];
                if ((int)($pendingForm['signature_admin_user_id'] ?? 0) !== $uid
                    || ($pendingForm['signature_admin_status'] ?? '') !== 'pending') {
                    continue;
                }
                $out[] = [
                    // وقت الطلب بالمفتاح: طلب جديد بعد قراءة الأول يظهر من جديد
                    'key' => 'official_approval_' . $row->id . '_'
                        . md5((string)($pendingForm['signature_admin_requested_at'] ?? '')),
                    'category' => function_exists('t') ? t('signature_approval_bell_category') : 'اعتماد تقارير رسمية',
                    'level' => 'warning',
                    'icon' => 'bi-patch-check-fill',
                    'title' => function_exists('t')
                        ? t('signature_approval_bell_title', ['subject' => (string)($row->subject ?? '')])
                        : 'تقرير بانتظار اعتمادك: ' . (string)($row->subject ?? ''),
                    'message' => function_exists('t')
                        ? t('signature_approval_bell_message', ['creator' => (string)($row->creator_name ?? '')])
                        : (string)($row->creator_name ?? ''),
                    'url' => url('reports/official_form', ['id' => (int)$row->id]),
                ];
            }
            // حسم الاعتماد يصل صاحب التقرير: مفتاح القراءة يشمل وقت
            // الحسم حتى يظهر من جديد عند كل قرار
            $this->db->query("SELECT r.id, r.subject, r.form_data
                              FROM official_reports r
                              WHERE r.created_by = :uid
                                AND (r.form_data LIKE :approved
                                     OR r.form_data LIKE :rejected)
                              ORDER BY r.id DESC
                              LIMIT 25");
            $this->db->bind(':uid', $uid);
            $this->db->bind(':approved', '%"signature_admin_status":"approved"%');
            $this->db->bind(':rejected', '%"signature_admin_status":"rejected"%');
            foreach (($this->db->resultSet() ?: []) as $row) {
                $formData = json_decode((string)($row->form_data ?? ''), true);
                $formData = is_array($formData) ? $formData : [];
                if ((int)($formData['signature_admin_user_id'] ?? 0) === $uid) {
                    continue; // حسمته بنفسي، لا تنبيه لي
                }
                $rejected = ($formData['signature_admin_status'] ?? '') === 'rejected';
                $decidedAt = (string)($formData['signature_admin_decided_at'] ?? '');
                $out[] = [
                    'key' => 'official_approval_decided_' . $row->id . '_' . md5($decidedAt),
                    'category' => function_exists('t') ? t('signature_approval_bell_category') : 'اعتماد تقارير رسمية',
                    'level' => $rejected ? 'danger' : 'success',
                    'icon' => $rejected ? 'bi-x-octagon-fill' : 'bi-patch-check-fill',
                    'title' => function_exists('t')
                        ? t($rejected ? 'signature_approval_bell_rejected_title' : 'signature_approval_bell_approved_title',
                            ['subject' => (string)($row->subject ?? '')])
                        : (string)($row->subject ?? ''),
                    'message' => function_exists('t')
                        ? t('signature_approval_bell_decided_message',
                            ['name' => (string)($formData['signature_admin_name'] ?? '')])
                        : (string)($formData['signature_admin_name'] ?? ''),
                    'url' => url('reports/official_form', ['id' => (int)$row->id]),
                ];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    /**
     * 3) بلاغات مفتوحة ما تحدثت من أيام (تنبيه متابعة المسؤول).
     * تنبيهات محسوبة من الحالة مثل SLA: ما تنشأ صفوف جديدة كل تحميل،
     * والمفتاح ثابت لكل بلاغ فحالة القراءة ما تتكرر. النطاق والصلة
     * (قسم/مواقع/مسند لي/مدير) داخل Ticket::getFollowupTickets.
     * إذا مضى ضعف المدة يصير التنبيه danger ويظهر غير مقروء من جديد
     * لأن مفتاح القراءة يشمل المستوى.
     */
    private function checkTicketsFollowup(bool $forDigest = false): array
    {
        $out = [];
        try {
            if (!class_exists('Ticket') && defined('APPROOT')
                && is_file(APPROOT . '/models/Ticket.php')) {
                require_once APPROOT . '/models/Ticket.php';
            }
            if (!class_exists('Ticket')) {
                return [];
            }
            $days = function_exists('followupAlertDays')
                ? followupAlertDays($this->settings) : 3;
            $rows = (new Ticket())->getFollowupTickets(25, $forDigest);
            foreach ((array)$rows as $t) {
                $stale = max($days, (int)($t->days_stale ?? $days));
                $out[] = [
                    'key'      => 'ticket_followup_' . $t->id,
                    'category' => function_exists('t') ? t('tickets_followup_title') : 'بلاغات تحتاج إلى متابعة',
                    'level'    => $stale >= $days * 2 ? 'danger' : 'warning',
                    'icon'     => 'bi-hourglass-split',
                    'title'    => (function_exists('t')
                        ? t('tickets_followup_alert_title', ['id' => (int)$t->id])
                        : 'يحتاج متابعة: بلاغ #' . (int)$t->id),
                    'message'  => renamedTicketSubject(trim((string)($t->subject ?? ''))) . ' — '
                        . (function_exists('t')
                            ? t('tickets_followup_alert_message', ['days' => $stale])
                            : "لم يتم تحديثه منذ {$stale} يوم"),
                    'url'      => url('tickets/show', ['id' => '']) . (int)$t->id,
                ];
            }
        } catch (Throwable $e) {}
        return $out;
    }

    /**
     * 4) فحص الأجهزة التي انتهى ضمانها أو سينتهي خلال X يوم،
     * ضمن نطاق أصول المستخدم نفسه (rbacAssetScopeSql: الكل |
     * مواقع محددة + عهدته | عهدته بس) — لا أجهزة خارج نطاقه.
     * ملخص البريد ($forDigest) شامل، وغياب دالة النطاق يقفل.
     */
    private function checkAssetsWarranty(int $days, bool $forDigest = false): array
    {
        $out = [];
        try {
            $binds = [':days' => $days];
            $scopeSql = $forDigest
                ? ''
                : (function_exists('rbacAssetScopeSql')
                    ? rbacAssetScopeSql('a', $binds, 'warr_bell')
                    : ' AND 1=0 ');
            $this->db->query("SELECT a.id, a.asset_tag, a.brand, a.model, a.type, a.warranty_expiry,
                                     DATEDIFF(a.warranty_expiry, CURDATE()) AS days_left
                              FROM assets a
                              WHERE a.warranty_expiry IS NOT NULL
                                AND a.warranty_expiry != ''
                                AND LOWER(COALESCE(a.status, '')) NOT IN ('retired', 'مكهن', 'inactive', 'disposed', 'مستبعد')
                                AND DATEDIFF(a.warranty_expiry, CURDATE()) BETWEEN -30 AND :days
                                {$scopeSql}
                              ORDER BY a.warranty_expiry ASC
                              LIMIT 25");
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            $rows = $this->db->resultSet() ?: [];

            foreach ($rows as $a) {
                $left      = (int)($a->days_left ?? 0);
                $isExpired = ($left < 0);
                $name      = trim(($a->brand ?? '') . ' ' . ($a->model ?? '')) ?: ($a->type ?? 'جهاز');
                $tag       = !empty($a->asset_tag) ? " [{$a->asset_tag}]" : '';

                $out[] = [
                    'key'      => 'asset_w_' . $a->id,
                    'category' => 'ضمان الأجهزة',
                    'level'    => $isExpired ? 'danger' : 'warning',
                    'icon'     => 'bi-shield-exclamation',
                    'title'    => ($isExpired ? 'ضمان منتهٍ: ' : 'ضمان أوشك على الانتهاء: ') . $name . $tag,
                    'message'  => $isExpired
                        ? "انتهى الضمان بتاريخ {$a->warranty_expiry}"
                        : "المتبقي {$left} يوم (وينتهي {$a->warranty_expiry})",
                    'url'      => url('assets/show', ['id' => '']) . (int)$a->id,
                ];
            }
        } catch (Throwable $e) {}
        return $out;
    }


    /** أعطال متكررة للمدير ومسؤول القسم المختص فقط. */
    private function checkRepeatFaults(): array
    {
        $out = [];
        try {
            if (!class_exists('RepeatFault') && defined('APPROOT')
                && is_file(APPROOT . '/models/RepeatFault.php')) {
                require_once APPROOT . '/models/RepeatFault.php';
            }
            if (!class_exists('RepeatFault')) return [];
            $model = new RepeatFault();
            foreach ($model->groupsForCurrentUser(false, 25) as $g) {
                $out[] = [
                    'key' => 'repeat_fault_' . str_replace(':', '_', $g['key']),
                    'category' => function_exists('t') ? t('repeat_fault_title') : 'عطل متكرر',
                    'level' => 'warning',
                    'icon' => 'bi-arrow-repeat',
                    'title' => function_exists('t')
                        ? t('repeat_fault_alert_title', ['name' => $g['name']])
                        : 'عطل متكرر: ' . $g['name'],
                    'message' => function_exists('t')
                        ? t('repeat_fault_alert_message', ['count' => (int)$g['ticket_count'], 'days' => (int)$g['window_days']])
                        : (int)$g['ticket_count'] . ' بلاغات خلال ' . (int)$g['window_days'] . ' يوماً',
                    'url' => url('reports/repeat_faults'),
                ];
            }
        } catch (Throwable $e) {}
        return $out;
    }

    /**
     * حجوزات المستخدم المتأثرة ببلاغ صيانة مفتوح على مكانها،
     * وإشعارات إلغاء/نقل حجز له من غيره. المفتاح ثابت لكل حجز
     * فحالة القراءة ما تتكرر، وبدون عنوان البلاغ أو تفاصيله.
     */
    private function checkBookingMaintenance(): array
    {
        $out = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return $out;
        }
        try {
            if (!class_exists('BookingMaintenance') && defined('APPROOT')
                && is_file(APPROOT . '/models/BookingMaintenance.php')) {
                require_once APPROOT . '/models/BookingMaintenance.php';
            }
            if (!class_exists('BookingMaintenance')) {
                return $out;
            }
            $model = new BookingMaintenance();
            foreach ($model->affectedForUser($uid, 10) as $b) {
                $place = trim(implode(' - ', array_filter([
                    trim((string)($b->campus ?? '')),
                    trim((string)($b->building ?? '')),
                    trim((string)($b->place_name ?? '')),
                ], fn($v) => $v !== '')));
                $out[] = [
                    'key'      => 'booking_maint_' . (int)$b->id . '_' . (int)($b->first_ticket_id ?? 0),
                    'category' => function_exists('t') ? t('bookings_maint_category') : 'صيانة في المكان المطلوب',
                    'level'    => 'warning',
                    'icon'     => 'bi-tools',
                    'title'    => function_exists('t')
                        ? t('bookings_maint_alert_title', ['place' => $place])
                        : 'صيانة في المكان المطلوب: ' . $place,
                    'message'  => function_exists('t')
                        ? t('bookings_maint_alert_message', [
                            'title' => (string)($b->title ?? ''),
                            'date' => (string)($b->booking_date ?? ''),
                            'from' => substr((string)($b->start_time ?? ''), 0, 5),
                            'to' => substr((string)($b->end_time ?? ''), 0, 5),
                            'count' => (int)($b->ticket_count ?? 1),
                        ])
                        : (string)($b->title ?? ''),
                    'url'      => url('bookings/index', ['mine' => 1]) . '#booking-maintenance-' . (int)$b->id,
                ];
            }
            foreach ($model->noticesForUser($uid, 10) as $b) {
                $kind = (string)($b->kind ?? '');
                if ($kind === 'waitlist_available') {
                    $snapshot = json_decode((string)($b->alert_snapshot ?? ''), true);
                    if (is_array($snapshot)) {
                        foreach (['title', 'campus', 'building', 'place_name',
                                  'booking_date', 'start_time', 'end_time'] as $field) {
                            if (trim((string)($b->$field ?? '')) === ''
                                && isset($snapshot[$field])) {
                                $b->$field = $snapshot[$field];
                            }
                        }
                    }
                }
                $place = trim(implode(' - ', array_filter([
                    trim((string)($b->campus ?? '')),
                    trim((string)($b->building ?? '')),
                    trim((string)($b->place_name ?? '')),
                ], fn($v) => $v !== '')));
                $out[] = [
                    'key'      => 'booking_' . $kind . '_' . (int)($b->alert_id ?? 0),
                    'category' => function_exists('t')
                        ? t(in_array($kind, ['approval_requested', 'approved', 'rejected', 'direct_approved'], true)
                            ? 'alert_cat_booking_approval'
                            : ($kind === 'waitlist_available'
                                ? 'bookings_waitlist_category'
                                : (in_array($kind, ['reminder_day', 'reminder_hour'], true)
                                    ? 'bookings_reminder_category' : 'bookings_maint_category')))
                        : 'طلبات الاستخدام',
                    'level'    => in_array($kind, ['cancelled', 'rejected'], true) ? 'danger'
                        : (in_array($kind, ['reminder_hour', 'waitlist_available', 'approval_requested'], true)
                            ? 'warning' : 'info'),
                    'icon'     => in_array($kind, ['cancelled', 'rejected'], true) ? 'bi-calendar-x'
                        : ($kind === 'updated' ? 'bi-pencil-square'
                            : ($kind === 'approval_requested' ? 'bi-hourglass-split'
                                : ($kind === 'waitlist_available' ? 'bi-hourglass-split'
                                    : (in_array($kind, ['reminder_day', 'reminder_hour'], true)
                                        ? 'bi-alarm' : 'bi-calendar-check')))),
                    'title'    => function_exists('t')
                        ? t(match ($kind) {
                                'cancelled' => 'bookings_cancelled_alert_title',
                                'updated' => 'bookings_updated_alert_title',
                                'reminder_day' => 'bookings_reminder_day_alert_title',
                                'reminder_hour' => 'bookings_reminder_hour_alert_title',
                                'waitlist_available' => 'bookings_waitlist_alert_title',
                                'approval_requested' => 'alert_booking_approval_requested_title',
                                'approved' => 'alert_booking_approved_title',
                                'direct_approved' => 'alert_booking_direct_approved_title',
                                'rejected' => 'alert_booking_rejected_title',
                                default => 'bookings_moved_alert_title',
                            }, ['place' => $place])
                        : $place,
                    'message'  => function_exists('t')
                        ? (in_array($kind, ['approval_requested', 'approved', 'rejected', 'direct_approved'], true)
                            ? t('alert_booking_' . $kind . '_msg', [
                                'title' => (string)($b->title ?? ''),
                                'place' => $place,
                                'date' => (string)($b->booking_date ?? ''),
                                'start' => substr((string)($b->start_time ?? ''), 0, 5),
                                'end' => substr((string)($b->end_time ?? ''), 0, 5),
                                'reason' => (string)($b->approval_reason ?? ''),
                            ])
                            : t($kind === 'waitlist_available'
                            ? 'bookings_waitlist_alert_message'
                            : (in_array($kind, ['reminder_day', 'reminder_hour'], true)
                                ? 'bookings_reminder_alert_message'
                                : 'bookings_maint_alert_message'), [
                            'title' => (string)($b->title ?? ''),
                            'date' => (string)($b->booking_date ?? ''),
                            'from' => substr((string)($b->start_time ?? ''), 0, 5),
                            'to' => substr((string)($b->end_time ?? ''), 0, 5),
                            'count' => 0,
                        ]))
                        : (string)($b->title ?? ''),
                    'url'      => $kind === 'approval_requested'
                        ? url('bookings/index', ['quick' => 'pending'])
                        : url('bookings/index', ['mine' => 1])
                            . ($kind === 'waitlist_available' ? '#booking-waitlist' : ''),
                ];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    // ---------------- أحداث تنبيه مركزية مسجلة ----------------

    /** إنشاء جدول أحداث التنبيه إن لم يوجد */
    public function ensureEventsTable(): void
    {
        static $done = false;
        if ($done) return;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `notification_events` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `event_type` VARCHAR(60) NOT NULL,
                `ticket_id` INT UNSIGNED NULL,
                `recipient_id` INT UNSIGNED NULL,
                `recipient_email` VARCHAR(190) NOT NULL DEFAULT '',
                `category` VARCHAR(80) NOT NULL DEFAULT '',
                `level` VARCHAR(20) NOT NULL DEFAULT 'info',
                `title` VARCHAR(255) NOT NULL DEFAULT '',
                `message` TEXT NULL,
                `url` VARCHAR(255) NOT NULL DEFAULT '',
                `show_in_bell` TINYINT(1) NOT NULL DEFAULT 1,
                `dedupe_key` VARCHAR(190) NOT NULL,
                `email_status` VARCHAR(20) NOT NULL DEFAULT 'pending',
                `email_sent_at` DATETIME NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_notification_dedupe` (`dedupe_key`),
                KEY `idx_notification_recipient` (`recipient_id`, `created_at`),
                KEY `idx_notification_ticket` (`ticket_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            // ما نعلّم done إلا بعد نجاح الإنشاء، ففشل عابر
            // يعاد بمحاولة تالية بدل كسر الجرس لبقية الطلب/الجلسة
            if ($this->db->execute()) {
                // حالة إشعار الجوال بنفس سجل الحدث (قواعد قديمة)
                foreach ([
                    'push_status' => "VARCHAR(20) NOT NULL DEFAULT 'not_sent'",
                    'push_sent_at' => 'DATETIME NULL',
                ] as $col => $def) {
                    try {
                        $this->db->query("SHOW COLUMNS FROM `notification_events` LIKE '{$col}'");
                        if (!$this->db->single()) {
                            $this->db->query(
                                "ALTER TABLE `notification_events` ADD COLUMN `{$col}` {$def}");
                            $this->db->execute();
                        }
                    } catch (Throwable $e) {
                    }
                }
                $done = true;
            }
        } catch (Throwable $e) {
            error_log('[NotificationCenter::ensureEventsTable] ' . $e->getMessage());
        }
    }

    /**
     * الدالة المركزية الوحيدة لتنبيه حدث بلاغ: تسجل الحدث مرة
     * واحدة لكل dedupe_key (تكرار نفس المفتاح = لا تسجيل ولا
     * بريد ثانٍ)، وترسل بريداً واحداً إن طُلب ووجد بريد صالح،
     * وتسجل حالة البريد (sent/failed/no_email/not_sent).
     * الخيارات: level, category, url, send_email (افتراضي true)،
     * show_in_bell (افتراضي true؛ false لحدث له تنبيه جرس محسوب
     * أصلاً كطلب اعتماد الإغلاق حتى ما يتكرر بالجرس)،
     * recipient_email (لمستفيد بلا حساب).
     * يرجع true إن سُجل الحدث الآن، false إن كان مكرراً/فشل.
     */
    public function notifyEvent(
        string $eventType,
        int $ticketId,
        int $recipientId,
        string $title,
        string $message,
        string $dedupeKey,
        array $options = []
    ): bool {
        // الإيقاف العام يشمل أحداث البلاغات: لا بريد ولا تسجيل
        // حدث يظهر بالجرس بعد إعادة التشغيل
        if (($this->settings['notifications_enabled'] ?? '1') !== '1') {
            return false;
        }
        $dedupeKey = mb_substr(trim($dedupeKey), 0, 190);
        if ($eventType === '' || $dedupeKey === ''
            || ($recipientId <= 0 && trim((string)($options['recipient_email'] ?? '')) === '')) {
            return false;
        }
        $this->ensureEventsTable();
        $sendEmail = !array_key_exists('send_email', $options) || !empty($options['send_email']);
        $email = trim((string)($options['recipient_email'] ?? ''));
        try {
            $this->db->query("INSERT IGNORE INTO notification_events
                (event_type, ticket_id, recipient_id, recipient_email, category,
                 level, title, message, url, show_in_bell, dedupe_key, email_status)
                VALUES (:type, :tid, :rid, :email, :category, :level, :title,
                        :message, :url, :bell, :dedupe, :email_status)");
            $this->db->bind(':type', mb_substr($eventType, 0, 60));
            $this->db->bind(':tid', $ticketId > 0 ? $ticketId : null);
            $this->db->bind(':rid', $recipientId > 0 ? $recipientId : null);
            $this->db->bind(':email', mb_substr($email, 0, 190));
            $this->db->bind(':category', mb_substr((string)($options['category'] ?? ''), 0, 80));
            $level = (string)($options['level'] ?? 'info');
            $this->db->bind(':level', in_array($level, ['danger', 'warning', 'info'], true) ? $level : 'info');
            $this->db->bind(':title', mb_substr($title, 0, 255));
            $this->db->bind(':message', $message);
            $this->db->bind(':url', mb_substr((string)($options['url'] ?? ''), 0, 255));
            $this->db->bind(':bell', !array_key_exists('show_in_bell', $options)
                || !empty($options['show_in_bell']) ? 1 : 0);
            $this->db->bind(':dedupe', $dedupeKey);
            $this->db->bind(':email_status', $sendEmail ? 'pending' : 'not_sent');
            if (!$this->db->execute() || $this->db->rowCount() < 1) {
                return false; // مكرر بنفس مفتاح منع التكرار
            }
            $eventId = method_exists($this->db, 'lastInsertId')
                ? (int)$this->db->lastInsertId() : 0;
        } catch (Throwable $e) {
            error_log('[NotificationCenter::notifyEvent] ' . $e->getMessage());
            return false;
        }
        // إشعار الجوال (Web Push) من نفس الحدث المسجل مرة واحدة:
        // مفتاح منع التكرار أعلاه يمنع إرسالاً ثانياً لنفس الحدث،
        // ووسم الإشعار بالجهاز يمنع تكديسه، وService Worker
        // يكتمه إن كان التطبيق مفتوحاً ومركّزاً (الجرس يكفي حينها).
        // الحمولة عنوان عام ورقم البلاغ فقط، بلا موضوع أو أسماء.
        if ($recipientId > 0 && $ticketId > 0) {
            try {
                if (!class_exists('WebPush') && defined('APPROOT')
                    && is_file(APPROOT . '/models/WebPush.php')) {
                    require_once APPROOT . '/models/WebPush.php';
                }
                if (class_exists('WebPush')
                    && in_array($eventType, WebPush::PUSH_EVENTS, true)) {
                    $isClosure = $eventType === 'ticket_closure_requested';
                    $pushTitle = function_exists('t')
                        ? t($isClosure
                            ? 'tickets_closure_alert_title'
                            : 'tickets_notify_assigned_title', ['id' => $ticketId])
                        : ('بلاغ #' . $ticketId);
                    $pushBody = function_exists('t')
                        ? t($isClosure ? 'push_body_closure' : 'push_body_assigned')
                        : '';
                    $pushUrl = function_exists('url')
                        ? url('tickets/show', ['id' => $ticketId])
                        : ('tickets/show?id=' . $ticketId);
                    $sent = (new WebPush())->sendToUser(
                        $recipientId, $pushTitle, $pushBody, $pushUrl,
                        'rafd-event-' . $eventId,
                        $isClosure ? 'high' : 'normal');
                    $this->db->query("UPDATE notification_events
                        SET push_status = :status,
                            push_sent_at = " . ($sent > 0 ? 'NOW()' : 'NULL') . "
                        WHERE id = :id");
                    $this->db->bind(':status', $sent > 0 ? 'sent' : 'no_device');
                    $this->db->bind(':id', $eventId);
                    $this->db->execute();
                }
            } catch (Throwable $e) {
                error_log('[NotificationCenter::notifyEvent push] ' . $e->getMessage());
            }
        }
        if (!$sendEmail) {
            return true;
        }
        // بريد المستلم: الممرر صراحة (مستفيد) أو بريد حسابه النشط
        if ($email === '' && $recipientId > 0) {
            try {
                $this->db->query('SELECT email FROM users WHERE id = :id AND COALESCE(is_active, 1) = 1 LIMIT 1');
                $this->db->bind(':id', $recipientId);
                $email = trim((string)($this->db->single()->email ?? ''));
            } catch (Throwable $e) {
                $email = '';
            }
        }
        $status = 'no_email';
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            if (!function_exists('send_html_email') && defined('APPROOT')
                && is_file(APPROOT . '/helpers/mail_helper.php')) {
                require_once APPROOT . '/helpers/mail_helper.php';
            }
            if (function_exists('send_html_email')) {
                $link = '';
                $storedUrl = trim((string)($options['url'] ?? ''));
                if ($ticketId > 0 && function_exists('absoluteUrl')) {
                    $link = absoluteUrl('tickets/show', ['id' => $ticketId]);
                } elseif ($storedUrl !== '') {
                    $link = $storedUrl;
                }
                $html = '<p dir="rtl">' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
                    . ($link !== '' ? '<p dir="rtl"><a href="'
                        . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">'
                        . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>' : '');
                try {
                    $result = send_html_email($email, $title, $html);
                    $status = !empty($result['ok']) ? 'sent' : 'failed';
                } catch (Throwable $e) {
                    $status = 'failed';
                }
            } else {
                $status = 'failed';
            }
        }
        try {
            $this->db->query("UPDATE notification_events
                              SET email_status = :status,
                                  recipient_email = CASE WHEN recipient_email = ''
                                      THEN :email ELSE recipient_email END,
                                  email_sent_at = " . ($status === 'sent' ? 'NOW()' : 'NULL') . "
                              WHERE id = :id");
            $this->db->bind(':status', $status);
            $this->db->bind(':email', mb_substr($email, 0, 190));
            $this->db->bind(':id', $eventId);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[NotificationCenter::notifyEvent email status] ' . $e->getMessage());
        }
        return true;
    }

    /**
     * أحداث المستخدم الحديثة المسجلة للجرس (آخر 30 يوماً، 25
     * كحد أقصى). حالة القراءة بنفس آلية الجرس: مفتاح
     * notif_event_<id> مع المستوى، فتعليمها مقروءة يمر من
     * notification_reads مثل بقية التنبيهات.
     */
    private function checkNotificationEvents(): array
    {
        $out = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) return $out;
        // قاعدة قديمة بلا الجدول: أنشئه قبل الاستعلام لا بعده
        $this->ensureEventsTable();
        try {
            $this->db->query("SELECT id, event_type, ticket_id, category, level,
                                     title, message, url, created_at
                              FROM notification_events
                              WHERE recipient_id = :uid AND show_in_bell = 1
                                AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                              ORDER BY created_at DESC, id DESC
                              LIMIT 25");
            $this->db->bind(':uid', $uid);
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            return $out;
        }
        $icons = [
            'ticket_assigned' => 'bi-person-check-fill',
            'ticket_reassigned' => 'bi-arrow-left-right',
            'ticket_comment' => 'bi-chat-left-text-fill',
            'ticket_internal_comment' => 'bi-lock-fill',
            'ticket_closure_rejected' => 'bi-x-circle-fill',
            'ticket_closure_approved' => 'bi-check-circle-fill',
            'ticket_department_transferred' => 'bi-arrow-right-circle-fill',
            'ticket_priority_changed' => 'bi-flag-fill',
        ];
        foreach ($rows as $row) {
            $ticketId = (int)($row->ticket_id ?? 0);
            $out[] = [
                'key' => 'notif_event_' . (int)$row->id,
                'category' => trim((string)($row->category ?? '')) !== ''
                    ? (string)$row->category
                    : (function_exists('t') ? t('tickets_notify_category') : 'بلاغات'),
                'level' => in_array($row->level ?? '', ['danger', 'warning', 'info'], true)
                    ? (string)$row->level : 'info',
                'icon' => $icons[(string)($row->event_type ?? '')] ?? 'bi-bell-fill',
                'title' => (string)($row->title ?? ''),
                'message' => (string)($row->message ?? ''),
                'url' => trim((string)($row->url ?? '')) !== ''
                    ? (string)$row->url
                    : ($ticketId > 0 ? url('tickets/show', ['id' => $ticketId]) : url('tickets/index')),
            ];
        }
        return $out;
    }

    /** إنشاء جدول حالة القراءة إن لم يوجد */
    private function ensureReadsTable(): void
    {
        static $done = false;
        if ($done) return;
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `notification_reads` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `user_id` INT NOT NULL,
                `alert_key` VARCHAR(120) NOT NULL,
                `read_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY `uq_user_alert` (`user_id`, `alert_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
            if ($this->db->execute()) {
                $done = true;
            }
        } catch (Throwable $e) {}
    }

    /** مفاتيح الإشعارات المقروءة لمستخدم */

    /** طلب تقييم للمستفيد، وتنبيه مدير عند تقييم منخفض ضمن نطاقه. */
    private function checkTicketRatings(): array
    {
        $out = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) return $out;
        try {
            if (!class_exists('TicketSurvey') && defined('APPROOT')
                && is_file(APPROOT . '/models/TicketSurvey.php')) {
                require_once APPROOT . '/models/TicketSurvey.php';
            }
            if (!class_exists('TicketSurvey')) return $out;
            $model = new TicketSurvey();
            foreach ($model->pendingForUser($uid, 10) as $survey) {
                $out[] = [
                    'key' => 'ticket_rating_prompt_' . (int)$survey->id,
                    'category' => function_exists('t') ? t('surveys_bell_category') : 'تقييم رضا المستفيد',
                    'level' => 'info',
                    'icon' => 'bi-star-fill',
                    'title' => function_exists('t')
                        ? t('surveys_bell_prompt_title', ['id' => (int)$survey->ticket_id])
                        : 'يُرجى تقييم خدمة البلاغ #' . (int)$survey->ticket_id,
                    'message' => renamedTicketSubject((string)($survey->ticket_subject ?? '')),
                    'url' => url('tickets/show', ['id' => (int)$survey->ticket_id]) . '#ticket-rating',
                ];
            }
            foreach ($model->lowRatingsForManager(10) as $survey) {
                $out[] = [
                    'key' => 'ticket_rating_low_' . (int)$survey->id,
                    'category' => function_exists('t') ? t('surveys_bell_category') : 'تقييم رضا المستفيد',
                    'level' => 'danger',
                    'icon' => 'bi-star',
                    'title' => function_exists('t')
                        ? t('surveys_bell_low_title', [
                            'id' => (int)$survey->ticket_id,
                            'rating' => (int)$survey->rating,
                        ])
                        : 'تقييم منخفض للبلاغ #' . (int)$survey->ticket_id,
                    'message' => renamedTicketSubject(trim((string)($survey->ticket_subject ?? '')))
                        . (trim((string)($survey->technician_name ?? '')) !== ''
                            ? ' — ' . (string)$survey->technician_name : ''),
                    'url' => url('tickets/show', ['id' => (int)$survey->ticket_id]) . '#ticket-rating',
                ];
            }
        } catch (Throwable $e) {
            error_log('[NotificationCenter ticket ratings] ' . $e->getMessage());
        }
        return $out;
    }

    public function getReadKeys(int $userId): array
    {
        // بدون CREATE TABLE بكل طلب: جرّب القراءة أول، وأنشئ الجدول
        // بس لو فشلت (أول مرة)، ثم أعد المحاولة مرة وحدة.
        try {
            $this->db->query("SELECT alert_key FROM notification_reads WHERE user_id = :uid");
            $this->db->bind(':uid', $userId);
            return array_map(fn($r) => (string)$r->alert_key, $this->db->resultSet() ?: []);
        } catch (Throwable $e) {
            try {
                $this->ensureReadsTable();
                $this->db->query("SELECT alert_key FROM notification_reads WHERE user_id = :uid");
                $this->db->bind(':uid', $userId);
                return array_map(fn($r) => (string)$r->alert_key, $this->db->resultSet() ?: []);
            } catch (Throwable $e2) {
                return [];
            }
        }
    }

    /** تعليم إشعار واحد كمقروء */
    public function markRead(int $userId, string $alertKey): void
    {
        if ($userId <= 0 || $alertKey === '') return;
        $this->ensureReadsTable();
        try {
            $this->db->query("INSERT IGNORE INTO notification_reads (user_id, alert_key) VALUES (:uid, :k)");
            $this->db->bind(':uid', $userId);
            $this->db->bind(':k', substr($alertKey, 0, 120));
            $this->db->execute();
        } catch (Throwable $e) {}
    }

    /** تعليم كل الإشعارات الحالية كمقروءة */
    public function markAllRead(int $userId): void
    {
        foreach ($this->getActiveAlerts() as $a) {
            if (empty($a['is_read'])) {
                $this->markRead($userId, (string)$a['read_key']);
            }
        }
    }

    /** عدد غير المقروء */
    public static function unreadCount(array $alerts): int
    {
        return count(array_filter($alerts, fn($a) => empty($a['is_read'])));
    }

    /**
     * إرسال ملخص التنبيهات بالبريد الإلكتروني
     */
    public function sendEmailDigest(bool $forceManual = false): array
    {
        if (($this->settings['notifications_enabled'] ?? '1') !== '1') {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_notif_center_off') : 'التنبيهات موقوفة حالياً من الإعدادات.')];
        }
        if (!$forceManual && ($this->settings['notify_email_enabled'] ?? '0') !== '1') {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_notif_email_off') : 'إرسال التنبيهات بالبريد الإلكتروني موقوف حالياً.')];
        }

        $to = trim((string)($this->settings['notify_email_to'] ?? ''));
        if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_notif_email_invalid_setting') : 'يرجى إدخال بريد إلكتروني صحيح في الإعدادات أولاً.')];
        }

        // منع التكرار في نفس اليوم للإرسال التلقائي
        $today = date('Y-m-d');
        if (!$forceManual && ($this->settings['notify_email_last_sent'] ?? '') === $today) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_notif_digest_already_sent') : 'تم إرسال ملخص اليوم سابقاً.')];
        }

        $alerts = $this->getActiveAlerts(true);
        if (empty($alerts)) {
            return ['ok' => false, 'message' => (function_exists('t') ? t('msg_notif_no_alerts_to_send') : 'لا توجد تنبيهات مفعّلة حالياً لإرسالها.')];
        }

        $mailFile = defined('APPROOT') ? APPROOT . '/helpers/mail_helper.php' : '';
        if ($mailFile !== '' && is_file($mailFile)) {
            require_once $mailFile;
        }

        $rowsHtml = '';
        foreach ($alerts as $al) {
            $color = $al['level'] === 'danger' ? '#dc2626' : '#d97706';
            $rowsHtml .= "<tr>
                <td style='padding:8px;border:1px solid #ddd;color:{$color};font-weight:bold;'>" . htmlspecialchars($al['category']) . "</td>
                <td style='padding:8px;border:1px solid #ddd;font-weight:bold;'>" . htmlspecialchars($al['title']) . "</td>
                <td style='padding:8px;border:1px solid #ddd;'>" . htmlspecialchars($al['message']) . "</td>
            </tr>";
        }

        $subject = 'تنبيهات نظام الأصول والعهد — جامعة جدة (' . count($alerts) . ' تنبيه)';
        $body = "<div dir='rtl' style='font-family:Tahoma,Arial,sans-serif;line-height:1.7;'>
            <h3>ملخص التنبيهات المفعّلة حالياً</h3>
            <p>يوجد حالياً <strong>" . count($alerts) . "</strong> تنبيه يحتاج إلى متابعة في النظام:</p>
            <table style='border-collapse:collapse;width:100%;text-align:right;'>
              <thead>
                <tr style='background:#f1f5f9;'>
                  <th style='padding:8px;border:1px solid #ddd;'>القسم</th>
                  <th style='padding:8px;border:1px solid #ddd;'>التنبيه</th>
                  <th style='padding:8px;border:1px solid #ddd;'>التفاصيل</th>
                </tr>
              </thead>
              <tbody>{$rowsHtml}</tbody>
            </table>
        </div>";

        // دالة البريد الفعلية بالمشروع send_html_email (الدوال
        // القديمة sendSystemMail/sendMail/send_mail ما هي موجودة
        // فكان الملخص يفشل دائماً رغم عمل الجرس)
        $sent = false;
        if (function_exists('send_html_email')) {
            try {
                $result = send_html_email($to, $subject, $body);
                $sent = !empty($result['ok']);
            } catch (Throwable $e) {
                $sent = false;
            }
        }

        if ($sent) {
            (new Setting())->setMany(['notify_email_last_sent' => $today]);
            return ['ok' => true, 'message' => (function_exists('t') ? t('msg_notif_digest_sent', ['count' => count($alerts), 'to' => $to]) : "تم إرسال ملخص التنبيهات (" . count($alerts) . " تنبيه) إلى {$to}.")];
        }

        return ['ok' => false, 'message' => (function_exists('t') ? t('msg_notif_email_send_failed') : 'تعذّر إرسال البريد الإلكتروني، يرجى التحقق من إعدادات SMTP في mail_helper.php.')];
    }
}