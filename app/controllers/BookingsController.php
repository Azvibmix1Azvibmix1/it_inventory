<?php

foreach (['Booking', 'Classroom', 'Lab', 'ActionLog', 'User', 'Beneficiary', 'BookingMaintenance', 'QrReporter', 'Setting', 'RolePermission'] as $bookingClass) {
    if (!class_exists($bookingClass) && defined('APPROOT')
        && is_file(APPROOT . '/models/' . $bookingClass . '.php')) {
        require_once APPROOT . '/models/' . $bookingClass . '.php';
    }
}

/**
 * حجز المعامل والقاعات بالساعة (المستودعات والمكاتب ما تنحجز).
 * العرض بصلاحية عرض النوع، والإنشاء/الإدارة بصلاحية تعديل النوع نفسه:
 * مسؤول المعامل يشوف ويحجز المعامل بس، ومسؤول القاعات القاعات بس.
 * حجوزات مكاتب قديمة تبقى ظاهرة لأصحابها/المختصين للإلغاء والسجل،
 * وتعديلها لا يُحفظ إلا بنقلها إلى معمل أو قاعة.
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
    private array $legacyOfficePlacesCache = [];

    public function __construct()
    {
        if (function_exists('requireLogin')) {
            requireLogin();
        }
        $this->bookingModel = new Booking();
        // عرض المكاتب وحده يكفي لدخول مباشر لرؤية/إلغاء طلب مكتب
        // قديم، وصاحب طلب مكتب قديم يدخل لطلبه حتى لو ما عنده
        // عرض أي نوع أصلاً؛ والدخول لا يفتح إنشاءً ولا منتقي مكاتب،
        // والقائمة نفسها لا تعرض له إلا طلبه (bookingVisible)
        if (!$this->canViewType('lab') && !$this->canViewType('classroom')
            && !$this->canViewType('office')
            && !$this->bookingModel->hasLegacyOfficeBookingForUser(
                $this->currentUserId())
            && !$this->bookingModel->hasPendingDirectApprovalForUser(
                $this->currentUserId())) {
            flash('access_denied', t('bookings_no_permission'), 'alert alert-danger');
            redirect(url('dashboard/index'));
        }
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

    // ---------- سجل تعديلات الحجز ----------

    /**
     * تسجيل حدث في سجل الحجز نفسه (قبل/بعد للحقول الظاهرة فقط)،
     * إضافة إلى سجل الإجراءات العام. التعديل الذي لا يغيّر أي حقل
     * ظاهر (تغيير الملاحظات أو الغرض فقط مثلاً) لا ينشئ حدثاً،
     * حتى لا يظهر في السجل حدث بلا تغييرات ولا تتسرب الملاحظات.
     */
    private function recordBookingHistory(
        int $bookingId,
        $before,
        $after,
        string $eventHint = '',
        string $reason = ''
    ): void {
        if ($bookingId <= 0) {
            return;
        }
        $beforeSnap = $before !== null
            ? Booking::historySnapshot($before) : null;
        $afterSnap = $after !== null
            ? Booking::historySnapshot($after) : null;
        if ($beforeSnap !== null && $afterSnap !== null
            && $beforeSnap === $afterSnap && trim($reason) === '') {
            return;
        }
        $event = $eventHint;
        if (!in_array($event, Booking::HISTORY_EVENTS, true)) {
            $event = 'edited';
            if ($beforeSnap !== null && $afterSnap !== null) {
                if ($beforeSnap['status'] === 'pending'
                    && ($beforeSnap['approval_stage'] ?? '') === 'direct_manager'
                    && $afterSnap['status'] === 'pending'
                    && ($afterSnap['approval_stage'] ?? '') === 'section') {
                    $event = 'direct_approved';
                } elseif ($beforeSnap['status'] === 'pending'
                    && ($beforeSnap['approval_stage'] ?? '') === 'direct_manager'
                    && $afterSnap['status'] === 'rejected') {
                    $event = 'direct_rejected';
                } elseif ($beforeSnap['status'] === 'pending'
                    && $afterSnap['status'] === 'confirmed') {
                    $event = 'approved';
                } elseif ($beforeSnap['status'] === 'pending'
                    && $afterSnap['status'] === 'rejected') {
                    $event = 'rejected';
                } elseif ($beforeSnap['status'] !== 'pending'
                    && $afterSnap['status'] === 'pending') {
                    $event = 'approval_requested';
                } elseif ($beforeSnap['status'] !== 'cancelled'
                    && $afterSnap['status'] === 'cancelled') {
                    $event = 'cancelled';
                } elseif ($beforeSnap['status'] === 'cancelled'
                    && $afterSnap['status'] !== 'cancelled') {
                    $event = 'reconfirmed';
                } elseif ($beforeSnap['place_type'] !== $afterSnap['place_type']
                    || $beforeSnap['place_name'] !== $afterSnap['place_name']
                    || $beforeSnap['campus'] !== $afterSnap['campus']
                    || $beforeSnap['building'] !== $afterSnap['building']
                    || $beforeSnap['booking_date'] !== $afterSnap['booking_date']
                    || $beforeSnap['start_time'] !== $afterSnap['start_time']
                    || $beforeSnap['end_time'] !== $afterSnap['end_time']) {
                    $event = 'moved';
                }
            }
        }
        $this->bookingModel->recordHistory(
            $bookingId,
            $event,
            $this->currentUserId(),
            $this->currentUserName(),
            $beforeSnap,
            $afterSnap,
            null,
            null,
            trim($reason) !== '' ? trim($reason) : null
        );
    }

    /** اسم مستخدم بمعرّفه لعرض من أنشأ حجزاً قديماً، أو سلسلة فارغة. */
    private function userNameById(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }
        if ($userId === $this->currentUserId()) {
            return $this->currentUserName();
        }
        try {
            $user = class_exists('User')
                ? (new User())->getUserById($userId) : null;
            if ($user) {
                foreach (['name', 'full_name', 'username'] as $field) {
                    if (trim((string)($user->$field ?? '')) !== '') {
                        return trim((string)$user->$field);
                    }
                }
            }
        } catch (Throwable $e) {
        }
        return '';
    }

    /** وصف مكان من لقطة سجل: النوع والاسم والمقر والمبنى. */
    private function historyPlaceText(array $snap): string
    {
        $typeLabel = t(match ((string)($snap['place_type'] ?? '')) {
            'lab' => 'bookings_type_lab',
            'office' => 'bookings_type_office',
            default => 'bookings_type_classroom',
        });
        $parts = [$typeLabel];
        foreach (['place_name', 'campus', 'building'] as $field) {
            $value = trim((string)($snap[$field] ?? ''));
            if ($value !== '' && !in_array($value, $parts, true)) {
                $parts[] = $value;
            }
        }
        return implode(' · ', $parts);
    }

    /**
     * تغييرات حدث واحد بصيغة عرض جاهزة: [{label, text}].
     * حدث الإنشاء يعرض قيمه الأولية، وبقية الأحداث تعرض قبل/بعد
     * للحقول المتغيرة فقط. الملاحظات والغرض لا يوجدان في اللقطات.
     */
    private function historyChanges($row): array
    {
        $decode = function ($json): ?array {
            if (!is_string($json) || trim($json) === '') {
                return null;
            }
            $data = json_decode($json, true);
            return is_array($data) ? Booking::historySnapshot($data) : null;
        };
        $before = $decode($row->before_data ?? null);
        $after = $decode($row->after_data ?? null);
        if ($after === null) {
            return [];
        }
        $empty = t('bookings_history_empty_value');
        $value = fn(string $v): string => $v !== '' ? $v : $empty;
        $fields = [
            'title' => [
                t('bookings_booking_title'),
                fn(array $snap): string => $value((string)$snap['title']),
            ],
            'place' => [
                t('bookings_place'),
                fn(array $snap): string => $this->historyPlaceText($snap),
            ],
            'booking_date' => [
                t('bookings_date'),
                fn(array $snap): string => $value((string)$snap['booking_date']),
            ],
            'time' => [
                t('bookings_time'),
                fn(array $snap): string => $value(
                    trim($snap['start_time'] . '–' . $snap['end_time'], '–')),
            ],
            'status' => [
                t('bookings_status'),
                fn(array $snap): string => t(match ($snap['status']) {
                    'pending' => 'bookings_status_pending',
                    'rejected' => 'bookings_status_rejected',
                    'cancelled' => 'bookings_status_cancelled',
                    default => 'bookings_status_confirmed',
                }),
            ],
            'approval_stage' => [
                t('bookings_history_approval_stage'),
                fn(array $snap): string => ($snap['approval_stage'] ?? '') === 'direct_manager'
                    ? t('bookings_approval_stage_direct')
                    : (($snap['approval_stage'] ?? '') === 'section'
                        ? t('bookings_approval_stage_section') : $empty),
            ],
            'booked_by_name' => [
                t('bookings_booker'),
                fn(array $snap): string => $value((string)$snap['booked_by_name']),
            ],
        ];
        $changes = [];
        foreach ($fields as $key => [$label, $format]) {
            $afterText = $format($after);
            if ($before === null) {
                $changes[] = [
                    'key' => $key, 'label' => $label, 'text' => $afterText,
                ];
                continue;
            }
            $beforeText = $format($before);
            if ($beforeText === $afterText) {
                continue;
            }
            $changes[] = [
                'key' => $key,
                'label' => $label,
                'text' => t('bookings_history_change', [
                    'before' => $beforeText,
                    'after' => $afterText,
                ]),
            ];
        }
        return $changes;
    }

    /**
     * سجل تعديلات حجز واحد بصيغة JSON لنافذة العرض.
     * الرؤية نفس رؤية الحجز في القائمة: صلاحية عرض النوع ونطاق
     * المواقع، والمحاضر لحجوزاته فقط. الاستجابة لا تحمل الملاحظات
     * أو الغرض في أي حدث، قديماً كان أو جديداً. سبب القرار واسم
     * صاحب القرار ونصوص السجل القديمة للحقول الخاصة المستحقين
     * فقط (canSeeBookingPrivate) كما في البطاقة والتصدير.
     */
    public function history(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $booking = $id > 0 ? $this->bookingModel->getById($id) : null;
        if (!$booking || !$this->bookingVisible($booking)) {
            $this->availabilityJson([
                'ok' => false,
                'message' => t('bookings_not_found'),
            ], 403);
        }
        $entitled = $this->canSeeBookingPrivate($booking);
        $this->bookingModel->backfillHistory(
            $booking, $this->userNameById((int)($booking->created_by ?? 0)));
        $events = [];
        foreach ($this->bookingModel->historyForBooking($id) as $row) {
            $eventType = in_array((string)$row->event_type,
                Booking::HISTORY_EVENTS, true)
                ? (string)$row->event_type : 'edited';
            $actor = trim((string)($row->actor_name ?? ''));
            if ($actor === '') {
                $actor = $this->userNameById((int)($row->actor_user_id ?? 0));
            }
            if (!$entitled
                && in_array($eventType, ['approved', 'rejected', 'direct_approved', 'direct_rejected'], true)) {
                $actor = '';
            }
            $when = strtotime((string)($row->created_at ?? ''));
            $legacyNote = $entitled
                ? trim((string)($row->legacy_note ?? '')) : '';
            $events[] = [
                'event_type' => $eventType,
                'label' => t('bookings_history_event_' . $eventType),
                'meta' => t('bookings_history_actor_time', [
                    'actor' => $actor !== ''
                        ? $actor : t('bookings_history_actor_unknown'),
                    'datetime' => $when !== false
                        ? date('Y-m-d H:i', $when) : '',
                ]),
                'changes' => $this->historyChanges($row),
                'legacy_note' => $legacyNote !== ''
                    ? t(in_array($eventType, ['approved', 'rejected', 'direct_approved', 'direct_rejected'], true)
                        ? 'bookings_history_approval_reason'
                        : 'bookings_history_legacy_note',
                        ['reason' => $legacyNote, 'note' => $legacyNote])
                    : '',
            ];
        }
        $this->availabilityJson([
            'ok' => true,
            'title' => $this->bookingTitle($booking),
            'place' => $this->placeLabel($booking),
            'events' => $events,
        ]);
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

    /** إنشاء حجز: معمل/قاعة فقط، بتعديل النوع أو محاضر عنده عرضه (لنفسه بس) */
    private function canCreateType(string $placeType): bool
    {
        return Booking::isBookableType($placeType)
            && ($this->canEditType($placeType)
                || ($this->isLecturer() && $this->canViewType($placeType)));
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

    /**
     * صاحب الطلب فعلياً: المحجوز له، وإلا المنشئ. الاعتماد الذاتي
     * يُقاس به لا بالمنشئ، فالمدير الذي أنشأ طلباً لمرؤوسه يقدر
     * يقرر بعد تعديل المرؤوس الجوهري ولا يعلق الطلب بلا قرار.
     */
    private function bookingSubjectId($booking): int
    {
        $subjectId = (int)($booking->booked_by_user_id ?? 0);
        return $subjectId > 0 ? $subjectId : (int)($booking->created_by ?? 0);
    }

    private function isBookingSubject($booking): bool
    {
        $uid = $this->currentUserId();
        return $uid > 0 && $this->bookingSubjectId($booking) === $uid;
    }

    /** إدارة الحجز: صاحبه أو المدير، بصلاحية تعديل نوعه أو محاضر صاحبه */
    private function canManage($booking): bool
    {
        // صاحب طلب مكتب قديم يدير طلبه (إلغاء، أو تعديل/نقل إلى
        // معمل أو قاعة) حتى لو ما عنده صلاحية مكاتب أصلاً، مثل
        // محاضر حُجز له مكتب قبل إزالة المكاتب من الطلبات
        if ((string)$booking->place_type === 'office'
            && $this->isMine($booking)) {
            return true;
        }
        if ($this->isLecturer()) {
            return $this->isMine($booking) && $this->canViewType((string)$booking->place_type);
        }
        return $this->canEditType((string)$booking->place_type)
            && ($this->isMine($booking) || $this->isManagerOrSuper());
    }

    // ---------- موافقة الحجوزات ----------

    private ?array $approvalRulesCache = null;

    /** قواعد الموافقة من الإعدادات، بقيم افتراضية آمنة عند غيابها. */
    private function approvalRules(): array
    {
        if ($this->approvalRulesCache !== null) {
            return $this->approvalRulesCache;
        }
        $get = function (string $key, string $default): string {
            try {
                if (class_exists('Setting')) {
                    $value = (new Setting())->get($key, $default);
                    return $value === null ? $default : (string)$value;
                }
            } catch (Throwable $e) {
            }
            return $default;
        };
        $types = [];
        foreach (explode(',', $get('booking_approval_place_types', '')) as $type) {
            $type = mb_strtolower(trim($type));
            if (in_array($type, Booking::BOOKABLE_TYPES, true)) {
                $types[$type] = $type;
            }
        }
        return $this->approvalRulesCache = [
            'enabled' => $get('booking_approval_enabled', '1') === '1',
            'lecturer' => $get('booking_approval_lecturer', '1') === '1',
            'weekend' => $get('booking_approval_weekend', '1') === '1',
            'evening' => $get('booking_approval_evening', '1') === '1',
            'evening_hour' => max(0, min(23,
                (int)$get('booking_approval_evening_hour', '17'))),
            'place_types' => array_values($types),
        ];
    }

    private function normalizedRoleValue($role): string
    {
        $role = mb_strtolower(trim((string)$role));
        return match ($role) {
            'super_admin', 'super-admin', 'admin' => 'superadmin',
            default => $role,
        };
    }

    private function currentRoleValue(): string
    {
        $role = function_exists('normalizedUserRole')
            ? normalizedUserRole()
            : (function_exists('currentRole')
                ? currentRole() : ($_SESSION['user_role'] ?? ''));
        return $this->normalizedRoleValue($role);
    }

    private function isSuperAdminUser(): bool
    {
        return (function_exists('isSuperAdmin') && isSuperAdmin())
            || $this->currentRoleValue() === 'superadmin';
    }

    private function sectionManagerRoleForType(string $placeType): string
    {
        return match ($placeType) {
            'lab' => 'labs_manager',
            'office' => 'warehouses_offices_manager',
            default => 'classrooms_manager',
        };
    }

    /** هل الدور مسؤول قرار لهذا النوع (مدير/مشرف/مسؤول القسم)؟ */
    private function roleCanApproveType(string $role, string $placeType): bool
    {
        $role = $this->normalizedRoleValue($role);
        return in_array($role, ['manager', 'superadmin'], true)
            || $role === $this->sectionManagerRoleForType($placeType);
    }

    /** صلاحية اعتماد طلبات الاستخدام الصريحة لمستخدم بعينه. */
    private function userHasBookingApprove(int $userId, string $role): bool
    {
        if ($this->normalizedRoleValue($role) === 'superadmin') {
            return true;
        }
        if ($userId === $this->currentUserId()) {
            return function_exists('can') && can('bookings.approve');
        }
        try {
            return class_exists('RolePermission')
                && (new RolePermission())->userCan(
                    $userId, $this->normalizedRoleValue($role), 'bookings.approve');
        } catch (Throwable $e) {
            return false;
        }
    }

    private function currentCanApproveType(string $placeType): bool
    {
        return !$this->isLecturer()
            && $this->roleCanApproveType($this->currentRoleValue(), $placeType)
            && $this->canEditType($placeType)
            && (function_exists('can') && can('bookings.approve'));
    }

    private function userRoleById(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }
        if ($userId === $this->currentUserId()) {
            return $this->currentRoleValue();
        }
        try {
            $user = class_exists('User')
                ? (new User())->getUserById($userId) : null;
            return $user ? $this->normalizedRoleValue($user->role ?? '') : '';
        } catch (Throwable $e) {
            return '';
        }
    }

    /**
     * هل يطابق الحجز قاعدة موافقة؟ المحاضر منشئاً أو محجوزاً له،
     * أو جمعة/سبت، أو بداية مسائية، أو نوع مكان مضبوط دائماً.
     * مسؤول القرار لهذا النوع معفى من قواعد الوقت والنوع، لكن
     * حجزاً لمحاضر يبقى معلّقاً إذا أنشأه غير مسؤول القرار.
     */
    private function approvalRequired(array $data, string $date): bool
    {
        $rules = $this->approvalRules();
        if (!$rules['enabled']) {
            return false;
        }
        $type = (string)($data['place_type'] ?? '');
        $creatorId = (int)($data['created_by'] ?? $this->currentUserId());
        $bookedById = (int)($data['booked_by_user_id'] ?? 0);
        $creatorIsLecturer = $creatorId === $this->currentUserId()
            ? $this->isLecturer()
            : $this->userRoleById($creatorId) === 'lecturer';
        $bookedForLecturer = $bookedById > 0
            && $this->userRoleById($bookedById) === 'lecturer';
        if ($rules['lecturer'] && ($creatorIsLecturer || $bookedForLecturer)) {
            // مسؤول القرار نفسه إذا حجز لمحاضر فقد اعتمد ضمناً،
            // إلا إذا كان هو المحاضر المحجوز له فلا اعتماد ذاتي.
            if ($this->currentCanApproveType($type)
                && !($bookedForLecturer
                    && $bookedById === $this->currentUserId())) {
                return false;
            }
            return true;
        }
        if ($this->currentCanApproveType($type)) {
            return false;
        }
        if (in_array($type, $rules['place_types'], true)) {
            return true;
        }
        $day = (int)date('w', strtotime($date));
        if ($rules['weekend'] && in_array($day, [5, 6], true)) {
            return true;
        }
        $startHour = (int)substr((string)($data['start_time'] ?? '00:00'), 0, 2);
        return $rules['evening'] && $startHour >= $rules['evening_hour'];
    }

    /**
     * مسؤول قرار يعدّل حجز غيره المعلّق دون أن يكون صاحبه أو
     * المدير/المشرف (canManage): تعديله لا يعتمد ولا يلغي،
     * فالاعتماد والرفض من مسار القرار وحده وبسببه الإلزامي.
     */
    private function isApproverOnlyEditor($booking): bool
    {
        return $booking && $this->canApproveBooking($booking)
            && !$this->canManage($booking);
    }

    /**
     * تطبيق قواعد الموافقة على بيانات قبل الحفظ. الحالة المرسلة من
     * النموذج لا تعتمد حجزاً أبداً، والبقية يقررها الخادم:
     * - المعلّق يبقى معلّقاً عند أي تعديل (صاحبه أو مسؤول القرار
     *   أو المدير)، فلا اعتماد ذاتياً ولا اعتماداً ضمنياً بالتعديل؛
     *   الاستثناء المشرف العام صاحب الحجز، إذ يجوز له القرار أصلاً.
     * - المؤكد يبقى مؤكداً عند تعديل غير جوهري (عنوان/غرض/ملاحظات)
     *   ولو طابق قاعدة موافقة، فلا ينزل معلّقاً بلا تغيير حقيقي.
     * - التعديل الجوهري وحده يعيد تقييم القواعد، وختم قرار سابق
     *   لا يبقى ملتصقاً بموعد جديد لا يطابق قاعدة.
     * - الإلغاء من النموذج لصاحب الحجز والمدير/المشرف كما كان،
     *   ومسؤول القرار وحده لا يلغي حجز غيره المعلّق من التعديل.
     */
    /** مستخدم بمعرّفه أو null، دون كسر مسار الحجز عند خطأ قراءة. */
    private function userRowById(int $userId)
    {
        if ($userId <= 0 || !class_exists('User')) {
            return null;
        }
        try {
            return (new User())->getUserById($userId) ?: null;
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * المدير المباشر لصاحب الطلب: المحجوز له أولاً، وإلا المنشئ.
     * المدير غير النشط أو المحاضر أو المدير الذاتي يُتجاوز. إذا
     * أنشأ المدير الطلب لمرؤوسه فموافقته ضمنية.
     */
    private function directManagerForBookingData(array $data): ?array
    {
        $subjectId = (int)($data['booked_by_user_id'] ?? 0);
        if ($subjectId <= 0) {
            $subjectId = (int)($data['created_by'] ?? $this->currentUserId());
        }
        if ($subjectId <= 0) {
            return null;
        }
        $subject = $this->userRowById($subjectId);
        $managerId = (int)($subject->manager_id ?? 0);
        if (!$subject || $managerId <= 0 || $managerId === $subjectId) {
            return null;
        }
        $manager = $this->userRowById($managerId);
        if (!$manager || (int)($manager->is_active ?? 1) !== 1
            || $this->normalizedRoleValue($manager->role ?? '') === 'lecturer'
            || !$this->userHasBookingApprove(
                $managerId, (string)($manager->role ?? ''))) {
            // بلا صلاحية اعتماد صريحة تُتجاوز مرحلته ولا يعلق الطلب
            return null;
        }
        $name = trim((string)($manager->name ?? $manager->username ?? ''));
        return [
            'id' => $managerId,
            'name' => $name,
            'subject_id' => $subjectId,
            'implicit' => $managerId === $this->currentUserId(),
        ];
    }

    private function clearDirectApprovalDecision(array &$data): void
    {
        $data['direct_approval_by'] = 0;
        $data['direct_approval_by_name'] = '';
        $data['direct_approval_at'] = '';
        $data['direct_approval_reason'] = '';
    }

    private function stampDirectApproval(array &$data, ?array $manager): void
    {
        if ($manager === null) {
            return;
        }
        $data['direct_manager_id'] = (int)$manager['id'];
        $data['direct_manager_name'] = (string)$manager['name'];
        $data['direct_approval_by'] = $this->currentUserId();
        $data['direct_approval_by_name'] = $this->currentUserName();
        $data['direct_approval_at'] = date('Y-m-d H:i:s');
        $data['direct_approval_reason'] = '';
    }

    /**
     * تطبيق موافقة على مرحلتين قبل الحفظ:
     * 1) المدير المباشر لصاحب الطلب إن وجد.
     * 2) مسؤول القسم إن طابق الطلب قاعدة موافقة قائمة.
     * المعلّق يبقى معلّقاً عند التعديل، والتعديل الجوهري يعيد
     * الطلب إلى مرحلة المدير المباشر ويمسح القرارات السابقة.
     * لا اعتماد ذاتياً إلا للمشرف العام كما كان.
     */
    private function applyApprovalStatus(
        array $data,
        $existing = null,
        bool $materialChange = true
    ): array {
        $requested = Booking::normalizeStatus((string)($data['status'] ?? 'confirmed'));
        $data['approval_reason'] = trim((string)($existing->approval_reason ?? ''));
        $data['approval_by'] = (int)($existing->approval_by ?? 0);
        $data['approval_by_name'] = trim((string)($existing->approval_by_name ?? ''));
        $data['approval_at'] = trim((string)($existing->approval_at ?? ''));
        $data['approval_requested_at'] = trim((string)($existing->approval_requested_at ?? ''));
        $data['approval_stage'] = Booking::normalizeApprovalStage(
            $existing->approval_stage ?? '', (string)($existing->status ?? ''));
        $data['direct_manager_id'] = (int)($existing->direct_manager_id ?? 0);
        $data['direct_manager_name'] = trim((string)($existing->direct_manager_name ?? ''));
        $data['direct_approval_by'] = (int)($existing->direct_approval_by ?? 0);
        $data['direct_approval_by_name'] = trim((string)($existing->direct_approval_by_name ?? ''));
        $data['direct_approval_at'] = trim((string)($existing->direct_approval_at ?? ''));
        $data['direct_approval_reason'] = trim((string)($existing->direct_approval_reason ?? ''));
        $data['section_approval_required'] = !empty($existing->section_approval_required) ? 1 : 0;
        $existingStatus = (string)($existing->status ?? '');
        $existingStage = $data['approval_stage'];

        if ($requested === 'cancelled'
            && !($existing && $existingStatus === 'pending'
                && $this->isApproverOnlyEditor($existing))) {
            $data['status'] = 'cancelled';
            $data['approval_stage'] = '';
            return $data;
        }

        $superAdminMine = $existing && $this->isMine($existing)
            && $this->isSuperAdminUser();
        if ($existing && $existingStatus === 'pending' && !$superAdminMine) {
            if (!$materialChange) {
                $data['status'] = 'pending';
                if ($data['approval_requested_at'] === '') {
                    $data['approval_requested_at'] = date('Y-m-d H:i:s');
                }
                return $data;
            }
            $manager = $this->approvalRules()['enabled']
                ? $this->directManagerForBookingData($data) : null;
            $sectionRequired = $this->approvalRequired(
                $data, substr((string)$data['booking_date'], 0, 10));
            // مسؤول قرار يعدّل جوهرياً لا يلغي مرحلة القسم ضمنياً،
            // والطلب الذي وصل مرحلة القسم لا يفقدها بالتعديل.
            if ($existingStage === 'section'
                || $this->isApproverOnlyEditor($existing)
                || ($manager !== null && !empty($manager['implicit']))) {
                $sectionRequired = $sectionRequired
                    || !empty($existing->section_approval_required)
                    || $existingStage === 'section';
            }
            $data['section_approval_required'] = $sectionRequired ? 1 : 0;
            $data['approval_reason'] = '';
            $data['approval_by'] = 0;
            $data['approval_by_name'] = '';
            $data['approval_at'] = '';
            $data['approval_requested_at'] = date('Y-m-d H:i:s');
            if ($manager !== null) {
                $data['direct_manager_id'] = (int)$manager['id'];
                $data['direct_manager_name'] = (string)$manager['name'];
                if (!empty($manager['implicit']) && $this->canManage($existing)) {
                    $this->stampDirectApproval($data, $manager);
                    $data['status'] = $sectionRequired ? 'pending' : 'confirmed';
                    $data['approval_stage'] = $sectionRequired ? 'section' : '';
                    if (!$sectionRequired) {
                        $data['approval_by'] = $this->currentUserId();
                        $data['approval_by_name'] = $this->currentUserName();
                        $data['approval_at'] = date('Y-m-d H:i:s');
                    }
                } else {
                    $this->clearDirectApprovalDecision($data);
                    $data['status'] = 'pending';
                    $data['approval_stage'] = 'direct_manager';
                }
            } else {
                $data['direct_manager_id'] = 0;
                $data['direct_manager_name'] = '';
                $this->clearDirectApprovalDecision($data);
                // صاحب الطلب لا يتجاوز موافقة قائمة بتعديل جوهري
                $data['section_approval_required'] = 1;
                $data['status'] = 'pending';
                $data['approval_stage'] = 'section';
            }
            return $data;
        }

        if ($existing && $existingStatus === 'confirmed' && !$materialChange) {
            $data['status'] = 'confirmed';
            $data['approval_stage'] = '';
            return $data;
        }

        $sectionRequired = $this->approvalRequired(
            $data, substr((string)$data['booking_date'], 0, 10));
        $manager = $this->approvalRules()['enabled'] && !$superAdminMine
            ? $this->directManagerForBookingData($data) : null;
        $data['section_approval_required'] = $sectionRequired ? 1 : 0;
        $data['approval_reason'] = '';
        $data['approval_by'] = 0;
        $data['approval_by_name'] = '';
        $data['approval_at'] = '';

        if ($manager !== null && empty($manager['implicit'])) {
            $data['direct_manager_id'] = (int)$manager['id'];
            $data['direct_manager_name'] = (string)$manager['name'];
            $this->clearDirectApprovalDecision($data);
            $data['status'] = 'pending';
            $data['approval_stage'] = 'direct_manager';
            $data['approval_requested_at'] = date('Y-m-d H:i:s');
            return $data;
        }

        if ($manager !== null && !empty($manager['implicit'])) {
            $this->stampDirectApproval($data, $manager);
        } elseif ($manager === null) {
            $data['direct_manager_id'] = 0;
            $data['direct_manager_name'] = '';
            $this->clearDirectApprovalDecision($data);
        }

        if ($sectionRequired) {
            $data['status'] = 'pending';
            $data['approval_stage'] = 'section';
            $data['approval_requested_at'] = date('Y-m-d H:i:s');
            return $data;
        }

        $data['status'] = 'confirmed';
        $data['approval_stage'] = '';
        $data['approval_requested_at'] = '';
        if ($manager !== null && !empty($manager['implicit'])) {
            $data['approval_by'] = $this->currentUserId();
            $data['approval_by_name'] = $this->currentUserName();
            $data['approval_at'] = date('Y-m-d H:i:s');
        } elseif ($existing
            && (($existingStatus === 'rejected'
                    && $this->currentCanApproveType((string)$data['place_type'])
                    && !$this->isMine($existing))
                || ($existingStatus === 'pending' && $superAdminMine))) {
            $data['approval_by'] = $this->currentUserId();
            $data['approval_by_name'] = $this->currentUserName();
            $data['approval_at'] = date('Y-m-d H:i:s');
        }
        return $data;
    }

    /** هل التعديل يغيّر ما بُني عليه طلب الموافقة؟ */
    private function approvalMaterialChange($before, array $data): bool
    {
        return (string)$before->place_type !== (string)$data['place_type']
            || (int)$before->place_id !== (int)$data['place_id']
            || substr((string)$before->booking_date, 0, 10)
                !== substr((string)$data['booking_date'], 0, 10)
            || substr((string)$before->start_time, 0, 5)
                !== substr((string)$data['start_time'], 0, 5)
            || substr((string)$before->end_time, 0, 5)
                !== substr((string)$data['end_time'], 0, 5)
            || (int)($before->booked_by_user_id ?? 0)
                !== (int)($data['booked_by_user_id'] ?? 0)
            || (int)($before->beneficiary_id ?? 0)
                !== (int)($data['beneficiary_id'] ?? 0)
            // الاسم الحرّ هو هوية المحجوز له عند غياب موظف/مستفيد؛
            // اسم الموظف/المستفيد مشتق من سجلّه فلا يُقارن وحده
            || ((int)($before->booked_by_user_id ?? 0) === 0
                && (int)($before->beneficiary_id ?? 0) === 0
                && (int)($data['booked_by_user_id'] ?? 0) === 0
                && (int)($data['beneficiary_id'] ?? 0) === 0
                && trim((string)($before->booked_by_name ?? ''))
                    !== trim((string)($data['booked_by_name'] ?? '')));
    }

    /** مرحلة الطلب المعلّق الحالية، والقديم بلا مرحلة = مسؤول القسم. */
    private function bookingApprovalStage($booking): string
    {
        return Booking::normalizeApprovalStage(
            $booking->approval_stage ?? '', (string)($booking->status ?? ''));
    }

    /** هل أنا المدير المباشر المسجل لطلب بمرحلته الأولى؟ */
    private function isDirectApprovalManager($booking): bool
    {
        if (!$booking || (string)($booking->status ?? '') !== 'pending'
            || $this->bookingApprovalStage($booking) !== 'direct_manager'
            || $this->isLecturer()) {
            return false;
        }
        $uid = $this->currentUserId();
        if ($uid <= 0 || (int)($booking->direct_manager_id ?? 0) !== $uid) {
            return false;
        }
        // تغيّر مدير صاحب الطلب بعد الإرسال: الطلب ينتقل لمديره
        // الجديد أو لمرحلة القسم عند حفظ التغيير، والمدير القديم
        // يفقد القرار هنا احتياطاً لأي سجل قديم لم يُنقل
        $subjectId = (int)($booking->booked_by_user_id ?? 0);
        if ($subjectId <= 0) {
            $subjectId = (int)($booking->created_by ?? 0);
        }
        $subject = $this->userRowById($subjectId);
        return $subject && (int)($subject->manager_id ?? 0) === $uid;
    }

    /**
     * قرار الموافقة بحسب المرحلة: المدير المباشر أولاً، ثم مسؤول
     * القسم. لا اعتماد ذاتياً إلا للمشرف العام، ولا قرار من مسؤول
     * القسم في مرحلة المدير المباشر.
     */
    private function canApproveBooking($booking): bool
    {
        if (!$booking || (string)($booking->status ?? '') !== 'pending'
            || $this->isLecturer()) {
            return false;
        }
        if ($this->bookingApprovalStage($booking) === 'direct_manager') {
            if ($this->isSuperAdminUser()) {
                return true;
            }
            return $this->isDirectApprovalManager($booking)
                && !$this->isBookingSubject($booking)
                && (function_exists('can') && can('bookings.approve'));
        }
        if (!$this->bookingVisible($booking)
            || !$this->currentCanApproveType((string)$booking->place_type)) {
            return false;
        }
        return $this->isSuperAdminUser() || !$this->isBookingSubject($booking);
    }

    /**
     * مستلمو طلب الموافقة بحسب المرحلة الحالية فقط: المدير
     * المباشر في الأولى، ومدير/مشرف ومسؤول قسم المكان في الثانية
     * بشرط صلاحية تعديل النوع ونطاق مواقع يشمل مكان الحجز.
     */
    private function approvalRecipientIds($booking): array
    {
        if ($this->bookingApprovalStage($booking) === 'direct_manager') {
            $managerId = (int)($booking->direct_manager_id ?? 0);
            if ($managerId <= 0
                || $managerId === $this->bookingSubjectId($booking)) {
                return [];
            }
            $manager = $this->userRowById($managerId);
            // مدير ما عاد مدير صاحب الطلب لا يُنبَّه بطلب لا يقدر يقرره
            $subject = $this->userRowById($this->bookingSubjectId($booking));
            if (!$subject || (int)($subject->manager_id ?? 0) !== $managerId) {
                return [];
            }
            return $manager && (int)($manager->is_active ?? 1) === 1
                && $this->normalizedRoleValue($manager->role ?? '') !== 'lecturer'
                && $this->userHasBookingApprove(
                    $managerId, (string)($manager->role ?? ''))
                ? [$managerId] : [];
        }
        $type = (string)$booking->place_type;
        $place = $type === 'office'
            ? $this->legacyOfficePlace((int)$booking->place_id)
            : $this->visiblePlace($type, (int)$booking->place_id);
        $locationId = (int)($place['location_id'] ?? 0);
        $ids = [];
        try {
            if (!class_exists('User')) {
                return [];
            }
            foreach ((new User())->getUsers() ?: [] as $user) {
                $uid = (int)($user->id ?? 0);
                $role = $this->normalizedRoleValue($user->role ?? '');
                if ($uid <= 0 || empty($user->is_active)
                    || !$this->roleCanApproveType($role, $type)
                    || $uid === $this->bookingSubjectId($booking)) {
                    continue;
                }
                if ($role !== 'superadmin' && class_exists('RolePermission')) {
                    $rp = new RolePermission();
                    if (!$rp->userCan($uid, $role,
                        $this->permForType($type, 'edit'))
                        || !$rp->userCan($uid, $role, 'bookings.approve')) {
                        continue;
                    }
                    $expanded = $rp->getExpandedLocationIdsForRole($role);
                    if ($expanded !== null
                        && ($locationId <= 0
                            || !in_array($locationId, array_map('intval', $expanded), true))) {
                        continue;
                    }
                }
                $ids[] = $uid;
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::approvalRecipientIds] ' . $e->getMessage());
        }
        return array_values(array_unique($ids));
    }

    /** متابعة انتقال موافقة بعد تعديل أو نقل: إشعار جديد أو إغلاق الطلب. */
    private function afterApprovalTransition($before, $after, bool $materialChange = true): void
    {
        if (!$after) {
            return;
        }
        if ((string)($after->status ?? '') === 'pending') {
            $stageChanged = $this->bookingApprovalStage($before)
                !== $this->bookingApprovalStage($after)
                || (int)($before->direct_manager_id ?? 0)
                    !== (int)($after->direct_manager_id ?? 0);
            if ((string)($before->status ?? '') !== 'pending'
                || $materialChange || $stageChanged) {
                $this->safeMaintenance(fn($m) => $m->resolveApprovalRequests((int)$after->id));
                $this->notifyApprovalRequested([$after]);
            }
            return;
        }
        $this->safeMaintenance(fn($m) => $m->resolveApprovalRequests((int)$after->id));
    }

    /** إشعار طلب موافقة واحد أو أكثر، بمعزل عن نجاح الحجز نفسه. */
    private function notifyApprovalRequested(array $bookings): void
    {
        foreach ($bookings as $booking) {
            if (!$booking || (string)($booking->status ?? '') !== 'pending') {
                continue;
            }
            $recipients = $this->approvalRecipientIds($booking);
            if ($recipients !== []) {
                $this->safeMaintenance(fn($m) => $m->notifyApprovalRequested(
                    $booking, $recipients, $this->currentUserId()));
            }
        }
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
     * الأماكن القابلة للحجز اللي يقدر المستخدم يشوفها، مجمعة بالمقر:
     * ['lab' => [campus => [place,...]], 'classroom' => [...]]
     * المكاتب ليست هنا أبداً: لا منتقي ولا فلتر ولا بدائل ولا تحليلات.
     * كل place: type/id/name/campus/building
     */
    private function visiblePlaces(): array
    {
        if ($this->placesCache !== null) {
            return $this->placesCache;
        }
        $places = ['lab' => [], 'classroom' => []];
        try {
            if ($this->canViewType('lab')) {
                $allowed = $this->labModel->allowedLocationIdsForCurrentUser();
                $labs = (array)$this->labModel->getAll('', '', $allowed);
                if (!class_exists('InspectionTour') && defined('APPROOT')
                    && is_file(APPROOT . '/models/InspectionTour.php')) {
                    require_once APPROOT . '/models/InspectionTour.php';
                }
                $tourReadiness = class_exists('InspectionTour')
                    ? (new InspectionTour())->latestTourReadiness('lab',
                        array_map(fn($l) => (int)$l->id, $labs))
                    : [];
                foreach ($labs as $lab) {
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
                        'location_id' => (int)($lab->location_id ?? 0),
                        'capacity' => (int)($lab->devices_total ?? 0),
                        'readiness' => isset($tourReadiness[(int)$lab->id])
                            ? (int)$tourReadiness[(int)$lab->id]['readiness']
                            : ((int)($lab->devices_total ?? 0) > 0 ? 100 : 0),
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
                        'location_id' => (int)($room->location_id ?? 0),
                        'capacity' => (int)($room->capacity ?? 0),
                        'readiness' => class_exists('Classroom') ? Classroom::roomReadiness($room) : 0,
                        'equipment' => [], 'open_tickets' => 0,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::visiblePlaces classrooms] ' . $e->getMessage());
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


    /** لقطة وقت تحرّر من حجز قبل تعديله أو إلغائه أو نقله. */
    private function freedSlot($booking): array
    {
        return [
            'place_type' => (string)($booking->place_type ?? ''),
            'place_id' => (int)($booking->place_id ?? 0),
            'booking_date' => substr((string)($booking->booking_date ?? ''), 0, 10),
            'start_time' => (string)($booking->start_time ?? ''),
            'end_time' => (string)($booking->end_time ?? ''),
        ];
    }

    /** ترقية قائمة الانتظار وإشعار من عُرض عليه الوقت، دون إيقاف العملية الأصلية. */
    private function processWaitlistOffers(array $freedSlots = []): void
    {
        $this->safeMaintenance(
            fn($m) => $m->processWaitlistOffers($freedSlots));
    }

    /** طلبات انتظار المستخدم الحالي فقط، مع بوابة تأكيد بحسب صلاحيته الحالية. */
    private function waitlistEntriesForView(): array
    {
        $entries = [];
        foreach ($this->bookingModel->waitlistForUser($this->currentUserId()) as $entry) {
            $entry->can_claim = (string)$entry->status === 'offered'
                && $this->canCreateType((string)$entry->place_type)
                && $this->visiblePlace((string)$entry->place_type, (int)$entry->place_id) !== null;
            $entries[] = $entry;
        }
        return $entries;
    }

    /**
     * كل الأماكن البديلة المرشحة: نفس النوع، مرئية لي، ما عليها
     * بلاغ مفتوح. الترتيب: نفس المبنى ثم المقر، سعة قريبة،
     * جاهزية، وتجهيزات مشابهة لمكان الحجز الأصلي.
     */
    private function candidatePlacesFor($booking): array
    {
        $type = (string)$booking->place_type;
        // بدائل حجز مكتب قديم معامل وقاعات فقط، ولا بديل مكتب أبداً
        $candidateTypes = $type === 'office'
            ? Booking::BOOKABLE_TYPES : [$type];
        $origin = $type === 'office'
            ? $this->legacyOfficePlace((int)$booking->place_id)
            : $this->visiblePlace($type, (int)$booking->place_id);
        $candidates = [];
        foreach ($candidateTypes as $candidateType) {
            if (!$this->canCreateType($candidateType)) {
                continue;
            }
            foreach ($this->visiblePlaces()[$candidateType] ?? [] as $campusPlaces) {
                foreach ($campusPlaces as $place) {
                    if (($candidateType === $type
                            && (int)$place['id'] === (int)$booking->place_id)
                        || (int)($place['open_tickets'] ?? 0) > 0) {
                        continue;
                    }
                    $place['score'] = $this->alternativeScore($booking, $origin, $place);
                    $candidates[] = $place;
                }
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
            fn($place) => !isset($busy[(string)$place['type'] . ':' . (int)$place['id']])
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
        $candidateTypes = array_values(array_unique(array_map(
            fn($place) => (string)$place['type'], $candidates)));
        foreach ($this->bookingModel->confirmedOnDates($dates) as $row) {
            if (!in_array((string)$row->place_type, $candidateTypes, true)) {
                continue;
            }
            $busyByPlaceDate[(string)$row->place_type . ':' . (int)$row->place_id
                . '|' . (string)$row->booking_date][] = [
                substr((string)$row->start_time, 0, 5),
                substr((string)$row->end_time, 0, 5),
            ];
        }
        $shown = [];
        foreach ($sameTimeAlternatives as $alt) {
            $shown[(string)$alt['type'] . ':' . (int)$alt['id'] . '|' . (string)$booking->booking_date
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
                    $key = (string)$place['type'] . ':' . (int)$place['id'] . '|' . $date . '|' . $start;
                    if (isset($shown[$key])) {
                        continue;
                    }
                    $startTs = strtotime($date . ' ' . $start);
                    if ($startTs <= time()) {
                        continue;
                    }
                    $conflict = false;
                    foreach ($busyByPlaceDate[(string)$place['type'] . ':' . (int)$place['id'] . '|' . $date] ?? [] as [$busyStart, $busyEnd]) {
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
            $placeKey = (string)$option['place']['type'] . ':' . (int)$option['place']['id'];
            if (($perPlace[$placeKey] ?? 0) >= 2) {
                continue;
            }
            $perPlace[$placeKey] = ($perPlace[$placeKey] ?? 0) + 1;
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
     * مكان حجز مكتب قديم للرؤية/الإلغاء/السجل فقط، إن كان ما يزال
     * مكتباً وداخل نطاق مواقع المستخدم. لا يدخل منتقي الحجز أبداً.
     */
    private function legacyOfficePlace(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        if (array_key_exists($id, $this->legacyOfficePlacesCache)) {
            return $this->legacyOfficePlacesCache[$id];
        }
        $place = null;
        try {
            $office = $this->roomModel->getById($id);
            if ($office
                && (string)($office->place_type ?? 'classroom') === 'office') {
                $allowed = $this->classroomAllowedLocs();
                $locationId = (int)($office->location_id ?? 0);
                if ($allowed === null || in_array($locationId, $allowed, true)) {
                    $place = [
                        'type' => 'office', 'id' => (int)$office->id,
                        'name' => (string)$office->name,
                        'campus' => trim((string)($office->campus ?? '')),
                        'building' => trim((string)($office->building ?? '')),
                        'location_id' => $locationId,
                        'capacity' => (int)($office->capacity ?? 0),
                        'readiness' => class_exists('Classroom')
                            ? Classroom::roomReadiness($office) : 0,
                        'equipment' => [], 'open_tickets' => 0,
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::legacyOfficePlace] ' . $e->getMessage());
        }
        return $this->legacyOfficePlacesCache[$id] = $place;
    }

    /**
     * رؤية الحجز: صلاحية عرض نوعه + مكانه داخل النطاق.
     * حجز مكتب قديم يبقى مرئياً بهذه القاعدة للإلغاء والسجل،
     * ولو انحذف المكان بعد الحجز فاللقطة لصاحبه والمدير بس.
     */
    private function bookingVisible($booking): bool
    {
        // المدير المباشر يرى الطلب بمرحلته الأولى فقط، ولو كان
        // المكان خارج نطاقه أو قسمه أو لا يملك عرض نوعه
        if ($this->isDirectApprovalManager($booking)) {
            return true;
        }
        $type = (string)$booking->place_type;
        // صاحب طلب مكتب قديم يشوف طلبه للإلغاء والسجل حتى لو ما
        // عنده عرض مكاتب (محاضر مثلاً حُجز له قبل الإزالة)،
        // وتنبيهاته وتذكيراته تربط بصفحة طلباته فلا تصل لفراغ
        if ($type === 'office' && $this->isMine($booking)) {
            return true;
        }
        if (!$this->canViewType($type)) {
            return false;
        }
        // المحاضر يشوف حجوزاته بس، مو جدول حجوزات غيره
        if ($this->isLecturer() && !$this->isMine($booking)) {
            return false;
        }
        if ($type === 'office'
            && $this->legacyOfficePlace((int)$booking->place_id) !== null) {
            return true;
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
                $exists = null; // تحوّل لمستودع/قاعة: ما عاد هو مكان الحجز القديم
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

    /** رسالة تعارضات مجمعة: أول ثلاثة بالاسم، ثم عدد الباقي. */
    private function conflictsMessage(array $conflicts): string
    {
        $messages = [];
        foreach (array_slice($conflicts, 0, 3) as $entry) {
            $conflict = is_array($entry) ? ($entry['conflict'] ?? null) : $entry;
            $date = is_array($entry)
                ? (string)($entry['date'] ?? ($conflict->booking_date ?? ''))
                : (string)($conflict->booking_date ?? '');
            if ($conflict) {
                $messages[] = $this->conflictMessage($conflict, $date);
            }
        }
        if (count($conflicts) > 3) {
            $messages[] = t('bookings_conflicts_more',
                ['count' => count($conflicts) - 3]);
        }
        return implode(' ', $messages);
    }

    /** إزاحة تاريخ بعدد أيام (سالب أو موجب) بصيغة Y-m-d. */
    private function shiftDate(string $date, int $days): string
    {
        $dt = new DateTimeImmutable($date . ' UTC');
        return $dt->modify(($days >= 0 ? '+' : '') . $days . ' days')
            ->format('Y-m-d');
    }

    /** الفرق بالأيام من تاريخ إلى آخر (موجب إذا كان الثاني لاحقاً). */
    private function dateDeltaDays(string $from, string $to): int
    {
        $a = new DateTimeImmutable($from . ' UTC');
        $b = new DateTimeImmutable($to . ' UTC');
        return (int)$a->diff($b)->format('%r%a');
    }

    /**
     * قراءة معاملات التكرار من POST أو GET بصيغة موحدة:
     * repeat_weekly، وrepeat_days مصفوفة أو سلسلة مفصولة بفواصل
     * (0 الأحد إلى 4 الخميس؛ الجمعة والسبت غير متاحين للتكرار حالياً)،
     * وrepeat_days_present=1 تعني أن النموذج
     * أرسل اختيار الأيام صراحة (حتى لو فارغاً)، وrepeat_end_mode
     * weeks|until، وrepeat_weeks من 2 إلى 16، وrepeat_until بصيغة Y-m-d.
     * غياب الأيام تماماً هو الصيغة القديمة: يوم تاريخ الحجز نفسه.
     */
    private function repeatParams(array $source): array
    {
        $scalar = fn(string $key): string => isset($source[$key])
            && is_scalar($source[$key]) ? trim((string)$source[$key]) : '';
        $explicitDays = array_key_exists('repeat_days', $source)
            || !empty($source['repeat_days_present']);
        $days = [];
        $daysInvalid = false;
        if (array_key_exists('repeat_days', $source)) {
            $values = is_array($source['repeat_days'])
                ? $source['repeat_days'] : [$source['repeat_days']];
            foreach ($values as $value) {
                if (!is_scalar($value)) {
                    $daysInvalid = true;
                    continue;
                }
                foreach (explode(',', (string)$value) as $token) {
                    $token = trim($token);
                    if ($token === '') {
                        continue;
                    }
                    if (!preg_match('/^[0-4]$/', $token)) {
                        $daysInvalid = true;
                        continue;
                    }
                    $days[(int)$token] = (int)$token;
                }
            }
            $days = array_values($days);
            sort($days);
        }
        $endMode = $scalar('repeat_end_mode');
        if (!in_array($endMode, ['weeks', 'until'], true)) {
            $endMode = 'weeks';
        }
        $weeksRaw = $scalar('repeat_weeks');
        return [
            'weekly' => !empty($source['repeat_weekly']),
            'days' => $days,
            'days_explicit' => $explicitDays,
            'days_invalid' => $daysInvalid,
            'end_mode' => $endMode,
            'weeks' => max(2, min(16, (int)($weeksRaw !== '' ? $weeksRaw : 4))),
            'until' => $scalar('repeat_until'),
        ];
    }

    /**
     * تواريخ حجوزات التكرار: من تاريخ الحجز فصاعداً، بالأيام المختارة،
     * ضمن أسابيع×7 يوماً أو حتى repeat_until بحد أقصى تاريخ البدء+111
     * يوماً. الناتج من حجزين إلى 112 حجزاً. يرجع [dates, errorKey].
     */
    private function repeatDates(string $anchor, array $params): array
    {
        if (empty($params['weekly'])) {
            return [[$anchor], ''];
        }
        if (!empty($params['days_explicit'])) {
            $days = (array)($params['days'] ?? []);
            if (!empty($params['days_invalid']) || $days === []) {
                return [[], 'bookings_err_repeat_days'];
            }
        } else {
            // الصيغة القديمة: التكرار الأسبوعي بيوم تاريخ الحجز نفسه،
            // بشرط ألا يكون جمعة أو سبتاً
            $anchorDay = (int)date('w', strtotime($anchor));
            if ($anchorDay > 4) {
                return [[], 'bookings_err_repeat_days'];
            }
            $days = [$anchorDay];
        }
        if (($params['end_mode'] ?? 'weeks') === 'until') {
            $until = $this->validDate((string)($params['until'] ?? ''));
            if ($until === '' || $until < $anchor
                || $until > $this->shiftDate($anchor, 111)) {
                return [[], 'bookings_err_repeat_until'];
            }
            $spanDays = $this->dateDeltaDays($anchor, $until);
        } else {
            $weeks = max(2, min(16, (int)($params['weeks'] ?? 4)));
            $spanDays = $weeks * 7 - 1;
        }
        $dates = [];
        for ($offset = 0; $offset <= $spanDays; $offset++) {
            $date = $this->shiftDate($anchor, $offset);
            if (in_array((int)date('w', strtotime($date)), $days, true)) {
                $dates[] = $date;
            }
        }
        if (count($dates) < 2 || count($dates) > 112) {
            return [[], 'bookings_err_repeat_count'];
        }
        return [$dates, ''];
    }

    /**
     * حجوزات السلسلة من هذا الحجز فصاعداً بعد التحقق أن كلها مرئية
     * وقابلة للإدارة من المستخدم الحالي. يرجع null إذا تعذّر أي منها
     * (عزل الأقسام وصلاحيات المحاضر تبقى كما هي لكل حجز)، ومصفوفة
     * فيها الحجز وحده إذا لم يكن ضمن سلسلة. $allowApprover لمسارات
     * التعديل وحدها: مسؤول قرار كل حجوزاتها المعلّقة يعدّل السلسلة
     * كما يعدّل المفرد وتبقى معلّقة؛ الإلغاء يبقى للإدارة وحدها.
     */
    private function seriesOccurrences($booking, bool $allowApprover = false): ?array
    {
        $group = trim((string)($booking->recurrence_group ?? ''));
        if ($group === '') {
            return [$booking];
        }
        $rows = $this->bookingModel->getSeries(
            $group, substr((string)$booking->booking_date, 0, 10));
        $found = false;
        foreach ($rows as $row) {
            if ((int)$row->id === (int)$booking->id) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $rows[] = $booking;
            usort($rows, fn($a, $b) =>
                [(string)$a->booking_date, (string)$a->start_time, (int)$a->id]
                <=> [(string)$b->booking_date, (string)$b->start_time, (int)$b->id]);
        }
        foreach ($rows as $row) {
            if (!$this->bookingVisible($row)
                || !($this->canManage($row)
                    || ($allowApprover && $this->canApproveBooking($row)))) {
                return null;
            }
        }
        return $rows;
    }

    /**
     * إشعار أصحاب الحجز غيري حسب الانتقال الفعلي قبل/بعد: إلغاء، أو
     * نقل مكان/تاريخ/وقت، أو تعديل بقية التفاصيل (عنوان/غرض/ملاحظات/
     * محجوز له/إعادة تأكيد). حفظ بدون تغيير لا يبلّغ أحداً.
     */
    private function notifyBookingActualChange($before, $after): void
    {
        $placeTimeChanged = (string)$before->place_type !== (string)$after->place_type
            || (int)$before->place_id !== (int)$after->place_id
            || (string)$before->booking_date !== (string)$after->booking_date
            || substr((string)$before->start_time, 0, 5) !== substr((string)$after->start_time, 0, 5)
            || substr((string)$before->end_time, 0, 5) !== substr((string)$after->end_time, 0, 5);
        $statusChanged = (string)$before->status !== (string)$after->status;
        $detailsChanged = (string)($before->title ?? '') !== (string)($after->title ?? '')
            || (string)($before->purpose ?? '') !== (string)($after->purpose ?? '')
            || trim((string)($before->notes ?? '')) !== trim((string)($after->notes ?? ''))
            || (int)($before->booked_by_user_id ?? 0) !== (int)($after->booked_by_user_id ?? 0)
            || (int)($before->beneficiary_id ?? 0) !== (int)($after->beneficiary_id ?? 0)
            || (string)($before->booked_by_name ?? '') !== (string)($after->booked_by_name ?? '');
        $changeKind = '';
        if ((string)$before->status === 'pending'
            && (string)$after->status === 'confirmed') {
            $changeKind = 'approved';
        } elseif ((string)$before->status !== 'cancelled' && (string)$after->status === 'cancelled') {
            $changeKind = 'cancelled';
        } elseif ($placeTimeChanged && in_array((string)$after->status, Booking::HOLDING_STATUSES, true)) {
            $changeKind = 'moved';
        } elseif (($statusChanged || $detailsChanged)
            && (string)$after->status === 'confirmed') {
            $changeKind = 'updated';
        }
        if ($changeKind !== '') {
            $this->safeMaintenance(fn($m) => $m->notifyBookingChange(
                $after, $changeKind, $this->currentUserId(), $before));
        }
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
        $repeat = $this->repeatParams($_POST);
        // repeat_days مصفوفة أعداد صحيحة (0 الأحد إلى 4 الخميس)،
        // وrepeat_days_csv الصيغة نفسها مفصولة بفواصل عند الحاجة
        $old['repeat_days'] = $repeat['days'];
        $old['repeat_days_csv'] = implode(',', $repeat['days']);
        $old['repeat_days_present'] = $repeat['days_explicit'] ? '1' : '';
        $old['repeat_end_mode'] = $repeat['end_mode'];
        $old['repeat_until'] = mb_substr($repeat['until'], 0, 10);
        $old['edit_scope'] = (($_POST['edit_scope'] ?? '') === 'series')
            ? 'series' : 'single';
        $old['cancel_scope'] = (($_POST['cancel_scope'] ?? '') === 'series')
            ? 'series' : 'single';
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
            'repeat_weekly', 'repeat_weeks', 'repeat_days',
            'repeat_days_present', 'repeat_end_mode', 'repeat_until',
            'edit_scope'];
        $queryValue = fn(string $key): string => isset($_GET[$key]) && is_scalar($_GET[$key])
            ? trim((string)$_GET[$key]) : '';
        $hasPrefill = false;
        foreach ($keys as $key) {
            if ($queryValue($key) !== ''
                || (isset($_GET[$key]) && is_array($_GET[$key]) && $_GET[$key] !== [])) {
                $hasPrefill = true;
                break;
            }
        }
        if (!$hasPrefill) {
            return [];
        }

        $place = $queryValue('place');
        if (!preg_match('/^(lab|classroom):\d+$/', $place)) {
            $place = '';
        }
        $bookedFor = $queryValue('booked_for');
        if (!preg_match('/^(user|beneficiary):\d+$/', $bookedFor)) {
            $bookedFor = '';
        }
        $date = $this->validDate($queryValue('booking_date') !== '' ? $queryValue('booking_date') : $queryValue('date'));
        $start = $this->validTime($queryValue('start_time'));
        $end = $this->validTime($queryValue('end_time'));
        $repeat = $this->repeatParams($_GET);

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
            'repeat_weekly' => !empty($_GET['repeat_weekly']) ? '1' : '',
            'repeat_weeks' => (string)max(2, min(16, (int)($queryValue('repeat_weeks') !== '' ? $queryValue('repeat_weeks') : 4))),
            'repeat_days' => $repeat['days'],
            'repeat_days_csv' => implode(',', $repeat['days']),
            'repeat_days_present' => $repeat['days_explicit'] ? '1' : '',
            'repeat_end_mode' => $repeat['end_mode'],
            'repeat_until' => $this->validDate($repeat['until']),
            'edit_scope' => $queryValue('edit_scope') === 'series'
                ? 'series' : 'single',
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
        if (preg_match('/^(lab|classroom):(\d+)$/', $placeValue, $m)) {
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
            // استثناء واحد: تعديل حجز قائم أقدر أديره أو أقرر موافقته
            // ومربوط بنفس المستفيد — يبقى الاسم المحفوظ بالحجز مثل
            // ما هو، بدون إعادة حلّه من جدول المستفيدين.
            $sameExistingBeneficiary = $existingBooking
                && (int)($existingBooking->beneficiary_id ?? 0) === $beneficiaryId
                && ($this->canManage($existingBooking)
                    || $this->canApproveBooking($existingBooking));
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
        // المحاضر ما يشوف قوائم الموظفين/المستفيدين: الحجز لنفسه.
        // ومن لا يقدر ينشئ طلب معمل أو قاعة أصلاً (صاحب طلب مكتب
        // قديم دخل لطلبه وحده مثلاً) ما تظهر له قائمة أسماء
        // الموظفين كلهم في نموذج تعديل لن يُحفظ بلا صلاحية إنشاء
        if ($this->isLecturer()
            || (!$this->canCreateType('lab')
                && !$this->canCreateType('classroom'))) {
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
        if (preg_match('/^(lab|classroom):(\d+)$/', $placeValue, $m)) {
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
        // exclude_series=1 (أو edit_scope=series): استثناء هذا الحجز
        // وحجوزات سلسلته التالية، وتواريخ التوفر هي تواريخ السلسلة
        // مزاحة بفرق التاريخ المطلوب عن تاريخ الحجز الأصلي
        $excludeSeries = !empty($_GET['exclude_series'])
            || (($_GET['edit_scope'] ?? '') === 'series');
        $editing = null;
        if ($excludeId > 0) {
            $candidate = $this->bookingModel->getById($excludeId);
            if (!$candidate || !$this->bookingVisible($candidate)
                || !($this->canManage($candidate)
                    || $this->canApproveBooking($candidate))) {
                $this->availabilityJson([
                    'ok' => false,
                    'message' => t('bookings_not_found'),
                ], 403);
            }
            $editing = $candidate;
        } elseif ($excludeSeries) {
            $this->availabilityJson([
                'ok' => false,
                'error' => 'bookings_series_scope_denied',
                'message' => t('bookings_series_scope_denied'),
            ], 403);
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

        $excludeIds = $excludeId > 0 ? [$excludeId] : [];
        if ($editing && $excludeSeries) {
            $series = $this->seriesOccurrences($editing, true);
            if ($series === null) {
                $this->availabilityJson([
                    'ok' => false,
                    'error' => 'bookings_series_scope_denied',
                    'message' => t('bookings_series_scope_denied'),
                ], 403);
            }
            $delta = $this->dateDeltaDays(
                substr((string)$editing->booking_date, 0, 10), $date);
            $dates = [];
            $excludeIds = [];
            foreach ($series as $occurrence) {
                $dates[] = $this->shiftDate(
                    substr((string)$occurrence->booking_date, 0, 10), $delta);
                $excludeIds[] = (int)$occurrence->id;
            }
            $dates = array_values(array_unique($dates));
            sort($dates);
        } elseif ($editing) {
            $dates = [$date];
        } else {
            // إنشاء: معاملات التكرار نفسها المقبولة في نموذج الحجز
            [$dates, $repeatError] = $this->repeatDates(
                $date, $this->repeatParams($_GET));
            if ($repeatError !== '') {
                $this->availabilityJson([
                    'ok' => false,
                    'error' => $repeatError,
                    'message' => t($repeatError),
                ], 422);
            }
        }

        $this->processWaitlistOffers();
        $busyByDate = array_fill_keys($dates, []);
        $rows = $this->bookingModel->confirmedTimesForPlaceDates(
            $type, $placeId, $dates, $excludeIds);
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
            'count' => count($dates),
            'busy' => $busyByDate,
        ]);
    }

    // ---------- تحليلات استخدام الحجوزات ----------

    private function canExportBookingAnalytics(): bool
    {
        return function_exists('can') && can('reports.export');
    }

    /**
     * فلاتر التحليلات والأماكن الداخلة فيها. الكون كله أماكن ظاهرة
     * للمستخدم بصلاحية عرض نوعها ونطاق مواقعه؛ الحجز على مكان محذوف
     * أو خارج النطاق لا يدخل، فلا تتسرب أعداد من قسم أو مقر آخر.
     */
    private function bookingAnalyticsContext(array $source): array
    {
        $today = date('Y-m-d');
        $range = trim((string)($source['range'] ?? '30'));
        if (!in_array($range, ['7', '30', '90', '365', 'custom'], true)) {
            $range = '30';
        }
        if ($range === 'custom') {
            $dateFrom = $this->validDate((string)($source['date_from'] ?? ''));
            $dateTo = $this->validDate((string)($source['date_to'] ?? ''));
            if ($dateFrom === '' && $dateTo === '') {
                $dateFrom = date('Y-m-d', strtotime('-29 days', strtotime($today)));
                $dateTo = $today;
            } elseif ($dateFrom === '' || $dateTo === '') {
                $dateFrom = $dateTo = $dateFrom !== '' ? $dateFrom : $dateTo;
            }
        } else {
            $days = (int)$range;
            $dateTo = $today;
            $dateFrom = date('Y-m-d', strtotime('-' . ($days - 1) . ' days', strtotime($today)));
        }
        if ($dateTo < $dateFrom) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }
        if ((strtotime($dateTo) - strtotime($dateFrom)) > 365 * 86400) {
            $dateTo = date('Y-m-d', strtotime('+365 days', strtotime($dateFrom)));
        }

        $filters = [
            'range' => $range,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'campus' => trim((string)($source['campus'] ?? '')),
            'building' => trim((string)($source['building'] ?? '')),
            'place_type' => trim((string)($source['place_type'] ?? '')),
            'place' => trim((string)($source['place'] ?? '')),
        ];
        if (!in_array($filters['place_type'], Booking::BOOKABLE_TYPES, true)
            || !$this->canViewType($filters['place_type'])) {
            $filters['place_type'] = '';
        }

        $allPlaces = [];
        $campuses = [];
        $buildings = [];
        foreach ($this->visiblePlaces() as $type => $byCampus) {
            foreach ($byCampus as $campus => $campusPlaces) {
                if ((string)$campus !== '') {
                    $campuses[(string)$campus] = true;
                }
                foreach ($campusPlaces as $place) {
                    $place['campus'] = (string)$campus;
                    $place['building'] = trim((string)($place['building'] ?? ''));
                    $allPlaces[$type . ':' . (int)$place['id']] = $place;
                    if ($place['building'] !== '') {
                        $buildings[$place['building'] . "\0" . (string)$campus] = [
                            'name' => $place['building'],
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
        if ($filters['campus'] !== '' && !in_array($filters['campus'], $campuses, true)) {
            $filters['campus'] = '';
        }
        $buildingNames = array_map(fn($building) => $building['name'], $buildings);
        if ($filters['building'] !== '' && !in_array($filters['building'], $buildingNames, true)) {
            $filters['building'] = '';
        }

        $selectedPlaceKey = '';
        if (preg_match('/^(lab|classroom):(\d+)$/', $filters['place'], $match)
            && isset($allPlaces[$filters['place']])) {
            $selectedPlaceKey = $filters['place'];
            $filters['place_type'] = $match[1];
        } else {
            $filters['place'] = '';
        }

        $places = [];
        foreach ($allPlaces as $key => $place) {
            if ($selectedPlaceKey !== '' && $key !== $selectedPlaceKey) {
                continue;
            }
            if ($filters['place_type'] !== '' && (string)$place['type'] !== $filters['place_type']) {
                continue;
            }
            if ($filters['campus'] !== '' && (string)$place['campus'] !== $filters['campus']) {
                continue;
            }
            if ($filters['building'] !== '' && (string)$place['building'] !== $filters['building']) {
                continue;
            }
            $places[$key] = $place;
        }
        // اختيار مكان خارج فلتر مقر/مبنى متناقض لا يفرّغ الصفحة بصمت:
        // المكان المختار نفسه هو المرجع، وتُصحح الفلاتر حوله.
        if ($selectedPlaceKey !== '' && $places === []) {
            $place = $allPlaces[$selectedPlaceKey];
            $filters['campus'] = (string)$place['campus'];
            $filters['building'] = (string)$place['building'];
            $places = [$selectedPlaceKey => $place];
        }

        return [
            'filters' => $filters,
            'places' => $places,
            'all_places' => $allPlaces,
            'campuses' => $campuses,
            'buildings' => $buildings,
        ];
    }

    private function analyticsEmptyBucket(array $extra = []): array
    {
        return array_merge([
            'total' => 0,
            'pending' => 0,
            'confirmed' => 0,
            'rejected' => 0,
            'cancelled' => 0,
            'confirmed_minutes' => 0,
            'pending_minutes' => 0,
            'places_count' => 0,
            'available_minutes' => 0,
            'occupancy' => 0.0,
        ], $extra);
    }

    private function analyticsAddBooking(array &$bucket, string $status, int $clippedMinutes): void
    {
        $bucket['total']++;
        if (isset($bucket[$status])) {
            $bucket[$status]++;
        }
        if ($status === 'confirmed') {
            $bucket['confirmed_minutes'] += $clippedMinutes;
        } elseif ($status === 'pending') {
            $bucket['pending_minutes'] += $clippedMinutes;
        }
    }

    private function analyticsFinishBucket(array &$bucket, int $days): void
    {
        $bucket['available_minutes'] = max(0, (int)$bucket['places_count']) * $days * 14 * 60;
        $bucket['occupancy'] = $bucket['available_minutes'] > 0
            ? round(($bucket['confirmed_minutes'] / $bucket['available_minutes']) * 100, 1)
            : 0.0;
        $bucket['confirmed_hours'] = round($bucket['confirmed_minutes'] / 60, 1);
        $bucket['pending_hours'] = round($bucket['pending_minutes'] / 60, 1);
    }

    /**
     * تجميع التحليلات من صفوف خفيفة بلا أسماء أو عناوين. الإشغال
     * المؤكد فقط، مقصوصاً على ساعات التشغيل المعروضة للحجز
     * 07:00–21:00 كل يوم من الفترة؛ المعلّق يُعرض منفصلاً لأنه
     * حجز مؤقت لا إشغال معتمد بعد.
     */
    private function bookingAnalyticsData(array $context): array
    {
        $filters = $context['filters'];
        $places = $context['places'];
        $days = (int)floor((strtotime($filters['date_to']) - strtotime($filters['date_from'])) / 86400) + 1;
        $rows = $this->bookingModel->listBookingsForAnalytics([
            'date_from' => $filters['date_from'],
            'date_to' => $filters['date_to'],
            'place_type' => $filters['place_type'],
            'mine_user_id' => $this->isLecturer() ? $this->currentUserId() : 0,
        ], 50000);
        $truncated = count($rows) >= 50000;

        $summary = $this->analyticsEmptyBucket();
        $byPlace = [];
        foreach ($places as $key => $place) {
            $byPlace[$key] = $this->analyticsEmptyBucket([
                'key' => $key,
                'type' => (string)$place['type'],
                'id' => (int)$place['id'],
                'name' => (string)$place['name'],
                'campus' => (string)$place['campus'],
                'building' => (string)$place['building'],
                'capacity' => (int)($place['capacity'] ?? 0),
                'places_count' => 1,
            ]);
        }
        $byCampus = [];
        $byBuilding = [];
        $byType = [];
        foreach (Booking::BOOKABLE_TYPES as $type) {
            if ($this->canViewType($type)) {
                $byType[$type] = $this->analyticsEmptyBucket(['type' => $type]);
            }
        }
        foreach ($places as $place) {
            $campus = (string)$place['campus'];
            $building = (string)$place['building'];
            if (!isset($byCampus[$campus])) {
                $byCampus[$campus] = $this->analyticsEmptyBucket(['campus' => $campus]);
            }
            $byCampus[$campus]['places_count']++;
            $buildingKey = $campus . "\0" . $building;
            if (!isset($byBuilding[$buildingKey])) {
                $byBuilding[$buildingKey] = $this->analyticsEmptyBucket([
                    'campus' => $campus,
                    'building' => $building,
                ]);
            }
            $byBuilding[$buildingKey]['places_count']++;
            if (isset($byType[(string)$place['type']])) {
                $byType[(string)$place['type']]['places_count']++;
            }
        }

        $weekdays = [];
        for ($day = 0; $day < 7; $day++) {
            $weekdays[$day] = $this->analyticsEmptyBucket([
                'weekday' => $day,
                'occurrences' => 0,
            ]);
        }
        for ($ts = strtotime($filters['date_from']); $ts <= strtotime($filters['date_to']); $ts += 86400) {
            $weekdays[(int)date('w', $ts)]['occurrences']++;
        }
        $hours = [];
        for ($hour = 7; $hour < 21; $hour++) {
            $hours[$hour] = [
                'hour' => $hour,
                'confirmed' => 0,
                'pending' => 0,
                'confirmed_minutes' => 0,
                'pending_minutes' => 0,
            ];
        }
        $dates = [];
        $usedPlaceKeys = [];

        foreach ($rows as $row) {
            $key = (string)$row->place_type . ':' . (int)$row->place_id;
            if (!isset($places[$key])) {
                continue;
            }
            if ($this->isLecturer() && !$this->isMine($row)) {
                continue;
            }
            $status = Booking::normalizeStatus((string)$row->status);
            $start = strtotime((string)$row->booking_date . ' ' . (string)$row->start_time);
            $end = strtotime((string)$row->booking_date . ' ' . (string)$row->end_time);
            if ($start === false || $end === false || $end <= $start) {
                $clippedMinutes = 0;
                $startMinute = 0;
                $endMinute = 0;
            } else {
                $dayStart = strtotime((string)$row->booking_date . ' 07:00');
                $dayEnd = strtotime((string)$row->booking_date . ' 21:00');
                $clippedMinutes = max(0, (int)round(
                    (min($end, $dayEnd) - max($start, $dayStart)) / 60));
                $startMinute = (int)date('G', $start) * 60 + (int)date('i', $start);
                $endMinute = (int)date('G', $end) * 60 + (int)date('i', $end);
                if (date('Y-m-d', $end) !== (string)$row->booking_date) {
                    $endMinute = 24 * 60;
                }
            }
            $place = $places[$key];
            $usedPlaceKeys[$key] = true;
            $this->analyticsAddBooking($summary, $status, $clippedMinutes);
            $this->analyticsAddBooking($byPlace[$key], $status, $clippedMinutes);
            $this->analyticsAddBooking($byCampus[(string)$place['campus']], $status, $clippedMinutes);
            $this->analyticsAddBooking(
                $byBuilding[(string)$place['campus'] . "\0" . (string)$place['building']],
                $status, $clippedMinutes);
            if (isset($byType[(string)$place['type']])) {
                $this->analyticsAddBooking($byType[(string)$place['type']], $status, $clippedMinutes);
            }
            $weekday = (int)date('w', strtotime((string)$row->booking_date));
            $this->analyticsAddBooking($weekdays[$weekday], $status, $clippedMinutes);
            if (!isset($dates[(string)$row->booking_date])) {
                $dates[(string)$row->booking_date] = $this->analyticsEmptyBucket([
                    'date' => (string)$row->booking_date,
                ]);
            }
            $this->analyticsAddBooking($dates[(string)$row->booking_date], $status, $clippedMinutes);

            if (in_array($status, Booking::HOLDING_STATUSES, true) && $endMinute > $startMinute) {
                for ($hour = 7; $hour < 21; $hour++) {
                    $overlap = min($endMinute, ($hour + 1) * 60) - max($startMinute, $hour * 60);
                    if ($overlap <= 0) {
                        continue;
                    }
                    $hours[$hour][$status]++;
                    $hours[$hour][$status . '_minutes'] += $overlap;
                }
            }
        }

        // المحاضر يرى تحليل حجوزاته فقط: مقام الإشغال أماكن استخدمها
        // فعلاً (أو المكان المختار صراحة)، لا كل أماكن الجامعة.
        $denominatorPlaces = $places;
        if ($this->isLecturer() && $filters['place'] === '') {
            $denominatorPlaces = array_intersect_key($places, $usedPlaceKeys);
            $byPlace = array_intersect_key($byPlace, $usedPlaceKeys);
            foreach (['campus' => &$byCampus, 'building' => &$byBuilding, 'type' => &$byType] as &$groups) {
                foreach ($groups as &$group) {
                    $group['places_count'] = 0;
                }
                unset($group);
            }
            unset($groups);
            foreach ($denominatorPlaces as $place) {
                $byCampus[(string)$place['campus']]['places_count']++;
                $byBuilding[(string)$place['campus'] . "\0" . (string)$place['building']]['places_count']++;
                if (isset($byType[(string)$place['type']])) {
                    $byType[(string)$place['type']]['places_count']++;
                }
            }
            $byCampus = array_filter($byCampus, fn($group) => $group['total'] > 0);
            $byBuilding = array_filter($byBuilding, fn($group) => $group['total'] > 0);
            $byType = array_filter($byType, fn($group) => $group['total'] > 0);
        }
        $summary['places_count'] = count($denominatorPlaces);
        $this->analyticsFinishBucket($summary, $days);
        foreach ([&$byPlace, &$byCampus, &$byBuilding, &$byType, &$weekdays, &$dates] as &$groups) {
            foreach ($groups as &$group) {
                $this->analyticsFinishBucket($group, $days);
            }
            unset($group);
        }
        unset($groups);
        foreach ($weekdays as &$weekday) {
            $weekday['average_confirmed'] = $weekday['occurrences'] > 0
                ? round($weekday['confirmed'] / $weekday['occurrences'], 1) : 0.0;
        }
        unset($weekday);
        foreach ($hours as &$hour) {
            $hour['confirmed_hours'] = round($hour['confirmed_minutes'] / 60, 1);
            $hour['pending_hours'] = round($hour['pending_minutes'] / 60, 1);
        }
        unset($hour);

        $sortUsed = function (array $groups): array {
            $groups = array_values($groups);
            usort($groups, fn($a, $b) => ($b['confirmed'] <=> $a['confirmed'])
                ?: (($b['confirmed_minutes'] <=> $a['confirmed_minutes'])
                ?: (($b['total'] <=> $a['total'])
                ?: strcmp((string)($a['name'] ?? $a['campus'] ?? ''), (string)($b['name'] ?? $b['campus'] ?? '')))));
            return $groups;
        };
        $byPlace = $sortUsed($byPlace);
        $byCampus = $sortUsed($byCampus);
        $byBuilding = $sortUsed($byBuilding);
        $byType = array_values($byType);
        $dates = array_values($dates);
        usort($dates, fn($a, $b) => ($b['confirmed'] <=> $a['confirmed'])
            ?: (($b['confirmed_minutes'] <=> $a['confirmed_minutes'])
            ?: strcmp((string)$a['date'], (string)$b['date'])));

        return [
            'days' => $days,
            'summary' => $summary,
            'places' => $byPlace,
            'campuses' => $byCampus,
            'buildings' => $byBuilding,
            'types' => $byType,
            'weekdays' => array_values($weekdays),
            'hours' => array_values($hours),
            'busiest_dates' => array_slice($dates, 0, 10),
            'truncated' => $truncated,
            'is_lecturer_scope' => $this->isLecturer(),
        ];
    }

    private function bookingAnalyticsViewData(array $source, bool $printMode = false): array
    {
        $context = $this->bookingAnalyticsContext($source);
        return [
            'filters' => $context['filters'],
            'analytics' => $this->bookingAnalyticsData($context),
            'campuses' => $context['campuses'],
            'buildings' => $context['buildings'],
            'places' => $context['all_places'],
            'can_export' => $this->canExportBookingAnalytics(),
            'print_mode' => $printMode,
            'generated_at' => date('Y-m-d H:i'),
            'generated_by' => $this->currentUserName(),
        ];
    }

    public function analytics(): void
    {
        $this->view('bookings/analytics', $this->bookingAnalyticsViewData($_GET));
    }

    public function analyticsPrint(): void
    {
        if (!$this->canExportBookingAnalytics()) {
            flash('bookings_msg', t('bookings_analytics_export_denied'), 'alert alert-danger');
            redirect(url('bookings/analytics'));
            return;
        }
        $this->view('bookings/analytics', $this->bookingAnalyticsViewData($_GET, true));
    }

    public function analyticsExport(): void
    {
        if (!$this->canExportBookingAnalytics()) {
            flash('bookings_msg', t('bookings_analytics_export_denied'), 'alert alert-danger');
            redirect(url('bookings/analytics'));
            return;
        }
        $data = $this->bookingAnalyticsViewData($_GET);
        $filters = $data['filters'];
        $analytics = $data['analytics'];
        $summary = $analytics['summary'];
        $typeLabel = fn(string $type): string => t(match ($type) {
            'lab' => 'bookings_type_lab',
            'office' => 'bookings_type_office',
            default => 'bookings_type_classroom',
        });
        $weekdayKeys = ['bookings_day_sun', 'bookings_day_mon', 'bookings_day_tue',
            'bookings_day_wed', 'bookings_day_thu', 'bookings_day_fri', 'bookings_day_sat'];
        $metricHeaders = [
            t('bookings_analytics_total'), t('bookings_status_confirmed'),
            t('bookings_status_pending'), t('bookings_status_rejected'),
            t('bookings_status_cancelled'), t('bookings_analytics_confirmed_hours'),
            t('bookings_analytics_pending_hours'), t('bookings_analytics_places_count'),
            t('bookings_analytics_occupancy'),
        ];
        $metricRow = fn(array $bucket): array => [
            (int)$bucket['total'], (int)$bucket['confirmed'], (int)$bucket['pending'],
            (int)$bucket['rejected'], (int)$bucket['cancelled'],
            (float)$bucket['confirmed_hours'], (float)$bucket['pending_hours'],
            (int)$bucket['places_count'], (float)$bucket['occupancy'],
        ];

        $summaryRows = [
            [t('bookings_analytics_title')],
            [t('bookings_analytics_period'), $filters['date_from'], $filters['date_to']],
            [t('bookings_analytics_generated_at'), $data['generated_at']],
            [t('bookings_analytics_generated_by'), $data['generated_by']],
            [],
            array_merge([t('bookings_analytics_scope')], $metricHeaders),
            array_merge([t('bookings_analytics_all_scope')], $metricRow($summary)),
        ];
        $placeRows = [array_merge([
            t('bookings_place'), t('bookings_place_type'), t('bookings_campus'),
            t('bookings_building'), t('bookings_place_capacity'),
        ], $metricHeaders)];
        foreach ($analytics['places'] as $place) {
            $placeRows[] = array_merge([
                $place['name'], $typeLabel((string)$place['type']), $place['campus'],
                $place['building'], (int)$place['capacity'],
            ], $metricRow($place));
        }
        $campusRows = [array_merge([t('bookings_campus')], $metricHeaders)];
        foreach ($analytics['campuses'] as $campus) {
            $campusRows[] = array_merge([
                $campus['campus'] !== '' ? $campus['campus'] : t('bookings_no_campus'),
            ], $metricRow($campus));
        }
        $buildingRows = [array_merge([t('bookings_campus'), t('bookings_building')], $metricHeaders)];
        foreach ($analytics['buildings'] as $building) {
            $buildingRows[] = array_merge([
                $building['campus'] !== '' ? $building['campus'] : t('bookings_no_campus'),
                $building['building'] !== '' ? $building['building'] : t('bookings_analytics_no_building'),
            ], $metricRow($building));
        }
        $typeRows = [array_merge([t('bookings_place_type')], $metricHeaders)];
        foreach ($analytics['types'] as $type) {
            $typeRows[] = array_merge([$typeLabel((string)$type['type'])], $metricRow($type));
        }
        $weekdayRows = [[
            t('bookings_analytics_weekday'), t('bookings_analytics_occurrences'),
            t('bookings_analytics_total'), t('bookings_status_confirmed'),
            t('bookings_analytics_average_confirmed'), t('bookings_analytics_confirmed_hours'),
            t('bookings_status_pending'), t('bookings_status_rejected'),
            t('bookings_status_cancelled'),
        ]];
        foreach ($analytics['weekdays'] as $weekday) {
            $weekdayRows[] = [
                t($weekdayKeys[(int)$weekday['weekday']]), (int)$weekday['occurrences'],
                (int)$weekday['total'], (int)$weekday['confirmed'],
                (float)$weekday['average_confirmed'], (float)$weekday['confirmed_hours'],
                (int)$weekday['pending'], (int)$weekday['rejected'], (int)$weekday['cancelled'],
            ];
        }
        $hourRows = [[
            t('bookings_analytics_hour'), t('bookings_status_confirmed'),
            t('bookings_analytics_confirmed_hours'), t('bookings_status_pending'),
            t('bookings_analytics_pending_hours'),
        ]];
        foreach ($analytics['hours'] as $hour) {
            $hourRows[] = [
                sprintf('%02d:00–%02d:00', (int)$hour['hour'], (int)$hour['hour'] + 1),
                (int)$hour['confirmed'], (float)$hour['confirmed_hours'],
                (int)$hour['pending'], (float)$hour['pending_hours'],
            ];
        }
        $sheets = [
            ['name' => t('bookings_analytics_sheet_summary'), 'rows' => $summaryRows,
                'widths' => [28, 16, 16, 16, 16, 18, 18, 16, 16, 16], 'header_row' => 6],
            ['name' => t('bookings_analytics_sheet_places'), 'rows' => $placeRows,
                'widths' => [34, 16, 24, 18, 14, 14, 14, 16, 14, 14, 18, 18, 16, 16], 'header_row' => 1],
            ['name' => t('bookings_analytics_sheet_campuses'), 'rows' => $campusRows,
                'widths' => [30, 14, 14, 16, 14, 14, 18, 18, 16, 16], 'header_row' => 1],
            ['name' => t('bookings_analytics_sheet_buildings'), 'rows' => $buildingRows,
                'widths' => [28, 22, 14, 14, 16, 14, 14, 18, 18, 16, 16], 'header_row' => 1],
            ['name' => t('bookings_analytics_sheet_types'), 'rows' => $typeRows,
                'widths' => [22, 14, 14, 16, 14, 14, 18, 18, 16, 16], 'header_row' => 1],
            ['name' => t('bookings_analytics_sheet_weekdays'), 'rows' => $weekdayRows,
                'widths' => [20, 16, 14, 14, 20, 18, 16, 14, 14], 'header_row' => 1],
            ['name' => t('bookings_analytics_sheet_hours'), 'rows' => $hourRows,
                'widths' => [20, 16, 20, 16, 20], 'header_row' => 1],
        ];
        $rtl = !function_exists('currentLang') || currentLang() === 'ar';
        $xlsx = ExcelExport::build($sheets, $rtl);
        $this->log('export', 0, t('bookings_analytics_title'), t('bookings_analytics_export_log', [
            'format' => $xlsx !== null ? 'XLSX' : 'CSV',
            'from' => $filters['date_from'],
            'to' => $filters['date_to'],
            'count' => (int)$summary['total'],
        ]));
        ExcelExport::send($xlsx, $sheets,
            'booking_analytics_' . $filters['date_from'] . '_' . $filters['date_to']);
    }

    // ---------- إضافات الحجز: نسخ، تقويم، تصدير، طباعة ----------

    /** حد تصدير الحجوزات: فوقه يُرفض الطلب صراحة دون قصّ صامت. */
    private const BOOKINGS_EXPORT_LIMIT = 10000;
    /** حد طباعة الجدول: فوقه يُطلب تضييق عوامل التصفية. */
    private const BOOKINGS_PRINT_LIMIT = 2000;

    /**
     * استحقاق الحقول الخاصة (الغرض والملاحظات وسبب قرار الموافقة
     * واسم صاحب القرار) في البطاقة وسجل الحجز والنسخ والتقويم
     * والتصدير والطباعة: صاحب الحجز (منشئه أو المحجوز له)، أو
     * المدير/المشرف، أو طاقم القسم بصلاحية تعديل نوع المكان.
     * المحاضر لحجوزاته فقط.
     */
    private function canSeeBookingPrivate($booking): bool
    {
        if ($this->isMine($booking)) {
            return true;
        }
        if ($this->isLecturer()) {
            return false;
        }
        return $this->isManagerOrSuper()
            || $this->canApproveBooking($booking)
            || $this->canEditType((string)$booking->place_type);
    }

    /**
     * إمكانية نسخ الحجز إلى نموذج إنشاء جديد: صلاحية إنشاء نوع
     * مكانه والمكان ما يزال ظاهراً ضمن النطاق. رؤية الحجز نفسه
     * يتحقق منها موضع الاستدعاء (القائمة أو نقطة النسخ).
     */
    private function canCopyBooking($booking): bool
    {
        // طلب مكتب قديم يُنسخ إلى نموذج معمل/قاعة جديد بلا مكان
        // مختار، مثل تعديله ونقله عبر الأنواع؛ فلا يختفي النسخ
        // عنه وحده بين الأسطح
        if ((string)$booking->place_type === 'office') {
            return $this->canCreateType('lab')
                || $this->canCreateType('classroom');
        }
        return $this->canCreateType((string)$booking->place_type)
            && $this->visiblePlace((string)$booking->place_type,
                (int)$booking->place_id) !== null;
    }

    private function bookingTypeLabel(string $type): string
    {
        return t(match ($type) {
            'lab' => 'bookings_type_lab',
            'office' => 'bookings_type_office',
            default => 'bookings_type_classroom',
        });
    }

    private function bookingStatusLabel(string $status): string
    {
        return t(match (Booking::normalizeStatus($status)) {
            'pending' => 'bookings_status_pending',
            'rejected' => 'bookings_status_rejected',
            'cancelled' => 'bookings_status_cancelled',
            default => 'bookings_status_confirmed',
        });
    }

    /**
     * وصف حالة الموافقة للتصدير والتقويم. سبب القرار واسم صاحبه
     * لا يظهران إلا لمن يستحق الحقول الخاصة، كما في البطاقة.
     */
    private function bookingApprovalLabel($booking, bool $entitled): string
    {
        $status = Booking::normalizeStatus((string)$booking->status);
        if ($status === 'pending') {
            $label = t($this->bookingApprovalStage($booking) === 'direct_manager'
                ? 'bookings_approval_stage_direct'
                : 'bookings_approval_stage_section');
            if ($entitled
                && trim((string)($booking->direct_approval_by_name ?? '')) !== '') {
                $label .= ' — ' . t('bookings_approval_direct_approved_by', [
                    'name' => (string)$booking->direct_approval_by_name,
                ]);
            }
            return $label;
        }
        if ($status === 'cancelled') {
            return t('bookings_approval_none');
        }
        if (!$entitled) {
            return $status === 'rejected'
                ? t('bookings_status_rejected')
                : t('bookings_status_confirmed');
        }
        $by = trim((string)($booking->approval_by_name ?? ''));
        if ($by === '') {
            return $status === 'rejected'
                ? t('bookings_status_rejected')
                : t('bookings_approval_none');
        }
        $label = t($status === 'rejected'
            ? 'bookings_approval_rejected_by'
            : 'bookings_approval_approved_by', ['name' => $by]);
        $reason = trim((string)($booking->approval_reason ?? ''));
        if ($entitled && $reason !== '') {
            $label .= ' — ' . t('bookings_approval_reason', ['reason' => $reason]);
        }
        return $label;
    }

    /** تزيين حجز ظاهر بأعلام النسخ والتقويم ورابط Google. */
    private function decorateBookingExtras($booking): void
    {
        $status = Booking::normalizeStatus((string)$booking->status);
        $booking->can_copy = $this->canCopyBooking($booking);
        $booking->can_see_private = $this->canSeeBookingPrivate($booking);
        // الملغي والمرفوض لا يُضافان إلى التقويم من الواجهة؛
        // المعلّق يُضاف بصفة مؤقتة (tentative) حتى صدور القرار.
        $booking->can_calendar = in_array($status, Booking::HOLDING_STATUSES, true);
        $booking->google_calendar_url = $booking->can_calendar
            ? $this->googleCalendarUrl($booking) : '';
    }

    /**
     * تاريخ مقترح لنسخة الحجز: التاريخ نفسه إن كان بدؤه في
     * المستقبل، وإلا أقرب يوم أسبوع مماثل في المستقبل (إزاحات
     * أسبوعية)، حتى لا يفتح النموذج على موعد منقضٍ. التاريخ
     * والوقت قابلان للتعديل قبل الحفظ في كل الأحوال.
     */
    private function copySuggestedDate($booking, ?DateTimeImmutable $now = null): string
    {
        $tz = new DateTimeZone('Asia/Riyadh');
        $now = $now ?? new DateTimeImmutable('now', $tz);
        $date = substr((string)$booking->booking_date, 0, 10);
        $start = substr((string)$booking->start_time, 0, 5);
        $candidate = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i', $date . ' ' . $start, $tz);
        if ($candidate === false) {
            return $now->format('Y-m-d');
        }
        while ($candidate <= $now) {
            $candidate = $candidate->modify('+7 days');
        }
        return $candidate->format('Y-m-d');
    }

    /**
     * نسخ حجز ظاهر إلى نموذج إنشاء جديد معبّأ مسبقاً. لا تُنسخ
     * الحالة ولا قرار الموافقة ولا التكرار: الحفظ يمر بمسار
     * الإنشاء القائم فيعيد تقييم التعارض وقائمة الانتظار وقواعد
     * الموافقة. الغرض والملاحظات للمستحقين فقط، والمحجوز له
     * فقط إن كان للمستخدم أن يحجز لذلك الشخص (المحاضر لنفسه،
     * والمستفيد لمن يرى المستفيدين).
     */
    public function copy(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $booking = $id > 0 ? $this->bookingModel->getById($id) : null;
        if (!$booking || !$this->bookingVisible($booking)
            || !$this->canCopyBooking($booking)) {
            flash('bookings_msg', t('bookings_copy_denied'), 'alert alert-danger');
            redirect(url('bookings/index'));
            return;
        }
        $entitled = $this->canSeeBookingPrivate($booking);
        $bookedFor = '';
        $bookedByName = '';
        if (!$this->isLecturer()) {
            if ((int)($booking->booked_by_user_id ?? 0) > 0) {
                $bookedFor = 'user:' . (int)$booking->booked_by_user_id;
            } elseif ((int)($booking->beneficiary_id ?? 0) > 0) {
                if ($this->canViewBeneficiaries()) {
                    $bookedFor = 'beneficiary:' . (int)$booking->beneficiary_id;
                }
            } else {
                // اسم مكتوب حرّاً كما يظهر في البطاقة
                $bookedByName = mb_substr(
                    trim((string)($booking->booked_by_name ?? '')), 0, 190);
            }
        }
        $suggestedDate = $this->copySuggestedDate($booking);
        // تعبئة نموذج الإنشاء عبر قناة الإدخال السابق نفسها،
        // بمعرّف فارغ حتى لا تُعامل كتعديل للحجز الأصلي.
        $_SESSION['booking_old_input'] = [
            'id' => '',
            // مكتب قديم: لا مكان مختاراً، يختار معملاً أو قاعة
            'place' => (string)$booking->place_type === 'office'
                ? '' : (string)$booking->place_type . ':' . (int)$booking->place_id,
            'title' => mb_substr(trim((string)$booking->title), 0, 190),
            'purpose' => $entitled
                ? mb_substr(trim((string)($booking->purpose ?? '')), 0, 255) : '',
            'booking_date' => $suggestedDate,
            'start_time' => substr((string)$booking->start_time, 0, 5),
            'end_time' => substr((string)$booking->end_time, 0, 5),
            'booked_for' => $bookedFor,
            'booked_by_name' => $bookedByName,
            'notes' => $entitled
                ? mb_substr(trim((string)($booking->notes ?? '')), 0, 1000) : '',
            'status' => 'confirmed',
            'repeat_weekly' => '',
            'repeat_weeks' => '4',
            'repeat_days' => [],
            'repeat_days_csv' => '',
            'repeat_days_present' => '',
            'repeat_end_mode' => 'weeks',
            'repeat_until' => '',
            'edit_scope' => 'single',
            'cancel_scope' => 'single',
        ];
        flash('bookings_msg', t((string)$booking->place_type === 'office'
                ? 'bookings_copy_office_hint' : 'bookings_copy_hint',
                ['date' => $suggestedDate]),
            'alert alert-info');
        redirect(url('bookings/index', ['week' => $suggestedDate])
            . '#booking-form-card');
    }

    /** بدء الحجز وانتهاؤه بتوقيت الرياض، أو null لبيانات غير صالحة. */
    private function bookingDateTimes($booking): ?array
    {
        $tz = new DateTimeZone('Asia/Riyadh');
        $date = substr((string)$booking->booking_date, 0, 10);
        $start = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i', $date . ' ' . substr((string)$booking->start_time, 0, 5), $tz);
        $end = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i', $date . ' ' . substr((string)$booking->end_time, 0, 5), $tz);
        if ($start === false || $end === false || $end <= $start) {
            return null;
        }
        return [$start, $end];
    }

    /** عنوان حدث التقويم مع وسم الحالة المعلّقة أو الملغية. */
    private function calendarSummary($booking): string
    {
        $title = $this->bookingTitle($booking);
        return match (Booking::normalizeStatus((string)$booking->status)) {
            'pending' => t('bookings_calendar_pending_summary', ['title' => $title]),
            'cancelled', 'rejected' => t('bookings_calendar_cancelled_summary',
                ['title' => $title]),
            default => $title,
        };
    }

    /**
     * وصف حدث التقويم: ما يراه المستخدم في البطاقة فقط، والغرض
     * والملاحظات وسبب القرار للمستحقين للحقول الخاصة فقط.
     * لا أرقام هواتف في بيانات الحجز أصلاً فلا تظهر هنا.
     */
    private function calendarDescription($booking): string
    {
        $entitled = $this->canSeeBookingPrivate($booking);
        $lines = [
            t('bookings_calendar_place', [
                'place' => $this->bookingTypeLabel((string)$booking->place_type)
                    . ' · ' . $this->placeLabel($booking),
            ]),
            t('bookings_calendar_status', [
                'status' => $this->bookingStatusLabel((string)$booking->status),
            ]),
        ];
        $booker = trim((string)($booking->booked_by_name ?? ''));
        if ($booker !== '') {
            $lines[] = t('bookings_calendar_booker', ['name' => $booker]);
        }
        $purpose = trim((string)($booking->purpose ?? ''));
        if ($entitled && $purpose !== '') {
            $lines[] = t('bookings_calendar_purpose', ['purpose' => $purpose]);
        }
        $notes = trim((string)($booking->notes ?? ''));
        if ($entitled && $notes !== '') {
            $lines[] = t('bookings_calendar_notes', ['notes' => $notes]);
        }
        $link = function_exists('absoluteUrl')
            ? absoluteUrl('bookings/index',
                ['week' => substr((string)$booking->booking_date, 0, 10)])
            : url('bookings/index',
                ['week' => substr((string)$booking->booking_date, 0, 10)]);
        $lines[] = t('bookings_calendar_link', ['link' => $link]);
        return implode("\n", $lines);
    }

    /**
     * رابط إضافة الحجز إلى تقويم Google. التواريخ بصيغة UTC
     * (Z) بعد التحويل من توقيت الرياض، فلا حاجة لمعامل ctz
     * ولا يحدث تحويل مزدوج.
     */
    private function googleCalendarUrl($booking): string
    {
        $times = $this->bookingDateTimes($booking);
        if ($times === null) {
            return '';
        }
        [$start, $end] = $times;
        $utc = new DateTimeZone('UTC');
        $params = [
            'action' => 'TEMPLATE',
            'text' => $this->calendarSummary($booking),
            'dates' => $start->setTimezone($utc)->format('Ymd\THis\Z')
                . '/' . $end->setTimezone($utc)->format('Ymd\THis\Z'),
            'details' => $this->calendarDescription($booking),
            'location' => $this->bookingTypeLabel((string)$booking->place_type)
                . ' · ' . $this->placeLabel($booking),
        ];
        return 'https://calendar.google.com/calendar/render?'
            . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** تهريب نص ICS وفق RFC 5545: الشرطة المائلة والفاصلة والمنقوطة والسطر. */
    private function icsEscape(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\;', '\,', '\n'],
            $text
        );
    }

    /**
     * طيّ سطر ICS عند 75 بايت كحد أقصى مع مسافة بادئة لأسطر
     * المتابعة، دون تقسيم حرف UTF-8 متعدد البايتات.
     */
    private function icsFold(string $line): string
    {
        if (strlen($line) <= 75) {
            return $line;
        }
        $out = '';
        $current = '';
        $limit = 75;
        $chars = preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY);
        foreach (($chars === false ? str_split($line) : $chars) as $char) {
            if (strlen($current) + strlen($char) > $limit) {
                $out .= $current . "\r\n ";
                $current = '';
                $limit = 74; // مسافة المتابعة تحسب من الحد
            }
            $current .= $char;
        }
        return $out . $current;
    }

    /**
     * بناء محتوى ICS لحجز واحد: منطقة Asia/Riyadh الثابتة
     * (+03:00 دون توقيت صيفي)، معرّف ثابت لكل حجز، وحالة
     * TENTATIVE للمعلّق وCANCELLED للملغي والمرفوض.
     */
    private function bookingIcs($booking): ?string
    {
        $times = $this->bookingDateTimes($booking);
        if ($times === null) {
            return null;
        }
        [$start, $end] = $times;
        $status = Booking::normalizeStatus((string)$booking->status);
        $host = preg_replace('/[^A-Za-z0-9.\-]/', '',
            (string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            $host = 'rafd.local';
        }
        $sequence = max(0, (int)strtotime(
            (string)($booking->updated_at ?? $booking->created_at ?? 'now')));
        $lines = [
            'BEGIN:VCALENDAR',
            'PRODID:-//Rafd//Bookings//AR',
            'VERSION:2.0',
            'CALSCALE:GREGORIAN',
            in_array($status, ['cancelled', 'rejected'], true)
                ? 'METHOD:CANCEL' : 'METHOD:PUBLISH',
            'BEGIN:VTIMEZONE',
            'TZID:Asia/Riyadh',
            'BEGIN:STANDARD',
            'DTSTART:19700101T000000',
            'TZOFFSETFROM:+0300',
            'TZOFFSETTO:+0300',
            'TZNAME:+03',
            'END:STANDARD',
            'END:VTIMEZONE',
            'BEGIN:VEVENT',
            'UID:booking-' . (int)$booking->id . '@' . $host,
            'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            'DTSTART;TZID=Asia/Riyadh:' . $start->format('Ymd\THis'),
            'DTEND;TZID=Asia/Riyadh:' . $end->format('Ymd\THis'),
            'SEQUENCE:' . $sequence,
            'STATUS:' . match ($status) {
                'pending' => 'TENTATIVE',
                'cancelled', 'rejected' => 'CANCELLED',
                default => 'CONFIRMED',
            },
            'SUMMARY:' . $this->icsEscape($this->calendarSummary($booking)),
            'LOCATION:' . $this->icsEscape(
                $this->bookingTypeLabel((string)$booking->place_type)
                . ' · ' . $this->placeLabel($booking)),
            'DESCRIPTION:' . $this->icsEscape($this->calendarDescription($booking)),
            'END:VEVENT',
            'END:VCALENDAR',
        ];
        return implode("\r\n", array_map(fn($line) => $this->icsFold($line), $lines))
            . "\r\n";
    }

    /**
     * تنزيل ملف ICS لحجز ظاهر. أزرار الواجهة تخفي الملغي
     * والمرفوض، لكن الرابط المباشر يقدّمهما بحالة CANCELLED
     * وMETHOD:CANCEL حتى يحدّث تقويم من سبق أن أضاف الحجز.
     */
    public function ics(): void
    {
        $id = (int)($_GET['id'] ?? 0);
        $booking = $id > 0 ? $this->bookingModel->getById($id) : null;
        $ics = $booking && $this->bookingVisible($booking)
            ? $this->bookingIcs($booking) : null;
        if ($ics === null) {
            flash('bookings_msg', t('bookings_not_found'), 'alert alert-danger');
            redirect(url('bookings/index'));
            return;
        }
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="booking-'
            . (int)$booking->id . '.ics"');
        header('Cache-Control: no-store, private');
        header('X-Content-Type-Options: nosniff');
        echo $ics;
        exit;
    }

    /**
     * بداية نطاق قائمة «بانتظار الموافقة»: ماضٍ قريب (سنة) حتى لا
     * يختفي معلّق مضى يومه وبقي جرسه، وبلا نهاية حتى لا يختفي
     * معلّق بعد 60 يوماً. الجلب مرتب بالتاريخ ومحدود بحد القائمة
     * وفهرس (booking_date, status) يخدمه، والعدّاد من الاستعلام
     * نفسه فيطابق القائمة.
     */
    private function pendingListFrom(string $today): string
    {
        return date('Y-m-d', strtotime('-366 days', strtotime($today)));
    }

    /**
     * سياق قائمة الحجوزات المشترك بين الصفحة والتصدير والطباعة:
     * قراءة عوامل التصفية نفسها (سريعة ومتقدمة وأسبوع وقائمة
     * ونطاق مخصص)، والجلب، ورؤية الحجز، وشارات الصيانة،
     * وتصفية حالة المكان. truncated تعني أن الجلب بلغ حدّه
     * فقد توجد صفوف أخرى لم تُجلب.
     */
    private function bookingListContext(array $source, int $fetchLimit): array
    {
        $today = date('Y-m-d');
        $weekStart = $this->validDate((string)($source['week'] ?? ''));
        if ($weekStart === '') {
            $weekStart = $today;
        }
        // بداية الأسبوع الأحد (أسبوع العمل عندنا)
        $weekTs = strtotime($weekStart);
        $weekStart = date('Y-m-d', strtotime('-' . (int)date('w', $weekTs) . ' days', $weekTs));
        $weekEnd = date('Y-m-d', strtotime('+6 days', strtotime($weekStart)));
        $upcomingEnd = date('Y-m-d', strtotime('+60 days', strtotime($today)));

        $dateFrom = $this->validDate((string)($source['date_from'] ?? ''));
        $dateTo = $this->validDate((string)($source['date_to'] ?? ''));
        $legacyDate = $this->validDate((string)($source['date'] ?? ''));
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
            'campus'     => trim((string)($source['campus'] ?? '')),
            'building'   => trim((string)($source['building'] ?? '')),
            'place'      => trim((string)($source['place'] ?? '')),
            'place_type' => trim((string)($source['place_type'] ?? '')),
            'date'       => $legacyDate,
            'date_from'  => $dateFrom,
            'date_to'    => $dateTo,
            'status'     => trim((string)($source['status'] ?? '')),
            'employee'   => max(0, (int)($source['employee'] ?? 0)),
            'condition'  => trim((string)($source['condition'] ?? '')),
            'preset'     => (($source['preset'] ?? '') === 'attention') ? 'attention' : '',
            'quick'      => (($source['quick'] ?? '') === 'pending') ? 'pending' : '',
            'mine'       => !empty($source['mine']) ? 1 : 0,
            'view'       => (($source['view'] ?? '') === 'list') ? 'list' : 'week',
        ];
        if (!in_array($filters['place_type'], Booking::BOOKABLE_TYPES, true)
            || !$this->canViewType($filters['place_type'])) {
            $filters['place_type'] = '';
        }
        if (!in_array($filters['status'], Booking::STATUSES, true)) {
            $filters['status'] = '';
        }
        if ($filters['quick'] === 'pending') {
            $filters['status'] = 'pending';
        }
        if (!in_array($filters['condition'], ['maintenance', 'incomplete', 'ready'], true)) {
            $filters['condition'] = '';
        }
        $placeType = $filters['place_type'];
        $placeId = 0;
        if (preg_match('/^(lab|classroom):(\d+)$/', $filters['place'], $m)
            && $this->canViewType($m[1])) {
            $placeType = $m[1];
            $placeId = (int)$m[2];
            $filters['place_type'] = $placeType;
        } else {
            $filters['place'] = '';
        }

        // نطاق الجلب: نطاق مخصص، أو بانتظار الموافقة (ماضٍ قريب
        // ومستقبل بلا قصّ، ونهايته تُحسب من النتائج للعرض)، أو
        // حجوزاتي/الانتباه القادمة، أو الأسبوع
        if ($dateFrom !== '') {
            $from = $dateFrom;
            $to = $dateTo;
        } elseif ($filters['quick'] === 'pending') {
            $from = $this->pendingListFrom($today);
            $to = '';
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
            // المحاضر تُجلب حجوزاته فقط من الأساس، لا حجوزات غيره
            'mine_user_id'     => ($filters['mine'] || $this->isLecturer())
                ? $this->currentUserId() : 0,
        ], $fetchLimit);
        $bookings = [];
        foreach ($rows as $booking) {
            if (!$this->bookingVisible($booking)) {
                continue;
            }
            $booking->can_manage = $this->canManage($booking);
            $booking->can_approve = $this->canApproveBooking($booking);
            $booking->is_mine = $this->isMine($booking);
            $booking->maintenance_tickets = 0;
            $this->decorateBookingExtras($booking);
            $bookings[] = $booking;
        }

        try {
            $affected = $this->maintenanceModel()->affectedForBookings(
                array_map(fn($b) => (int)$b->id, $bookings), true);
            foreach ($bookings as $booking) {
                // احتياط مستقل: عدد بلاغات المكان الظاهر نفسه، حتى لو
                // اختلف معرف الربط عن معرف الحجز أو فشل مسار آخر
                $placeOpen = (int)($placeInfo[(string)$booking->place_type
                    . ':' . (int)$booking->place_id]['open_tickets'] ?? 0);
                $booking->maintenance_tickets = max($placeOpen,
                    (int)($affected[(int)$booking->id]['count'] ?? 0));
            }
        } catch (Throwable $e) {
            error_log('[BookingsController::bookingListContext maintenance] '
                . $e->getMessage());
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
                    && (!in_array((string)$booking->status, Booking::HOLDING_STATUSES, true)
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

        if ($to === '') {
            // نهاية نطاق المعلّق للعرض والتصدير والطباعة: آخر تاريخ
            // في النتائج، أو اليوم عند خلوّها
            $to = $today;
            foreach ($bookings as $booking) {
                $date = substr((string)$booking->booking_date, 0, 10);
                if ($date > $to) {
                    $to = $date;
                }
            }
        }

        return [
            'today' => $today,
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'upcoming_end' => $upcomingEnd,
            'filters' => $filters,
            'from' => $from,
            'to' => $to,
            'is_week_range' => $isWeekRange,
            'places' => $places,
            'campuses' => $campuses,
            'buildings' => $buildings,
            'place_info' => $placeInfo,
            'bookings' => $bookings,
            'raw_count' => count($rows),
            'truncated' => count($rows) >= $fetchLimit,
        ];
    }

    /** ملخص عوامل التصفية المطبقة نصاً للتصدير والطباعة. */
    private function bookingFilterSummary(array $context): string
    {
        $filters = $context['filters'];
        $parts = [t('bookings_print_range', [
            'from' => $context['from'], 'to' => $context['to'],
        ])];
        if (!empty($filters['mine'])) {
            $parts[] = t('bookings_mine');
        }
        if (($filters['preset'] ?? '') === 'attention') {
            $parts[] = t('bookings_attention_filter');
        }
        if (($filters['quick'] ?? '') === 'pending') {
            $parts[] = t('bookings_filter_pending');
        }
        if (($filters['campus'] ?? '') !== '') {
            $parts[] = t('bookings_campus') . ': ' . $filters['campus'];
        }
        if (($filters['building'] ?? '') !== '') {
            $parts[] = t('bookings_building') . ': ' . $filters['building'];
        }
        if (($filters['place'] ?? '') !== '') {
            $place = $context['place_info'][$filters['place']] ?? null;
            $parts[] = t('bookings_place') . ': '
                . ($place ? (string)$place['name'] : $filters['place']);
        } elseif (($filters['place_type'] ?? '') !== '') {
            $parts[] = t('bookings_place_type') . ': '
                . $this->bookingTypeLabel((string)$filters['place_type']);
        }
        if (($filters['status'] ?? '') !== '') {
            $parts[] = t('bookings_status') . ': '
                . $this->bookingStatusLabel((string)$filters['status']);
        }
        if (!empty($filters['employee'])) {
            $name = $this->userNameById((int)$filters['employee']);
            $parts[] = t('bookings_employee') . ': '
                . ($name !== '' ? $name : (string)$filters['employee']);
        }
        if (($filters['condition'] ?? '') !== '') {
            $parts[] = t('bookings_place_condition') . ': '
                . t('bookings_condition_' . $filters['condition']);
        }
        return implode(' · ', $parts);
    }

    /** معلمات الرابط التي تحفظ عوامل التصفية الحالية كما هي. */
    private function bookingFilterQuery(array $context): array
    {
        $filters = $context['filters'];
        return array_filter([
            'week' => $context['week_start'],
            'view' => (string)($filters['view'] ?? 'week'),
            'campus' => (string)($filters['campus'] ?? ''),
            'building' => (string)($filters['building'] ?? ''),
            'place' => (string)($filters['place'] ?? ''),
            'place_type' => (string)($filters['place_type'] ?? ''),
            'date_from' => (string)($filters['date_from'] ?? ''),
            'date_to' => (string)($filters['date_to'] ?? ''),
            'status' => (string)($filters['status'] ?? ''),
            'employee' => (int)($filters['employee'] ?? 0),
            'condition' => (string)($filters['condition'] ?? ''),
            'preset' => (string)($filters['preset'] ?? ''),
            'quick' => (string)($filters['quick'] ?? ''),
            'mine' => !empty($filters['mine']) ? 1 : 0,
        ], fn($value) => $value !== '' && $value !== 0);
    }

    /**
     * أماكن حجزها المستخدم الحالي نفسه من قبل (الأكثر تكراراً ثم
     * الأحدث)، لترتيب منتقي المكان. من حجوزاته هو فقط فلا تتسرب
     * حجوزات غيره، والواجهة لا تعلّم إلا أماكن ظاهرة له أصلاً.
     */
    private function myPlaceUsage(): array
    {
        try {
            return $this->bookingModel->placeUsageForUser($this->currentUserId(), 12);
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * تصدير الحجوزات الظاهرة بعوامل التصفية الحالية إلى Excel.
     * الصلاحية reports.export كما في تصدير التحليلات وبقية
     * الموقع، وتُفرض في الخادم. الغرض والملاحظات وسبب القرار
     * تفرغ في صفوف من لا يستحق الحقول الخاصة.
     */
    public function export(): void
    {
        if (!$this->canExportBookingAnalytics()) {
            flash('bookings_msg', t('bookings_export_denied'), 'alert alert-danger');
            redirect(url('bookings/index'));
            return;
        }
        // جلب صف زائد عن الحد لكشف التجاوز ورفضه دون قصّ صامت
        $context = $this->bookingListContext(
            $_GET, self::BOOKINGS_EXPORT_LIMIT + 1);
        if ($context['truncated']) {
            flash('bookings_msg', t('bookings_export_too_many',
                ['count' => self::BOOKINGS_EXPORT_LIMIT]), 'alert alert-danger');
            redirect(url('bookings/index', $this->bookingFilterQuery($context)));
            return;
        }
        $weekdayKeys = ['bookings_day_sun', 'bookings_day_mon', 'bookings_day_tue',
            'bookings_day_wed', 'bookings_day_thu', 'bookings_day_fri', 'bookings_day_sat'];
        $creatorNames = [];
        $rows = [
            [t('bookings_export_title')],
            [t('bookings_analytics_period'), $context['from'], $context['to']],
            [t('bookings_analytics_generated_at'), date('Y-m-d H:i')],
            [t('bookings_analytics_generated_by'), $this->currentUserName()],
            [t('bookings_print_filters'), $this->bookingFilterSummary($context)],
            [t('bookings_print_count', ['count' => count($context['bookings'])])],
            [],
            [
                t('bookings_date'), t('bookings_export_day'),
                t('bookings_export_start'), t('bookings_export_end'),
                t('bookings_place'), t('bookings_place_type'),
                t('bookings_campus'), t('bookings_building'),
                t('bookings_booker'), t('bookings_export_creator'),
                t('bookings_booking_title'), t('bookings_purpose'),
                t('bookings_status'), t('bookings_export_approval'),
                t('bookings_export_maintenance'), t('bookings_notes'),
            ],
        ];
        foreach ($context['bookings'] as $booking) {
            $entitled = !empty($booking->can_see_private);
            $creatorId = (int)($booking->created_by ?? 0);
            if (!array_key_exists($creatorId, $creatorNames)) {
                $creatorNames[$creatorId] = $this->userNameById($creatorId);
            }
            $date = substr((string)$booking->booking_date, 0, 10);
            $rows[] = [
                $date,
                t($weekdayKeys[(int)date('w', strtotime($date))]),
                substr((string)$booking->start_time, 0, 5),
                substr((string)$booking->end_time, 0, 5),
                (string)$booking->place_name,
                $this->bookingTypeLabel((string)$booking->place_type),
                (string)($booking->campus ?? ''),
                (string)($booking->building ?? ''),
                (string)($booking->booked_by_name ?? ''),
                $creatorNames[$creatorId],
                (string)$booking->title,
                $entitled ? (string)($booking->purpose ?? '') : '',
                $this->bookingStatusLabel((string)$booking->status),
                $this->bookingApprovalLabel($booking, $entitled),
                (int)$booking->maintenance_tickets > 0
                    ? t('bookings_export_maintenance_count',
                        ['count' => (int)$booking->maintenance_tickets])
                    : t('bookings_export_maintenance_none'),
                $entitled ? (string)($booking->notes ?? '') : '',
            ];
        }
        $sheets = [[
            'name' => t('bookings_export_sheet'),
            'rows' => $rows,
            'widths' => [13, 12, 11, 11, 30, 13, 20, 18, 22, 22, 30, 26, 15, 28, 18, 30],
            'header_row' => 8,
        ]];
        $rtl = !function_exists('currentLang') || currentLang() === 'ar';
        $xlsx = ExcelExport::build($sheets, $rtl);
        $this->log('export', 0, t('bookings_export_title'),
            t('bookings_export_log', [
                'format' => $xlsx !== null ? 'XLSX' : 'CSV',
                'from' => $context['from'],
                'to' => $context['to'],
                'count' => count($context['bookings']),
            ]));
        ExcelExport::send($xlsx, $sheets,
            'bookings_' . $context['from'] . '_' . $context['to']);
    }

    /**
     * طباعة جدول الحجوزات بعوامل التصفية الحالية نفسها: أسبوع
     * الأحد إلى السبت أعمدةً إن كان النطاق أسبوعاً كاملاً،
     * وإلا مجمّعاً بالأيام للنطاق المخصص. متاحة لكل من يرى
     * الحجوزات (المحاضر لحجوزاته فقط بفعل الرؤية)، والتصدير
     * وحده مقيد بـ reports.export.
     */
    public function printSchedule(): void
    {
        $context = $this->bookingListContext(
            $_GET, self::BOOKINGS_PRINT_LIMIT + 1);
        if ($context['truncated']) {
            flash('bookings_msg', t('bookings_print_too_many',
                ['count' => self::BOOKINGS_PRINT_LIMIT]), 'alert alert-danger');
            redirect(url('bookings/index', $this->bookingFilterQuery($context)));
            return;
        }
        $days = [];
        if ($context['is_week_range']) {
            for ($i = 0; $i < 7; $i++) {
                $day = $this->shiftDate($context['week_start'], $i);
                $days[$day] = [];
            }
        }
        foreach ($context['bookings'] as $booking) {
            $days[substr((string)$booking->booking_date, 0, 10)][] = $booking;
        }
        ksort($days);
        $this->view('bookings/print', [
            'days' => $days,
            'is_week_range' => $context['is_week_range'],
            'from' => $context['from'],
            'to' => $context['to'],
            'filters_summary' => $this->bookingFilterSummary($context),
            'count' => count($context['bookings']),
            'generated_at' => date('Y-m-d H:i'),
            'generated_by' => $this->currentUserName(),
            'back_query' => $this->bookingFilterQuery($context),
        ]);
    }

    public function index()
    {
        // انتهاء مهلة عرض أو تحرّر وقت دون حدث مباشر: الترقية
        // والإشعار عند فتح الصفحة، قبل عرض طلبات الانتظار
        $this->processWaitlistOffers();
        // عوامل التصفية والجلب والرؤية من السياق المشترك نفسه
        // الذي يستخدمه التصدير والطباعة، فلا تختلف المجموعات
        $context = $this->bookingListContext($_GET, 2000);
        $today = $context['today'];
        $weekStart = $context['week_start'];
        $weekEnd = $context['week_end'];
        $upcomingEnd = $context['upcoming_end'];
        $filters = $context['filters'];
        $dateFrom = $filters['date_from'];
        $dateTo = $filters['date_to'];
        $isWeekRange = $context['is_week_range'];
        $places = $context['places'];
        $campuses = $context['campuses'];
        $buildings = $context['buildings'];
        $placeInfo = $context['place_info'];
        $bookings = $context['bookings'];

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
                'mine_user_id' => $this->isLecturer() ? $this->currentUserId() : 0,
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
            // لا يمسح الحساب الثاني شارة أثبتها سياق القائمة لو فشل
            // أو رجع ناقصاً: الشارة تأخذ الأعلى من المسارين
            $booking->maintenance_tickets = max(
                (int)($booking->maintenance_tickets ?? 0),
                (int)($affected[(int)$booking->id]['count'] ?? 0));
        }

        $quickCounts = [
            'mine' => 0, 'today' => 0, 'attention' => 0, 'pending' => 0,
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
            if ($upcoming && in_array((string)$booking->status, Booking::HOLDING_STATUSES, true)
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
        // عدّاد «بانتظار الموافقة» من استعلام قائمته نفسه (ماضٍ
        // قريب ومستقبل بلا قصّ، وبحد الجلب نفسه) فيطابق ما تعرضه
        foreach ($this->bookingModel->listBookings([
            'date_from' => $this->pendingListFrom($today),
            'status'    => 'pending',
            'mine_user_id' => $this->isLecturer() ? $this->currentUserId() : 0,
        ], 2000) as $row) {
            if ($this->bookingVisible($row)) {
                $quickCounts['pending']++;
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
            if ($candidate && $this->bookingVisible($candidate) && ($this->canManage($candidate) || $this->canApproveBooking($candidate))) {
                $editing = $candidate;
            }
        }
        // عدد حجوزات السلسلة من هذا الحجز فصاعداً لعرض خيار تعديل
        // السلسلة: صفر بدون تعديل، وواحد إذا لم يكن ضمن سلسلة أو
        // تعذّرت إدارة أي حجز تالٍ، والعدد الكامل إذا كانت كلها قابلة
        $editingSeriesCount = 0;
        if ($editing) {
            $series = $this->seriesOccurrences($editing, true);
            $editingSeriesCount = $series === null ? 1 : max(1, count($series));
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
            'can_create_lab'       => $this->canCreateType('lab'),
            'can_create_classroom' => $this->canCreateType('classroom'),
            'booked_for'      => $this->bookedForOptions(),
            'editing'         => $editing,
            'editing_approver_only' => $editing
                && $this->isApproverOnlyEditor($editing),
            'editing_series_count' => $editingSeriesCount,
            'current_user_name' => $this->currentUserName(),
            'maintenance_attention' => $attention,
            'waitlist_entries' => $this->waitlistEntriesForView(),
            'booking_old_input' => $bookingOldInput,
            'booking_prefill' => $bookingPrefill,
            'booking_form_open' => $bookingFormOpen,
            'approval_enabled' => $this->approvalRules()['enabled'],
            'can_export_bookings' => $this->canExportBookingAnalytics(),
            'place_usage' => $this->myPlaceUsage(),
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
        // تكرار بأيام مختارة من الأسبوع، أو الصيغة القديمة عند غياب
        // الأيام: يوم تاريخ الحجز نفسه لعدد الأسابيع المحدد
        [$dates, $repeatError] = $this->repeatDates(
            $data['booking_date'], $this->repeatParams($_POST));
        if ($repeatError !== '') {
            $this->rememberBookingInput();
            flash('bookings_msg', t($repeatError), 'alert alert-danger');
            redirect(url('bookings/index', ['week' => $data['booking_date']]));
            return;
        }
        $data['recurrence_group'] = count($dates) > 1
            ? 'bk-' . $this->currentUserId() . '-' . bin2hex(random_bytes(8)) : '';
        $statusesByDate = [];
        $approvalByDate = [];
        foreach ($dates as $date) {
            $occurrenceData = $data;
            $occurrenceData['booking_date'] = $date;
            $occurrenceData = $this->applyApprovalStatus($occurrenceData);
            $statusesByDate[$date] = $occurrenceData['status'];
            $approvalByDate[$date] = $occurrenceData;
            if ($date === $data['booking_date']) {
                $data = $occurrenceData;
            }
        }
        $pendingCount = count(array_filter(
            $statusesByDate, fn($status) => $status === 'pending'));
        $healthWarning = '';
        $chosenPlace = $this->visiblePlace($data['place_type'], (int)$data['place_id']);
        if ($chosenPlace !== null) {
            $healthWarning = $this->placeHealthWarning($chosenPlace);
        }
        $result = $this->bookingModel->createSeries($data, $dates, $statusesByDate, $approvalByDate);
        if (!$result['ok']) {
            $this->rememberBookingInput();
            if (!empty($result['conflicts'])) {
                // كل التعارضات مجموعة: أول ثلاثة بالاسم وعدد الباقي،
                // ولا يُحفظ أي حجز من السلسلة
                flash('bookings_msg', $this->conflictsMessage($result['conflicts']),
                    'alert alert-danger');
            } elseif (!empty($result['conflict'])) {
                flash('bookings_msg', $this->conflictMessage($result['conflict'], $result['date']),
                    'alert alert-danger');
            } else {
                flash('bookings_msg', t(!empty($result['waitlist_reserved']) ? 'bookings_waitlist_reserved' : (!empty($result['place_gone']) ? 'bookings_err_place_gone' : 'bookings_err_save')), 'alert alert-danger');
            }
            redirect(url('bookings/index', ['week' => $data['booking_date']]));
            return;
        }
        unset($_SESSION['booking_old_input']);
        // حدث إنشاء لكل حجز في السلسلة، لا للحجز الأول فقط
        $createdBookings = [];
        foreach (array_values((array)($result['ids'] ?? [])) as $i => $newId) {
            $occurrence = $data;
            $occurrence['booking_date'] = $dates[$i] ?? $data['booking_date'];
            $occurrence = $approvalByDate[$occurrence['booking_date']] ?? $occurrence;
            $occurrence['booking_date'] = $dates[$i] ?? $data['booking_date'];
            $occurrence['status'] = $statusesByDate[$occurrence['booking_date']]
                ?? $data['status'];
            $this->recordBookingHistory(
                (int)$newId, null, $occurrence, 'created');
            $created = $this->bookingModel->getById((int)$newId);
            if ($created) {
                $createdBookings[] = $created;
                if ((string)$created->status === 'pending') {
                    $this->recordBookingHistory(
                        (int)$newId, null, $created, 'approval_requested');
                }
            }
        }
        $this->notifyApprovalRequested($createdBookings);
        $label = $data['title'] . ' — ' . $data['place_name'];
        $this->log('create', (int)($result['ids'][0] ?? 0), $label,
            $data['booking_date'] . ' ' . substr($data['start_time'], 0, 5)
            . '-' . substr($data['end_time'], 0, 5)
            . (count($dates) > 1 ? ' × ' . count($dates) : ''));
        // حجز بمكان عليه صيانة: أصحابه غيري يوصلهم تنبيه، وأنا
        // شفت التحذير قبل الحفظ فما يوصلني بريد عن نفسي
        $this->syncBookingMaintenance(array_map('intval', (array)($result['ids'] ?? [])));
        $this->processWaitlistOffers();
        $createdMsg = $pendingCount > 0
            ? (count($dates) > 1
                ? t('bookings_msg_series_pending', [
                    'count' => count($dates), 'pending' => $pendingCount])
                : t('bookings_msg_created_pending'))
            : (count($dates) > 1
                ? t('bookings_created_series', ['count' => count($dates)])
                : t('bookings_created'));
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
        if (!$booking || !$this->bookingVisible($booking) || (!$this->canManage($booking) && !$this->canApproveBooking($booking))) {
            flash('bookings_msg', t('bookings_not_found'), 'alert alert-danger');
            redirect(url('bookings/index'));
            return;
        }
        // مسؤول القرار وحده لا يلغي حجز غيره المعلّق من نموذج
        // التعديل متجاوزاً سبب الرفض الإلزامي: الرفض من مسار
        // القرار، والإلغاء لصاحب الحجز والمدير/المشرف كما كان
        if ($this->isApproverOnlyEditor($booking)
            && Booking::normalizeStatus((string)($_POST['status'] ?? ''))
                === 'cancelled') {
            $this->rememberBookingInput();
            flash('bookings_msg', t('bookings_msg_approver_cancel_denied'),
                'alert alert-danger');
            redirect(url('bookings/index', ['edit' => $id]));
            return;
        }
        // edit_scope=series: هذا الحجز وحجوزات سلسلته التالية، بشرط
        // أن تكون كلها مرئية وقابلة للإدارة أو لقرار الموافقة؛
        // وبدون مجموعة تكرار يبقى التعديل على الحجز وحده كما كان
        $series = null;
        if ((($_POST['edit_scope'] ?? '') === 'series')
            && trim((string)($booking->recurrence_group ?? '')) !== '') {
            $series = $this->seriesOccurrences($booking, true);
            if ($series === null) {
                $this->rememberBookingInput();
                flash('bookings_msg', t('bookings_series_scope_denied'),
                    'alert alert-danger');
                redirect(url('bookings/index', ['edit' => $id]));
                return;
            }
        }
        [$data, $errorKey] = $this->readBookingInput($booking);
        if ($errorKey !== '') {
            $this->rememberBookingInput();
            flash('bookings_msg', t($errorKey), 'alert alert-danger');
            redirect(url('bookings/index', ['edit' => $id]));
            return;
        }
        if ($series !== null) {
            // إزاحة كل حجز تالٍ بالفرق نفسه بين تاريخ هذا الحجز
            // الأصلي والتاريخ المرسل، وتطبيق المكان والوقت والتفاصيل
            // والحالة المرسلة على السلسلة كلها دفعة واحدة
            $delta = $this->dateDeltaDays(
                substr((string)$booking->booking_date, 0, 10),
                $data['booking_date']);
            $rowsById = [];
            foreach ($series as $occurrence) {
                $row = $data;
                $row['booking_date'] = $this->shiftDate(
                    substr((string)$occurrence->booking_date, 0, 10), $delta);
                $row['created_by'] = (int)($occurrence->created_by ?? $data['created_by']);
                $rowsById[(int)$occurrence->id] = $this->applyApprovalStatus(
                    $row, $occurrence,
                    $this->approvalMaterialChange($occurrence, $row));
            }
            $result = $this->bookingModel->updateSeries($rowsById);
            if (!$result['ok']) {
                $this->rememberBookingInput();
                if (!empty($result['conflicts'])) {
                    flash('bookings_msg',
                        $this->conflictsMessage($result['conflicts']),
                        'alert alert-danger');
                } elseif (!empty($result['conflict'])) {
                    flash('bookings_msg', $this->conflictMessage(
                        $result['conflict'], (string)($result['date'] ?? $data['booking_date'])),
                        'alert alert-danger');
                } else {
                    flash('bookings_msg', t(!empty($result['waitlist_reserved']) ? 'bookings_waitlist_reserved' : (!empty($result['place_gone']) ? 'bookings_err_place_gone' : 'bookings_err_save')),
                        'alert alert-danger');
                }
                redirect(url('bookings/index', ['edit' => $id]));
                return;
            }
            unset($_SESSION['booking_old_input']);
            $seriesIds = array_map('intval', array_keys($rowsById));
            $afterById = [];
            $minDate = min(array_column($rowsById, 'booking_date'));
            foreach ($this->bookingModel->getSeries(
                (string)$booking->recurrence_group, $minDate) as $row) {
                if (isset($rowsById[(int)$row->id])) {
                    $afterById[(int)$row->id] = $row;
                }
            }
            // إشعار كل حجز تغيّر فعلياً، ومزامنة صيانة السلسلة كلها
            foreach ($series as $occurrence) {
                $after = $afterById[(int)$occurrence->id]
                    ?? $this->bookingModel->getById((int)$occurrence->id)
                    ?: $occurrence;
                $this->recordBookingHistory(
                    (int)$occurrence->id, $occurrence, $after);
                $this->afterApprovalTransition($occurrence, $after,
                    $this->approvalMaterialChange($occurrence,
                        $rowsById[(int)$occurrence->id] ?? []));
                $this->notifyBookingActualChange($occurrence, $after);
            }
            $this->syncBookingMaintenance($seriesIds);
            $this->processWaitlistOffers(array_map(
                fn($occurrence) => $this->freedSlot($occurrence), $series));
            $this->log('update', $id, $data['title'] . ' — ' . $data['place_name'],
                $data['booking_date'] . ' ' . substr($data['start_time'], 0, 5)
                . '-' . substr($data['end_time'], 0, 5) . ' (' . $data['status'] . ')'
                . ' × ' . count($seriesIds));
            $chosenPlace = $this->visiblePlace($data['place_type'], (int)$data['place_id']);
            $healthWarning = $chosenPlace !== null
                && in_array($data['status'], Booking::HOLDING_STATUSES, true)
                ? $this->placeHealthWarning($chosenPlace) : '';
            $pendingSeries = count(array_filter($rowsById,
                fn($row) => ($row['status'] ?? '') === 'pending'));
            flash('bookings_msg',
                ($pendingSeries > 0
                    ? t('bookings_msg_series_updated_pending', [
                        'count' => count($seriesIds), 'pending' => $pendingSeries])
                    : t('bookings_updated_series', ['count' => count($seriesIds)]))
                . ($healthWarning !== '' ? ' ' . $healthWarning . ' ' . t('bookings_warn_allowed') : ''),
                $healthWarning !== '' ? 'alert alert-warning' : 'alert alert-success');
            redirect(url('bookings/index', ['week' => $data['booking_date']]));
            return;
        }
        $materialChange = $this->approvalMaterialChange($booking, $data);
        $data['created_by'] = (int)($booking->created_by ?? $data['created_by']);
        $data = $this->applyApprovalStatus($data, $booking, $materialChange);
        $result = $this->bookingModel->update($id, $data);
        if (!$result['ok']) {
            $this->rememberBookingInput();
            if (!empty($result['conflict'])) {
                flash('bookings_msg', $this->conflictMessage($result['conflict'], $data['booking_date']),
                    'alert alert-danger');
            } else {
                flash('bookings_msg', t(!empty($result['waitlist_reserved']) ? 'bookings_waitlist_reserved' : (!empty($result['place_gone']) ? 'bookings_err_place_gone' : 'bookings_err_save')), 'alert alert-danger');
            }
            redirect(url('bookings/index', ['edit' => $id]));
            return;
        }
        unset($_SESSION['booking_old_input']);
        $after = $this->bookingModel->getById($id) ?: $booking;
        $this->recordBookingHistory($id, $booking, $after);
        $this->afterApprovalTransition($booking, $after, $materialChange);
        $this->notifyBookingActualChange($booking, $after);
        // مزامنة صيانة الحجز بمكانه وحالته بعد التعديل: تنبيه ما
        // عاد يأثر يسكّر، ومتأثر جديد يبلّغ أصحابه غيري، والمرسل
        // قبل ما ينعاد لو التعديل ما غيّر المكان أو الوقت
        $this->syncBookingMaintenance([$id]);
        $this->processWaitlistOffers([$this->freedSlot($booking)]);
        $this->log('update', $id, $data['title'] . ' — ' . $data['place_name'],
            $data['booking_date'] . ' ' . substr($data['start_time'], 0, 5)
            . '-' . substr($data['end_time'], 0, 5) . ' (' . $data['status'] . ')');
        $chosenPlace = $this->visiblePlace($data['place_type'], (int)$data['place_id']);
        $healthWarning = $chosenPlace !== null
            && in_array($data['status'], Booking::HOLDING_STATUSES, true)
            ? $this->placeHealthWarning($chosenPlace) : '';
        flash('bookings_msg', t($data['status'] === 'pending'
                ? 'bookings_msg_updated_pending' : 'bookings_updated')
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
        // cancel_scope=series: هذا الحجز وحجوزات سلسلته التالية،
        // بشرط أن تكون كلها مرئية وقابلة للإدارة؛ وبدون مجموعة
        // تكرار يبقى الإلغاء على الحجز وحده كما كان
        if ((($_POST['cancel_scope'] ?? '') === 'series')
            && trim((string)($booking->recurrence_group ?? '')) !== '') {
            $series = $this->seriesOccurrences($booking);
            if ($series === null) {
                flash('bookings_msg', t('bookings_series_scope_denied'),
                    'alert alert-danger');
                redirect(url('bookings/index',
                    ['week' => (string)$booking->booking_date]));
                return;
            }
            $beforeById = [];
            foreach ($series as $occurrence) {
                $beforeById[(int)$occurrence->id] = $occurrence;
            }
            // إلغاء ذري للمؤكدة منها: المتغيّرة فعلياً فقط تُبلَّغ
            $changedIds = $this->bookingModel->cancelSeries(
                array_map('intval', array_keys($beforeById)));
            if ($changedIds !== []) {
                $afterById = [];
                foreach ($this->bookingModel->getSeries(
                    (string)$booking->recurrence_group,
                    substr((string)$booking->booking_date, 0, 10)) as $row) {
                    $afterById[(int)$row->id] = $row;
                }
                $notifiedOther = false;
                foreach ($changedIds as $changedId) {
                    $before = $beforeById[$changedId] ?? $booking;
                    $cancelled = $afterById[$changedId]
                        ?? $this->bookingModel->getById($changedId)
                        ?: $before;
                    $this->recordBookingHistory(
                        $changedId, $before, $cancelled, 'cancelled');
                    // إغلاق تنبيهات صيانته وإشعار أصحابه غيري، لكل
                    // حجز انتقل فعلياً إلى ملغي في هذا الطلب
                    $this->safeMaintenance(function ($m) use ($changedId, $cancelled, $before) {
                        $m->resolveBookingAlerts($changedId);
                        $m->notifyBookingChange($cancelled, 'cancelled',
                            $this->currentUserId(), $before);
                    });
                    if (((int)($before->booked_by_user_id ?? 0) > 0
                            && (int)$before->booked_by_user_id !== $this->currentUserId())
                        || (int)($before->beneficiary_id ?? 0) > 0) {
                        $notifiedOther = true;
                    }
                }
                $this->processWaitlistOffers(array_map(
                    fn($changedId) => $this->freedSlot($beforeById[$changedId] ?? $booking),
                    $changedIds));
                $this->log('delete', $id, $this->bookingTitle($booking),
                    (string)$booking->booking_date . ' '
                    . substr((string)$booking->start_time, 0, 5)
                    . '-' . substr((string)$booking->end_time, 0, 5)
                    . ' × ' . count($changedIds));
                flash('bookings_msg',
                    t('bookings_cancelled_series', ['count' => count($changedIds)])
                    . ($notifiedOther ? ' ' . t('bookings_cancel_notified') : ''),
                    'alert alert-success');
            }
            redirect(url('bookings/index', ['week' => (string)$booking->booking_date]));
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
            $this->recordBookingHistory($id, $booking, $cancelled, 'cancelled');
            // إلغاء مع إشعار: أصحاب الحجز غيري يوصلهم جرس وبريد،
            // وتنبيهات صيانته تسكّر ويُكتم بريدها اللي ما انرسل
            $this->safeMaintenance(function ($m) use ($id, $cancelled, $booking) {
                $m->resolveBookingAlerts($id);
                $m->notifyBookingChange($cancelled, 'cancelled',
                    $this->currentUserId(), $booking);
            });
            $this->processWaitlistOffers([$this->freedSlot($booking)]);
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
     * نفس النوع (وحجز مكتب قديم إلى معمل/قاعة)، مكان مرئي لي،
     * وفحص تعارض داخل معاملة النقل.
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
            || !in_array((string)$booking->status, Booking::HOLDING_STATUSES, true)) {
            flash('bookings_msg', t('bookings_not_found'), 'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]));
            return;
        }
        $placeValue = trim((string)($_POST['place'] ?? ''));
        $type = '';
        $placeId = 0;
        if (preg_match('/^(lab|classroom):(\d+)$/', $placeValue, $m)) {
            $type = $m[1];
            $placeId = (int)$m[2];
        }
        $date = $this->validDate((string)($_POST['booking_date'] ?? ''));
        $start = $this->validTime((string)($_POST['start_time'] ?? ''));
        $end = $this->validTime((string)($_POST['end_time'] ?? ''));
        // النقل لنفس النوع بس، إلا حجز مكتب قديم فيُنقل لمعمل/قاعة فقط
        $originType = (string)$booking->place_type;
        $targetAllowed = $originType === 'office'
            ? Booking::isBookableType($type)
            : $type === $originType;
        if ($type === '' || !$targetAllowed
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
        if ($type === (string)$booking->place_type
            && $placeId === (int)$booking->place_id && $date === (string)$booking->booking_date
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
        $moveData = $this->applyApprovalStatus([
            'place_type' => $type,
            'place_id' => $placeId,
            'place_name' => (string)$place['name'],
            'campus' => (string)$place['campus'],
            'building' => $type === 'lab' ? '' : (string)$place['building'],
            'booking_date' => $date,
            'start_time' => $start . ':00',
            'end_time' => $end . ':00',
            'booked_by_user_id' => (int)($booking->booked_by_user_id ?? 0),
            'beneficiary_id' => (int)($booking->beneficiary_id ?? 0),
            'created_by' => (int)($booking->created_by ?? 0),
            'status' => 'confirmed',
        ], $booking, true);
        $result = $this->bookingModel->moveBooking($id, $moveData, $expected);
        if (!$result['ok']) {
            if (!empty($result['conflict'])) {
                flash('bookings_msg', $this->conflictMessage($result['conflict'], $date),
                    'alert alert-danger');
            } elseif (!empty($result['stale'])) {
                flash('bookings_msg', t('bookings_move_stale'), 'alert alert-warning');
            } else {
                flash('bookings_msg', t(!empty($result['waitlist_reserved']) ? 'bookings_waitlist_reserved' : (!empty($result['place_gone']) ? 'bookings_err_place_gone' : 'bookings_err_save')), 'alert alert-danger');
            }
            redirect(url('bookings/index', ['mine' => 1]));
            return;
        }
        $moved = $this->bookingModel->getById($id) ?: $booking;
        $this->recordBookingHistory($id, $booking, $moved,
            (string)$moved->status === 'pending'
                && ((string)$booking->status !== 'pending'
                    || $this->bookingApprovalStage($booking)
                        !== $this->bookingApprovalStage($moved))
                ? 'approval_requested' : 'moved');
        $this->afterApprovalTransition($booking, $moved, true);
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
        $this->processWaitlistOffers([$this->freedSlot($booking)]);
        $healthWarning = $this->placeHealthWarning($place);
        flash('bookings_msg', t('bookings_moved', [
                'place' => (string)$place['name'], 'date' => $date,
                'from' => $start, 'to' => $end,
            ]) . ((string)$moved->status === 'pending'
                ? ' ' . t('bookings_msg_updated_pending') : '')
                . ($healthWarning !== '' ? ' ' . $healthWarning : ''),
            $healthWarning !== '' ? 'alert alert-warning' : 'alert alert-success');
        redirect(url('bookings/index', ['week' => $date]));
    }
    public function approve()
    {
        $this->decideApproval(true);
    }

    public function reject()
    {
        $this->decideApproval(false);
    }

    /**
     * قرار موافقة لحجز معلّق أو سلسلته من هذا الحجز فصاعداً.
     * كل الحجوزات المعلّقة المستهدفة يجب أن تكون مرئية وقابلة
     * للقرار من المستخدم، وإلا توقف القرار كاملاً. الرفض يحتاج
     * سبباً، ويحرر الوقت لقائمة الانتظار فوراً.
     */
    private function decideApproval(bool $approve): void
    {
        if (!$this->requirePostCsrf(url('bookings/index', ['quick' => 'pending']))) {
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $booking = $id > 0 ? $this->bookingModel->getById($id) : null;
        if (!$booking || !$this->bookingVisible($booking)) {
            flash('bookings_msg', t('bookings_not_found'), 'alert alert-danger');
            redirect(url('bookings/index', ['quick' => 'pending']));
            return;
        }
        if ((string)$booking->status !== 'pending') {
            flash('bookings_msg', t('bookings_msg_approval_already_decided'),
                'alert alert-warning');
            redirect(url('bookings/index', ['week' => (string)$booking->booking_date]));
            return;
        }
        if (!$this->canApproveBooking($booking)) {
            flash('bookings_msg', t($this->isMine($booking)
                && !$this->isSuperAdminUser()
                ? 'bookings_msg_self_approve_denied'
                : 'bookings_msg_approval_not_allowed'), 'alert alert-danger');
            redirect(url('bookings/index', ['quick' => 'pending']));
            return;
        }
        $reason = mb_substr(trim((string)($_POST['approval_reason'] ?? '')), 0, 500);
        if (!$approve && $reason === '') {
            flash('bookings_msg', t('bookings_msg_reject_reason_required'),
                'alert alert-danger');
            redirect(url('bookings/index', ['quick' => 'pending']));
            return;
        }
        $targets = [$booking];
        if ((($_POST['approval_scope'] ?? '') === 'series')
            && trim((string)($booking->recurrence_group ?? '')) !== '') {
            $series = $this->bookingModel->getSeries(
                (string)$booking->recurrence_group,
                substr((string)$booking->booking_date, 0, 10));
            $targets = [];
            foreach ($series as $occurrence) {
                if ((string)$occurrence->status !== 'pending') {
                    continue;
                }
                if (!$this->canApproveBooking($occurrence)) {
                    flash('bookings_msg',
                        t('bookings_msg_approval_not_allowed'),
                        'alert alert-danger');
                    redirect(url('bookings/index', ['quick' => 'pending']));
                    return;
                }
                $targets[] = $occurrence;
            }
            if ($targets === []) {
                $targets = [$booking];
            }
        }
        $beforeById = [];
        foreach ($targets as $target) {
            $beforeById[(int)$target->id] = $target;
        }
        $changedIds = $this->bookingModel->decideApproval(
            array_map('intval', array_keys($beforeById)), $approve,
            $this->currentUserId(), $this->currentUserName(), $reason);
        if ($changedIds === []) {
            flash('bookings_msg', t('bookings_msg_approval_already_decided'),
                'alert alert-warning');
            redirect(url('bookings/index', ['quick' => 'pending']));
            return;
        }
        $freed = [];
        $pendingSectionCount = 0;
        $directDecisionCount = 0;
        foreach ($changedIds as $changedId) {
            $before = $beforeById[$changedId] ?? $booking;
            $after = $this->bookingModel->getById($changedId) ?: $before;
            $beforeStage = $this->bookingApprovalStage($before);
            $afterPendingSection = $approve
                && $beforeStage === 'direct_manager'
                && (string)$after->status === 'pending'
                && $this->bookingApprovalStage($after) === 'section';
            if ($beforeStage === 'direct_manager') {
                $directDecisionCount++;
            }
            if ($afterPendingSection) {
                $pendingSectionCount++;
            }
            $historyEvent = $afterPendingSection
                ? 'direct_approved'
                : (!$approve && $beforeStage === 'direct_manager'
                    ? 'direct_rejected'
                    : ($approve ? 'approved' : 'rejected'));
            $this->recordBookingHistory($changedId, $before, $after,
                $historyEvent, $reason);
            $this->safeMaintenance(fn($m) => $m->resolveApprovalRequests($changedId));
            if ($afterPendingSection) {
                $this->notifyApprovalRequested([$after]);
                $this->safeMaintenance(fn($m) => $m->notifyBookingChange(
                    $after, 'direct_approved', $this->currentUserId(), $before));
                $this->syncBookingMaintenance([$changedId]);
            } else {
                $this->safeMaintenance(function ($m) use ($approve, $after, $before) {
                    $m->notifyBookingChange($after,
                        $approve ? 'approved' : 'rejected',
                        $this->currentUserId(), $before);
                    if (!$approve) {
                        $m->resolveBookingAlerts((int)$after->id);
                    }
                });
                if ($approve) {
                    $this->syncBookingMaintenance([$changedId]);
                } else {
                    $freed[] = $this->freedSlot($before);
                }
            }
        }
        if ($freed !== []) {
            $this->processWaitlistOffers($freed);
        }
        // سبب القرار لا يُكتب في سجل الإجراءات العام: يبقى في
        // الحجز وسجلّه المحجوبين ببوابة الحقول الخاصة
        $logEvent = $pendingSectionCount > 0
            ? 'bookings_history_event_direct_approved'
            : (!$approve && $directDecisionCount > 0
                ? 'bookings_history_event_direct_rejected'
                : ($approve ? 'bookings_history_event_approved'
                    : 'bookings_history_event_rejected'));
        $this->log('update', $id, $this->bookingTitle($booking),
            t($logEvent)
            . (count($changedIds) > 1 ? ' × ' . count($changedIds) : ''));
        if ($pendingSectionCount > 0) {
            flash('bookings_msg', count($changedIds) > 1
                ? t('bookings_msg_direct_approved_count_pending_section',
                    ['count' => count($changedIds)])
                : t('bookings_msg_direct_approved_pending_section'),
                'alert alert-success');
        } else {
            flash('bookings_msg', count($changedIds) > 1
                ? t($approve ? 'bookings_msg_approved_count'
                    : 'bookings_msg_rejected_count', ['count' => count($changedIds)])
                : t($approve ? 'bookings_msg_approved' : 'bookings_msg_rejected'),
                'alert alert-success');
        }
        redirect(url('bookings/index', $approve && $pendingSectionCount === 0
            ? ['week' => (string)$booking->booking_date]
            : ['quick' => 'pending']));
    }

    /** الانضمام لقائمة الانتظار من نموذج الحجز عند تعارض الوقت. */
    public function waitlistJoin()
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
        [$dates, $repeatError] = $this->repeatDates(
            $data['booking_date'], $this->repeatParams($_POST));
        if ($repeatError !== '') {
            $this->rememberBookingInput();
            flash('bookings_msg', t($repeatError), 'alert alert-danger');
            redirect(url('bookings/index', ['week' => $data['booking_date']]));
            return;
        }
        $this->processWaitlistOffers();
        $result = $this->bookingModel->joinWaitlist(
            $data, $dates, $this->currentUserId());
        if (!empty($result['entries'])) {
            $positions = array_map(
                fn($entry) => (int)($entry->position ?? 1), $result['entries']);
            $message = count($result['entries']) > 1
                ? t('bookings_waitlist_joined_series', [
                    'count' => count($result['entries'])])
                : t('bookings_waitlist_joined', [
                    'position' => $positions[0] ?? 1]);
            if (!empty($result['available'])) {
                $message .= ' ' . t('bookings_waitlist_some_available', [
                    'count' => count($result['available'])]);
            }
            $first = $result['entries'][0];
            $this->log('create', (int)$first->id,
                $data['title'] . ' — ' . $data['place_name'],
                t('bookings_waitlist_log_joined', [
                    'date' => substr((string)$first->booking_date, 0, 10),
                    'from' => substr((string)$first->start_time, 0, 5),
                    'to' => substr((string)$first->end_time, 0, 5),
                    'count' => count($result['entries']),
                ]));
            flash('bookings_msg', $message, 'alert alert-success');
            redirect(url('bookings/index', ['mine' => 1]) . '#booking-waitlist');
            return;
        }
        $this->rememberBookingInput();
        if (!empty($result['available'])) {
            flash('bookings_msg', t('bookings_waitlist_available_now'),
                'alert alert-info');
        } elseif (!empty($result['own'])) {
            flash('bookings_msg', t('bookings_waitlist_own_booking'),
                'alert alert-warning');
        } elseif (!empty($result['past'])) {
            flash('bookings_msg', t('bookings_waitlist_past'),
                'alert alert-danger');
        } else {
            flash('bookings_msg', t(!empty($result['place_gone'])
                ? 'bookings_err_place_gone' : 'bookings_err_save'),
                'alert alert-danger');
        }
        redirect(url('bookings/index', ['week' => $data['booking_date']]));
    }

    /** مغادرة قائمة الانتظار، وترقية المنتظر التالي فوراً إن كان العرض لي. */
    public function waitlistLeave()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $entry = $this->bookingModel->leaveWaitlist($id, $this->currentUserId());
        if (!$entry) {
            flash('bookings_msg', t('bookings_waitlist_not_found'),
                'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]) . '#booking-waitlist');
            return;
        }
        $this->log('delete', $id,
            (string)$entry->title . ' — ' . (string)$entry->place_name,
            t('bookings_waitlist_log_left', [
                'date' => substr((string)$entry->booking_date, 0, 10),
                'from' => substr((string)$entry->start_time, 0, 5),
                'to' => substr((string)$entry->end_time, 0, 5),
            ]));
        $this->processWaitlistOffers([$this->freedSlot($entry)]);
        flash('bookings_msg', t('bookings_waitlist_left'), 'alert alert-success');
        redirect(url('bookings/index', ['mine' => 1]) . '#booking-waitlist');
    }

    /** تأكيد الوقت المعروض من قائمة الانتظار بنقرة واحدة. */
    public function waitlistClaim()
    {
        if (!$this->requirePostCsrf()) {
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $entry = $this->bookingModel->getWaitlist($id);
        if (!$entry || (int)$entry->user_id !== $this->currentUserId()) {
            flash('bookings_msg', t('bookings_waitlist_not_found'),
                'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]) . '#booking-waitlist');
            return;
        }
        // الصلاحية والنطاق الحاليان، لا وقت الانضمام فقط؛ والمحاضر
        // لا يؤكد إلا طلبه هو لأن الطلب مربوط بالمستخدم الحالي
        if (!$this->canCreateType((string)$entry->place_type)
            || $this->visiblePlace((string)$entry->place_type,
                (int)$entry->place_id) === null) {
            flash('bookings_msg', t((string)$entry->place_type === 'office'
                ? 'bookings_waitlist_office_legacy_note'
                : 'bookings_waitlist_scope_denied'),
                'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]) . '#booking-waitlist');
            return;
        }
        $claimData = [
            'place_type' => (string)$entry->place_type,
            'place_id' => (int)$entry->place_id,
            'booking_date' => substr((string)$entry->booking_date, 0, 10),
            'start_time' => (string)$entry->start_time,
            'end_time' => (string)$entry->end_time,
            'booked_by_user_id' => (int)($entry->booked_by_user_id ?? 0),
            'beneficiary_id' => (int)($entry->beneficiary_id ?? 0),
            'created_by' => $this->currentUserId(),
            'status' => 'confirmed',
        ];
        $claimData = $this->applyApprovalStatus($claimData);
        $result = $this->bookingModel->claimWaitlist(
            $id, $this->currentUserId(), $claimData);
        if (empty($result['ok'])) {
            $this->processWaitlistOffers([$this->freedSlot($entry)]);
            $message = match ((string)($result['error'] ?? '')) {
                'conflict' => t('bookings_waitlist_claim_conflict'),
                'place_gone' => t('bookings_err_place_gone'),
                'expired' => t('bookings_waitlist_offer_expired'),
                default => t('bookings_err_save'),
            };
            flash('bookings_msg', $message, 'alert alert-danger');
            redirect(url('bookings/index', ['mine' => 1]) . '#booking-waitlist');
            return;
        }
        $bookingId = (int)$result['booking_id'];
        $claimed = $this->bookingModel->getById($bookingId);
        if ($claimed) {
            $this->recordBookingHistory(
                $bookingId, null, $claimed, 'waitlist_claimed');
            if ((string)$claimed->status === 'pending') {
                $this->recordBookingHistory(
                    $bookingId, null, $claimed, 'approval_requested');
                $this->notifyApprovalRequested([$claimed]);
            }
        }
        $this->log('create', $bookingId,
            (string)$entry->title . ' — ' . (string)$entry->place_name,
            t('bookings_waitlist_log_claimed', [
                'date' => substr((string)$entry->booking_date, 0, 10),
                'from' => substr((string)$entry->start_time, 0, 5),
                'to' => substr((string)$entry->end_time, 0, 5),
            ]));
        $this->syncBookingMaintenance([$bookingId]);
        $this->processWaitlistOffers();
        flash('bookings_msg', t(($claimed && (string)$claimed->status === 'pending')
            ? 'bookings_waitlist_claimed_pending' : 'bookings_waitlist_claimed', [
            'place' => (string)$entry->place_name,
            'date' => substr((string)$entry->booking_date, 0, 10),
            'from' => substr((string)$entry->start_time, 0, 5),
            'to' => substr((string)$entry->end_time, 0, 5),
        ]), 'alert alert-success');
        redirect(url('bookings/index', [
            'week' => substr((string)$entry->booking_date, 0, 10)]));
    }

}
