<?php
// app/helpers/help_helper.php
// صفحة المساعدة حسب الدور: المحتوى (أقسام، مهام خطوة بخطوة، أسئلة شائعة)
// يُفلتر بالصلاحيات، فكل مستخدم يشوف شرح شغله بس، والأدوار المخصصة
// تشتغل لأن الملف (profile) يُشتق من الصلاحيات مثل لوحة المتابعة.
// النصوص كلها من ملفات اللغة بمفاتيح help_*.

if (!function_exists('helpGate')) {
    /**
     * بوابة صلاحية لعنصر مساعدة:
     * - بدون can وبدون can_all = ظاهر للكل
     * - can = يكفي وحدة منها
     * - can_all = لازم كلها مع بعض (بديل عن can، مثل بوابة المستفيدين)
     */
    function helpGate(array $def): bool
    {
        // بوابة المستفيدين الخاصة: مسؤول قاعات/مدير/مشرف/users.edit
        // (users.view وحدها ما تكفي: المدقق ما يشوف أرقام المستفيدين)
        // بس (الفني عنده tickets.view+classrooms.edit وما يدخلها)
        if (($def['gate'] ?? '') === 'beneficiaries') {
            if (function_exists('isLecturer') && isLecturer()) {
                return false;
            }
            if ((function_exists('isSuperAdmin') && isSuperAdmin())
                || (function_exists('isManager') && isManager())
                || (function_exists('can') && can('users.edit'))) {
                return true;
            }
            if (function_exists('departmentScopeSection')
                && in_array(departmentScopeSection(), ['classrooms', 'warehouses_offices'], true)) {
                return true;
            }
            $role = function_exists('normalizedUserRole')
                ? normalizedUserRole()
                : (function_exists('currentRole')
                    ? currentRole()
                    : mb_strtolower(trim((string)($_SESSION['user_role'] ?? ''))));
            return in_array(mb_strtolower(trim((string)$role)), ['classrooms_manager', 'warehouses_offices_manager'], true);
        }
        $any = $def['can'] ?? null;
        $all = $def['can_all'] ?? null;
        if (empty($any) && empty($all)) {
            return true;
        }
        if (!function_exists('can')) {
            return false;
        }
        if (!empty($any)) {
            foreach ((array)$any as $perm) {
                if (can($perm)) {
                    return true;
                }
            }
        }
        if (!empty($all)) {
            foreach ((array)$all as $perm) {
                if (!can($perm)) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }
}

if (!function_exists('helpProfile')) {
    /**
     * ملف المساعدة من الصلاحيات (نفس اشتقاق لوحة المتابعة):
     * admin | classrooms | labs | technician | store | general
     */
    function helpProfile(): string
    {
        $section = function_exists('departmentScopeSection') ? departmentScopeSection() : null;
        if ($section === 'classrooms') {
            return 'classrooms';
        }
        if ($section === 'labs') {
            return 'labs';
        }
        if ($section === 'warehouses_offices') {
            return 'warehouses_offices';
        }
        $can = fn(string $p): bool => function_exists('can') && can($p);
        if ($can('users.view') || $can('settings.view')) {
            return 'admin';
        }
        if ($can('tickets.view') && $can('tickets.edit') && $can('tickets.assign')) {
            return 'technician';
        }
        if ($can('labs.view') && $can('classrooms.view') && $can('assets.view')
            && $can('tickets.view') && $can('reports.view')) {
            return 'admin';
        }
        if ($can('spare_parts.view') && !$can('tickets.edit')
            && ($can('spare_parts.create') || $can('spare_parts.edit') || $can('spare_parts.adjust'))) {
            return 'store';
        }
        if ($can('classrooms.view') && !$can('labs.view')) {
            return 'classrooms';
        }
        if ($can('labs.view') && !$can('classrooms.view')) {
            return 'labs';
        }
        if ($can('warehouses_offices.view') && !$can('labs.view') && !$can('classrooms.view')) {
            return 'warehouses_offices';
        }
        // محاضر/دكتور: بلاغات + عرض معامل وقاعات بدون تعديل/تقارير
        if ($can('tickets.view') && $can('tickets.create')
            && $can('labs.view') && $can('classrooms.view')
            && !$can('tickets.edit') && !$can('assets.view')
            && !$can('reports.view') && !$can('spare_parts.view')) {
            return 'lecturer';
        }
        return 'general';
    }
}

if (!function_exists('helpSectionDefinitions')) {
    /**
     * أقسام المساعدة: كل قسم شرح قصير + رابط لصفحته، ويظهر بس
     * لمن عنده صلاحية القسم. النصوص: help_sec_{id}_title / _body
     */
    function helpSectionDefinitions(): array
    {
        return [
            'general'       => ['icon' => 'bi-house', 'route' => 'dashboard/index'],
            'classrooms'    => ['icon' => 'bi-door-open', 'can' => ['classrooms.view'], 'route' => 'classrooms/index'],
            'places'        => ['icon' => 'bi-box-seam', 'can' => ['warehouses_offices.view'], 'route' => 'places/index'],
            'beneficiaries' => ['icon' => 'bi-person-heart', 'gate' => 'beneficiaries', 'route' => 'beneficiaries/index'],
            'labs'          => ['icon' => 'bi-pc-display', 'can' => ['labs.view'], 'route' => 'labs/index'],
            'device_types'  => ['icon' => 'bi-collection', 'can' => ['device_types.view'], 'route' => 'assets/index', 'params' => ['view' => 'catalog']],
            'inspections'   => ['icon' => 'bi-clipboard2-check', 'can' => ['labs.edit', 'classrooms.edit', 'warehouses_offices.edit'], 'route' => 'inspections/index'],
            'tickets'       => ['icon' => 'bi-ticket-perforated', 'can' => ['tickets.view'], 'route' => 'tickets/index'],
            'bookings'      => ['icon' => 'bi-calendar-week', 'can' => ['labs.view', 'classrooms.view'], 'route' => 'bookings/index'],
            'assets'        => ['icon' => 'bi-grid', 'can' => ['assets.view'], 'route' => 'assets/index'],
            'spare_parts'   => ['icon' => 'bi-tools', 'can' => ['spare_parts.view'], 'route' => 'spare_parts/index'],
            'import'        => ['icon' => 'bi-file-earmark-spreadsheet', 'can' => ['import.view'], 'route' => 'import/assets'],
            'locations'     => ['icon' => 'bi-geo-alt', 'can' => ['locations.view'], 'route' => 'locations/index'],
            'reports'       => ['icon' => 'bi-bar-chart-line', 'can' => ['reports.view'], 'route' => 'reports/index'],
            'rasd'          => ['icon' => 'bi-clipboard2-data', 'can' => ['reports.view'], 'route' => 'reports/rasd'],
            'actions'       => ['icon' => 'bi-clock-history', 'can' => ['reports.actions'], 'route' => 'actions/index'],
            'users'         => ['icon' => 'bi-people', 'can' => ['users.view'], 'route' => 'users/index'],
            'roles'         => ['icon' => 'bi-shield-lock', 'can' => ['settings.roles'], 'route' => 'roles/index'],
            'settings'      => ['icon' => 'bi-gear', 'can' => ['settings.view'], 'route' => 'settings/index'],
        ];
    }
}

if (!function_exists('helpTaskDefinitions')) {
    /**
     * مهام خطوة بخطوة: النصوص help_task_{id}_title و _steps
     * (كل خطوة بسطر). تُفلتر بالصلاحية مثل الأقسام.
     */
    function helpTaskDefinitions(): array
    {
        return [
            // مسؤول قاعات
            'qr_sticker'      => ['can' => ['classrooms.view'], 'route' => 'classrooms/qr_stickers'],
            'room_tour'       => ['can' => ['classrooms.edit'], 'route' => 'inspections/create'],
            'qr_ticket'       => ['can' => ['tickets.view', 'classrooms.view'], 'route' => 'tickets/index'],
            'room_readiness'  => ['can' => ['classrooms.view'], 'route' => 'classrooms/index'],
            'room_report'     => ['can' => ['reports.create'], 'route' => 'reports/official'],
            // مسؤول مستودعات ومكاتب
            'place_qr'        => ['can' => ['warehouses_offices.view'], 'route' => 'places/qr_stickers'],
            'place_tour'      => ['can' => ['warehouses_offices.edit'], 'route' => 'inspections/create'],
            'place_ticket'    => ['can' => ['tickets.view', 'warehouses_offices.view'], 'route' => 'tickets/index'],
            'place_items'     => ['can' => ['warehouses_offices.view'], 'route' => 'places/index'],
            'place_report'    => ['can' => ['reports.create'], 'route' => 'reports/official'],
            // مسؤول معامل
            'census_import'   => ['can' => ['labs.create'], 'route' => 'labs/index'],
            'lab_group'       => ['can' => ['labs.edit'], 'route' => 'labs/index'],
            'type_merge'      => ['can' => ['device_types.edit'], 'route' => 'assets/index', 'params' => ['view' => 'catalog']],
            'lab_tour'        => ['can' => ['labs.edit'], 'route' => 'inspections/create'],
            'old_devices'     => ['can' => ['device_types.view'], 'route' => 'assets/distribution_map'],
            // فني
            'ticket_handle'   => ['can' => ['tickets.edit'], 'route' => 'tickets/index'],
            'ticket_followup' => ['can' => ['tickets.view'], 'route' => 'tickets/index', 'params' => ['followup' => '1']],
            'ticket_print'    => ['can' => ['tickets.view'], 'route' => 'tickets/index'],
            'ticket_escalate' => ['can' => ['tickets.assign'], 'route' => 'tickets/index'],
            'ticket_photo'    => ['can' => ['tickets.edit'], 'route' => 'tickets/index'],
            // أمين مخزن / أصول
            'asset_add'       => ['can' => ['assets.create'], 'route' => 'assets/add'],
            'asset_custody'   => ['can' => ['assets.assign'], 'route' => 'assets/index'],
            'part_adjust'     => ['can' => ['spare_parts.adjust'], 'route' => 'spare_parts/index'],
            'part_low'        => ['can' => ['spare_parts.view'], 'route' => 'spare_parts/index'],
            'asset_labels'    => ['can' => ['assets.view'], 'route' => 'assets/labels'],
            // مدير / مشرف
            'user_add'        => ['can' => ['users.create'], 'route' => 'users/index'],
            'role_perms'      => ['can' => ['settings.roles'], 'route' => 'roles/index'],
            'settings_tune'   => ['can' => ['settings.edit'], 'route' => 'settings/index'],
            'official_report' => ['can' => ['reports.create'], 'route' => 'reports/official'],
            'backup'          => ['can' => ['settings.backup'], 'route' => 'settings/index'],
            // محاضر / حجوزات
            'booking_create'  => ['can' => ['labs.view', 'classrooms.view'], 'route' => 'bookings/index'],
            // عام
            'ticket_open'     => ['can' => ['tickets.create'], 'route' => 'tickets/add'],
            'ticket_track'    => ['can' => ['tickets.view'], 'route' => 'tickets/index'],
            'global_search'   => ['route' => 'dashboard/index'],
            'profile_prefs'   => ['route' => 'users/profile'],
            'tour_replay'     => ['route' => 'dashboard/index'],
        ];
    }
}

if (!function_exists('helpFaqDefinitions')) {
    /** أسئلة شائعة: النصوص help_faq_{id}_q / _a، مع رابط للصفحة المعنية */
    function helpFaqDefinitions(): array
    {
        return [
            'qr_sticker'     => ['can' => ['classrooms.view'], 'route' => 'classrooms/qr_stickers'],
            'other_dept'     => ['can' => ['tickets.view'], 'route' => 'tickets/index'],
            'census_import'  => ['can' => ['labs.create'], 'route' => 'labs/index'],
            'ticket_open'    => ['can' => ['tickets.create'], 'route' => 'tickets/add'],
            'tour'           => ['can' => ['labs.edit', 'classrooms.edit', 'warehouses_offices.edit'], 'route' => 'inspections/index'],
            'place_booking'  => ['can' => ['labs.view', 'classrooms.view', 'warehouses_offices.view'], 'route' => 'bookings/index'],
            'ticket_print'   => ['can' => ['tickets.view'], 'route' => 'tickets/index'],
            'followup_badge' => ['can' => ['tickets.view'], 'route' => 'tickets/index', 'params' => ['followup' => '1']],
            'readiness'      => ['can' => ['classrooms.view'], 'route' => 'classrooms/index'],
            'beneficiary_block' => ['can' => ['users.edit'], 'route' => 'beneficiaries/index'],
            'type_merge'     => ['can' => ['device_types.edit'], 'route' => 'assets/index', 'params' => ['view' => 'catalog']],
            'role_defaults'  => ['can' => ['settings.roles'], 'route' => 'roles/index'],
            'lang_dark'      => ['route' => 'users/profile'],
            'no_access'      => ['route' => 'dashboard/index'],
        ];
    }
}

if (!function_exists('helpProfileOrder')) {
    /** ترتيب ظهور الأقسام والمهام حسب الملف: شغل المستخدم أولاً */
    function helpProfileOrder(string $profile): array
    {
        $orders = [
            'classrooms' => [
                'sections' => ['classrooms', 'tickets', 'inspections', 'beneficiaries', 'reports', 'locations', 'general'],
                'tasks'    => ['qr_sticker', 'room_tour', 'qr_ticket', 'room_readiness', 'room_report'],
            ],
            'labs' => [
                'sections' => ['labs', 'device_types', 'tickets', 'inspections', 'assets', 'reports', 'locations', 'general'],
                'tasks'    => ['census_import', 'lab_group', 'type_merge', 'lab_tour', 'old_devices'],
            ],
            'warehouses_offices' => [
                'sections' => ['places', 'tickets', 'inspections', 'bookings', 'beneficiaries', 'reports', 'locations', 'general'],
                'tasks'    => ['place_qr', 'place_tour', 'place_ticket', 'place_items', 'place_report'],
            ],
            'technician' => [
                'sections' => ['tickets', 'labs', 'classrooms', 'inspections', 'assets', 'device_types', 'spare_parts', 'reports', 'general'],
                'tasks'    => ['ticket_handle', 'ticket_followup', 'ticket_print', 'ticket_escalate', 'ticket_photo'],
            ],
            'store' => [
                'sections' => ['assets', 'spare_parts', 'device_types', 'import', 'labs', 'classrooms', 'locations', 'general'],
                'tasks'    => ['asset_add', 'asset_custody', 'part_adjust', 'part_low', 'asset_labels'],
            ],
            'admin' => [
                'sections' => ['users', 'roles', 'settings', 'reports', 'actions', 'tickets', 'labs', 'classrooms', 'assets', 'general'],
                'tasks'    => ['user_add', 'role_perms', 'settings_tune', 'official_report', 'backup'],
            ],
            'lecturer' => [
                'sections' => ['bookings', 'tickets', 'labs', 'classrooms', 'general'],
                'tasks'    => ['booking_create', 'ticket_open', 'ticket_track', 'profile_prefs', 'tour_replay'],
            ],
            'general' => [
                'sections' => ['general', 'tickets', 'assets', 'device_types'],
                'tasks'    => ['ticket_open', 'ticket_track', 'global_search', 'profile_prefs', 'tour_replay'],
            ],
        ];
        return $orders[$profile] ?? $orders['general'];
    }
}

if (!function_exists('helpPageData')) {
    /**
     * بيانات صفحة المساعدة جاهزة للعرض: أقسام ومهام وأسئلة مفلترة
     * بالصلاحيات ومرتبة حسب الملف، وأزرار إعادة الجولة، وبيانات التواصل.
     */
    function helpPageData(): array
    {
        $profile = helpProfile();
        $order = helpProfileOrder($profile);

        // الأقسام: أولوية الملف أولاً، وباقي الأقسام المسموحة بعدها بترتيب تعريفها
        $sections = [];
        $defs = helpSectionDefinitions();
        $ids = array_merge($order['sections'], array_diff(array_keys($defs), $order['sections']));
        foreach ($ids as $id) {
            if (isset($defs[$id]) && helpGate($defs[$id])) {
                $sections[] = ['id' => $id] + $defs[$id];
            }
        }

        // المهام: خمس مهام الملف، وأي مهمة ما عند المستخدم صلاحيتها
        // تتعوض من المهام العامة عشان العدد يبقى خمسة متى ما أمكن
        $taskDefs = helpTaskDefinitions();
        $tasks = [];
        $pool = array_merge($order['tasks'], ['ticket_open', 'ticket_track', 'global_search', 'profile_prefs', 'tour_replay']);
        foreach (array_unique($pool) as $id) {
            if (count($tasks) >= 5) {
                break;
            }
            if (isset($taskDefs[$id]) && helpGate($taskDefs[$id])) {
                $tasks[] = ['id' => $id] + $taskDefs[$id];
            }
        }

        $faqs = [];
        foreach (helpFaqDefinitions() as $id => $def) {
            if (helpGate($def)) {
                $faqs[] = ['id' => $id] + $def;
            }
        }

        // إعادة الجولة التعريفية: نفس صفحات الجولة وبنفس بواباتها،
        // والرابط فيه tour=1 عشان تبدأ حتى لو شافها من قبل
        $tours = [];
        if (!function_exists('guidedTourEligible') || guidedTourEligible()) {
            $tourPages = [
                'dashboard'  => ['route' => 'dashboard/index', 'can' => null],
                'catalog'    => ['route' => 'assets/index', 'params' => ['view' => 'catalog'], 'can' => ['device_types.view']],
                'labs'       => ['route' => 'labs/index', 'can' => ['labs.view']],
                'classrooms' => ['route' => 'classrooms/index', 'can' => ['classrooms.view']],
                'tickets'    => ['route' => 'tickets/index', 'can' => ['tickets.view']],
            ];
            foreach ($tourPages as $id => $def) {
                if (helpGate($def)) {
                    $tours[] = ['id' => $id] + $def;
                }
            }
        }

        // التواصل مع المسؤول: اسم الجهة وبريد التنبيهات من الإعدادات إن وجد
        $contact = ['org' => '', 'email' => ''];
        if (function_exists('orgName')) {
            $contact['org'] = trim((string)orgName());
        }
        if (class_exists('Setting')) {
            $email = trim((string)Setting::get('notify_email_to', ''));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $contact['email'] = $email;
            }
        }

        return [
            'profile'  => $profile,
            'sections' => $sections,
            'tasks'    => $tasks,
            'faqs'     => $faqs,
            'tours'    => $tours,
            'contact'  => $contact,
            'can_open_ticket' => function_exists('can') && can('tickets.create'),
        ];
    }
}
