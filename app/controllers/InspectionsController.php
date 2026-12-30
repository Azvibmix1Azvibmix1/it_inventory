<?php

if (!class_exists('InspectionTour') && defined('APPROOT') && is_file(APPROOT . '/models/InspectionTour.php')) {
    require_once APPROOT . '/models/InspectionTour.php';
}
if (!class_exists('Classroom') && defined('APPROOT') && is_file(APPROOT . '/models/Classroom.php')) {
    require_once APPROOT . '/models/Classroom.php';
}
if (!class_exists('Lab') && defined('APPROOT') && is_file(APPROOT . '/models/Lab.php')) {
    require_once APPROOT . '/models/Lab.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

/**
 * الجولات الميدانية الدورية للمعامل والقاعات والمستودعات والمكاتب.
 * العرض بصلاحية عرض النوع، والبدء/التعديل بصلاحية
 * تعديل النوع نفسه. صاحب الجولة أو المدير يعدّل، والباقي يعرض.
 * نطاق مواقع القاعات والمعامل نفس نطاق صفحتيهما.
 */
class InspectionsController extends Controller
{
    private $tourModel;
    private $roomModel;
    private $labModel;
    private $allowedLocsCache;
    private bool $allowedLocsLoaded = false;
    private array $roomScopeCache = [];
    private array $labScopeCache = [];

    public function __construct()
    {
        // باركود الورقة: لو الجوال مو مسجل دخوله، نحفظ وجهة الجولة
        // عشان بعد الدخول يرجع لها مباشرة بدل لوحة التحكم.
        if (empty($_SESSION['user_id']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
            && !empty($_GET['entry']) && (int)($_GET['id'] ?? 0) > 0) {
            $_SESSION['login_return_to'] = url('inspections/show', [
                'id' => (int)$_GET['id'], 'entry' => 1,
            ]);
        }
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        // المحاضر/الدكتور: بلاغاته وحجوزاته بس، بدون جولات
        if ((function_exists('isLecturer') && isLecturer())
            || (!$this->canViewType('lab') && !$this->canViewType('classroom')
                && !$this->canViewType('warehouses_offices'))) {
            flash('access_denied', t('inspections_no_permission'), 'alert alert-danger');
            redirect(url('dashboard/index'));
        }
        $this->tourModel = new InspectionTour();
        $this->roomModel = new Classroom();
        $this->labModel = new Lab();
    }

    private function log(string $type, ?int $id, string $name, string $note): void
    {
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'inspections',
                'action_type' => $type,
                'item_id'     => $id,
                'item_name'   => $name,
                'note'        => $note,
            ]);
        }
    }

    // ---------- الصلاحيات ----------

    /** صلاحية النوع: warehouse/office/warehouses_offices كلها بوحدة المستودعات والمكاتب */
    private function permForType(string $placeType, string $action): string
    {
        return match ($placeType) {
            'lab' => 'labs.' . $action,
            'warehouse', 'office', 'warehouses_offices' => 'warehouses_offices.' . $action,
            default => 'classrooms.' . $action,
        };
    }

    private function canViewType(string $placeType): bool
    {
        return function_exists('can') && can($this->permForType($placeType, 'view'));
    }

    private function canEditType(string $placeType): bool
    {
        return function_exists('can') && can($this->permForType($placeType, 'edit'));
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

    private function isOwner($tour): bool
    {
        return $this->currentUserId() > 0
            && (int)($tour->supervisor_id ?? 0) === $this->currentUserId();
    }

    /** أنواع الأماكن الموجودة فعلاً بالجولة من بنودها */
    private function tourTypes(array $items): array
    {
        $types = [];
        foreach ($items as $item) {
            $types[(string)$item->place_type] = true;
        }
        return array_keys($types);
    }

    /**
     * تعديل الجولة: صاحبها أو المدير، ومعه صلاحية تعديل نوع واحد
     * على الأقل من أنواعها. بنود النوع اللي ما عنده تعديله تنعرض بس.
     */
    private function canEditTour($tour, array $items): bool
    {
        if (!$this->isOwner($tour) && !$this->isManagerOrSuper()) {
            return false;
        }
        foreach ($this->tourTypes($items) as $type) {
            if ($this->canEditType($type)) {
                return true;
            }
        }
        return $items === [] && ($this->canEditType('lab') || $this->canEditType('classroom')
            || $this->canEditType('warehouses_offices'));
    }

    /** إنهاء الجولة يحتاج تعديل كل أنواعها، عشان ما تنقفل بنود ما انفحصت بصلاحية غيره */
    private function canFinishTour($tour, array $items): bool
    {
        if (!$this->isOwner($tour) && !$this->isManagerOrSuper()) {
            return false;
        }
        foreach ($this->tourTypes($items) as $type) {
            if (!$this->canEditType($type)) {
                return false;
            }
        }
        return true;
    }

    // ---------- نطاق مواقع القاعات (نفس منطق صفحة القاعات) ----------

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

    /** null = الكل (يشمل «عهدتي فقط» مثل المعامل) | [] = لا شيء | [ids] مواقع محددة ومبانيها */
    private function allowedLocs(): ?array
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
        $extraWo = $this->roomModel->classroomLocationIdsForBuildingScope(
            $scope['location_ids'] ?? [], ['warehouse', 'office']);
        return $this->allowedLocsCache = array_values(array_unique(array_merge(
            array_map('intval', $allowed), $extra, $extraWo)));
    }

    private function roomInScope($room): bool
    {
        $allowed = $this->allowedLocs();
        if ($allowed === null) {
            return true;
        }
        if ($allowed === []) {
            return false;
        }
        $allowed = array_map('intval', $allowed);
        $locId = (int)($room->location_id ?? 0);
        if ($locId > 0 && in_array($locId, $allowed, true)) {
            return true;
        }
        return $this->roomModel->campusHasAllowedLocation((string)($room->campus ?? ''), $allowed)
            && $this->buildingMatchesScope($room, $allowed);
    }

    private function buildingMatchesScope($room, array $allowed): bool
    {
        $campusLocId = $this->roomModel->campusLocationId((string)($room->campus ?? ''));
        if ($campusLocId !== null && in_array($campusLocId, $allowed, true)) {
            return true;
        }
        $locId = (int)($room->location_id ?? 0);
        if ($locId > 0 && in_array($locId, $allowed, true)) {
            return true;
        }
        if ($locId > 0) {
            return false;
        }
        $scope = $this->roleScope();
        $matched = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
        [$roomBuilding] = Classroom::normalizeIdentity(
            (string)($room->building ?? ''),
            (string)($room->name ?? '')
        );
        return $matched === [] && $roomBuilding === '';
    }

    private function campusInScope(string $campus): bool
    {
        $allowed = $this->allowedLocs();
        if ($allowed === null) {
            return true;
        }
        if ($allowed === []) {
            return false;
        }
        return $this->roomModel->campusHasAllowedLocation($campus, $allowed);
    }

    // ---------- رؤية الجولة وبنودها ----------

    private function tourVisible($tour): bool
    {
        $type = (string)$tour->place_type;
        if ($type === 'lab') {
            return $this->canViewType('lab')
                && ($this->labModel->campusInCurrentScope((string)$tour->campus)
                    || $this->isOwner($tour));
        }
        if ($type === 'warehouses_offices') {
            return $this->canViewType('warehouses_offices')
                && ($this->campusInScope((string)$tour->campus) || $this->isOwner($tour));
        }
        $classroomVisible = $this->canViewType('classroom')
            && ($this->campusInScope((string)$tour->campus) || $this->isOwner($tour));
        if ($type === 'classroom') {
            return $classroomVisible;
        }
        // both (قاعات+معامل)
        return ($this->canViewType('lab')
                && ($this->labModel->campusInCurrentScope((string)$tour->campus)
                    || $this->isOwner($tour)))
            || $classroomVisible;
    }

    /** حالة نطاق قاعة: true داخل النطاق | false خارجه | null انحذفت بعد الجولة */
    private function classroomScopeState(int $roomId): ?bool
    {
        if ($this->allowedLocs() === null) {
            return true;
        }
        if (!array_key_exists($roomId, $this->roomScopeCache)) {
            $room = $this->roomModel->getById($roomId);
            $this->roomScopeCache[$roomId] = $room ? $this->roomInScope($room) : null;
        }
        return $this->roomScopeCache[$roomId];
    }

    /**
     * البنود اللي يقدر المستخدم يشوفها: نوع عنده عرض له،
     * وقاعات داخل نطاق مواقعه. صاحب الجولة ما يتجاوز نطاق القاعات،
     * لكن لقطة قاعة انحذفت بعد الجولة تنعرض له وللمدير.
     */
    /** حالة نطاق معمل: true داخل النطاق | false خارجه | null انحذف بعد الجولة */
    private function labScopeState(int $labId): ?bool
    {
        if ($this->labModel->allowedLocationIdsForCurrentUser() === null) {
            return true;
        }
        if (!array_key_exists($labId, $this->labScopeCache)) {
            $lab = $this->labModel->getById($labId);
            $this->labScopeCache[$labId] = $lab ? $this->labModel->labInCurrentScope($lab) : null;
        }
        return $this->labScopeCache[$labId];
    }

    private function visibleItems(array $items, $tour = null): array
    {
        $snapshotViewer = $tour !== null && ($this->isOwner($tour) || $this->isManagerOrSuper());
        return array_values(array_filter($items, function ($item) use ($snapshotViewer) {
            if (!$this->canViewType((string)$item->place_type)) {
                return false;
            }
            if (in_array((string)$item->place_type, ['classroom', 'warehouse', 'office'], true)) {
                $state = $this->classroomScopeState((int)$item->place_id);
                return $state === true || ($state === null && $snapshotViewer);
            }
            if ((string)$item->place_type === 'lab') {
                $state = $this->labScopeState((int)$item->place_id);
                return $state === true || ($state === null && $snapshotViewer);
            }
            return true;
        }));
    }

    /** هل بند قابل للتعديل من هذا المستخدم (نوع + نطاق قاعات) */
    private function itemEditable($item): bool
    {
        if (!$this->canEditType((string)$item->place_type)) {
            return false;
        }
        if (in_array((string)$item->place_type, ['classroom', 'warehouse', 'office'], true)) {
            return $this->classroomScopeState((int)$item->place_id) === true;
        }
        if ((string)$item->place_type === 'lab') {
            return $this->labScopeState((int)$item->place_id) === true;
        }
        return true;
    }

    private function guardTour(int $id)
    {
        $tour = $id > 0 ? $this->tourModel->getTour($id) : null;
        if (!$tour || !$this->tourVisible($tour)) {
            flash('inspections_msg', t('inspections_not_found'), 'alert alert-danger');
            redirect(url('inspections/index'));
            return null;
        }
        return $tour;
    }

    /** $backUrl رابط جاهز من url()، مو اسم مسار */
    private function requirePostCsrf(string $backUrl = ''): bool
    {
        if ($backUrl === '') {
            $backUrl = url('inspections/index');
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

    /** تجميع البنود حسب المكان مع مجاميع كل مكان */
    private function groupPlaces(array $items): array
    {
        $places = [];
        foreach ($items as $item) {
            $key = (string)$item->place_type . ':' . (int)$item->place_id;
            if (!isset($places[$key])) {
                $places[$key] = [
                    'place_type' => (string)$item->place_type,
                    'place_id'   => (int)$item->place_id,
                    'place_name' => (string)$item->place_name,
                    'campus'     => (string)$item->campus,
                    'building'   => (string)$item->building,
                    'items'      => [],
                    'checked'    => 0,
                    'bad'        => 0,
                ];
            }
            $places[$key]['items'][] = $item;
            if ((string)$item->status !== 'pending') {
                $places[$key]['checked']++;
            }
            if (in_array((string)$item->status, InspectionTour::BAD_STATUSES, true)) {
                $places[$key]['bad']++;
            }
        }
        return array_values($places);
    }

    private function placeLabel(array $place): string
    {
        $parts = array_filter([
            trim((string)$place['campus']),
            trim((string)$place['building']),
            trim((string)$place['place_name']),
        ], fn($v) => $v !== '');
        return implode(' - ', $parts);
    }

    private function tourTitle($tour): string
    {
        $parts = array_filter([
            trim((string)$tour->campus),
            trim((string)$tour->building),
            (string)$tour->tour_date,
        ], fn($v) => $v !== '');
        return t('inspections_title') . ' — ' . implode(' - ', $parts);
    }

    /**
     * خيارات بدء الجولة من الأماكن الموجودة فعلاً داخل صلاحية ونطاق
     * المستخدم، مفصولة بالنوع:
     * [classroom|lab|both|warehouses_offices => [campus => [buildings]]].
     * «both» اتحاد القاعات والمعامل، فالمقر/المبنى يظهر لو فيه أي منهما.
     */
    private function startPlaceOptions(): array
    {
        $options = ['classroom' => [], 'lab' => [], 'both' => [], 'warehouses_offices' => []];

        if ($this->canEditType('classroom')) {
            foreach ($this->roomModel->getAll('', '', $this->allowedLocs()) as $room) {
                if (!$this->roomInScope($room)) {
                    continue;
                }
                $campus = trim((string)($room->campus ?? ''));
                if ($campus === '') {
                    continue;
                }
                [$building] = Classroom::normalizeIdentity(
                    (string)($room->building ?? ''),
                    (string)($room->name ?? '')
                );
                $options['classroom'][$campus] ??= [];
                if ($building !== '') {
                    $options['classroom'][$campus][$building] = true;
                }
            }
        }

        if ($this->canEditType('lab')) {
            $labAllowed = $this->labModel->allowedLocationIdsForCurrentUser();
            foreach ($this->labModel->getAll('', '', $labAllowed) as $lab) {
                if (!$this->labModel->labInCurrentScope($lab)) {
                    continue;
                }
                $campus = trim((string)($lab->campus ?? ''));
                if ($campus === '') {
                    continue;
                }
                [$building] = Lab::normalizeIdentity((string)($lab->name ?? ''));
                $options['lab'][$campus] ??= [];
                if ($building !== '') {
                    $options['lab'][$campus][$building] = true;
                }
            }
        }

        if ($this->canEditType('warehouses_offices')) {
            foreach ($this->roomModel->getAll('', '', $this->allowedLocs(),
                ['warehouse', 'office']) as $place) {
                if (!$this->roomInScope($place)) {
                    continue;
                }
                $campus = trim((string)($place->campus ?? ''));
                if ($campus === '') {
                    continue;
                }
                [$building] = Classroom::normalizeIdentity(
                    (string)($place->building ?? ''),
                    (string)($place->name ?? '')
                );
                $options['warehouses_offices'][$campus] ??= [];
                if ($building !== '') {
                    $options['warehouses_offices'][$campus][$building] = true;
                }
            }
        }

        foreach (['classroom', 'lab'] as $type) {
            ksort($options[$type]);
            foreach ($options[$type] as $campus => $buildings) {
                $buildings = array_map('strval', array_keys($buildings));
                sort($buildings);
                $options[$type][$campus] = $buildings;
                $options['both'][$campus] = array_values(array_unique(array_merge(
                    $options['both'][$campus] ?? [],
                    $buildings
                )));
            }
        }
        ksort($options['both']);
        foreach ($options['both'] as $campus => $buildings) {
            sort($buildings);
            $options['both'][$campus] = $buildings;
        }
        ksort($options['warehouses_offices']);
        foreach ($options['warehouses_offices'] as $campus => $buildings) {
            $buildings = array_map('strval', array_keys($buildings));
            sort($buildings);
            $options['warehouses_offices'][$campus] = $buildings;
        }

        return $options;
    }

    // ---------- الصفحات ----------

    public function index()
    {
        $filters = [
            'supervisor_id' => (int)($_GET['supervisor_id'] ?? 0),
            'date_from'     => trim((string)($_GET['date_from'] ?? '')),
            'date_to'       => trim((string)($_GET['date_to'] ?? '')),
            'campus'        => trim((string)($_GET['campus'] ?? '')),
            'status'        => trim((string)($_GET['status'] ?? '')),
            'place_type'    => trim((string)($_GET['place_type'] ?? '')),
        ];
        $tours = array_values(array_filter(
            $this->tourModel->listTours($filters),
            fn($tour) => $this->tourVisible($tour)
        ));

        // مجاميع SQL تشمل كل بنود الجولة؛ عند نقص صلاحية نوع أو وجود
        // نطاق مواقع نعيد حسابها من البنود المرئية بس
        if (!$this->canViewType('lab') || !$this->canViewType('classroom')
            || !$this->canViewType('warehouses_offices')
            || $this->allowedLocs() !== null
            || $this->labModel->allowedLocationIdsForCurrentUser() !== null) {
            foreach ($tours as $tour) {
                $visible = $this->visibleItems($this->tourModel->getItems((int)$tour->id), $tour);
                $places = [];
                $tickets = [];
                $tour->items_total = count($visible);
                $tour->items_checked = 0;
                $tour->items_pending = 0;
                $tour->items_bad = 0;
                foreach ($visible as $item) {
                    $places[(string)$item->place_type . ':' . (int)$item->place_id] = true;
                    if (!empty($item->ticket_id)) {
                        $tickets[(int)$item->ticket_id] = true;
                    }
                    if ((string)$item->status === 'pending') {
                        $tour->items_pending++;
                    } else {
                        $tour->items_checked++;
                    }
                    if (in_array((string)$item->status, InspectionTour::BAD_STATUSES, true)) {
                        $tour->items_bad++;
                    }
                }
                $tour->places_count = count($places);
                $tour->tickets_count = count($tickets);
            }
        }

        $stats = ['tours' => count($tours), 'in_progress' => 0, 'completed' => 0,
                  'places' => 0, 'bad' => 0, 'tickets' => 0];
        foreach ($tours as $tour) {
            if ((string)$tour->status === 'completed') {
                $stats['completed']++;
            } else {
                $stats['in_progress']++;
            }
            $stats['places'] += (int)$tour->places_count;
            $stats['bad'] += (int)$tour->items_bad;
            $stats['tickets'] += (int)$tour->tickets_count;
        }

        // مقرات ومبانٍ لبدء جولة: الموجود فعلاً لكل نوع داخل النطاق،
        // فلا تظهر مقرات المعامل عند اختيار القاعات والعكس.
        $startOptions = $this->startPlaceOptions();
        $startCampuses = array_keys($startOptions['both']);

        $filterCampuses = array_values(array_unique(array_merge(
            $this->tourModel->distinctCampuses(),
            $startCampuses
        )));
        sort($filterCampuses);

        $this->view('inspections/index', [
            'tours'           => $tours,
            'stats'           => $stats,
            'filters'         => $filters,
            'supervisors'     => $this->tourModel->distinctSupervisors(),
            'filter_campuses' => $filterCampuses,
            'start_campuses'  => $startCampuses,
            'start_options'   => $startOptions,
            'can_start_lab'       => $this->canEditType('lab'),
            'can_start_classroom' => $this->canEditType('classroom'),
            'can_start_warehouses_offices' => $this->canEditType('warehouses_offices'),
            'current_user_name'   => $this->currentUserName(),
            'today'           => date('Y-m-d'),
        ]);
    }

    /** بدء جولة: تنحمل أماكن المقر/المبنى تلقائياً ببنود فحصها */
    public function create()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        $placeType = InspectionTour::normalizePlaceType((string)($_POST['place_type'] ?? 'classroom'));
        $campus = trim((string)($_POST['campus'] ?? ''));
        $building = trim((string)($_POST['building'] ?? ''));
        if ($building !== '' && class_exists('Location')) {
            $building = Location::normalizeBuildingName($building);
        }
        $tourDate = trim((string)($_POST['tour_date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tourDate) || !strtotime($tourDate)) {
            $tourDate = date('Y-m-d');
        }
        $coordinator = trim((string)($_POST['coordinator_name'] ?? ''));

        $needsLab = in_array($placeType, ['lab', 'both'], true);
        $needsClassroom = in_array($placeType, ['classroom', 'both'], true);
        $needsWo = $placeType === 'warehouses_offices';
        if (($needsLab && !$this->canEditType('lab'))
            || ($needsClassroom && !$this->canEditType('classroom'))
            || ($needsWo && !$this->canEditType('warehouses_offices'))) {
            flash('inspections_msg', t('inspections_no_permission'), 'alert alert-danger');
            redirect(url('inspections/index'));
            return;
        }
        if ($campus === '') {
            flash('inspections_msg', t('inspections_campus_required'), 'alert alert-danger');
            redirect(url('inspections/index'));
            return;
        }

        // لا يكفي إخفاء الخيارات بالواجهة: المقر والمبنى لازم يكونان
        // موجودين فعلاً للنوع المختار داخل نطاق المستخدم.
        $startOptions = $this->startPlaceOptions();
        $campusBuildings = $startOptions[$placeType][$campus] ?? null;
        if ($campusBuildings === null
            || ($building !== '' && !in_array($building, $campusBuildings, true))) {
            flash('inspections_msg', t('inspections_no_places', [
                'campus' => $campus,
                'building' => $building !== '' ? $building : t('inspections_all_buildings'),
            ]), 'alert alert-danger');
            redirect(url('inspections/index'));
            return;
        }

        $places = [];
        $foundClassrooms = 0;
        $foundLabs = 0;
        $foundWo = 0;
        if ($needsClassroom) {
            foreach ($this->roomModel->getAll('', $campus, $this->allowedLocs()) as $room) {
                if (!$this->roomInScope($room)) {
                    continue;
                }
                [$roomBuilding, $roomName] = Classroom::normalizeIdentity(
                    (string)($room->building ?? ''),
                    (string)($room->name ?? '')
                );
                if ($building !== ''
                    && (!class_exists('Location')
                        || !Location::buildingNamesMatch($roomBuilding, $building))) {
                    continue;
                }
                if ($building !== '' && $roomBuilding === '') {
                    continue;
                }
                $places[] = [
                    'place_type' => 'classroom',
                    'place_id'   => (int)$room->id,
                    'place_name' => $roomName,
                    'campus'     => (string)$room->campus,
                    'building'   => $roomBuilding,
                ];
                $foundClassrooms++;
            }
        }
        if ($needsLab) {
            foreach ($this->labModel->getAll('', $campus, $this->labModel->allowedLocationIdsForCurrentUser()) as $lab) {
                if (!$this->labModel->labInCurrentScope($lab)) {
                    continue;
                }
                // المعامل ما عندها حقل مبنى: نفصل بادئة المبنى من
                // الاسم ونطابق هويته كاملة، فلا يدخل مبنى 19 في 1.
                [$labBuilding] = Lab::normalizeIdentity((string)$lab->name);
                if ($building !== ''
                    && ($labBuilding === ''
                        || !class_exists('Location')
                        || !Location::buildingNamesMatch($labBuilding, $building))) {
                    continue;
                }
                $places[] = [
                    'place_type' => 'lab',
                    'place_id'   => (int)$lab->id,
                    'place_name' => (string)$lab->name,
                    'campus'     => (string)$lab->campus,
                    'building'   => $labBuilding,
                ];
                $foundLabs++;
            }
        }

        if ($needsWo) {
            foreach ($this->roomModel->getAll('', $campus, $this->allowedLocs(),
                ['warehouse', 'office']) as $place) {
                if (!$this->roomInScope($place)) {
                    continue;
                }
                [$placeBuilding, $placeName] = Classroom::normalizeIdentity(
                    (string)($place->building ?? ''),
                    (string)($place->name ?? '')
                );
                if ($building !== ''
                    && (!class_exists('Location')
                        || !Location::buildingNamesMatch($placeBuilding, $building))) {
                    continue;
                }
                if ($building !== '' && $placeBuilding === '') {
                    continue;
                }
                $type = (string)($place->place_type ?? '');
                if (!in_array($type, ['warehouse', 'office'], true)) {
                    continue;
                }
                $places[] = [
                    'place_type' => $type,
                    'place_id'   => (int)$place->id,
                    'place_name' => $placeName,
                    'campus'     => (string)$place->campus,
                    'building'   => $placeBuilding,
                ];
                $foundWo++;
            }
        }

        if ($places === []) {
            flash('inspections_msg', t('inspections_no_places', [
                'campus' => $campus,
                'building' => $building !== '' ? $building : t('inspections_all_buildings'),
            ]), 'alert alert-danger');
            redirect(url('inspections/index'));
            return;
        }

        $supervisorName = $this->currentUserName();
        $tourId = $this->tourModel->createTour([
            'place_type'       => $placeType,
            'campus'           => $campus,
            'building'         => $building,
            'supervisor_id'    => $this->currentUserId(),
            'supervisor_name'  => $supervisorName,
            'coordinator_name' => $coordinator,
            'tour_date'        => $tourDate,
        ], $places);
        if ($tourId <= 0) {
            flash('inspections_msg', t('inspections_create_failed'), 'alert alert-danger');
            redirect(url('inspections/index'));
            return;
        }

        $this->log('create', $tourId, $campus . ($building !== '' ? ' - ' . $building : ''),
            'بدأ جولة ميدانية (' . t('inspections_type_' . $placeType) . ') — '
            . count($places) . ' مكان، المشرف: ' . $supervisorName . '، التاريخ: ' . $tourDate);
        flash('inspections_msg', t('inspections_created', ['places' => count($places)]));
        if ($placeType === 'both' && ($foundClassrooms === 0 || $foundLabs === 0)) {
            flash('inspections_warn', t('inspections_partial_places', [
                'classrooms' => $foundClassrooms,
                'labs' => $foundLabs,
            ]), 'alert alert-warning');
        }
        redirect(url('inspections/show', ['id' => $tourId]));
    }

    public function show()
    {
        $tour = $this->guardTour((int)($_GET['id'] ?? 0));
        if (!$tour) {
            return;
        }
        $allItems = $this->tourModel->getItems((int)$tour->id);
        $items = $this->visibleItems($allItems, $tour);
        $places = $this->groupPlaces($items);
        $checked = 0;
        $bad = 0;
        foreach ($items as $item) {
            if ((string)$item->status !== 'pending') {
                $checked++;
            }
            if (in_array((string)$item->status, InspectionTour::BAD_STATUSES, true)) {
                $bad++;
            }
        }
        $departments = function_exists('ticketDepartmentOptions') ? ticketDepartmentOptions() : [];

        $this->view('inspections/show', [
            'tour'        => $tour,
            'places'      => $places,
            'items_total' => count($items),
            'items_checked' => $checked,
            'items_pending' => count($items) - $checked,
            'items_bad'   => $bad,
            'progress'    => count($items) > 0 ? (int)round($checked * 100 / count($items)) : 0,
            'can_edit'    => $this->canEditTour($tour, $allItems),
            'can_finish'  => $this->canFinishTour($tour, $allItems),
            'can_delete'  => $this->isOwner($tour) || $this->isManagerOrSuper(),
            'edit_lab'       => $this->canEditType('lab'),
            'edit_classroom' => $this->canEditType('classroom'),
            'edit_warehouses_offices' => $this->canEditType('warehouses_offices'),
            'can_export'  => function_exists('can') && can('reports.export'),
            'can_ticket'  => function_exists('can') && can('tickets.create'),
            'departments' => $departments,
            'entry_mode'  => !empty($_GET['entry']),
        ]);
    }

    // ---------- الحفظ والإنهاء ----------

    public function save()
    {
        $this->processSave(false);
    }

    public function finish()
    {
        $this->processSave(true);
    }

    /** رد JSON لحفظ الدفعات من صفحة الجولة (جولات كبيرة) */
    private function saveJson(bool $ok, array $extra = [], int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge(['ok' => $ok], $extra), JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function processSave(bool $finishing): void
    {
        $isAjax = !empty($_POST['ajax']);
        $isPartial = !empty($_POST['partial']);
        $tourId = (int)($_POST['id'] ?? 0);
        if (!$this->requirePostCsrf($tourId > 0 ? url('inspections/show', ['id' => $tourId]) : url('inspections/index'))) {
            return;
        }
        $tour = $this->guardTour($tourId);
        if (!$tour) {
            return;
        }
        $allItems = $this->tourModel->getItems($tourId);
        if (!$this->canEditTour($tour, $allItems)
            || ($finishing && !$this->canFinishTour($tour, $allItems))) {
            if ($isAjax) {
                $this->saveJson(false, ['message' => t('inspections_no_permission')], 403);
            }
            flash('inspections_msg', t('inspections_no_permission'), 'alert alert-danger');
            redirect(url('inspections/show', ['id' => $tourId]));
            return;
        }
        $alreadyCompleted = (string)$tour->status === 'completed';

        // كشف نقص الوصول: النموذج يرسل expected_items بأوله، فإذا وصلت
        // بنود أقل منه فالخادم قصّ آخر الطلب (max_input_vars) ولا نكمل
        // بصمت: نحفظ اللي وصل، ونوقف الإنهاء والبلاغات، وننبّه بوضوح.
        // الحفظ العادي من الصفحة يمشي دفعات فما يوصل لهذا الحد أصلاً.
        $postedItems = is_array($_POST['items'] ?? null) ? $_POST['items'] : [];
        $expectedItems = isset($_POST['expected_items']) ? (int)$_POST['expected_items'] : null;
        $truncated = $expectedItems !== null && count($postedItems) < $expectedItems;

        // المنسق واعتماده وملاحظات الجولة تنحفظ حتى بعد الإنهاء،
        // بس إذا وصلت حقولها فعلاً (قصّ الطلب ممكن يشيلها من الآخر)
        if (array_key_exists('coordinator_name', $_POST)) {
            $this->tourModel->updateMeta(
                $tourId,
                trim((string)($_POST['coordinator_name'] ?? '')),
                !empty($_POST['coordinator_approved']),
                trim((string)($_POST['notes'] ?? ''))
            );
        }

        $statusChangedIds = [];
        if (!$alreadyCompleted) {
            $posted = $postedItems;
            $updates = [];
            foreach ($allItems as $item) {
                $itemId = (int)$item->id;
                if (!isset($posted[$itemId]) || !is_array($posted[$itemId])) {
                    continue;
                }
                if (!$this->itemEditable($item)) {
                    continue;
                }
                $updates[$itemId] = [
                    'status' => (string)($posted[$itemId]['status'] ?? 'pending'),
                    'notes'  => (string)($posted[$itemId]['notes'] ?? ''),
                ];
            }
            $result = $this->tourModel->updateItems(
                $tourId,
                $updates,
                $this->currentUserId(),
                $this->currentUserName()
            );
            $statusChangedIds = $result['status_changed'] ?? [];
            $allItems = $this->tourModel->getItems($tourId);

            // تطبيق حالات القاعات والمستودعات والمكاتب على اللي تغيرت حالته بهذا الحفظ بس،
            // حتى عند الإنهاء: إنهاء بدون تغيير ما يعيد كتابة الحالات،
            // فإصلاح يدوي صار بين الحفظ والإنهاء ما ينمسح.
            foreach ($allItems as $item) {
                if (!in_array((string)$item->place_type, ['classroom', 'warehouse', 'office'], true)
                    || (string)$item->status === 'pending'
                    || !$this->itemEditable($item)) {
                    continue;
                }
                if (!in_array((int)$item->id, $statusChangedIds, true)) {
                    continue;
                }
                $this->roomModel->applyInspectionStatus(
                    (int)$item->place_id,
                    (string)$item->item_key,
                    InspectionTour::canonicalStatus((string)$item->status),
                    trim((string)($item->notes ?? '')),
                    (string)$tour->tour_date
                );
            }
        }

        if ($truncated) {
            // وصل جزء بس: اللي وصل انحفظ فوق، والباقي ما نفقده بصمت
            if ($isAjax) {
                $this->saveJson(false, [
                    'truncated' => true,
                    'message' => t('inspections_save_truncated', [
                        'received' => count($postedItems),
                        'expected' => (int)$expectedItems,
                    ]),
                ], 422);
            }
            flash('inspections_warn', t('inspections_save_truncated', [
                'received' => count($postedItems),
                'expected' => (int)$expectedItems,
            ]), 'alert alert-warning');
            redirect(url('inspections/show', ['id' => $tourId]));
            return;
        }

        if ($isPartial && !$finishing) {
            // دفعة من حفظ كبير: البلاغات والإنهاء بطلب أخير منفصل
            if (!empty($_POST['last_batch']) && empty($_POST['create_tickets'])) {
                flash('inspections_msg', t('inspections_saved'));
            }
            if ($isAjax) {
                $this->saveJson(true, ['saved' => count($postedItems)]);
            }
            redirect(url('inspections/show', ['id' => $tourId]));
            return;
        }

        if ($finishing && !$alreadyCompleted) {
            $this->tourModel->finish($tourId);
            $this->appendLabSummaries($tour, $allItems);
            $pending = 0;
            $bad = 0;
            foreach ($allItems as $item) {
                if ((string)$item->status === 'pending') {
                    $pending++;
                }
                if (in_array((string)$item->status, InspectionTour::BAD_STATUSES, true)) {
                    $bad++;
                }
            }
            $this->log('finish', $tourId, $this->tourTitle($tour),
                'أنهى جولة ميدانية — بنود تحتاج إلى متابعة: ' . $bad . '، بنود لم تُفحص: ' . $pending);
            flash('inspections_msg', t('inspections_finished', ['bad' => $bad, 'pending' => $pending]));
        } else {
            flash('inspections_msg', t('inspections_saved'));
        }

        // بلاغات تلقائية للبنود اللي تحتاج متابعة
        if (!empty($_POST['create_tickets']) && !$isPartial) {
            if (!function_exists('can') || !can('tickets.create')) {
                flash('inspections_warn', t('inspections_ticket_no_permission'), 'alert alert-warning');
            } else {
                $result = $this->createTickets(
                    $tour,
                    $this->tourModel->getItems($tourId),
                    trim((string)($_POST['ticket_department'] ?? ''))
                );
                if ($result['created'] > 0 || $result['linked'] > 0) {
                    flash('inspections_tickets_msg', t('inspections_tickets_done', [
                        'created' => $result['created'],
                        'linked' => $result['linked'],
                    ]));
                } elseif ($result['failed'] === 0) {
                    flash('inspections_warn', t('inspections_tickets_none'), 'alert alert-warning');
                }
                if ($result['failed'] > 0) {
                    flash('inspections_warn', t('inspections_tickets_failed', [
                        'count' => $result['failed'],
                    ]), 'alert alert-warning');
                }
            }
        }

        if ($isAjax) {
            $this->saveJson(true, [
                'saved' => count($postedItems),
                'redirect' => url('inspections/show', ['id' => $tourId]),
            ]);
        }
        redirect(url('inspections/show', ['id' => $tourId]));
    }

    /** ملخص الجولة بملاحظات كل معمل (مرة واحدة بعلامة رقم الجولة) */
    private function appendLabSummaries($tour, array $items): void
    {
        foreach ($this->groupPlaces($items) as $place) {
            if ($place['place_type'] !== 'lab' || !$this->canEditType('lab')) {
                continue;
            }
            $badLines = [];
            $pending = 0;
            foreach ($place['items'] as $item) {
                if ((string)$item->status === 'pending') {
                    $pending++;
                } elseif (in_array((string)$item->status, InspectionTour::BAD_STATUSES, true)) {
                    $line = InspectionTour::itemLabel((string)$item->item_key)
                        . ': ' . InspectionTour::statusLabel((string)$item->status, (string)$item->item_key);
                    if (trim((string)($item->notes ?? '')) !== '') {
                        $line .= ' (' . trim((string)$item->notes) . ')';
                    }
                    $badLines[] = $line;
                }
            }
            $summary = (string)$tour->tour_date . ' — المشرف: ' . (string)$tour->supervisor_name . ' — '
                . ($badLines !== [] ? implode('؛ ', $badLines) : t('inspections_lab_all_ok'));
            if ($pending > 0) {
                $summary .= ' — ' . t('inspections_lab_pending', ['count' => $pending]);
            }
            $this->tourModel->appendLabNote((int)$place['place_id'], (int)$tour->id, $summary);
        }
    }

    /**
     * بلاغ واحد لكل مكان يجمع بنوده اللي تحتاج متابعة ولسا ما ارتبطت ببلاغ.
     * القسم المختار ينحترم، والافتراضي قسم القاعات للقاعات وIT للمعامل.
     * بلاغ مفتوح بنفس المكان والقسم والعنوان يرتبط بدل ما يتكرر.
     */
    private function createTickets($tour, array $items, string $chosenDepartment): array
    {
        $result = ['created' => 0, 'linked' => 0, 'failed' => 0];
        if (!class_exists('Ticket')) {
            $result['failed'] = 1;
            return $result;
        }
        $department = '';
        if ($chosenDepartment !== '' && function_exists('ticketDepartmentOptions')) {
            foreach (ticketDepartmentOptions() as $code => $label) {
                if (mb_strtolower((string)$code) === mb_strtolower($chosenDepartment)) {
                    $department = (string)$code;
                    break;
                }
            }
        }

        $ticketModel = new Ticket();
        foreach ($this->groupPlaces($items) as $place) {
            $badItems = array_values(array_filter($place['items'], function ($item) {
                return in_array((string)$item->status, InspectionTour::BAD_STATUSES, true)
                    && empty($item->ticket_id)
                    && $this->itemEditable($item);
            }));
            if ($badItems === []) {
                continue;
            }
            $placeLabel = $this->placeLabel($place);
            $subject = t('inspections_ticket_subject', ['place' => $placeLabel]);
            $lines = [t('inspections_ticket_desc_head', [
                'date' => (string)$tour->tour_date,
                'supervisor' => (string)$tour->supervisor_name,
                'place' => $placeLabel,
            ])];
            $priority = 'Medium';
            foreach ($badItems as $item) {
                $line = '- ' . InspectionTour::itemLabel((string)$item->item_key)
                    . ': ' . InspectionTour::statusLabel((string)$item->status, (string)$item->item_key);
                if (trim((string)($item->notes ?? '')) !== '') {
                    $line .= ' — ' . trim((string)$item->notes);
                }
                $lines[] = $line;
                if (InspectionTour::isSevereStatus((string)$item->status)) {
                    $priority = 'High';
                }
            }
            $description = implode("\n", $lines);
            $placeSection = function_exists('departmentScopeSectionForPlaceType')
                ? departmentScopeSectionForPlaceType((string)$place['place_type']) : null;
            $team = $department !== '' ? $department
                : match ($place['place_type']) {
                    'classroom' => class_exists('QrReporter') ? QrReporter::classroomsDepartmentCode() : 'classrooms',
                    'warehouse', 'office' => class_exists('QrReporter')
                        ? QrReporter::warehousesOfficesDepartmentCode() : 'warehouses_offices',
                    default => 'computer_labs',
                };
            // قسم مختار يخالف مكان الجولة يُصحَّح لقسم المكان
            if (function_exists('departmentConsistentTicketTeam') && $placeSection !== null) {
                $team = departmentConsistentTicketTeam($team, [$placeSection]);
            }
            $itemIds = array_map(fn($item) => (int)$item->id, $badItems);

            $existingId = $this->tourModel->findOpenTicket(
                (string)$place['place_type'],
                (int)$place['place_id'],
                $team,
                $subject
            );
            if ($existingId > 0) {
                $this->tourModel->setItemsTicket($itemIds, $existingId);
                $ticketModel->addUpdate([
                    'ticket_id' => $existingId,
                    'user_id'   => $this->currentUserId(),
                    'comment'   => $description,
                ]);
                $result['linked']++;
                continue;
            }

            $ticketId = $ticketModel->add([
                'created_by'  => $this->currentUserId(),
                'subject'     => $subject,
                'description' => $description,
                'team'        => $team,
                'priority'    => $priority,
                'places'      => [['type' => $place['place_type'], 'id' => (int)$place['place_id']]],
                'source'      => 'inspection_tour',
            ]);
            if (is_int($ticketId) && $ticketId > 0) {
                $this->tourModel->setItemsTicket($itemIds, $ticketId);
                $result['created']++;
            } else {
                $result['failed']++;
            }
        }

        if ($result['created'] > 0 || $result['linked'] > 0) {
            $this->log('create', (int)$tour->id, $this->tourTitle($tour),
                'بلاغات أُنشئت من الجولة الميدانية — جديدة: ' . $result['created']
                . '، وارتبطت ببلاغ مفتوح موجود: ' . $result['linked']);
        }
        return $result;
    }

    public function reopen()
    {
        $tourId = (int)($_POST['id'] ?? 0);
        if (!$this->requirePostCsrf($tourId > 0 ? url('inspections/show', ['id' => $tourId]) : url('inspections/index'))) {
            return;
        }
        $tour = $this->guardTour($tourId);
        if (!$tour) {
            return;
        }
        $items = $this->tourModel->getItems($tourId);
        if (!$this->canEditTour($tour, $items)) {
            flash('inspections_msg', t('inspections_no_permission'), 'alert alert-danger');
            redirect(url('inspections/show', ['id' => $tourId]));
            return;
        }
        $this->tourModel->reopen($tourId);
        $this->log('update', $tourId, $this->tourTitle($tour), 'أعاد فتح جولة ميدانية منتهية سابقاً');
        flash('inspections_msg', t('inspections_reopened'));
        redirect(url('inspections/show', ['id' => $tourId]));
    }

    public function delete()
    {
        $tourId = (int)($_POST['id'] ?? 0);
        if (!$this->requirePostCsrf(url('inspections/index'))) {
            return;
        }
        $tour = $this->guardTour($tourId);
        if (!$tour) {
            return;
        }
        if (!$this->isOwner($tour) && !$this->isManagerOrSuper()) {
            flash('inspections_msg', t('inspections_no_permission'), 'alert alert-danger');
            redirect(url('inspections/show', ['id' => $tourId]));
            return;
        }
        $title = $this->tourTitle($tour);
        if ($this->tourModel->delete($tourId)) {
            $this->log('delete', $tourId, $title,
                'حذف جولة ميدانية — المشرف: ' . (string)$tour->supervisor_name);
            flash('inspections_msg', t('inspections_deleted'));
        }
        redirect(url('inspections/index'));
    }

    // ---------- الطباعة والتصدير ----------

    private function arabicDay(string $date): string
    {
        $days = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];
        $ts = strtotime($date);
        return $ts ? $days[(int)date('w', $ts)] : '';
    }

    private function tourTime($tour): string
    {
        $stamp = trim((string)($tour->finished_at ?? '')) !== ''
            ? (string)$tour->finished_at
            : (string)($tour->created_at ?? '');
        $ts = strtotime($stamp);
        return $ts ? date('H:i', $ts) : '';
    }

    /** كلمة الحالة بصيغة ملف الجولة (عربي دائماً مثل الملف الأصلي) */
    private function statusWord(string $itemKey, string $status): string
    {
        if ($status === 'pending') {
            return '';
        }
        // إضاءة قديمة «بعضها ناقص/غير موجود» تُطبع وتُصدّر «لا تعمل»
        $status = InspectionTour::displayStatus($itemKey, $status);
        $words = [
            'needs_maintenance' => 'يحتاج صيانة',
            'missing' => 'ناقص',
            'damaged' => 'تالف',
            'needs_cleaning' => 'تحتاج تنظيف',
            'very_dirty' => 'متسخة جداً',
            'weak' => $itemKey === 'lighting' ? 'ضعيفة' : 'ضعيف',
            'partially_not_working' => 'بعضها لا يعمل',
            'slow' => 'بطيئة',
            'some_damaged' => 'بعضها تالف',
            'some_missing' => 'بعضها ناقص',
            'shortage' => 'نقص في العدد',
            'needs_repair' => in_array($itemKey, ['board','projection_screen','meeting_table','office_chair','teacher_chair','student_chairs','meeting_chairs','shelves','storage_cabinets','boxes'], true) ? 'تحتاج إصلاح' : 'يحتاج إصلاح',
            'broken' => in_array($itemKey, ['board','projection_screen','meeting_table','office_chair','teacher_chair'], true) ? 'مكسورة' : 'مكسور',
            'torn' => 'ممزقة',
            'missing' => in_array($itemKey, ['board','projection_screen'], true) ? 'غير موجودة' : 'غير موجود',
            'not_working' => in_array($itemKey, ['lighting', 'network', 'devices', 'monitors', 'speakers', 'projection_screen'], true)
                ? 'لا تعمل' : 'لا يعمل',
        ];
        if (isset($words[$status])) {
            return $words[$status];
        }
        $workingWords = [
            'cleanliness' => 'نظيفة',
            'air_conditioning' => 'يعمل',
            'lighting' => 'تعمل',
            'projector' => 'يعمل',
            'board' => 'سليمة',
            'projection_screen' => 'سليمة',
            'teacher_computer' => 'يعمل',
            'devices' => 'تعمل',
            'monitors' => 'تعمل',
            'network' => 'تعمل',
            'speakers' => 'تعمل',
            'student_chairs' => 'سليمة',
            'meeting_chairs' => 'سليمة',
            'shelves' => 'سليمة',
            'storage_cabinets' => 'سليمة',
            'boxes' => 'سليمة',
            'podium' => 'سليم',
            'teacher_chair' => 'سليم',
            'teacher_desk' => 'سليم',
            'office_desk' => 'سليم',
            'office_chair' => 'سليمة',
            'meeting_table' => 'سليمة',
            'computer' => 'يعمل',
            'printer' => 'تعمل',
            'telephone' => 'يعمل',
            'display_screen' => 'تعمل',
        ];
        return $workingWords[$itemKey] ?? 'يعمل';
    }

    /** عناوين أعمدة ملف الجولة بالعربي (نفس صيغة الملف القابل للاستيراد) */
    private function excelItemLabels(string $placeType): array
    {
        if ($placeType === 'warehouse') {
            return [
                'shelves' => 'الرفوف',
                'storage_cabinets' => 'خزائن التخزين',
                'boxes' => 'الصناديق',
                'computer' => 'الحاسب',
                'printer' => 'الطابعة',
                'cleanliness' => 'النظافة',
                'air_conditioning' => 'التكييف',
                'lighting' => 'الإضاءة',
            ];
        }
        if ($placeType === 'office') {
            return [
                'office_desk' => 'مكتب الموظف',
                'office_chair' => 'كرسي المكتب',
                'meeting_table' => 'طاولة الاجتماعات',
                'meeting_chairs' => 'كراسي الاجتماعات',
                'computer' => 'الحاسب',
                'printer' => 'الطابعة',
                'telephone' => 'الهاتف',
                'display_screen' => 'شاشة العرض',
                'cleanliness' => 'النظافة',
                'air_conditioning' => 'التكييف',
                'lighting' => 'الإضاءة',
            ];
        }
        if ($placeType === 'lab') {
            return [
                'devices' => 'الأجهزة',
                'monitors' => 'الشاشات',
                'network' => 'الشبكة',
                'projector' => 'البروجيكتر',
                'cleanliness' => 'النظافة',
                'air_conditioning' => 'التكييف',
                'lighting' => 'الإضاءة',
            ];
        }
        return [
            'cleanliness' => 'النظافة',
            'air_conditioning' => 'التكييف',
            'lighting' => 'الإضاءة',
            'student_chairs' => 'طاولات وكراسي الطلاب',
            'projector' => 'البروجيكتر',
            'board' => 'السبورة',
            'projection_screen' => 'ستارة العرض',
            'teacher_computer' => 'حاسب المعلم',
        ];
    }

    public function printTour()
    {
        // طباعة الجولة شغل ميداني: تكفي صلاحية عرض الجولة نفسها
        // (المُنشئ يفحص عرض المعامل/القاعات، وguardTour وvisibleItems
        // يطبقان النطاق والعزل)، وتصدير Excel يبقى بصلاحية التصدير.
        $tour = $this->guardTour((int)($_GET['id'] ?? 0));
        if (!$tour) {
            return;
        }
        $items = $this->visibleItems($this->tourModel->getItems((int)$tour->id), $tour);
        $classroomGroups = [];
        $labPlaces = [];
        $warehousePlaces = [];
        $officePlaces = [];
        foreach ($this->groupPlaces($items) as $place) {
            if ($place['place_type'] === 'classroom') {
                $building = trim((string)$place['building']) !== ''
                    ? (string)$place['building']
                    : (trim((string)$tour->building) !== '' ? (string)$tour->building : 'بدون مبنى');
                $classroomGroups[$building][] = $place;
            } elseif ($place['place_type'] === 'warehouse') {
                $warehousePlaces[] = $place;
            } elseif ($place['place_type'] === 'office') {
                $officePlaces[] = $place;
            } elseif ($place['place_type'] === 'lab') {
                $labPlaces[] = $place;
            }
        }
        $this->view('inspections/print', [
            'tour' => $tour,
            'classroom_groups' => $classroomGroups,
            'lab_places' => $labPlaces,
            'warehouse_places' => $warehousePlaces,
            'office_places' => $officePlaces,
            'day' => $this->arabicDay((string)$tour->tour_date),
            'time' => $this->tourTime($tour),
            'status_word' => fn(string $key, string $status): string => $this->statusWord($key, $status),
            'item_labels' => [
                'classroom' => $this->excelItemLabels('classroom'),
                'lab' => $this->excelItemLabels('lab'),
                'warehouse' => $this->excelItemLabels('warehouse'),
                'office' => $this->excelItemLabels('office'),
            ],
        ]);
    }

    /** أوراق Excel بصيغة ملف الجولة: ورقة لكل مبنى قاعات، وورقة للمعامل */
    private function excelSheets($tour, array $items): array
    {
        $metaRows = function (string $building) use ($tour): array {
            return [
                ['الجولة الميدانية لمشرف الوسائل التعليمية'],
                ['اسم المشرف', (string)$tour->supervisor_name],
                ['المقر', (string)$tour->campus],
                ['المبنى', $building],
                ['اليوم', $this->arabicDay((string)$tour->tour_date)],
                ['التاريخ', (string)$tour->tour_date],
                ['الوقت', $this->tourTime($tour)],
                [],
            ];
        };
        $approvalRows = [
            [],
            ['اعتماد المنسق', trim((string)$tour->coordinator_name)
                . (!empty($tour->coordinator_approved) ? ' (معتمد)' : '')],
            ['اعتماد رئيس القسم', ''],
        ];
        $placeRow = function (array $place, array $labels): array {
            $byKey = [];
            $notes = [];
            foreach ($place['items'] as $item) {
                $byKey[(string)$item->item_key] = $item;
                if (trim((string)($item->notes ?? '')) !== '') {
                    $notes[] = ($labels[(string)$item->item_key] ?? (string)$item->item_key)
                        . ': ' . trim((string)$item->notes);
                }
            }
            $name = (string)$place['place_name'];
            if ($place['place_type'] === 'classroom') {
                // رقم القاعة وحده عشان يقدر الملف يرجع يستورد بنفس الصيغة
                $digits = strtr($name, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
                                          '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
                if (preg_match('/^\s*(?:قاعة|قاعه)?\s*(\d+)\s*$/u', $digits, $m)) {
                    $name = (int)$m[1];
                }
            }
            $row = [$name];
            foreach (array_keys($labels) as $key) {
                $row[] = isset($byKey[$key])
                    ? $this->statusWord($key, (string)$byKey[$key]->status)
                    : '';
            }
            $row[] = implode('؛ ', $notes);
            return $row;
        };

        $sheets = [];
        $classroomGroups = [];
        $labPlaces = [];
        $woPlaces = ['warehouse' => [], 'office' => []];
        foreach ($this->groupPlaces($items) as $place) {
            if ($place['place_type'] === 'classroom') {
                $building = trim((string)$place['building']) !== ''
                    ? (string)$place['building']
                    : (trim((string)$tour->building) !== '' ? (string)$tour->building : (string)$tour->campus);
                $classroomGroups[$building][] = $place;
            } elseif (isset($woPlaces[$place['place_type']])) {
                $woPlaces[$place['place_type']][] = $place;
            } elseif ($place['place_type'] === 'lab') {
                $labPlaces[] = $place;
            }
        }
        foreach ($classroomGroups as $building => $places) {
            $labels = $this->excelItemLabels('classroom');
            $rows = $metaRows((string)$building);
            $rows[] = array_merge(['رقم القاعة'], array_values($labels), ['الملاحظات']);
            foreach ($places as $place) {
                $rows[] = $placeRow($place, $labels);
            }
            $sheets[] = [
                'name' => (string)$building,
                'rows' => array_merge($rows, $approvalRows),
                'widths' => [14, 14, 14, 14, 22, 14, 14, 14, 16, 40],
                'filter' => false,
                'header_row' => 9,
            ];
        }
        if ($labPlaces !== []) {
            $labels = $this->excelItemLabels('lab');
            $building = trim((string)$tour->building);
            $rows = $metaRows($building);
            $rows[] = array_merge(['اسم المعمل'], array_values($labels), ['الملاحظات']);
            foreach ($labPlaces as $place) {
                $rows[] = $placeRow($place, $labels);
            }
            $sheets[] = [
                'name' => $building !== '' ? 'المعامل - ' . $building : 'المعامل',
                'rows' => array_merge($rows, $approvalRows),
                'widths' => [26, 14, 14, 14, 14, 14, 14, 14, 40],
                'filter' => false,
                'header_row' => 9,
            ];
        }
        foreach (['warehouse' => 'المستودعات', 'office' => 'المكاتب'] as $woType => $woTitle) {
            if ($woPlaces[$woType] === []) {
                continue;
            }
            $labels = $this->excelItemLabels($woType);
            $building = trim((string)$tour->building);
            $rows = $metaRows($building);
            $rows[] = array_merge(['اسم المكان', 'المبنى'], array_values($labels), ['الملاحظات']);
            foreach ($woPlaces[$woType] as $place) {
                $row = $placeRow($place, $labels);
                array_splice($row, 1, 0, [(string)($place['building'] ?? '')]);
                $rows[] = $row;
            }
            $sheets[] = [
                'name' => $building !== '' ? $woTitle . ' - ' . $building : $woTitle,
                'rows' => array_merge($rows, $approvalRows),
                'widths' => array_merge([26, 16], array_fill(0, count($labels), 14), [40]),
                'filter' => false,
                'header_row' => 9,
            ];
        }
        if ($sheets === []) {
            $sheets[] = ['name' => 'الجولة', 'rows' => $metaRows((string)$tour->building), 'filter' => false, 'header_row' => 0];
        }
        return $sheets;
    }

    public function exportExcel()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'inspections/index');
        }
        $tour = $this->guardTour((int)($_GET['id'] ?? 0));
        if (!$tour) {
            return;
        }
        $items = $this->visibleItems($this->tourModel->getItems((int)$tour->id), $tour);
        $sheets = $this->excelSheets($tour, $items);

        $xlsx = ExcelExport::build($sheets, true);
        $this->log('export', (int)$tour->id, $this->tourTitle($tour),
            'صدّر جولة ميدانية ' . ($xlsx !== null ? 'Excel' : 'CSV') . ' بصيغة ملف الجولة');

        $fileBase = 'inspection_tour_' . (int)$tour->id . '_' . (string)$tour->tour_date;
        // CSV احتياطي بنفس شكل الأوراق: اسم الورقة ثم صفوفها
        ExcelExport::send($xlsx, $sheets, $fileBase);
    }
}
