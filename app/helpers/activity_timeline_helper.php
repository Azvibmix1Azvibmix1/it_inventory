<?php
/**
 * سجل حركة النظام (الخط الزمني البصري).
 *
 * مصدر واحد لثلاثة أشياء حتى لا تتكرر ولا تتباعد:
 *  1) نطاق الرؤية: نفس نطاق مواقع صفحة الإجراءات + عزل القسم
 *     (مسؤول القاعات/المعامل لو مُنح reports.actions يشوف حركات قسمه
 *     القابلة للتحديد وحركاته هو بس، ولا يشوف حركات القسم الثاني).
 *  2) الجملة البسيطة: مين سوّى ايش على ايش، من حقول سجل التدقيق نفسها.
 *  3) الأيقونة واللون: الأيقونة حسب القسم، واللون حسب نوع الحركة.
 *
 * يستخدمه ActionsController (عرضا الخط الزمني والجدول) وبطاقة
 * «آخر الحركات» في لوحة التحكم، فالنطاق واحد في كل الأماكن.
 */

if (!function_exists('activityRowField')) {
    function activityRowField($row, string $key)
    {
        if (is_object($row)) {
            return $row->$key ?? null;
        }
        if (is_array($row)) {
            return $row[$key] ?? null;
        }
        return null;
    }
}

if (!function_exists('activityTextSections')) {
    /**
     * أقسام مذكورة صراحة في نص (قاعات/معامل) بنفس كلمات
     * departmentScopeTextSection، لكن ترجع الكل: نص يذكر القسمين
     * مختلط فلا يُنسب لقسم واحد.
     */
    function activityTextSections(string $text): array
    {
        $lower = mb_strtolower($text);
        $sections = [];
        if (str_contains($text, 'مستودع') || str_contains($text, 'مكاتب')
            || str_contains($text, 'مكتب')
            || preg_match('/(^|[^a-z])(warehouses?|offices?)([^a-z]|$)/', $lower)
            || str_contains($lower, 'warehouses_offices')) {
            $sections[] = 'warehouses_offices';
        }
        if (str_contains($text, 'قاعات') || str_contains($text, 'قاعة')
            || preg_match('/(^|[^a-z])classrooms?([^a-z]|$)/', $lower)) {
            $sections[] = 'classrooms';
        }
        if (str_contains($text, 'معامل') || str_contains($text, 'معمل')
            || preg_match('/(^|[^a-z])labs?([^a-z]|$)/', $lower)) {
            $sections[] = 'labs';
        }
        return $sections;
    }
}

if (!function_exists('activityRowSection')) {
    /**
     * قسم الحركة إن كان قابلاً للتحديد من السجل نفسه:
     *  - 'classrooms' | 'labs': قسم واحد واضح.
     *  - 'both': يخص القسمين (جولة/بلاغ مختلط) فلا يظهر لمسؤول قسم.
     *  - null: غير قابل للتحديد (أصول/موظفون/إعدادات...) فلا يظهر
     *    لمسؤول قسم إلا إن كانت حركته هو.
     */
    function activityRowSection($row): ?string
    {
        $module = (string)(activityRowField($row, 'module') ?? '');
        if ($module === 'classrooms') {
            return 'classrooms';
        }
        if ($module === 'labs') {
            return 'labs';
        }
        if (in_array($module, ['places', 'warehouses_offices'], true)) {
            return 'warehouses_offices';
        }
        if ($module === 'inspections') {
            // نوع الجولة مكتوب صراحة بملاحظة البدء: «(قاعات دراسية)» /
            // «(معامل)» / «(قاعات ومعامل)». باقي حركات الجولة بلا نوع،
            // فتُحسم بنصها إن ذكر قسماً واحداً فقط.
            $note = (string)(activityRowField($row, 'note') ?? '');
            if (str_contains($note, '(قاعات ومعامل)')
                || str_contains($note, '(Classrooms and labs)')) {
                return 'both';
            }
            if (str_contains($note, '(قاعات دراسية)')
                || str_contains($note, '(Classrooms)')) {
                return 'classrooms';
            }
            if (str_contains($note, '(معامل)') || str_contains($note, '(Labs)')) {
                return 'labs';
            }
            $sections = activityTextSections($note . ' '
                . (string)(activityRowField($row, 'item_name') ?? ''));
            return count($sections) === 1 ? $sections[0]
                : (count($sections) > 1 ? 'both' : null);
        }
        if (in_array($module, ['tickets', 'reports', 'bookings'], true)) {
            // البلاغ/التقرير يُنسب لقسم إن ذكر اسمه أو ملاحظته قسماً
            // واحداً فقط؛ المختلط أو غير المذكور يبقى غير محدد.
            $sections = activityTextSections(
                (string)(activityRowField($row, 'item_name') ?? '') . ' '
                . (string)(activityRowField($row, 'note') ?? '')
            );
            return count($sections) === 1 ? $sections[0]
                : (count($sections) > 1 ? 'both' : null);
        }
        return null;
    }
}

if (!function_exists('activityScopeRows')) {
    /**
     * تصفية الحركات لنطاق المستخدم الحالي (تقاطع قيدين):
     *  - نطاق المواقع كما كان بصفحة الإجراءات حرفياً:
     *    null = الكل | [] = حركاتي بس | [ids] = مواقعي + حركاتي +
     *    سجلات بلا موقع لأقسام الصلاحيات/الإعدادات/الموظفين.
     *  - عزل القسم: مسؤول القاعات/المعامل يشوف حركات قسمه المحددة
     *    وحركاته هو بس، مهما كان نطاق مواقعه.
     */
    function activityScopeRows(array $rows, int $currentUserId, ?array $allowedLocIds): array
    {
        $section = function_exists('departmentScopeSection')
            ? departmentScopeSection() : null;

        return array_values(array_filter($rows, function ($row) use ($currentUserId, $allowedLocIds, $section) {
            $uid = (int)(activityRowField($row, 'user_id') ?? 0);
            $mine = $currentUserId > 0 && $uid === $currentUserId;

            if ($section !== null && !$mine
                && activityRowSection($row) !== $section) {
                return false;
            }

            if ($allowedLocIds === null) {
                return true;
            }
            if ($allowedLocIds === []) {
                return $mine;
            }
            $locId = (int)(activityRowField($row, 'location_id') ?? 0);
            if ($locId > 0 && in_array($locId, $allowedLocIds, true)) {
                return true;
            }
            $mod = (string)(activityRowField($row, 'module') ?? '');
            if ($locId === 0 && in_array($mod, ['roles', 'settings', 'users'], true)) {
                return true;
            }
            return $mine;
        }));
    }
}

if (!function_exists('activityModuleIcon')) {
    /** أيقونة كل قسم (Bootstrap Icons المستخدمة بالموقع). */
    function activityModuleIcon(string $module): string
    {
        return [
            'assets'      => 'bi-pc-display',
            'tickets'     => 'bi-ticket-perforated',
            'labs'        => 'bi-easel2',
            'classrooms'  => 'bi-door-open',
            'places'      => 'bi-box-seam',
            'inspections' => 'bi-clipboard2-check',
            'bookings'    => 'bi-calendar-week',
            'archive'     => 'bi-archive',
            'reports'     => 'bi-file-earmark-text',
            'spare_parts' => 'bi-tools',
            'users'       => 'bi-people',
            'roles'       => 'bi-shield-lock',
            'settings'    => 'bi-gear',
            'locations'   => 'bi-geo-alt',
            'licenses'    => 'bi-key',
            'stocktake'   => 'bi-upc-scan',
            'inventory'   => 'bi-box-seam',
            'import'      => 'bi-file-earmark-arrow-up',
        ][$module] ?? 'bi-clock-history';
    }
}

if (!function_exists('activityActionColor')) {
    /** لون الدائرة حسب نوع الحركة. */
    function activityActionColor(string $action): string
    {
        return [
            'create'   => 'success',
            'finish'   => 'success',
            'in'       => 'success',
            'update'   => 'primary',
            'transfer' => 'info',
            'export'   => 'secondary',
            'import'   => 'info',
            'out'      => 'warning',
            'delete'   => 'danger',
        ][$action] ?? 'secondary';
    }
}

if (!function_exists('activityIsStocktake')) {
    /** الجرد يُسجَّل أحياناً تحت الأصول، فيُعرف من اسمه/ملاحظته. */
    function activityIsStocktake($row): bool
    {
        if ((string)(activityRowField($row, 'module') ?? '') === 'stocktake') {
            return true;
        }
        $text = (string)(activityRowField($row, 'item_name') ?? '') . ' '
            . (string)(activityRowField($row, 'note') ?? '');
        return str_contains($text, 'جرد') || stripos($text, 'stocktake') !== false;
    }
}

if (!function_exists('activityTicketClosed')) {
    /** إغلاق بلاغ: الحالة بعد التعديل مغلقة/محلولة، أو الملاحظة تقول إغلاق. */
    function activityTicketClosed($row): bool
    {
        $after = json_decode((string)(activityRowField($row, 'after_data') ?? ''), true);
        if (is_array($after)) {
            foreach ($after as $value) {
                if (in_array(mb_strtolower(trim((string)$value)),
                    ['closed', 'resolved', 'مغلقة', 'مغلق', 'تم الحل'], true)) {
                    return true;
                }
            }
        }
        $note = (string)(activityRowField($row, 'note') ?? '');
        return str_contains($note, 'إغلاق') || stripos($note, 'closed') !== false;
    }
}

if (!function_exists('activityTrimSentence')) {
    /** عنصر بلا اسم: نشيل النقطتين/الشرطة الفارغة من آخر الجملة. */
    function activityTrimSentence(string $text, string $item): string
    {
        if ($item !== '') {
            return $text;
        }
        return rtrim(rtrim(trim($text), ':：—-'));
    }
}

if (!function_exists('activitySentence')) {
    /**
     * جملة بسيطة: مين سوّى ايش على ايش.
     * ترجع [icon, color, text] والنص مترجم بلغة الواجهة الحالية؛
     * اسم العنصر نفسه يبقى كما سُجّل (بيانات، مو ترجمة).
     */
    function activitySentence($row): array
    {
        $module = (string)(activityRowField($row, 'module') ?? '');
        $action = (string)(activityRowField($row, 'action_type') ?? '');
        $user = trim((string)(activityRowField($row, 'user_name') ?? ''));
        if ($user === '') {
            $user = t('actions_system');
        }
        $item = trim((string)(activityRowField($row, 'item_name') ?? ''));
        if (function_exists('renamedDepartmentNamesInText')) {
            $item = renamedDepartmentNamesInText($item);
        }

        $icon = activityModuleIcon($module);
        $color = activityActionColor($action);

        // حالات خاصة أوضح من الفعل العام
        if (activityIsStocktake($row)) {
            $icon = 'bi-upc-scan';
            $key = $action === 'create' ? 'activity_stocktake_start' : 'activity_stocktake_done';
            return [$icon, $color, activityTrimSentence(t($key, ['user' => $user, 'item' => $item]), $item)];
        }
        if ($module === 'tickets' && $action === 'update' && activityTicketClosed($row)) {
            return [$icon, 'success', activityTrimSentence(t('activity_tickets_close',
                ['user' => $user, 'item' => $item]), $item)];
        }
        if ($module === 'inspections' && $action === 'finish') {
            return [$icon, $color, activityTrimSentence(t('activity_inspections_finish',
                ['user' => $user, 'item' => $item]), $item)];
        }

        $key = 'activity_' . $module . '_' . $action;
        $text = t($key, ['user' => $user, 'item' => $item]);
        if ($text === $key) {
            // تركيبة غير معروفة: فعل + قسم من التسميات الموجودة أصلاً
            $actionLabel = t('actions_type_' . $action);
            if ($actionLabel === 'actions_type_' . $action) {
                $actionLabel = t('actions_movement');
            }
            $moduleLabel = t('actions_mod_' . $module);
            if ($moduleLabel === 'actions_mod_' . $module) {
                $moduleLabel = $module !== '' ? $module : t('actions_general');
            }
            $text = t('activity_generic', [
                'user' => $user, 'action' => $actionLabel,
                'module' => $moduleLabel, 'item' => $item,
            ]);
        }
        $text = activityTrimSentence($text, $item);
        return [$icon, $color, $text];
    }
}

if (!function_exists('activityDayLabel')) {
    /** عنوان مجموعة اليوم: اليوم / أمس / التاريخ. */
    function activityDayLabel(string $createdAt): string
    {
        $ts = strtotime($createdAt);
        if ($ts === false) {
            return $createdAt;
        }
        $day = date('Y-m-d', $ts);
        if ($day === date('Y-m-d')) {
            return t('activity_today');
        }
        if ($day === date('Y-m-d', strtotime('-1 day'))) {
            return t('activity_yesterday');
        }
        return date('Y/m/d', $ts);
    }
}
