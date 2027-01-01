<?php

foreach (['Lab', 'Classroom', 'Ticket', 'ActionLog', 'InspectionTour'] as $modelName) {
    if (!class_exists($modelName) && defined('APPROOT')
        && is_file(APPROOT . '/models/' . $modelName . '.php')) {
        require_once APPROOT . '/models/' . $modelName . '.php';
    }
}

class BuildingReadinessController extends Controller
{
    private function can(string $key): bool
    {
        return function_exists('can') ? (bool)can($key) : false;
    }

    private function section(): ?string
    {
        return function_exists('departmentScopeSection')
            ? departmentScopeSection() : null;
    }

    /** الأنواع الظاهرة: صلاحية العرض + عزل القسم معاً. */
    private function visibleTypes(): array
    {
        $types = [];
        if ($this->can('labs.view')) {
            $types[] = 'lab';
        }
        if ($this->can('classrooms.view')) {
            $types[] = 'classroom';
        }
        $section = $this->section();
        if ($section === 'labs') {
            $types = array_values(array_intersect($types, ['lab']));
        } elseif ($section === 'classrooms') {
            $types = array_values(array_intersect($types, ['classroom']));
        } elseif ($section !== null) {
            // مسؤول المستودعات والمكاتب لا يرى جاهزية المعامل والقاعات.
            $types = [];
        }
        return $types;
    }

    private function guard(): array
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $types = $this->can('building_readiness.view') ? $this->visibleTypes() : [];
        if ($types === []) {
            if (function_exists('flash')) {
                flash('access_denied', t('building_readiness_denied'), 'alert alert-danger');
            }
            redirect(url('dashboard/index'));
        }
        return $types;
    }

    private function roleScope(): array
    {
        if ((function_exists('isSuperAdmin') && isSuperAdmin())
            || !class_exists('RolePermission')) {
            return ['mode' => 'all', 'location_ids' => []];
        }
        try {
            $role = function_exists('normalizedUserRole')
                ? normalizedUserRole()
                : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? 'user'));
            return (new RolePermission())->getRoleScope((string)$role);
        } catch (Throwable $e) {
            return ['mode' => 'locations', 'location_ids' => []];
        }
    }

    /** نفس نطاق مواقع صفحة القاعات، بما فيه نطاق المبنى. */
    private function classroomAllowedLocs(Classroom $model): ?array
    {
        $scope = $this->roleScope();
        if (($scope['mode'] ?? 'all') !== 'locations') {
            return null;
        }
        $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowed === null) {
            return null;
        }
        if ($allowed === []) {
            return [];
        }
        $extra = [];
        try {
            $extra = $model->classroomLocationIdsForBuildingScope(
                $scope['location_ids'] ?? [], ['classroom']);
        } catch (Throwable $e) {
            $extra = [];
        }
        return array_values(array_unique(array_merge(
            array_map('intval', $allowed), array_map('intval', (array)$extra))));
    }

    private function statusFor(int $readiness): string
    {
        return $readiness >= 90 ? 'ready' : ($readiness >= 60 ? 'attention' : 'critical');
    }

    /**
     * بيانات الخريطة كاملة ضمن الصلاحية والنطاق والعزل.
     * جاهزية القاعة من عناصر تجهيزها (تحدّثها الجولات)، وجاهزية
     * المعمل من آخر جولة مفحوصة، وبلا جولة 100 عند وجود أجهزة
     * مسجلة و0 عند غيابها موسوماً بلا فحص حديث.
     * نسبة المبنى متوسط جاهزية أماكنه، فلكل مكان وزن واحد.
     */
    private function data(): array
    {
        $visibleTypes = $this->guard();
        $type = is_scalar($_GET['type'] ?? null) ? trim((string)$_GET['type']) : 'all';
        if (!in_array($type, ['all', 'lab', 'classroom'], true)
            || ($type !== 'all' && !in_array($type, $visibleTypes, true))) {
            $type = 'all';
        }
        $selectedTypes = $type === 'all' ? $visibleTypes : [$type];
        $campusFilter = is_scalar($_GET['campus'] ?? null) ? trim((string)$_GET['campus']) : '';
        $statusFilter = is_scalar($_GET['status'] ?? null) ? trim((string)$_GET['status']) : 'all';
        if (!in_array($statusFilter, ['all', 'ready', 'attention', 'critical'], true)) {
            $statusFilter = 'all';
        }

        $places = [];
        if (in_array('lab', $selectedTypes, true)) {
            try {
                $labModel = new Lab();
                $allowed = $labModel->allowedLocationIdsForCurrentUser();
                $labs = (array)$labModel->getAll('', '', $allowed);
                // جاهزية المعمل من آخر جولة مفحوصة؛ بلا جولة يبقى
                // حسابه المسجل (أجهزة = 100) موسوماً بلا فحص حديث
                $tourReadiness = class_exists('InspectionTour')
                    ? (new InspectionTour())->latestTourReadiness('lab',
                        array_map(fn($l) => (int)$l->id, $labs))
                    : [];
                foreach ($labs as $lab) {
                    $campus = trim((string)($lab->campus ?? ''));
                    $building = '';
                    $name = trim((string)($lab->name ?? ''));
                    if (class_exists('Location')) {
                        [$building, $cleanName] = Location::parseBuildingPrefix($name);
                        if ($building !== '') {
                            $name = $cleanName;
                        }
                    }
                    $devices = max(0, (int)($lab->devices_total ?? 0));
                    $tourInfo = $tourReadiness[(int)$lab->id] ?? null;
                    $readiness = $tourInfo !== null
                        ? (int)$tourInfo['readiness']
                        : ($devices > 0 ? 100 : 0);
                    $places[] = [
                        'key' => 'lab:' . (int)$lab->id,
                        'id' => (int)$lab->id,
                        'type' => 'lab',
                        'name' => $name,
                        'campus' => $campus !== '' ? $campus : t('building_readiness_no_campus'),
                        'building' => $building !== '' ? $building : t('building_readiness_no_building'),
                        'readiness' => $readiness,
                        'status' => $this->statusFor($readiness),
                        'devices' => $devices,
                        'tour_date' => $tourInfo['tour_date'] ?? '',
                        'no_tour' => $tourInfo === null,
                        'monitors' => max(0, (int)($lab->monitors_total ?? 0)),
                        'items_working' => 0,
                        'items_total' => 0,
                        'open_tickets' => 0,
                        'ticket_ids' => [],
                        'url' => url('labs/show', ['id' => (int)$lab->id]),
                    ];
                }
            } catch (Throwable $e) {
                error_log('[BuildingReadiness labs] ' . $e->getMessage());
            }
        }

        if (in_array('classroom', $selectedTypes, true)) {
            try {
                $roomModel = new Classroom();
                $allowed = $this->classroomAllowedLocs($roomModel);
                foreach ((array)$roomModel->getAll('', '', $allowed, ['classroom']) as $room) {
                    [$building, $name] = Classroom::normalizeIdentity(
                        (string)($room->building ?? ''), (string)($room->name ?? ''));
                    $campus = trim((string)($room->campus ?? ''));
                    $readiness = Classroom::roomReadiness($room);
                    $places[] = [
                        'key' => 'classroom:' . (int)$room->id,
                        'id' => (int)$room->id,
                        'type' => 'classroom',
                        'name' => $name,
                        'campus' => $campus !== '' ? $campus : t('building_readiness_no_campus'),
                        'building' => $building !== '' ? $building : t('building_readiness_no_building'),
                        'readiness' => $readiness,
                        'status' => $this->statusFor($readiness),
                        'tour_date' => '',
                        'no_tour' => false,
                        'devices' => 0,
                        'monitors' => 0,
                        'items_working' => min(Classroom::roomReadinessTotal($room), max(0, (int)($room->readiness_working ?? $room->working_items ?? 0))),
                        'items_total' => Classroom::roomReadinessTotal($room),
                        'open_tickets' => 0,
                        'ticket_ids' => [],
                        'url' => url('classrooms/show', ['id' => (int)$room->id]),
                    ];
                }
            } catch (Throwable $e) {
                error_log('[BuildingReadiness classrooms] ' . $e->getMessage());
            }
        }

        $campuses = array_values(array_unique(array_map(
            fn($place) => (string)$place['campus'], $places)));
        usort($campuses, fn($a, $b) => Location::compareCampusNames((string)$a, (string)$b));
        $campusKey = fn($name) => class_exists('Location')
            ? (Location::normalizeMergeName((string)$name) ?: (string)$name) : (string)$name;
        if ($campusFilter !== ''
            && !in_array($campusKey($campusFilter), array_map($campusKey, $campuses), true)) {
            $campusFilter = '';
        }
        if ($campusFilter !== '') {
            $places = array_values(array_filter(
                $places, fn($place) => $campusKey($place['campus']) === $campusKey($campusFilter)));
        }

        // البلاغات المفتوحة: نموذج البلاغات يطبق النطاق والعزل، ولا
        // نعد إلا مكاناً ظاهراً أصلاً في الخريطة. المحاضر وصاحب نطاق
        // own لا يريان عدّاً جزئياً من بلاغاتهما وحدهما، فتختفي عنهما.
        $showTickets = $this->can('tickets.view')
            && !(function_exists('isLecturer') && isLecturer())
            && (($this->roleScope()['mode'] ?? 'all') !== 'own');
        if ($showTickets && $places !== []) {
            try {
                $placeIndex = [];
                foreach ($places as $i => $place) {
                    $placeIndex[$place['key']] = $i;
                }
                $ticketModel = new Ticket();
                $tickets = (array)$ticketModel->getAll();
                $tickets = $ticketModel->attachPlaces($tickets);
                foreach ($tickets as $ticket) {
                    if (!Ticket::isOpenStatus($ticket->status ?? '')) {
                        continue;
                    }
                    $seenPlaces = [];
                    foreach ((array)($ticket->places ?? []) as $ticketPlace) {
                        $placeType = (string)($ticketPlace->place_type ?? '');
                        if (!in_array($placeType, ['lab', 'classroom'], true)) {
                            continue;
                        }
                        if ((string)($ticketPlace->status ?? '') === 'done') {
                            continue;
                        }
                        $key = $placeType . ':' . (int)($ticketPlace->place_id ?? 0);
                        if (!isset($placeIndex[$key]) || isset($seenPlaces[$key])) {
                            continue;
                        }
                        $seenPlaces[$key] = true;
                        $i = $placeIndex[$key];
                        $places[$i]['ticket_ids'][(int)$ticket->id] = true;
                        $places[$i]['open_tickets'] = count($places[$i]['ticket_ids']);
                    }
                }
            } catch (Throwable $e) {
                error_log('[BuildingReadiness tickets] ' . $e->getMessage());
                $showTickets = false;
            }
        }

        $byCampus = [];
        foreach ($places as $place) {
            $campus = $place['campus'];
            $building = $place['building'];
            // مفتاح التجميع موحّد الصيغ حتى لا ينفصل المقر أو المبنى
            // الواحد لبطاقتين باختلاف إملائي، والاسم المعروض كما هو.
            $campusGroupKey = $campusKey($campus);
            $buildingGroupKey = class_exists('Location')
                ? (Location::buildingKey($building) ?: $building) : $building;
            if (!isset($byCampus[$campusGroupKey])) {
                $byCampus[$campusGroupKey] = ['name' => $campus, 'buildings' => []];
            }
            if (!isset($byCampus[$campusGroupKey]['buildings'][$buildingGroupKey])) {
                $byCampus[$campusGroupKey]['buildings'][$buildingGroupKey] = [
                    'name' => $building,
                    'campus' => $campus,
                    'places' => [],
                    'labs' => 0,
                    'classrooms' => 0,
                    'ready_places' => 0,
                    'attention_places' => 0,
                    'devices' => 0,
                    'items_working' => 0,
                    'items_total' => 0,
                    'ticket_ids' => [],
                ];
            }
            $block = &$byCampus[$campusGroupKey]['buildings'][$buildingGroupKey];
            $block['places'][] = $place;
            $block[$place['type'] === 'lab' ? 'labs' : 'classrooms']++;
            if ($place['readiness'] >= 90) {
                $block['ready_places']++;
            } else {
                $block['attention_places']++;
            }
            $block['devices'] += (int)$place['devices'];
            $block['items_working'] += (int)$place['items_working'];
            $block['items_total'] += (int)$place['items_total'];
            foreach (array_keys((array)$place['ticket_ids']) as $ticketId) {
                $block['ticket_ids'][(int)$ticketId] = true;
            }
            unset($block);
        }

        $totals = [
            'campuses' => 0, 'buildings' => 0, 'places' => 0,
            'labs' => 0, 'classrooms' => 0, 'ready_places' => 0,
            'attention_places' => 0, 'open_tickets' => 0,
            'readiness' => 0,
        ];
        $allTicketIds = [];
        foreach ($byCampus as $campus => $campusBlock) {
            $buildings = [];
            foreach ($campusBlock['buildings'] as $building) {
                // الأماكن بترتيب طبيعي ثابت: المعامل ثم القاعات،
                // وداخل كل نوع برقم المكان واسمه (2 قبل 10).
                usort($building['places'], function ($a, $b) {
                    $typeOrder = ['lab' => 0, 'classroom' => 1];
                    $cmp = ($typeOrder[$a['type']] ?? 2) <=> ($typeOrder[$b['type']] ?? 2);
                    if ($cmp !== 0) return $cmp;
                    $cmp = Location::compareNaturalNames((string)$a['name'], (string)$b['name']);
                    return $cmp !== 0 ? $cmp : ((int)$a['id'] <=> (int)$b['id']);
                });
                $sum = array_sum(array_map(fn($p) => (int)$p['readiness'], $building['places']));
                $building['readiness'] = $building['places'] !== []
                    ? (int)round($sum / count($building['places'])) : 0;
                $building['status'] = $this->statusFor($building['readiness']);
                $building['open_tickets'] = count($building['ticket_ids']);
                if ($statusFilter !== 'all' && $building['status'] !== $statusFilter) {
                    continue;
                }
                $buildings[] = $building;
                $totals['buildings']++;
                $totals['places'] += count($building['places']);
                $totals['labs'] += (int)$building['labs'];
                $totals['classrooms'] += (int)$building['classrooms'];
                $totals['ready_places'] += (int)$building['ready_places'];
                $totals['attention_places'] += (int)$building['attention_places'];
                foreach (array_keys($building['ticket_ids']) as $ticketId) {
                    $allTicketIds[(int)$ticketId] = true;
                }
            }
            if ($buildings === []) {
                unset($byCampus[$campus]);
                continue;
            }
            usort($buildings, fn($a, $b) => Location::compareBuildingNames(
                (string)$a['name'], (string)$b['name']));
            $byCampus[$campus]['buildings'] = $buildings;
            $campusPlaces = array_merge(...array_map(fn($b) => $b['places'], $buildings));
            $byCampus[$campus]['places'] = count($campusPlaces);
            $byCampus[$campus]['readiness'] = $campusPlaces !== []
                ? (int)round(array_sum(array_map(fn($p) => (int)$p['readiness'], $campusPlaces))
                    / count($campusPlaces)) : 0;
            $byCampus[$campus]['status'] = $this->statusFor($byCampus[$campus]['readiness']);
            $totals['campuses']++;
        }
        uasort($byCampus, fn($a, $b) => Location::compareCampusNames((string)$a['name'], (string)$b['name']));
        $totals['open_tickets'] = count($allTicketIds);
        $visiblePlaces = [];
        foreach ($byCampus as $campusBlock) {
            foreach ($campusBlock['buildings'] as $building) {
                $visiblePlaces = array_merge($visiblePlaces, $building['places']);
            }
        }
        $totals['readiness'] = $visiblePlaces !== []
            ? (int)round(array_sum(array_map(fn($p) => (int)$p['readiness'], $visiblePlaces))
                / count($visiblePlaces)) : 0;

        return [
            'by_campus' => $byCampus,
            'campuses' => $campuses,
            'campus' => $campusFilter,
            'type' => $type,
            'status' => $statusFilter,
            'visible_types' => $visibleTypes,
            'show_tickets' => $showTickets,
            'can_export' => $this->can('reports.export'),
            'totals' => $totals,
        ];
    }

    public function index()
    {
        $this->view('building_readiness/index', $this->data());
    }

    public function printMap()
    {
        if (!$this->can('reports.export')) {
            flash('access_denied', t('building_readiness_export_denied'), 'alert alert-danger');
            redirect(url('building-readiness/index'));
            return;
        }
        $this->view('building_readiness/print', $this->data());
    }

    public function export()
    {
        if (!$this->can('reports.export')) {
            flash('access_denied', t('building_readiness_export_denied'), 'alert alert-danger');
            redirect(url('building-readiness/index'));
            return;
        }
        $data = $this->data();
        $buildingRows = [[
            t('building_readiness_campus'), t('building_readiness_building'),
            t('building_readiness_percent'), t('building_readiness_state'),
            t('building_readiness_labs'), t('building_readiness_classrooms'),
            t('building_readiness_ready_places'), t('building_readiness_attention_places'),
            t('building_readiness_open_tickets'),
        ]];
        $placeRows = [[
            t('building_readiness_campus'), t('building_readiness_building'),
            t('building_readiness_place'), t('building_readiness_type'),
            t('building_readiness_percent'), t('building_readiness_state'),
            t('building_readiness_devices'), t('building_readiness_items'),
            t('building_readiness_open_tickets'),
        ]];
        foreach ($data['by_campus'] as $campusBlock) {
            foreach ($campusBlock['buildings'] as $building) {
                $buildingRows[] = [
                    $building['campus'], $building['name'], $building['readiness'] . '%',
                    t('building_readiness_status_' . $building['status']),
                    $building['labs'], $building['classrooms'],
                    $building['ready_places'], $building['attention_places'],
                    $data['show_tickets'] ? $building['open_tickets'] : '',
                ];
                foreach ($building['places'] as $place) {
                    $placeRows[] = [
                        $place['campus'], $place['building'], $place['name'],
                        t('building_readiness_type_' . $place['type']),
                        $place['readiness'] . '%',
                        t('building_readiness_status_' . $place['status']),
                        $place['type'] === 'lab' ? $place['devices'] : '',
                        $place['type'] === 'classroom'
                            ? $place['items_working'] . '/' . $place['items_total'] : '',
                        $data['show_tickets'] ? $place['open_tickets'] : '',
                    ];
                }
            }
        }
        $sheets = [
            ['name' => t('building_readiness_sheet_buildings'), 'rows' => $buildingRows,
             'widths' => [26, 22, 14, 18, 12, 14, 16, 18, 16]],
            ['name' => t('building_readiness_sheet_places'), 'rows' => $placeRows,
             'widths' => [26, 22, 24, 14, 14, 18, 14, 16, 16]],
        ];
        if (!class_exists('ExcelExport') && defined('APPROOT')
            && is_file(APPROOT . '/libraries/ExcelExport.php')) {
            require_once APPROOT . '/libraries/ExcelExport.php';
        }
        $rtl = !function_exists('currentLang') || currentLang() === 'ar';
        $xlsx = ExcelExport::build($sheets, $rtl);
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module' => 'reports',
                'action_type' => 'export',
                'item_id' => null,
                'item_name' => t('building_readiness_title'),
                'note' => t('building_readiness_export_log', [
                    'format' => $xlsx !== null ? 'Excel' : 'CSV',
                    'count' => (int)$data['totals']['buildings'],
                ]),
            ]);
        }
        ExcelExport::send($xlsx, $sheets, 'building_readiness_' . date('Y-m-d_His'));
    }
}
