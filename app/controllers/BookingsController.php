<?php

foreach (['Booking', 'Classroom', 'Lab', 'ActionLog', 'User', 'Beneficiary', 'BookingMaintenance', 'QrReporter'] as $bookingClass) {
    if (!class_exists($bookingClass) && defined('APPROOT')
        && is_file(APPROOT . '/models/' . $bookingClass . '.php')) {
        require_once APPROOT . '/models/' . $bookingClass . '.php';
    }
}

/**
 * حجز المعامل والقاعات والمكاتب بالساعة (المستودعات ما تنحجز).
 * العرض بصلاحية عرض النوع، والإنشاء/الإدارة بصلاحية تعديل النوع نفسه:
 * مسؤول المعامل يشوف ويحجز المعامل بس، ومسؤول القاعات القاعات بس،
 * ومسؤول المستودعات والمكاتب المكاتب بس.
 * المحاضر/الدكتور استثناء: يحجز بعرض النوع، ويشوف ويدير حجوزاته بس.
 * نطاق المواقع نفس نطاق صفحتي المعامل والقاعات.
 */
class BookingsController extends Controller
{
    private $bookingModel;
    private $roomModel;
    private $labModel;
    private $allowedLocsCache;
    private bool $allowedLocsLoaded = false;
    private ?array $placesCache = null;

    public function __construct()
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        if (!$this->canViewType('lab') && !$this->canViewType('classroom')
            && !$this->canViewType('office')) {
            flash('access_denied', t('bookings_no_permission'), 'alert alert-danger');
            redirect(url('dashboard/index'));
        }
        $this->bookingModel = new Booking();
        $this->roomModel = new Classroom();
        $this->labModel = new Lab();
    }

    private function log(string $type, ?int $id, string $name, string $note): void
    {
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'bookings',
                'action_type' => $type,
                'item_id'     => $id,
                'item_name'   => $name,
                'note'        => $note,
            ]);
        }
    }

    // ---------- الصلاحيات ----------

    private function permForType(string $placeType, string $action): string
    {
        return match ($placeType) {
            'lab' => 'labs.' . $action,
            'office' => 'warehouses_offices.' . $action,
            default => 'classrooms.' . $action,
        };
    }

    private function canViewType(string $placeType): bool
    {
        // المستودع ما ينحجز ولا يظهر هنا أبداً
        return $placeType !== 'warehouse' && function_exists('can')
            && can($this->permForType($placeType, 'view'));
    }

    private function canEditType(string $placeType): bool
    {
        return $placeType !== 'warehouse' && function_exists('can')
            && can($this->permForType($placeType, 'edit'));
    }

    private function isLecturer(): bool
    {
        return function_exists('isLecturer') && isLecturer();
    }

    /** إنشاء حجز: تعديل النوع، أو محاضر عنده عرض النوع (لنفسه بس) */
    private function canCreateType(string $placeType): bool
    {
        return $this->canEditType($placeType)
            || ($this->isLecturer() && $this->canViewType($placeType));
    }

    private function isManagerOrSuper(): bool
    {
        if (function_exists('isSuperAdmin') && isSuperAdmin()) {
            return true;
        }
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : (function_exists('currentRole') ? currentRole() : ($_SESSION['user_role'] ?? ''));
        return in_array((string)$role, ['manager', 'superadmin'], true);
    }

    /**
     * نفس قاعدة صفحة المستفيدين (BeneficiariesController): مسؤول
     * القاعات، المدير/المشرف، أو users.edit (مو users.view وحدها)
     * — والمحاضر مستثنى.
     * مسؤول المعامل ما يشوف المستفيدين، فما تنحل له أسماؤهم هنا بعد.
     */
    private function canViewBeneficiaries(): bool
    {
        if ($this->isLecturer()) {
            return false;
        }
        if ($this->isManagerOrSuper()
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

    private function currentUserId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    private function currentUserName(): string
    {
        $name = trim((string)($_SESSION['user_name'] ?? ''));
        if ($name !== '') {
            return $name;
        }
        try {
            if (class_exists('User')) {
                $user = (new User())->getUserById($this->currentUserId());
                if ($user) {
                    foreach (['name', 'full_name', 'username', 'email'] as $field) {
                        if (trim((string)($user->$field ?? '')) !== '') {
                            return trim((string)$user->$field);
                        }
                    }
                }
            }
        } catch (Throwable $e) {
        }
        return '';
    }

    private function isMine($booking): bool
    {
        $uid = $this->currentUserId();
        return $uid > 0 && ((int)($booking->created_by ?? 0) === $uid
            || (int)($booking->booked_by_user_id ?? 0) === $uid);
    }

    /** إدارة الحجز: صاحبه أو المدير، بصلاحية تعديل نوعه أو محاضر صاحبه */
    private function canManage($booking): bool
    {
        if ($this->isLecturer()) {
            return $this->isMine($booking) && $this->canViewType((string)$booking->place_type);
        }
        return $this->canEditType((string)$booking->place_type)
            && ($this->isMine($booking) || $this->isManagerOrSuper());
    }

    // ---------- نطاق مواقع القاعات (نفس منطق صفحة القاعات والجولات) ----------

    private function roleScope(): array
    {
        if ((function_exists('isSuperAdmin') && isSuperAdmin()) || !class_exists('RolePermission')) {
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

    /** null = الكل | [] = لا شيء | [ids] مواقع محددة ومبانيها */
    private function classroomAllowedLocs(): ?array
    {
        if ($this->allowedLocsLoaded) {
            return $this->allowedLocsCache;
        }
        $this->allowedLocsLoaded = true;
        $scope = $this->roleScope();
        if (($scope['mode'] ?? 'all') !== 'locations') {
            return $this->allowedLocsCache = null;
        }
        $allowed = function_exists('getAllowedLocationIds') ? getAllowedLocationIds() : null;
        if ($allowed === null) {
            return $this->allowedLocsCache = null;
        }
        if ($allowed === []) {
            return $this->allowedLocsCache = [];
        }
        $extra = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
        $extraOffice = $this->roomModel->classroomLocationIdsForBuildingScope(
            $scope['location_ids'] ?? [], ['office']);
        return $this->allowedLocsCache = array_values(array_unique(
            array_merge(array_map('intval', $allowed), array_map('intval', (array)$extra),
                array_map('intval', (array)$extraOffice))
        ));
    }

    /**
     * الأماكن اللي يقدر المستخدم يشوفها، مجمعة بالمقر:
     * ['lab' => [campus => [place,...]], 'classroom' => [...], 'office' => [...]]
     * كل place: type/id/name/campus/building
     */
    private function visiblePlaces(): array
    {
        if ($this->placesCache !== null) {
            return $this->placesCache;
        }
        $places = ['lab' => [], 'classroom' => [], 'office' => []];
        try {
            if ($this->canViewType('lab')) {
                $allowed = $this->labModel->allowedLocationIdsForCurrentUser();
                foreach ($this->labModel->getAll('', '', $allowed) as $lab) {
                    // getAll يفلتر بالموقع، وlabInCurrentScope يغطي غير المزامن
                    if (!$this->labModel->labInCurrentScope($lab)) {
                        continue;
                    }
                    $campus = trim((string)($lab->campus ?? ''));
                    $labBuilding = class_exists('Lab') ? Lab::normalizeIdentity((string)$lab->name)[0] : '';
                    $places['lab'][$campus][] = [
                        'type' => 'lab', 'id' => (int)$lab->id,
                        'name' => (string)$lab->name, 'campus' => $campus,
                        'building' => $labBuilding,
                        'capacity' => (int)($lab->devices_total ?? 0),
                        'readiness' => (int)($lab->devices_total ?? 0) > 0 ? 100 : 0,
                        'equipment' => [], 'open_tickets' => 0,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::visiblePlaces labs] ' . $e->getMessage());
        }
        try {
            if ($this->canViewType('classroom')) {
                foreach ($this->roomModel->getAll('', '', $this->classroomAllowedLocs()) as $room) {
                    $campus = trim((string)($room->campus ?? ''));
                    $places['classroom'][$campus][] = [
                        'type' => 'classroom', 'id' => (int)$room->id,
                        'name' => (string)$room->name, 'campus' => $campus,
                        'building' => trim((string)($room->building ?? '')),
                        'capacity' => (int)($room->capacity ?? 0),
                        'readiness' => class_exists('Classroom') ? Classroom::roomReadiness($room) : 0,
                        'equipment' => [], 'open_tickets' => 0,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::visiblePlaces classrooms] ' . $e->getMessage());
        }
        try {
            // المكاتب بس تنحجز من وحدة المستودعات والمكاتب، المستودعات لا
            if ($this->canViewType('office')) {
                foreach ($this->roomModel->getAll('', '', $this->classroomAllowedLocs(),
                    ['office']) as $office) {
                    $campus = trim((string)($office->campus ?? ''));
                    $places['office'][$campus][] = [
                        'type' => 'office', 'id' => (int)$office->id,
                        'name' => (string)$office->name, 'campus' => $campus,
                        'building' => trim((string)($office->building ?? '')),
                        'capacity' => (int)($office->capacity ?? 0),
                        'readiness' => class_exists('Classroom') ? Classroom::roomReadiness($office) : 0,
                        'equipment' => [], 'open_tickets' => 0,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::visiblePlaces offices] ' . $e->getMessage());
        }
        $this->enrichPlaces($places);
        return $this->placesCache = $places;
    }

    /**
     * تجهيزات الأماكن وبلاغاتها المفتوحة دفعة وحدة (بدون N+1):
     * للبدائل المشابهة ولتحذير الحجز على مكان عليه صيانة.
     */
    private function enrichPlaces(array &$places): void
    {
        try {
            $labIds = [];
            $roomIds = [];
            foreach ($places as $type => $byCampus) {
                foreach ($byCampus as $campusPlaces) {
                    foreach ($campusPlaces as $place) {
                        if ($type === 'lab') {
                            $labIds[] = (int)$place['id'];
                        } else {
                            $roomIds[] = (int)$place['id'];
                        }
                    }
                }
            }
            $equipment = [];
            if ($labIds !== []) {
                foreach ($this->labModel->getGroupsForLabs($labIds) as $labId => $groups) {
                    foreach ((array)$groups as $group) {
                        $label = trim((string)($group->device_type ?? ''));
                        if ($label !== '' && (int)($group->device_count ?? 0) > 0) {
                            $equipment['lab:' . (int)$labId][$label] = true;
                        }
                    }
                }
            }
            if ($roomIds !== []) {
                foreach ($this->roomModel->getItemsForClassrooms($roomIds) as $roomId => $items) {
                    foreach ((array)$items as $item) {
                        $itemType = trim((string)($item->item_type ?? ''));
                        if ($itemType === '' || (string)($item->status ?? '') !== 'working'
                            || (class_exists('Classroom') && Classroom::isTourOnlyItem($itemType))) {
                            continue;
                        }
                        $label = class_exists('Classroom')
                            ? Classroom::itemTypeLabel($itemType) : $itemType;
                        // المفتاح الأصلي للمقارنة، والتسمية للعرض
                        $equipment['room:' . (int)$roomId][$itemType] = $label;
                    }
                }
            }
            $openCounts = $this->maintenanceModel()->openTicketCounts();
            foreach ($places as $type => $byCampus) {
                foreach ($byCampus as $campus => $campusPlaces) {
                    foreach ($campusPlaces as $i => $place) {
                        $key = $type . ':' . (int)$place['id'];
                        $eqKey = $type === 'lab' ? $key : 'room:' . (int)$place['id'];
                        $places[$type][$campus][$i]['equipment'] = $equipment[$eqKey] ?? [];
                        $places[$type][$campus][$i]['open_tickets'] = (int)($openCounts[$key] ?? 0);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::enrichPlaces] ' . $e->getMessage());
        }
    }

    private function maintenanceModel(): BookingMaintenance
    {
        static $model = null;
        if ($model === null) {
            $model = new BookingMaintenance();
        }
        return $model;
    }

    /** تنبيه الصيانة ما يوقف الحجز أبداً لو فشل لأي سبب */
    private function safeMaintenance(callable $fn): void
    {
        try {
            $fn($this->maintenanceModel());
        } catch (Throwable $e) {
            error_log('[BookingsController::safeMaintenance] ' . $e->getMessage());
        }
    }

    /**
     * تحذير واضح قبل الحجز: بلاغات مفتوحة على المكان أو جاهزيته
     * ناقصة. تحذير بس، ما يمنع الحجز.
     */
    private function placeHealthWarning(array $place): string
    {
        $parts = [];
        $open = (int)($place['open_tickets'] ?? 0);
        if ($open > 0) {
            $parts[] = t('bookings_warn_open_tickets', ['count' => $open]);
        }
        $readiness = (int)($place['readiness'] ?? 0);
        if ($readiness < 100) {
            $parts[] = t('bookings_warn_readiness', ['percent' => $readiness]);
        }
        return $parts === [] ? '' : t('bookings_warn_place', [
            'place' => (string)$place['name'],
            'details' => implode(' ', $parts),
        ]);
    }

    /**
     * بعد إنشاء/تعديل/نقل حجوزات: مزامنة تنبيهات صيانتها لهالحجوزات
     * بس. أنا الفاعل شفت تحذير المكان بنفسي فما يوصلني بريد عن
     * حجزي، وبقية أصحابه يبلَّغون، والتنبيه المرسل قبل ما ينعاد
     * مهما تعدّل الحجز بدون تغيير مكانه أو وقته.
     */
    private function syncBookingMaintenance(array $bookingIds): void
    {
        $this->safeMaintenance(
            fn($m) => $m->syncBookings($bookingIds, $this->currentUserId()));
    }

    /**
     * كل الأماكن البديلة المرشحة: نفس النوع، مرئية لي، ما عليها
     * بلاغ مفتوح. الترتيب: نفس المبنى ثم المقر، سعة قريبة،
     * جاهزية، وتجهيزات مشابهة لمكان الحجز الأصلي.
     */
    private function candidatePlacesFor($booking): array
    {
        $type = (string)$booking->place_type;
        $origin = $this->visiblePlace($type, (int)$booking->place_id);
        $candidates = [];
        foreach ($this->visiblePlaces()[$type] ?? [] as $campusPlaces) {
            foreach ($campusPlaces as $place) {
                if ((int)$place['id'] === (int)$booking->place_id
                    || (int)($place['open_tickets'] ?? 0) > 0) {
                    continue;
                }
                $place['score'] = $this->alternativeScore($booking, $origin, $place);
                $candidates[] = $place;
            }
        }
        usort($candidates, fn($a, $b) => ($b['score'] <=> $a['score'])
            ?: strcmp((string)$a['name'], (string)$b['name']));
        return $candidates;
    }

    /** بدائل فاضية بنفس وقت الحجز بالضبط */
    private function alternativesFor($booking, array $candidates): array
    {
        $busy = $this->bookingModel->busyPlaceKeys(
            (string)$booking->booking_date,
            (string)$booking->start_time,
            (string)$booking->end_time,
            (int)$booking->id
        );
        return array_values(array_filter(
            $candidates,
            fn($place) => !isset($busy[(string)$booking->place_type . ':' . (int)$place['id']])
        ));
    }

    private function alternativeScore($booking, ?array $origin, array $place): float
    {
        $score = 0.0;
        $originBuilding = trim((string)($origin['building'] ?? $booking->building ?? ''));
        $originCampus = trim((string)($origin['campus'] ?? $booking->campus ?? ''));
        if ($originBuilding !== '' && trim((string)$place['building']) === $originBuilding
            && trim((string)$place['campus']) === $originCampus) {
            $score += 40;
        } elseif ($originCampus !== '' && trim((string)$place['campus']) === $originCampus) {
            $score += 25;
        }
        $originCapacity = (int)($origin['capacity'] ?? 0);
        $capacity = (int)($place['capacity'] ?? 0);
        if ($originCapacity > 0 && $capacity > 0) {
            $score += max(0, 20 - (abs($capacity - $originCapacity) / max($capacity, $originCapacity)) * 20);
            if ($capacity >= $originCapacity) {
                $score += 5;
            }
        }
        $score += ((int)($place['readiness'] ?? 0)) / 100 * 15;
        $originEquipment = array_keys((array)($origin['equipment'] ?? []));
        $equipment = array_keys((array)($place['equipment'] ?? []));
        if ($originEquipment !== [] && $equipment !== []) {
            $overlap = count(array_intersect($originEquipment, $equipment));
            $score += ($overlap / count($originEquipment)) * 20;
        }
        return $score;
    }

    /**
     * أقرب أوقات ثانية فاضية بأماكن بديلة (نفس اليوم واليوم اللي
     * بعده)، بنفس مدة الحجز، مرتبة بالأقرب لوقته الأصلي.
     */
    private function nearestTimesFor($booking, array $candidates, array $sameTimeAlternatives): array
    {
        $top = array_slice($candidates, 0, 8);
        if ($top === []) {
            return [];
        }
        $duration = max(30, (int)round(
            (strtotime((string)$booking->end_time) - strtotime((string)$booking->start_time)) / 60
        ));
        $dates = [
            (string)$booking->booking_date,
            date('Y-m-d', strtotime('+1 day', strtotime((string)$booking->booking_date))),
        ];
        $busyByPlaceDate = [];
        foreach ($this->bookingModel->confirmedOnDates($dates) as $row) {
            if ((string)$row->place_type !== (string)$booking->place_type) {
                continue;
            }
            $busyByPlaceDate[(int)$row->place_id . '|' . (string)$row->booking_date][] = [
                substr((string)$row->start_time, 0, 5),
                substr((string)$row->end_time, 0, 5),
            ];
        }
        $shown = [];
        foreach ($sameTimeAlternatives as $alt) {
            $shown[(int)$alt['id'] . '|' . (string)$booking->booking_date
                . '|' . substr((string)$booking->start_time, 0, 5)] = true;
        }
        $originTs = strtotime((string)$booking->booking_date . ' ' . (string)$booking->start_time);
        $options = [];
        foreach ($top as $place) {
            foreach ($dates as $date) {
                // من ٦ الصباح لين ١٠ الليل، كل نص ساعة
                for ($startMin = 360; $startMin + $duration <= 1320; $startMin += 30) {
                    $start = sprintf('%02d:%02d', intdiv($startMin, 60), $startMin % 60);
                    $endMin = $startMin + $duration;
                    $end = sprintf('%02d:%02d', intdiv($endMin, 60), $endMin % 60);
                    $key = (int)$place['id'] . '|' . $date . '|' . $start;
                    if (isset($shown[$key])) {
                        continue;
                    }
                    $startTs = strtotime($date . ' ' . $start);
                    if ($startTs <= time()) {
                        continue;
                    }
                    $conflict = false;
                    foreach ($busyByPlaceDate[(int)$place['id'] . '|' . $date] ?? [] as [$busyStart, $busyEnd]) {
                        if ($start < $busyEnd && $end > $busyStart) {
                            $conflict = true;
                            break;
                        }
                    }
                    if ($conflict) {
                        continue;
                    }
                    $options[] = [
                        'place' => $place, 'date' => $date,
                        'start' => $start, 'end' => $end,
                        'distance' => abs($startTs - $originTs),
                    ];
                }
            }
        }
        usort($options, fn($a, $b) => ($a['distance'] <=> $b['distance'])
            ?: ($b['place']['score'] <=> $a['place']['score']));
        // تنويع بسيط: ما نكرر نفس المكان بكل الاقتراحات
        $picked = [];
        $perPlace = [];
        foreach ($options as $option) {
            $placeId = (int)$option['place']['id'];
            if (($perPlace[$placeId] ?? 0) >= 2) {
                continue;
            }
            $perPlace[$placeId] = ($perPlace[$placeId] ?? 0) + 1;
            $picked[] = $option;
            if (count($picked) >= 3) {
                break;
            }
        }
        return $picked;
    }

    /**
     * زر واتساب للطاقم يبلّغ صاحب الحجز المتأثر (بدون API).
     * رقم المستفيد بس لمن عنده users.edit أو مشرف عام، ورقم
     * الموظف للطاقم اللي يقدر يعدّل نوع المكان، والمحاضر لا.
     * الرقم نفسه ما ينعرض، بس رابط wa.me.
     */
    private function whatsappUrlFor($booking, string $kind = 'maintenance'): string
    {
        if ($this->isLecturer() || !$this->canEditType((string)$booking->place_type)) {
            return '';
        }
        $me = $this->currentUserId();
        $phone = '';
        $name = trim((string)($booking->booked_by_name ?? ''));
        try {
            $beneficiaryId = (int)($booking->beneficiary_id ?? 0);
            $targetUserId = (int)($booking->booked_by_user_id ?? 0);
            if ($beneficiaryId > 0
                && ((function_exists('can') && can('users.edit'))
                    || (function_exists('isSuperAdmin') && isSuperAdmin()))) {
                $beneficiary = class_exists('Beneficiary')
                    ? (new Beneficiary())->getById($beneficiaryId) : null;
                $phone = trim((string)($beneficiary->whatsapp ?? ''));
                if (trim((string)($beneficiary->name ?? '')) !== '') {
                    $name = trim((string)$beneficiary->name);
                }
            }
            if ($phone === '' && $targetUserId > 0 && $targetUserId !== $me) {
                $user = class_exists('User') ? (new User())->getUserById($targetUserId) : null;
                $phone = trim((string)($user->phone ?? ''));
                if (trim((string)($user->name ?? '')) !== '') {
                    $name = trim((string)$user->name);
                }
            }
        } catch (Throwable $e) {
            return '';
        }
        if ($phone === '' || !class_exists('QrReporter')) {
            return '';
        }
        $digits = ltrim(QrReporter::normalizeWhatsapp($phone), '+');
        if ($digits === '') {
            return '';
        }
        $place = $this->placeLabel($booking);
        return 'https://wa.me/' . $digits . '?text=' . rawurlencode(t($kind === 'reminder'
            ? 'bookings_reminder_whatsapp_msg' : 'bookings_maint_whatsapp_msg', [
            'name' => $name,
            'place' => $place,
            'date' => (string)$booking->booking_date,
            'from' => substr((string)$booking->start_time, 0, 5),
            'to' => substr((string)$booking->end_time, 0, 5),
            'link' => function_exists('absoluteUrl')
                ? absoluteUrl('bookings/index', ['mine' => 1])
                : url('bookings/index', ['mine' => 1]),
        ]));
    }

    /** مكان واحد من قائمة المرئي، أو null لو برا الصلاحية/النطاق */
    private function visiblePlace(string $type, int $id): ?array
    {
        foreach ($this->visiblePlaces()[$type] ?? [] as $campusPlaces) {
            foreach ($campusPlaces as $place) {
                if ((int)$place['id'] === $id) {
                    return $place;
                }
            }
        }
        return null;
    }

    /**
     * رؤية الحجز: صلاحية عرض نوعه + مكانه داخل النطاق.
     * لو انحذف المكان بعد الحجز، اللقطة تنعرض لصاحبه والمدير بس.
     */
    private function bookingVisible($booking): bool
    {
        $type = (string)$booking->place_type;
        if (!$this->canViewType($type)) {
            return false;
        }
        // المحاضر يشوف حجوزاته بس، مو جدول حجوزات غيره
        if ($this->isLecturer() && !$this->isMine($booking)) {
            return false;
        }
        if ($this->visiblePlace($type, (int)$booking->place_id) !== null) {
            return true;
        }
        // مكان موجود بس برا نطاقي: ما يظهر حتى لو حجزي.
        // اللقطة لصاحبها والمدير بس لو انحذف المكان نفسه.
        try {
            $exists = $type === 'lab'
                ? $this->labModel->getById((int)$booking->place_id)
                : $this->roomModel->getById((int)$booking->place_id);
            if ($exists && $type === 'office'
                && (string)($exists->place_type ?? 'classroom') !== 'office') {
                $exists = null; // تحوّل لمستودع/قاعة: ما عاد مكتباً قابلاً للحجز
            }
            if ($exists && $type === 'classroom'
                && (string)($exists->place_type ?? 'classroom') !== 'classroom') {
                $exists = null;
            }
        } catch (Throwable $e) {
            $exists = null;
        }
        return !$exists && ($this->isMine($booking) || $this->isManagerOrSuper());
    }

    private function placeLabel($booking): string
    {
        $parts = array_filter([
            trim((string)($booking->campus ?? '')),
            trim((string)($booking->building ?? '')),
            trim((string)($booking->place_name ?? '')),
        ], fn($v) => $v !== '');
        return implode(' - ', $parts);
    }

    private function bookingTitle($booking): string
    {
        $title = trim((string)($booking->title ?? ''));
        return $title !== '' ? $title : $this->placeLabel($booking);
    }

    private function conflictMessage($conflict, string $date): string
    {
        // المحاضر ما يشوف حجوزات غيره، فلا نسمّي له الحجز المتعارض
        if ($this->isLecturer() && !$this->isMine($conflict)) {
            return t('bookings_conflict_busy', [
                'date' => $date,
                'place' => $this->placeLabel($conflict),
                'from' => substr((string)$conflict->start_time, 0, 5),
                'to' => substr((string)$conflict->end_time, 0, 5),
            ]);
        }
        return t('bookings_conflict', [
            'date'  => $date,
            'title' => $this->bookingTitle($conflict),
            'place' => $this->placeLabel($conflict),
            'from'  => substr((string)$conflict->start_time, 0, 5),
            'to'    => substr((string)$conflict->end_time, 0, 5),
            'by'    => trim((string)($conflict->booked_by_name ?? '')),
        ]);
    }

    /** $backUrl رابط جاهز من url()، مو اسم مسار */
    private function requirePostCsrf(string $backUrl = ''): bool
    {
        if ($backUrl === '') {
            $backUrl = url('bookings/index');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect($backUrl);
            return false;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf($backUrl);
        }
        return true;
    }

    // ---------- قراءة مدخلات الحجز والتحقق منها ----------

    /** تاريخ صالح بصيغة Y-m-d أو '' */
    private function validDate(string $value): string
    {
        $value = trim($value);
        $dt = DateTime::createFromFormat('Y-m-d', $value);
        return ($dt && $dt->format('Y-m-d') === $value) ? $value : '';
    }

    /** وقت صالح بصيغة H:i أو '' */
    private function validTime(string $value): string
    {
        $value = trim($value);
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $value, $m)) {
            return $m[1] . ':' . $m[2];
        }
        return '';
    }

    /** حفظ مدخلات النموذج عند خطأ التحقق ليعاد فتحه بالقيم نفسها. */
    private function rememberBookingInput(): void
    {
        $fields = [
            'id', 'place', 'title', 'purpose', 'booking_date', 'start_time',
            'end_time', 'booked_for', 'booked_by_name', 'notes', 'status',
            'repeat_weekly', 'repeat_weeks',
        ];
        $old = [];
        foreach ($fields as $field) {
            $value = $_POST[$field] ?? '';
            $old[$field] = is_scalar($value) ? mb_substr((string)$value, 0, 1000) : '';
        }
        $_SESSION['booking_old_input'] = $old;
    }

    private function takeBookingInput(): array
    {
        $old = $_SESSION['booking_old_input'] ?? [];
        unset($_SESSION['booking_old_input']);
        return is_array($old) ? $old : [];
    }

    /**
     * تعبئة مسبقة آمنة من الرابط، مثل زر «حجز» في لوحة المتابعة
     * أو رابط مكان وتاريخ محددين. لا تُقبل إلا الصيغ المعروفة.
     */
    private function bookingPrefillFromQuery(): array
    {
        // place/date وحدهما عاملا تصفية في الصفحة، فلا يفتحان النموذج؛
        // لا تُقرأ قيمتاهما كتعبئة إلا مع new أو حقل تعبئة صريح آخر.
        $keys = ['new', 'booking_date', 'start_time', 'end_time',
            'title', 'purpose', 'booked_for', 'booked_by_name', 'notes',
            'repeat_weekly', 'repeat_weeks'];
        $queryValue = fn(string $key): string => isset($_GET[$key]) && is_scalar($_GET[$key])
            ? trim((string)$_GET[$key]) : '';
        $hasPrefill = false;
        foreach ($keys as $key) {
            if ($queryValue($key) !== '') {
                $hasPrefill = true;
                break;
            }
        }
        if (!$hasPrefill) {
            return [];
        }

        $place = $queryValue('place');
        if (!preg_match('/^(lab|classroom|office):\d+$/', $place)) {
            $place = '';
        }
        $bookedFor = $queryValue('booked_for');
        if (!preg_match('/^(user|beneficiary):\d+$/', $bookedFor)) {
            $bookedFor = '';
        }
        $date = $this->validDate($queryValue('booking_date') !== '' ? $queryValue('booking_date') : $queryValue('date'));
        $start = $this->validTime($queryValue('start_time'));
        $end = $this->validTime($queryValue('end_time'));

        return [
            'place' => $place,
            'title' => mb_substr($queryValue('title'), 0, 190),
            'purpose' => mb_substr($queryValue('purpose'), 0, 255),
            'booking_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'booked_for' => $bookedFor,
            'booked_by_name' => mb_substr($queryValue('booked_by_name'), 0, 190),
            'notes' => mb_substr($queryValue('notes'), 0, 1000),
            'repeat_weekly' => $queryValue('repeat_weekly') !== '' ? '1' : '',
            'repeat_weeks' => (string)max(2, min(16, (int)($queryValue('repeat_weeks') !== '' ? $queryValue('repeat_weeks') : 4))),
        ];
    }

    /**
     * يقرأ نموذج الحجز ويتحقق منه. يرجع [data, errorKey]،
     * وdata جاهزة للحفظ لو errorKey فاضية.
     */
    private function readBookingInput($existingBooking = null): array
    {
        $placeValue = trim((string)($_POST['place'] ?? ''));
        $type = '';
        $placeId = 0;
        if (preg_match('/^(lab|classroom|office):(\d+)$/', $placeValue, $m)) {
            $type = $m[1];
            $placeId = (int)$m[2];
        }
        if ($type === '' || $placeId <= 0) {
            return [null, 'bookings_err_place'];
        }
        if (!$this->canCreateType($type)) {
            return [null, 'bookings_no_permission'];
        }
        $place = $this->visiblePlace($type, $placeId);
        if ($place === null) {
            return [null, 'bookings_err_place_scope'];
        }
        $date = $this->validDate((string)($_POST['booking_date'] ?? ''));
        $start = $this->validTime((string)($_POST['start_time'] ?? ''));
        $end = $this->validTime((string)($_POST['end_time'] ?? ''));
        if ($date === '' || $start === '' || $end === '') {
            return [null, 'bookings_err_datetime'];
        }
        if ($end <= $start) {
            return [null, 'bookings_err_time_order'];
        }
        $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 190);
        if ($title === '') {
            return [null, 'bookings_err_title'];
        }

        // المحجوز له: موظف من القائمة، أو مستفيد، أو اسم مكتوب،
        // والافتراضي أنا
        $bookedByUserId = 0;
        $beneficiaryId = 0;
        $bookedByName = mb_substr(trim((string)($_POST['booked_by_name'] ?? '')), 0, 190);
        $forValue = trim((string)($_POST['booked_for'] ?? ''));
        if (preg_match('/^user:(\d+)$/', $forValue, $m)) {
            $bookedByUserId = (int)$m[1];
            try {
                $user = class_exists('User') ? (new User())->getUserById($bookedByUserId) : null;
                if (!$user) {
                    return [null, 'bookings_err_booked_for'];
                }
                $bookedByName = trim((string)($user->name ?? '')) !== ''
                    ? trim((string)$user->name) : trim((string)($user->username ?? ''));
            } catch (Throwable $e) {
                return [null, 'bookings_err_booked_for'];
            }
        } elseif (preg_match('/^beneficiary:(\d+)$/', $forValue, $m)) {
            $beneficiaryId = (int)$m[1];
            // حلّ اسم المستفيد من رقمه لمن يقدر يشوف المستفيدين بس،
            // وإلا صار تخمين الأرقام طريقة لاستخراج أسمائهم (مسؤول
            // المعامل مثلاً). الرفض قبل البحث، وبنفس رسالة الخطأ
            // العامة، فما يبين هل الرقم موجود أصلاً أو لا.
            // استثناء واحد: تعديل حجز قائم أقدر أديره ومربوط بنفس
            // المستفيد — يبقى الاسم المحفوظ بالحجز مثل ما هو،
            // بدون إعادة حلّه من جدول المستفيدين.
            $sameExistingBeneficiary = $existingBooking
                && (int)($existingBooking->beneficiary_id ?? 0) === $beneficiaryId
                && $this->canManage($existingBooking);
            if (!$this->canViewBeneficiaries()) {
                if (!$sameExistingBeneficiary) {
                    return [null, 'bookings_err_booked_for'];
                }
                $bookedByName = trim((string)($existingBooking->booked_by_name ?? ''));
                if ($bookedByName === '') {
                    return [null, 'bookings_err_booked_for'];
                }
            } else {
                try {
                    $beneficiary = class_exists('Beneficiary')
                        ? (new Beneficiary())->getById($beneficiaryId) : null;
                    if (!$beneficiary) {
                        return [null, 'bookings_err_booked_for'];
                    }
                    $bookedByName = trim((string)($beneficiary->name ?? ''));
                } catch (Throwable $e) {
                    return [null, 'bookings_err_booked_for'];
                }
            }
        }
        if ($bookedByName === '') {
            $bookedByUserId = $this->currentUserId();
            $bookedByName = $this->currentUserName();
        }
        // المحاضر يحجز لنفسه بس، مهما أُرسل بالنموذج
        if ($this->isLecturer()) {
            $bookedByUserId = $this->currentUserId();
            $beneficiaryId = 0;
            $bookedByName = $this->currentUserName();
        }

        return [[
            'place_type'        => $type,
            'place_id'          => $placeId,
            'place_name'        => (string)$place['name'],
            'campus'            => (string)$place['campus'],
            // مبنى المعمل داخل اسمه أصلاً، فما نكرره باللقطة
            'building'          => $type === 'lab' ? '' : (string)$place['building'],
            'title'             => $title,
            'purpose'           => mb_substr(trim((string)($_POST['purpose'] ?? '')), 0, 255),
            'booked_by_user_id' => $bookedByUserId,
            'beneficiary_id'    => $beneficiaryId,
            'booked_by_name'    => $bookedByName,
            'created_by'        => $this->currentUserId(),
            'booking_date'      => $date,
            'start_time'        => $start . ':00',
            'end_time'          => $end . ':00',
            'status'            => Booking::normalizeStatus((string)($_POST['status'] ?? 'confirmed')),
            'notes'             => trim((string)($_POST['notes'] ?? '')),
        ], ''];
    }

    /** قائمة الموظفين والمستفيدين لاختيار «محجوز لـ» */
    private function bookedForOptions(): array
    {
        // المحاضر ما يشوف قوائم الموظفين/المستفيدين: الحجز لنفسه
        if ($this->isLecturer()) {
            return ['users' => [], 'beneficiaries' => []];
        }
        $users = [];
        try {
            if (class_exists('User')) {
                foreach ((new User())->getUsers() ?: [] as $user) {
                    $name = trim((string)($user->name ?? '')) !== ''
                        ? trim((string)$user->name) : trim((string)($user->username ?? ''));
                    if ($name !== '') {
                        $users[] = ['id' => (int)$user->id, 'name' => $name];
                    }
                }
                usort($users, fn($a, $b) => strcmp($a['name'], $b['name']));
            }
        } catch (Throwable $e) {
        }
        $beneficiaries = [];
        try {
            // المستفيدون يظهرون بس لمن يقدر يشوف صفحتهم
            $canBeneficiaries = $this->canViewBeneficiaries();
            if ($canBeneficiaries && class_exists('Beneficiary')) {
                foreach ((new Beneficiary())->getAll() as $beneficiary) {
                    $name = trim((string)($beneficiary->name ?? ''));
                    if ($name !== '' && empty($beneficiary->is_blocked)) {
                        $beneficiaries[] = ['id' => (int)$beneficiary->id, 'name' => $name];
                    }
                }
            }
        } catch (Throwable $e) {
        }
        return ['users' => $users, 'beneficiaries' => $beneficiaries];
    }

    // ---------- الصفحات ----------

    private function availabilityJson(array $payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /**
     * معلومات المكان وتوفره بعد اختياره مع التاريخ.
     * الاستجابة لا تحمل أسماء الحاجزين أو عناوين حجوزاتهم، والمكان
     * لا يظهر إلا إذا كان ضمن صلاحية الإنشاء ونطاق مواقع المستخدم.
     * عند التعديل يُستثنى الحجز نفسه حتى لا يظهر وقته محجوزاً على صاحبه.
     */
    public function availability(): void
    {
        $placeValue = trim((string)($_GET['place'] ?? ''));
        $type = '';
        $placeId = 0;
        if (preg_match('/^(lab|classroom|office):(\d+)$/', $placeValue, $m)) {
            $type = $m[1];
            $placeId = (int)$m[2];
        }
        $date = $this->validDate((string)($_GET['date'] ?? ''));
        if ($type === '' || $placeId <= 0 || $date === '') {
            $this->availabilityJson([
                'ok' => false,
                'message' => t('bookings_availability_invalid'),
            ], 422);
        }

        $excludeId = max(0, (int)($_GET['exclude_id'] ?? 0));
        $editing = null;
        if ($excludeId > 0) {
            $candidate = $this->bookingModel->getById($excludeId);
            if (!$candidate || !$this->bookingVisible($candidate)
                || !$this->canManage($candidate)) {
                $this->availabilityJson([
                    'ok' => false,
                    'message' => t('bookings_not_found'),
                ], 403);
            }
            $editing = $candidate;
        }
        if (!$this->canCreateType($type)) {
            $this->availabilityJson([
                'ok' => false,
                'message' => t('bookings_no_permission'),
            ], 403);
        }
        $place = $this->visiblePlace($type, $placeId);
        if ($place === null) {
            $this->availabilityJson([
                'ok' => false,
                'message' => t('bookings_err_place_scope'),
            ], 403);
        }

        $weeks = 1;
        if (!$editing && !empty($_GET['repeat_weekly'])) {
            $weeks = max(2, min(16, (int)($_GET['repeat_weeks'] ?? 4)));
        }
        $dates = [];
        for ($i = 0; $i < $weeks; $i++) {
            $dates[] = date('Y-m-d', strtotime('+' . ($i * 7) . ' days', strtotime($date)));
        }

        $busyByDate = array_fill_keys($dates, []);
        $rows = $this->bookingModel->confirmedTimesForPlaceDates(
            $type, $placeId, $dates, $excludeId);
        foreach ($rows as $row) {
            $rowDate = substr((string)($row->booking_date ?? ''), 0, 10);
            $start = substr((string)($row->start_time ?? ''), 0, 5);
            $end = substr((string)($row->end_time ?? ''), 0, 5);
            if (!isset($busyByDate[$rowDate])
                || $this->validTime($start) === '' || $this->validTime($end) === ''
                || $end <= $start) {
                continue;
            }
            $busyByDate[$rowDate][] = ['start' => $start, 'end' => $end];
        }
        // دمج الفترات المتداخلة أو المتجاورة لعرض نظيف دون تكرار.
        foreach ($busyByDate as $busyDate => $intervals) {
            usort($intervals, fn($a, $b) => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);
            $merged = [];
            foreach ($intervals as $interval) {
                $last = count($merged) - 1;
                if ($last >= 0 && $interval['start'] <= $merged[$last]['end']) {
                    if ($interval['end'] > $merged[$last]['end']) {
                        $merged[$last]['end'] = $interval['end'];
                    }
                } else {
                    $merged[] = $interval;
                }
            }
            $busyByDate[$busyDate] = $merged;
        }

        $equipment = [];
        foreach ((array)($place['equipment'] ?? []) as $key => $value) {
            $label = trim($value === true ? (string)$key : (string)$value);
            if ($label !== '') {
                // نفس التجهيزة بصيغة حالة أحرف مختلفة لا تتكرر شريحة
                $equipment[mb_strtolower($label)] ??= $label;
            }
        }
        $typeLabel = t($type === 'lab'
            ? 'bookings_type_lab'
            : ($type === 'office' ? 'bookings_type_office' : 'bookings_type_classroom'));

        // المقر/المبنى لا يتكرران ببطاقة المعلومات إذا كانا داخل
        // اسم المكان أصلاً (مبنى المعمل جزء من اسمه، مثل لقطة الحجز)
        $placeName = (string)$place['name'];
        $campus = trim((string)($place['campus'] ?? ''));
        $building = trim((string)($place['building'] ?? ''));
        if ($campus !== '' && mb_stripos($placeName, $campus) !== false) {
            $campus = '';
        }
        if ($building !== '' && ($type === 'lab'
            || mb_stripos($placeName, $building) !== false
            || $building === $campus)) {
            $building = '';
        } elseif ($building !== '' && class_exists('Location')) {
            [$nameBuilding] = Location::parseBuildingPrefix($placeName);
            if ($nameBuilding !== ''
                && Location::buildingNamesMatch($nameBuilding, $building)) {
                $building = '';
            }
        }
        $warning = $this->placeHealthWarning($place);
        if ($warning !== '') {
            $warning .= ' ' . t('bookings_warn_allowed');
        }

        $this->availabilityJson([
            'ok' => true,
            'place' => [
                'value' => $type . ':' . $placeId,
                'type' => $type,
                'type_label' => $typeLabel,
                'name' => $placeName,
                'campus' => $campus,
                'building' => $building,
                'capacity' => max(0, (int)($place['capacity'] ?? 0)),
                'readiness' => max(0, min(100, (int)($place['readiness'] ?? 0))),
                'equipment' => array_slice(array_values($equipment), 0, 12),
                'open_tickets' => max(0, (int)($place['open_tickets'] ?? 0)),
                'warning' => $warning,
            ],
            'dates' => $dates,
            'busy' => $busyByDate,
        ]);
    }

    public function index()
    {
        $today = date('Y-m-d');
        $weekStart = $this->validDate((string)($_GET['week'] ?? ''));
        if ($weekStart === '') {
            $weekStart = $today;
        }
        // بداية الأسبوع الأحد (أسبوع العمل عندنا)
        $weekTs = strtotime($weekStart);
        $weekStart = date('Y-m-d', strtotime('-' . (int)date('w', $weekTs) . ' days', $weekTs));
        $weekEnd = date('Y-m-d', strtotime('+6 days', strtotime($weekStart)));
        $upcomingEnd = date('Y-m-d', strtotime('+60 days', strtotime($today)));

        $dateFrom = $this->validDate((string)($_GET['date_from'] ?? ''));
        $dateTo = $this->validDate((string)($_GET['date_to'] ?? ''));
        $legacyDate = $this->validDate((string)($_GET['date'] ?? ''));
        if ($dateFrom === '' && $dateTo === '' && $legacyDate !== '') {
            $dateFrom = $dateTo = $legacyDate;
        } elseif ($dateFrom === '' || $dateTo === '') {
            $dateFrom = $dateTo = $dateFrom !== '' ? $dateFrom : $dateTo;
        }
        if ($dateFrom !== '' && $dateTo < $dateFrom) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        if ($dateFrom !== ''
            && (strtotime($dateTo) - strtotime($dateFrom)) > 366 * 86400) {
            $dateTo = date('Y-m-d', strtotime('+366 days', strtotime($dateFrom)));
        }

        $filters = [
            'campus'     => trim((string)($_GET['campus'] ?? '')),
            'building'   => trim((string)($_GET['building'] ?? '')),
            'place'      => trim((string)($_GET['place'] ?? '')),
            'place_type' => trim((string)($_GET['place_type'] ?? '')),
            'date'       => $legacyDate,
            'date_from'  => $dateFrom,
            'date_to'    => $dateTo,
            'status'     => trim((string)($_GET['status'] ?? '')),
            'employee'   => max(0, (int)($_GET['employee'] ?? 0)),
            'condition'  => trim((string)($_GET['condition'] ?? '')),
            'preset'     => (($_GET['preset'] ?? '') === 'attention') ? 'attention' : '',
            'mine'       => !empty($_GET['mine']) ? 1 : 0,
            'view'       => (($_GET['view'] ?? '') === 'list') ? 'list' : 'week',
        ];
        if (!in_array($filters['place_type'], Booking::PLACE_TYPES, true)
            || !$this->canViewType($filters['place_type'])) {
            $filters['place_type'] = '';
        }
        if (!in_array($filters['status'], Booking::STATUSES, true)) {
            $filters['status'] = '';
        }
        if (!in_array($filters['condition'], ['maintenance', 'incomplete', 'ready'], true)) {
            $filters['condition'] = '';
        }
        $placeType = $filters['place_type'];
        $placeId = 0;
        if (preg_match('/^(lab|classroom|office):(\d+)$/', $filters['place'], $m)
            && $this->canViewType($m[1])) {
            $placeType = $m[1];
            $placeId = (int)$m[2];
            $filters['place_type'] = $placeType;
        } else {
            $filters['place'] = '';
        }

        // نطاق الجلب: نطاق مخصص، أو حجوزاتي/الانتباه القادمة، أو الأسبوع
        if ($dateFrom !== '') {
            $from = $dateFrom;
            $to = $dateTo;
        } elseif ($filters['mine'] || $filters['preset'] === 'attention') {
            $from = $today;
            $to = $upcomingEnd;
        } else {
            $from = $weekStart;
            $to = $weekEnd;
        }
        $isWeekRange = $from === $weekStart && $to === $weekEnd;

        $places = $this->visiblePlaces();
        $campuses = [];
        $buildings = [];
        $placeInfo = [];
        foreach ($places as $type => $byCampus) {
            foreach ($byCampus as $campus => $campusPlaces) {
                if ($campus !== '') {
                    $campuses[$campus] = true;
                }
                foreach ($campusPlaces as $place) {
                    $placeInfo[$type . ':' . (int)$place['id']] = $place;
                    $building = trim((string)($place['building'] ?? ''));
                    if ($building !== '') {
                        $buildings[$building . "\0" . $campus] = [
                            'name' => $building,
                            'campus' => (string)$campus,
                        ];
                    }
                }
            }
        }
        $campuses = array_keys($campuses);
        sort($campuses);
        $buildings = array_values($buildings);
        usort($buildings, fn($a, $b) => strcmp($a['campus'], $b['campus'])
            ?: strcmp($a['name'], $b['name']));

        $rows = $this->bookingModel->listBookings([
            'date_from'        => $from,
            'date_to'          => $to,
            'campus'           => $filters['campus'],
            'building'         => $filters['building'],
            'place_type'       => $placeType,
            'place_id'         => $placeId,
            'status'           => $filters['status'],
            'employee_user_id' => $filters['employee'],
            'mine_user_id'     => $filters['mine'] ? $this->currentUserId() : 0,
        ], 2000);
        $bookings = [];
        foreach ($rows as $booking) {
            if (!$this->bookingVisible($booking)) {
                continue;
            }
            $booking->can_manage = $this->canManage($booking);
            $booking->is_mine = $this->isMine($booking);
            $booking->maintenance_tickets = 0;
            $bookings[] = $booking;
        }

        // مجموعة العدّ وخيارات الموظفين: الأسبوع المعروض والقادمة
        // 60 يوماً، بعد تطبيق الرؤية نفسها حتى لا تتسرب أسماء أو أعداد
        // من خارج صلاحية النوع أو نطاق المواقع أو عزل المحاضر.
        $countRows = [];
        foreach ([
            [$weekStart, $weekEnd],
            [$today, $upcomingEnd],
        ] as [$countFrom, $countTo]) {
            foreach ($this->bookingModel->listBookings([
                'date_from' => $countFrom,
                'date_to'   => $countTo,
            ], 2000) as $row) {
                if (!isset($countRows[(int)$row->id]) && $this->bookingVisible($row)) {
                    $row->is_mine = $this->isMine($row);
                    $row->maintenance_tickets = 0;
                    $countRows[(int)$row->id] = $row;
                }
            }
        }
        $countBookings = array_values($countRows);

        // حجوزات متأثرة بصيانة: الشارة لكل حجز مرئي متأثر أياً كان
        // صاحبه، وقسم انتباه ببدائل لصاحبه/مديره/طاقم قسمه. تعيين
        // الشارات أولاً وبمعزل عن البريد والبدائل: خطأ بأي خطوة
        // جانبية ما يخفي شارة بقية الحجوزات.
        $affected = [];
        $attention = [];
        try {
            // الشارة تشمل حجزاً مرّ يومه والبلاغ لسه مفتوح: شرط
            // «اليوم أو بعده» كان يخفيها من اليوم اللي بعد الحجز
            $affected = $this->maintenanceModel()->affectedForBookings(
                array_merge(
                    array_map(fn($b) => (int)$b->id, $bookings),
                    array_map(fn($b) => (int)$b->id, $countBookings)
                ), true);
        } catch (Throwable $e) {
            error_log('[BookingsController::index maintenance affected] ' . $e->getMessage());
        }
        foreach (array_merge($bookings, $countBookings) as $booking) {
            $booking->maintenance_tickets = (int)($affected[(int)$booking->id]['count'] ?? 0);
        }

        // حالة المكان و«تحتاج إلى الانتباه» لا توجد كحالة مخزنة:
        // تُشتق من بلاغات الصيانة المفتوحة وجاهزية المكان الظاهر.
        if ($filters['condition'] !== '' || $filters['preset'] === 'attention') {
            $bookings = array_values(array_filter($bookings, function ($booking) use ($filters, $placeInfo, $today) {
                $info = $placeInfo[(string)$booking->place_type . ':' . (int)$booking->place_id] ?? null;
                $openTickets = (int)($info['open_tickets'] ?? 0);
                $readiness = $info === null ? null : (int)($info['readiness'] ?? 0);
                $hasMaintenance = (int)$booking->maintenance_tickets > 0 || $openTickets > 0;
                if ($filters['preset'] === 'attention'
                    && ((string)$booking->status !== 'confirmed'
                        || substr((string)$booking->booking_date, 0, 10) < $today
                        || (int)$booking->maintenance_tickets <= 0)) {
                    return false;
                }
                return match ($filters['condition']) {
                    'maintenance' => $hasMaintenance,
                    'incomplete' => $hasMaintenance || ($readiness !== null && $readiness < 100),
                    'ready' => !$hasMaintenance && $readiness !== null && $readiness >= 100,
                    default => true,
                };
            }));
        }

        $quickCounts = [
            'mine' => 0, 'today' => 0, 'attention' => 0,
            'labs' => 0, 'classrooms' => 0, 'cancelled' => 0,
        ];
        foreach ($countBookings as $booking) {
            $date = substr((string)$booking->booking_date, 0, 10);
            $inWeek = $date >= $weekStart && $date <= $weekEnd;
            $upcoming = $date >= $today && $date <= $upcomingEnd;
            if ($upcoming && !empty($booking->is_mine)) {
                $quickCounts['mine']++;
            }
            if ($date === $today) {
                $quickCounts['today']++;
            }
            if ($upcoming && (string)$booking->status === 'confirmed'
                && (int)$booking->maintenance_tickets > 0) {
                $quickCounts['attention']++;
            }
            if ($inWeek && (string)$booking->place_type === 'lab') {
                $quickCounts['labs']++;
            }
            if ($inWeek && (string)$booking->place_type === 'classroom') {
                $quickCounts['classrooms']++;
            }
            if ($inWeek && (string)$booking->status === 'cancelled') {
                $quickCounts['cancelled']++;
            }
        }

        // خيارات الموظفين من الحجوزات الظاهرة فقط، لا من قائمة
        // الموظفين كاملة؛ والمحاضر لا يرى إلا نفسه عملياً.
        $employeeOptions = [];
        foreach (array_merge($countBookings, $bookings) as $booking) {
            foreach (['created_by', 'booked_by_user_id'] as $field) {
                $employeeId = (int)($booking->$field ?? 0);
                if ($employeeId <= 0 || isset($employeeOptions[$employeeId])) {
                    continue;
                }
                $name = '';
                if ($field === 'booked_by_user_id') {
                    $name = trim((string)($booking->booked_by_name ?? ''));
                }
                if ($name === '' && $employeeId === $this->currentUserId()) {
                    $name = $this->currentUserName();
                }
                $employeeOptions[$employeeId] = ['id' => $employeeId, 'name' => $name];
            }
        }
        foreach ($employeeOptions as $employeeId => $option) {
            if ($option['name'] !== '') {
                continue;
            }
            try {
                $user = class_exists('User') ? (new User())->getUserById($employeeId) : null;
                $employeeOptions[$employeeId]['name'] = $user
                    ? trim((string)($user->name ?? $user->username ?? '')) : '';
            } catch (Throwable $e) {
                $employeeOptions[$employeeId]['name'] = '';
            }
        }
        $employeeOptions = array_values(array_filter(
            $employeeOptions, fn($option) => $option['name'] !== ''));
        usort($employeeOptions, fn($a, $b) => strcmp($a['name'], $b['name']));

        // المزامنة والبريد وقسم الانتباه بس للحجز الجاي: اللي مرّ
        // يومه شارته تظهر، بس ما ينحجز له تنبيه ولا بدائل نقل
        $futureAffectedIds = [];
        foreach ($bookings as $booking) {
            if ((int)$booking->maintenance_tickets > 0
                && substr((string)$booking->booking_date, 0, 10) >= $today) {
                $futureAffectedIds[] = (int)$booking->id;
            }
        }
        if ($futureAffectedIds !== []) {
            // بلاغ/حجز سبق تفعيل التنبيه أو تغيّرت هوية مكانه:
            // المزامنة تنشئ صف التنبيه وترسل بريده مرة وحدة (dedupe)
            $this->safeMaintenance(
                fn($m) => $m->syncBookings($futureAffectedIds, 0));
        }
        // صفحة الحجوزات فرصة لإنشاء التذكيرات المستحقة وإعادة
        // محاولة بريد تنبيه مستحق، بمعزل عن عرض الصفحة
        $this->safeMaintenance(function ($m) {
            $m->processDueReminders(50);
            $m->processDueEmails(5);
        });
        foreach ($bookings as $booking) {
            if ((int)$booking->maintenance_tickets <= 0 || count($attention) >= 20
                || substr((string)$booking->booking_date, 0, 10) < $today) {
                continue;
            }
            // طاقم القسم والمدير يشوفون المتأثر بعد عشان يبلّغون
            // صاحبه، والنقل/الإلغاء يبقى لصاحبه أو المدير (can_manage)
            $isSectionStaff = !$this->isLecturer()
                && $this->canEditType((string)$booking->place_type);
            if (!($booking->is_mine || $booking->can_manage || $isSectionStaff
                || $this->isManagerOrSuper())) {
                continue;
            }
            $alternatives = [];
            $nearestTimes = [];
            $whatsappUrl = '';
            try {
                $candidates = $this->candidatePlacesFor($booking);
                $alternatives = array_slice($this->alternativesFor($booking, $candidates), 0, 3);
                $nearestTimes = $this->nearestTimesFor($booking, $candidates, $alternatives);
            } catch (Throwable $e) {
                error_log('[BookingsController::index maintenance alternatives] '
                    . $e->getMessage());
            }
            try {
                $whatsappUrl = $this->whatsappUrlFor($booking);
            } catch (Throwable $e) {
                $whatsappUrl = '';
            }
            $attention[] = [
                'booking' => $booking,
                'tickets' => (array)($affected[(int)$booking->id]['tickets'] ?? []),
                'alternatives' => $alternatives,
                'nearest_times' => $nearestTimes,
                'whatsapp_url' => $whatsappUrl,
            ];
        }

        // زر واتساب للطاقم لتذكير صاحب حجز قريب (خلال ٤٨ ساعة)،
        // بنفس بوابات الخصوصية: لا محاضر، ولا رقم مستفيد إلا
        // بصلاحية users.edit أو للمشرف العام، ولا يظهر الرقم نفسه.
        foreach ($bookings as $booking) {
            $booking->reminder_whatsapp_url = '';
            $startTs = strtotime((string)$booking->booking_date . ' '
                . substr((string)$booking->start_time, 0, 5));
            if ((string)$booking->status === 'confirmed'
                && $startTs !== false && $startTs > time()
                && $startTs <= time() + 48 * 3600) {
                try {
                    $booking->reminder_whatsapp_url =
                        $this->whatsappUrlFor($booking, 'reminder');
                } catch (Throwable $e) {
                    $booking->reminder_whatsapp_url = '';
                }
            }
        }

        $editing = null;
        $editId = (int)($_GET['edit'] ?? 0);
        if ($editId > 0) {
            $candidate = $this->bookingModel->getById($editId);
            if ($candidate && $this->bookingVisible($candidate) && $this->canManage($candidate)) {
                $editing = $candidate;
            }
        }

        $weekDays = [];
        for ($i = 0; $i < 7; $i++) {
            $day = date('Y-m-d', strtotime('+' . $i . ' days', strtotime($weekStart)));
            $weekDays[] = [
                'date'     => $day,
                'bookings' => array_values(array_filter(
                    $bookings,
                    fn($b) => (string)$b->booking_date === $day
                )),
            ];
        }

        $bookingOldInput = $this->takeBookingInput();
        if ($editing) {
            // مدخلات تعديل فاشل تخص هذا الحجز فقط؛ لا تلوث نموذج إنشاء لاحقاً.
            if ((int)($bookingOldInput['id'] ?? 0) !== (int)$editing->id) {
                $bookingOldInput = [];
            }
        } elseif ((int)($bookingOldInput['id'] ?? 0) > 0) {
            $bookingOldInput = [];
        }
        $bookingPrefill = $editing ? [] : $this->bookingPrefillFromQuery();
        $bookingFormOpen = (bool)($editing || $bookingOldInput !== []
            || $bookingPrefill !== [] || !empty($_GET['new']));
        $advancedFiltersOpen = $filters['campus'] !== '' || $filters['building'] !== ''
            || $filters['place'] !== '' || $filters['place_type'] !== ''
            || $filters['status'] !== '' || $filters['employee'] > 0
            || $filters['condition'] !== ''
            || ($dateFrom !== '' && !($dateFrom === $today && $dateTo === $today));

        $this->view('bookings/index', [
            'bookings'        => $bookings,
            'week_days'       => $weekDays,
            'week_start'      => $weekStart,
            'week_end'        => $weekEnd,
            'prev_week'       => date('Y-m-d', strtotime('-7 days', strtotime($weekStart))),
            'next_week'       => date('Y-m-d', strtotime('+7 days', strtotime($weekStart))),
            'today'           => $today,
            'filters'         => $filters,
            'places'          => $places,
            'campuses'        => $campuses,
            'buildings'       => $buildings,
            'employee_options' => $employeeOptions,
            'quick_counts'    => $quickCounts,
            'is_week_range'   => $isWeekRange,
            'advanced_filters_open' => $advancedFiltersOpen,
            'is_lecturer'     => $this->isLecturer(),
            'can_view_lab'       => $this->canViewType('lab'),
            'can_view_classroom' => $this->canViewType('classroom'),
            'can_view_office'    => $this->canViewType('office'),
            'can_create_lab'       => $this->canCreateType('lab'),
            'can_create_classroom' => $this->canCreateType('classroom'),
            'can_create_office'    => $this->canCreateType('office'),
            'booked_for'      => $this->bookedForOptions(),
            'editing'         => $editing,
            'current_user_name' => $this->currentUserName(),
            'maintenance_attention' => $attention,
            'booking_old_input' => $bookingOldInput,
            'booking_prefill' => $bookingPrefill,
            'booking_form_open' => $bookingFormOpen,
        ]);
    }

    public function create()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        [$data, $errorKey] = $this->readBookingInput();
        if ($errorKey !== '') {
            $this->rememberBookingInput();
            flash('bookings_msg', t($errorKey), 'alert alert-danger');
            redirect(url('bookings/index'));
            return;
        }
        // تكرار أسبوعي بسيط: نفس اليوم والوقت لعدد أسابيع
        $weeks = 1;
        if (!empty($_POST['repeat_weekly'])) {
            $weeks = max(2, min(16, (int)($_POST['repeat_weeks'] ?? 4)));
        }
        $dates = [];
        for ($i = 0; $i < $weeks; $i++) {
            $dates[] = date('Y-m-d', strtotime('+' . ($i * 7) . ' days', strtotime($data['booking_date'])));
        }
        $data['recurrence_group'] = $weeks > 1
            ? 'bk-' . $this->currentUserId() . '-' . bin2hex(random_bytes(8)) : '';
        $healthWarning = '';
        $chosenPlace = $this->visiblePlace($data['place_type'], (int)$data['place_id']);
        if ($chosenPlace !== null) {
            $healthWarning = $this->placeHealthWarning($chosenPlace);
        }
        $result = $this->bookingModel->createSeries($data, $dates);
        if (!$result['ok']) {
            $this->rememberBookingInput();
            if (!empty($result['conflict'])) {
                flash('bookings_msg', $this->conflictMessage($result['conflict'], $result['date']),
                    'alert alert-danger');
            } else {
                flash('bookings_msg', t(!empty($result['place_gone'])
                    ? 'bookings_err_place_gone' : 'bookings_err_save'), 'alert alert-danger');
            }
            redirect(url('bookings/index', ['week' => $data['booking_date']]));
            return;
        }
        unset($_SESSION['booking_old_input']);
        $label = $data['title'] . ' — ' . $data['place_name'];
        $this->log('create', (int)($result['ids'][0] ?? 0), $label,
            $data['booking_date'] . ' ' . substr($data['start_time'], 0, 5)
            . '-' . substr($data['end_time'], 0, 5)
            . ($weeks > 1 ? ' × ' . $weeks : ''));
        // حجز بمكان عليه صيانة: أصحابه غيري يوصلهم تنبيه، وأنا
        // شفت التحذير قبل الحفظ فما يوصلني بريد عن نفسي
        $this->syncBookingMaintenance(array_map('intval', (array)($result['ids'] ?? [])));
        $createdMsg = $weeks > 1
            ? t('bookings_created_series', ['count' => $weeks])
            : t('bookings_created');
        if ($healthWarning !== '') {
            $createdMsg .= ' ' . $healthWarning . ' ' . t('bookings_warn_allowed');
        }
        flash('bookings_msg', $createdMsg,
            $healthWarning !== '' ? 'alert alert-warning' : 'alert alert-success');
        redirect(url('bookings/index', ['week' => $data['booking_date']]));
    }

    public function update()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $booking = $id > 0 ? $this->bookingModel->getById($id) : null;
        if (!$booking || !$this->bookingVisible($booking) || !$this->canManage($booking)) {
            flash('bookings_msg', t('bookings_not_found'), 'alert alert-danger');
            redirect(url('bookings/index'));
            return;
        }
        [$data, $errorKey] = $this->readBookingInput($booking);
        if ($errorKey !== '') {
            $this->rememberBookingInput();
            flash('bookings_msg', t($errorKey), 'alert alert-danger');
            redirect(url('bookings/index', ['edit' => $id]));
            return;
        }
        $result = $this->bookingModel->update($id, $data);
        if (!$result['ok']) {
            $this->rememberBookingInput();
            if (!empty($result['conflict'])) {
                flash('bookings_msg', $this->conflictMessage($result['conflict'], $data['booking_date']),
                    'alert alert-danger');
            } else {
                flash('bookings_msg', t(!empty($result['place_gone'])
                    ? 'bookings_err_place_gone' : 'bookings_err_save'), 'alert alert-danger');
            }
            redirect(url('bookings/index', ['edit' => $id]));
            return;
        }
        unset($_SESSION['booking_old_input']);
        // إشعار أصحاب الحجز غيري حسب الانتقال الفعلي قبل/بعد:
        // إلغاء، أو نقل مكان/تاريخ/وقت، أو تعديل بقية التفاصيل
        // (عنوان/غرض/ملاحظات/محجوز له/إعادة تأكيد). حفظ بدون
        // تغيير ما يبلّغ أحد، وتكرار نفس النقل أو الإلغاء بحدث
        // لاحق فعلي يبلّغ من جديد.
        $after = $this->bookingModel->getById($id) ?: $booking;
        $placeTimeChanged = (string)$booking->place_type !== (string)$after->place_type
            || (int)$booking->place_id !== (int)$after->place_id
            || (string)$booking->booking_date !== (string)$after->booking_date
            || substr((string)$booking->start_time, 0, 5) !== substr((string)$after->start_time, 0, 5)
            || substr((string)$booking->end_time, 0, 5) !== substr((string)$after->end_time, 0, 5);
        $statusChanged = (string)$booking->status !== (string)$after->status;
        $detailsChanged = (string)($booking->title ?? '') !== (string)($after->title ?? '')
            || (string)($booking->purpose ?? '') !== (string)($after->purpose ?? '')
            || trim((string)($booking->notes ?? '')) !== trim((string)($after->notes ?? ''))
            || (int)($booking->booked_by_user_id ?? 0) !== (int)($after->booked_by_user_id ?? 0)
            || (int)($booking->beneficiary_id ?? 0) !== (int)($after->beneficiary_id ?? 0)
            || (string)($booking->booked_by_name ?? '') !== (string)($after->booked_by_name ?? '');
        $changeKind = '';
        if ((string)$booking->status !== 'cancelled' && (string)$after->status === 'cancelled') {
            $changeKind = 'cancelled';
        } elseif ($placeTimeChanged && (string)$after->status === 'confirmed') {
            $changeKind = 'moved';
        } elseif (($statusChanged || $detailsChanged)
            && (string)$after->status === 'confirmed') {
            $changeKind = 'updated';
        }
        if ($changeKind !== '') {
            $this->safeMaintenance(fn($m) => $m->notifyBookingChange(
                $after, $changeKind, $this->currentUserId(), $booking));
        }
        // مزامنة صيانة الحجز بمكانه وحالته بعد التعديل: تنبيه ما
        // عاد يأثر يسكّر، ومتأثر جديد يبلّغ أصحابه غيري، والمرسل
        // قبل ما ينعاد لو التعديل ما غيّر المكان أو الوقت
        $this->syncBookingMaintenance([$id]);
        $this->log('update', $id, $data['title'] . ' — ' . $data['place_name'],
            $data['booking_date'] . ' ' . substr($data['start_time'], 0, 5)
            . '-' . substr($data['end_time'], 0, 5) . ' (' . $data['status'] . ')');
        $chosenPlace = $this->visiblePlace($data['place_type'], (int)$data['place_id']);
        $healthWarning = $chosenPlace !== null && $data['status'] === 'confirmed'
            ? $this->placeHealthWarning($chosenPlace) : '';
        flash('bookings_msg', t('bookings_updated')
            . ($healthWarning !== '' ? ' ' . $healthWarning . ' ' . t('bookings_warn_allowed') : ''),
            $healthWarning !== '' ? 'alert alert-warning' : 'alert alert-success');
        redirect(url('bookings/index', ['week' => $data['booking_date']]));
    }

    public function cancel()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $booking = $id > 0 ? $this->bookingModel->getById($id) : null;
        if (!$booking || !$this->bookingVisible($booking) || !$this->canManage($booking)) {
            flash('bookings_msg', t('bookings_not_found'), 'alert alert-danger');
            redirect(url('bookings/index'));
            return;
        }
        // الإلغاء ذري بالموديل: الانتقال الفعلي بس يبلّغ، وضغطة
        // مكررة أو طلب متزامن على حجز ملغي أصلاً ما يعيد الإشعار،
        // وإلغاء جديد بعد إعادة تأكيد يبلّغ من جديد
        if ($this->bookingModel->cancel($id)) {
            $this->log('delete', $id, $this->bookingTitle($booking),
                (string)$booking->booking_date . ' ' . substr((string)$booking->start_time, 0, 5)
                . '-' . substr((string)$booking->end_time, 0, 5));
            $cancelled = $this->bookingModel->getById($id) ?: $booking;
            // إلغاء مع إشعار: أصحاب الحجز غيري يوصلهم جرس وبريد،
            // وتنبيهات صيانته تسكّر ويُكتم بريدها اللي ما انرسل
            $this->safeMaintenance(function ($m) use ($id, $cancelled, $booking) {
                $m->resolveBookingAlerts($id);
                $m->notifyBookingChange($cancelled, 'cancelled',
                    $this->currentUserId(), $booking);
            });
            $notifiedOther = (int)($booking->booked_by_user_id ?? 0) > 0
                && (int)$booking->booked_by_user_id !== $this->currentUserId()
                || (int)($booking->beneficiary_id ?? 0) > 0;
            flash('bookings_msg', t('bookings_cancelled')
                . ($notifiedOther ? ' ' . t('bookings_cancel_notified') : ''),
                'alert alert-success');
        }
        redirect(url('bookings/index', ['week' => (string)$booking->booking_date]));
    }

    /**
     * نقل حجز متأثر (أو أي حجز أقدر أديره) لبديل بضغطة وحدة:
     * نفس النوع، مكان مرئي لي، وفحص تعارض داخل معاملة النقل.
     * صاحب الحجز يوصله إشعار لو غيره نقله.
     */
    public function move()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $booking = $id > 0 ? $this->bookingModel->getById($id) : null;
        if (!$booking || !$this->bookingVisible($booking) || !$this->canManage($booking)
            || (string)$booking->status !== 'confirmed') {
            flash('bookings_msg', t('bookings_not_found'), 'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]));
            return;
        }
        $placeValue = trim((string)($_POST['place'] ?? ''));
        $type = '';
        $placeId = 0;
        if (preg_match('/^(lab|classroom|office):(\d+)$/', $placeValue, $m)) {
            $type = $m[1];
            $placeId = (int)$m[2];
        }
        $date = $this->validDate((string)($_POST['booking_date'] ?? ''));
        $start = $this->validTime((string)($_POST['start_time'] ?? ''));
        $end = $this->validTime((string)($_POST['end_time'] ?? ''));
        // النقل لنفس النوع بس: بديل مشابه وبنفس صلاحية القسم
        if ($type === '' || $type !== (string)$booking->place_type
            || !$this->canCreateType($type)
            || $date === '' || $start === '' || $end === '' || $end <= $start) {
            flash('bookings_msg', t('bookings_err_place'), 'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]));
            return;
        }
        $place = $this->visiblePlace($type, $placeId);
        if ($place === null) {
            flash('bookings_msg', t('bookings_err_place_scope'), 'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]));
            return;
        }
        if ($placeId === (int)$booking->place_id && $date === (string)$booking->booking_date
            && $start === substr((string)$booking->start_time, 0, 5)) {
            flash('bookings_msg', t('bookings_move_same'), 'alert alert-warning');
            redirect(url('bookings/index', ['mine' => 1]));
            return;
        }
        $expected = [
            'place_type' => (string)$booking->place_type,
            'place_id' => (int)$booking->place_id,
            'booking_date' => (string)$booking->booking_date,
            'start_time' => (string)$booking->start_time,
            'end_time' => (string)$booking->end_time,
        ];
        $result = $this->bookingModel->moveBooking($id, [
            'place_type' => $type,
            'place_id' => $placeId,
            'place_name' => (string)$place['name'],
            'campus' => (string)$place['campus'],
            'building' => $type === 'lab' ? '' : (string)$place['building'],
            'booking_date' => $date,
            'start_time' => $start . ':00',
            'end_time' => $end . ':00',
        ], $expected);
        if (!$result['ok']) {
            if (!empty($result['conflict'])) {
                flash('bookings_msg', $this->conflictMessage($result['conflict'], $date),
                    'alert alert-danger');
            } elseif (!empty($result['stale'])) {
                flash('bookings_msg', t('bookings_move_stale'), 'alert alert-warning');
            } else {
                flash('bookings_msg', t(!empty($result['place_gone'])
                    ? 'bookings_err_place_gone' : 'bookings_err_save'), 'alert alert-danger');
            }
            redirect(url('bookings/index', ['mine' => 1]));
            return;
        }
        $moved = $this->bookingModel->getById($id) ?: $booking;
        $this->log('update', $id, $this->bookingTitle($moved),
            t('bookings_moved_log', [
                'from' => $this->placeLabel($booking),
                'to' => $this->placeLabel($moved),
                'date' => $date,
                'from_time' => $start,
                'to_time' => $end,
            ]));
        $this->safeMaintenance(fn($m) => $m->notifyBookingChange(
            $moved, 'moved', $this->currentUserId(), $booking));
        // مزامنة صيانة المكان الجديد: تنبيه المكان القديم يسكّر،
        // ولو الجديد عليه صيانة يبلّغ أصحاب الحجز غيري، ونفس
        // البلاغ والمكان (تغيير وقت النهاية بس) ما يعيد الإيميل
        $this->syncBookingMaintenance([$id]);
        $healthWarning = $this->placeHealthWarning($place);
        flash('bookings_msg', t('bookings_moved', [
                'place' => (string)$place['name'], 'date' => $date,
                'from' => $start, 'to' => $end,
            ]) . ($healthWarning !== '' ? ' ' . $healthWarning : ''),
            $healthWarning !== '' ? 'alert alert-warning' : 'alert alert-success');
        redirect(url('bookings/index', ['week' => $date]));
    }
}
