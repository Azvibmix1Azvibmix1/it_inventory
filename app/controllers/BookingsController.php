<?php

foreach (['Booking', 'Classroom', 'Lab', 'ActionLog', 'User', 'Beneficiary'] as $bookingClass) {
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
                    $places['lab'][$campus][] = [
                        'type' => 'lab', 'id' => (int)$lab->id,
                        'name' => (string)$lab->name, 'campus' => $campus, 'building' => '',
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
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::visiblePlaces offices] ' . $e->getMessage());
        }
        return $this->placesCache = $places;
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
            'building'          => (string)$place['building'],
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

        $filters = [
            'campus'     => trim((string)($_GET['campus'] ?? '')),
            'place'      => trim((string)($_GET['place'] ?? '')),
            'date'       => $this->validDate((string)($_GET['date'] ?? '')),
            'status'     => trim((string)($_GET['status'] ?? '')),
            'mine'       => !empty($_GET['mine']) ? 1 : 0,
            'view'       => (($_GET['view'] ?? '') === 'list') ? 'list' : 'week',
        ];
        $placeType = '';
        $placeId = 0;
        if (preg_match('/^(lab|classroom|office):(\d+)$/', $filters['place'], $m)) {
            $placeType = $m[1];
            $placeId = (int)$m[2];
        }

        // نطاق الجلب: الأسبوع المعروض، أو يوم محدد، أو حجوزاتي الجاية
        $from = $weekStart;
        $to = $weekEnd;
        if ($filters['date'] !== '') {
            $from = $to = $filters['date'];
        } elseif ($filters['mine']) {
            $from = $today;
            $to = date('Y-m-d', strtotime('+60 days'));
        }
        $rows = $this->bookingModel->listBookings([
            'date_from'    => $from,
            'date_to'      => $to,
            'campus'       => $filters['campus'],
            'place_type'   => $placeType,
            'place_id'     => $placeId,
            'status'       => in_array($filters['status'], Booking::STATUSES, true)
                ? $filters['status'] : '',
            'mine_user_id' => $filters['mine'] ? $this->currentUserId() : 0,
        ]);
        $bookings = [];
        foreach ($rows as $booking) {
            if (!$this->bookingVisible($booking)) {
                continue;
            }
            $booking->can_manage = $this->canManage($booking);
            $booking->is_mine = $this->isMine($booking);
            $bookings[] = $booking;
        }

        $places = $this->visiblePlaces();
        $campuses = [];
        foreach ($places as $byCampus) {
            foreach (array_keys($byCampus) as $campus) {
                if ($campus !== '') {
                    $campuses[$campus] = true;
                }
            }
        }
        $campuses = array_keys($campuses);
        sort($campuses);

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
            'can_create_lab'       => $this->canCreateType('lab'),
            'can_create_classroom' => $this->canCreateType('classroom'),
            'can_create_office'    => $this->canCreateType('office'),
            'booked_for'      => $this->bookedForOptions(),
            'editing'         => $editing,
            'current_user_name' => $this->currentUserName(),
        ]);
    }

    public function create()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        [$data, $errorKey] = $this->readBookingInput();
        if ($errorKey !== '') {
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
        $result = $this->bookingModel->createSeries($data, $dates);
        if (!$result['ok']) {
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
        $label = $data['title'] . ' — ' . $data['place_name'];
        $this->log('create', (int)($result['ids'][0] ?? 0), $label,
            $data['booking_date'] . ' ' . substr($data['start_time'], 0, 5)
            . '-' . substr($data['end_time'], 0, 5)
            . ($weeks > 1 ? ' × ' . $weeks : ''));
        flash('bookings_msg', $weeks > 1
            ? t('bookings_created_series', ['count' => $weeks])
            : t('bookings_created'), 'alert alert-success');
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
            flash('bookings_msg', t($errorKey), 'alert alert-danger');
            redirect(url('bookings/index', ['edit' => $id]));
            return;
        }
        $result = $this->bookingModel->update($id, $data);
        if (!$result['ok']) {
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
        $this->log('update', $id, $data['title'] . ' — ' . $data['place_name'],
            $data['booking_date'] . ' ' . substr($data['start_time'], 0, 5)
            . '-' . substr($data['end_time'], 0, 5) . ' (' . $data['status'] . ')');
        flash('bookings_msg', t('bookings_updated'), 'alert alert-success');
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
        if ((string)$booking->status !== 'cancelled' && $this->bookingModel->cancel($id)) {
            $this->log('delete', $id, $this->bookingTitle($booking),
                (string)$booking->booking_date . ' ' . substr((string)$booking->start_time, 0, 5)
                . '-' . substr((string)$booking->end_time, 0, 5));
            flash('bookings_msg', t('bookings_cancelled'), 'alert alert-success');
        }
        redirect(url('bookings/index', ['week' => (string)$booking->booking_date]));
    }
}
