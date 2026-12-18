<?php
// app/helpers/guided_tour_helper.php
// الجولة التعريفية: خطوات قصيرة تشير لعناصر حقيقية بالصفحات الأساسية.
// النصوص من ملفات اللغة، والخطوة اللي ما عند المستخدم صلاحيتها ما توصل
// للمتصفح أصلاً، واللي عنصرها غير موجود/مخفي يتخطاها الجافاسكربت.

if (!function_exists('guidedTourDefinitions')) {
    /**
     * تعريف خطوات كل صفحة: target = قيمة data-tour بالعنصر،
     * can = صلاحية مطلوبة لهذه الخطوة فقط (اختيارية).
     */
    function guidedTourDefinitions(): array
    {
        return [
            'dashboard' => [
                'can' => null,
                'steps' => [
                    ['target' => 'dash-kpis',    'title' => 'tour_dash_kpis_title',    'body' => 'tour_dash_kpis_body'],
                    ['target' => 'dash-actions', 'title' => 'tour_dash_actions_title', 'body' => 'tour_dash_actions_body'],
                    ['target' => 'dash-alerts',  'title' => 'tour_dash_alerts_title',  'body' => 'tour_dash_alerts_body'],
                    ['target' => 'dash-tickets', 'title' => 'tour_dash_tickets_title', 'body' => 'tour_dash_tickets_body', 'can' => 'tickets.view'],
                    ['target' => 'dash-activity','title' => 'tour_dash_activity_title','body' => 'tour_dash_activity_body', 'can' => 'reports.actions'],
                ],
            ],
            'catalog' => [
                'can' => 'device_types.view',
                'steps' => [
                    ['target' => 'catalog-search',  'title' => 'tour_catalog_search_title',  'body' => 'tour_catalog_search_body'],
                    ['target' => 'catalog-filters', 'title' => 'tour_catalog_filters_title', 'body' => 'tour_catalog_filters_body'],
                    ['target' => 'catalog-expand',  'title' => 'tour_catalog_expand_title',  'body' => 'tour_catalog_expand_body'],
                    ['target' => 'catalog-usage',   'title' => 'tour_catalog_usage_title',   'body' => 'tour_catalog_usage_body'],
                    ['target' => 'catalog-map',     'title' => 'tour_catalog_map_title',     'body' => 'tour_catalog_map_body'],
                ],
            ],
            'labs' => [
                'can' => 'labs.view',
                'steps' => [
                    ['target' => 'labs-search', 'title' => 'tour_labs_search_title', 'body' => 'tour_labs_search_body'],
                    ['target' => 'labs-add',    'title' => 'tour_labs_add_title',    'body' => 'tour_labs_add_body', 'can' => 'labs.create'],
                    ['target' => 'labs-expand', 'title' => 'tour_labs_expand_title', 'body' => 'tour_labs_expand_body'],
                    ['target' => 'labs-open',   'title' => 'tour_labs_open_title',   'body' => 'tour_labs_open_body'],
                ],
            ],
            'classrooms' => [
                'can' => 'classrooms.view',
                'steps' => [
                    ['target' => 'rooms-readiness', 'title' => 'tour_rooms_readiness_title', 'body' => 'tour_rooms_readiness_body'],
                    ['target' => 'rooms-filter',    'title' => 'tour_rooms_filter_title',    'body' => 'tour_rooms_filter_body'],
                    ['target' => 'rooms-expand',    'title' => 'tour_rooms_expand_title',    'body' => 'tour_rooms_expand_body'],
                    ['target' => 'rooms-qr',        'title' => 'tour_rooms_qr_title',        'body' => 'tour_rooms_qr_body'],
                    ['target' => 'nav-inspections', 'title' => 'tour_rooms_tours_title',     'body' => 'tour_rooms_tours_body'],
                ],
            ],
            'tickets' => [
                'can' => 'tickets.view',
                'steps' => [
                    ['target' => 'tickets-new',      'title' => 'tour_tickets_new_title',      'body' => 'tour_tickets_new_body', 'can' => 'tickets.create'],
                    ['target' => 'tickets-filters',  'title' => 'tour_tickets_filters_title',  'body' => 'tour_tickets_filters_body'],
                    ['target' => 'tickets-followup', 'title' => 'tour_tickets_followup_title', 'body' => 'tour_tickets_followup_body'],
                    ['target' => 'tickets-badge',    'title' => 'tour_tickets_badge_title',    'body' => 'tour_tickets_badge_body'],
                ],
            ],
        ];
    }
}

if (!function_exists('guidedTourEligible')) {
    /**
     * الجولة للمستخدم المسجل بس: لا مبلّغ باركود، ولا معاينة «عرض كمستخدم»،
     * ولا صفحات دخول/تسجيل.
     */
    function guidedTourEligible(): bool
    {
        if (empty($_SESSION['user_id']) || (int)$_SESSION['user_id'] <= 0) {
            return false;
        }
        if (!empty($_SESSION['qr_reporter']) && is_array($_SESSION['qr_reporter'])) {
            return false;
        }
        if (!empty($_SESSION['impersonator']) && is_array($_SESSION['impersonator'])) {
            return false;
        }
        $page = strtolower(trim((string)($_GET['page'] ?? '')));
        if (in_array($page, ['login', 'auth/login', 'users/login', 'register', 'auth/register', 'users/register'], true)) {
            return false;
        }
        return true;
    }
}

if (!function_exists('guidedTourHtml')) {
    /**
     * زر «جولة تعريفية» + إعدادات الجولة لهذه الصفحة (JSON).
     * يرجع نصاً فارغاً لو المستخدم غير مؤهل أو ما بقيت خطوات بصلاحياته.
     */
    function guidedTourHtml(string $page): string
    {
        if (!guidedTourEligible()) {
            return '';
        }
        $defs = guidedTourDefinitions();
        if (!isset($defs[$page])) {
            return '';
        }
        $def = $defs[$page];
        if (!empty($def['can']) && function_exists('can') && !can($def['can'])) {
            return '';
        }

        $steps = [];
        foreach ($def['steps'] as $step) {
            if (!empty($step['can']) && function_exists('can') && !can($step['can'])) {
                continue;
            }
            $steps[] = [
                'target' => $step['target'],
                'title'  => t($step['title']),
                'body'   => t($step['body']),
            ];
        }
        if ($steps === []) {
            return '';
        }

        $config = [
            'page'   => $page,
            'userId' => (int)$_SESSION['user_id'],
            'labels' => [
                'next'     => t('tour_next'),
                'back'     => t('tour_back'),
                'skip'     => t('tour_skip'),
                'finish'   => t('tour_finish'),
                'progress' => t('tour_progress'),
            ],
            'steps' => $steps,
        ];
        $json = json_encode(
            $config,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($json === false) {
            return '';
        }

        $label = htmlspecialchars(t('tour_replay'), ENT_QUOTES, 'UTF-8');
        return '<button type="button" class="btn btn-light border btn-soft guided-tour-replay no-print"'
            . ' data-guided-tour-start aria-label="' . $label . '">'
            . '<i class="bi bi-compass ms-1" aria-hidden="true"></i> ' . $label
            . '</button>'
            . '<script type="application/json" id="guidedTourConfig">' . $json . '</script>';
    }
}
