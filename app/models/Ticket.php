<?php

class Ticket
{
    private $db;
    private static bool $placeSchemaChecked = false;
    private static bool $hasLabColumn = false;
    private static bool $hasClassroomColumn = false;
    private static bool $hasLabsTable = false;
    private static bool $hasClassroomsTable = false;
    private static bool $hasTicketPlacesTable = false;
    private static bool $hasReporterColumns = false;
    private static bool $hasBeneficiaryColumn = false;
    private static bool $hasManagerEscalationColumns = false;
    private static bool $hasClosureApprovalColumns = false;
    private static bool $hasOnHoldColumns = false;
    private static bool $hasClosureRejectedColumn = false;
    private static bool $hasUpdatePriorityColumns = false;
    private int $lastUpdateId = 0;
    private static bool $hasUpdateInternalColumn = false;
    private static bool $hasAttachmentInternalColumn = false;
    private static bool $hasAttachmentUpdateColumn = false;
    private static bool $conversationSchemaChecked = false;
    private static array $columnExistsCache = [];
    private static ?array $repeatVisibleIdsCache = null;

    public function __construct()
    {
        $this->db = new Database;
        $this->ensurePlaceColumns();
        $this->ensureConversationSchema();
    }

    /**
     * الحالات المعتمدة فقط. القيم العربية/الإنجليزية القديمة تُطبَّع
     * لصيغتها الرسمية، وأي قيمة ثانية ترجع null فتُرفض بالخادم
     * بدل ما تنحفظ حالة غريبة تكسر الفلاتر والشارات.
     */
    public static function normalizeStatus($status): ?string
    {
        $key = mb_strtolower(trim((string)$status));
        $key = (string)preg_replace('/\s+/u', ' ', $key);
        $map = [
            'open' => 'Open', 'new' => 'Open',
            'مفتوح' => 'Open', 'مفتوحة' => 'Open',
            'جديد' => 'Open', 'جديدة' => 'Open',
            'مفتوح (open)' => 'Open',
            'in progress' => 'In Progress', 'in_progress' => 'In Progress',
            'processing' => 'In Progress',
            'قيد المعالجة' => 'In Progress', 'قيد التنفيذ' => 'In Progress',
            'جاري العمل' => 'In Progress', 'جاري الشغل عليه' => 'In Progress',
            'جاري الشغل عليها' => 'In Progress',
            'جاري الشغل عليه (in progress)' => 'In Progress',
            'resolved' => 'Resolved',
            'تم الحل' => 'Resolved', 'انحل' => 'Resolved',
            'انحلّت' => 'Resolved', 'انحلت' => 'Resolved',
            'محلول' => 'Resolved', 'محلولة' => 'Resolved',
            'انحل (resolved)' => 'Resolved',
            'closed' => 'Closed',
            'مغلق' => 'Closed', 'مغلقة' => 'Closed',
            'مقفل' => 'Closed', 'مقفلة' => 'Closed',
            'مقفل (closed)' => 'Closed',
            'on hold' => 'On Hold', 'on_hold' => 'On Hold', 'onhold' => 'On Hold',
            'hold' => 'On Hold', 'paused' => 'On Hold',
            'معلّق' => 'On Hold', 'معلق' => 'On Hold', 'معلّقة' => 'On Hold',
            'معلقة' => 'On Hold', 'موقوف' => 'On Hold', 'موقوفة' => 'On Hold',
            'معلّق (on hold)' => 'On Hold',
            'escalated' => 'Escalated',
            'مصعّد' => 'Escalated', 'مصعد' => 'Escalated',
            'مصعّدة' => 'Escalated', 'مصعدة' => 'Escalated',
            'مصعّد لقسم ثاني' => 'Escalated', 'مصعّد إلى قسم آخر' => 'Escalated',
            'محال' => 'Escalated', 'محالة' => 'Escalated',
            'محال إلى قسم آخر' => 'Escalated',
        ];
        return $map[$key] ?? null;
    }

    /** كل الصيغ المخزنة تاريخياً لحالة رسمية، لفلترة القائمة */
    public static function statusVariants(string $canonical): array
    {
        $variants = [
            'Open' => ['Open', 'open', 'new', 'مفتوح', 'مفتوحة', 'جديد', 'جديدة', 'مفتوح (open)'],
            'In Progress' => ['In Progress', 'in progress', 'in_progress', 'processing',
                'قيد المعالجة', 'قيد التنفيذ', 'جاري العمل', 'جاري الشغل عليه', 'جاري الشغل عليها',
                'جاري الشغل عليه (in progress)'],
            'Resolved' => ['Resolved', 'resolved', 'تم الحل', 'انحل', 'انحلّت', 'انحلت', 'محلول', 'محلولة', 'انحل (resolved)'],
            'Closed' => ['Closed', 'closed', 'مغلق', 'مغلقة', 'مقفل', 'مقفلة', 'مقفل (closed)'],
            'On Hold' => ['On Hold', 'on hold', 'on_hold', 'onhold', 'hold', 'paused',
                'معلّق', 'معلق', 'معلّقة', 'معلقة', 'موقوف', 'موقوفة', 'معلّق (on hold)'],
            'Escalated' => ['Escalated', 'escalated', 'مصعّد', 'مصعد', 'مصعّدة', 'مصعدة', 'مصعّد لقسم ثاني', 'مصعّد إلى قسم آخر', 'محال', 'محالة', 'محال إلى قسم آخر'],
        ];
        return $variants[$canonical] ?? [$canonical];
    }

    /**
     * التعريف الموحّد الوحيد لعدّادات البلاغات بكل الموقع:
     * «مفتوح» = مو محلول ولا مقفل، فيشمل Open وIn Progress
     * وEscalated وصيغها العربية/القديمة (وأي قيمة غريبة قديمة،
     * عشان مفتوح + مقفل = الكلي دايماً). «مقفل» للعدّ = Resolved
     * أو Closed بصيغهما. الشارة واللوحة والتقرير والجرس والمتابعة
     * والعاجلة كلها تمر من هنا بدل قوائم محلية تختلف بينها.
     */
    public static function isClosedStatus($status): bool
    {
        return in_array(self::normalizeStatus($status), ['Resolved', 'Closed'], true);
    }

    public static function isOpenStatus($status): bool
    {
        return !self::isClosedStatus($status);
    }

    /** سلة العدّ بالتقرير: progress/escalated أجزاء من open، وclosed الباقي */
    public static function statusBucket($status): string
    {
        $canonical = self::normalizeStatus($status);
        if ($canonical === 'In Progress') return 'progress';
        if ($canonical === 'On Hold') return 'on_hold';
        if ($canonical === 'Escalated') return 'escalated';
        if ($canonical === 'Resolved' || $canonical === 'Closed') return 'closed';
        return 'open';
    }

    /** عمود حالة آمن للتضمين بنص SQL (اسم أو alias.اسم بس) */
    private static function statusSqlColumn(string $column): string
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column) === 1
            ? $column : 't.status';
    }

    /** كل صيغ Resolved/Closed المخزنة، صغيرة الأحرف، لنص SQL */
    private static function closedStatusSqlList(): string
    {
        $values = [];
        foreach (['Resolved', 'Closed'] as $canonical) {
            foreach (self::statusVariants($canonical) as $variant) {
                $values[mb_strtolower(trim($variant))] = true;
            }
        }
        $quoted = array_map(
            fn($v) => "'" . str_replace("'", "''", $v) . "'",
            array_keys($values)
        );
        return implode(', ', $quoted);
    }

    /** شرط SQL «مقفل للعدّ» (Resolved/Closed بصيغهما) بدون AND بادئة */
    public static function closedStatusSql(string $column = 't.status'): string
    {
        $col = self::statusSqlColumn($column);
        return "LOWER(TRIM(COALESCE({$col}, ''))) IN (" . self::closedStatusSqlList() . ')';
    }

    /** شرط SQL «مفتوح» الموحّد: عكس المقفل تماماً، بدون AND بادئة */
    public static function openStatusSql(string $column = 't.status'): string
    {
        $col = self::statusSqlColumn($column);
        return "LOWER(TRIM(COALESCE({$col}, ''))) NOT IN (" . self::closedStatusSqlList() . ')';
    }

    // ---------------- حالات العرض الست ----------------

    /**
     * حالات العرض الست الموحّدة (مفتاح => مفتاح ترجمة + الحالة
     * المخزنة المقابلة إن وجدت). العرض والفلترة والعدّادات كلها
     * تمر من هنا ومن displayStatusKey/displayStatusSql:
     * - Resolved تُعرض وتُحسب «مغلق» مثل Closed.
     * - Escalated تُعرض «قيد المعالجة» وتبقى شارة الإحالة منفصلة
     *   (isEscalatedBadge).
     * - بانتظار اعتماد الإغلاق مشتقة من طلب إغلاق قائم.
     * - مرفوض الإغلاق مشتقة من closure_rejected_at حتى إجراء تالٍ.
     */
    public static function displayStatusDefinitions(): array
    {
        return [
            'open'             => ['label_key' => 'tickets_status_open',             'stored' => 'Open'],
            'in_progress'      => ['label_key' => 'tickets_status_in_progress',      'stored' => 'In Progress'],
            'on_hold'          => ['label_key' => 'tickets_status_on_hold',          'stored' => 'On Hold'],
            'pending_closure'  => ['label_key' => 'tickets_status_pending_closure',  'stored' => null],
            'closure_rejected' => ['label_key' => 'tickets_status_closure_rejected', 'stored' => null],
            'closed'           => ['label_key' => 'tickets_status_closed',           'stored' => 'Closed'],
        ];
    }

    /** مفاتيح حالات العرض الست بالترتيب */
    public static function displayStatusKeys(): array
    {
        return array_keys(self::displayStatusDefinitions());
    }

    /**
     * تطبيع قيمة فلتر حالة لأحد مفاتيح العرض الستة: يقبل المفتاح
     * نفسه، أو الحالة المخزنة (Open/Resolved/Escalated...)، أو
     * التسمية العربية. Resolved => closed وEscalated => in_progress.
     * الغريب يرجع null فيُرفض بالفلترة بدل ما يمر كما هو.
     */
    public static function normalizeDisplayStatus($input): ?string
    {
        $key = mb_strtolower(trim((string)$input));
        $key = (string)preg_replace('/[\s\-]+/u', '_', $key);
        if (in_array($key, self::displayStatusKeys(), true)) {
            return $key;
        }
        $arabic = [
            'مفتوح' => 'open', 'مفتوحة' => 'open',
            'قيد_المعالجة' => 'in_progress',
            'معلّق' => 'on_hold', 'معلق' => 'on_hold', 'معلقة' => 'on_hold',
            'بانتظار_اعتماد_الإغلاق' => 'pending_closure',
            'مرفوض_الإغلاق' => 'closure_rejected',
            'مغلق' => 'closed', 'مغلقة' => 'closed',
        ];
        if (isset($arabic[$key])) {
            return $arabic[$key];
        }
        return match (self::normalizeStatus($input)) {
            'Open' => 'open',
            'In Progress', 'Escalated' => 'in_progress',
            'On Hold' => 'on_hold',
            'Resolved', 'Closed' => 'closed',
            default => null,
        };
    }

    /**
     * حالة عرض بلاغ واحد (كائن أو مصفوفة): مغلق أولاً، ثم طلب
     * اعتماد قائم، ثم رفض إغلاق لم يتبعه إجراء، ثم المعلّق، ثم
     * قيد المعالجة (ومنها المحال)، والباقي مفتوح (ومنها أي قيمة
     * قديمة غريبة، بنفس تعريف «مفتوح» الموحّد).
     */
    public static function displayStatusKey($ticket): string
    {
        $field = static fn(string $k) => is_array($ticket)
            ? ($ticket[$k] ?? null) : ($ticket->$k ?? null);
        $canonical = self::normalizeStatus($field('status') ?? '');
        if (in_array($canonical, ['Resolved', 'Closed'], true)) {
            return 'closed';
        }
        if ((int)($field('closure_approval_manager_id') ?? 0) > 0) {
            return 'pending_closure';
        }
        $rejectedAt = trim((string)($field('closure_rejected_at') ?? ''));
        if ($rejectedAt !== '' && !str_starts_with($rejectedAt, '0000-00-00')) {
            return 'closure_rejected';
        }
        if ($canonical === 'On Hold') {
            return 'on_hold';
        }
        if (in_array($canonical, ['In Progress', 'Escalated'], true)) {
            return 'in_progress';
        }
        return 'open';
    }

    /** شارة الإحالة تبقى ظاهرة ولو حالة العرض «قيد المعالجة» */
    public static function isEscalatedBadge($ticket): bool
    {
        $status = is_array($ticket) ? ($ticket['status'] ?? '') : ($ticket->status ?? '');
        return self::normalizeStatus($status) === 'Escalated';
    }

    /** كل صيغ حالة مخزنة، صغيرة الأحرف، لنص SQL (IN ...) */
    private static function statusVariantSqlList(string $canonical): string
    {
        $values = [];
        foreach (self::statusVariants($canonical) as $variant) {
            $values[mb_strtolower(trim($variant))] = true;
        }
        return implode(', ', array_map(
            fn($v) => "'" . str_replace("'", "''", $v) . "'",
            array_keys($values)
        ));
    }

    /**
     * شرط SQL لحالة عرض واحدة (بدون AND بادئة) على alias البلاغ.
     * الحالات الست تقسّم البلاغات بلا تداخل وبنفس أولوية
     * displayStatusKey، فمجموع عدّاداتها = الكلي. أعمدة الاعتماد/
     * الرفض الغائبة بقاعدة قديمة تجعل حالتيهما فارغتين لا خطأ SQL.
     */
    public static function displayStatusSql(string $key, string $alias = 't'): string
    {
        $alias = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias) === 1 ? $alias : 't';
        $status = "LOWER(TRIM(COALESCE({$alias}.status, '')))";
        $in = fn(string $canonical) => "{$status} IN (" . self::statusVariantSqlList($canonical) . ')';
        $closed = self::closedStatusSql($alias . '.status');
        $pending = self::$hasClosureApprovalColumns
            ? "(NOT {$closed} AND COALESCE({$alias}.closure_approval_manager_id, 0) > 0)"
            : '1=0';
        $rejected = self::$hasClosureRejectedColumn
            ? "(NOT {$closed} AND NOT {$pending} AND {$alias}.closure_rejected_at IS NOT NULL)"
            : '1=0';
        $notDerived = "(NOT {$pending} AND NOT {$rejected})";
        return match ($key) {
            'closed' => "({$closed})",
            'pending_closure' => $pending,
            'closure_rejected' => $rejected,
            'on_hold' => "({$in('On Hold')} AND {$notDerived})",
            'in_progress' => "((" . $in('In Progress') . ' OR ' . $in('Escalated') . ") AND {$notDerived})",
            // مفتوح: Open وأي قيمة قديمة غريبة، عدا بقية الحالات الخمس
            default => "(NOT {$closed} AND NOT " . $in('In Progress')
                . ' AND NOT ' . $in('Escalated') . ' AND NOT ' . $in('On Hold')
                . " AND {$notDerived})",
        };
    }

    /** أولوية رسمية (Critical/High/Medium/Low) من أي صيغة، أو null */
    public static function normalizePriority($priority): ?string
    {
        $key = function_exists('slaPriorityKey')
            ? slaPriorityKey((string)$priority) : null;
        if ($key === null) {
            $p = mb_strtolower(trim((string)$priority));
            $key = ['critical' => 'critical', 'urgent' => 'critical',
                    'حرجة' => 'critical', 'عاجلة' => 'critical',
                    'عالية جداً' => 'critical', 'عالية جدا' => 'critical',
                    'very high' => 'critical',
                    'high' => 'high', 'عالية' => 'high',
                    'medium' => 'medium', 'normal' => 'medium',
                    'متوسطة' => 'medium',
                    'low' => 'low', 'منخفضة' => 'low',
                    'منخفض' => 'low'][$p] ?? null;
        }
        return $key === null ? null : ucfirst($key);
    }

    /** آخر معرّف تحديث أضافه addUpdate بهذا النموذج (0 إن لا شيء) */
    public function lastUpdateId(): int
    {
        return $this->lastUpdateId;
    }

    // ---------------- SLA قسم×أولوية وزمن التعليق ----------------

    /** هل أعمدة التعليق موجودة (بعد فحص المخطط)؟ */
    public static function hasOnHoldColumns(): bool
    {
        return self::$hasOnHoldColumns;
    }

    /**
     * تعبير SQL لساعات SLA بلاغ (قسمه × أولويته): إعداد القسم
     * الاختياري يسبق قيمة الأولوية العامة، والأقسام القديمة
     * تدخل تحت قسمها الجديد بأكوادها المرحّلة. القيم أعداد
     * صحيحة مقيدة 1..2160 فتضمينها بالنص آمن.
     */
    public static function slaHoursSqlCase(string $teamCol = 't.team', string $priorityCol = 't.priority'): string
    {
        $team = "LOWER(TRIM(COALESCE({$teamCol}, '')))";
        $prio = "LOWER(TRIM(COALESCE({$priorityCol}, '')))";
        $prioValues = [
            'critical' => "'critical', 'urgent', 'حرجة', 'عاجلة', 'عالية جداً', 'عالية جدا', 'very high'",
            'high' => "'high', 'عالية'",
            'medium' => "'medium', 'normal', 'متوسطة'",
            'low' => "'low', 'منخفضة', 'منخفض'",
        ];
        $hours = static function (?string $dept, string $prioKey): int {
            if (function_exists('slaHoursForTicket')) {
                return max(1, min(2160, slaHoursForTicket($dept, ucfirst($prioKey))));
            }
            return ['critical' => 4, 'high' => 24, 'medium' => 72, 'low' => 168][$prioKey];
        };
        $cases = [];
        $departments = function_exists('slaDepartmentCodes')
            ? slaDepartmentCodes()
            : ['classrooms', 'computer_labs', 'copiers', 'science_labs', 'maintenance'];
        foreach ($departments as $dept) {
            $codes = function_exists('ticketDepartmentLegacyCodes')
                ? ticketDepartmentLegacyCodes($dept) : [$dept];
            $codeList = implode(', ', array_map(
                fn($c) => "'" . str_replace("'", "''", mb_strtolower(trim((string)$c))) . "'",
                $codes
            ));
            foreach ($prioValues as $prioKey => $values) {
                $cases[] = "WHEN {$team} IN ({$codeList}) AND {$prio} IN ({$values}) THEN "
                    . $hours($dept, $prioKey);
            }
        }
        foreach ($prioValues as $prioKey => $values) {
            $cases[] = "WHEN {$prio} IN ({$values}) THEN " . $hours(null, $prioKey);
        }
        $default = function_exists('slaHoursForPriority')
            ? max(1, min(2160, slaHoursForPriority(''))) : 24;
        return '(CASE ' . implode(' ', $cases) . " ELSE {$default} END)";
    }

    /**
     * ثواني التعليق المتراكمة حتى لحظة $endExpr (الافتراضي الآن):
     * مجموع التعليقات السابقة + التعليق الحالي إن كان معلّقاً.
     * $columnsExist لمن يحسب خارج نموذج البلاغات (لوحة الإدارة)
     * قبل فحص المخطط؛ بدون أعمدة يرجع صفراً.
     */
    public static function holdSecondsSql(string $alias = 't', string $endExpr = 'NOW()', ?bool $columnsExist = null): string
    {
        if (!($columnsExist ?? self::$hasOnHoldColumns)) {
            return '0';
        }
        $alias = preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias) === 1 ? $alias : 't';
        return "(COALESCE({$alias}.on_hold_seconds, 0)"
            . " + CASE WHEN {$alias}.on_hold_since IS NOT NULL"
            . " THEN GREATEST(0, TIMESTAMPDIFF(SECOND, {$alias}.on_hold_since, {$endExpr}))"
            . ' ELSE 0 END)';
    }

    /**
     * شرط SQL «متأخر عن SLA» الموحّد (بدون AND): مفتوح، مو
     * معلّق، وعمره الفعّال (من الإنشاء ناقص زمن التعليق) تجاوز
     * ساعات قسمه×أولويته. $alias فارغ = أعمدة بلا بادئة.
     */
    public static function overdueSql(string $alias = 't', ?bool $holdColumnsExist = null): string
    {
        $prefix = $alias === '' ? '' : $alias . '.';
        $statusCol = $prefix . 'status';
        $notOnHold = "LOWER(TRIM(COALESCE({$statusCol}, ''))) NOT IN ("
            . self::statusVariantSqlList('On Hold') . ')';
        $hold = self::holdSecondsSql($alias === '' ? 't' : $alias, 'NOW()', $holdColumnsExist);
        if ($alias === '' && ($holdColumnsExist ?? self::$hasOnHoldColumns)) {
            $hold = str_replace('t.on_hold', 'on_hold', $hold);
        }
        return '(' . self::openStatusSql($statusCol)
            . " AND {$notOnHold}"
            . " AND {$prefix}created_at IS NOT NULL"
            . " AND (TIMESTAMPDIFF(SECOND, {$prefix}created_at, NOW()) - {$hold})"
            . ' > (' . self::slaHoursSqlCase($prefix . 'team', $prefix . 'priority') . ') * 3600)';
    }

    /** ثواني عمر البلاغ الفعّالة (بدون زمن التعليق) حتى $now */
    public static function effectiveElapsedSeconds($ticket, ?int $now = null): ?int
    {
        $field = static fn(string $k) => is_array($ticket)
            ? ($ticket[$k] ?? null) : ($ticket->$k ?? null);
        $created = strtotime((string)($field('created_at') ?? ''));
        if ($created === false) {
            return null;
        }
        $now = $now ?? time();
        $hold = max(0, (int)($field('on_hold_seconds') ?? 0));
        $since = strtotime((string)($field('on_hold_since') ?? ''));
        if ($since !== false) {
            $hold += max(0, $now - $since);
        }
        return max(0, ($now - $created) - $hold);
    }

    /** هل البلاغ متأخر عن SLA قسمه×أولويته؟ المعلّق والمغلق أبداً */
    public static function isOverdue($ticket, ?int $now = null): bool
    {
        $field = static fn(string $k) => is_array($ticket)
            ? ($ticket[$k] ?? null) : ($ticket->$k ?? null);
        if (!self::isOpenStatus($field('status') ?? '')
            || self::normalizeStatus($field('status') ?? '') === 'On Hold') {
            return false;
        }
        $elapsed = self::effectiveElapsedSeconds($ticket, $now);
        if ($elapsed === null) {
            return false;
        }
        $sla = function_exists('slaHoursForTicket')
            ? slaHoursForTicket((string)($field('team') ?? ''), (string)($field('priority') ?? ''))
            : 72;
        return $elapsed > max(1, $sla) * 3600;
    }

    /**
     * عمر البلاغ بالثواني: من الإنشاء حتى الآن، ويتوقف عند
     * الإغلاق (closed_at، وبديله آخر تحديث للبلاغات القديمة
     * المغلقة بلا closed_at) فلا يكبر عمر بلاغ منتهٍ.
     */
    public static function ageSeconds($ticket, ?int $now = null): ?int
    {
        $field = static fn(string $k) => is_array($ticket)
            ? ($ticket[$k] ?? null) : ($ticket->$k ?? null);
        $created = strtotime((string)($field('created_at') ?? ''));
        if ($created === false) {
            return null;
        }
        $end = $now ?? time();
        if (self::isClosedStatus($field('status') ?? '')) {
            $closed = strtotime((string)($field('closed_at') ?? ''));
            if ($closed === false) {
                $closed = strtotime((string)($field('updated_at') ?? ''));
            }
            if ($closed !== false) {
                $end = $closed;
            }
        }
        // العمر الفعّال بدون زمن التعليق، مثل مدة المعالجة بصفحة
        // البلاغ وحساب SLA، فلا يبدو المعلّق متجاوزاً بلا شارة
        $hold = max(0, (int)($field('on_hold_seconds') ?? 0));
        if (self::normalizeStatus($field('status') ?? '') === 'On Hold') {
            $holdSince = strtotime((string)($field('on_hold_since') ?? ''));
            if ($holdSince !== false && $holdSince < $end) {
                $hold += $end - $holdSince;
            }
        }
        return max(0, $end - $created - $hold);
    }

    /**
     * حمل البلاغات المفتوحة المسندة لموظفين محددين (لاقتراح
     * الإسناد من فريق المدير). عدد فقط، بدون أي بيانات بلاغ.
     * يرجع [user_id => count] والصفر لمن لا بلاغات له.
     */
    public function openLoadForUsers(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $userIds), fn($id) => $id > 0)));
        $out = array_fill_keys($ids, 0);
        if ($ids === []) {
            return $out;
        }
        try {
            $holders = [];
            foreach ($ids as $i => $id) {
                $holders[] = ':load_user_' . $i;
            }
            $this->db->query('SELECT t.assigned_to AS user_id, COUNT(*) AS open_count
                              FROM tickets t
                              WHERE t.assigned_to IN (' . implode(',', $holders) . ')
                                AND ' . self::openStatusSql() . '
                              GROUP BY t.assigned_to');
            foreach ($ids as $i => $id) {
                $this->db->bind(':load_user_' . $i, $id);
            }
            foreach (($this->db->resultSet() ?: []) as $row) {
                $out[(int)$row->user_id] = (int)$row->open_count;
            }
        } catch (Throwable $e) {
            error_log('[Ticket::openLoadForUsers] ' . $e->getMessage());
        }
        return $out;
    }

    /** هل بالتحديث حركة حالة/مسؤول تنشاف للمبلّغ حتى لو تعليقه داخلي؟ */
    public static function updateHasVisibleEvent($row): bool
    {
        $oldStatus = self::normalizeStatus($row->old_status ?? '')
            ?? trim((string)($row->old_status ?? ''));
        $newStatus = self::normalizeStatus($row->new_status ?? ($row->status ?? ''))
            ?? trim((string)($row->new_status ?? ($row->status ?? '')));
        if ($newStatus !== '' && $newStatus !== $oldStatus) {
            return true;
        }
        if ((int)($row->old_assignee_id ?? 0) !== (int)($row->new_assignee_id ?? 0)) {
            return true;
        }
        $oldPrio = self::normalizePriority($row->old_priority ?? '');
        $newPrio = self::normalizePriority($row->new_priority ?? '');
        return $newPrio !== null && $newPrio !== $oldPrio;
    }

    /**
     * عمود التعليق الداخلي على تحديثات/مرفقات البلاغ (is_internal).
     * يُضاف تلقائياً مرة، وأعلامه تُستعاد من الجلسة ساعة كاملة مثل بقية
     * فحوص المخطط، حتى ما يثقل على الاستضافة المشتركة.
     */
    public function ensureConversationSchema(): void
    {
        if (self::$conversationSchemaChecked) return;
        self::$conversationSchemaChecked = true;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $cache = $_SESSION['_ticket_conversation_schema_v3'] ?? null;
            if (is_array($cache)
                && (time() - (int)($cache['ts'] ?? 0)) < 3600
                && isset($cache['flags']) && is_array($cache['flags'])) {
                self::$hasUpdateInternalColumn = !empty($cache['flags']['updates']);
                self::$hasAttachmentInternalColumn = !empty($cache['flags']['attachments']);
                self::$hasUpdatePriorityColumns = !empty($cache['flags']['priority']);
                self::$hasAttachmentUpdateColumn = !empty($cache['flags']['attachment_update']);
                return;
            }
        }
        try {
            foreach (['ticket_updates' => 'hasUpdateInternalColumn',
                      'ticket_attachments' => 'hasAttachmentInternalColumn'] as $table => $prop) {
                $this->db->query("SHOW TABLES LIKE :t");
                $this->db->bind(':t', $table);
                if (!$this->db->single()) {
                    self::$$prop = false;
                    continue;
                }
                $this->db->query("SHOW COLUMNS FROM `{$table}` LIKE 'is_internal'");
                if (!$this->db->single()) {
                    $this->db->query("ALTER TABLE `{$table}`
                        ADD COLUMN `is_internal` TINYINT(1) NOT NULL DEFAULT 0");
                    $this->db->execute();
                }
                self::$$prop = true;
            }
            // عمودا أولوية قبل/بعد بسجل التحديثات (تغيير الأولوية حدث مسمى)
            if (self::$hasUpdateInternalColumn || $this->columnExists('ticket_updates', 'id')) {
                foreach (['old_priority', 'new_priority'] as $col) {
                    if (!$this->columnExists('ticket_updates', $col)) {
                        $this->db->query("ALTER TABLE `ticket_updates`
                            ADD COLUMN `{$col}` VARCHAR(20) NULL");
                        $this->db->execute();
                        self::$columnExistsCache['ticket_updates.' . $col] = true;
                    }
                }
                self::$hasUpdatePriorityColumns = $this->columnExists('ticket_updates', 'old_priority')
                    && $this->columnExists('ticket_updates', 'new_priority');
            }
            // ربط مرفق المحادثة بتعليقه (update_id): يظهر داخل
            // فقاعة التعليق وداخليته تتبع التعليق عرضاً وفتحاً
            if ($this->columnExists('ticket_attachments', 'id')) {
                if (!$this->columnExists('ticket_attachments', 'update_id')) {
                    $this->db->query("ALTER TABLE `ticket_attachments`
                        ADD COLUMN `update_id` INT UNSIGNED NULL,
                        ADD INDEX `idx_ta_update` (`update_id`)");
                    $this->db->execute();
                    self::$columnExistsCache['ticket_attachments.update_id'] = true;
                }
                self::$hasAttachmentUpdateColumn = $this->columnExists(
                    'ticket_attachments', 'update_id');
            }
            // فشل إضافة عمود الداخلية لا يُخزَّن بالجلسة: المحاولة
            // التالية تعيد الفحص بدل ساعة كاملة بلا حماية
            if (session_status() === PHP_SESSION_ACTIVE
                && self::$hasUpdateInternalColumn
                && self::$hasAttachmentInternalColumn) {
                $_SESSION['_ticket_conversation_schema_v3'] = [
                    'ts' => time(),
                    'flags' => [
                        'updates' => self::$hasUpdateInternalColumn,
                        'attachments' => self::$hasAttachmentInternalColumn,
                        'priority' => self::$hasUpdatePriorityColumns,
                        'attachment_update' => self::$hasAttachmentUpdateColumn,
                    ],
                ];
            }
        } catch (Throwable $e) {
            error_log('[Ticket::ensureConversationSchema] ' . $e->getMessage());
        }
    }

    /** إضافة lab_id/classroom_id تلقائياً إن نقصت، دون كسر النسخ القديمة */
    public function ensurePlaceColumns(): void
    {
        if (self::$placeSchemaChecked) return;
        self::$placeSchemaChecked = true;
        // فحص المخطط (SHOW/ALTER/CREATE) بكل طلب ثقيل على الاستضافة
        // المشتركة: بعد نجاحه مرة، استعد أعلامه من الجلسة ساعة كاملة.
        if (session_status() === PHP_SESSION_ACTIVE) {
            $schemaCache = $_SESSION['_ticket_place_schema_v5'] ?? null;
            if (is_array($schemaCache)
                && (time() - (int)($schemaCache['ts'] ?? 0)) < 3600
                && isset($schemaCache['flags']) && is_array($schemaCache['flags'])) {
                self::$hasLabColumn = !empty($schemaCache['flags']['lab']);
                self::$hasClassroomColumn = !empty($schemaCache['flags']['classroom']);
                self::$hasLabsTable = !empty($schemaCache['flags']['labs']);
                self::$hasClassroomsTable = !empty($schemaCache['flags']['classrooms']);
                self::$hasTicketPlacesTable = !empty($schemaCache['flags']['places']);
                self::$hasReporterColumns = !empty($schemaCache['flags']['reporter']);
                self::$hasBeneficiaryColumn = !empty($schemaCache['flags']['beneficiary']);
                self::$hasManagerEscalationColumns = !empty($schemaCache['flags']['mgr_esc']);
                self::$hasClosureApprovalColumns = !empty($schemaCache['flags']['closure_approval']);
                self::$hasOnHoldColumns = !empty($schemaCache['flags']['on_hold']);
                self::$hasClosureRejectedColumn = !empty($schemaCache['flags']['closure_rejected']);
                return;
            }
        }
        try {
            $this->db->query("SHOW COLUMNS FROM `tickets`");
            $cols = array_map(fn($r) => (string)($r->Field ?? ''), $this->db->resultSet() ?: []);
            foreach (['lab_id', 'classroom_id'] as $col) {
                if (!in_array($col, $cols, true)) {
                    $this->db->query("ALTER TABLE `tickets` ADD COLUMN `{$col}` INT UNSIGNED NULL");
                    $this->db->execute();
                    $cols[] = $col;
                }
            }
            self::$hasLabColumn = in_array('lab_id', $cols, true);
            self::$hasClassroomColumn = in_array('classroom_id', $cols, true);
            foreach (['labs' => 'hasLabsTable', 'classrooms' => 'hasClassroomsTable'] as $table => $prop) {
                $this->db->query("SHOW TABLES LIKE :t");
                $this->db->bind(':t', $table);
                self::$$prop = (bool)$this->db->single();
            }
            if (self::$hasLabColumn) {
                $this->db->query("SHOW INDEX FROM `tickets` WHERE Key_name = 'idx_ticket_lab'");
                if (!$this->db->single()) { $this->db->query("ALTER TABLE `tickets` ADD INDEX `idx_ticket_lab` (`lab_id`)"); $this->db->execute(); }
            }
            if (self::$hasClassroomColumn) {
                $this->db->query("SHOW INDEX FROM `tickets` WHERE Key_name = 'idx_ticket_classroom'");
                if (!$this->db->single()) { $this->db->query("ALTER TABLE `tickets` ADD INDEX `idx_ticket_classroom` (`classroom_id`)"); $this->db->execute(); }
            }
            // بلاغات الباركود: بريد/جوال المبلّغ ومصدر التذكرة (بدون حساب بالموقع)
            foreach (['reporter_email' => 'VARCHAR(190) NULL', 'reporter_phone' => 'VARCHAR(50) NULL', 'source' => "VARCHAR(50) NOT NULL DEFAULT ''"] as $col => $def) {
                if (!in_array($col, $cols, true)) {
                    $this->db->query("ALTER TABLE `tickets` ADD COLUMN `{$col}` {$def}");
                    $this->db->execute();
                    $cols[] = $col;
                }
            }
            self::$hasReporterColumns = in_array('reporter_email', $cols, true);
            if (!in_array('beneficiary_id', $cols, true)) {
                $this->db->query("ALTER TABLE `tickets` ADD COLUMN `beneficiary_id` INT UNSIGNED NULL, ADD INDEX `idx_ticket_beneficiary` (`beneficiary_id`)");
                $this->db->execute();
                $cols[] = 'beneficiary_id';
            }
            self::$hasBeneficiaryColumn = in_array('beneficiary_id', $cols, true);
            // تصعيد البلاغ المتأخر للمدير المباشر للمسؤول
            foreach (['manager_escalated_to' => 'INT UNSIGNED NULL',
                      'manager_escalated_at' => 'DATETIME NULL'] as $col => $def) {
                if (!in_array($col, $cols, true)) {
                    $this->db->query("ALTER TABLE `tickets` ADD COLUMN `{$col}` {$def}");
                    $this->db->execute();
                    $cols[] = $col;
                }
            }
            self::$hasManagerEscalationColumns = in_array('manager_escalated_to', $cols, true)
                && in_array('manager_escalated_at', $cols, true);
            if (self::$hasManagerEscalationColumns) {
                $this->db->query("SHOW INDEX FROM `tickets` WHERE Key_name = 'idx_ticket_mgr_esc'");
                if (!$this->db->single()) { $this->db->query("ALTER TABLE `tickets` ADD INDEX `idx_ticket_mgr_esc` (`manager_escalated_to`)"); $this->db->execute(); }
            }
            // اعتماد المدير المباشر لإغلاق البلاغات العاجلة:
            // يبقى البلاغ مفتوحاً حتى القرار، فلا تتأثر العدّادات
            // أو التقييم أو تنبيهات صيانة طلبات الاستخدام قبل الاعتماد.
            foreach (['closure_approval_manager_id' => 'INT UNSIGNED NULL',
                      'closure_requested_by' => 'INT UNSIGNED NULL',
                      'closure_requested_at' => 'DATETIME NULL',
                      'closure_target_status' => 'VARCHAR(20) NULL',
                      'closure_decision_by' => 'INT UNSIGNED NULL',
                      'closure_decision_by_name' => "VARCHAR(190) NOT NULL DEFAULT ''",
                      'closure_decision_at' => 'DATETIME NULL',
                      'closure_decision_reason' => "VARCHAR(500) NOT NULL DEFAULT ''",
                      'closure_solution' => 'TEXT NULL',
                      'closure_solution_by' => 'INT UNSIGNED NULL',
                      'closure_solution_at' => 'DATETIME NULL'] as $col => $def) {
                if (!in_array($col, $cols, true)) {
                    $this->db->query("ALTER TABLE `tickets` ADD COLUMN `{$col}` {$def}");
                    $this->db->execute();
                    $cols[] = $col;
                }
            }
            self::$hasClosureApprovalColumns = in_array('closure_approval_manager_id', $cols, true)
                && in_array('closure_requested_by', $cols, true)
                && in_array('closure_requested_at', $cols, true)
                && in_array('closure_target_status', $cols, true);
            if (self::$hasClosureApprovalColumns) {
                $this->db->query("SHOW INDEX FROM `tickets` WHERE Key_name = 'idx_ticket_closure_approval'");
                if (!$this->db->single()) { $this->db->query("ALTER TABLE `tickets` ADD INDEX `idx_ticket_closure_approval` (`closure_approval_manager_id`)"); $this->db->execute(); }
            }
            // التعليق (On Hold): بداية التعليق الحالي + مجموع ثواني
            // التعليقات السابقة، فلا يقفز البلاغ متأخراً فور فكّه.
            // ورفض الإغلاق: علامة وقت تبقي حالة العرض «مرفوض
            // الإغلاق» حتى إجراء تالٍ يصفّرها (السبب بقرار الإغلاق).
            $rejectedColumnNew = !in_array('closure_rejected_at', $cols, true);
            foreach (['on_hold_since' => 'DATETIME NULL',
                      'on_hold_seconds' => 'BIGINT UNSIGNED NOT NULL DEFAULT 0',
                      'closure_rejected_at' => 'DATETIME NULL'] as $col => $def) {
                if (!in_array($col, $cols, true)) {
                    $this->db->query("ALTER TABLE `tickets` ADD COLUMN `{$col}` {$def}");
                    $this->db->execute();
                    $cols[] = $col;
                }
            }
            self::$hasOnHoldColumns = in_array('on_hold_since', $cols, true)
                && in_array('on_hold_seconds', $cols, true);
            self::$hasClosureRejectedColumn = in_array('closure_rejected_at', $cols, true);
            if ($rejectedColumnNew && self::$hasClosureRejectedColumn
                && self::$hasClosureApprovalColumns) {
                // رفض سابق لإضافة العمود: بلاغ مفتوح بقرار وسبب وبدون
                // طلب قائم = مرفوض الإغلاق (الاعتماد يغلق البلاغ).
                try {
                    $this->db->query("UPDATE `tickets`
                        SET closure_rejected_at = closure_decision_at
                        WHERE closure_rejected_at IS NULL
                          AND closure_decision_at IS NOT NULL
                          AND COALESCE(closure_decision_reason, '') <> ''
                          AND closure_approval_manager_id IS NULL
                          AND " . self::openStatusSql('status'));
                    $this->db->execute();
                } catch (Throwable $e) {
                    error_log('[Ticket closure_rejected backfill] ' . $e->getMessage());
                }
            }
            $this->ensureClosureHistoryTable();
            if (self::$hasReporterColumns) {
                $this->db->query("SHOW INDEX FROM `tickets` WHERE Key_name = 'idx_ticket_reporter_email'");
                if (!$this->db->single()) { $this->db->query("ALTER TABLE `tickets` ADD INDEX `idx_ticket_reporter_email` (`reporter_email`)"); $this->db->execute(); }
            }
            $this->ensureTicketPlacesTable();
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_ticket_place_schema_v5'] = [
                    'ts' => time(),
                    'flags' => [
                        'lab' => self::$hasLabColumn,
                        'classroom' => self::$hasClassroomColumn,
                        'labs' => self::$hasLabsTable,
                        'classrooms' => self::$hasClassroomsTable,
                        'places' => self::$hasTicketPlacesTable,
                        'reporter' => self::$hasReporterColumns,
                        'beneficiary' => self::$hasBeneficiaryColumn,
                        'mgr_esc' => self::$hasManagerEscalationColumns,
                        'closure_approval' => self::$hasClosureApprovalColumns,
                        'on_hold' => self::$hasOnHoldColumns,
                        'closure_rejected' => self::$hasClosureRejectedColumn,
                    ],
                ];
            }
        } catch (Throwable $e) {
            error_log('[Ticket::ensurePlaceColumns] ' . $e->getMessage());
        }
    }

    /**
     * جدول ربط التذكرة بعدة أماكن (معامل وقاعات معاً) مع حالة لكل مكان.
     * يُنشأ تلقائياً، وتُرحَّل إليه قيم lab_id/classroom_id القديمة مرة واحدة
     * (INSERT IGNORE + NOT EXISTS = آمن عند التكرار، ولا يكتب شيئاً إن اكتمل الترحيل).
     * عمودا lab_id/classroom_id يبقيان متزامنين مع أول معمل/قاعة للتوافق.
     */
    private function ensureTicketPlacesTable(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS `ticket_places` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `ticket_id` INT UNSIGNED NOT NULL,
            `place_type` VARCHAR(20) NOT NULL,
            `place_id` INT UNSIGNED NOT NULL,
            `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_ticket_place` (`ticket_id`, `place_type`, `place_id`),
            KEY `idx_tp_place` (`place_type`, `place_id`),
            KEY `idx_tp_ticket` (`ticket_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $this->db->execute();
        self::$hasTicketPlacesTable = true;

        if (self::$hasLabColumn) {
            $this->db->query("INSERT IGNORE INTO `ticket_places` (ticket_id, place_type, place_id)
                SELECT t.id, 'lab', t.lab_id FROM `tickets` t
                WHERE t.lab_id IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM `ticket_places` tp
                                  WHERE tp.ticket_id = t.id AND tp.place_type = 'lab' AND tp.place_id = t.lab_id)");
            $this->db->execute();
        }
        if (self::$hasClassroomColumn) {
            $this->db->query("INSERT IGNORE INTO `ticket_places` (ticket_id, place_type, place_id)
                SELECT t.id, 'classroom', t.classroom_id FROM `tickets` t
                WHERE t.classroom_id IS NOT NULL
                  AND NOT EXISTS (SELECT 1 FROM `ticket_places` tp
                                  WHERE tp.ticket_id = t.id AND tp.place_type = 'classroom' AND tp.place_id = t.classroom_id)");
            $this->db->execute();
        }
    }

    /** تطبيع قائمة أماكن [['type'=>'lab'|'classroom'|'warehouse'|'office','id'=>int],...] مع إزالة التكرار */
    public static function normalizePlaces(array $places): array
    {
        $out = [];
        $seen = [];
        foreach ($places as $p) {
            $type = is_array($p) ? (string)($p['type'] ?? $p['place_type'] ?? '') : '';
            $id = is_array($p) ? (int)($p['id'] ?? $p['place_id'] ?? 0) : 0;
            if (!in_array($type, ['lab', 'classroom', 'warehouse', 'office'], true) || $id <= 0) continue;
            $key = $type . ':' . $id;
            if (isset($seen[$key])) continue;
            $seen[$key] = true;
            $out[] = ['type' => $type, 'id' => $id];
        }
        return $out;
    }

    /** أول معمل وأول قاعة من قائمة الأماكن (لعمودي التوافق lab_id/classroom_id) */
    public static function firstPlaceIds(array $places): array
    {
        $labId = null;
        $classroomId = null;
        foreach (self::normalizePlaces($places) as $p) {
            if ($p['type'] === 'lab' && $labId === null) $labId = $p['id'];
            if ($p['type'] === 'classroom' && $classroomId === null) $classroomId = $p['id'];
        }
        return [$labId, $classroomId];
    }

    private function insertTicketPlaces(int $ticketId, array $places): void
    {
        if (!self::$hasTicketPlacesTable || $ticketId <= 0) return;
        foreach (self::normalizePlaces($places) as $p) {
            try {
                $this->db->query("INSERT IGNORE INTO `ticket_places` (ticket_id, place_type, place_id, status)
                                  VALUES (:tid, :ptype, :pid, 'pending')");
                $this->db->bind(':tid', $ticketId);
                $this->db->bind(':ptype', $p['type']);
                $this->db->bind(':pid', $p['id']);
                $this->db->execute();
            } catch (Throwable $e) {
                error_log('[Ticket::insertTicketPlaces] ' . $e->getMessage());
            }
        }
    }

    /**
     * تطبيع نوع مكان مخزّن/مرسل لصيغته الرسمية. القاعات والمستودعات
     * والمكاتب صفوف بنفس جدول classrooms، فإعادة تصنيف مكان (قاعة 9
     * صارت مستودعاً مثلاً) قد تترك صف الربط بالنوع القديم؛ النوع
     * الفعلي يؤخذ من صف المكان نفسه، وصف الربط يتصلّح عند التعليم.
     * 'warehouses_offices' ترجع كما هي: عائلة بلا نوع محدد بعد.
     */
    private static function normalizeTicketPlaceType($type): ?string
    {
        $key = strtolower(trim((string)$type));
        $map = [
            'lab' => 'lab', 'labs' => 'lab',
            'classroom' => 'classroom', 'classrooms' => 'classroom',
            'room' => 'classroom',
            'warehouse' => 'warehouse', 'warehouses' => 'warehouse',
            'office' => 'office', 'offices' => 'office',
            'warehouses_offices' => 'warehouses_offices',
            'warehouse_office' => 'warehouses_offices',
        ];
        return $map[$key] ?? null;
    }

    /** نوع صف classrooms الفعلي الحالي، أو null إن غاب الصف/العمود */
    private function actualClassroomPlaceType(int $placeId): ?string
    {
        if ($placeId <= 0 || !self::$hasClassroomsTable
            || !$this->columnExists('classrooms', 'place_type')) {
            return null;
        }
        try {
            $this->db->query("SELECT place_type FROM classrooms WHERE id = :id LIMIT 1");
            $this->db->bind(':id', $placeId);
            $row = $this->db->single();
            $type = self::normalizeTicketPlaceType($row->place_type ?? '');
            return in_array($type, ['classroom', 'warehouse', 'office'], true) ? $type : null;
        } catch (Throwable $e) {
            error_log('[Ticket::actualClassroomPlaceType] ' . $e->getMessage());
            return null;
        }
    }

    /**
     * جدول الربط جاهز؟ علم الجلسة المخزّن قد يقول «لا» من فحص قديم
     * قبل إنشاء الجدول، فالزر كان يفشل بصمت رغم عرض المكان من
     * العمود القديم. نعيد محاولة الإنشاء مرة عند التعليم نفسه.
     */
    private function ensureTicketPlacesAvailable(): bool
    {
        if (self::$hasTicketPlacesTable) return true;
        try {
            $this->ensureTicketPlacesTable();
        } catch (Throwable $e) {
            error_log('[Ticket::ensureTicketPlacesAvailable] ' . $e->getMessage());
            return false;
        }
        if (self::$hasTicketPlacesTable
            && session_status() === PHP_SESSION_ACTIVE
            && isset($_SESSION['_ticket_place_schema_v5']['flags'])
            && is_array($_SESSION['_ticket_place_schema_v5']['flags'])) {
            $_SESSION['_ticket_place_schema_v5']['flags']['places'] = true;
        }
        return self::$hasTicketPlacesTable;
    }

    /**
     * أماكن مجموعة تذاكر دفعة واحدة: [ticket_id => [place,...]]
     * كل مكان: junction_id, place_type, place_id, status, name, campus, building, location_id, label
     */
    public function getPlacesForTickets(array $ticketIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ticketIds), fn($v) => $v > 0)));
        if ($ids === [] || !self::$hasTicketPlacesTable) return [];
        $placeholders = [];
        $binds = [];
        foreach ($ids as $i => $id) {
            $placeholders[] = ':tp_tid' . $i;
            $binds[':tp_tid' . $i] = $id;
        }
        $labJoin = self::$hasLabsTable
            ? " LEFT JOIN labs lb ON tp.place_type IN ('lab', 'labs') AND lb.id = tp.place_id" : '';
        // القاعات والمستودعات والمكاتب بنفس الجدول وبنفس فضاء
        // المعرفات: الربط بالمعرف فقط بدون شرط نوع الصف، لأن مكاناً
        // أعيد تصنيفه (قاعة ← مستودع/مكتب) قد يبقى صف ربطه بالنوع
        // القديم، وشرط النوع كان يخفي اسمه ويكسر زر «علّمه إنه خلص».
        // النوع المعروض/المرسل هو نوع الصف الفعلي الحالي تحت.
        $hasPlaceTypeCol = self::$hasClassroomsTable && $this->columnExists('classrooms', 'place_type');
        $roomJoin = self::$hasClassroomsTable
            ? " LEFT JOIN classrooms cr ON tp.place_type NOT IN ('lab', 'labs') AND cr.id = tp.place_id" : '';
        $labLoc = (self::$hasLabsTable && $this->columnExists('labs', 'location_id')) ? "lb.location_id AS lab_location_id," : "NULL AS lab_location_id,";
        $roomLoc = (self::$hasClassroomsTable && $this->columnExists('classrooms', 'location_id')) ? "cr.location_id AS classroom_location_id," : "NULL AS classroom_location_id,";
        $labCols = self::$hasLabsTable ? "lb.name AS lab_name, lb.campus AS lab_campus, {$labLoc}" : "NULL AS lab_name, NULL AS lab_campus, NULL AS lab_location_id,";
        $roomTypeCol = $hasPlaceTypeCol ? "cr.place_type AS classroom_actual_type" : "NULL AS classroom_actual_type";
        $roomCols = self::$hasClassroomsTable
            ? "cr.name AS classroom_name, cr.campus AS classroom_campus, cr.building AS classroom_building, {$roomLoc} {$roomTypeCol}"
            : "NULL AS classroom_name, NULL AS classroom_campus, NULL AS classroom_building, NULL AS classroom_location_id, NULL AS classroom_actual_type";
        try {
            $this->db->query("SELECT tp.id AS junction_id, tp.ticket_id, tp.place_type, tp.place_id, tp.status,
                                     {$labCols} {$roomCols}
                              FROM ticket_places tp {$labJoin} {$roomJoin}
                              WHERE tp.ticket_id IN (" . implode(',', $placeholders) . ")
                              ORDER BY tp.ticket_id ASC, (tp.place_type = 'classroom') ASC, tp.id ASC");
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Ticket::getPlacesForTickets] ' . $e->getMessage());
            return [];
        }
        $map = [];
        $seenAt = [];
        foreach ($rows as $r) {
            $storedType = self::normalizeTicketPlaceType($r->place_type ?? '');
            $isLab = $storedType === 'lab';
            // النوع الفعلي من صف المكان يغلب نوع الربط القديم، فمكان
            // أعيد تصنيفه يطلع بمجموعته الصحيحة وبزر يطابق الخادم
            $actualType = self::normalizeTicketPlaceType($r->classroom_actual_type ?? '');
            $placeType = $isLab ? 'lab'
                : (in_array($actualType, ['classroom', 'warehouse', 'office'], true) ? $actualType
                    : (in_array($storedType, ['classroom', 'warehouse', 'office'], true) ? $storedType
                        : 'classroom'));
            $name = $isLab ? (string)($r->lab_name ?? '') : (string)($r->classroom_name ?? '');
            $campus = $isLab ? (string)($r->lab_campus ?? '') : (string)($r->classroom_campus ?? '');
            $building = $isLab ? '' : (string)($r->classroom_building ?? '');
            if ($name === '') $name = '#' . (int)$r->place_id;
            $label = trim($campus) !== '' ? trim($campus) . ' - ' : '';
            if (trim($building) !== '') $label .= trim($building) . ' - ';
            $label .= trim($name);
            $locRaw = $isLab ? ($r->lab_location_id ?? null) : ($r->classroom_location_id ?? null);
            $place = (object)[
                'junction_id' => (int)$r->junction_id,
                'ticket_id' => (int)$r->ticket_id,
                'place_type' => $placeType,
                'place_id' => (int)$r->place_id,
                'status' => (($r->status ?? '') === 'done') ? 'done' : 'pending',
                'name' => $name,
                'campus' => $campus,
                'building' => $building,
                'location_id' => ($locRaw !== null && (int)$locRaw > 0) ? (int)$locRaw : null,
                'label' => $label,
            ];
            // نفس المكان الفيزيائي قد له صفا ربط بنوعين (قبل/بعد إعادة
            // التصنيف): يطلع مرة وحدة، و«خلص» بأي صف تعني خلص،
            // والتعليم تحت يوحّد الصفوف بصف واحد بالنوع الفعلي
            $dedupeKey = (int)$r->ticket_id . ':' . ($isLab ? 'lab' : 'room')
                . ':' . (int)$r->place_id;
            if (isset($seenAt[$dedupeKey])) {
                $kept = $map[(int)$r->ticket_id][$seenAt[$dedupeKey]];
                if ($place->status === 'done') $kept->status = 'done';
                if ($storedType === $placeType && $kept->junction_id !== $place->junction_id) {
                    $kept->junction_id = $place->junction_id;
                }
                continue;
            }
            $seenAt[$dedupeKey] = count($map[(int)$r->ticket_id] ?? []);
            $map[(int)$r->ticket_id][] = $place;
        }
        return $map;
    }

    /** إرفاق ->places بكل تذكرة (مع بديل من عمودي lab_id/classroom_id إن غاب الربط) */
    public function attachPlaces(array $tickets): array
    {
        if ($tickets === []) return $tickets;
        $map = $this->getPlacesForTickets(array_map(fn($t) => (int)($t->id ?? 0), $tickets));
        foreach ($tickets as $t) {
            $places = $map[(int)($t->id ?? 0)] ?? [];
            if ($places === []) {
                if (!empty($t->lab_id)) {
                    $label = trim((string)($t->lab_campus ?? '')) !== '' ? trim((string)$t->lab_campus) . ' - ' : '';
                    $label .= trim((string)($t->lab_name ?? ('#' . (int)$t->lab_id)));
                    $places[] = (object)['junction_id' => null, 'ticket_id' => (int)$t->id, 'place_type' => 'lab',
                        'place_id' => (int)$t->lab_id, 'status' => 'pending', 'name' => (string)($t->lab_name ?? ''),
                        'campus' => (string)($t->lab_campus ?? ''), 'building' => '',
                        'location_id' => !empty($t->lab_location_id) ? (int)$t->lab_location_id : null, 'label' => $label];
                }
                if (!empty($t->classroom_id)) {
                    $label = trim((string)($t->classroom_campus ?? '')) !== '' ? trim((string)$t->classroom_campus) . ' - ' : '';
                    if (trim((string)($t->classroom_building ?? '')) !== '') $label .= trim((string)$t->classroom_building) . ' - ';
                    $label .= trim((string)($t->classroom_name ?? ('#' . (int)$t->classroom_id)));
                    // العمود القديم قد يشير لمكان أعيد تصنيفه مستودعاً/مكتباً:
                    // نوعه الفعلي هو المعروض والمرسل، لا «قاعة» ثابتة
                    $legacyType = self::normalizeTicketPlaceType($t->classroom_place_type ?? '');
                    if (!in_array($legacyType, ['classroom', 'warehouse', 'office'], true)) {
                        $legacyType = 'classroom';
                    }
                    $places[] = (object)['junction_id' => null, 'ticket_id' => (int)$t->id, 'place_type' => $legacyType,
                        'place_id' => (int)$t->classroom_id, 'status' => 'pending', 'name' => (string)($t->classroom_name ?? ''),
                        'campus' => (string)($t->classroom_campus ?? ''), 'building' => (string)($t->classroom_building ?? ''),
                        'location_id' => !empty($t->classroom_location_id) ? (int)$t->classroom_location_id : null, 'label' => $label];
                }
            }
            $t->places = $places;
            $t->places_total = count($places);
            $t->places_done = count(array_filter($places, fn($p) => ($p->status ?? '') === 'done'));
        }
        return $tickets;
    }

    public function getPlacesForTicket(int $ticketId): array
    {
        $map = $this->getPlacesForTickets([$ticketId]);
        return $map[$ticketId] ?? [];
    }

    /**
     * تعليم مكان في تذكرة كمنجز/قيد الانتظار (والتراجع نفس الطريق
     * بحالة pending). يرجع صف المكان بعد التحديث أو null إن لم يكن
     * المكان مرتبطاً بالتذكرة أصلاً (ربط أو عمود قديم).
     *
     * المطابقة لا تعتمد على تطابق النوع المرسل مع نوع صف الربط:
     * مكان أعيد تصنيفه (قاعة 9 بمبنى 8 صارت مستودعاً/مكتباً/معملاً
     * بمسار ما نقل الروابط) قد يبقى ربطه بالنوع القديم، فالتحديث
     * بشرط النوع كان يطابق صفر صف ويرجع «مو مربوط» والزر ما يشتغل.
     * هنا نطابق بمعرّف صف الربط إن وصل، أو بأي نوع من عائلة المكان
     * نفسها (قاعة/مستودع/مكتب بجدول واحد)، ثم نوحّد الصفوف بصف
     * واحد بالنوع الفعلي الحالي والحالة المطلوبة.
     */
    public function setPlaceStatus(int $ticketId, string $placeType, int $placeId, string $status, int $junctionId = 0)
    {
        if ($ticketId <= 0 || ($placeId <= 0 && $junctionId <= 0)) return null;
        $postedType = self::normalizeTicketPlaceType($placeType);
        if ($postedType === null && $junctionId <= 0) return null;
        $status = $status === 'done' ? 'done' : 'pending';
        if (!$this->ensureTicketPlacesAvailable()) return null;
        $pdo = $this->db->getConnection();
        $ownTx = $pdo instanceof PDO && !$pdo->inTransaction();
        try {
            // صفوف الربط المرشحة: بمعرّف الربط نفسه، أو بنفس المعرف
            // وأي نوع من عائلة المكان المرسلة
            $familyTypes = $postedType === 'lab'
                ? ['lab', 'labs']
                : ['classroom', 'classrooms', 'room', 'warehouse', 'warehouses',
                   'office', 'offices', 'warehouses_offices', 'warehouse_office'];
            $conds = [];
            $binds = [':tid' => $ticketId];
            if ($junctionId > 0) {
                $conds[] = 'id = :jid';
                $binds[':jid'] = $junctionId;
            }
            if ($placeId > 0 && $postedType !== null) {
                $placeholders = [];
                foreach ($familyTypes as $i => $familyType) {
                    $placeholders[] = ':ft' . $i;
                    $binds[':ft' . $i] = $familyType;
                }
                $conds[] = '(place_id = :pid AND LOWER(TRIM(place_type)) IN ('
                    . implode(',', $placeholders) . '))';
                $binds[':pid'] = $placeId;
            }
            if ($conds === []) return null;
            $this->db->query("SELECT id, place_type, place_id, status FROM `ticket_places`
                              WHERE ticket_id = :tid AND (" . implode(' OR ', $conds) . ")
                              ORDER BY id ASC");
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            $rows = $this->db->resultSet() ?: [];

            // صف الربط المرسل معرّفه هو المرجع لو اختلف المعرف/النوع
            // المرسل عنه (نموذج قديم قبل إعادة التصنيف مثلاً)
            $junctionRow = null;
            foreach ($rows as $row) {
                if ((int)$row->id === $junctionId) { $junctionRow = $row; break; }
            }
            if ($junctionRow !== null) {
                $placeId = (int)$junctionRow->place_id;
                if ($postedType === null) {
                    $postedType = self::normalizeTicketPlaceType($junctionRow->place_type ?? '');
                }
            }
            if ($placeId <= 0) return null;
            $isLab = $postedType === 'lab'
                || ($junctionRow !== null
                    && self::normalizeTicketPlaceType($junctionRow->place_type ?? '') === 'lab');

            // صفوف نفس المكان الفيزيائي بس: المعمل بجدوله، وبقية
            // الأنواع بجدول classrooms وبنفس فضاء المعرفات
            $placeRows = [];
            foreach ($rows as $row) {
                if ((int)$row->place_id !== $placeId) continue;
                $rowIsLab = self::normalizeTicketPlaceType($row->place_type ?? '') === 'lab';
                if ($rowIsLab === $isLab) $placeRows[] = $row;
            }

            // النوع الفعلي الحالي يغلب المرسل والمخزّن معاً
            $effectiveType = $isLab ? 'lab' : $this->actualClassroomPlaceType($placeId);
            if ($effectiveType === null) {
                $effectiveType = in_array($postedType, ['classroom', 'warehouse', 'office'], true)
                    ? $postedType : null;
            }
            if ($effectiveType === null && $placeRows !== []) {
                foreach ($placeRows as $row) {
                    $rowType = self::normalizeTicketPlaceType($row->place_type ?? '');
                    if (in_array($rowType, ['classroom', 'warehouse', 'office'], true)) {
                        $effectiveType = $rowType;
                        break;
                    }
                }
            }
            if ($effectiveType === null) $effectiveType = 'classroom';

            if ($ownTx) $this->db->beginTransaction();
            if ($placeRows === []) {
                // لا صف ربط: الارتباط بالعمود القديم فقط (ترحيل لم
                // يصل، أو مستودع/مكتب ما انمسح classroom_id عنه).
                // بلا دليل ارتباط ما ننشئ ربطاً من طلب مرسل وحده.
                $legacyCol = $isLab ? 'lab_id' : 'classroom_id';
                $hasLegacy = $isLab ? self::$hasLabColumn : self::$hasClassroomColumn;
                $linked = false;
                if ($hasLegacy) {
                    $this->db->query("SELECT `{$legacyCol}` AS legacy_id FROM tickets WHERE id = :tid LIMIT 1");
                    $this->db->bind(':tid', $ticketId);
                    $ticketRow = $this->db->single();
                    $linked = $ticketRow && (int)($ticketRow->legacy_id ?? 0) === $placeId;
                }
                if (!$linked) {
                    if ($ownTx) $this->db->rollBack();
                    return null;
                }
                $this->db->query("INSERT INTO `ticket_places` (ticket_id, place_type, place_id, status)
                                  VALUES (:tid, :ptype, :pid, :status)
                                  ON DUPLICATE KEY UPDATE status = VALUES(status)");
                $this->db->bind(':tid', $ticketId);
                $this->db->bind(':ptype', $effectiveType);
                $this->db->bind(':pid', $placeId);
                $this->db->bind(':status', $status);
                $this->db->execute();
            } else {
                // صف باقٍ واحد: المطابق للنوع الفعلي أولاً، ثم المرسل
                // معرّفه، ثم الأقدم. البقية مكررات لنفس المكان بنوع
                // قديم تنحذف قبل التحديث حتى ما يصطدم المفتاح الفريد.
                $keeper = null;
                foreach ($placeRows as $row) {
                    if (self::normalizeTicketPlaceType($row->place_type ?? '') === $effectiveType) {
                        $keeper = $row;
                        break;
                    }
                }
                if ($keeper === null) {
                    $keeper = $placeRows[0];
                    foreach ($placeRows as $row) {
                        if ($junctionRow !== null && (int)$row->id === (int)$junctionRow->id) {
                            $keeper = $row;
                            break;
                        }
                    }
                }
                foreach ($placeRows as $row) {
                    if ((int)$row->id === (int)$keeper->id) continue;
                    $this->db->query("DELETE FROM `ticket_places` WHERE id = :id AND ticket_id = :tid");
                    $this->db->bind(':id', (int)$row->id);
                    $this->db->bind(':tid', $ticketId);
                    $this->db->execute();
                }
                $this->db->query("UPDATE `ticket_places`
                                  SET place_type = :ptype, place_id = :pid, status = :status
                                  WHERE id = :id AND ticket_id = :tid");
                $this->db->bind(':ptype', $effectiveType);
                $this->db->bind(':pid', $placeId);
                $this->db->bind(':status', $status);
                $this->db->bind(':id', (int)$keeper->id);
                $this->db->bind(':tid', $ticketId);
                $this->db->execute();
            }
            // مستودع/مكتب بلا عمود قديم: مؤشر القاعة القديم عنه ينمسح
            if (in_array($effectiveType, ['warehouse', 'office'], true)
                && self::$hasClassroomColumn) {
                $this->db->query("UPDATE tickets SET classroom_id = NULL
                                  WHERE id = :tid AND classroom_id = :pid");
                $this->db->bind(':tid', $ticketId);
                $this->db->bind(':pid', $placeId);
                $this->db->execute();
            }
            $this->db->query("UPDATE tickets SET updated_at = NOW() WHERE id = :id");
            $this->db->bind(':id', $ticketId);
            $this->db->execute();
            if ($ownTx) $this->db->commit();
            // مكان خلص أو رجع pending: حدّث تنبيهات أصحاب الحجوزات
            $this->syncBookingMaintenance($ticketId);

            foreach ($this->getPlacesForTicket($ticketId) as $p) {
                if ($p->place_type === $effectiveType && $p->place_id === $placeId) {
                    return $p;
                }
            }
            // الحفظ تم والقراءة الراجعة ما لقت الصف (جدول أماكن ناقص
            // مثلاً): نجاح التعليم ما ينقلب «مو مربوط» بالعرض
            return (object)[
                'junction_id' => $junctionId > 0 ? $junctionId : null,
                'ticket_id' => $ticketId,
                'place_type' => $effectiveType,
                'place_id' => $placeId,
                'status' => $status,
                'name' => '#' . $placeId,
                'campus' => '',
                'building' => '',
                'location_id' => null,
                'label' => '#' . $placeId,
            ];
        } catch (Throwable $e) {
            if ($ownTx && $pdo instanceof PDO && $pdo->inTransaction()) {
                try { $this->db->rollBack(); } catch (Throwable $ignored) {}
            }
            error_log('[Ticket::setPlaceStatus] ' . $e->getMessage());
        }
        return null;
    }

    /**
     * تذاكر مفتوحة لنفس الأماكن ونفس القسم (أو عنوان مشابه) — لتحذير التكرار.
     * يحترم نطاق المواقع/الصلاحيات مثل بقية القوائم. تحذير فقط، لا يمنع الإنشاء.
     */
    public function findOpenDuplicates(array $places, string $team, string $subject, int $limit = 20): array
    {
        $places = self::normalizePlaces($places);
        if ($places === []) return [];
        $binds = [];
        $placeConds = [];
        foreach ($places as $i => $p) {
            if (self::$hasTicketPlacesTable) {
                $placeConds[] = "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id AND tp.place_type = :dup_pt{$i} AND tp.place_id = :dup_pid{$i})";
                $binds[':dup_pt' . $i] = $p['type'];
                $binds[':dup_pid' . $i] = $p['id'];
            }
            $legacyCol = $p['type'] === 'lab' ? 'lab_id' : 'classroom_id';
            $hasLegacy = $p['type'] === 'lab' ? self::$hasLabColumn
                : ($p['type'] === 'classroom' ? self::$hasClassroomColumn : false);
            if ($hasLegacy) {
                $placeConds[] = "t.{$legacyCol} = :dup_leg{$i}";
                $binds[':dup_leg' . $i] = $p['id'];
            }
        }
        if ($placeConds === []) return [];

        $matchConds = [];
        if (trim($team) !== '') {
            $teamCodes = function_exists('ticketDepartmentLegacyCodes')
                ? ticketDepartmentLegacyCodes(trim($team)) : [trim($team)];
            $teamHolders = [];
            foreach ($teamCodes as $i => $teamCode) {
                $teamHolders[] = ':dup_team' . $i;
                $binds[':dup_team' . $i] = $teamCode;
            }
            $matchConds[] = "LOWER(COALESCE(t.team, '')) IN ("
                . implode(',', $teamHolders) . ')';
        }
        $words = preg_split('/[^\p{L}\p{N}]+/u', trim($subject)) ?: [];
        $stopwords = ['بلاغ', 'مشكلة', 'تذكرة', 'report', 'issue', 'ticket', 'problem', 'the', 'and', 'for'];
        $keywords = [];
        foreach ($words as $w) {
            $lw = mb_strtolower($w);
            if (mb_strlen($w) >= 3 && !in_array($lw, $stopwords, true) && !in_array($lw, $keywords, true)) $keywords[] = $lw;
            if (count($keywords) >= 5) break;
        }
        if ($keywords !== []) {
            // تشابه العنوان = تطابق كلمتين على الأقل (واحدة إن لم يوجد غيرها) لتقليل الضجيج
            $likes = [];
            foreach ($keywords as $i => $kw) {
                $likes[] = "(t.subject LIKE :dup_kw{$i})";
                $binds[':dup_kw' . $i] = Database::likeContains($kw);
            }
            $matchConds[] = '(' . implode(' + ', $likes) . ') >= ' . (count($keywords) >= 2 ? 2 : 1);
        }
        if ($matchConds === []) return [];

        $scope = $this->buildRbacScopeSql($binds, 'rb_dup');
        $sql = "SELECT t.id, t.ticket_no, t.subject, t.status, t.team, t.created_at,
                       " . (self::$hasLabColumn ? "t.lab_id," : "NULL AS lab_id,") . "
                       " . (self::$hasClassroomColumn ? "t.classroom_id" : "NULL AS classroom_id") . "
                FROM tickets t
                LEFT JOIN assets a ON t.asset_id = a.id
                WHERE " . self::openStatusSql() . "
                  AND (" . implode(' OR ', $placeConds) . ")
                  AND (" . implode(' OR ', $matchConds) . ")
                  {$scope}
                ORDER BY t.created_at DESC
                LIMIT :dup_limit";
        $binds[':dup_limit'] = max(1, min(50, $limit));
        try {
            $this->db->query($sql);
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Ticket::findOpenDuplicates] ' . $e->getMessage());
            return [];
        }
        if ($rows !== []) $this->attachPlaces($rows);
        return $rows;
    }

    /**
     * كلمات موضوع البلاغ الدالة على المشكلة/الجهاز، بدون كلمات عامة.
     * «ال» تنشال من أول الكلمة حتى تتطابق «البروجكتر» مع «بروجكتر».
     */
    public static function subjectKeywords(string $subject): array
    {
        $subject = (string)preg_replace('/\p{Mn}+/u', '', mb_strtolower(trim($subject)));
        $stopwords = [
            'بلاغ', 'مشكلة', 'تذكرة', 'طلب', 'صيانة', 'عطل', 'عطلان', 'خربان',
            'يعمل', 'شغال', 'يحتاج', 'اصلاح', 'إصلاح', 'في', 'من', 'الى', 'إلى',
            'على', 'عن', 'مع', 'لا', 'ما', 'هو', 'هي', 'هذا', 'هذه', 'عند',
            'بعد', 'قبل', 'كل', 'اي', 'أي', 'تم', 'يتم', 'كون', 'ذو', 'ذات',
            'report', 'issue', 'ticket', 'problem', 'request', 'broken',
            'not', 'working', 'the', 'and', 'for', 'with', 'from', 'this',
        ];
        $keywords = [];
        foreach (preg_split('/[^\p{L}\p{N}]+/u', $subject) ?: [] as $word) {
            $word = trim($word);
            if (mb_strlen($word) > 4 && mb_substr($word, 0, 2) === 'ال') {
                $word = mb_substr($word, 2);
            }
            if (mb_strlen($word) < 3 || in_array($word, $stopwords, true)
                || in_array($word, $keywords, true)) {
                continue;
            }
            $keywords[] = $word;
            if (count($keywords) >= 6) break;
        }
        return $keywords;
    }

    /**
     * مرشحون للبلاغات المرتبطة: نفس المكان أو الجهاز أو المبلّغ أو
     * موضوع مشابه. الاستعلام نفسه مقيد بنطاق المستخدم وعزل القسم
     * (buildRbacScopeSql: المحاضر بلاغاته بس، ومسؤول القسم قسمه بس)،
     * والكنترولر يعيد فحص كل مرشح بـ canAccessTicket قبل العرض،
     * فما يطلع بلاغ ما يقدر المستخدم يفتحه أصلاً.
     */
    public function getRelatedCandidates($ticket, array $places, array $keywords, int $limit = 60): array
    {
        $ticketId = (int)($ticket->id ?? 0);
        if ($ticketId <= 0) return [];
        $binds = [':rel_self' => $ticketId];
        $conds = [];
        $scoreParts = [];

        foreach (self::normalizePlaces($places) as $i => $p) {
            $placeConds = [];
            if (self::$hasTicketPlacesTable) {
                $placeConds[] = "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id AND tp.place_type = :rel_pt{$i} AND tp.place_id = :rel_pid{$i})";
                $binds[':rel_pt' . $i] = $p['type'];
                $binds[':rel_pid' . $i] = $p['id'];
            }
            $legacyCol = $p['type'] === 'lab' ? 'lab_id' : 'classroom_id';
            $hasLegacy = $p['type'] === 'lab' ? self::$hasLabColumn
                : ($p['type'] === 'classroom' ? self::$hasClassroomColumn : false);
            if ($hasLegacy) {
                $placeConds[] = "t.{$legacyCol} = :rel_leg{$i}";
                $binds[':rel_leg' . $i] = $p['id'];
            }
            if ($placeConds !== []) {
                $cond = '(' . implode(' OR ', $placeConds) . ')';
                $conds[] = $cond;
                $scoreParts[] = "({$cond} * 40)";
            }
        }

        if ((int)($ticket->asset_id ?? 0) > 0) {
            $conds[] = 't.asset_id = :rel_asset';
            $binds[':rel_asset'] = (int)$ticket->asset_id;
            $scoreParts[] = '((t.asset_id = :rel_asset) * 50)';
        }

        $reporterConds = [];
        if (self::$hasBeneficiaryColumn && (int)($ticket->beneficiary_id ?? 0) > 0) {
            $reporterConds[] = 't.beneficiary_id = :rel_beneficiary';
            $binds[':rel_beneficiary'] = (int)$ticket->beneficiary_id;
        }
        if (self::$hasReporterColumns && trim((string)($ticket->reporter_email ?? '')) !== '') {
            $reporterConds[] = "LOWER(t.reporter_email) = :rel_email";
            $binds[':rel_email'] = mb_strtolower(trim((string)$ticket->reporter_email));
        }
        if (self::$hasReporterColumns && trim((string)($ticket->reporter_phone ?? '')) !== '') {
            $reporterConds[] = 't.reporter_phone = :rel_phone';
            $binds[':rel_phone'] = trim((string)$ticket->reporter_phone);
        }
        if ((int)($ticket->created_by ?? 0) > 0) {
            $reporterConds[] = 't.created_by = :rel_creator';
            $binds[':rel_creator'] = (int)$ticket->created_by;
        }
        if ((int)($ticket->requested_for_user_id ?? 0) > 0) {
            $reporterConds[] = 't.requested_for_user_id = :rel_requested';
            $binds[':rel_requested'] = (int)$ticket->requested_for_user_id;
        }
        if ($reporterConds !== []) {
            $cond = '(' . implode(' OR ', $reporterConds) . ')';
            $conds[] = $cond;
            $scoreParts[] = "({$cond} * 25)";
        }

        $keywords = array_values(array_unique(array_filter(
            array_map(fn($k) => mb_strtolower(trim((string)$k)), $keywords),
            fn($k) => mb_strlen($k) >= 3
        )));
        if ($keywords !== []) {
            $likes = [];
            foreach (array_slice($keywords, 0, 6) as $i => $kw) {
                $likes[] = '(t.subject LIKE :rel_kw' . $i . ')';
                $binds[':rel_kw' . $i] = Database::likeContains($kw);
            }
            $threshold = count($likes) >= 2 ? 2 : 1;
            $conds[] = '((' . implode(' + ', $likes) . ') >= ' . $threshold . ')';
            $scoreParts[] = '((' . implode(' + ', $likes) . ') * 10)';
        }

        if ($conds === []) return [];

        $scope = $this->buildRbacScopeSql($binds, 'rb_rel');
        $scoreSql = $scoreParts !== [] ? implode(' + ', $scoreParts) : '0';
        $sql = "SELECT t.id, t.ticket_no, t.subject, t.status, t.priority, t.team,
                       t.created_at, t.updated_at, t.created_by,
                       t.requested_for_user_id, t.assigned_to, t.asset_id,
                       " . (self::$hasLabColumn ? 't.lab_id,' : 'NULL AS lab_id,') . "
                       " . (self::$hasClassroomColumn ? 't.classroom_id,' : 'NULL AS classroom_id,') . "
                       " . (self::$hasReporterColumns
                            ? 't.reporter_email, t.reporter_phone, t.source,'
                            : "'' AS reporter_email, '' AS reporter_phone, '' AS source,") . "
                       " . (self::$hasBeneficiaryColumn ? 't.beneficiary_id,' : 'NULL AS beneficiary_id,') . "
                       a.asset_tag, a.location_id AS asset_location_id,
                       " . $this->placeSelectSql() . "
                       ({$scoreSql}) AS related_score
                FROM tickets t
                LEFT JOIN assets a ON t.asset_id = a.id
                " . $this->placeJoinSql() . "
                WHERE t.id <> :rel_self
                  AND (" . implode(' OR ', $conds) . ")
                  {$scope}
                ORDER BY related_score DESC,
                         (" . self::closedStatusSql() . ") ASC,
                         t.created_at DESC
                LIMIT :rel_limit";
        $binds[':rel_limit'] = max(1, min(100, $limit));
        try {
            $this->db->query($sql);
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            $rows = $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Ticket::getRelatedCandidates] ' . $e->getMessage());
            return [];
        }
        if ($rows !== []) $this->attachPlaces($rows);
        return $rows;
    }

    private function placeSelectSql(): string
    {
        $labLoc = $this->columnExists('labs', 'location_id') ? "lb.location_id AS lab_location_id," : "NULL AS lab_location_id,";
        $roomLoc = $this->columnExists('classrooms', 'location_id') ? "cr.location_id AS classroom_location_id," : "NULL AS classroom_location_id,";
        $lab = (self::$hasLabColumn && self::$hasLabsTable)
            ? "lb.name AS lab_name, lb.campus AS lab_campus, {$labLoc}"
            : "NULL AS lab_name, NULL AS lab_campus, NULL AS lab_location_id,";
        $roomType = (self::$hasClassroomColumn && self::$hasClassroomsTable
                && $this->columnExists('classrooms', 'place_type'))
            ? "cr.place_type AS classroom_place_type,"
            : "NULL AS classroom_place_type,";
        $room = (self::$hasClassroomColumn && self::$hasClassroomsTable)
            ? "cr.name AS classroom_name, cr.campus AS classroom_campus, cr.building AS classroom_building, {$roomLoc} {$roomType}"
            : "NULL AS classroom_name, NULL AS classroom_campus, NULL AS classroom_building, NULL AS classroom_location_id, NULL AS classroom_place_type,";
        $counts = self::$hasTicketPlacesTable
            ? "(SELECT COUNT(*) FROM ticket_places tp WHERE tp.ticket_id = t.id) AS places_total,"
              . " (SELECT COUNT(*) FROM ticket_places tp WHERE tp.ticket_id = t.id AND tp.status = 'done') AS places_done,"
            : "0 AS places_total, 0 AS places_done,";
        return $lab . ' ' . $room . ' ' . $counts;
    }

    /** بحث نصي داخل أسماء كل أماكن التذكرة المرتبطة (يستخدم :q مثل بقية البحث) */
    private function placesSearchSql(): string
    {
        if (!self::$hasTicketPlacesTable) return '';
        $conds = [];
        if (self::$hasLabsTable) $conds[] = "(tp.place_type = 'lab' AND (plb.name LIKE :q OR plb.campus LIKE :q))";
        if (self::$hasClassroomsTable) $conds[] = "(tp.place_type = 'classroom' AND (pcr.name LIKE :q OR pcr.campus LIKE :q OR pcr.building LIKE :q))";
        if (self::$hasClassroomsTable) $conds[] = "(tp.place_type IN ('warehouse', 'office') AND (pwo.name LIKE :q OR pwo.campus LIKE :q OR pwo.building LIKE :q))";
        if ($conds === []) return '';
        $joins = (self::$hasLabsTable ? " LEFT JOIN labs plb ON plb.id = tp.place_id" : '')
               . (self::$hasClassroomsTable ? " LEFT JOIN classrooms pcr ON pcr.id = tp.place_id" : '')
               . (self::$hasClassroomsTable ? " LEFT JOIN classrooms pwo ON pwo.id = tp.place_id" : '');
        return " OR EXISTS (SELECT 1 FROM ticket_places tp {$joins} WHERE tp.ticket_id = t.id AND (" . implode(' OR ', $conds) . "))";
    }

    private function placeJoinSql(): string
    {
        $sql = '';
        if (self::$hasLabColumn && self::$hasLabsTable) $sql .= " LEFT JOIN labs lb ON lb.id = t.lab_id";
        if (self::$hasClassroomColumn && self::$hasClassroomsTable) $sql .= " LEFT JOIN classrooms cr ON cr.id = t.classroom_id";
        return $sql;
    }

    /** وجود عمود بجدول (مخزّن مؤقتاً) — لحماية SQL النطاق من مخططات قديمة */
    private function columnExists(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (isset(self::$columnExistsCache[$key])) {
            return self::$columnExistsCache[$key];
        }
        try {
            $this->db->query('SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
                              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table
                                AND COLUMN_NAME = :column LIMIT 1');
            $this->db->bind(':table', $table);
            $this->db->bind(':column', $column);
            return self::$columnExistsCache[$key] = (bool)$this->db->single();
        } catch (Throwable $e) {
            return self::$columnExistsCache[$key] = false;
        }
    }

    /** قائمة placeholders مربوطة للمواقع المسموحة (مفاتيح فريدة لكل ظهور) */
    private function allowedInList(array &$binds, string $prefix, string $tag, array $cleanLocs): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb';
        $tag = preg_replace('/[^A-Za-z0-9_]/', '_', $tag) ?: 'loc';
        $placeholders = [];
        foreach ($cleanLocs as $idx => $lid) {
            $key = ':' . $prefix . '_' . $tag . $idx;
            $placeholders[] = $key;
            $binds[$key] = $lid;
        }
        return implode(',', $placeholders);
    }

    /**
     * شرط مطابقة مكان واحد (معمل/قاعة بالاسم المستعار $alias) لنطاق المواقع:
     * location_id ضمن المسموح، أو اسم المقر (campus) يطابق اسم موقع مسموح
     * (name_ar/name_en — بديل للأماكن غير المتزامنة مع locations)، وللقاعات
     * أيضاً اسم المبنى أو «المبنى - القاعة» بشرط أن يكون الموقع الأب هو
     * المقر نفسه، حتى لا تتسرب قاعة من مقر آخر يحمل مبناه الاسم نفسه.
     * يرجع null إن لم يتوفر أي شرط (جداول/أعمدة ناقصة).
     */
    private function placeMatchSql(string $alias, bool $isClassroom, array &$binds, string $prefix, string $tag, array $cleanLocs): ?string
    {
        $alias = preg_replace('/[^A-Za-z0-9_]/', '_', $alias) ?: 'pl';
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb';
        $tag = preg_replace('/[^A-Za-z0-9_]/', '_', $tag) ?: 'pl';
        $table = $isClassroom ? 'classrooms' : 'labs';
        $conds = [];
        if ($this->columnExists($table, 'location_id')) {
            $conds[] = "{$alias}.location_id IN (" . $this->allowedInList($binds, $prefix, $tag . 'l', $cleanLocs) . ')';
        }
        $locationsOk = $this->columnExists('locations', 'name_ar')
            && $this->columnExists('locations', 'name_en')
            && $this->columnExists('locations', 'parent_id');
        if ($locationsOk && $this->columnExists($table, 'campus')) {
            $cl = $prefix . '_' . $tag . 'cl';
            $conds[] = "(TRIM({$alias}.campus) <> '' AND EXISTS (
                SELECT 1 FROM locations {$cl}
                WHERE {$cl}.id IN (" . $this->allowedInList($binds, $prefix, $tag . 'c', $cleanLocs) . ")
                  AND (TRIM({$cl}.name_ar) = TRIM({$alias}.campus)
                       OR TRIM({$cl}.name_en) = TRIM({$alias}.campus))))";
            if ($isClassroom
                && $this->columnExists('classrooms', 'building')
                && $this->columnExists('classrooms', 'name')) {
                $bl = $prefix . '_' . $tag . 'bl';
                $bp = $prefix . '_' . $tag . 'bp';
                $conds[] = "(TRIM({$alias}.building) <> '' AND TRIM({$alias}.campus) <> '' AND EXISTS (
                    SELECT 1 FROM locations {$bl}
                    JOIN locations {$bp} ON {$bp}.id = {$bl}.parent_id
                    WHERE {$bl}.id IN (" . $this->allowedInList($binds, $prefix, $tag . 'b', $cleanLocs) . ")
                      AND (TRIM({$bl}.name_ar) = TRIM({$alias}.building)
                           OR TRIM({$bl}.name_en) = TRIM({$alias}.building)
                           OR TRIM({$bl}.name_ar) = CONCAT(TRIM({$alias}.building), ' - ', TRIM({$alias}.name))
                           OR TRIM({$bl}.name_en) = CONCAT(TRIM({$alias}.building), ' - ', TRIM({$alias}.name)))
                      AND (TRIM({$bp}.name_ar) = TRIM({$alias}.campus)
                           OR TRIM({$bp}.name_en) = TRIM({$alias}.campus))))";
            }
        }
        return $conds === [] ? null : '(' . implode(' OR ', $conds) . ')';
    }

    /**
     * شرط رؤية التذكرة (بالاسم المستعار t) عبر أي مكان مرتبط بها ضمن
     * النطاق: جدول الربط ticket_places أو عمودا lab_id/classroom_id
     * القديمين. الأسماء المستعارة داخل EXISTS مسبوقة بـ $prefix فلا
     * تتصادم مع t/a/lb/cr في الاستعلام الخارجي. يرجع '' عند غياب
     * جداول الأماكن كلها.
     */
    private function placeScopeSql(array &$binds, string $prefix, array $cleanLocs): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb';
        $exists = [];
        if (self::$hasTicketPlacesTable && self::$hasLabsTable) {
            $tp = $prefix . '_tpl_tp';
            $pl = $prefix . '_tpl';
            $match = $this->placeMatchSql($pl, false, $binds, $prefix, 'tpl', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tp}
                    JOIN labs {$pl} ON {$pl}.id = {$tp}.place_id
                    WHERE {$tp}.ticket_id = t.id AND {$tp}.place_type = 'lab' AND {$match})";
            }
        }
        if (self::$hasTicketPlacesTable && self::$hasClassroomsTable) {
            $tp = $prefix . '_tpc_tp';
            $pl = $prefix . '_tpc';
            $match = $this->placeMatchSql($pl, true, $binds, $prefix, 'tpc', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tp}
                    JOIN classrooms {$pl} ON {$pl}.id = {$tp}.place_id
                    WHERE {$tp}.ticket_id = t.id AND {$tp}.place_type = 'classroom' AND {$match})";
            }
        }
        if (self::$hasTicketPlacesTable && self::$hasClassroomsTable) {
            $tp = $prefix . '_tpw_tp';
            $pl = $prefix . '_tpw';
            $match = $this->placeMatchSql($pl, true, $binds, $prefix, 'tpw', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tp}
                    JOIN classrooms {$pl} ON {$pl}.id = {$tp}.place_id
                    WHERE {$tp}.ticket_id = t.id AND {$tp}.place_type IN ('warehouse', 'office') AND {$match})";
            }
        }
        if (self::$hasLabColumn && self::$hasLabsTable) {
            $pl = $prefix . '_ll';
            $match = $this->placeMatchSql($pl, false, $binds, $prefix, 'll', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM labs {$pl}
                    WHERE {$pl}.id = t.lab_id AND {$match})";
            }
        }
        if (self::$hasClassroomColumn && self::$hasClassroomsTable) {
            $pl = $prefix . '_lc';
            $match = $this->placeMatchSql($pl, true, $binds, $prefix, 'lc', $cleanLocs);
            if ($match !== null) {
                $exists[] = "EXISTS (SELECT 1 FROM classrooms {$pl}
                    WHERE {$pl}.id = t.classroom_id AND {$match})";
            }
        }
        return $exists === [] ? '' : '(' . implode(' OR ', $exists) . ')';
    }

    /**
     * بناء شرط نطاق المواقع والصلاحيات (RBAC) للتذاكر
     * يفترض وجود الجدول tickets بالاسم المستعار t والجدول assets بالاسم المستعار a
     */
    private function departmentScopeSql(array &$binds, string $prefix): string
    {
        return function_exists('departmentTicketScopeSql')
            ? departmentTicketScopeSql('t', $binds, $prefix, [
                'ticket_places' => self::$hasTicketPlacesTable,
                'lab_id' => self::$hasLabColumn,
                'classroom_id' => self::$hasClassroomColumn,
                'team' => true,
                'source' => self::$hasReporterColumns,
                'reporter' => self::$hasReporterColumns,
                'beneficiary_id' => self::$hasBeneficiaryColumn,
                'manager_escalated' => self::$hasManagerEscalationColumns,
                'closure_approval' => self::$hasClosureApprovalColumns,
            ])
            : '';
    }

    private function buildRbacScopeSql(array &$binds, string $prefix = 'rb_t'): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'rb_t';
        // عزل مسؤول القاعات/المعامل يطبق دائماً، حتى لو نطاق مواقعه «الكل».
        $departmentScope = $this->departmentScopeSql($binds, $prefix . '_dept');

        if (!function_exists('getAllowedLocationIds')) {
            return $departmentScope;
        }

        $allowedLocs = getAllowedLocationIds();
        // null => كل المواقع (all أو superadmin)، مع بقاء عزل القسم
        if ($allowedLocs === null) {
            return $departmentScope;
        }

        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return ' AND 1=0 ';
        }

        $u1 = ':' . $prefix . '_u1';
        $u2 = ':' . $prefix . '_u2';
        $u3 = ':' . $prefix . '_u3';
        $binds[$u1] = $uid;
        $binds[$u2] = $uid;
        $binds[$u3] = $uid;

        $ownExpr = "(t.created_by = {$u1} OR t.requested_for_user_id = {$u2} OR t.assigned_to = {$u3}"
            . (self::$hasManagerEscalationColumns ? " OR t.manager_escalated_to = {$u3}" : '')
            . (self::$hasClosureApprovalColumns ? " OR t.closure_approval_manager_id = {$u3}" : '') . ")";

        $cleanLocs = array_values(array_unique(array_filter(array_map('intval', $allowedLocs), fn($v) => $v > 0)));

        // [] => نطاق شخصي (own): التذاكر التي أنشأها أو طُلبت له أو أُسندت إليه فقط،
        // + بلاغات الباركود غير المسندة لمن يعالج التذاكر (tickets.edit)
        // حتى يقدر قسم القاعات يلتقطها، دون كشفها للمستخدم العادي.
        if (empty($cleanLocs)) {
            $qrPool = (self::$hasReporterColumns && function_exists('can') && can('tickets.edit'))
                ? " OR (t.assigned_to IS NULL AND t.reporter_email IS NOT NULL AND t.reporter_email <> '')"
                : '';
            return " AND ({$ownExpr}{$qrPool}) " . $departmentScope;
        }

        // [1,2,...] => نطاق مواقع محددة وفروعها: تذاكر أجهزة تلك المواقع
        // أو أي مكان مرتبط بالتذكرة (معمل/قاعة) داخل النطاق،
        // + التذاكر المرتبطة بالموظف شخصياً
        $inList = $this->allowedInList($binds, $prefix, 'loc', $cleanLocs);
        $placeScope = $this->placeScopeSql($binds, $prefix, $cleanLocs);

        return " AND (a.location_id IN ({$inList})"
            . ($placeScope !== '' ? " OR {$placeScope}" : '')
            . " OR {$ownExpr}) " . $departmentScope;
    }

    /** أيام تنبيه المتابعة من الإعدادات (افتراضي 3، 1..90) */
    public function followupDays(): int
    {
        return function_exists('followupAlertDays') ? followupAlertDays() : 3;
    }

    /**
     * تعبير آخر نشاط على البلاغ (alias t): الأحدث من updated_at وcreated_at.
     * updated_at يرتفع مع التعليق/الحالة/الإسناد/المرفق/تعليم مكان كمنجز،
     * فهو أفضل حقل موجود لمعنى «ما تحدث». يطابق ticketLastActivityAt.
     */
    private function followupLastActivitySql(): string
    {
        return "GREATEST(COALESCE(NULLIF(t.updated_at, '0000-00-00 00:00:00'), t.created_at, '1970-01-01 00:00:00'),"
            . " COALESCE(t.created_at, '1970-01-01 00:00:00'))";
    }

    /**
     * شرط «يحتاج متابعة»: مفتوح (مو مغلق/محلول) وآخر تحديث من N يوم
     * أو أكثر (الحد شامل: قبل N يوم بالضبط يدخل). يطابق ticketNeedsFollowup.
     */
    private function followupStaleSql(array &$binds, string $prefix): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'fu';
        $key = ':' . $prefix . '_followup_days';
        $binds[$key] = $this->followupDays();
        // المعلّق متوقف عمداً: لا متابعة أثناء تعليقه (يطابق ticketNeedsFollowup)
        return ' AND ' . self::openStatusSql()
            . " AND LOWER(TRIM(COALESCE(t.status, ''))) NOT IN (" . self::statusVariantSqlList('On Hold') . ')'
            . " AND {$this->followupLastActivitySql()} <= DATE_SUB(NOW(), INTERVAL {$key} DAY) ";
    }

    /**
     * لمن يخص تنبيه المتابعة؟ مسؤول قسم: كل قسمه (العزل يقيّد أصلاً،
     * بما فيه غير المسند وبلاغات الباركود)؛ مدير/مشرف: الكل؛
     * غيرهم: المسند له فقط. يطابق ticketFollowupRelevantToMe.
     */
    private function followupRelevanceSql(array &$binds, string $prefix): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'fu';
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return ' AND 1=0 ';
        }
        if (function_exists('departmentScopeSection') && departmentScopeSection() !== null) {
            return '';
        }
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        if (in_array($role, ['manager', 'super_admin', 'superadmin'], true)
            || (function_exists('isManager') && isManager())) {
            return '';
        }
        $key = ':' . $prefix . '_followup_uid';
        $binds[$key] = $uid;
        return " AND t.assigned_to = {$key} ";
    }

    /** البلاغ المفتوح لمركز العاجلة: مو مغلق ولا محلول (يشمل المصعّد) */
    private function urgentOpenSql(): string
    {
        return self::openStatusSql();
    }

    /**
     * شرط مركز العاجلة (critical/overdue/unassigned) بدون AND بادئة.
     * المتأخر = مفتوح وتجاوز ساعات SLA قسمه×أولويته بعمره
     * الفعّال، بنفس حساب شارة «متأخر» بالبطاقة (overdueSql).
     */
    private function urgentConditionSql(string $kind, array &$binds, string $prefix): string
    {
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'urg';
        $open = $this->urgentOpenSql();
        if ($kind === 'critical') {
            return "({$open} AND LOWER(COALESCE(t.priority, '')) IN ('critical', 'urgent', 'حرجة', 'عاجلة', 'عالية جداً', 'عالية جدا', 'very high'))";
        }
        if ($kind === 'unassigned') {
            return "({$open} AND (t.assigned_to IS NULL OR t.assigned_to = 0))";
        }
        // overdue: الشرط الموحّد (قسم×أولوية، بدون زمن التعليق،
        // والمعلّق ما يُحسب متأخراً) — نفس شارة البطاقة والجرس
        return self::overdueSql('t');
    }

    /**
     * عدّادات مركز العاجلة = عدد القائمة بعد ضغط الشريحة بالضبط:
     * نفس استعلام القائمة المفلترة (countSearchAll: نطاق المواقع/
     * الشخصي + عزل القسم + كل فلاتر الواجهة الحالية)، وبنفس تعديلات
     * رابط الشريحة (تفعيل urgent، إلغاء followup والحالة، وإلغاء
     * الأولوية لشريحة العالية جداً والمسؤول لشريحة بدون مسؤول). كذا الرقم
     * يطابق نتيجة الضغط ولو فيه بحث/قسم/مكان/مسؤول مفلتر.
     */
    public function urgentCounts(array $filters = []): array
    {
        $out = ['critical' => 0, 'overdue' => 0, 'unassigned' => 0];
        try {
            foreach (array_keys($out) as $kind) {
                $chipFilters = $filters;
                $chipFilters['urgent'] = $kind;
                $chipFilters['followup'] = 0;
                $chipFilters['status'] = '';
                if ($kind === 'critical') $chipFilters['priority'] = '';
                if ($kind === 'unassigned') $chipFilters['assigned_to'] = 0;
                $out[$kind] = $this->countSearchAll($chipFilters);
            }
        } catch (Throwable $e) {
            error_log('[Ticket::urgentCounts] ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * مقارنة أداء البلاغات: الفترة الحالية (آخر 7 أو 30 يوم) مقابل
     * الفترة اللي قبلها بنفس الطول. تمر بنفس نطاق القائمة بالضبط
     * (buildRbacScopeSql: مواقع/شخصي + عزل القسم)، فالمحاضر يشوف
     * بلاغاته بس ومسؤول القسم يشوف قسمه بس.
     * «انقفل» = محلول أو مغلق بتاريخ إقفاله، ومتوسط المعالجة من
     * الإنشاء للإقفال. تجاوز SLA يشمل المنقفل بعد ساعات أولويته
     * والمفتوح حالياً وعدّى وقته (نفس تعريف فلتر «متأخرة»)، فما
     * يختفي الراكد المتجاوز من الأداء لمجرد إنه ما انقفل بعد.
     * الحالية: كل المفتوح المتجاوز الآن مهما كان عمره. السابقة:
     * المفتوح للآن وكان موعد تجاوزه داخلها (أقرب ما يمكن إعادة
     * بنائه؛ المنقفل متأخراً يُنسب لفترة إقفاله مثل قبل).
     */
    public function performanceComparison(int $days = 30): array
    {
        $days = $days === 7 ? 7 : 30;
        $empty = ['opened' => 0, 'closed' => 0, 'avg_hours' => null, 'sla_breach' => 0];
        $out = ['days' => $days, 'current' => $empty, 'previous' => $empty];
        $binds = [];
        $scope = $this->buildRbacScopeSql($binds, 'rb_perf');
        $closedStatus = self::closedStatusSql();
        $closedAt = "COALESCE(t.closed_at, t.updated_at, t.created_at)";
        // $days من قائمة بيضاء (7/30) وساعات SLA أعداد صحيحة مقيدة،
        // فتضمينها بالنص آمن ويتفادى تكرار أسماء الربط بالتجميعات.
        // SLA قسم×أولوية بنفس تعبير فلتر «متأخرة» الموحّد
        $slaHours = self::slaHoursSqlCase('t.team', 't.priority');
        $period = function (string $column, int $fromDays, int $toDays): string {
            // [الآن-fromDays ، الآن-toDays)
            $upper = $toDays > 0
                ? " AND {$column} < DATE_SUB(NOW(), INTERVAL {$toDays} DAY)" : '';
            return "({$column} >= DATE_SUB(NOW(), INTERVAL {$fromDays} DAY){$upper})";
        };
        $curOpened = $period('t.created_at', $days, 0);
        $prevOpened = $period('t.created_at', $days * 2, $days);
        $curClosed = "({$closedStatus} AND " . $period($closedAt, $days, 0) . ')';
        $prevClosed = "({$closedStatus} AND " . $period($closedAt, $days * 2, $days) . ')';
        // تجاوز المنقفل بعمره الفعّال: زمن التعليق ما يُحسب عليه
        $breach = "((TIMESTAMPDIFF(SECOND, t.created_at, {$closedAt})"
            . ' - ' . self::holdSecondsSql('t', $closedAt) . ") > ({$slaHours}) * 3600)";
        $openStatus = "(NOT {$closedStatus})";
        // مفتوح وعدّى موعد SLA الآن (يطابق urgentConditionSql overdue:
        // عمره أكبر من ساعات أولويته). موعد التجاوز = الإنشاء + SLA،
        // ووقوعه بالفترة السابقة يُعبَّر عنه بفروق زمنية بدون INTERVAL
        // بتعبير مركّب: تجاوز قبل بداية الحالية، ولسا ما تجاوز عند
        // بداية السابقة.
        $slaSeconds = "({$slaHours}) * 3600";
        $notOnHold = "LOWER(TRIM(COALESCE(t.status, ''))) NOT IN ("
            . self::statusVariantSqlList('On Hold') . ')';
        $curOpenBreach = '(' . self::overdueSql('t') . ')';
        $prevEnd = "DATE_SUB(NOW(), INTERVAL {$days} DAY)";
        $prevStart = "DATE_SUB(NOW(), INTERVAL " . ($days * 2) . ' DAY)';
        $prevOpenBreach = "({$openStatus} AND {$notOnHold} AND t.created_at IS NOT NULL"
            . " AND (TIMESTAMPDIFF(SECOND, t.created_at, {$prevEnd})"
            . ' - ' . self::holdSecondsSql('t', $prevEnd) . ") > {$slaSeconds}"
            . " AND (TIMESTAMPDIFF(SECOND, t.created_at, {$prevStart})"
            . ' - ' . self::holdSecondsSql('t', $prevStart) . ") <= {$slaSeconds})";
        try {
            $this->db->query("SELECT"
                . " SUM(CASE WHEN {$curOpened} THEN 1 ELSE 0 END) AS cur_opened,"
                . " SUM(CASE WHEN {$prevOpened} THEN 1 ELSE 0 END) AS prev_opened,"
                . " SUM(CASE WHEN {$curClosed} THEN 1 ELSE 0 END) AS cur_closed,"
                . " SUM(CASE WHEN {$prevClosed} THEN 1 ELSE 0 END) AS prev_closed,"
                . " AVG(CASE WHEN {$curClosed} THEN TIMESTAMPDIFF(SECOND, t.created_at, {$closedAt}) / 3600 END) AS cur_avg_hours,"
                . " AVG(CASE WHEN {$prevClosed} THEN TIMESTAMPDIFF(SECOND, t.created_at, {$closedAt}) / 3600 END) AS prev_avg_hours,"
                . " SUM(CASE WHEN ({$curClosed} AND {$breach}) OR {$curOpenBreach} THEN 1 ELSE 0 END) AS cur_breach,"
                . " SUM(CASE WHEN ({$prevClosed} AND {$breach}) OR {$prevOpenBreach} THEN 1 ELSE 0 END) AS prev_breach"
                . " FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id"
                . " WHERE 1=1 {$scope}");
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            $row = $this->db->single();
            if ($row) {
                $out['current'] = [
                    'opened' => (int)($row->cur_opened ?? 0),
                    'closed' => (int)($row->cur_closed ?? 0),
                    'avg_hours' => isset($row->cur_avg_hours) && $row->cur_avg_hours !== null
                        ? max(0.0, (float)$row->cur_avg_hours) : null,
                    'sla_breach' => (int)($row->cur_breach ?? 0),
                ];
                $out['previous'] = [
                    'opened' => (int)($row->prev_opened ?? 0),
                    'closed' => (int)($row->prev_closed ?? 0),
                    'avg_hours' => isset($row->prev_avg_hours) && $row->prev_avg_hours !== null
                        ? max(0.0, (float)$row->prev_avg_hours) : null,
                    'sla_breach' => (int)($row->prev_breach ?? 0),
                ];
            }
        } catch (Throwable $e) {
            error_log('[Ticket::performanceComparison] ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * مؤشر اكتمال البلاغ: وش ناقصه من مسؤول/مكان/وصف/صورة.
     * «صورة» تعني صورة فعلاً (visible_photo_count: مرفق صورة ظاهر
     * لهالمستخدم)، مو أي مرفق — ملف PDF ما يكفي. والداخلية ما
     * تنحسب إلا لمن يقدر يشوفها بصفحة البلاغ، فما يتسرب وجودها
     * لغير الطاقم ولا تظهر ناقصة عند الطاقم وهي موجودة داخلياً.
     * المكان = مكان مرتبط أو معمل/قاعة أو جهاز؛ القسم وحده مو مكان.
     */
    public static function healthMissing($ticket): array
    {
        $missing = [];
        if ((int)($ticket->assigned_to ?? 0) <= 0) $missing[] = 'assignee';
        $hasPlace = (is_array($ticket->places ?? null) && $ticket->places !== [])
            || (int)($ticket->places_total ?? 0) > 0
            || (int)($ticket->lab_id ?? 0) > 0
            || (int)($ticket->classroom_id ?? 0) > 0
            || trim((string)($ticket->asset_tag ?? '')) !== ''
            || (int)($ticket->asset_id ?? 0) > 0;
        if (!$hasPlace) $missing[] = 'place';
        if (trim((string)($ticket->description ?? '')) === '') $missing[] = 'description';
        $photoCount = isset($ticket->visible_photo_count)
            ? (int)$ticket->visible_photo_count
            : (int)($ticket->attachments_count ?? 0);
        if ($photoCount <= 0) $missing[] = 'photo';
        return $missing;
    }

    /**
     * بلاغات تحتاج متابعة وتخص المستخدم الحالي، الأقدم تحديثاً أولاً.
     * تمر بنطاق المواقع + عزل القسم (buildRbacScopeSql) ثم قاعدة
     * الصلة، فتطابق عدد اللوحة وفلتر القائمة. $forDigest لملخص البريد:
     * كل البلاغات الراكدة بدون نطاق مستخدم (يروح لبريد الإدارة المهيأ).
     */
    public function getFollowupTickets(int $limit = 25, bool $forDigest = false): array
    {
        $binds = [];
        $scope = $forDigest ? '' : $this->buildRbacScopeSql($binds, 'rb_fu');
        $stale = $this->followupStaleSql($binds, 'fu');
        $relevance = $forDigest ? '' : $this->followupRelevanceSql($binds, 'fu');
        $last = $this->followupLastActivitySql();
        $sql = "SELECT t.id, t.subject, t.status, t.assigned_to, t.created_at, t.updated_at,"
            . " {$last} AS last_activity, DATEDIFF(NOW(), {$last}) AS days_stale"
            . " FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id"
            . " WHERE 1=1 {$scope} {$stale} {$relevance}"
            . " ORDER BY last_activity ASC LIMIT :fu_limit";
        $binds[':fu_limit'] = max(1, min(100, $limit));
        try {
            $this->db->query($sql);
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Ticket::getFollowupTickets] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * عدد بلاغات المتابعة = عدد القائمة بعد ضغط شريحتها بالضبط:
     * نفس countSearchAll بفلاتر الواجهة الحالية مع تفعيل followup
     * وإلغاء urgent (نفس تعديلات رابط الشريحة). بدون فلاتر يرجع
     * العدد العام ضمن نطاق المستخدم مثل قبل.
     */
    public function countFollowupTickets(array $filters = []): int
    {
        try {
            $chipFilters = $filters;
            $chipFilters['followup'] = 1;
            $chipFilters['urgent'] = '';
            return $this->countSearchAll($chipFilters);
        } catch (Throwable $e) {
            error_log('[Ticket::countFollowupTickets] ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * هل أي مكان مرتبط بهذه التذكرة (ticket_places أو lab_id/classroom_id)
     * داخل نطاق مواقع المستخدم الحالي؟ للفحص الإضافي عند فتح تذكرة واحدة.
     * يرجع true فقط في وضع المواقع المحددة وعند المطابقة؛ false في وضعي
     * الكل (null) والشخصي ([]) حتى لا يوسّع ما تحسمه الفحوص القائمة.
     */
    public function ticketPlaceInScope(int $ticketId): bool
    {
        if ($ticketId <= 0 || !function_exists('getAllowedLocationIds')) {
            return false;
        }
        try {
            $allowedLocs = getAllowedLocationIds();
            if ($allowedLocs === null) {
                return false;
            }
            $cleanLocs = array_values(array_unique(array_filter(array_map('intval', (array)$allowedLocs), fn($v) => $v > 0)));
            if ($cleanLocs === []) {
                return false;
            }
            $binds = [];
            $placeScope = $this->placeScopeSql($binds, 'rb_tps', $cleanLocs);
            if ($placeScope === '') {
                return false;
            }
            $binds[':rb_tps_tid'] = $ticketId;
            $this->db->query("SELECT 1 AS ok FROM tickets t WHERE t.id = :rb_tps_tid AND {$placeScope} LIMIT 1");
            foreach ($binds as $k => $v) {
                $this->db->bind($k, $v);
            }
            return (bool)$this->db->single();
        } catch (Throwable $e) {
            error_log('[Ticket::ticketPlaceInScope] ' . $e->getMessage());
            return false;
        }
    }

    /**
     * شرط المرفقات الظاهرة للمستخدم الحالي (alias ta داخل استعلام
     * بلاغ t) — نفس قاعدة canSeeInternalComments بالكنترولر:
     * الطاقم (مشرف/مدير/تعديل/تعيين، مو محاضر) يشوف الداخلية،
     * والمسؤول عن البلاغ نفسه إن ما كان منشئه/المطلوب له، وغيرهم
     * الظاهرة بس. كذا عدّاد القائمة ومؤشر الاكتمال يطابقان صفحة
     * البلاغ لكل مشاهد.
     */
    private function visibleAttachmentSql(): string
    {
        if (!self::$hasAttachmentInternalColumn) {
            // بلا عمود داخلية للمرفق: داخلية التعليق المرتبط تحجبه وحدها
            return self::$hasAttachmentUpdateColumn
                && self::$hasUpdateInternalColumn
                && !((function_exists('isSuperAdmin') && isSuperAdmin())
                    || (function_exists('isManager') && isManager())
                    || (function_exists('can')
                        && (can('tickets.edit') || can('tickets.assign'))))
                && !(function_exists('isLecturer') && isLecturer())
                ? ' AND NOT EXISTS (SELECT 1 FROM ticket_updates tu2'
                  . ' WHERE tu2.id = ta.update_id AND tu2.is_internal = 1'
                  . ' AND NOT (t.assigned_to = ' . (int)($_SESSION['user_id'] ?? 0)
                  . ' AND t.created_by <> ' . (int)($_SESSION['user_id'] ?? 0)
                  . ' AND COALESCE(t.requested_for_user_id, 0) <> '
                  . (int)($_SESSION['user_id'] ?? 0) . '))'
                : (self::$hasAttachmentUpdateColumn
                    && self::$hasUpdateInternalColumn
                    && (function_exists('isLecturer') && isLecturer())
                    ? ' AND NOT EXISTS (SELECT 1 FROM ticket_updates tu2'
                      . ' WHERE tu2.id = ta.update_id AND tu2.is_internal = 1)'
                    : '');
        }
        $isLecturer = function_exists('isLecturer') && isLecturer();
        $isStaff = !$isLecturer
            && ((function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('isManager') && isManager())
                || (function_exists('can') && (can('tickets.edit') || can('tickets.assign'))));
        if ($isStaff) {
            return '';
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        $linkedInternal = self::$hasAttachmentUpdateColumn
            && self::$hasUpdateInternalColumn
            ? ' AND NOT EXISTS (SELECT 1 FROM ticket_updates tu2'
              . ' WHERE tu2.id = ta.update_id AND tu2.is_internal = 1)'
            : '';
        if ($isLecturer || $uid <= 0) {
            return ' AND ta.is_internal = 0' . $linkedInternal;
        }
        // غير الطاقم غير المحاضر: شرط التعليق الداخلي المرتبط
        // يطبق هنا أيضاً، واستثناء المسؤول عن البلاغ (مو منشئه/
        // المطلوب له) يشمله مثل داخلية المرفق نفسه
        $assigneeException = '(t.assigned_to = ' . $uid
            . ' AND t.created_by <> ' . $uid
            . ' AND COALESCE(t.requested_for_user_id, 0) <> ' . $uid . ')';
        $linked = self::$hasAttachmentUpdateColumn
            && self::$hasUpdateInternalColumn
            ? ' AND (NOT EXISTS (SELECT 1 FROM ticket_updates tu2'
              . ' WHERE tu2.id = ta.update_id AND tu2.is_internal = 1)'
              . ' OR ' . $assigneeException . ')'
            : '';
        return ' AND (ta.is_internal = 0 OR ' . $assigneeException . ')' . $linked;
    }

    /**
     * استعلام موحد لكل القوائم والتفاصيل
     * يرجع: اسم المنشئ، اسم المطلوب له، اسم المسؤول، ومعلومات الأصل وموقعه
     */
    private function closureJoinSql(): string
    {
        return self::$hasClosureApprovalColumns
            ? " LEFT JOIN users cmgr ON t.closure_approval_manager_id = cmgr.id"
              . " LEFT JOIN users creq ON t.closure_requested_by = creq.id"
            : '';
    }

    private function baseSelectSql(): string
    {
        $visibleAttachments = $this->visibleAttachmentSql();
        $closureNames = self::$hasClosureApprovalColumns
            ? "cmgr.name AS closure_manager_name, creq.name AS closure_requested_by_name,"
            : "NULL AS closure_manager_name, NULL AS closure_requested_by_name,";
        return "
            SELECT
              t.*,
              COALESCE(NULLIF(t.reporter_email, ''), u.name) AS user_name,
              COALESCE(NULLIF(t.reporter_email, ''), u.email) AS user_email,
              rf.name AS requested_for_name,
              au.name AS assigned_to_name,
              {$closureNames}
              a.asset_tag,
              a.brand,
              a.model,
              a.location_id AS asset_location_id,
              " . $this->placeSelectSql() . "

              /* عدّادات السجل/المرفقات: المرفقات الظاهرة لهالمستخدم بس،
                 والصور الظاهرة لمؤشر الاكتمال (صورة فعلاً مو أي ملف) */
              (SELECT COUNT(*) FROM ticket_updates tu WHERE tu.ticket_id = t.id" . (self::$hasUpdateInternalColumn ? " AND tu.is_internal = 0" : "") . ") AS updates_count,
              (SELECT COUNT(*) FROM ticket_attachments ta WHERE ta.ticket_id = t.id{$visibleAttachments}) AS attachments_count,
              (SELECT COUNT(*) FROM ticket_attachments ta WHERE ta.ticket_id = t.id{$visibleAttachments}
                 AND LOWER(COALESCE(ta.file_path, '')) REGEXP '[.](jpg|jpeg|png|webp)$') AS visible_photo_count

            FROM tickets t
            LEFT JOIN users u ON t.created_by = u.id
            LEFT JOIN users rf ON t.requested_for_user_id = rf.id
            LEFT JOIN users au ON t.assigned_to = au.id
            LEFT JOIN assets a ON t.asset_id = a.id
            " . $this->closureJoinSql() . $this->placeJoinSql() . "
            WHERE 1=1
        ";
    }

    private function baseFromSql(): string
    {
        return "
            FROM tickets t
            LEFT JOIN users u ON t.created_by = u.id
            LEFT JOIN users rf ON t.requested_for_user_id = rf.id
            LEFT JOIN users au ON t.assigned_to = au.id
            LEFT JOIN assets a ON t.asset_id = a.id
            " . $this->closureJoinSql() . $this->placeJoinSql() . "
            WHERE 1=1
        ";
    }

    /**
     * شرط مطابقة مكان البلاغ (فرع/مبنى) عبر أي مكان مرتبط:
     * جدول الربط ticket_places أو عمودا lab_id/classroom_id
     * القديمين. $labCond/$roomCond يأخذان alias جدول المكان
     * ويرجعان شرطاً على أعمدته. يرجع '1=0' عند غياب جداول
     * الأماكن كلها حتى لا يمر الفلتر صامتاً بلا مطابقة.
     */
    private function placeAttributeSql(string $tag, callable $labCond, callable $roomCond): string
    {
        $tag = preg_replace('/[^A-Za-z0-9_]/', '_', $tag) ?: 'pa';
        $family = "'classroom','classrooms','room','warehouse','warehouses',"
            . "'office','offices','warehouses_offices','warehouse_office'";
        $exists = [];
        if (self::$hasTicketPlacesTable && self::$hasLabsTable) {
            $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tag}_tpl_tp"
                . " JOIN labs {$tag}_tpl ON {$tag}_tpl.id = {$tag}_tpl_tp.place_id"
                . " WHERE {$tag}_tpl_tp.ticket_id = t.id"
                . " AND LOWER(TRIM({$tag}_tpl_tp.place_type)) IN ('lab','labs')"
                . " AND " . $labCond($tag . '_tpl') . ')';
        }
        if (self::$hasTicketPlacesTable && self::$hasClassroomsTable) {
            $exists[] = "EXISTS (SELECT 1 FROM ticket_places {$tag}_tpc_tp"
                . " JOIN classrooms {$tag}_tpc ON {$tag}_tpc.id = {$tag}_tpc_tp.place_id"
                . " WHERE {$tag}_tpc_tp.ticket_id = t.id"
                . " AND LOWER(TRIM({$tag}_tpc_tp.place_type)) IN ({$family})"
                . " AND " . $roomCond($tag . '_tpc') . ')';
        }
        if (self::$hasLabColumn && self::$hasLabsTable) {
            $exists[] = "EXISTS (SELECT 1 FROM labs {$tag}_ll"
                . " WHERE {$tag}_ll.id = t.lab_id AND " . $labCond($tag . '_ll') . ')';
        }
        if (self::$hasClassroomColumn && self::$hasClassroomsTable) {
            $exists[] = "EXISTS (SELECT 1 FROM classrooms {$tag}_lc"
                . " WHERE {$tag}_lc.id = t.classroom_id AND " . $roomCond($tag . '_lc') . ')';
        }
        return $exists === [] ? '1=0' : '(' . implode(' OR ', $exists) . ')';
    }

    /**
     * شرط «عطل متكرر» بنفس تعريف RepeatFault: نفس المكان أو
     * الجهاز، بعدد بلاغات >= الحد، وكلها منشأة خلال نافذة
     * الأيام المضبوطة. التعطيل من الإعدادات يفرّغ النتيجة
     * مثل الشارة. الأعداد مقيدة فتضمينها بالنص آمن.
     */
    private function repeatFaultSql(): string
    {
        $enabled = true;
        $threshold = 3;
        $windowDays = 90;
        try {
            if (class_exists('Setting')) {
                $settings = (new Setting())->all();
                $enabled = ($settings['notify_repeat_fault'] ?? '1') === '1';
                $threshold = max(2, min(20, (int)($settings['repeat_fault_threshold'] ?? 3)));
                $windowDays = max(7, min(365, (int)($settings['repeat_fault_window_days'] ?? 90)));
            }
        } catch (Throwable $e) {
        }
        if (!$enabled) {
            return '1=0';
        }
        $family = "'classroom','classrooms','room','warehouse','warehouses',"
            . "'office','offices','warehouses_offices','warehouse_office'";
        $hasActualType = self::$hasClassroomsTable
            && $this->columnExists('classrooms', 'place_type');
        $parts = [];
        if (self::$hasTicketPlacesTable) {
            $actual = $hasActualType
                ? "WHEN LOWER(TRIM(tp.place_type)) IN ({$family})"
                    . " AND c.place_type IN ('classroom','warehouse','office') THEN c.place_type "
                : '';
            $join = $hasActualType
                ? " LEFT JOIN classrooms c ON c.id = tp.place_id"
                    . " AND LOWER(TRIM(tp.place_type)) IN ({$family})"
                : '';
            $parts[] = "SELECT CASE {$actual}"
                . " WHEN LOWER(TRIM(tp.place_type)) IN ('lab','labs') THEN 'lab'"
                . " WHEN LOWER(TRIM(tp.place_type)) IN ('classroom','classrooms','room') THEN 'classroom'"
                . " WHEN LOWER(TRIM(tp.place_type)) IN ('warehouse','warehouses') THEN 'warehouse'"
                . " WHEN LOWER(TRIM(tp.place_type)) IN ('office','offices') THEN 'office'"
                . " ELSE NULL END AS entity_type, tp.place_id AS entity_id, tk.id AS ticket_id"
                . " FROM ticket_places tp JOIN tickets tk ON tk.id = tp.ticket_id{$join}"
                . " WHERE tk.created_at >= DATE_SUB(NOW(), INTERVAL {$windowDays} DAY)";
        }
        if (self::$hasLabColumn) {
            $parts[] = "SELECT 'lab', tk.lab_id, tk.id FROM tickets tk"
                . " WHERE tk.lab_id IS NOT NULL"
                . " AND tk.created_at >= DATE_SUB(NOW(), INTERVAL {$windowDays} DAY)";
        }
        if (self::$hasClassroomColumn) {
            $legacyType = $hasActualType
                ? "CASE WHEN c.place_type IN ('classroom','warehouse','office')"
                    . " THEN c.place_type ELSE 'classroom' END"
                : "'classroom'";
            $legacyJoin = $hasActualType
                ? ' LEFT JOIN classrooms c ON c.id = tk.classroom_id' : '';
            $parts[] = "SELECT {$legacyType}, tk.classroom_id, tk.id FROM tickets tk{$legacyJoin}"
                . " WHERE tk.classroom_id IS NOT NULL"
                . " AND tk.created_at >= DATE_SUB(NOW(), INTERVAL {$windowDays} DAY)";
        }
        if ($this->columnExists('tickets', 'asset_id')) {
            $parts[] = "SELECT 'asset', tk.asset_id, tk.id FROM tickets tk"
                . " WHERE tk.asset_id IS NOT NULL"
                . " AND tk.created_at >= DATE_SUB(NOW(), INTERVAL {$windowDays} DAY)";
        }
        if ($parts === []) {
            return '1=0';
        }
        $entities = '(' . implode(' UNION ALL ', $parts) . ')';
        return "EXISTS (SELECT 1 FROM {$entities} rf1"
            . " JOIN {$entities} rf2 ON rf2.entity_type = rf1.entity_type"
            . " AND rf2.entity_id = rf1.entity_id"
            . " WHERE rf1.ticket_id = t.id AND rf1.entity_type IS NOT NULL"
            . " AND rf1.entity_id IS NOT NULL AND rf1.entity_id > 0"
            . " GROUP BY rf1.entity_type, rf1.entity_id"
            . " HAVING COUNT(DISTINCT rf2.ticket_id) >= {$threshold})";
    }

    /**
     * معرّفات بلاغات مجموعات العطل المتكرر الظاهرة للمستخدم
     * الحالي برؤية RepeatFault (نفس بوابة الشارة/الجرس)، مكاشة
     * لطلب واحد لأن الفلتر يمر بعدّادات وقوائم متعددة.
     */
    private function repeatFaultVisibleTicketIds(): array
    {
        if (self::$repeatVisibleIdsCache !== null) {
            return self::$repeatVisibleIdsCache;
        }
        $ids = [];
        try {
            if (!class_exists('RepeatFault') && defined('APPROOT')
                && is_file(APPROOT . '/models/RepeatFault.php')) {
                require_once APPROOT . '/models/RepeatFault.php';
            }
            if (class_exists('RepeatFault')) {
                foreach ((new RepeatFault())->groupsForCurrentUser(false, 500) as $group) {
                    foreach ((array)($group['ticket_ids'] ?? []) as $tid) {
                        $tid = (int)$tid;
                        if ($tid > 0) $ids[$tid] = $tid;
                    }
                }
            }
        } catch (Throwable $e) {
            $ids = [];
        }
        return self::$repeatVisibleIdsCache = array_values($ids);
    }

    private function applyFiltersToSql(string $baseSql, array $filters, array &$binds): string
    {
        $where = [];

        // q: بحث عام
        if (!empty($filters['q'])) {
            // «فريق المعامل» يلقى العناوين القديمة «الدعم الميداني» والعكس
            $variantSql = '';
            if (function_exists('ticketSubjectSearchVariants')) {
                foreach (ticketSubjectSearchVariants((string)$filters['q']) as $vi => $variant) {
                    $variantSql .= " OR t.subject LIKE :q_variant{$vi}";
                    $binds[':q_variant' . $vi] = Database::likeContains($variant);
                }
            }
            // الوصف وبريد المبلّغ واسم المسند له مخفية بالعرض عن
            // غير الطاقم، فلا يطابقها البحث لهم وإلا صار البحث
            // وسيلة تأكيد بيانات محجوبة بتجربة أجزاء منها
            $qUid = (int)($_SESSION['user_id'] ?? 0);
            $qStaff = !(function_exists('isLecturer') && isLecturer())
                && ((function_exists('isSuperAdmin') && isSuperAdmin())
                    || (function_exists('isManager') && isManager())
                    || (function_exists('can')
                        && (can('tickets.edit') || can('tickets.assign'))));
            $descSql = $qStaff ? ' OR t.description LIKE :q'
                : " OR (t.description LIKE :q AND (t.created_by = {$qUid}"
                    . " OR COALESCE(t.requested_for_user_id, 0) = {$qUid}"
                    . " OR COALESCE(t.assigned_to, 0) = {$qUid}))";
            $reporterSql = $qStaff ? ' OR t.reporter_email LIKE :q'
                : " OR (t.reporter_email LIKE :q AND t.created_by = {$qUid})";
            $assigneeSql = $qStaff ? ' OR au.name LIKE :q'
                : " OR (au.name LIKE :q AND COALESCE(t.assigned_to, 0) = {$qUid})";
            // الرقم المولّد TCK-000011 يُبحث به حتى لو ticket_no
            // غير مخزن، وبصيغته بلا أصفار بادئة أيضاً
            $where[] = "(t.ticket_no LIKE :q
                      OR CONCAT('TCK-', LPAD(t.id, 6, '0')) LIKE :q
                      OR CONCAT('TCK-', t.id) LIKE :q
                      OR t.subject LIKE :q"
                      . $descSql . "
                      OR a.asset_tag LIKE :q
                      OR u.name LIKE :q"
                      . $reporterSql . "
                      OR rf.name LIKE :q"
                      . $assigneeSql . ((self::$hasLabColumn && self::$hasLabsTable) ? " OR lb.name LIKE :q OR lb.campus LIKE :q" : "") . ((self::$hasClassroomColumn && self::$hasClassroomsTable) ? " OR cr.name LIKE :q OR cr.campus LIKE :q OR cr.building LIKE :q" : "") . $this->placesSearchSql() . $variantSql . ")";
            $binds[':q'] = Database::likeContains((string)$filters['q']);
        }

        if (!empty($filters['status'])) {
            // فلتر الحالة بحالات العرض الست: يقبل مفتاح العرض أو
            // الحالة المخزنة/العربية القديمة (Resolved=مغلق،
            // Escalated=قيد المعالجة)، والغريبة ما تطابق شي
            $displayKey = self::normalizeDisplayStatus($filters['status']);
            $where[] = $displayKey === null
                ? '1=0' : self::displayStatusSql($displayKey, 't');
        }

        if (!empty($filters['priority'])) {
            // الأولوية بصيغها المخزنة كلها: العربية القديمة
            // (عالية/متوسطة/حرجة...) والإنجليزية بنفس الفلتر
            $canonicalPriority = self::normalizePriority((string)$filters['priority']);
            $priorityValues = [
                'Critical' => ['critical', 'urgent', 'حرجة', 'عاجلة', 'عالية جداً', 'عالية جدا', 'very high'],
                'High' => ['high', 'عالية'],
                'Medium' => ['medium', 'normal', 'متوسطة'],
                'Low' => ['low', 'منخفضة', 'منخفض'],
            ][$canonicalPriority] ?? null;
            if ($priorityValues === null) {
                $where[] = '1=0';
            } else {
                $ph = [];
                foreach ($priorityValues as $i => $value) {
                    $ph[] = ':priority' . $i;
                    $binds[':priority' . $i] = $value;
                }
                $where[] = "LOWER(TRIM(COALESCE(t.priority, ''))) IN (" . implode(',', $ph) . ')';
            }
        }

        if (!empty($filters['team'])) {
            // فلتر قسم جديد يشمل بلاغات أكواده القديمة المرحّلة إليه
            $codes = function_exists('ticketDepartmentLegacyCodes')
                ? ticketDepartmentLegacyCodes((string)$filters['team'])
                : [(string)$filters['team']];
            $ph = [];
            foreach ($codes as $i => $code) {
                $ph[] = ':team' . $i;
                $binds[':team' . $i] = $code;
            }
            $where[] = "LOWER(COALESCE(t.team, '')) IN (" . implode(',', $ph) . ')';
        }

        // فلاتر الأماكن تطابق جدول الربط أولاً مع بديل العمودين القديمين
        if (!empty($filters['lab_id']) && (int)$filters['lab_id'] > 0) {
            $conds = [];
            if (self::$hasTicketPlacesTable) { $conds[] = "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id AND tp.place_type = 'lab' AND tp.place_id = :lab_id)"; }
            if (self::$hasLabColumn) { $conds[] = "t.lab_id = :lab_id_legacy"; $binds[':lab_id_legacy'] = (int)$filters['lab_id']; }
            $where[] = $conds !== [] ? '(' . implode(' OR ', $conds) . ')' : '1=0';
            if (self::$hasTicketPlacesTable) $binds[':lab_id'] = (int)$filters['lab_id'];
        }
        if (!empty($filters['classroom_id']) && (int)$filters['classroom_id'] > 0) {
            $conds = [];
            if (self::$hasTicketPlacesTable) { $conds[] = "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id AND tp.place_type = 'classroom' AND tp.place_id = :classroom_id)"; }
            if (self::$hasClassroomColumn) { $conds[] = "t.classroom_id = :classroom_id_legacy"; $binds[':classroom_id_legacy'] = (int)$filters['classroom_id']; }
            $where[] = $conds !== [] ? '(' . implode(' OR ', $conds) . ')' : '1=0';
            if (self::$hasTicketPlacesTable) $binds[':classroom_id'] = (int)$filters['classroom_id'];
        }
        if (!empty($filters['warehouse_office_id']) && (int)$filters['warehouse_office_id'] > 0) {
            // مستودع/مكتب محدد: بجدول الربط بس، بلا عمود قديم
            $where[] = self::$hasTicketPlacesTable
                ? "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id AND tp.place_type IN ('warehouse', 'office') AND tp.place_id = :warehouse_office_id)"
                : '1=0';
            if (self::$hasTicketPlacesTable) $binds[':warehouse_office_id'] = (int)$filters['warehouse_office_id'];
        }
        if (!empty($filters['place_type'])) {
            if (in_array($filters['place_type'], ['lab', 'classroom', 'warehouse', 'office', 'warehouses_offices'], true)) {
                $types = $filters['place_type'] === 'warehouses_offices'
                    ? ['warehouse', 'office'] : [$filters['place_type']];
                $conds = [];
                if (self::$hasTicketPlacesTable) {
                    $placeholders = [];
                    foreach ($types as $i => $type) {
                        $key = ':place_type_filter' . $i;
                        $placeholders[] = $key;
                        $binds[$key] = $type;
                    }
                    $conds[] = "EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id AND tp.place_type IN (" . implode(',', $placeholders) . '))';
                }
                if ($types === ['lab'] && self::$hasLabColumn) $conds[] = "t.lab_id IS NOT NULL";
                if ($types === ['classroom'] && self::$hasClassroomColumn) $conds[] = "t.classroom_id IS NOT NULL";
                $where[] = $conds !== [] ? '(' . implode(' OR ', $conds) . ')' : '1=0';
            } elseif ($filters['place_type'] === 'general') {
                $conds = [];
                if (self::$hasLabColumn) $conds[] = "t.lab_id IS NULL";
                if (self::$hasClassroomColumn) $conds[] = "t.classroom_id IS NULL";
                if (self::$hasTicketPlacesTable) $conds[] = "NOT EXISTS (SELECT 1 FROM ticket_places tp WHERE tp.ticket_id = t.id)";
                $where[] = $conds !== [] ? '(' . implode(' AND ', $conds) . ')' : '1=1';
            }
        }

        if (!empty($filters['assigned_to']) && (int)$filters['assigned_to'] > 0) {
            $where[] = "t.assigned_to = :assigned_to";
            $binds[':assigned_to'] = (int)$filters['assigned_to'];
        }

        // فلتر «بلاغات تحتاج متابعة»: راكدة + تخص المستخدم الحالي،
        // بنفس شروط الجرس واللوحة عشان العدد يطابق أينما شافه.
        if (!empty($filters['followup'])) {
            // الشروط ترجع مبدوءة بـ AND؛ نشيل أولها لتدخل ضمن قائمة الشروط
            $cond = trim($this->followupStaleSql($binds, 'flt')
                . $this->followupRelevanceSql($binds, 'flt'));
            $where[] = '(' . preg_replace('/^AND\s+/i', '', $cond) . ')';
        }

        // فلتر مصدر الباركود (تنبيه اللوحة): بلاغات QR القاعات بس
        if (($filters['source'] ?? '') === 'qr') {
            $where[] = $this->columnExists('tickets', 'source')
                ? "LOWER(COALESCE(t.source, '')) LIKE 'qr\\_%'" : '1=0';
        }

        // فرع (مقر) مكان البلاغ: أي مكان مرتبط به بهذا الفرع
        if (!empty($filters['campus'])) {
            $binds[':flt_campus'] = trim((string)$filters['campus']);
            $campusCond = static fn(string $alias): string =>
                "TRIM(COALESCE({$alias}.campus, '')) = :flt_campus";
            $where[] = $this->placeAttributeSql('flt_campus', $campusCond, $campusCond);
        }

        // مبنى مكان البلاغ: عمود building للقاعات/المستودعات/
        // المكاتب، وبادئة اسم المعمل («مبنى 8 - معمل 1») للمعامل
        // بصيغ المبنى الموحدة، بلا مطابقة جزئية (مبنى 1 ≠ مبنى 19)
        if (!empty($filters['building'])) {
            $building = trim((string)$filters['building']);
            $candidates = [$building];
            if (class_exists('Location')) {
                $candidates[] = Location::normalizeBuildingName($building);
                foreach (Location::buildingSearchPrefixes($building) as $prefix) {
                    $candidates[] = $prefix;
                }
            }
            $candidates = array_values(array_unique(array_filter(
                array_map(static fn($v) => trim((string)$v), $candidates),
                static fn($v) => $v !== ''
            )));
            $roomPh = [];
            foreach ($candidates as $i => $candidate) {
                $roomPh[] = ':flt_building' . $i;
                $binds[':flt_building' . $i] = $candidate;
            }
            $labConds = [];
            foreach ($candidates as $i => $candidate) {
                $labConds[] = "TRIM(COALESCE({alias}.name, '')) = :flt_building{$i}";
                foreach ([' - ', ' – ', ' — ', ': '] as $j => $sep) {
                    $key = ':flt_building_like' . $i . '_' . $j;
                    $labConds[] = "{alias}.name LIKE {$key}";
                    $binds[$key] = Database::likeStartsWith($candidate . $sep);
                }
            }
            $where[] = $this->placeAttributeSql(
                'flt_building',
                static fn(string $alias): string => '('
                    . str_replace('{alias}', $alias, implode(' OR ', $labConds)) . ')',
                static fn(string $alias): string =>
                    "TRIM(COALESCE({$alias}.building, '')) IN (" . implode(',', $roomPh) . ')'
            );
        }

        // تاريخ الإنشاء من/إلى (شامل اليومين)
        foreach (['date_from' => '>=', 'date_to' => '<'] as $key => $op) {
            $value = trim((string)($filters[$key] ?? ''));
            if ($value !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
                $bindKey = ':flt_' . $key;
                $where[] = $key === 'date_from'
                    ? "t.created_at >= {$bindKey}"
                    : "t.created_at < DATE_ADD({$bindKey}, INTERVAL 1 DAY)";
                $binds[$bindKey] = $value;
            }
        }

        // متكررة فقط / متأخرة SLA فقط (المعلّق مستبعد من التأخر)
        if (!empty($filters['repeat'])) {
            $where[] = $this->repeatFaultSql();
            // الفلتر مقيد برؤية RepeatFault الحالية نفسها (شارة
            // القائمة): المحاضر/المحدود النطاق لا يستنتج وجود
            // مجموعة لا يرى شارتها من ظهور بلاغه بالفلتر
            $visibleIds = $this->repeatFaultVisibleTicketIds();
            $where[] = $visibleIds === []
                ? '1=0'
                : 't.id IN (' . implode(',', $visibleIds) . ')';
        }
        if (!empty($filters['overdue'])) {
            $where[] = self::overdueSql('t');
        }

        // فلتر مركز العاجلة: عالية جداً / متأخرة عن SLA / بدون مسؤول (مفتوحة بس)
        if (!empty($filters['urgent'])
            && in_array($filters['urgent'], ['critical', 'overdue', 'unassigned'], true)) {
            $where[] = $this->urgentConditionSql((string)$filters['urgent'], $binds, 'flt_urg');
        }

        if (!empty($where)) {
            $baseSql .= " AND " . implode(" AND ", $where);
        }

        return $baseSql;
    }

    private function applyLimitOffset(string $sql, int $limit, int $offset, array &$binds): string
    {
        if ($limit > 0) {
            $sql .= " LIMIT :limit OFFSET :offset";
            $binds[':limit'] = (int)$limit;
            $binds[':offset'] = max(0, (int)$offset);
        }
        return $sql;
    }

    // ---------------- Basic ----------------

    public function getAll(bool $applyScope = true)
    {
        $binds = [];
        $scope = $applyScope ? $this->buildRbacScopeSql($binds, 'rb_all') : '';
        $sql   = $this->baseSelectSql() . $scope . " ORDER BY t.created_at DESC";

        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet();
    }

    /**
     * بلاغات مكان واحد بنفس نطاق getAll وعزله، باستعلام مستهدف
     * بدل تحميل كل البلاغات وفلترتها (صفحة المكان/الخط الزمني).
     * الربط بعائلة النوع: صف ربط قديم بنوع قبل إعادة التصنيف
     * يطابق، والنوع الفعلي يتحقق منه المستدعي عبر attachPlaces.
     */
    public function getForPlace(string $placeType, int $placeId, int $limit = 50)
    {
        if ($placeId <= 0) {
            return [];
        }
        $binds = [];
        $scope = $this->buildRbacScopeSql($binds, 'rb_place');
        $isLab = $placeType === 'lab';
        $legacyCol = $isLab ? 't.lab_id' : 't.classroom_id';
        $junctionTypes = $isLab
            ? "'lab', 'labs'"
            : "'classroom', 'classrooms', 'room', 'warehouse', 'warehouses',"
                . " 'office', 'offices', 'warehouses_offices', 'warehouse_office'";
        $placeCond = " AND {$legacyCol} = :place_id_legacy";
        if ($this->ensureTicketPlacesAvailable()) {
            $placeCond = " AND (EXISTS (SELECT 1 FROM ticket_places tp"
                . " WHERE tp.ticket_id = t.id AND tp.place_id = :place_id_j"
                . " AND tp.place_type IN ({$junctionTypes}))"
                . " OR {$legacyCol} = :place_id_legacy)";
            $binds[':place_id_j'] = $placeId;
        }
        $binds[':place_id_legacy'] = $placeId;
        $limit = max(1, min(200, $limit));
        $sql = $this->baseSelectSql() . $scope . $placeCond
            . " ORDER BY t.created_at DESC LIMIT {$limit}";
        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet() ?: [];
    }

    public function getAllTickets(bool $applyScope = true)
    {
        return $this->getAll($applyScope);
    }

    public function getCount(bool $applyScope = true)
    {
        $binds = [];
        $scope = $applyScope ? $this->buildRbacScopeSql($binds, 'rb_cnt') : '';
        $this->db->query("SELECT COUNT(*) as count FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id WHERE 1=1 {$scope}");
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        $result = $this->db->single();
        return (int)($result->count ?? 0);
    }

    public function getRecentTickets(bool $applyScope = true)
    {
        $binds = [];
        $scope = $applyScope ? $this->buildRbacScopeSql($binds, 'rb_rec') : '';
        $sql   = $this->baseSelectSql() . $scope . " ORDER BY t.created_at DESC LIMIT 5";

        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet();
    }

    /** تنبيه أصحاب الحجوزات المتأثرة بصيانة هالبلاغ (ما يوقف البلاغ لو فشل) */
    private function syncBookingMaintenance(int $ticketId): void
    {
        try {
            if (!class_exists('BookingMaintenance') && defined('APPROOT')
                && is_file(APPROOT . '/models/BookingMaintenance.php')) {
                require_once APPROOT . '/models/BookingMaintenance.php';
            }
            if (class_exists('BookingMaintenance')) {
                (new BookingMaintenance())->syncTicket($ticketId);
            }
        } catch (Throwable $e) {
            error_log('[Ticket::syncBookingMaintenance] ' . $e->getMessage());
        }
    }

    /** يرجع رقم التذكرة الجديدة أو false */
    public function add($data)
    {
        // الأماكن المتعددة: $data['places'] أو بديل lab_id/classroom_id المفرد
        $places = self::normalizePlaces(is_array($data['places'] ?? null) ? $data['places'] : []);
        if ($places === []) {
            if (!empty($data['lab_id'])) $places[] = ['type' => 'lab', 'id' => (int)$data['lab_id']];
            if (!empty($data['classroom_id'])) $places[] = ['type' => 'classroom', 'id' => (int)$data['classroom_id']];
            foreach ((array)($data['warehouse_office_places'] ?? []) as $woPlace) {
                $woType = is_array($woPlace) ? (string)($woPlace['type'] ?? '') : '';
                $woId = is_array($woPlace) ? (int)($woPlace['id'] ?? 0) : 0;
                if (in_array($woType, ['warehouse', 'office'], true) && $woId > 0) {
                    $places[] = ['type' => $woType, 'id' => $woId];
                }
            }
        }
        // عمودا التوافق = أول معمل وأول قاعة من القائمة
        [$data['lab_id'], $data['classroom_id']] = self::firstPlaceIds($places);
        // منع تذكرة بقسم يخالف مكانها (مكانها معمل وقسمها قاعات أو العكس):
        // المكان هو المرجع، فيُصحَّح القسم لقسم المكان قبل الحفظ.
        if (function_exists('departmentConsistentTicketTeam')) {
            $placeSections = [];
            foreach ($places as $place) {
                $placeSections[] = function_exists('departmentScopeSectionForPlaceType')
                    ? departmentScopeSectionForPlaceType((string)$place['type'])
                    : ($place['type'] === 'lab' ? 'labs' : 'classrooms');
            }
            $data['team'] = departmentConsistentTicketTeam(
                trim((string)($data['team'] ?? '')) !== '' ? (string)$data['team'] : 'computer_labs',
                $placeSections
            );
        }

        // ربط أصل: لازم يوجد، ولو فيه مستخدم مسجل لازم عنده
        // assets.view والأصل داخل نطاق مواقعه/عهدته — نفس فحص
        // الكنترولر، عشان أي مسار إنشاء ثاني ما يتجاوزه. الرفض
        // واحد لغير الموجود وخارج النطاق فما يتسرب وجوده.
        if (!empty($data['asset_id'])) {
            $assetId = (int)$data['asset_id'];
            $asset = null;
            try {
                if ($assetId > 0 && $this->columnExists('assets', 'id')) {
                    $locCol = $this->columnExists('assets', 'location_id') ? 'location_id' : 'NULL AS location_id';
                    $asgCol = $this->columnExists('assets', 'assigned_to') ? 'assigned_to' : 'NULL AS assigned_to';
                    $this->db->query("SELECT id, {$locCol}, {$asgCol} FROM assets WHERE id = :aid LIMIT 1");
                    $this->db->bind(':aid', $assetId);
                    $asset = $this->db->single() ?: null;
                }
            } catch (Throwable $e) {
                $asset = null;
            }
            if (!$asset) {
                return false;
            }
            if ((int)($_SESSION['user_id'] ?? 0) > 0) {
                if (function_exists('can') && !can('assets.view')) {
                    return false;
                }
                if (!function_exists('canAccessAssetRow') || !canAccessAssetRow($asset)) {
                    return false;
                }
            }
        }

        $cols = ['created_by','requested_for_user_id','assigned_to','asset_id'];
        if (self::$hasLabColumn) $cols[] = 'lab_id';
        if (self::$hasClassroomColumn) $cols[] = 'classroom_id';
        $cols = array_merge($cols, ['subject','description','contact_info','team','status','priority']);
        if (self::$hasReporterColumns) $cols = array_merge($cols, ['reporter_email','reporter_phone','source']);
        if (self::$hasBeneficiaryColumn) $cols[] = 'beneficiary_id';
        $vals = array_map(fn($c) => $c === 'status' ? "'Open'" : ':' . $c, $cols);
        $this->db->query('INSERT INTO tickets (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')');
        $this->db->bind(':created_by', (int)($data['created_by'] ?? $data['user_id'] ?? 0));
        $this->db->bind(':requested_for_user_id', !empty($data['requested_for_user_id']) ? (int)$data['requested_for_user_id'] : null);
        $this->db->bind(':assigned_to', !empty($data['assigned_to']) ? (int)$data['assigned_to'] : null);
        $this->db->bind(':asset_id', !empty($data['asset_id']) ? (int)$data['asset_id'] : null);
        if (self::$hasLabColumn) $this->db->bind(':lab_id', !empty($data['lab_id']) ? (int)$data['lab_id'] : null);
        if (self::$hasClassroomColumn) $this->db->bind(':classroom_id', !empty($data['classroom_id']) ? (int)$data['classroom_id'] : null);
        $this->db->bind(':subject', $data['subject'] ?? '');
        $this->db->bind(':description', $data['description'] ?? '');
        $this->db->bind(':contact_info', $data['contact_info'] ?? null);
        $this->db->bind(':team', $data['team'] ?? 'IT');
        // أولوية الإنشاء قائمة بيضاء بأي مسار: المعروفة تُطبَّع
        // لرسميتها، والغريبة/الفارغة ترجع لافتراضي آمن
        $this->db->bind(':priority',
            self::normalizePriority($data['priority'] ?? '') ?? 'Medium');
        if (self::$hasReporterColumns) {
            $this->db->bind(':reporter_email', !empty($data['reporter_email']) ? mb_substr((string)$data['reporter_email'], 0, 190) : null);
            $this->db->bind(':reporter_phone', !empty($data['reporter_phone']) ? mb_substr((string)$data['reporter_phone'], 0, 50) : null);
            $this->db->bind(':source', mb_substr((string)($data['source'] ?? ''), 0, 50));
        }
        if (self::$hasBeneficiaryColumn) {
            $this->db->bind(':beneficiary_id', !empty($data['beneficiary_id']) ? (int)$data['beneficiary_id'] : null);
        }
        if (!$this->db->execute()) return false;
        $id = method_exists($this->db, 'lastInsertId') ? (int)$this->db->lastInsertId() : 0;
        if ($id > 0) {
            try {
                $this->db->query("UPDATE tickets SET ticket_no = CONCAT('TCK-', LPAD(id, 6, '0')) WHERE id = :id AND (ticket_no IS NULL OR ticket_no = '')");
                $this->db->bind(':id', $id);
                $this->db->execute();
            } catch (Throwable $e) { /* ticket_no اختياري ببعض النسخ */ }
            $this->insertTicketPlaces($id, $places);
            $this->syncBookingMaintenance($id);
            try {
                if (!class_exists('RepeatFault') && defined('APPROOT')
                    && is_file(APPROOT . '/models/RepeatFault.php')) {
                    require_once APPROOT . '/models/RepeatFault.php';
                }
                if (class_exists('RepeatFault')) (new RepeatFault())->processTicket($id);
            } catch (Throwable $e) {
                error_log('[Ticket repeat fault] ' . $e->getMessage());
            }
            return $id;
        }
        return true;
    }

    public function getTicketsByUserId($user_id)
    {
        $binds = [':uid' => (int)$user_id];
        $departmentScope = $this->departmentScopeSql($binds, 'dept_by_user');
        $sql = $this->baseSelectSql() . "
            AND (
                t.created_by = :uid
                OR t.requested_for_user_id = :uid
                OR t.assigned_to = :uid
            )
            {$departmentScope}
            ORDER BY t.created_at DESC
        ";
        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet();
    }

    public function getTicketsByManagerId($manager_id)
    {
        $binds = [':mid' => (int)$manager_id];
        $scope = $this->buildRbacScopeSql($binds, 'rb_mgr');
        $sql   = $this->baseSelectSql() . "
            AND (
                t.created_by = :mid
                OR t.requested_for_user_id = :mid
                OR t.assigned_to = :mid
                OR u.manager_id = :mid
                OR t.assigned_to IN (SELECT id FROM users WHERE manager_id = :mid)
                OR t.requested_for_user_id IN (SELECT id FROM users WHERE manager_id = :mid)
            )
            {$scope}
            ORDER BY t.created_at DESC
        ";
        $this->db->query($sql);
        foreach ($binds as $k => $v) {
            $this->db->bind($k, $v);
        }
        return $this->db->resultSet();
    }

    public function getTicketById($id)
    {
        $sql = $this->baseSelectSql() . " AND t.id = :id LIMIT 1";
        $this->db->query($sql);
        $this->db->bind(':id', (int)$id);
        return $this->db->single();
    }

    // ---------------- Update ticket (closed_at handled) ----------------

    /**
     * شظية SQL لانتقال التعليق عند تغيير الحالة لقيمة رسمية
     * معروفة: الدخول للمعلّق يبدأ عدّاده (ويبقي بدايته إن كان
     * معلّقاً أصلاً)، والخروج منه يضيف مدته للمجموع المتراكم.
     */
    private static function holdTransitionSql(string $newCanonical): string
    {
        if (!self::$hasOnHoldColumns) {
            return '';
        }
        if ($newCanonical === 'On Hold') {
            return ", on_hold_since = CASE WHEN LOWER(TRIM(COALESCE(status, ''))) IN ("
                . self::statusVariantSqlList('On Hold')
                . ') THEN COALESCE(on_hold_since, NOW()) ELSE NOW() END';
        }
        return ', on_hold_seconds = COALESCE(on_hold_seconds, 0)'
            . ' + CASE WHEN on_hold_since IS NOT NULL'
            . ' THEN GREATEST(0, TIMESTAMPDIFF(SECOND, on_hold_since, NOW())) ELSE 0 END'
            . ', on_hold_since = NULL';
    }

    /**
     * شظية تصفير علامة رفض الإغلاق عند إجراء تالٍ. $clearWhen
     * تعبير SQL يصدق عند الإجراء (تغيير حالة/إسناد)؛ بدونه
     * تُصفَّر دائماً. التعليق وحده ما يمر من هنا فلا يصفّرها.
     */
    private static function closureRejectedClearSql(?string $clearWhen = null): string
    {
        if (!self::$hasClosureRejectedColumn) {
            return '';
        }
        if ($clearWhen === null) {
            return ', closure_rejected_at = NULL';
        }
        return ", closure_rejected_at = CASE WHEN {$clearWhen}"
            . ' THEN NULL ELSE closure_rejected_at END';
    }

    /** شرط SQL «الحالة الحالية ليست $canonical» بصيغها المخزنة */
    private static function statusChangedSql(string $canonical): string
    {
        return "LOWER(TRIM(COALESCE(status, ''))) NOT IN ("
            . self::statusVariantSqlList($canonical) . ')';
    }

    public function updateStatus($id, $status)
    {
        // قائمة بيضاء بالخادم: العربية القديمة تُطبَّع، والغريبة تُرفض
        $status = self::normalizeStatus($status);
        if ($status === null) {
            return false;
        }

        $pendingClosure = $this->pendingClosureRequest((int)$id);
        $escReset = self::$hasManagerEscalationColumns
            ? ', manager_escalated_to = NULL, manager_escalated_at = NULL' : '';
        $closureReset = self::$hasClosureApprovalColumns
            ? ', closure_approval_manager_id = NULL, closure_requested_by = NULL, closure_requested_at = NULL, closure_target_status = NULL' : '';
        $holdSql = self::holdTransitionSql($status);
        $rejectedSql = self::closureRejectedClearSql(self::statusChangedSql($status));
        if ($status === 'Closed' || $status === 'Resolved') {
            $this->db->query("UPDATE tickets SET status = :status, closed_at = COALESCE(closed_at, NOW()), updated_at = NOW(){$escReset}{$closureReset}{$holdSql}{$rejectedSql} WHERE id = :id");
        } else {
            $this->db->query("UPDATE tickets SET status = :status, closed_at = NULL, updated_at = NOW(){$closureReset}{$holdSql}{$rejectedSql} WHERE id = :id");
        }

        $this->db->bind(':status', $status);
        $this->db->bind(':id', (int)$id);
        $done = $this->db->execute();
        if ($done) {
            $this->markClosureRequestCancelled($pendingClosure);
            // رجع انفتح: بلّغ أصحاب الحجوزات، وانقفل: سكّر تنبيهاتهم
            $this->syncBookingMaintenance((int)$id);
        }
        return $done;
    }

    /**
     * حالة ومسؤول بضربة وحدة (منها إلغاء التعيين بـ null)، فما
     * ينحفظ نص التغيير لو فشل النص الثاني. الحالة قائمة بيضاء.
     */
    public function updateStatusAndAssignee($id, $status, $assignedTo, bool $changeAssignee): bool
    {
        $canonical = self::normalizeStatus($status);
        if ($canonical === null) {
            return false;
        }
        $isClosed = in_array($canonical, ['Closed', 'Resolved'], true);
        // الطلب يلغى بتغيير المسؤول فعلاً أو بإغلاق مباشر، لا بحفظ نفس القيم
        $pendingClosure = $this->pendingClosureRequest((int)$id);
        if ($pendingClosure && !$isClosed
            && (!$changeAssignee
                || (int)($pendingClosure->assigned_to ?? 0) === (int)($assignedTo ?? 0))) {
            $pendingClosure = null;
        }
        $closedSql = $isClosed ? 'closed_at = COALESCE(closed_at, NOW())' : 'closed_at = NULL';
        // إغلاق البلاغ أو تغيير مسؤول يصفّر تصعيد المدير: المسؤول
        // الجديد له مديره، ولو تأخر من جديد يتصعّد له مرة وحدة.
        $escSql = '';
        if (self::$hasManagerEscalationColumns && $isClosed) {
            $escSql = ', manager_escalated_to = NULL, manager_escalated_at = NULL';
        } elseif (self::$hasManagerEscalationColumns && $changeAssignee) {
            $escSql = ', manager_escalated_to = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:esc_new_assignee,0)'
                . ' THEN NULL ELSE manager_escalated_to END'
                . ', manager_escalated_at = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:esc_new_assignee2,0)'
                . ' THEN NULL ELSE manager_escalated_at END';
        }
        $closureSql = '';
        if (self::$hasClosureApprovalColumns && $isClosed) {
            $closureSql = ', closure_approval_manager_id = NULL, closure_requested_by = NULL, closure_requested_at = NULL, closure_target_status = NULL';
        } elseif (self::$hasClosureApprovalColumns && $changeAssignee) {
            $closureSql = ', closure_approval_manager_id = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new_assignee,0) THEN NULL ELSE closure_approval_manager_id END'
                . ', closure_requested_by = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new_assignee2,0) THEN NULL ELSE closure_requested_by END'
                . ', closure_requested_at = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new_assignee3,0) THEN NULL ELSE closure_requested_at END'
                . ', closure_target_status = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new_assignee4,0) THEN NULL ELSE closure_target_status END'
                . ', closure_solution = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new_assignee5,0) THEN NULL ELSE closure_solution END'
                . ', closure_solution_by = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new_assignee6,0) THEN NULL ELSE closure_solution_by END'
                . ', closure_solution_at = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new_assignee7,0) THEN NULL ELSE closure_solution_at END';
        }
        $holdSql = self::holdTransitionSql($canonical);
        // رفض الإغلاق يزول بتغيير الحالة أو الإسناد فعلاً، لا بحفظ
        // نفس القيم (تعليق مع نفس الحالة/المسؤول يبقيه ظاهراً)
        $rejectedClearWhen = self::statusChangedSql($canonical)
            . ($changeAssignee
                ? ' OR COALESCE(assigned_to, 0) <> COALESCE(:rej_new_assignee, 0)' : '');
        $rejectedSql = self::closureRejectedClearSql($rejectedClearWhen);
        if ($changeAssignee) {
            $this->db->query("UPDATE tickets SET status = :status{$escSql}{$closureSql}{$holdSql}{$rejectedSql}, assigned_to = :assigned_to, {$closedSql}, updated_at = NOW() WHERE id = :id");
            if ($rejectedSql !== '') {
                $this->db->bind(':rej_new_assignee', !empty($assignedTo) ? (int)$assignedTo : null);
            }
            if ($closureSql !== '' && !$isClosed) {
                foreach ([':closure_new_assignee', ':closure_new_assignee2', ':closure_new_assignee3', ':closure_new_assignee4', ':closure_new_assignee5', ':closure_new_assignee6', ':closure_new_assignee7'] as $closureKey) {
                    $this->db->bind($closureKey, !empty($assignedTo) ? (int)$assignedTo : null);
                }
            }
            if ($escSql !== '' && !$isClosed) {
                $this->db->bind(':esc_new_assignee', !empty($assignedTo) ? (int)$assignedTo : null);
                $this->db->bind(':esc_new_assignee2', !empty($assignedTo) ? (int)$assignedTo : null);
            }
            $this->db->bind(':assigned_to', !empty($assignedTo) ? (int)$assignedTo : null);
        } else {
            $this->db->query("UPDATE tickets SET status = :status, {$closedSql}, updated_at = NOW(){$escSql}{$closureSql}{$holdSql}{$rejectedSql} WHERE id = :id");
        }
        $this->db->bind(':status', $canonical);
        $this->db->bind(':id', (int)$id);
        $done = (bool)$this->db->execute();
        if ($done) {
            $this->markClosureRequestCancelled($pendingClosure);
            $this->syncBookingMaintenance((int)$id);
        }
        return $done;
    }

    public function updateTeam($id, $team, $status = null)
    {
        // التصعيد لا يخلق تعارض مكان/قسم: قسم مخالف لمكان التذكرة يُصحَّح
        // لقسم مكانها حتى لا تختفي عن مسؤول قسمها.
        if (function_exists('departmentConsistentTicketTeam')
            && function_exists('departmentTicketPlaceSections')) {
            $ticket = $this->getTicketById($id);
            if ($ticket) {
                if (empty($ticket->places) && method_exists($this, 'getPlacesForTicket')) {
                    try {
                        $ticket->places = $this->getPlacesForTicket((int)$id);
                    } catch (Throwable $e) {
                        $ticket->places = [];
                    }
                }
                $team = departmentConsistentTicketTeam(
                    (string)$team,
                    departmentTicketPlaceSections($ticket)
                );
            }
        }
        // التصعيد يغيّر القسم والحالة بضربة وحدة، فما يبقى بلاغ
        // مصعّد بقسمه الجديد وحالته القديمة (أو العكس) لو فشل نص الشغل
        $canonical = $status === null ? null : self::normalizeStatus($status);
        if ($status !== null && $canonical === null) {
            return false;
        }
        $pendingClosure = $canonical !== null
            ? $this->pendingClosureRequest((int)$id) : null;
        if ($canonical !== null) {
            $closedSql = in_array($canonical, ['Closed', 'Resolved'], true)
                ? 'closed_at = COALESCE(closed_at, NOW())' : 'closed_at = NULL';
            $closureSql = self::$hasClosureApprovalColumns
                ? ', closure_approval_manager_id = NULL, closure_requested_by = NULL, closure_requested_at = NULL, closure_target_status = NULL, closure_solution = NULL, closure_solution_by = NULL, closure_solution_at = NULL' : '';
            $holdSql = self::holdTransitionSql($canonical);
            $rejectedSql = self::closureRejectedClearSql();
            $this->db->query("UPDATE tickets SET team = :team, status = :status, {$closedSql}{$closureSql}{$holdSql}{$rejectedSql}, updated_at = NOW() WHERE id = :id");
            $this->db->bind(':status', $canonical);
        } else {
            $this->db->query("UPDATE tickets SET team = :team, updated_at = NOW() WHERE id = :id");
        }
        $this->db->bind(':team', $team);
        $this->db->bind(':id', (int)$id);
        $done = $this->db->execute();
        if ($done && $canonical !== null) {
            $this->markClosureRequestCancelled($pendingClosure);
            $this->syncBookingMaintenance((int)$id);
        }
        return $done;
    }

    public function updateAssignedTo($id, $assigned_to)
    {
        $pendingClosure = $this->pendingClosureRequest((int)$id);
        if ($pendingClosure
            && (int)($pendingClosure->assigned_to ?? 0) === (int)($assigned_to ?? 0)) {
            $pendingClosure = null; // نفس المسؤول: الطلب باقٍ
        }
        $escSql = self::$hasManagerEscalationColumns
            ? ', manager_escalated_to = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:esc_new,0) THEN NULL ELSE manager_escalated_to END'
              . ', manager_escalated_at = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:esc_new2,0) THEN NULL ELSE manager_escalated_at END'
            : '';
        $closureSql = self::$hasClosureApprovalColumns
            ? ', closure_approval_manager_id = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new,0) THEN NULL ELSE closure_approval_manager_id END'
              . ', closure_requested_by = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new2,0) THEN NULL ELSE closure_requested_by END'
              . ', closure_requested_at = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new3,0) THEN NULL ELSE closure_requested_at END'
              . ', closure_target_status = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new4,0) THEN NULL ELSE closure_target_status END'
              . ', closure_solution = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new5,0) THEN NULL ELSE closure_solution END'
              . ', closure_solution_by = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new6,0) THEN NULL ELSE closure_solution_by END'
              . ', closure_solution_at = CASE WHEN COALESCE(assigned_to,0) <> COALESCE(:closure_new7,0) THEN NULL ELSE closure_solution_at END'
            : '';
        $rejectedSql = self::closureRejectedClearSql(
            'COALESCE(assigned_to, 0) <> COALESCE(:rej_new, 0)');
        $this->db->query("UPDATE tickets SET updated_at = NOW(){$escSql}{$closureSql}{$rejectedSql}, assigned_to = :assigned_to WHERE id = :id");
        if ($rejectedSql !== '') {
            $this->db->bind(':rej_new', !empty($assigned_to) ? (int)$assigned_to : null);
        }
        if ($closureSql !== '') {
            foreach ([':closure_new', ':closure_new2', ':closure_new3', ':closure_new4', ':closure_new5', ':closure_new6', ':closure_new7'] as $closureKey) {
                $this->db->bind($closureKey, !empty($assigned_to) ? (int)$assigned_to : null);
            }
        }
        if ($escSql !== '') {
            $this->db->bind(':esc_new', !empty($assigned_to) ? (int)$assigned_to : null);
            $this->db->bind(':esc_new2', !empty($assigned_to) ? (int)$assigned_to : null);
        }
        $this->db->bind(':assigned_to', !empty($assigned_to) ? (int)$assigned_to : null);
        $this->db->bind(':id', (int)$id);
        $done = $this->db->execute();
        if ($done) {
            $this->markClosureRequestCancelled($pendingClosure);
        }
        return $done;
    }


    /** أولوية عاجلة تستلزم اعتماد المدير المباشر قبل الإغلاق. */
    public static function isUrgentPriority($priority): bool
    {
        return in_array(mb_strtolower(trim((string)$priority)),
            ['critical', 'urgent', 'high', 'حرجة', 'عاجلة', 'عالية', 'عالية جداً', 'عالية جدا', 'very high'], true);
    }

    /**
     * جدول تاريخ دورات الإغلاق: كل طلب اعتماد وقراره بسطر لا
     * يُصفَّر ولا يُحذف، عكس أعمدة البلاغ الحالية التي تُصفَّر
     * مع كل دورة. يُنشأ تلقائياً.
     */
    /**
     * طلب اعتماد إغلاق قائم قبل إجراء يلغيه (إعادة إسناد/تحويل/
     * تغيير حالة): يُلتقط قبل التصفير ويُعلَّم ملغياً بعد نجاح
     * الإجراء، فلا يبقى بالتاريخ طلب بلا قرار يبدو معلقاً.
     */
    private function pendingClosureRequest(int $ticketId)
    {
        if (!self::$hasClosureApprovalColumns || $ticketId <= 0) {
            return null;
        }
        try {
            $this->db->query('SELECT id, assigned_to, status,
                                     closure_approval_manager_id,
                                     closure_requested_by, closure_requested_at,
                                     closure_target_status, closure_solution
                              FROM tickets WHERE id = :id LIMIT 1');
            $this->db->bind(':id', $ticketId);
            $row = $this->db->single() ?: null;
            return $row && (int)($row->closure_approval_manager_id ?? 0) > 0
                ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** تعليم طلب ملتقط ملغياً بالتاريخ (لا يوقف الإجراء لو فشل) */
    private function markClosureRequestCancelled($before): void
    {
        if (!$before) return;
        try {
            $ticketId = (int)($before->id ?? 0);
            $managerId = (int)($before->closure_approval_manager_id ?? 0);
            if ($ticketId <= 0 || $managerId <= 0) return;
            $actorId = (int)($_SESSION['user_id'] ?? 0);
            $actorName = mb_substr(trim((string)($_SESSION['user_name'] ?? '')), 0, 190);
            $this->ensureClosureHistoryTable();
            $this->db->query("UPDATE ticket_closure_history SET
                    decision = 'cancelled', decided_by = :actor,
                    decided_by_name = :actor_name, decided_at = NOW()
                WHERE ticket_id = :tid AND manager_id = :mgr
                  AND decision IS NULL
                ORDER BY id DESC LIMIT 1");
            $this->db->bind(':actor', $actorId > 0 ? $actorId : null);
            $this->db->bind(':actor_name', $actorName);
            $this->db->bind(':tid', $ticketId);
            $this->db->bind(':mgr', $managerId);
            if ($this->db->execute() && $this->db->rowCount() > 0) {
                return;
            }
            // طلب سابق لجدول التاريخ: سطر ملغي ببياناته المحفوظة
            $this->db->query("INSERT INTO ticket_closure_history
                (ticket_id, requested_by, manager_id, target_status, solution,
                 requested_at, decision, decided_by, decided_by_name, decided_at)
                VALUES (:tid, :req, :mgr, :target, :solution,
                        COALESCE(:requested_at, NOW()), 'cancelled', :actor,
                        :actor_name, NOW())");
            $this->db->bind(':tid', $ticketId);
            $reqBy = (int)($before->closure_requested_by ?? 0);
            $this->db->bind(':req', $reqBy > 0 ? $reqBy : null);
            $this->db->bind(':mgr', $managerId);
            $this->db->bind(':target', (string)($before->closure_target_status ?? ''));
            $this->db->bind(':solution', (string)($before->closure_solution ?? ''));
            $this->db->bind(':requested_at', $before->closure_requested_at ?? null);
            $this->db->bind(':actor', $actorId > 0 ? $actorId : null);
            $this->db->bind(':actor_name', $actorName);
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[Ticket::markClosureRequestCancelled] ' . $e->getMessage());
        }
    }

    private function ensureClosureHistoryTable(): void
    {
        try {
            $this->db->query("CREATE TABLE IF NOT EXISTS `ticket_closure_history` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `ticket_id` INT UNSIGNED NOT NULL,
                `requested_by` INT UNSIGNED NULL,
                `manager_id` INT UNSIGNED NULL,
                `target_status` VARCHAR(20) NOT NULL DEFAULT '',
                `solution` TEXT NULL,
                `requested_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `decision` VARCHAR(20) NULL,
                `decided_by` INT UNSIGNED NULL,
                `decided_by_name` VARCHAR(190) NOT NULL DEFAULT '',
                `decision_reason` VARCHAR(500) NOT NULL DEFAULT '',
                `decided_at` DATETIME NULL,
                `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_tch_ticket` (`ticket_id`, `id`),
                KEY `idx_tch_manager` (`manager_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[Ticket::ensureClosureHistoryTable] ' . $e->getMessage());
        }
    }

    /** تسجيل طلب إغلاق جديد بالتاريخ (لا يوقف الطلب لو فشل) */
    private function recordClosureRequestHistory(
        int $ticketId, int $managerId, int $requestedBy,
        string $targetStatus, string $solution
    ): void {
        try {
            $this->ensureClosureHistoryTable();
            $this->db->query("INSERT INTO ticket_closure_history
                (ticket_id, requested_by, manager_id, target_status, solution, requested_at)
                VALUES (:tid, :req, :mgr, :target, :solution, NOW())");
            $this->db->bind(':tid', $ticketId);
            $this->db->bind(':req', $requestedBy > 0 ? $requestedBy : null);
            $this->db->bind(':mgr', $managerId > 0 ? $managerId : null);
            $this->db->bind(':target', $targetStatus);
            $this->db->bind(':solution', mb_substr(trim($solution), 0, 5000));
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[Ticket::recordClosureRequestHistory] ' . $e->getMessage());
        }
    }

    /**
     * تسجيل قرار إغلاق بالتاريخ: يُكمل أحدث طلب بلا قرار لهذا
     * البلاغ/المدير، وإن غاب (طلب سابق للجدول) يُنشأ سطر ببيانات
     * الطلب المحفوظة على البلاغ. لا يوقف القرار لو فشل.
     */
    private function recordClosureDecisionHistory(
        int $ticketId, int $managerId, bool $approve,
        int $actorId, string $actorName, string $reason, $before
    ): void {
        try {
            $this->ensureClosureHistoryTable();
            $this->db->query("UPDATE ticket_closure_history SET
                    decision = :decision, decided_by = :actor,
                    decided_by_name = :actor_name,
                    decision_reason = :reason, decided_at = NOW()
                WHERE ticket_id = :tid AND manager_id = :mgr
                  AND decision IS NULL
                ORDER BY id DESC LIMIT 1");
            $this->db->bind(':decision', $approve ? 'approved' : 'rejected');
            $this->db->bind(':actor', $actorId > 0 ? $actorId : null);
            $this->db->bind(':actor_name', mb_substr(trim($actorName), 0, 190));
            $this->db->bind(':reason', mb_substr(trim($reason), 0, 500));
            $this->db->bind(':tid', $ticketId);
            $this->db->bind(':mgr', $managerId);
            if ($this->db->execute() && $this->db->rowCount() > 0) {
                return;
            }
            $this->db->query("INSERT INTO ticket_closure_history
                (ticket_id, requested_by, manager_id, target_status, solution,
                 requested_at, decision, decided_by, decided_by_name,
                 decision_reason, decided_at)
                VALUES (:tid, :req, :mgr, :target, :solution,
                        COALESCE(:requested_at, NOW()), :decision, :actor,
                        :actor_name, :reason, NOW())");
            $this->db->bind(':tid', $ticketId);
            $reqBy = (int)($before->closure_requested_by ?? 0);
            $this->db->bind(':req', $reqBy > 0 ? $reqBy : null);
            $this->db->bind(':mgr', $managerId > 0 ? $managerId : null);
            $this->db->bind(':target', (string)($before->closure_target_status ?? ''));
            $this->db->bind(':solution', (string)($before->closure_solution ?? ''));
            $this->db->bind(':requested_at', $before->closure_requested_at ?? null);
            $this->db->bind(':decision', $approve ? 'approved' : 'rejected');
            $this->db->bind(':actor', $actorId > 0 ? $actorId : null);
            $this->db->bind(':actor_name', mb_substr(trim($actorName), 0, 190));
            $this->db->bind(':reason', mb_substr(trim($reason), 0, 500));
            $this->db->execute();
        } catch (Throwable $e) {
            error_log('[Ticket::recordClosureDecisionHistory] ' . $e->getMessage());
        }
    }

    /** تاريخ دورات إغلاق بلاغ، الأحدث أولاً (للعرض للطاقم) */
    public function getClosureHistory(int $ticketId): array
    {
        if ($ticketId <= 0) return [];
        try {
            $this->ensureClosureHistoryTable();
            $this->db->query("SELECT h.*, ru.name AS requested_by_name,
                                     mu.name AS manager_name
                              FROM ticket_closure_history h
                              LEFT JOIN users ru ON ru.id = h.requested_by
                              LEFT JOIN users mu ON mu.id = h.manager_id
                              WHERE h.ticket_id = :tid
                              ORDER BY h.id DESC");
            $this->db->bind(':tid', $ticketId);
            return $this->db->resultSet() ?: [];
        } catch (Throwable $e) {
            error_log('[Ticket::getClosureHistory] ' . $e->getMessage());
            return [];
        }
    }

    /** تغيير أولوية البلاغ (قائمة بيضاء) */
    public function updatePriority(int $ticketId, string $priority): bool
    {
        $canonical = self::normalizePriority($priority);
        if ($ticketId <= 0 || $canonical === null) {
            return false;
        }
        try {
            $this->db->query('UPDATE tickets SET priority = :priority, updated_at = NOW() WHERE id = :id');
            $this->db->bind(':priority', $canonical);
            $this->db->bind(':id', $ticketId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[Ticket::updatePriority] ' . $e->getMessage());
            return false;
        }
    }

    /** تعديل عنوان/وصف البلاغ */
    public function updateSubjectDescription(int $ticketId, string $subject, string $description): bool
    {
        $subject = mb_substr(trim($subject), 0, 190);
        if ($ticketId <= 0 || $subject === '') {
            return false;
        }
        try {
            $this->db->query('UPDATE tickets SET subject = :subject, description = :description, updated_at = NOW() WHERE id = :id');
            $this->db->bind(':subject', $subject);
            $this->db->bind(':description', $description);
            $this->db->bind(':id', $ticketId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            error_log('[Ticket::updateSubjectDescription] ' . $e->getMessage());
            return false;
        }
    }

    public function hasClosureApprovalColumns(): bool
    {
        return self::$hasClosureApprovalColumns;
    }

    /**
     * إنشاء طلب اعتماد إغلاق ذرياً دون إغلاق البلاغ. يرجع:
     * created | already | stale | unavailable
     */
    public function requestClosureApproval(
        int $ticketId,
        int $managerId,
        int $requestedBy,
        int $assigneeId,
        string $targetStatus,
        string $solution = ''
    ): string {
        $targetStatus = self::normalizeStatus($targetStatus);
        if (!self::$hasClosureApprovalColumns || $ticketId <= 0
            || $managerId <= 0 || $requestedBy <= 0 || $assigneeId <= 0
            || !in_array($targetStatus, ['Resolved', 'Closed'], true)) {
            return 'unavailable';
        }
        try {
            $rejectedSql = self::$hasClosureRejectedColumn
                ? 'closure_rejected_at = NULL,' : '';
            $this->db->query("UPDATE tickets SET
                    closure_approval_manager_id = :manager,
                    closure_requested_by = :requester,
                    closure_requested_at = NOW(),
                    closure_target_status = :target,
                    closure_solution = :solution,
                    closure_solution_by = :requester2,
                    closure_solution_at = NOW(),
                    closure_decision_by = NULL,
                    closure_decision_by_name = '',
                    closure_decision_at = NULL,
                    closure_decision_reason = '',
                    {$rejectedSql}
                    updated_at = NOW()
                WHERE id = :id AND assigned_to = :assignee
                  AND closure_approval_manager_id IS NULL
                  AND " . self::openStatusSql('status') . "
                  AND EXISTS (SELECT 1 FROM users mu
                              WHERE mu.id = :manager2
                                AND COALESCE(mu.is_active, 1) = 1
                                AND LOWER(TRIM(COALESCE(mu.role, ''))) <> 'lecturer')");
            $this->db->bind(':manager', $managerId);
            $this->db->bind(':manager2', $managerId);
            $this->db->bind(':requester', $requestedBy);
            $this->db->bind(':requester2', $requestedBy);
            $this->db->bind(':solution', mb_substr(trim($solution), 0, 5000));
            $this->db->bind(':target', $targetStatus);
            $this->db->bind(':id', $ticketId);
            $this->db->bind(':assignee', $assigneeId);
            if ($this->db->execute() && $this->db->rowCount() > 0) {
                $this->recordClosureRequestHistory(
                    $ticketId, $managerId, $requestedBy, $targetStatus, $solution);
                return 'created';
            }
            $ticket = $this->getTicketById($ticketId);
            return $ticket && (int)($ticket->closure_approval_manager_id ?? 0) > 0
                && self::isOpenStatus($ticket->status ?? '')
                ? 'already' : 'stale';
        } catch (Throwable $e) {
            error_log('[Ticket::requestClosureApproval] ' . $e->getMessage());
            return 'unavailable';
        }
    }

    /**
     * قرار اعتماد الإغلاق ذرياً. الاعتماد يغلق بالحالة المطلوبة،
     * والرفض يعيد البلاغ إلى قيد المعالجة. يرجع true عند الانتقال الفعلي.
     */
    public function decideClosureApproval(
        int $ticketId,
        int $managerId,
        int $assigneeId,
        bool $approve,
        int $actorId,
        string $actorName,
        string $reason = '',
        ?string $targetOverride = null,
        bool $superAdminOverride = false
    ): bool {
        if (!self::$hasClosureApprovalColumns || $ticketId <= 0
            || $managerId <= 0 || $assigneeId <= 0 || $actorId <= 0) {
            return false;
        }
        try {
            $before = $this->getTicketById($ticketId);
            $escReset = self::$hasManagerEscalationColumns && $approve
                ? ', manager_escalated_to = NULL, manager_escalated_at = NULL' : '';
            $targetOverride = in_array($targetOverride, ['Resolved', 'Closed'], true)
                ? $targetOverride : null;
            $statusSql = $approve
                ? ($targetOverride !== null
                    ? "status = :target_override, closed_at = COALESCE(closed_at, NOW())"
                    : "status = closure_target_status, closed_at = COALESCE(closed_at, NOW())")
                : "status = 'In Progress', closed_at = NULL";
            // القرار يخرج البلاغ من التعليق إن كان معلّقاً (يُحتسب
            // زمنه بالمجموع)، والرفض يعلّم حالة العرض «مرفوض الإغلاق»
            $holdSql = self::holdTransitionSql($approve ? 'Closed' : 'In Progress');
            $rejectedSql = !self::$hasClosureRejectedColumn ? ''
                : ($approve ? ', closure_rejected_at = NULL'
                            : ', closure_rejected_at = NOW()');
            $this->db->query("UPDATE tickets SET
                    {$statusSql},
                    closure_approval_manager_id = NULL,
                    closure_requested_by = NULL,
                    closure_requested_at = NULL,
                    closure_target_status = NULL,
                    closure_decision_by = :actor,
                    closure_decision_by_name = :actor_name,
                    closure_decision_at = NOW(),
                    closure_decision_reason = :reason,
                    updated_at = NOW(){$escReset}{$holdSql}{$rejectedSql}
                WHERE id = :id AND assigned_to = :assignee
                  AND closure_approval_manager_id = :manager
                  AND closure_target_status IN ('Resolved', 'Closed')
                  AND " . self::openStatusSql('status') . "
                  AND EXISTS (SELECT 1 FROM users mu
                              WHERE mu.id = :manager2
                                AND (:super_override = 1
                                     OR (COALESCE(mu.is_active, 1) = 1
                                         AND LOWER(TRIM(COALESCE(mu.role, ''))) <> 'lecturer')))");
            // المشرف العام يقرر ولو عُطّل المدير بعد طلب الاعتماد
            // أو صار محاضراً، فلا يعلق البلاغ بانتظار من لا يقدر يقرر
            $this->db->bind(':super_override', $superAdminOverride ? 1 : 0);
            $this->db->bind(':actor', $actorId);
            $this->db->bind(':actor_name', mb_substr(trim($actorName), 0, 190));
            $this->db->bind(':reason', mb_substr(trim($reason), 0, 500));
            $this->db->bind(':id', $ticketId);
            $this->db->bind(':assignee', $assigneeId);
            $this->db->bind(':manager', $managerId);
            $this->db->bind(':manager2', $managerId);
            if ($approve && $targetOverride !== null) {
                $this->db->bind(':target_override', $targetOverride);
            }
            $done = (bool)$this->db->execute() && $this->db->rowCount() > 0;
            if ($done) {
                $this->recordClosureDecisionHistory(
                    $ticketId, $managerId, $approve, $actorId, $actorName, $reason, $before);
                $this->syncBookingMaintenance($ticketId);
            }
            return $done;
        } catch (Throwable $e) {
            error_log('[Ticket::decideClosureApproval] ' . $e->getMessage());
            return false;
        }
    }

    /** حفظ وصف الحل/الإجراء (إغلاق المدير المباشر أو مسودة الفني). */
    public function saveClosureSolution(int $ticketId, string $solution, int $by): bool
    {
        if (!self::$hasClosureApprovalColumns || $ticketId <= 0) return false;
        try {
            $solution = mb_substr(trim($solution), 0, 5000);
            $this->db->query('UPDATE tickets SET closure_solution = :solution,'
                . ' closure_solution_by = :by,'
                . ' closure_solution_at = ' . ($solution === '' ? 'NULL' : 'NOW()')
                . ' WHERE id = :id');
            $this->db->bind(':solution', $solution === '' ? null : $solution);
            $this->db->bind(':by', $solution === '' ? null : $by);
            $this->db->bind(':id', $ticketId);
            return (bool)$this->db->execute();
        } catch (Throwable $e) {
            return false;
        }
    }

    /** بريد اعتماد الإغلاق إن توفر SMTP؛ الجرس محسوب من الحالة نفسها. */
    public function sendClosureApprovalEmail(
        int $recipientId,
        int $ticketId,
        string $subjectText,
        string $bodyText
    ): void {
        if ($recipientId <= 0 || $ticketId <= 0) return;
        try {
            $this->db->query('SELECT email FROM users WHERE id = :id AND is_active = 1 LIMIT 1');
            $this->db->bind(':id', $recipientId);
            $email = trim((string)($this->db->single()->email ?? ''));
            if ($email === '') return;
            if (!function_exists('send_html_email') && defined('APPROOT')
                && is_file(APPROOT . '/helpers/mail_helper.php')) {
                require_once APPROOT . '/helpers/mail_helper.php';
            }
            if (!function_exists('send_html_email')) return;
            $link = function_exists('absoluteUrl')
                ? absoluteUrl('tickets/show', ['id' => $ticketId]) : '';
            $html = '<p dir="rtl">' . htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8') . '</p>'
                . ($link !== '' ? '<p dir="rtl"><a href="'
                    . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">'
                    . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>' : '');
            send_html_email($email, $subjectText, $html);
        } catch (Throwable $e) {
            error_log('[Ticket::sendClosureApprovalEmail] ' . $e->getMessage());
        }
    }

    /**
     * تصعيد البلاغات المتأخرة للمدير المباشر للمسؤول.
     * متأخر = مفتوح وتجاوز SLA أولويته، أو ما تحدّث من أيام المتابعة.
     * مرة وحدة لكل مسؤول ومدير: تغيير المسؤول/الإغلاق يصفّر التصعيد،
     * وتغيير المدير ينقله للمدير الجديد (القديم ما يبقى عالقاً)،
     * ولو صار المدير غير صالح (محذوف/موقف/محاضر/بدون مدير) يُصفَّر.
     * شرط التأخر الدقيق داخل SQL نفسه: قبل كذا كان الفلتر تقريبياً
     * (أصغر SLA) ثم يُرفض بالـPHP، فأقدم 50 بلاغاً غير مستحق تحجز
     * المسح كل مرة وتمنع الأحدث المستحق من الوصول أبداً.
     * يرجع عدد المصعّدة/المنقولة بهذا المسح.
     */
    public function escalateDelayedToManagers(int $limit = 50): int
    {
        if (!self::$hasManagerEscalationColumns) {
            return 0;
        }
        $done = 0;
        try {
            $followDays = $this->followupDays();

            // تصعيد عالق لمدير ما عاد صالحاً: صفّره عشان ما يبقى
            // عند مدير قديم/محاضر/موقف، والمسح تحت يعيد تصعيده
            // للمدير الحالي إن كان صالحاً والبلاغ لسه متأخراً.
            $this->db->query(
                "UPDATE tickets t
                 LEFT JOIN users au ON au.id = t.assigned_to
                 LEFT JOIN users mu ON mu.id = au.manager_id
                 SET t.manager_escalated_to = NULL, t.manager_escalated_at = NULL
                 WHERE t.manager_escalated_to IS NOT NULL
                   AND (au.id IS NULL
                        OR au.manager_id IS NULL
                        OR au.manager_id = t.assigned_to
                        OR mu.id IS NULL
                        OR COALESCE(mu.is_active, 1) <> 1
                        OR LOWER(TRIM(COALESCE(mu.role, ''))) = 'lecturer')");
            $this->db->execute();

            // SLA قسم×أولوية والعمر الفعّال بدون زمن التعليق،
            // والمعلّق ما يُحال للمدير أثناء تعليقه أبداً
            $slaCase = self::slaHoursSqlCase('t.team', 't.priority');
            $holdCols = self::$hasOnHoldColumns
                ? 't.on_hold_since, t.on_hold_seconds,' : '';
            $this->db->query(
                "SELECT t.id, t.subject, t.status, t.priority, t.team, t.assigned_to,
                        t.created_at, {$holdCols}
                        (TIMESTAMPDIFF(SECOND, t.created_at, NOW()) - "
                        . self::holdSecondsSql('t') . ") AS elapsed_seconds,
                        TIMESTAMPDIFF(DAY, {$this->followupLastActivitySql()}, NOW()) AS stale_days,
                        au.name AS assignee_name, au.manager_id AS manager_id,
                        mu.name AS manager_name, mu.email AS manager_email
                 FROM tickets t
                 JOIN users au ON au.id = t.assigned_to
                 JOIN users mu ON mu.id = au.manager_id
                 WHERE " . self::openStatusSql() . "
                   AND LOWER(TRIM(COALESCE(t.status, ''))) NOT IN ("
                   . self::statusVariantSqlList('On Hold') . ")
                   AND (t.manager_escalated_to IS NULL
                        OR t.manager_escalated_to <> au.manager_id)
                   AND au.manager_id IS NOT NULL AND au.manager_id <> t.assigned_to
                   AND COALESCE(mu.is_active, 1) = 1
                   AND LOWER(TRIM(COALESCE(mu.role, ''))) <> 'lecturer'
                   AND ((TIMESTAMPDIFF(SECOND, t.created_at, NOW()) - "
                        . self::holdSecondsSql('t') . ") >= ({$slaCase}) * 3600
                        OR TIMESTAMPDIFF(DAY, {$this->followupLastActivitySql()}, NOW()) >= :follow_days)
                 ORDER BY t.created_at ASC
                 LIMIT " . max(1, min(200, $limit)));
            $this->db->bind(':follow_days', $followDays);
            $rows = $this->db->resultSet() ?: [];

            foreach ($rows as $t) {
                $slaHours = function_exists('slaHoursForTicket')
                    ? max(1, slaHoursForTicket((string)($t->team ?? ''), (string)($t->priority ?? ''))) : 24;
                $overdue = (int)($t->elapsed_seconds ?? 0) >= $slaHours * 3600;
                $stale = (int)($t->stale_days ?? 0) >= $followDays;
                if (!$overdue && !$stale) {
                    continue;
                }
                $ticketId = (int)$t->id;
                $managerId = (int)$t->manager_id;
                // ذري: لو مسح ثاني سبقنا ما ينكتب ولا ينرسل شي مرتين،
                // ولو تغيّر المسؤول أو مديره بين القراءة والكتابة ما نكتب
                // تصعيداً لمدير ما عاد مديره. النقل من مدير قديم مسموح.
                $this->db->query("UPDATE tickets
                                  SET manager_escalated_to = :mid, manager_escalated_at = NOW()
                                  WHERE id = :id
                                    AND (manager_escalated_to IS NULL
                                         OR manager_escalated_to <> :mid2)
                                    AND assigned_to = :assignee
                                    AND EXISTS (SELECT 1 FROM users au2
                                                WHERE au2.id = tickets.assigned_to
                                                  AND au2.manager_id = :mid3)");
                $this->db->bind(':mid', $managerId);
                $this->db->bind(':mid2', $managerId);
                $this->db->bind(':mid3', $managerId);
                $this->db->bind(':id', $ticketId);
                $this->db->bind(':assignee', (int)$t->assigned_to);
                if (!$this->db->execute() || $this->db->rowCount() < 1) {
                    continue;
                }
                $done++;

                // ملاحظة داخلية بالخط الزمني بدون رفع updated_at
                // (رفعه يصفّر عدّاد المتابعة ويخفي التأخر)
                try {
                    $note = function_exists('t')
                        ? t('tickets_manager_escalated_note', [
                            'manager' => (string)($t->manager_name ?? ''),
                            'assignee' => (string)($t->assignee_name ?? ''),
                        ])
                        : 'تمت إحالة البلاغ إلى المدير المباشر بسبب التأخر.';
                    $internalCol = self::$hasUpdateInternalColumn ? ', is_internal' : '';
                    $internalVal = self::$hasUpdateInternalColumn ? ', 1' : '';
                    $this->db->query("INSERT INTO ticket_updates
                        (ticket_id, user_id, action, comment, old_status, new_status,
                         old_assignee_id, new_assignee_id{$internalCol})
                        VALUES (:tid, :uid, 'manager_escalation', :comment, :st, :st2,
                                :asg, :asg2{$internalVal})");
                    $this->db->bind(':tid', $ticketId);
                    $this->db->bind(':uid', $managerId);
                    $this->db->bind(':comment', $note);
                    $this->db->bind(':st', (string)($t->status ?? 'Open'));
                    $this->db->bind(':st2', (string)($t->status ?? 'Open'));
                    $this->db->bind(':asg', (int)$t->assigned_to);
                    $this->db->bind(':asg2', (int)$t->assigned_to);
                    $this->db->execute();
                } catch (Throwable $e) {
                    error_log('[Ticket::escalateDelayedToManagers note] ' . $e->getMessage());
                }

                // بريد للمدير إن توفرت دالة الإرسال (الجرس يشتغل دايماً)
                $email = trim((string)($t->manager_email ?? ''));
                if ($email !== '' && !function_exists('send_html_email')
                    && defined('APPROOT') && is_file(APPROOT . '/helpers/mail_helper.php')) {
                    require_once APPROOT . '/helpers/mail_helper.php';
                }
                if ($email !== '' && function_exists('send_html_email')) {
                    try {
                        $subject = function_exists('t')
                            ? t('tickets_manager_escalated_alert_title', ['id' => $ticketId])
                            : 'بلاغ متأخر أُحيل إليك: #' . $ticketId;
                        $body = function_exists('t')
                            ? t('tickets_manager_escalated_alert_message', [
                                'subject' => renamedTicketSubject((string)($t->subject ?? '')),
                                'assignee' => (string)($t->assignee_name ?? ''),
                            ]) : renamedTicketSubject((string)($t->subject ?? ''));
                        $link = function_exists('absoluteUrl')
                            ? absoluteUrl('tickets/show', ['id' => $ticketId]) : '';
                        $html = '<p dir="rtl">' . htmlspecialchars($body, ENT_QUOTES, 'UTF-8') . '</p>'
                            . ($link !== '' ? '<p dir="rtl"><a href="'
                                . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">'
                                . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '</a></p>' : '');
                        send_html_email($email, $subject, $html);
                    } catch (Throwable $e) {
                        error_log('[Ticket::escalateDelayedToManagers mail] ' . $e->getMessage());
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[Ticket::escalateDelayedToManagers] ' . $e->getMessage());
        }
        return $done;
    }

    public function getDistinctTeams(): array
    {
        $this->db->query("SELECT DISTINCT team FROM tickets WHERE team IS NOT NULL AND team <> '' ORDER BY team ASC");
        $rows = $this->db->resultSet();
        $teams = [];
        foreach ($rows as $r) $teams[] = $r->team;
        return $teams;
    }

    // ---------------- Filters + Pagination ----------------

    public function countSearchAll(array $filters = []): int
    {
        $binds = [];
        $scope = $this->buildRbacScopeSql($binds, 'rb_csa');
        $sql   = "SELECT COUNT(DISTINCT t.id) AS cnt " . $this->baseFromSql() . $scope;
        $sql   = $this->applyFiltersToSql($sql, $filters, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        $row = $this->db->single();
        return (int)($row->cnt ?? 0);
    }

    /**
     * عدّادات حالات العرض الست بنفس نطاق القائمة وفلاترها الحالية
     * (عدا فلتر الحالة نفسه)، باستعلام واحد. مجموعها = عدد
     * القائمة بدون فلتر حالة، لأن الحالات الست تقسّم البلاغات.
     * يرجع [open=>n, in_progress=>n, on_hold=>n,
     * pending_closure=>n, closure_rejected=>n, closed=>n].
     */
    public function displayStatusCounts(array $filters = []): array
    {
        $out = array_fill_keys(self::displayStatusKeys(), 0);
        try {
            unset($filters['status']);
            $binds = [];
            $scope = $this->buildRbacScopeSql($binds, 'rb_dsc');
            $selects = [];
            foreach (self::displayStatusKeys() as $key) {
                $selects[] = 'COUNT(DISTINCT CASE WHEN '
                    . self::displayStatusSql($key, 't')
                    . " THEN t.id END) AS cnt_{$key}";
            }
            $sql = 'SELECT ' . implode(', ', $selects)
                . $this->baseFromSql() . $scope;
            $sql = $this->applyFiltersToSql($sql, $filters, $binds);
            $this->db->query($sql);
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            $row = $this->db->single();
            if ($row) {
                foreach (self::displayStatusKeys() as $key) {
                    $out[$key] = (int)($row->{'cnt_' . $key} ?? 0);
                }
            }
        } catch (Throwable $e) {
            error_log('[Ticket::displayStatusCounts] ' . $e->getMessage());
        }
        return $out;
    }

    public function countSearchByManagerId(int $managerId, array $filters = []): int
    {
        $binds = [':mid' => $managerId];
        $scope = $this->buildRbacScopeSql($binds, 'rb_csm');
        $sql   = "SELECT COUNT(DISTINCT t.id) AS cnt " . $this->baseFromSql() . "
            AND (
                t.created_by = :mid
                OR t.requested_for_user_id = :mid
                OR t.assigned_to = :mid
                OR u.manager_id = :mid
                OR t.assigned_to IN (SELECT id FROM users WHERE manager_id = :mid)
                OR t.requested_for_user_id IN (SELECT id FROM users WHERE manager_id = :mid)
            )
            {$scope}
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        $row = $this->db->single();
        return (int)($row->cnt ?? 0);
    }

    public function countSearchByUserId(int $userId, array $filters = []): int
    {
        $binds = [':uid' => $userId];
        $departmentScope = $this->departmentScopeSql($binds, 'dept_count_user');
        $sql = "SELECT COUNT(DISTINCT t.id) AS cnt " . $this->baseFromSql() . "
            AND (
                t.created_by = :uid
                OR t.requested_for_user_id = :uid
                OR t.assigned_to = :uid
            )
            {$departmentScope}
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        $row = $this->db->single();
        return (int)($row->cnt ?? 0);
    }

    public function searchAllPaged(array $filters = [], int $limit = 15, int $offset = 0)
    {
        $binds = [];
        $scope = $this->buildRbacScopeSql($binds, 'rb_sap');
        $sql   = $this->baseSelectSql() . $scope;
        $sql   = $this->applyFiltersToSql($sql, $filters, $binds);
        $sql  .= " ORDER BY t.created_at DESC";
        $sql   = $this->applyLimitOffset($sql, $limit, $offset, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet();
    }

    public function searchByManagerIdPaged(int $managerId, array $filters = [], int $limit = 15, int $offset = 0)
    {
        $binds = [':mid' => $managerId];
        $scope = $this->buildRbacScopeSql($binds, 'rb_smp');
        $sql   = $this->baseSelectSql() . "
            AND (
                t.created_by = :mid
                OR t.requested_for_user_id = :mid
                OR t.assigned_to = :mid
                OR u.manager_id = :mid
                OR t.assigned_to IN (SELECT id FROM users WHERE manager_id = :mid)
                OR t.requested_for_user_id IN (SELECT id FROM users WHERE manager_id = :mid)
            )
            {$scope}
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);
        $sql .= " ORDER BY t.created_at DESC";
        $sql = $this->applyLimitOffset($sql, $limit, $offset, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet();
    }

    public function searchByUserIdPaged(int $userId, array $filters = [], int $limit = 15, int $offset = 0)
    {
        $binds = [':uid' => $userId];
        $departmentScope = $this->departmentScopeSql($binds, 'dept_search_user');
        $sql = $this->baseSelectSql() . "
            AND (
                t.created_by = :uid
                OR t.requested_for_user_id = :uid
                OR t.assigned_to = :uid
            )
            {$departmentScope}
        ";
        $sql = $this->applyFiltersToSql($sql, $filters, $binds);
        $sql .= " ORDER BY t.created_at DESC";
        $sql = $this->applyLimitOffset($sql, $limit, $offset, $binds);

        $this->db->query($sql);
        foreach ($binds as $k => $v) $this->db->bind($k, $v);
        return $this->db->resultSet();
    }

    // ---------------- Timeline (Updates) ----------------

    /**
     * نص حركة ظاهرة للمبلّغ (حالة/مسؤول) بدون أي نص تعليق.
     * يُستخدم بصفحة الباركود اللي تعرض التعليق بس، فالحركة
     * المنفصلة عن التعليق الداخلي توصل المبلّغ كجملة واضحة.
     */
    private static function visibleEventText($row): string
    {
        $parts = [];
        $oldStatus = self::normalizeStatus($row->old_status ?? '')
            ?? trim((string)($row->old_status ?? ''));
        $newStatus = self::normalizeStatus($row->new_status ?? ($row->status ?? ''))
            ?? trim((string)($row->new_status ?? ($row->status ?? '')));
        if ($newStatus !== '' && $newStatus !== $oldStatus) {
            if ($newStatus === 'Escalated') {
                $parts[] = function_exists('t') ? t('tickets_system_escalated') : 'Escalated';
            } else {
                $labelKeys = [
                    'Open' => 'tickets_status_open',
                    'In Progress' => 'tickets_status_in_progress',
                    'On Hold' => 'tickets_status_on_hold',
                    'Resolved' => 'tickets_status_closed',
                    'Closed' => 'tickets_status_closed',
                    'Escalated' => 'tickets_status_escalated',
                ];
                $label = isset($labelKeys[$newStatus]) && function_exists('t')
                    ? t($labelKeys[$newStatus]) : $newStatus;
                $parts[] = function_exists('t')
                    ? t('tickets_system_status', ['status' => $label])
                    : ('Status: ' . $label);
            }
        }
        $oldAssignee = (int)($row->old_assignee_id ?? 0);
        $newAssignee = (int)($row->new_assignee_id ?? 0);
        if ($oldAssignee !== $newAssignee) {
            // سطح المبلّغ (باركود): اسم المسؤول ما يطلع أبداً،
            // «فريق الدعم» بس، مثل حجب صفحة التفاصيل لغير الطاقم
            $name = function_exists('t') ? t('tickets_assignee_generic') : 'Support team';
            if ($newAssignee > 0) {
                $key = $oldAssignee > 0 ? 'tickets_journey_reassigned' : 'tickets_journey_assigned';
                $parts[] = function_exists('t') ? t($key, ['name' => $name]) : $name;
            } else {
                $parts[] = function_exists('t')
                    ? t('tickets_journey_unassigned', ['name' => $name]) : $name;
            }
        }
        $oldPrio = self::normalizePriority($row->old_priority ?? '');
        $newPrio = self::normalizePriority($row->new_priority ?? '');
        if ($newPrio !== null && $newPrio !== $oldPrio) {
            $prioLabels = [
                'Critical' => 'tickets_priority_critical',
                'High' => 'tickets_priority_high',
                'Medium' => 'tickets_priority_medium',
                'Low' => 'tickets_priority_low',
            ];
            $label = fn(?string $prio) => $prio === null ? '—'
                : (function_exists('t') ? t($prioLabels[$prio]) : $prio);
            $parts[] = function_exists('t')
                ? t('tickets_priority_changed_note', [
                    'old' => $label($oldPrio), 'new' => $label($newPrio)])
                : ('Priority: ' . $label($oldPrio) . ' -> ' . $label($newPrio));
        }
        return implode(' — ', $parts);
    }

    /**
     * تحديثات البلاغ. الافتراضي الآمن: الظاهرة للمبلّغ بس؛ نص
     * التعليق الداخلي ما يطلع إلا بطلب صريح من كنترولر تحقق من
     * صلاحية الطاقم. بس حركة الحالة/المسؤول اللي انكتبت مع تعليق
     * داخلي (بيانات قديمة قبل الفصل) تطلع للمبلّغ كحدث بدون النص،
     * فما تختفي الحركة عنه لأن تعليقها داخلي.
     */
    public function getUpdatesByTicketId(int $ticketId, bool $includeInternal = false): array
    {
        try {
            $this->db->query("
                SELECT
                  tu.*,
                  u.name AS user_name,
                  u.avatar AS user_avatar,
                  oa.name AS old_assignee_name,
                  na.name AS new_assignee_name,
                  tu.new_status AS status
                FROM ticket_updates tu
                LEFT JOIN users u ON tu.user_id = u.id
                LEFT JOIN users oa ON tu.old_assignee_id = oa.id
                LEFT JOIN users na ON tu.new_assignee_id = na.id
                WHERE tu.ticket_id = :tid
                ORDER BY tu.created_at DESC, tu.id DESC
            ");
            $this->db->bind(':tid', $ticketId);
            $rows = $this->db->resultSet() ?: [];
            $out = [];
            foreach ($rows as $row) {
                foreach (['old_status', 'new_status', 'status'] as $field) {
                    $canonical = self::normalizeStatus($row->$field ?? '');
                    if ($canonical !== null) {
                        $row->$field = $canonical;
                    }
                }
                if (!$includeInternal && !empty($row->is_internal)) {
                    if (!self::updateHasVisibleEvent($row)) {
                        continue;
                    }
                    // الحدث ظاهر، والنص الداخلي ينمسح قبل ما يطلع من النموذج
                    $row->comment = '';
                    $row->is_internal = 0;
                }
                $out[] = $row;
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * آخر التحديثات الظاهرة للمبلّغ لعدة بلاغات (صفحة الباركود).
     * نص الداخلي مستثنى دائماً هنا، بس حركة حالته/مسؤوله تطلع
     * كجملة حدث، وترجع خريطة ticket_id => تحديثات.
     */
    public function getVisibleUpdatesForTickets(array $ticketIds, int $perTicket = 5): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $ticketIds), fn($v) => $v > 0)));
        if ($ids === []) return [];
        try {
            $placeholders = [];
            $binds = [];
            foreach (array_slice($ids, 0, 100) as $i => $tid) {
                $key = ':vu' . $i;
                $placeholders[] = $key;
                $binds[$key] = $tid;
            }
            $internalCol = self::$hasUpdateInternalColumn
                ? 'tu.is_internal' : '0 AS is_internal';
            $prioCols = self::$hasUpdatePriorityColumns
                ? 'tu.old_priority, tu.new_priority'
                : 'NULL AS old_priority, NULL AS new_priority';
            $this->db->query("
                SELECT tu.ticket_id, tu.user_id, tu.comment, tu.old_status, tu.new_status,
                       tu.old_assignee_id, tu.new_assignee_id, tu.created_at,
                       {$prioCols},
                       {$internalCol},
                       u.name AS user_name,
                       oa.name AS old_assignee_name,
                       na.name AS new_assignee_name,
                       tk.created_by AS ticket_created_by,
                       tk.requested_for_user_id AS ticket_requested_for
                FROM ticket_updates tu
                JOIN tickets tk ON tk.id = tu.ticket_id
                LEFT JOIN users u ON tu.user_id = u.id
                LEFT JOIN users oa ON tu.old_assignee_id = oa.id
                LEFT JOIN users na ON tu.new_assignee_id = na.id
                WHERE tu.ticket_id IN (" . implode(',', $placeholders) . ")
                ORDER BY tu.created_at DESC, tu.id DESC
            ");
            foreach ($binds as $k => $v) $this->db->bind($k, $v);
            $out = [];
            foreach (($this->db->resultSet() ?: []) as $row) {
                $tid = (int)$row->ticket_id;
                if (count($out[$tid] ?? []) >= max(1, $perTicket)) continue;
                $eventText = self::visibleEventText($row);
                if (!empty($row->is_internal)) {
                    // الداخلي: الحدث بس، ونص التعليق ما يطلع أبداً
                    if ($eventText === '') continue;
                    $row->comment = $eventText;
                    $row->is_internal = 0;
                } else {
                    $comment = trim((string)($row->comment ?? ''));
                    if ($comment === '' && $eventText === '') continue;
                    $row->comment = $comment !== '' && $eventText !== ''
                        ? $comment . ' — ' . $eventText
                        : ($comment !== '' ? $comment : $eventText);
                }
                $canonical = self::normalizeStatus($row->new_status ?? '');
                if ($canonical !== null) $row->new_status = $canonical;
                // أسماء الطاقم محجوبة عن مبلّغ الباركود: كاتب
                // التحديث والمسؤولان «فريق الدعم»، واسم المبلّغ
                // نفسه (منشئ البلاغ/المطلوب له) يبقى على تعليقاته
                $generic = function_exists('t')
                    ? t('tickets_assignee_generic') : 'Support team';
                $authorId = (int)($row->user_id ?? 0);
                $isReporterSelf = $authorId > 0 && in_array($authorId, [
                    (int)($row->ticket_created_by ?? 0),
                    (int)($row->ticket_requested_for ?? 0),
                ], true);
                if (!$isReporterSelf
                    && trim((string)($row->user_name ?? '')) !== '') {
                    $row->user_name = $generic;
                }
                if ((int)($row->old_assignee_id ?? 0) > 0) {
                    $row->old_assignee_name = $generic;
                }
                if ((int)($row->new_assignee_id ?? 0) > 0) {
                    $row->new_assignee_name = $generic;
                }
                $out[$tid][] = $row;
            }
            foreach ($out as $tid => $rows) $out[$tid] = array_reverse($rows);
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function addUpdate(array $data): bool
    {
        try {
            $ticketId = (int)($data['ticket_id'] ?? 0);
            $userId   = (int)($data['user_id'] ?? 0);

            $oldStatus = $data['old_status'] ?? null;
            $newStatus = $data['new_status'] ?? ($data['status'] ?? null);
            // الحالات بالسجل بصيغتها الرسمية متى ما عُرفت، فالعربية
            // القديمة ورسميتها ما تنحسب حركتين مختلفتين بالخط الزمني
            $oldCanonical = $oldStatus === null ? null : self::normalizeStatus($oldStatus);
            if ($oldCanonical !== null) $oldStatus = $oldCanonical;
            $newCanonical = $newStatus === null ? null : self::normalizeStatus($newStatus);
            if ($newCanonical !== null) $newStatus = $newCanonical;

            $oldAssignee = !empty($data['old_assignee_id']) ? (int)$data['old_assignee_id'] : null;
            $newAssignee = !empty($data['new_assignee_id']) ? (int)$data['new_assignee_id'] : null;
            $oldPriority = self::normalizePriority($data['old_priority'] ?? '');
            $newPriority = self::normalizePriority($data['new_priority'] ?? '');

            $comment = (string)($data['comment'] ?? '');

            // تحديد نوع الحركة
            $action = 'update';
            if ($oldStatus !== null && $newStatus !== null && $oldStatus !== $newStatus) $action = 'status_change';
            // التعيين من لا أحد وإلغاء التعيين حركتا مسؤول بعد
            if ((int)$oldAssignee !== (int)$newAssignee) $action = 'assign_change';
            if ($newPriority !== null && $newPriority !== $oldPriority) {
                $action = $action === 'update' ? 'priority_change' : ($action . '+priority_change');
            }
            if ($comment !== '') $action = ($action === 'update') ? 'comment' : ($action . '+comment');

            $isInternal = !empty($data['is_internal']) ? 1 : 0;
            // بلا عمود داخلية يظهر التعليق الداخلي للمقدم: الرفض
            // أسلم من الحفظ مكشوفاً
            if ($isInternal && !self::$hasUpdateInternalColumn) {
                return false;
            }
            $extraCols = '';
            $extraVals = '';
            if (self::$hasUpdateInternalColumn) {
                $extraCols .= ', is_internal';
                $extraVals .= ', :is_internal';
            }
            if (self::$hasUpdatePriorityColumns) {
                $extraCols .= ', old_priority, new_priority';
                $extraVals .= ', :old_priority, :new_priority';
            }
            $this->db->query("
                INSERT INTO ticket_updates
                  (ticket_id, user_id, action, comment, old_status, new_status, old_assignee_id, new_assignee_id{$extraCols})
                VALUES
                  (:ticket_id, :user_id, :action, :comment, :old_status, :new_status, :old_assignee_id, :new_assignee_id{$extraVals})
            ");
            if (self::$hasUpdateInternalColumn) {
                $this->db->bind(':is_internal', $isInternal);
            }
            if (self::$hasUpdatePriorityColumns) {
                $this->db->bind(':old_priority', $oldPriority);
                $this->db->bind(':new_priority', $newPriority);
            }

            $this->db->bind(':ticket_id', $ticketId);
            $this->db->bind(':user_id', $userId);
            $this->db->bind(':action', $action);
            $this->db->bind(':comment', $comment !== '' ? $comment : null);
            $this->db->bind(':old_status', $oldStatus);
            $this->db->bind(':new_status', $newStatus);
            $this->db->bind(':old_assignee_id', $oldAssignee);
            $this->db->bind(':new_assignee_id', $newAssignee);

            $ok = $this->db->execute();
            if ($ok && method_exists($this->db, 'lastInsertId')) {
                $this->lastUpdateId = (int)$this->db->lastInsertId();
            }

            if ($ok) {
                $this->db->query("UPDATE tickets SET updated_at = NOW() WHERE id = :id");
                $this->db->bind(':id', $ticketId);
                $this->db->execute();
            }

            return (bool)$ok;
        } catch (Throwable $e) {
            return false;
        }
    }

    // ---------------- Attachments ----------------

    /** مرفقات البلاغ؛ الافتراضي الآمن يستثني الداخلية مثل التحديثات */
    public function getAttachmentsByTicketId(int $ticketId, bool $includeInternal = false): array
    {
        try {
            $internalSql = '';
            if (!$includeInternal) {
                if (self::$hasAttachmentInternalColumn) {
                    $internalSql .= ' AND ta.is_internal = 0';
                }
                if (self::$hasAttachmentUpdateColumn
                    && self::$hasUpdateInternalColumn) {
                    // مرفق تعليق داخلي لا يظهر لغير الطاقم ولو
                    // كان عمود داخليته صفراً (بيانات/ربط قديم)
                    $internalSql .= ' AND NOT EXISTS (SELECT 1'
                        . ' FROM ticket_updates tu2 WHERE tu2.id = ta.update_id'
                        . ' AND tu2.is_internal = 1)';
                }
            }
            $updateCol = self::$hasAttachmentUpdateColumn
                ? 'ta.update_id' : 'NULL';
            $this->db->query("
                SELECT ta.*, {$updateCol} AS update_id,
                       u.name AS uploaded_by_name, u.avatar AS uploaded_by_avatar
                FROM ticket_attachments ta
                LEFT JOIN users u ON ta.uploaded_by = u.id
                WHERE ta.ticket_id = :tid{$internalSql}
                ORDER BY ta.created_at DESC, ta.id DESC
            ");
            $this->db->bind(':tid', $ticketId);
            return $this->db->resultSet();
        } catch (Throwable $e) {
            return [];
        }
    }

    /** مرفق واحد بمعرفه (id, ticket_id, file_path, original_name, uploaded_by) أو null */
    public function getAttachmentById(int $id)
    {
        if ($id <= 0) {
            return null;
        }
        try {
            $linkedInternal = self::$hasAttachmentUpdateColumn
                && self::$hasUpdateInternalColumn
                ? ", EXISTS (SELECT 1 FROM ticket_updates tu"
                  . " WHERE tu.id = ticket_attachments.update_id"
                  . " AND tu.is_internal = 1) AS update_is_internal"
                : ", 0 AS update_is_internal";
            $this->db->query("
                SELECT id, ticket_id, file_path, original_name, uploaded_by" . (self::$hasAttachmentInternalColumn ? ", is_internal" : ", 0 AS is_internal") . $linkedInternal . "
                FROM ticket_attachments
                WHERE id = :id
                LIMIT 1
            ");
            $this->db->bind(':id', $id);
            return $this->db->single() ?: null;
        } catch (Throwable $e) {
            error_log('[Ticket::getAttachmentById] ' . $e->getMessage());
            return null;
        }
    }

    public function addAttachment(array $data): bool
    {
        try {
            // مرفق داخلي بلا عمود داخلية ولا تعليق داخلي مرتبط
            // يحميه يظهر للمقدم: الرفض أسلم من الحفظ مكشوفاً
            if (!empty($data['is_internal'])
                && !self::$hasAttachmentInternalColumn
                && !((int)($data['update_id'] ?? 0) > 0
                    && self::$hasAttachmentUpdateColumn
                    && self::$hasUpdateInternalColumn)) {
                return false;
            }
            $extraCols = '';
            $extraVals = '';
            if (self::$hasAttachmentInternalColumn) {
                $extraCols .= ', is_internal';
                $extraVals .= ', :is_internal';
            }
            if (self::$hasAttachmentUpdateColumn) {
                $extraCols .= ', update_id';
                $extraVals .= ', :update_id';
            }
            $this->db->query("
                INSERT INTO ticket_attachments (ticket_id, file_path, original_name, uploaded_by{$extraCols})
                VALUES (:ticket_id, :file_path, :original_name, :uploaded_by{$extraVals})
            ");
            if (self::$hasAttachmentInternalColumn) {
                $this->db->bind(':is_internal', !empty($data['is_internal']) ? 1 : 0);
            }
            if (self::$hasAttachmentUpdateColumn) {
                $updateId = (int)($data['update_id'] ?? 0);
                $this->db->bind(':update_id', $updateId > 0 ? $updateId : null);
            }
            $this->db->bind(':ticket_id', (int)($data['ticket_id'] ?? 0));
            $this->db->bind(':file_path', (string)($data['file_path'] ?? ''));
            $this->db->bind(':original_name', (string)($data['original_name'] ?? ''));
            $this->db->bind(':uploaded_by', (int)($data['uploaded_by'] ?? 0));

            $ok = $this->db->execute();

            if ($ok) {
                $this->db->query("UPDATE tickets SET updated_at = NOW() WHERE id = :id");
                $this->db->bind(':id', (int)($data['ticket_id'] ?? 0));
                $this->db->execute();
            }

            return (bool)$ok;
        } catch (Throwable $e) {
            return false;
        }
    }

    // ---------------- Static Dashboard Counters ----------------

    public static function countOpen(): int
    {
        $inst  = new self();
        $binds = [];
        $scope = $inst->buildRbacScopeSql($binds, 'rb_co');
        // شارة القائمة الجانبية بنفس تعريف اللوحة: كل المفتوح
        // (Open/In Progress/Escalated) ضمن نطاق المستخدم، مو Open بس
        $inst->db->query("SELECT COUNT(*) AS cnt FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id WHERE " . self::openStatusSql() . " {$scope}");
        foreach ($binds as $k => $v) {
            $inst->db->bind($k, $v);
        }
        $row = $inst->db->single();
        return (int)($row->cnt ?? 0);
    }

    public static function countLowStock(): int
    {
        // نفس تعريف قطع الغيار الموحّد (قرب تخلص بس، بدون النافدة)
        // وبنفس نطاق المواقع والصلاحية، من مصدره الوحيد SparePart
        if (class_exists('SparePart') && method_exists('SparePart', 'countLowStock')) {
            return SparePart::countLowStock();
        }
        $db = new Database();
        $db->query("SELECT COUNT(*) AS cnt FROM spare_parts"
            . " WHERE COALESCE(quantity, 0) > 0 AND quantity <= COALESCE(min_quantity, 0)");
        $row = $db->single();
        return (int)($row->cnt ?? 0);
    }

    public static function countAll(): int
    {
        $inst  = new self();
        $binds = [];
        $scope = $inst->buildRbacScopeSql($binds, 'rb_ca');
        $inst->db->query("SELECT COUNT(*) AS cnt FROM tickets t LEFT JOIN assets a ON t.asset_id = a.id WHERE 1=1 {$scope}");
        foreach ($binds as $k => $v) {
            $inst->db->bind($k, $v);
        }
        $row = $inst->db->single();
        return (int)($row->cnt ?? 0);
    }
}