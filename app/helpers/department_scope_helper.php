<?php

/**
 * عزل مسؤولي القاعات والمعامل.
 *
 * القاعدة ثابتة وبسيطة:
 * - مسؤول القاعات يرى تذاكر/تقارير القاعات فقط.
 * - مسؤول المعامل يرى تذاكر/تقارير المعامل فقط.
 * - التذكرة العامة بلا مكان/قسم خاص لا يراها مسؤول قسم إلا إذا أنشأها
 *   أو طُلبت له أو أُسندت إليه. التقرير العام بلا أماكن لا يراه إلا منشئه.
 * - السجل المختلط (معامل + قاعات) لا يفتحه أي مسؤول قسم؛ يبقى للمشرف
 *   العام والمدير حتى لا تتسرب تفاصيل القسم الآخر.
 * - مكان التذكرة هو المرجع: تذكرة مكانها معمل وقسمها قاعات (أو العكس)
 *   تخص مسؤول المعامل وحده، ولا يغيّر قسمها/مصدرها هذا الحكم. القسم
 *   والمصدر والمبلّغ لا يُستخدمون إلا لتذكرة بلا مكان.
 * - بقية الأدوار لا تتغير بهذا الملف، وتبقى محكومة بصلاحياتها ونطاق مواقعها.
 *   استثناء التقارير الرسمية: من ليس مديراً/مشرفاً ولا مسؤول قسم
 *   (مثل الفني بنطاق own) لا يرى/يعدّل/يحذف إلا تقاريره التي أنشأها،
 *   فالتقرير القديم بلا منشئ (created_by فارغ) لا يطابق نطاق own أبداً
 *   ويبقى للمدير/المشرف (ومسؤول قسمه إن كان تقرير قسمه، كالسابق).
 */

if (!function_exists('departmentScopeSection')) {
    function departmentScopeSection(): ?string
    {
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        if ($role === 'classrooms_manager') {
            return 'classrooms';
        }
        if ($role === 'labs_manager') {
            return 'labs';
        }
        return null;
    }
}

if (!function_exists('departmentScopeOtherSection')) {
    function departmentScopeOtherSection(string $section): string
    {
        return $section === 'classrooms' ? 'labs' : 'classrooms';
    }
}

if (!function_exists('departmentScopeField')) {
    function departmentScopeField($row, string $key)
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }
        if (is_object($row)) {
            return $row->$key ?? null;
        }
        return null;
    }
}

if (!function_exists('departmentScopeTextSection')) {
    /** تصنيف نص قسم/كود إلى قاعات أو معامل، أو null إن كان قسماً عاماً. */
    function departmentScopeTextSection(string $text): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $lower = mb_strtolower($text);
        if (str_contains($text, 'قاعات') || str_contains($text, 'قاعة')
            || preg_match('/(^|[^a-z])classrooms?([^a-z]|$)/', $lower)) {
            return 'classrooms';
        }
        if (str_contains($text, 'معامل') || str_contains($text, 'معمل')
            || preg_match('/(^|[^a-z])labs?([^a-z]|$)/', $lower)) {
            return 'labs';
        }
        return null;
    }
}

if (!function_exists('departmentScopeDepartmentSection')) {
    /** قسم التذكرة من الكود المخزن، مع الرجوع لأسماء القسم المهيأة. */
    function departmentScopeDepartmentSection(string $code): ?string
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        if (function_exists('ticketDepartments')) {
            foreach (ticketDepartments() as $dept) {
                if (mb_strtolower((string)($dept['code'] ?? '')) === mb_strtolower($code)) {
                    return departmentScopeTextSection(
                        (string)($dept['code'] ?? '') . ' '
                        . (string)($dept['ar'] ?? '') . ' '
                        . (string)($dept['en'] ?? '')
                    );
                }
            }
        }
        return departmentScopeTextSection($code);
    }
}

if (!function_exists('departmentTicketPlaceSections')) {
    /** أقسام أماكن التذكرة فقط (بدون قسمها/مصدرها) — المكان هو المرجع. */
    function departmentTicketPlaceSections($ticket): array
    {
        if (!$ticket) {
            return [];
        }
        $sections = [];
        $places = departmentScopeField($ticket, 'places');
        if (is_array($places)) {
            foreach ($places as $place) {
                $type = (string)(departmentScopeField($place, 'type')
                    ?? departmentScopeField($place, 'place_type') ?? '');
                if ($type === 'lab') {
                    $sections['labs'] = true;
                } elseif ($type === 'classroom') {
                    $sections['classrooms'] = true;
                }
            }
        }
        if ((int)(departmentScopeField($ticket, 'lab_id') ?? 0) > 0) {
            $sections['labs'] = true;
        }
        if ((int)(departmentScopeField($ticket, 'classroom_id') ?? 0) > 0) {
            $sections['classrooms'] = true;
        }
        return array_keys($sections);
    }
}

if (!function_exists('departmentTicketSections')) {
    /** الأقسام التي تنتمي لها التذكرة: مكانها أولاً، وإلا قسمها ومصدرها. */
    function departmentTicketSections($ticket): array
    {
        if (!$ticket) {
            return [];
        }
        // المكان هو المرجع: قسم مخالف للمكان لا يجعل التذكرة مختلطة
        // ولا يخفيها عن مسؤول قسم مكانها.
        $placeSections = departmentTicketPlaceSections($ticket);
        if ($placeSections !== []) {
            return $placeSections;
        }
        $sections = [];

        $team = (string)(departmentScopeField($ticket, 'team')
            ?? departmentScopeField($ticket, 'department') ?? '');
        $teamSection = departmentScopeDepartmentSection($team);
        if ($teamSection !== null) {
            $sections[$teamSection] = true;
        }

        $source = mb_strtolower(trim((string)(departmentScopeField($ticket, 'source') ?? '')));
        if (str_starts_with($source, 'qr_') || str_contains($source, 'classroom')) {
            $sections['classrooms'] = true;
        }

        // حقول المبلّغ والمستفيد لا تُستخدم إلا لبلاغات باركود القاعات.
        $reporter = trim((string)(departmentScopeField($ticket, 'reporter_email') ?? ''))
            . trim((string)(departmentScopeField($ticket, 'reporter_phone') ?? ''));
        if ($reporter !== '' || (int)(departmentScopeField($ticket, 'beneficiary_id') ?? 0) > 0) {
            $sections['classrooms'] = true;
        }

        return array_keys($sections);
    }
}

if (!function_exists('canAccessDepartmentTicket')) {
    function canAccessDepartmentTicket($ticket): bool
    {
        $section = departmentScopeSection();
        if ($section === null) {
            return true;
        }
        if (!$ticket) {
            return false;
        }
        $sections = departmentTicketSections($ticket);
        if ($sections === [$section]) {
            return true;
        }
        if ($sections !== []) {
            return false;
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        if ($uid <= 0) {
            return false;
        }
        foreach (['created_by', 'user_id', 'requested_for_user_id', 'assigned_to'] as $key) {
            if ((int)(departmentScopeField($ticket, $key) ?? 0) === $uid) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('departmentScopeDepartmentCodes')) {
    /** أكواد الأقسام المهيأة التابعة لقسم معين. */
    function departmentScopeDepartmentCodes(string $section): array
    {
        $codes = $section === 'classrooms' ? ['classrooms', 'classroom'] : ['labs', 'lab'];
        if (function_exists('ticketDepartments')) {
            foreach (ticketDepartments() as $dept) {
                $code = trim((string)($dept['code'] ?? ''));
                if ($code !== '' && departmentScopeDepartmentSection($code) === $section) {
                    $codes[] = mb_strtolower($code);
                }
            }
        }
        return array_values(array_unique($codes));
    }
}

if (!function_exists('departmentScopeDepartmentCodeForSection')) {
    /** كود قسم مهيأ تابع لقسم معين، أو كود القسم نفسه إن لم يُهيأ. */
    function departmentScopeDepartmentCodeForSection(string $section): string
    {
        if (function_exists('ticketDepartments')) {
            foreach (ticketDepartments() as $dept) {
                $code = trim((string)($dept['code'] ?? ''));
                if ($code !== '' && departmentScopeDepartmentSection($code) === $section) {
                    return $code;
                }
            }
        }
        return $section;
    }
}

if (!function_exists('departmentConsistentTicketTeam')) {
    /**
     * منع إنشاء/تصعيد تذكرة بقسم يخالف مكانها: إذا كانت أماكنها لقسم
     * واحد وقسمها المختار للقسم الآخر، يُستبدل بقسم مكانها. القسم العام
     * (IT/شبكات...) يبقى كما هو، والأماكن المختلطة لا يصلحها قسم واحد.
     */
    function departmentConsistentTicketTeam(string $team, array $placeSections): string
    {
        $placeSections = array_values(array_unique(array_filter(
            $placeSections,
            fn($v) => in_array($v, ['labs', 'classrooms'], true)
        )));
        if (count($placeSections) !== 1) {
            return $team;
        }
        $teamSection = departmentScopeDepartmentSection($team);
        if ($teamSection === null || $teamSection === $placeSections[0]) {
            return $team;
        }
        return departmentScopeDepartmentCodeForSection($placeSections[0]);
    }
}

if (!function_exists('departmentTicketScopeSql')) {
    /**
     * شرط SQL لعزل التذاكر. يفترض alias صالحاً لجدول tickets.
     * خيارات المخطط تسمح للنماذج القديمة بتعطيل الأعمدة/الجداول غير الموجودة.
     */
    function departmentTicketScopeSql(
        string $alias = 't',
        array &$binds = [],
        string $prefix = 'dept_t',
        array $schema = []
    ): string {
        $section = departmentScopeSection();
        if ($section === null) {
            return '';
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            $alias = 't';
        }
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'dept_t';
        $hasPlaces = $schema['ticket_places'] ?? true;
        $hasLab = $schema['lab_id'] ?? true;
        $hasClassroom = $schema['classroom_id'] ?? true;
        $hasTeam = $schema['team'] ?? true;
        $hasSource = $schema['source'] ?? true;
        $hasReporter = $schema['reporter'] ?? true;
        $hasBeneficiary = $schema['beneficiary_id'] ?? true;
        $ownerColumns = $schema['owner_columns'] ?? ['created_by', 'requested_for_user_id', 'assigned_to'];

        // المكان هو المرجع: تعبيرا المكان منفصلان عن تعبيري القسم/المصدر،
        // فتذكرة مكانها معمل وقسمها قاعات تخص مسؤول المعامل وحده.
        $placeExpr = function (string $name) use (
            $alias, &$binds, $prefix, $hasPlaces, $hasLab, $hasClassroom
        ): string {
            $conds = [];
            if ($hasPlaces) {
                $key = ':' . $prefix . '_' . $name . '_place';
                $binds[$key] = $name === 'labs' ? 'lab' : 'classroom';
                $conds[] = "EXISTS (SELECT 1 FROM ticket_places {$prefix}_{$name}_tp"
                    . " WHERE {$prefix}_{$name}_tp.ticket_id = {$alias}.id"
                    . " AND {$prefix}_{$name}_tp.place_type = {$key})";
            }
            if ($name === 'labs' && $hasLab) {
                $conds[] = "{$alias}.lab_id IS NOT NULL";
            }
            if ($name === 'classrooms' && $hasClassroom) {
                $conds[] = "{$alias}.classroom_id IS NOT NULL";
            }
            return $conds === [] ? '1=0' : '(' . implode(' OR ', $conds) . ')';
        };

        // إشارات بلا مكان: القسم المختار، ومصدر/مبلّغ باركود القاعات.
        $signalExpr = function (string $name) use (
            $alias, &$binds, $prefix, $hasTeam, $hasSource, $hasReporter, $hasBeneficiary
        ): string {
            $conds = [];
            if ($hasTeam) {
                $placeholders = [];
                foreach (departmentScopeDepartmentCodes($name) as $i => $code) {
                    $key = ':' . $prefix . '_' . $name . '_team' . $i;
                    $placeholders[] = $key;
                    $binds[$key] = $code;
                }
                $teamConds = ["LOWER(COALESCE({$alias}.team, '')) IN (" . implode(',', $placeholders) . ')'];
                $patterns = $name === 'classrooms'
                    ? ['%قاعات%', '%قاعة%', '%classroom%']
                    : ['%معامل%', '%معمل%'];
                foreach ($patterns as $i => $pattern) {
                    $key = ':' . $prefix . '_' . $name . '_team_like' . $i;
                    $teamConds[] = "LOWER(COALESCE({$alias}.team, '')) LIKE {$key}";
                    $binds[$key] = $pattern;
                }
                $conds[] = '(' . implode(' OR ', $teamConds) . ')';
            }
            if ($name === 'classrooms') {
                if ($hasSource) {
                    $conds[] = "LEFT(LOWER(COALESCE({$alias}.source, '')), 3) = 'qr_'";
                    $key = ':' . $prefix . '_classrooms_source';
                    $conds[] = "LOWER(COALESCE({$alias}.source, '')) LIKE {$key}";
                    $binds[$key] = '%classroom%';
                }
                if ($hasReporter) {
                    $conds[] = "(COALESCE({$alias}.reporter_email, '') <> ''"
                        . " OR COALESCE({$alias}.reporter_phone, '') <> '')";
                }
                if ($hasBeneficiary) {
                    $conds[] = "{$alias}.beneficiary_id IS NOT NULL";
                }
            }
            return $conds === [] ? '1=0' : '(' . implode(' OR ', $conds) . ')';
        };

        $ownParts = [];
        $uid = (int)($_SESSION['user_id'] ?? 0);
        foreach ((array)$ownerColumns as $i => $column) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', (string)$column)) {
                continue;
            }
            $key = ':' . $prefix . '_uid' . $i;
            $binds[$key] = $uid;
            $ownParts[] = "{$alias}.{$column} = {$key}";
        }
        $ownExpr = ($uid > 0 && $ownParts !== []) ? '(' . implode(' OR ', $ownParts) . ')' : '1=0';
        $otherSection = departmentScopeOtherSection($section);
        $myPlace = $placeExpr($section);
        $otherPlace = $placeExpr($otherSection);
        $mySignal = $signalExpr($section);
        $otherSignal = $signalExpr($otherSection);
        $noPlace = "(NOT {$myPlace} AND NOT {$otherPlace})";

        return " AND (({$myPlace} AND NOT {$otherPlace})"
            . " OR ({$noPlace} AND {$mySignal} AND NOT {$otherSignal})"
            . " OR ({$noPlace} AND NOT {$mySignal} AND NOT {$otherSignal} AND {$ownExpr})) ";
    }
}

if (!function_exists('departmentOfficialReportSections')) {
    /** الأقسام الموجودة بلقطات التقرير الرسمي وتذاكره المختارة. */
    function departmentOfficialReportSections($report): array
    {
        if (!$report) {
            return [];
        }
        $sections = [];
        $decode = function ($value): array {
            if (is_array($value)) {
                return $value;
            }
            if (is_string($value) && trim($value) !== '') {
                $decoded = json_decode($value, true);
                return is_array($decoded) ? $decoded : [];
            }
            return [];
        };
        $labs = departmentScopeField($report, 'selected_labs_list');
        if (!is_array($labs)) {
            $labs = $decode(departmentScopeField($report, 'selected_labs'));
        }
        if ($labs !== []) {
            $sections['labs'] = true;
        }
        $rooms = departmentScopeField($report, 'selected_classrooms_list');
        if (!is_array($rooms)) {
            $rooms = $decode(departmentScopeField($report, 'selected_classrooms'));
        }
        if ($rooms !== []) {
            $sections['classrooms'] = true;
        }
        $tickets = departmentScopeField($report, 'selected_tickets_list');
        if (!is_array($tickets)) {
            $tickets = $decode(departmentScopeField($report, 'selected_tickets'));
        }
        foreach ((array)$tickets as $ticket) {
            foreach ((array)(departmentScopeField($ticket, 'places') ?? []) as $place) {
                $type = (string)(departmentScopeField($place, 'type')
                    ?? departmentScopeField($place, 'place_type') ?? '');
                if ($type === 'lab') {
                    $sections['labs'] = true;
                } elseif ($type === 'classroom') {
                    $sections['classrooms'] = true;
                }
            }
        }
        return array_keys($sections);
    }
}

if (!function_exists('departmentOfficialReportScopeTier')) {
    /**
     * مستوى نطاق التقارير الرسمية للمستخدم الحالي:
     * - all: المدير/المشرف العام، كل التقارير.
     * - section: مسؤول قاعات/معامل، عزل القسم القائم.
     * - own: البقية (فني، مدقق، أمين مخزن، دور مخصص...)،
     *   تقاريرهم التي أنشأوها بس مهما كانت صلاحية reports.create.
     */
    function departmentOfficialReportScopeTier(): string
    {
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : mb_strtolower(trim((string)($_SESSION['user_role'] ?? '')));
        if ($role === 'super_admin') {
            $role = 'superadmin';
        }
        if (in_array($role, ['manager', 'superadmin'], true)
            || (function_exists('isManager') && isManager())
            || (function_exists('isSuperAdmin') && isSuperAdmin())) {
            return 'all';
        }
        if (departmentScopeSection() !== null) {
            return 'section';
        }
        return 'own';
    }
}

if (!function_exists('canAccessDepartmentOfficialReport')) {
    function canAccessDepartmentOfficialReport($report): bool
    {
        $tier = departmentOfficialReportScopeTier();
        if ($tier === 'all') {
            return true;
        }
        if (!$report) {
            return false;
        }
        if ($tier === 'own') {
            // created_by فارغ/صفر (تقرير قديم) لا يطابق أي مستخدم
            $uid = (int)($_SESSION['user_id'] ?? 0);
            return $uid > 0
                && (int)(departmentScopeField($report, 'created_by') ?? 0) === $uid;
        }
        $section = departmentScopeSection();
        $sections = departmentOfficialReportSections($report);
        if ($sections === [$section]) {
            return true;
        }
        if ($sections !== []) {
            return false;
        }
        $uid = (int)($_SESSION['user_id'] ?? 0);
        return $uid > 0 && (int)(departmentScopeField($report, 'created_by') ?? 0) === $uid;
    }
}

if (!function_exists('departmentOfficialReportScopeSql')) {
    /** شرط SQL لقائمة التقارير الرسمية، بنفس قاعدة canAccessDepartmentOfficialReport. */
    function departmentOfficialReportScopeSql(
        string $alias = 'r',
        array &$binds = [],
        string $prefix = 'dept_r'
    ): string {
        $tier = departmentOfficialReportScopeTier();
        if ($tier === 'all') {
            return '';
        }
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
            $alias = 'r';
        }
        $prefix = preg_replace('/[^A-Za-z0-9_]/', '_', $prefix) ?: 'dept_r';
        if ($tier === 'own') {
            $uid = (int)($_SESSION['user_id'] ?? 0);
            if ($uid <= 0) {
                return ' AND 1=0 ';
            }
            $uidKey = ':' . $prefix . '_own_uid';
            $binds[$uidKey] = $uid;
            return " AND {$alias}.created_by = {$uidKey} ";
        }
        $section = departmentScopeSection();
        $jsonList = function (string $column) use ($alias): string {
            return "(COALESCE(TRIM({$alias}.{$column}), '') NOT IN ('', '[]', 'null'))";
        };
        $ticketPlace = function (string $type) use ($alias, &$binds, $prefix): string {
            $conds = [];
            foreach (['type', 'place_type'] as $field) {
                foreach (['":"', '": "'] as $i => $sep) {
                    $key = ':' . $prefix . '_' . $type . '_' . $field . $i;
                    $conds[] = "COALESCE({$alias}.selected_tickets, '') LIKE {$key}";
                    $binds[$key] = '%"' . $field . $sep . $type . '"%';
                }
            }
            return '(' . implode(' OR ', $conds) . ')';
        };
        $hasLabs = '(' . $jsonList('selected_labs') . ' OR ' . $ticketPlace('lab') . ')';
        $hasClassrooms = '(' . $jsonList('selected_classrooms') . ' OR ' . $ticketPlace('classroom') . ')';
        $mine = $section === 'labs' ? $hasLabs : $hasClassrooms;
        $other = $section === 'labs' ? $hasClassrooms : $hasLabs;
        $uidKey = ':' . $prefix . '_uid';
        $binds[$uidKey] = (int)($_SESSION['user_id'] ?? 0);
        $own = (int)($_SESSION['user_id'] ?? 0) > 0 ? "{$alias}.created_by = {$uidKey}" : '1=0';
        return " AND (({$mine} AND NOT {$other})"
            . " OR (NOT {$mine} AND NOT {$other} AND {$own})) ";
    }
}
