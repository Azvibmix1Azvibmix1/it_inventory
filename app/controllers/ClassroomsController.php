<?php

if (!class_exists('Classroom') && defined('APPROOT') && is_file(APPROOT . '/models/Classroom.php')) {
    require_once APPROOT . '/models/Classroom.php';
}
if (!class_exists('ActionLog') && defined('APPROOT') && is_file(APPROOT . '/models/ActionLog.php')) {
    require_once APPROOT . '/models/ActionLog.php';
}

class ClassroomsController extends Controller
{
    private $roomModel;
    private $locationModel = null;
    private $allowedLocsCache = false; // false = لم يُحسب بعد

    /**
     * وضع الصفحة من المسار: classrooms/* قاعات دراسية بصلاحيات
     * classrooms.*، وplaces/* مستودعات ومكاتب بصلاحيات
     * warehouses_offices.*. نفس الجدول والواجهات، والنوع مفروض
     * بالحارس والحفظ فما يختلطان.
     */
    private function isPlaces(): bool
    {
        $page = strtolower(trim(str_replace('\\', '/', (string)($_GET['page'] ?? '')), '/'));
        return $page === 'places' || str_starts_with($page, 'places/');
    }

    private function routeBase(): string
    {
        return $this->isPlaces() ? 'places' : 'classrooms';
    }

    private function permModule(): string
    {
        return $this->isPlaces() ? 'warehouses_offices' : 'classrooms';
    }

    private function perm(string $action): string
    {
        return $this->permModule() . '.' . $action;
    }

    /** أنواع الأماكن بهذا الوضع */
    private function modePlaceTypes(): array
    {
        return $this->isPlaces() ? Classroom::WAREHOUSE_OFFICE_TYPES : ['classroom'];
    }

    /**
     * الأنواع المعروضة فعلياً: بوضع المستودعات والمكاتب فلتر
     * ?place_type=warehouse|office يضيّق العرض والتصدير والطباعة.
     */
    private function selectedPlaceTypes(): array
    {
        if ($this->isPlaces()) {
            $type = mb_strtolower(trim((string)($_GET['place_type'] ?? '')));
            if (in_array($type, Classroom::WAREHOUSE_OFFICE_TYPES, true)) {
                return [$type];
            }
        }
        return $this->modePlaceTypes();
    }

    /** بيانات مشتركة للواجهات: الوضع ومساره ووحدة صلاحياته */
    private function modeViewData(): array
    {
        return [
            'mode'        => $this->isPlaces() ? 'places' : 'classrooms',
            'route_base'  => $this->routeBase(),
            'perm_module' => $this->permModule(),
            'place_type_filter' => $this->isPlaces()
                ? (count($this->selectedPlaceTypes()) === 1 ? $this->selectedPlaceTypes()[0] : '')
                : '',
        ];
    }

    /** مفتاح معاينة الاستيراد بالجلسة، منفصل لكل وضع */
    private function importPreviewKey(): string
    {
        return $this->isPlaces() ? 'places_import_preview' : 'classrooms_import_preview';
    }

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('view'), 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }
        $this->roomModel = new Classroom();
    }

    private function log(string $type, ?int $id, string $name, string $note): void
    {
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => $this->permModule(),
                'action_type' => $type,
                'item_id'     => $id,
                'item_name'   => $name,
                'note'        => $note,
            ]);
        }
    }

    /** نطاق الدور الخام: mode (all|locations|own) + جذور المواقع المحددة */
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
            // فشل قراءة النطاق: إغلاق لا فتح
            return ['mode' => 'locations', 'location_ids' => []];
        }
    }

    /**
     * نطاق مواقع القاعات: null = الكل | [] = لا شيء | [ids] = مواقع محددة وفروعها.
     * وضع «عهدتي فقط» (own) نطاق أصول/تذاكر شخصية، والمعامل لا تطبقه؛
     * فلا يخفي القاعات عن فني عنده عرض/تعديل. التقييد يكون فقط عند
     * اختيار مواقع محددة صراحة، ويشمل قاعات مبنى مصرح به.
     */
    private function allowedLocs(): ?array
    {
        if ($this->allowedLocsCache !== false) {
            return $this->allowedLocsCache;
        }
        $result = $this->computeAllowedLocs();
        $this->allowedLocsCache = $result;
        return $result;
    }

    private function computeAllowedLocs(): ?array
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
        $extra = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? [], $this->modePlaceTypes());
        return array_values(array_unique(array_merge(array_map('intval', $allowed), $extra)));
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
        // قاعة لم تُزامن بعد أو موقعها خارج التوسيع: يكفي أن مقرها
        // أو مبنى/قاعة تحته داخل النطاق (نطاق على مستوى مبنى)
        return $this->roomModel->campusHasAllowedLocation((string)($room->campus ?? ''), $allowed)
            && $this->buildingMatchesScope($room, $allowed);
    }

    /**
     * لقاعة موقعها ليس داخل التوسيع: إن كان النطاق على مستوى مبنى
     * فلا تظهر إلا قاعات نفس المبنى، وإن كان جذر المقر مصرحاً فالكل.
     */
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
        // مبنى مصرح: allowedLocs أضافت مواقع قاعاته المطابقة أصلاً،
        // فوصولنا هنا يعني مبنى مختلفاً أو قاعة غير مزامنة بمبنى غير مطابق
        if ($locId > 0) {
            return false;
        }
        $scope = $this->roleScope();
        $matched = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? [], $this->modePlaceTypes());
        return $matched === [] && trim((string)($room->building ?? '')) === '';
    }

    /**
     * هل يحق للمستخدم إنشاء/نقل/استيراد قاعة لهذي الوجهة بدقة
     * المقر+المبنى؟ نطاق مبنى 1 ما يفتح مبنى 19 بنفس المقر.
     * $existing لقاعة قائمة تبقى بمكانها (نطاق على قاعتها بعينها).
     */
    private function destinationInScope(string $campus, string $building, $existing = null): bool
    {
        return $this->roomModel->writeDestinationInScope(
            $campus, $building, $this->allowedLocs(), $existing);
    }

    /** وجهة استيراد: القائمة بنفس الهوية تمر إن بقيت بمكانها المصرح */
    private function importDestinationInScope(string $campus, string $building, string $name): bool
    {
        if ($this->allowedLocs() === null) {
            return true;
        }
        // مقر مجهول: خطوة الربط بالمعاينة تختاره، وفحص النطاق
        // الحقيقي وقت الحفظ على المقر المختار، فلا يضيع الصف قبلها
        if (trim($campus) === '') {
            return true;
        }
        if ($this->destinationInScope($campus, $building)) {
            return true;
        }
        // أي نوع بنفس الهوية: إعادة التصنيف بالاستيراد تبقى بمكانها
        $existing = $this->roomModel->findByCampusBuildingName(
            $campus, $building, $name, Classroom::PLACE_TYPES);
        return $existing !== null && $this->destinationInScope($campus, $building, $existing);
    }

    /**
     * أنواع أماكن يقدر المستخدم يستوردها فعلياً بصلاحياته: ملف
     * مختلط (حصر عسفان) بيد من عنده الصلاحيتين يدخل كاملاً، ومن
     * عنده وحدة واحدة تدخل أنواعها بس والباقي يتخطى بالمعاينة.
     */
    private function importablePlaceTypes(): array
    {
        $types = [];
        if (!function_exists('can') || can('classrooms.create')) {
            $types[] = 'classroom';
        }
        if (!function_exists('can') || can('warehouses_offices.create')) {
            $types[] = 'warehouse';
            $types[] = 'office';
        }
        return $types;
    }

    /** وحدة صلاحيات نوع مكان: قاعة قسم، ومستودع/مكتب قسم ثانٍ */
    private function placeTypeModule(string $placeType): string
    {
        return Classroom::normalizePlaceType($placeType) === 'classroom'
            ? 'classrooms' : 'warehouses_offices';
    }

    /**
     * تعديل مكان قائم بالاستيراد (تحديث أو إعادة تصنيف) يحتاج
     * صلاحية تعديل قسمه، مو إنشاء بس: الإنشاء وحده ما يفتح
     * تعديل أماكن قسم ثانٍ ولا دهس بيانات قائمة بإعادة الرفع.
     */
    private function canEditPlaceType(string $placeType): bool
    {
        return !function_exists('can')
            || can($this->placeTypeModule($placeType) . '.edit');
    }

    private function canViewPlaceType(string $placeType): bool
    {
        return !function_exists('can')
            || can($this->placeTypeModule($placeType) . '.view');
    }

    private function importUserId(): int
    {
        return (int)($_SESSION['user_id'] ?? 0);
    }

    /** معامل قائمة تطابق هوية مكان (مقر+مبنى+رقم)، وإلا قائمة فارغة */
    private function duplicateLabsFor(string $campus, string $building, string $name): array
    {
        if (!class_exists('Location')
            || !method_exists('Location', 'findLabsMatchingPlace')) {
            return [];
        }
        try {
            // نموذج واحد لكل الطلب: كاش هويات المعامل يعيش عليه،
            // ففحص 87 قاعة ما يعيد جلب المعامل والمواقع 87 مرة
            if ($this->locationModel === null) {
                $this->locationModel = new Location();
            }
            $matches = $this->locationModel->findLabsMatchingPlace($campus, $building, $name);
            return is_array($matches) ? array_values($matches) : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    /** نوع مستودع/مكتب صريح من الاسم أو ملاحظة النوع (STORE/لوبي...) */
    private function inferredImportPlaceType(string $name, string $notes = ''): ?string
    {
        if (class_exists('Location')
            && method_exists('Location', 'inferredWarehouseOfficeType')) {
            try {
                $inferred = Location::inferredWarehouseOfficeType($name, $notes);
                if (in_array($inferred, Classroom::WAREHOUSE_OFFICE_TYPES, true)) {
                    return $inferred;
                }
            } catch (Throwable $e) {}
        }
        [$detected, $explicit] = $this->detectImportPlaceType($name);
        return $explicit && in_array($detected, Classroom::WAREHOUSE_OFFICE_TYPES, true)
            ? $detected : null;
    }

    /**
     * إجراء صف الاستيراد الافتراضي: قاعة لها معمل قائم بنفس الهوية
     * تتخطى وترتبط بمعملها (ما تنشأ قاعة مكررة)، وSTORE مستودع
     * واللوبي مكتب، والباقي نوعه المقروء من الملف كما هو.
     */
    private function importDefaultAction(array $roomData, array $duplicateLabs): string
    {
        $parsedType = Classroom::normalizePlaceType(
            (string)($roomData['place_type'] ?? 'classroom'));
        if ($parsedType === 'classroom' && $duplicateLabs !== []) {
            return 'skip';
        }
        $inferred = $this->inferredImportPlaceType(
            (string)($roomData['name'] ?? ''), (string)($roomData['notes'] ?? ''));
        if ($inferred !== null) {
            return $inferred;
        }
        return $parsedType;
    }

    /** اسم معمل موحد من صف استيراد: «قاعة 9» بمبنى 8 = «مبنى 8 - معمل 9» */
    private function labNameForImport(array $roomData): string
    {
        $name = trim((string)($roomData['name'] ?? ''));
        $building = trim((string)($roomData['building'] ?? ''));
        $number = (class_exists('Location')
            && method_exists('Location', 'placeRoomNumber'))
            ? Location::placeRoomNumber($name) : null;
        if ($number !== null) {
            $clean = 'معمل ' . $number;
        } else {
            $clean = preg_replace('/^(?:قاعة|قاعه)\s+/u', 'معمل ', $name) ?? $name;
            $clean = preg_replace('/^(?:classroom|room)\s+/iu', 'Lab ', $clean) ?? $clean;
        }
        if ($building === '') {
            return mb_substr($clean, 0, 190);
        }
        $full = class_exists('Lab')
            ? Lab::canonicalName($clean, $building)
            : $building . ' - ' . $clean;
        return mb_substr(trim($full), 0, 190);
    }

    /** ملخص صف الحصر المحفوظ بملاحظات معمل منشأ من الاستيراد */
    private function importLabNotes(array $roomData): string
    {
        $lines = ['أُنشئ من استيراد حصر: '
            . trim((string)($roomData['campus'] ?? '') . ' — '
                . (string)($roomData['building'] ?? '') . ' — '
                . (string)($roomData['name'] ?? ''), ' —')];
        if ((int)($roomData['capacity'] ?? 0) > 0) {
            $lines[] = 'السعة بالحصر: ' . (int)$roomData['capacity'];
        }
        if (trim((string)($roomData['notes'] ?? '')) !== '') {
            $lines[] = 'ملاحظات الحصر: ' . trim((string)$roomData['notes']);
        }
        foreach ((array)($roomData['items'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            $parts = [Classroom::itemTypeLabel((string)($item['item_type'] ?? ''))
                . ' × ' . max(1, (int)($item['quantity'] ?? 1))];
            foreach (['brand_model', 'serial', 'notes'] as $field) {
                if (trim((string)($item[$field] ?? '')) !== '') {
                    $parts[] = trim((string)$item[$field]);
                }
            }
            $lines[] = '• ' . implode(' · ', $parts);
        }
        return mb_substr(implode("\n", $lines), 0, 4000);
    }

    /**
     * تنفيذ إجراء «معمل» لصف استيراد. يرجع [الحالة, معرف المعمل]:
     * linked معمل قائم فتخطينا بلا قاعة، created أنشأناه وزامنا
     * موقعه، no_permission/out_of_scope/failed تخطينا وانحسب.
     */
    private function createLabFromImport(array $roomData): array
    {
        $campus = (string)($roomData['campus'] ?? '');
        $building = (string)($roomData['building'] ?? '');
        $matches = $this->duplicateLabsFor(
            $campus, $building, (string)($roomData['name'] ?? ''));
        if ($matches !== []) {
            return ['linked', (int)($matches[0]['id'] ?? 0)];
        }
        if (!class_exists('Lab')) {
            return ['failed', 0];
        }
        $labModel = new Lab();
        $labName = $this->labNameForImport($roomData);
        try {
            $existing = $labModel->findByCampusName($campus, $labName);
        } catch (Throwable $e) {
            $existing = null;
        }
        if ($existing) {
            return ['linked', (int)$existing->id];
        }
        if (function_exists('can') && !can('labs.create')) {
            return ['no_permission', 0];
        }
        // وجهة المعمل الجديد داخل نطاق مواقع المستخدم بدقة المبنى
        if (!$this->destinationInScope($campus, $building)) {
            return ['out_of_scope', 0];
        }
        try {
            $labId = $labModel->create([
                'name' => $labName,
                'campus' => $campus,
                'notes' => $this->importLabNotes($roomData),
            ]);
            $labModel->syncLocation($labId,
                class_exists('Location') && Location::canMaintainBuildingTree());
            if ($this->locationModel !== null
                && method_exists($this->locationModel, 'clearDuplicateLabCache')) {
                $this->locationModel->clearDuplicateLabCache();
            }
            return ['created', $labId];
        } catch (Throwable $e) {
            // سباق/تكرار اسم: لو ظهر المعمل فهو ارتباط لا إنشاء ثانٍ
            try {
                $existing = $labModel->findByCampusName($campus, $labName);
            } catch (Throwable $ignored) {
                $existing = null;
            }
            return $existing ? ['linked', (int)$existing->id] : ['failed', 0];
        }
    }

    /** هل هوية مكان قائم ما تغيرت بالتعديل (مقر ومبنى واسم/رقم)؟ */
    private function samePlaceIdentity($before, array $data): bool
    {
        if (!$before) {
            return false;
        }
        $beforeCampus = trim((string)($before->campus ?? ''));
        $newCampus = trim((string)($data['campus'] ?? ''));
        $campusSame = $beforeCampus === $newCampus
            || (class_exists('Location') && method_exists('Location', 'campusesMatch')
                && Location::campusesMatch($beforeCampus, $newCampus));
        if (!$campusSame) {
            return false;
        }
        [$beforeBuilding, $beforeName] = Classroom::normalizeIdentity(
            (string)($before->building ?? ''), (string)($before->name ?? ''));
        [$newBuilding, $newName] = Classroom::normalizeIdentity(
            (string)($data['building'] ?? ''), (string)($data['name'] ?? ''));
        $buildingSame = $beforeBuilding === $newBuilding
            || (class_exists('Location')
                && Location::buildingNamesMatch($beforeBuilding, $newBuilding));
        if (!$buildingSame) {
            return false;
        }
        if (class_exists('Location') && method_exists('Location', 'placeRoomNumber')) {
            $beforeNumber = Location::placeRoomNumber($beforeName);
            $newNumber = Location::placeRoomNumber($newName);
            if ($beforeNumber !== null && $newNumber !== null) {
                return $beforeNumber === $newNumber;
            }
        }
        $norm = static fn(string $v): string =>
            mb_strtolower(trim(preg_replace('/\s+/u', ' ', $v) ?? $v));
        return $norm($beforeName) === $norm($newName);
    }

    /**
     * فهرس الأماكن القائمة لمعاينة الاستيراد: استعلام واحد وخريطة
     * هوية (مقر+مفتاح مبنى+اسم نظيف)، بدل استعلام لكل صف.
     */
    private function importExistingPlacesIndex(): array
    {
        $index = [];
        if (!method_exists($this->roomModel, 'getAllPlacesForImport')) {
            return $index;
        }
        foreach ($this->roomModel->getAllPlacesForImport() as $row) {
            [$rowBuilding, $rowName] = Classroom::normalizeIdentity(
                (string)($row->building ?? ''), (string)($row->name ?? ''));
            $buildingKey = class_exists('Location')
                ? Location::buildingKey($rowBuilding)
                : mb_strtolower(trim($rowBuilding));
            $key = mb_strtolower(trim((string)($row->campus ?? '')))
                . "\0" . $buildingKey . "\0" . $rowName;
            $index[$key][] = $row;
        }
        return $index;
    }

    /** مكان قائم من فهرس المعاينة، بنفس تفضيل findByCampusBuildingName */
    private function importExistingPlace(
        array $index, string $campus, string $building, string $name, array $placeTypes
    ) {
        [$normalizedBuilding, $normalizedName] =
            Classroom::normalizeIdentity($building, $name);
        $buildingKey = class_exists('Location')
            ? Location::buildingKey($normalizedBuilding)
            : mb_strtolower(trim($normalizedBuilding));
        $key = mb_strtolower(trim($campus)) . "\0" . $buildingKey
            . "\0" . $normalizedName;
        $matches = [];
        foreach ((array)($index[$key] ?? []) as $row) {
            if (in_array(Classroom::normalizePlaceType(
                (string)($row->place_type ?? 'classroom')), $placeTypes, true)) {
                $matches[] = $row;
            }
        }
        if ($matches === []) {
            return null;
        }
        usort($matches, static function ($a, $b) use ($normalizedBuilding, $normalizedName) {
            $score = static function ($r) use ($normalizedBuilding, $normalizedName) {
                [$rowBuilding, $rowName] = Classroom::normalizeIdentity(
                    (string)($r->building ?? ''), (string)($r->name ?? ''));
                return [
                    $rowBuilding === $normalizedBuilding
                        && $rowName === trim((string)($r->name ?? '')) ? 0 : 1,
                    (int)$r->id,
                ];
            };
            return $score($a) <=> $score($b);
        });
        return $matches[0];
    }

    /**
     * مجموعات ربط المعاينة: كل مقر+مبنى أصلي بالملف مجموعة وحدة
     * (ورقة الحصر مبنى، والملف العادي مقر/مبنى)، ولكل مجموعة
     * مقر ومبنى ونوع افتراضي يقدر المستخدم يأكده أو يغيّره،
     * فوق قرار كل صف. الربط المحفوظ يعبّيها مسبقاً لو وجهته
     * داخل نطاق مواقع المستخدم، وإلا يظهر محظوراً وما ينطبق.
     * يعلّق كل صف بـimport_group ويرجع [الصفوف, المجموعات].
     */
    private function buildImportGroups(array $parsedList, array $patterns): array
    {
        $mappings = [];
        if ($patterns !== [] && class_exists('ImportMapping')) {
            try {
                $mappings = (new ImportMapping())->findForPatterns(
                    $patterns, $this->importUserId());
            } catch (Throwable $e) {
                $mappings = [];
            }
        }
        $groups = [];
        $groupIdsByKey = [];
        foreach ($parsedList as &$roomData) {
            $campus = trim((string)($roomData['campus'] ?? ''));
            $building = trim((string)($roomData['building'] ?? ''));
            $groupKey = class_exists('ImportMapping')
                ? ImportMapping::groupKey($campus, $building)
                : $campus . '|' . $building;
            if (!isset($groupIdsByKey[$groupKey])) {
                $gid = count($groups);
                $groupIdsByKey[$groupKey] = $gid;
                $groups[$gid] = [
                    'id' => $gid,
                    'group_key' => $groupKey,
                    'campus' => $campus,
                    'building' => $building,
                    'census' => !empty($roomData['census']),
                    'rows' => 0,
                    'mapped_campus' => '',
                    'mapped_building' => '',
                    'mapped_action' => '',
                    'mapping_pattern' => '',
                    'mapping_blocked_scope' => false,
                ];
            }
            $gid = $groupIdsByKey[$groupKey];
            $groups[$gid]['rows']++;
            if (!empty($roomData['census'])) {
                $groups[$gid]['census'] = true;
            }
            $roomData['import_group'] = $gid;
        }
        unset($roomData);
        foreach ($groups as $gid => $group) {
            // مطابقة مجموعة بعينها بس: ربط عام (مفتاح فارغ/*) ما
            // ينطبق على كل مجموعة بالملف
            $mapping = null;
            foreach ($mappings as $candidate) {
                if (trim((string)($candidate->group_key ?? ''))
                        === $group['group_key']
                    && $group['group_key'] !== '') {
                    $mapping = $candidate;
                    break;
                }
            }
            if (!$mapping) {
                continue;
            }
            $mappedCampus = trim((string)($mapping->campus ?? ''));
            $mappedBuilding = trim((string)($mapping->building ?? ''));
            $mappedAction = mb_strtolower(trim((string)($mapping->default_action ?? '')));
            if (!in_array($mappedAction,
                ['skip', 'lab', 'classroom', 'warehouse', 'office'], true)) {
                $mappedAction = '';
            }
            // ربط عام بس وجهته لازم داخل نطاق هالمستخدم، وإلا
            // ما ينطبق صامتاً على مقر ما يقدر يوصل له
            if ($mappedCampus !== '' && !$this->destinationInScope(
                $mappedCampus,
                $mappedBuilding !== '' ? $mappedBuilding : $group['building'])) {
                $groups[$gid]['mapping_blocked_scope'] = true;
                $groups[$gid]['mapping_pattern'] = (string)($mapping->pattern_key ?? '');
                continue;
            }
            $groups[$gid]['mapped_campus'] = $mappedCampus;
            $groups[$gid]['mapped_building'] = $mappedBuilding;
            $groups[$gid]['mapped_action'] = $mappedAction;
            $groups[$gid]['mapping_pattern'] = (string)($mapping->pattern_key ?? '');
        }
        return [$parsedList, array_values($groups)];
    }

    /** مقر/مبنى فعليان لصف بالمعاينة بعد الربط المحفوظ */
    private function importEffectivePlace(array $roomData, array $groups): array
    {
        $group = $groups[(int)($roomData['import_group'] ?? -1)] ?? [];
        $campus = trim((string)($group['mapped_campus'] ?? '')) !== ''
            ? trim((string)$group['mapped_campus'])
            : trim((string)($roomData['campus'] ?? ''));
        $building = trim((string)($group['mapped_building'] ?? '')) !== ''
            ? trim((string)$group['mapped_building'])
            : trim((string)($roomData['building'] ?? ''));
        return [$campus, $this->normalizeImportBuilding($building)];
    }

    /** ربط محفوظ وجهته داخل النطاق ينقذ صفاً مقره المكتشف برا النطاق */
    private function importMappingRescuesScope(
        string $campus, string $building, array $mappings
    ): bool {
        $groupKey = class_exists('ImportMapping')
            ? ImportMapping::groupKey($campus, $building)
            : $campus . '|' . $building;
        foreach ($mappings as $mapping) {
            if ($groupKey === ''
                || trim((string)($mapping->group_key ?? '')) !== $groupKey) {
                continue;
            }
            $mappedCampus = trim((string)($mapping->campus ?? ''));
            $mappedBuilding = trim((string)($mapping->building ?? ''));
            if ($mappedCampus !== '' && $this->destinationInScope(
                $mappedCampus,
                $mappedBuilding !== '' ? $mappedBuilding : $building)) {
                return true;
            }
        }
        return false;
    }

    private function guardRoom(int $id)
    {
        $room = $this->roomModel->getById($id);
        // نوع المكان لازم يطابق الوضع: مستودع بمسار القاعات (والعكس)
        // يتعامل كأنه مو موجود، فلا يتسرب بين الصفحتين والصلاحيتين
        if (!$room
            || !in_array(Classroom::normalizePlaceType((string)($room->place_type ?? 'classroom')),
                         $this->modePlaceTypes(), true)
            || !$this->roomInScope($room)) {
            flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_not_found' : 'msg_classrooms_not_found'), 'alert alert-danger');
            redirect(url($this->routeBase() . '/index'));
            return null;
        }
        return $room;
    }

    private function requirePostCsrf(?string $back = null): bool
    {
        $back = $back ?? ($this->routeBase() . '/index');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url($back));
            return false;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url($back));
        }
        return true;
    }

    public function index()
    {
        // فتح الصفحة لا يزامن كل المقرات إلا بإذن صيانة شجرة
        // المباني (تعديل+حذف مواقع ونطاق غير مقيد)؛ صلاحية إنشاء
        // قاعة وحدها أو النطاق المحدود لا يكفيان للدمج والحذف.
        // هبوط معاينة الاستيراد ما يحتاج مزامنة شجرة كل الأماكن:
        // syncAllLocations تمر على كل قاعة/مكان باستعلامات كثيرة،
        // فتأخّر فتح المعاينة نفسها. الحفظ يزامن ما ينشئه/يعدّله،
        // والمزامنة الكاملة تبقى بفتح الصفحة العادي.
        if (!isset($_GET['import_preview_ready'])
            && class_exists('Location') && Location::canMaintainBuildingTree()) {
            $this->roomModel->syncAllLocations();
        }
        $q         = trim((string)($_GET['q'] ?? ''));
        $campus    = trim((string)($_GET['campus'] ?? ''));
        $readiness = trim((string)($_GET['readiness'] ?? ''));
        if (!in_array($readiness, ['', 'ready', 'attention', 'empty'], true)) {
            $readiness = '';
        }
        $allowed = $this->allowedLocs();
        $rooms   = $this->roomModel->getAll($q, $campus, $allowed, $this->selectedPlaceTypes());

        $totals = ['rooms' => 0, 'ready_rooms' => 0, 'items' => 0,
                   'maintenance' => 0, 'missing' => 0, 'damaged' => 0,
                   'working' => 0, 'readiness' => 0];
        foreach ($rooms as $room) {
            $room->readiness = Classroom::roomReadiness($room);
            $totals['rooms']++;
            if (Classroom::roomReadinessTotal($room) > 0 && $room->readiness >= 90) {
                $totals['ready_rooms']++;
            }
            // مجاميع الجاهزية على عناصر التجهيز بس، بنود الجولة برا النسبة
            $totals['items']       += Classroom::roomReadinessTotal($room);
            $totals['working']     += (int)($room->readiness_working ?? $room->working_items);
            $totals['maintenance'] += (int)$room->maintenance_items;
            $totals['missing']     += (int)$room->missing_items;
            $totals['damaged']     += (int)$room->damaged_items;
        }
        $totals['readiness'] = Classroom::readiness($totals['working'], $totals['items']);

        if ($readiness !== '') {
            $rooms = array_values(array_filter($rooms, function ($room) use ($readiness) {
                if ($readiness === 'ready') {
                    return Classroom::roomReadinessTotal($room) > 0 && $room->readiness >= 90;
                }
                if ($readiness === 'empty') {
                    return Classroom::roomReadinessTotal($room) === 0;
                }
                // attention: جاهزية تجهيزاتها منخفضة
                return Classroom::roomReadinessTotal($room) > 0 && $room->readiness < 90;
            }));
        }

        // شجرة العرض: مقر ← مبنى ← قاعاته، مع عدّ وجاهزية كل مستوى.
        // البحث/الفلاتر انطبقت على $rooms أصلاً، فالمجموعات المعروضة
        // هي المطابقة بس، والعرض يفتحها من نفسه وقتها.
        $byCampus = [];
        foreach ($rooms as $room) {
            $c = trim((string)($room->campus ?? '')) !== '' ? trim((string)$room->campus) : t('classrooms_no_campus');
            // قاعة قديمة مبناها فارغ واسمها «G - قاعة 1» تدخل مبنى G،
            // واسمها المعروض يصير نظيفاً بدون تكرار بادئة المبنى.
            [$identityBuilding, $identityName] = Classroom::normalizeIdentity(
                (string)($room->building ?? ''),
                (string)($room->name ?? '')
            );
            $room->building = $identityBuilding;
            $room->name = $identityName;
            $b = $identityBuilding !== '' ? $identityBuilding : t('classrooms_no_building');
            $items = (int)$room->items_total;
            $readyItems = Classroom::roomReadinessTotal($room);
            $working = (int)($room->readiness_working ?? $room->working_items);
            $byCampus[$c]['rooms'][] = $room;
            $byCampus[$c]['items'] = ($byCampus[$c]['items'] ?? 0) + $items;
            $byCampus[$c]['readiness_items'] = ($byCampus[$c]['readiness_items'] ?? 0) + $readyItems;
            $byCampus[$c]['working'] = ($byCampus[$c]['working'] ?? 0) + $working;
            $byCampus[$c]['buildings'][$b]['rooms'][] = $room;
            $byCampus[$c]['buildings'][$b]['items'] =
                ($byCampus[$c]['buildings'][$b]['items'] ?? 0) + $items;
            $byCampus[$c]['buildings'][$b]['readiness_items'] =
                ($byCampus[$c]['buildings'][$b]['readiness_items'] ?? 0) + $readyItems;
            $byCampus[$c]['buildings'][$b]['working'] =
                ($byCampus[$c]['buildings'][$b]['working'] ?? 0) + $working;
        }
        foreach ($byCampus as $c => $block) {
            $byCampus[$c]['readiness'] = Classroom::readiness($block['working'], $block['readiness_items'] ?? $block['items']);
            foreach (($block['buildings'] ?? []) as $b => $buildingBlock) {
                $byCampus[$c]['buildings'][$b]['readiness'] = Classroom::readiness(
                    $buildingBlock['working'],
                    $buildingBlock['readiness_items'] ?? $buildingBlock['items']
                );
            }
        }

        foreach ($byCampus as $c => $block) {
            $buildings = $block['buildings'] ?? [];
            uksort($buildings, function ($a, $b) {
                $noBuilding = t('classrooms_no_building');
                if ($a === $noBuilding) return 1;
                if ($b === $noBuilding) return -1;
                return strnatcasecmp((string)$a, (string)$b);
            });
            $byCampus[$c]['buildings'] = $buildings;
        }

        // عناصر القاعات المعروضة بس (بعد فلتر الجاهزية)، باستعلام واحد،
        // لتفاصيل التوسيع بنفس الصفحة — النطاق مطبق أصلاً على $rooms
        $itemsByRoom = $this->roomModel->getItemsForClassrooms(
            array_map(fn($room) => (int)$room->id, $rooms)
        );

        // معاينة الاستيراد مربوطة بصاحبها: معاينة مستخدم ثانٍ
        // بنفس الجلسة (تبديل حساب/معاينة كـ) ما تظهر ولا تنحفظ
        $importPreview = $_SESSION[$this->importPreviewKey()] ?? null;
        if (is_array($importPreview)
            && (int)($importPreview['owner_id'] ?? 0) !== $this->importUserId()) {
            unset($_SESSION[$this->importPreviewKey()]);
            $importPreview = null;
        }

        $this->view('classrooms/index', array_merge($this->modeViewData(), [
            'by_campus' => $byCampus,
            'items_by_room' => $itemsByRoom,
            'campuses'  => $this->roomModel->getCampuses($allowed, $this->modePlaceTypes()),
            'q'         => $q,
            'campus'    => $campus,
            'readiness' => $readiness,
            'totals'    => $totals,
            'preview'   => $importPreview,
        ]));
    }

    public function show()
    {
        $id   = (int)($_GET['id'] ?? 0);
        $room = $this->guardRoom($id);
        if (!$room) {
            return;
        }
        $room->readiness = Classroom::roomReadiness($room);
        [$room->building, $room->name] = Classroom::normalizeIdentity(
            (string)($room->building ?? ''),
            (string)($room->name ?? '')
        );
        $this->view('classrooms/show', array_merge($this->modeViewData(), [
            'room'  => $room,
            'items' => $this->roomModel->getItems($id),
            'specs' => $this->roomModel->getDeviceSpecs(),
        ]));
    }

    /** إنشاء/تعديل قاعة (POST من مودال) */
    public function save()
    {
        $id = (int)($_POST['id'] ?? 0);
        if (function_exists('requireCan')) {
            requireCan($this->perm($id > 0 ? 'edit' : 'create'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $data = [
            'name'        => trim((string)($_POST['name'] ?? '')),
            'campus'      => trim((string)($_POST['campus'] ?? '')),
            'building'    => $this->normalizeImportBuilding((string)($_POST['building'] ?? '')),
            'capacity'    => max(0, (int)($_POST['capacity'] ?? 0)),
            // النوع مفروض من الوضع: قاعات = classroom، ومستودعات
            // ومكاتب يختار بين warehouse/office بس (قيمة ثانية ترجع مستودع)
            'place_type'  => $this->isPlaces()
                ? (in_array(mb_strtolower(trim((string)($_POST['place_type'] ?? ''))),
                            Classroom::WAREHOUSE_OFFICE_TYPES, true)
                    ? mb_strtolower(trim((string)$_POST['place_type'])) : 'warehouse')
                : 'classroom',
            'location_id' => 0,
            'notes'       => trim((string)($_POST['notes'] ?? '')),
        ];
        // «G» بحقل المبنى أو «G - قاعة 1» بالاسم: مبنى G + قاعة 1
        [$data['building'], $data['name']] = Classroom::normalizeIdentity(
            $data['building'],
            $data['name']
        );
        if ($data['name'] === '') {
            flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_name_required' : 'msg_classrooms_name_required'), 'alert alert-danger');
            redirect(url($this->routeBase() . '/index'));
            return;
        }
        $before = null;
        if ($id > 0) {
            $before = $this->guardRoom($id);
            if (!$before) {
                return;
            }
        }
        if (!$this->destinationInScope($data['campus'], $data['building'], $before)) {
            flash('classrooms_msg', t('msg_classrooms_out_of_scope'), 'alert alert-danger');
            redirect(url($this->routeBase() . '/index'));
            return;
        }
        // منع نسخة قاعة من معمل قائم بنفس المقر والمبنى والرقم،
        // ومنع STORE/لوبي قاعةً (مكانها المستودعات والمكاتب).
        // مكرر قديم قائم أصلاً يقدر يتعدل تعديلاً ما يغيّر هويته،
        // بس تغيير هويته لمكرر ثانٍ ينحظر مثل الإنشاء الجديد.
        if ($data['place_type'] === 'classroom'
            && !$this->samePlaceIdentity($before, $data)) {
            $backUrl = $id > 0
                ? url($this->routeBase() . '/show', ['id' => $id])
                : url($this->routeBase() . '/index');
            $duplicateLabs = $this->duplicateLabsFor(
                $data['campus'], $data['building'], $data['name']);
            if ($duplicateLabs !== []) {
                $lab = $duplicateLabs[0];
                flash('classrooms_msg', t('msg_classrooms_duplicate_lab', [
                    'room' => trim($data['building'] . ' — ' . $data['name'], ' —'),
                    'lab' => trim((string)($lab['building'] ?? '') . ' — '
                        . (string)($lab['name'] ?? ''), ' —'),
                ]), 'alert alert-danger');
                redirect($backUrl);
                return;
            }
            $inferredType = $this->inferredImportPlaceType($data['name'], $data['notes']);
            if ($inferredType !== null) {
                flash('classrooms_msg', t('msg_classrooms_place_type_suggest_places', [
                    'room' => $data['name'],
                    'type' => Classroom::placeTypeLabel($inferredType),
                ]), 'alert alert-danger');
                redirect($backUrl);
                return;
            }
        }
        try {
            if ($id > 0) {
                $data['location_id'] = (int)($before->location_id ?? 0);
                $this->roomModel->update($id, $data);
                $locId = $this->roomModel->syncLocation($id, class_exists('Location') && Location::canMaintainBuildingTree());
                $this->log('update', $id, $data['name'],
                    'عدّل بيانات ' . Classroom::placeTypeLabel($data['place_type']) . ' (' . $data['campus'] . ')'
                    . ($locId ? " — موقع #{$locId}" : ''));
                flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_updated' : 'msg_classrooms_updated'));
                redirect(url($this->routeBase() . '/show', ['id' => $id]));
            } else {
                $newId = $this->roomModel->create($data);
                $locId = $this->roomModel->syncLocation($newId, class_exists('Location') && Location::canMaintainBuildingTree());
                $templateAdded = 0;
                if (!empty($_POST['apply_template'])) {
                    $templateAdded = $this->roomModel->addTemplateItems(
                        $newId,
                        $data['capacity'] > 0 ? $data['capacity'] : null,
                        $data['place_type']
                    );
                }
                $this->log('create', $newId, $data['name'],
                    'أضاف ' . Classroom::placeTypeLabel($data['place_type']) . ' (' . $data['campus'] . ')'
                    . ($locId ? " — موقع #{$locId}" : '')
                    . ($templateAdded > 0 ? " — قالب التجهيز القياسي: {$templateAdded} عنصر" : ''));
                flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_created' : 'msg_classrooms_created'));
                redirect(url($this->routeBase() . '/show', ['id' => $newId]));
            }
        } catch (Throwable $e) {
            if (str_starts_with($e->getMessage(), 'future_bookings:')) {
                flash('classrooms_msg', t('msg_places_type_future_bookings', [
                    'count' => (int)substr($e->getMessage(), strlen('future_bookings:')),
                ]), 'alert alert-danger');
                redirect(url($this->routeBase() . '/show', ['id' => $id]));
                return;
            }
            flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_duplicate' : 'msg_classrooms_duplicate'), 'alert alert-danger');
            redirect(url($this->routeBase() . '/index'));
        }
    }

    public function delete()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('delete'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $id   = (int)($_POST['id'] ?? 0);
        $room = $this->guardRoom($id);
        if (!$room) {
            return;
        }
        $result = $this->roomModel->deleteWithLinks($id, $this->modePlaceTypes());
        if (!empty($result['ok'])) {
            $locDeleted = !empty($result['location_deleted']);
            $this->log('delete', $id, (string)$room->name,
                'حذف ' . Classroom::placeTypeLabel((string)($room->place_type ?? 'classroom'))
                . ' وعناصره وفك روابطه (' . (string)$room->campus . ')'
                . ($locDeleted ? ' — وتم حذف موقعه معه' : ' — وتم الإبقاء على موقعه لارتباطه بعناصر أخرى'));
            flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_deleted' : 'msg_classrooms_deleted'));
        } elseif (($result['reason'] ?? '') === 'future_bookings') {
            flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_delete_future_bookings' : 'msg_classrooms_delete_future_bookings', [
                'count' => (int)($result['count'] ?? 0),
            ]), 'alert alert-danger');
        } else {
            flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_delete_failed' : 'msg_classrooms_delete_failed'), 'alert alert-danger');
        }
        redirect(url($this->routeBase() . '/index'));
    }

    // ---------- عناصر القاعة ----------

    private function itemDataFromPost(): array
    {
        $type = trim((string)($_POST['item_type'] ?? ''));
        if ($type === '__custom') {
            $type = trim((string)($_POST['item_type_custom'] ?? ''));
        }
        $specId = max(0, (int)($_POST['spec_id'] ?? 0));
        return [
            'item_type'   => $type,
            'quantity'    => max(0, (int)($_POST['quantity'] ?? 0)),
            'status'      => Classroom::normalizeStatus((string)($_POST['status'] ?? 'working')),
            'brand_model' => trim((string)($_POST['brand_model'] ?? '')),
            'spec_id'     => $specId,
            // اختيار «بدون ربط بنوع» بالنموذج فكّ صريح يثبت،
            // فلا تعيد مطابقة الموديل الربط عند الحفظ
            'spec_unlinked' => $specId === 0 ? 1 : 0,
            'serial'      => trim((string)($_POST['serial'] ?? '')),
            'notes'       => trim((string)($_POST['notes'] ?? '')),
        ];
    }

    public function itemSave()
    {
        $itemId = (int)($_POST['item_id'] ?? 0);
        $roomId = (int)($_POST['classroom_id'] ?? 0);
        if (function_exists('requireCan')) {
            requireCan($this->perm($itemId > 0 ? 'edit' : 'create'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $room = $this->guardRoom($roomId);
        if (!$room) {
            return;
        }
        $d = $this->itemDataFromPost();
        if ($d['item_type'] === '') {
            flash('classrooms_msg', t('msg_classrooms_item_type_required'), 'alert alert-danger');
            redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
            return;
        }
        // منع الدهس الصامت: عنصر بنفس النوع والرقم التسلسلي موجود أصلاً
        $duplicate = $this->roomModel->findDuplicateItem($roomId, $d['item_type'], $d['serial'], $itemId);
        if ($duplicate) {
            flash('classrooms_msg', t('msg_classrooms_item_exists', [
                'item' => Classroom::itemTypeLabel($d['item_type']),
            ]), 'alert alert-warning');
            redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
            return;
        }
        try {
            if ($itemId > 0) {
                $existing = $this->roomModel->getItemById($itemId);
                if (!$existing || (int)$existing->classroom_id !== $roomId) {
                    flash('classrooms_msg', t('msg_classrooms_not_found'), 'alert alert-danger');
                    redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
                    return;
                }
                $this->roomModel->updateItem($itemId, $d);
                $this->log('update', $roomId, (string)$room->name,
                    'عدّل عنصر ' . Classroom::itemTypeLabel($d['item_type'])
                    . " (العدد: {$d['quantity']}، الحالة: " . Classroom::statusLabel($d['status']) . ')');
                flash('classrooms_msg', t('msg_classrooms_item_updated'));
            } else {
                $this->roomModel->addItem($roomId, $d);
                $this->log('create', $roomId, (string)$room->name,
                    'أضاف عنصر ' . Classroom::itemTypeLabel($d['item_type'])
                    . " (العدد: {$d['quantity']}، الحالة: " . Classroom::statusLabel($d['status']) . ')');
                flash('classrooms_msg', t('msg_classrooms_item_added'));
            }
        } catch (Throwable $e) {
            flash('classrooms_msg', t('msg_classrooms_item_duplicate'), 'alert alert-danger');
        }
        redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
    }

    public function itemDelete()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('delete'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $itemId = (int)($_POST['item_id'] ?? 0);
        $roomId = (int)($_POST['classroom_id'] ?? 0);
        $room   = $this->guardRoom($roomId);
        if (!$room) {
            return;
        }
        $item = $this->roomModel->getItemById($itemId);
        if ($item && (int)$item->classroom_id === $roomId && $this->roomModel->deleteItem($itemId)) {
            $this->log('delete', $roomId, (string)$room->name,
                'حذف عنصر ' . Classroom::itemTypeLabel((string)$item->item_type)
                . " (العدد: {$item->quantity})");
            flash('classrooms_msg', t('msg_classrooms_item_deleted'));
        }
        redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
    }

    /** تعديل سريع للعدد من أزرار + / − */
    public function itemAdjust()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('edit'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $itemId = (int)($_POST['item_id'] ?? 0);
        $roomId = (int)($_POST['classroom_id'] ?? 0);
        $delta  = ((int)($_POST['delta'] ?? 0)) >= 0 ? 1 : -1;
        $room   = $this->guardRoom($roomId);
        if (!$room) {
            return;
        }
        $before = $this->roomModel->getItemById($itemId);
        if ($before && (int)$before->classroom_id === $roomId) {
            $after = $this->roomModel->adjustItemQuantity($itemId, $delta);
            if ($after !== null) {
                $this->log('update', $roomId, (string)$room->name,
                    'عدّل عدد ' . Classroom::itemTypeLabel((string)$before->item_type)
                    . ": {$before->quantity} ← {$after}");
            }
        }
        redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
    }

    /** تغيير حالة العنصر بسرعة من قائمة الحالة بصف العنصر */
    public function itemStatus()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('edit'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $itemId = (int)($_POST['item_id'] ?? 0);
        $roomId = (int)($_POST['classroom_id'] ?? 0);
        $status = Classroom::normalizeStatus((string)($_POST['status'] ?? 'working'));
        $room   = $this->guardRoom($roomId);
        if (!$room) {
            return;
        }
        $before = $this->roomModel->getItemById($itemId);
        if ($before && (int)$before->classroom_id === $roomId
            && $this->roomModel->setItemStatus($itemId, $status)) {
            $this->log('update', $roomId, (string)$room->name,
                'غيّر حالة ' . Classroom::itemTypeLabel((string)$before->item_type)
                . ': ' . Classroom::statusLabel((string)$before->status)
                . ' ← ' . Classroom::statusLabel($status));
            flash('classrooms_msg', t('msg_classrooms_item_updated'));
        }
        redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
    }

    /** إضافة قالب التجهيز القياسي لقاعة قائمة (الموجود لا يُمس) */
    public function itemTemplate()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('create'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $roomId = (int)($_POST['classroom_id'] ?? 0);
        $room   = $this->guardRoom($roomId);
        if (!$room) {
            return;
        }
        $capacity = (int)($room->capacity ?? 0);
        $added = $this->roomModel->addTemplateItems($roomId, $capacity > 0 ? $capacity : null,
            (string)($room->place_type ?? 'classroom'));
        $this->log('create', $roomId, (string)$room->name,
            "أضاف قالب التجهيز القياسي: {$added} عنصر");
        flash('classrooms_msg', t('msg_classrooms_template_added', ['count' => $added]));
        redirect(url($this->routeBase() . '/show', ['id' => $roomId]));
    }

    /** فتح بلاغ صيانة معبّأ مسبقاً من عنصر قاعة */
    public function ticket()
    {
        if (function_exists('can') && !can('tickets.create')) {
            flash('classrooms_msg', t('msg_classrooms_ticket_no_perm'), 'alert alert-danger');
            redirect(url($this->routeBase() . '/index'));
            return;
        }
        $itemId = (int)($_GET['item_id'] ?? 0);
        $roomId = (int)($_GET['classroom_id'] ?? 0);
        $item = $itemId > 0 ? $this->roomModel->getItemById($itemId) : null;
        if ($item) {
            $roomId = (int)$item->classroom_id;
        }
        $room = $this->guardRoom($roomId);
        if (!$room) {
            return;
        }
        [$roomBuilding, $roomName] = Classroom::normalizeIdentity(
            (string)($room->building ?? ''),
            (string)($room->name ?? '')
        );
        $place = trim((string)$room->campus)
            . ($roomBuilding !== '' ? ' - ' . $roomBuilding : '')
            . ' - ' . $roomName;
        $placeTypeLabel = Classroom::placeTypeLabel((string)($room->place_type ?? 'classroom'));
        if ($item) {
            $subject = t($this->isPlaces() ? 'places_ticket_subject_item' : 'classrooms_ticket_subject_item', [
                'item' => Classroom::itemTypeLabel((string)$item->item_type),
                'room' => $place,
                'place_type' => $placeTypeLabel,
            ]);
            $description = t($this->isPlaces() ? 'places_ticket_desc_item' : 'classrooms_ticket_desc_item', [
                'item'   => Classroom::itemTypeLabel((string)$item->item_type),
                'room'   => $place,
                'place_type' => $placeTypeLabel,
                'status' => Classroom::statusLabel((string)$item->status),
                'qty'    => (int)$item->quantity,
            ]);
            if (trim((string)($item->brand_model ?? '')) !== '') {
                $description .= "\n" . t('classrooms_brand_model') . ': ' . trim((string)$item->brand_model);
            }
            if (trim((string)($item->serial ?? '')) !== '') {
                $description .= "\n" . t('classrooms_serial') . ': ' . trim((string)$item->serial);
            }
        } else {
            $subject = t($this->isPlaces() ? 'places_ticket_subject_room' : 'classrooms_ticket_subject_room',
                ['room' => $place, 'place_type' => $placeTypeLabel]);
            $description = t($this->isPlaces() ? 'places_ticket_desc_room' : 'classrooms_ticket_desc_room',
                ['room' => $place, 'place_type' => $placeTypeLabel]);
        }
        // مستودع/مكتب يروح بمعرّفه الخاص، وclassroom_id يبقى للقاعات بس
        redirect(url('tickets/add', [
            $this->isPlaces() ? 'warehouse_office_id' : 'classroom_id' => $roomId,
            'subject' => $subject,
            'description' => $description,
        ]));
    }

    // ---------- التصدير والطباعة ----------

    /** صفوف التصدير/الطباعة مع احترام البحث وفلتر المقر والجاهزية والنطاق */
    private function exportRows(): array
    {
        $q         = trim((string)($_GET['q'] ?? ''));
        $campus    = trim((string)($_GET['campus'] ?? ''));
        $readiness = trim((string)($_GET['readiness'] ?? ''));
        $allowed   = $this->allowedLocs();

        // القاعات المطابقة للفلاتر أولاً (بما فيها الجاهزية)
        $rooms = $this->roomModel->getAll($q, $campus, $allowed, $this->selectedPlaceTypes());
        $keepIds = [];
        foreach ($rooms as $room) {
            $pct = Classroom::roomReadiness($room);
            if ($readiness === 'ready' && !(Classroom::roomReadinessTotal($room) > 0 && $pct >= 90)) continue;
            if ($readiness === 'empty' && Classroom::roomReadinessTotal($room) !== 0) continue;
            if ($readiness === 'attention' && !(Classroom::roomReadinessTotal($room) > 0 && $pct < 90)) continue;
            $keepIds[(int)$room->id] = $pct;
        }

        $rows = [];
        foreach ($this->roomModel->getAllItemsWithClassroom($allowed, $this->selectedPlaceTypes()) as $r) {
            if (!isset($keepIds[(int)$r->classroom_id])) {
                continue;
            }
            $r->readiness = $keepIds[(int)$r->classroom_id];
            $rows[] = $r;
        }
        return $rows;
    }

    private function exportHeaders(): array
    {
        // آخر عمودين إضافيين لرجوع البيانات كاملة عند إعادة الاستيراد:
        // ملاحظات القاعة نفسها واسم نوع الجهاز المرتبط بالعنصر.
        // الملفات القديمة بدونها ما زالت تُستورد (الأعمدة اختيارية).
        return [
            t('classrooms_campus'), t('classrooms_building'),
            t($this->isPlaces() ? 'places_col_place' : 'classrooms_col_room'),
            t('places_col_type'),
            t($this->isPlaces() ? 'places_capacity' : 'classrooms_capacity'),
            t('classrooms_item'), t('classrooms_quantity'),
            t('classrooms_status'), t('classrooms_brand_model'), t('classrooms_serial'),
            t('classrooms_notes'), t('classrooms_room_notes'), t('classrooms_device_type'),
        ];
    }

    private function exportRow($r): array
    {
        [$building, $roomName] = Classroom::normalizeIdentity(
            (string)($r->building ?? ''),
            (string)($r->classroom_name ?? '')
        );
        return [
            (string)($r->campus ?? ''),
            $building,
            $roomName,
            Classroom::placeTypeLabel((string)($r->place_type ?? 'classroom')),
            (int)($r->capacity ?? 0),
            !empty($r->id) ? Classroom::itemTypeLabel((string)$r->item_type) : '',
            !empty($r->id) ? (int)$r->quantity : '',
            !empty($r->id) ? Classroom::statusLabel((string)$r->status) : '',
            (string)($r->brand_model ?? ''),
            (string)($r->serial ?? ''),
            (string)($r->notes ?? ''),
            (string)($r->classroom_notes ?? ''),
            // ربط صريح مفكوك ينكتب باسمه حتى لا تعيد المطابقة ربطه،
            // والمرتبط ينكتب اسم نوعه (الماركة قد تختلف عن اسم النوع)
            !empty($r->id)
                ? (!empty($r->spec_unlinked)
                    ? t('classrooms_device_type_none')
                    : (string)($r->spec_name ?? ''))
                : '',
        ];
    }

    public function exportExcel()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', $this->routeBase() . '/index');
        }
        $rows = $this->exportRows();
        $headers = $this->exportHeaders();
        $widths = [22, 16, 18, 14, 10, 20, 10, 16, 20, 16, 26, 26, 24];

        $byCampus = [];
        foreach ($rows as $r) {
            $c = trim((string)($r->campus ?? '')) !== '' ? (string)$r->campus : t('classrooms_no_campus');
            $byCampus[$c][] = $this->exportRow($r);
        }
        if ($byCampus === []) {
            $byCampus[t($this->isPlaces() ? 'places_title' : 'classrooms_title')] = [];
        }
        $sheets = [];
        foreach ($byCampus as $campusName => $campusRows) {
            $sheets[] = [
                'name'   => $campusName,
                'rows'   => array_merge([$headers], $campusRows),
                'widths' => $widths,
            ];
        }

        $rtl = !function_exists('currentLang') || currentLang() === 'ar';
        $xlsx = ExcelExport::build($sheets, $rtl);

        $itemsCount = 0;
        foreach ($rows as $r) {
            if (!empty($r->id)) $itemsCount++;
        }
        $this->log('export', null, t($this->isPlaces() ? 'places_title' : 'classrooms_title'),
            'صدّر ' . ($this->isPlaces() ? 'المستودعات والمكاتب' : 'القاعات الدراسية')
            . ' ' . ($xlsx !== null ? 'Excel' : 'CSV') . " — {$itemsCount} عنصر");

        if ($xlsx !== null) {
            ExcelExport::send($xlsx, $sheets, ($this->isPlaces() ? 'places_' : 'classrooms_') . date('Y-m-d_His'));
        }
        $this->sendCsv($rows);
    }

    public function exportCsv()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', $this->routeBase() . '/index');
        }
        $rows = $this->exportRows();
        $this->log('export', null, t($this->isPlaces() ? 'places_title' : 'classrooms_title'),
            'صدّر ' . ($this->isPlaces() ? 'المستودعات والمكاتب' : 'القاعات الدراسية') . ' CSV');
        $this->sendCsv($rows);
    }

    private function sendCsv(array $rows): void
    {
        $csvRows = [$this->exportHeaders()];
        foreach ($rows as $r) {
            $csvRows[] = $this->exportRow($r);
        }
        ExcelExport::sendCsv($csvRows, ($this->isPlaces() ? 'places_' : 'classrooms_') . date('Y-m-d'));
    }

    /** كشف طباعة رسمي A4 للقاعات حسب الفلاتر الحالية */
    /** ملصقات باركود أبواب القاعات: قاعة واحدة (?id=) أو الكل حسب الفلاتر */
    public function qrStickers()
    {
        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0) {
            $room = $this->guardRoom($id);
            if (!$room) {
                return;
            }
            $rooms = [$room];
        } else {
            $q = trim((string)($_GET['q'] ?? ''));
            $campus = trim((string)($_GET['campus'] ?? ''));
            $rooms = $this->roomModel->getAll($q, $campus, $this->allowedLocs(), $this->selectedPlaceTypes());
        }
        // رابط مطلق نظيف يفتحه جوال المعلم: من URLROOT (بدون /public)
        foreach ($rooms as $room) {
            [$room->building, $room->name] = Classroom::normalizeIdentity(
                (string)($room->building ?? ''),
                (string)($room->name ?? '')
            );
            $qrRoute = Classroom::normalizePlaceType((string)($room->place_type ?? 'classroom')) === 'classroom'
                ? 'qr/classroom' : 'qr/place';
            $room->qr_url = absoluteUrl($qrRoute, ['id' => (int)$room->id]);
        }
        $this->view('classrooms/qr_stickers', array_merge($this->modeViewData(), ['rooms' => $rooms]));
    }

    public function printList()
    {
        // كشف جماعي بنفس بيانات التصدير: صلاحية التصدير، مو العرض بس
        if (function_exists('requireCan')) {
            requireCan('reports.export', $this->routeBase() . '/index');
        }
        $rows = $this->exportRows();
        $byCampus = [];
        $roomsSeen = [];
        $totals = ['rooms' => 0, 'items' => 0, 'working' => 0, 'attention' => 0];
        foreach ($rows as $r) {
            $c = trim((string)($r->campus ?? '')) !== '' ? (string)$r->campus : t('classrooms_no_campus');
            $roomKey = (int)$r->classroom_id;
            if (!isset($byCampus[$c]['rooms'][$roomKey])) {
                [$roomBuilding, $roomName] = Classroom::normalizeIdentity(
                    (string)($r->building ?? ''),
                    (string)($r->classroom_name ?? '')
                );
                $byCampus[$c]['rooms'][$roomKey] = [
                    'name' => $roomName,
                    'building' => $roomBuilding,
                    'place_type' => Classroom::normalizePlaceType((string)($r->place_type ?? 'classroom')),
                    'capacity' => (int)($r->capacity ?? 0),
                    'readiness' => (int)($r->readiness ?? 0),
                    'items' => [],
                ];
                $totals['rooms']++;
                if ((int)($r->readiness ?? 0) < 90) {
                    $totals['attention']++;
                }
            }
            if (!empty($r->id)) {
                $byCampus[$c]['rooms'][$roomKey]['items'][] = $r;
                // الجاهزية بعناصر التجهيز بس: بنود الجولة (نظافة/تكييف/إضاءة) برا النسبة
                if (!Classroom::isTourOnlyItem((string)($r->item_type ?? ''))) {
                    $totals['items']++;
                    if ((string)$r->status === 'working') {
                        $totals['working']++;
                    }
                }
            }
            $roomsSeen[$roomKey] = true;
        }
        $totals['readiness'] = Classroom::readiness($totals['working'], $totals['items']);

        $this->view('classrooms/print', array_merge($this->modeViewData(), [
            'by_campus' => $byCampus,
            'totals'    => $totals,
            'filters'   => [
                'q' => trim((string)($_GET['q'] ?? '')),
                'campus' => trim((string)($_GET['campus'] ?? '')),
                'readiness' => trim((string)($_GET['readiness'] ?? '')),
            ],
        ]));
    }

    // ---------- استيراد Excel ----------

    private function headerMap(): array
    {
        return [
            'ح' => '_ignore', 'م' => '_ignore', '#' => '_ignore', 'no' => '_ignore', 'no.' => '_ignore',
            'المقر' => 'campus', 'مقر' => 'campus', 'الفرع' => 'campus', 'الكلية' => 'campus',
            'campus' => 'campus', 'branch' => 'campus', 'college' => 'campus',
            'المبنى' => 'building', 'مبنى' => 'building', 'رقم المبنى' => 'building',
            'building' => 'building',
            'القاعة' => 'room_name', 'قاعة' => 'room_name', 'اسم القاعة' => 'room_name',
            'رقم القاعة' => 'room_name', 'رقم القاعه' => 'room_name', 'القاعه' => 'room_name',
            'classroom' => 'room_name', 'room' => 'room_name', 'classroom name' => 'room_name',
            'room name' => 'room_name', 'room number' => 'room_name',
            'المكان' => 'room_name', 'اسم المكان' => 'room_name',
            'المستودع' => 'room_name', 'اسم المستودع' => 'room_name',
            'المكتب' => 'room_name', 'اسم المكتب' => 'room_name',
            'place' => 'room_name', 'place name' => 'room_name',
            'warehouse' => 'room_name', 'warehouse name' => 'room_name',
            'office' => 'room_name', 'office name' => 'room_name',
            'نوع المكان' => 'place_type', 'نوع القاعة' => 'place_type',
            'place type' => 'place_type', 'room type' => 'place_type',
            'السعة' => 'capacity', 'سعة القاعة' => 'capacity', 'عدد الطلاب' => 'capacity',
            'السعة (طالب)' => 'capacity', 'سعة (طالب)' => 'capacity',
            'السعة (شخص)' => 'capacity', 'سعة (شخص)' => 'capacity',
            'capacity' => 'capacity', 'capacity (students)' => 'capacity', 'seats' => 'capacity',
            'العنصر' => 'item_type', 'عنصر' => 'item_type', 'نوع العنصر' => 'item_type',
            'التجهيز' => 'item_type', 'التجهيزات' => 'item_type', 'الصنف' => 'item_type',
            'item' => 'item_type', 'item type' => 'item_type', 'equipment' => 'item_type',
            'العدد' => 'quantity', 'الكمية' => 'quantity', 'عدد' => 'quantity',
            'quantity' => 'quantity', 'qty' => 'quantity', 'count' => 'quantity',
            'الحالة' => 'status', 'حالة العنصر' => 'status', 'status' => 'status',
            'الماركة' => 'brand_model', 'الموديل' => 'brand_model',
            'الماركة والموديل' => 'brand_model', 'الماركة / الموديل' => 'brand_model',
            'المواصفات' => 'brand_model', 'brand' => 'brand_model', 'model' => 'brand_model',
            'brand / model' => 'brand_model', 'brand/model' => 'brand_model', 'specs' => 'brand_model',
            'الرقم التسلسلي' => 'serial', 'السيريال' => 'serial', 'رقم تسلسلي' => 'serial',
            'serial' => 'serial', 'serial number' => 'serial', 's/n' => 'serial',
            'ملاحظات' => 'notes', 'notes' => 'notes',
            'ملاحظات القاعة' => 'room_notes', 'ملاحظات المكان' => 'room_notes', 'room notes' => 'room_notes',
            'classroom notes' => 'room_notes', 'classrooms_room_notes' => 'room_notes',
            'نوع الجهاز' => 'spec_name',
            'نوع الجهاز (من أنواع الأجهزة ومواصفاتها)' => 'spec_name',
            'device type' => 'spec_name',
            'device type (from catalog)' => 'spec_name',
        ];
    }

    /** توحيد النص العربي للمطابقة فقط: التطويل والهمزات والتاء المربوطة لا تفرق */
    private function normalizeArabicForMatch(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = str_replace("\u{0640}", '', $text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        return str_replace(
            ['إ', 'أ', 'آ', 'ٱ', 'ة', 'ى', 'ؤ', 'ئ'],
            ['ا', 'ا', 'ا', 'ا', 'ه', 'ي', 'و', 'ي'],
            trim($text)
        );
    }

    private function normalizeHeader(string $h): string
    {
        $h = $this->normalizeArabicForMatch($h);
        $map = [];
        foreach ($this->headerMap() as $k => $v) {
            $map[$this->normalizeArabicForMatch($k)] = $v;
        }
        return $map[$h] ?? '';
    }

    /** عدد من خلية: «39\\1» تعني 39+1، ويدعم الأرقام العربية */
    private function parseCount(string $v): int
    {
        $v = strtr(trim($v), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
                               '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        if (!preg_match_all('/\d+/', $v, $m)) {
            return 0;
        }
        return array_sum(array_map('intval', $m[0]));
    }

    /**
     * نوع المكان من الاستيراد: عمود نوع صريح يغلب، وبعده كلمة
     * بالاسم (مستودع/مخزن = warehouse، مكتب/لوبي = office،
     * قاعة = classroom). اللوبي يبقى باسمه ويتصنف مكتباً حتى ما
     * يضيع من الحصر. يرجع [النوع, هل هو صريح؟] — الصريح يعيد
     * تصنيف مكان قائم بنفس الهوية، والافتراضي (بلا أي دليل) قاعة.
     */
    private function detectImportPlaceType(string $name, string $typeText = ''): array
    {
        $match = function (string $text): ?string {
            $t = $this->normalizeArabicForMatch($text);
            // «مكتبة» (مكتبة كتب) مو مكتب: نشيلها قبل مطابقة مكتب
            $t = str_replace(['مكتبه', 'library'], '', $t);
            if (trim($t) === '') {
                return null;
            }
            if (in_array($t, ['warehouse', 'store', 'storage'], true)
                || str_contains($t, 'مستودع') || str_contains($t, 'مخزن')) {
                return 'warehouse';
            }
            if (in_array($t, ['office', 'lobby'], true)
                || str_contains($t, 'مكتب') || str_contains($t, 'لوبي')) {
                return 'office';
            }
            if (in_array($t, ['classroom', 'class', 'lecture hall'], true)
                || str_contains($t, 'قاعه') || str_contains($t, 'مدرج')) {
                return 'classroom';
            }
            return null;
        };
        $explicit = $match($typeText) ?? $match($name);
        return $explicit !== null ? [$explicit, true] : ['classroom', false];
    }

    /** توحيد نوع العنصر: المرادفات العربية/الإنجليزية ترجع للمفتاح الجاهز */
    private function normalizeItemType(string $type, string $placeType = 'classroom'): string
    {
        $t = $this->normalizeArabicForMatch($type);
        $synonyms = [
            'teacher_computer' => ['teacher_computer', 'كمبيوتر معلم', 'كمبيوتر المعلم', 'حاسب معلم',
                'حاسب المعلم', 'حاسوب معلم', 'حاسوب المعلم', 'جهاز معلم', 'جهاز المعلم', 'كمبيوتر', 'حاسب', 'حاسوب', 'الحاسوب', 'الحاسب', 'teacher computer',
                'teacher pc', 'computer', 'pc'],
            'board' => ['board', 'سبورة', 'السبورة', 'سبوره', 'سبورة ثابتة', 'سبورة ذكية',
                'whiteboard', 'blackboard', 'smart board'],
            'projection_screen' => ['projection_screen', 'ستارة عرض', 'ستارة العرض', 'ستاره عرض',
                'شاشة ستارة', 'شاشة عرض بروجكتر كهربائية رول', 'شاشة عرض بروجكتر',
                'projection screen', 'screen curtain', 'curtain'],
            'projector' => ['projector', 'بروجكتر', 'البروجكتر', 'بروجيكتر', 'البروجيكتر',
                'بروجكتور', 'البروجكتور', 'جهاز عرض', 'عارض'],
            'podium' => ['podium', 'بوديوم', 'المنصة', 'منصة'],
            'student_chairs' => ['student_chairs', 'كراسي طلاب', 'كراسي الطلاب', 'كرسي طالب',
                'كرسي فصل دراسي مع لوح الكتابة', 'كرسي فصل دراسي',
                'طاولات وكراسي الطلاب', 'طاولات وكراسي', 'مقاعد طلاب', 'مقاعد الطلاب', 'كراسي',
                'كرسي ثابت', 'كرسي متحرك', 'كراسي ثابتة', 'كراسي متحركة',
                'student chairs', 'student chair', 'student tables and chairs', 'chairs'],
            'teacher_chair' => ['teacher_chair', 'كرسي معلم', 'كرسي المعلم', 'teacher chair'],
            'teacher_desk' => ['teacher_desk', 'طاولة معلم', 'طاولة المعلم', 'مكتب معلم',
                'مكتب المعلم', 'teacher desk', 'teacher table', 'desk'],
            'speakers' => ['speakers', 'سماعات', 'السماعات', 'سماعة', 'speaker'],
            'microphone' => ['microphone', 'مايك', 'ميكروفون', 'المايك', 'mic', 'microphone'],
            'display_screen' => ['display_screen', 'شاشة عرض', 'شاشة العرض', 'شاشة',
                'display screen', 'display', 'tv', 'تلفزيون'],
            'cleanliness' => ['cleanliness', 'نظافة القاعة', 'النظافة', 'نظافة',
                'classroom cleanliness'],
            'air_conditioning' => ['air_conditioning', 'التكييف', 'تكييف', 'المكيف', 'مكيف',
                'air conditioning', 'ac'],
            'lighting' => ['lighting', 'الإضاءة', 'الاضاءة', 'إضاءة', 'اضاءة', 'lights'],
            'shelves' => ['shelves', 'رفوف', 'أرفف', 'ارفف', 'رف', 'shelf'],
            'storage_cabinets' => ['storage_cabinets', 'خزائن تخزين', 'خزائن', 'خزانة',
                'دواليب تخزين', 'دولاب تخزين', 'دواليب', 'storage cabinets', 'cabinet'],
            'boxes' => ['boxes', 'صناديق', 'صندوق', 'كراتين', 'كرتون', 'box'],
            'computer' => ['computer_pc', 'كمبيوتر مكتب', 'حاسب مكتب', 'حاسوب مكتب', 'desktop'],
            'printer' => ['printer', 'طابعة', 'الطابعة', 'طابعه'],
            'office_desk' => ['office_desk', 'مكتب موظف', 'طاولة مكتب', 'مكتب',
                'office desk'],
            'office_chair' => ['office_chair', 'كرسي مكتب', 'كرسي دوار', 'office chair'],
            'meeting_table' => ['meeting_table', 'طاولة اجتماعات', 'طاولة اجتماع',
                'meeting table'],
            'meeting_chairs' => ['meeting_chairs', 'كراسي اجتماعات', 'كراسي اجتماع',
                'meeting chairs'],
            'telephone' => ['telephone', 'هاتف', 'تلفون', 'الهاتف', 'phone'],
        ];
        // «كمبيوتر» و«حاسب» و«مكتب» و«كرسي» معناها يتبع نوع المكان:
        // بالقاعة كمبيوتر/طاولة معلم، وبالمستودع والمكتب كمبيوتر ومكتب موظف
        if ($placeType !== 'classroom') {
            $synonyms['teacher_computer'] = array_values(array_diff(
                $synonyms['teacher_computer'], ['كمبيوتر', 'حاسب', 'حاسوب', 'الحاسوب', 'الحاسب', 'computer', 'pc']));
            $synonyms['computer'] = array_merge(
                $synonyms['computer'], ['كمبيوتر', 'حاسب', 'حاسوب', 'الحاسوب', 'الحاسب', 'computer', 'pc']);
            $synonyms['teacher_desk'] = array_values(array_diff(
                $synonyms['teacher_desk'], ['desk']));
        }
        foreach ($synonyms as $key => $names) {
            foreach ($names as $name) {
                if ($t === $this->normalizeArabicForMatch($name)) {
                    return $key;
                }
            }
        }
        return trim($type);
    }

    private function normalizeStatusText(string $status): string
    {
        return $this->normalizeStatusTextOrNull($status) ?? 'working';
    }

    /**
     * حالة معروفة من نص الملف، أو null لو فارغة/غير مفهومة:
     * إعادة الرفع بحالة فارغة ما ترجع عنصراً تالفاً «شغال» من
     * عندها، تبقى حالته المسجلة والجديد يبدأ شغالاً.
     */
    private function normalizeStatusTextOrNull(string $status): ?string
    {
        $s = $this->normalizeArabicForMatch($status);
        if ($s === '' || in_array($s, ['-', '--', 'none', 'n/a', 'na'], true)) {
            return null;
        }
        $map = [
            'working' => ['working', 'شغال', 'يعمل', 'تعمل', 'نظيف', 'نظيفة', 'جيدة', 'جيد',
                'سليم', 'سليمة', 'جاهز', 'ok', 'good'],
            'needs_maintenance' => ['needs_maintenance', 'needs maintenance', 'يحتاج صيانة',
                'تحتاج صيانة', 'يحتاج إلى صيانة', 'تحتاج إلى صيانة', 'صيانة',
                'يحتاج إلى نظافة', 'تحتاج إلى نظافة', 'تحتاج إلى تنظيف', 'يحتاج إلى تنظيف',
                'تحتاج تنظيف', 'يحتاج تنظيف', 'ضعيف', 'ضعيفة', 'بعضها لا يعمل', 'بطيئة', 'بطيء', 'تحتاج إلى تغير', 'يحتاج إلى تغير',
                'تحتاج إلى تغيير', 'يحتاج إلى تغيير', 'بعضها تالف', 'بعضها ناقص', 'يحتاج إصلاح', 'تحتاج إصلاح', 'maintenance', 'under maintenance'],
            'missing' => ['missing', 'ناقص', 'مفقود', 'غير موجود', 'يوجد نقص في العدد',
                'نقص في العدد', 'غير موجودة', 'not available'],
            'damaged' => ['damaged', 'تالف', 'معطل', 'خربان', 'مكسور', 'مقطوعة', 'مقطوع',
                'لا يعمل', 'لا تعمل', 'مكسورة', 'ممزقة', 'متسخة جداً', 'متسخة جدا', 'broken', 'faulty'],
        ];
        foreach ($map as $key => $names) {
            foreach ($names as $name) {
                if ($s === $this->normalizeArabicForMatch($name)) {
                    return $key;
                }
            }
        }
        // عبارات الجولة المركبة، والترتيب مهم: «لا يعمل» قبل «يعمل»
        if (str_contains($s, 'نقص') || str_contains($s, 'غير موجود') || str_contains($s, 'مفقود')) {
            return 'missing';
        }
        foreach (['مقطوع', 'تالف', 'مكسور', 'خربان', 'معطل', 'لا يعمل', 'لا تعمل'] as $word) {
            if (str_contains($s, $this->normalizeArabicForMatch($word))) {
                return 'damaged';
            }
        }
        foreach (['يحتاج', 'تحتاج', 'صيانة', 'تنظيف'] as $word) {
            if (str_contains($s, $this->normalizeArabicForMatch($word))) {
                return 'needs_maintenance';
            }
        }
        return null;
    }

    /** قيمة وهمية بملفات الحصر («-» و«--» وN/A...) ترجع فارغة */
    private function cleanImportPlaceholder(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        $placeholders = ['-', '--', '---', 'none', 'n/a', 'na', 'null',
            'لا يوجد', 'غير متوفر', 'غير متاح'];
        return in_array(mb_strtolower($value), $placeholders, true) ? '' : $value;
    }

    /** هوية مبنى موحدة لكل صيغ الاستيراد والإدخال اليدوي */
    private function normalizeImportBuilding(string $building): string
    {
        $building = trim($building);
        return class_exists('Location')
            ? Location::normalizeBuildingName($building) : $building;
    }

    /**
     * مبنى ورقة عسفان: اسم الورقة هو المبنى («مبنى 3»، «مباني A2-11»).
     * ورقة باسم عام (Department3 بملفات المبنى الواحد) يرجع مبناها من
     * اسم الملف (ASFAN_BLD6 / ASFAN_BLDA2-11) أو من بادئة كود العنصر.
     */
    private function asfanBuilding(string $sheetName, string $fileName, array $rows, ?int $codeCol): string
    {
        $sheet = trim($sheetName);
        // اسم ورقة مو مبنى («التخصصات الإنسانية الفيصلية») ما يصير
        // مبنى ولا مقر: المبنى من اسم الملف (BLD17) أو كود العنصر
        $looksLikeBuilding = preg_match('/مبن[يى]|مباني|building|bld/iu', $sheet) === 1
            || preg_match('/^[A-Za-z]\d/', $sheet) === 1
            || preg_match('/^\d+$/', $sheet) === 1;
        $generic = $sheet === '' || !$looksLikeBuilding
            || preg_match('/^(department|sheet|worksheet)\s*\d*$/iu', $sheet)
            || preg_match('/^ورقة\s*\d*$/u', $sheet);
        if (!$generic) {
            return mb_substr($this->normalizeImportBuilding($sheet), 0, 190);
        }
        if (preg_match('/BLD\s*(A)?(\d+(?:-\d+)?)/iu', $fileName, $m)) {
            return $this->normalizeImportBuilding(!empty($m[1]) ? 'مباني A' . $m[2] : 'مبنى ' . $m[2]);
        }
        if ($codeCol !== null) {
            foreach ($rows as $row) {
                $code = trim((string)(((array)$row)[$codeCol] ?? ''));
                // أكواد عسفان A<مبنى>-.. وأكواد الفيصلية F17-..:
                // الرقم بعد الحرف هو المبنى (A211 حالة خاصة A2-11)
                if (preg_match('/^([A-Za-z])(\d+)-/', $code, $m)) {
                    if (strtoupper($m[1]) === 'A' && $m[2] === '211') {
                        return $this->normalizeImportBuilding('مباني A2-11');
                    }
                    return $this->normalizeImportBuilding('مبنى ' . $m[2]);
                }
            }
        }
        // اسم ورقة عام بلا دليل مبنى: مبنى فارغ يعبّيه المستخدم
        // بالمعاينة، مو مبنى وهمي باسم Department3 أو Sheet1
        return '';
    }

    /**
     * مقر ملف الحصر (صيغة mach_name/code) من اسم الملف وبادئة
     * الأكواد، مع مطابقة مقر موجود: ASFAN أو أكواد A..- = عسفان،
     * وFAYSALYAH أو أكواد F17-.. = المقر الرئيسي طالبات
     * (مو مقر فيه «فيصلية» وحدها). ما فيه افتراضي عسفان أبداً:
     * ملف مجهول يرجع مقراً
     * فارغاً ويختاره المستخدم من منتقي المعاينة قبل الحفظ.
     * يرجع [المقر, هل هو عسفان؟].
     *
     * مقر الفيصلية: مقر قائم فيه «طالبات» («المقر الرئيسي طالبات»)
     * يغلب أي مقر فيه «فيصلية» وحدها («التخصصات الإنسانية
     * الفيصلية» كلية/تخصصات مو مقر الملف). ما فيه مقر طالبات؟
     * الافتراضي المقترح «المقر الرئيسي طالبات» ينشأ بالحفظ،
     * والمستخدم يقدر يختار غيره من منتقي المعاينة.
     */
    private function resolveFaysalyahCampus(): string
    {
        $campus = $this->roomModel->resolveCampusContaining('طالبات', '');
        return $campus !== '' ? $campus : 'المقر الرئيسي طالبات';
    }

    private function detectCensusCampus(string $fileName, array $sheets): array
    {
        $upperName = mb_strtoupper($fileName);
        $isAsfan = str_contains($upperName, 'ASFAN') || str_contains($fileName, 'عسفان');
        $isFaysalyah = preg_match('/FAY?SALYAH|FAISALIYAH|FYSALYAH/u', $upperName) === 1
            || str_contains($fileName, 'فيصلية') || str_contains($fileName, 'الفيصليه')
            || str_contains($fileName, 'الفيصلية');
        // علامتان متعارضتان باسم الملف (عسفان وفيصلية معاً): ما
        // نخمّن أيهما المقر، يختاره المستخدم من المعاينة
        if ($isAsfan && $isFaysalyah) {
            return ['', false];
        }
        // علامة فيصلية صريحة بالملف تنحسم قبل مطابقة اسم مقر حرفي،
        // فلا يلتقط مقر «…الفيصلية» بدل مقر الطالبات الرئيسي
        if ($isFaysalyah) {
            return [$this->resolveFaysalyahCampus(), false];
        }
        // اسم ملف فيه اسم مقر موجود حرفياً يغلب أي استنتاج ثانٍ،
        // بشرط الاسم مو قصيراً لدرجة يظهر صدفة داخل كلمة ثانية
        try {
            foreach ($this->roomModel->getCampuses(null, Classroom::PLACE_TYPES) ?: [] as $known) {
                $known = trim((string)$known);
                if (mb_strlen($known) >= 3
                    && mb_stripos($fileName, $known) !== false) {
                    return [$known, mb_stripos($known, 'عسفان') !== false];
                }
            }
        } catch (Throwable $e) {}
        if (!$isAsfan) {
            // بادئة أكواد العناصر احتياط أخير وبشرط هيمنة واضحة:
            // F17-1059 فيصلية وA6-.. عسفان، بس كم كود عابر أو
            // أكواد مختلطة ما تصنع مقراً من عندها
            $prefixCounts = [];
            $f17Count = 0;
            foreach ($sheets as $rows) {
                foreach ((array)$rows as $row) {
                    foreach ((array)$row as $cellValue) {
                        if (preg_match('/^([A-Za-z])(\d+)-/', trim((string)$cellValue), $m)) {
                            $letter = strtoupper($m[1]);
                            $prefixCounts[$letter] = ($prefixCounts[$letter] ?? 0) + 1;
                            if ($letter === 'F' && $m[2] === '17') {
                                $f17Count++;
                            }
                        }
                    }
                }
            }
            $total = array_sum($prefixCounts);
            if ($total >= 5) {
                arsort($prefixCounts);
                $top = (string)array_key_first($prefixCounts);
                if ($prefixCounts[$top] * 5 >= $total * 4) {
                    // فيصلية مبناها 17 بعينه: أكواد F ثانية ما تكفي
                    $isFaysalyah = $top === 'F'
                        && $f17Count * 5 >= $prefixCounts['F'] * 4;
                    $isAsfan = $top === 'A';
                }
            }
        }
        if ($isAsfan) {
            return [$this->roomModel->resolveCampusContaining('عسفان', 'عسفان'), true];
        }
        if ($isFaysalyah) {
            return [$this->resolveFaysalyahCampus(), false];
        }
        return ['', false];
    }

    /**
     * قراءة ورقة حصر (عسفان/الفيصلية): أعمدة mach_name و(floor) وvul
     * وtype وx2 وS N وModel وManufac وremark وcode. صف فيه mach_name
     * هو المكان (vul سعته)، والصفوف اللي تحته عناصره لين المكان اللي
     * بعده. كل ورقة مبنى، والمقر يحدده detectCensusCampus ويقدر
     * المستخدم يغيّره من المعاينة. تعيد null إذا الورقة مو بهالصيغة.
     */
    private function parseAsfanSheet(string $sheetName, array $rows, string $fileName, string $campus = ''): ?array
    {
        $headerIdx = -1;
        $col = [];
        foreach (array_slice($rows, 0, 5, true) as $i => $row) {
            $map = [];
            foreach ((array)$row as $ci => $h) {
                $raw = mb_strtolower(trim((string)$h));
                // «S N» هو الرقم التسلسلي و«SN» رقم الصف، لا يختلطان
                $name = $raw === 's n' ? 'serial'
                    : (preg_replace('/[^a-z0-9]+/', '', $raw) ?? '');
                if ($name !== '' && $name !== 'sn' && !isset($map[$name])) {
                    $map[$name] = $ci;
                }
            }
            if (isset($map['machname'], $map['remark'], $map['code'])
                && (isset($map['vul']) || isset($map['x2']))) {
                $headerIdx = $i;
                $col = $map;
                break;
            }
        }
        if ($headerIdx < 0) {
            return null;
        }
        $cell = static function (array $row, array $col, string $field): string {
            return isset($col[$field]) ? trim((string)($row[$col[$field]] ?? '')) : '';
        };
        $campus = trim($campus); // فارغ = يختاره المستخدم بالمعاينة، مو عسفان افتراضياً
        $building = $this->asfanBuilding(
            $sheetName, $fileName, $rows, $col['code'] ?? null
        );
        $rooms = [];
        $skipped = 0;
        $currentKey = null;
        for ($i = $headerIdx + 1; $i < count($rows); $i++) {
            $row = (array)$rows[$i];
            if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $roomRaw = $cell($row, $col, 'machname');
            if ($roomRaw !== '') {
                // «قاعة(301)» و«قاعة رقم 1» و«مدرج(1059)» تصير
                // «قاعة 301» و«قاعة 1» و«مدرج 1059» (المدرج قاعة)
                $roomName = preg_replace('/\s+/u', ' ', $roomRaw) ?? $roomRaw;
                if (preg_match('/^(قاعة|مدرج)\s*\(?\s*(\d+)\s*\)?$/u', $roomName, $m)) {
                    $roomName = $m[1] . ' ' . $m[2];
                } elseif (preg_match('/^قاعة\s+رقم\s+(\d+)$/u', $roomName, $m)) {
                    $roomName = 'قاعة ' . $m[1];
                }
                $noteParts = [];
                $floor = $this->cleanImportPlaceholder($cell($row, $col, 'floor'));
                if ($floor !== '') {
                    $noteParts[] = $floor;
                }
                $roomType = $this->cleanImportPlaceholder($cell($row, $col, 'type'));
                if ($roomType !== '' && !in_array($roomType, ['قاعة', 'مدرج'], true)) {
                    $noteParts[] = $roomType;
                }
                // نوع المكان من عمود type أو الاسم: مستودع/مخزن،
                // مكتب/لوبي (اللوبي يبقى باسمه ويتصنف مكتباً)
                [$placeType, $placeTypeExplicit] =
                    $this->detectImportPlaceType($roomName, $roomType);
                $currentKey = $campus . '|' . $building . '|' . $roomName . '|' . $placeType;
                if (!isset($rooms[$currentKey])) {
                    $rooms[$currentKey] = [
                        'campus' => $campus,
                        'building' => $building,
                        'name' => mb_substr($roomName, 0, 190),
                        'place_type' => $placeType,
                        'place_type_explicit' => $placeTypeExplicit,
                        'census' => true,
                        'campus_unknown' => $campus === '',
                        'capacity' => $this->parseCount($cell($row, $col, 'vul')),
                        'notes' => implode(' — ', $noteParts),
                        'items' => [],
                    ];
                } else {
                    // نفس القاعة مكررة بالورقة: السعة والملاحظة الأحدث تغلب
                    $capacity = $this->parseCount($cell($row, $col, 'vul'));
                    if ($capacity > 0) {
                        $rooms[$currentKey]['capacity'] = $capacity;
                    }
                    if ($noteParts !== []) {
                        $rooms[$currentKey]['notes'] = implode(' — ', $noteParts);
                    }
                }
                continue;
            }
            $remark = $this->cleanImportPlaceholder($cell($row, $col, 'remark'));
            if ($currentKey === null || $remark === '') {
                $skipped++;
                continue;
            }
            $brand = $this->cleanImportPlaceholder($cell($row, $col, 'manufac'));
            // أخطاء إملائية متكررة بالملف توحّد حتى تطابق أنواع الأجهزة
            $brand = ['EBSON' => 'EPSON', 'بيت الريض' => 'بيت الرياض'][$brand] ?? $brand;
            $model = $this->cleanImportPlaceholder($cell($row, $col, 'model'));
            $brandModel = trim($brand . ' ' . $model);
            $code = $this->cleanImportPlaceholder($cell($row, $col, 'code'));
            $itemType = $this->normalizeItemType($remark,
                (string)($rooms[$currentKey]['place_type'] ?? 'classroom'));
            $noteParts = [];
            if ($itemType !== $remark
                && !in_array($remark, ['بروجكتور', 'كرسي المعلم', 'بوديوم'], true)) {
                // الاسم الأصلي يبقى ظاهراً لو النوع الجاهز أعم منه
                // (سبورة ذكية/ثابتة، شاشة رول، كرسي فصل بلوح كتابة)
                $noteParts[] = $remark;
            }
            if ($code !== '') {
                $noteParts[] = 'الكود: ' . $code;
            }
            $qtyRaw = $cell($row, $col, 'x2');
            $qty = $this->parseCount($qtyRaw);
            if ($qty <= 0 && preg_match('/[0-9\x{0660}-\x{0669}]/u', $qtyRaw)) {
                // كمية صفر صريحة بالحصر تعني العنصر مو موجود،
                // فيُتخطى بدل ما يتحول لواحد شغال بالحفظ.
                // الفراغ وحده يبقى واحداً مثل قبل.
                $skipped++;
                continue;
            }
            $item = [
                'item_type' => $itemType,
                'quantity' => $qty > 0 ? $qty : 1,
                // كمية فارغة بالحصر ما تدهس عدداً مسجلاً عند إعادة
                // الرفع (كراسي 40 ما ترجع واحداً)؛ الجديد يبدأ بواحد
                'quantity_blank' => preg_match(
                    '/[0-9\x{0660}-\x{0669}]/u', $qtyRaw) === 1 ? 0 : 1,
                'status' => 'working',
                'brand_model' => mb_substr($brandModel, 0, 190),
                'serial' => mb_substr(
                    $this->cleanImportPlaceholder($cell($row, $col, 'serial')), 0, 190
                ),
                'notes' => mb_substr(implode(' — ', $noteParts), 0, 2000),
                // ملف الحصر ما فيه حالة، فإعادة رفعه ما تمسح حالة
                // صيانة/تلف مسجلة على العنصر من قبل
                'preserve_status' => true,
            ];
            // نفس النوع والسيريال داخل القاعة (سبورة ذكية+ثابتة، دفعتا
            // كراسي): يندمجان بعدد مجموع، فلا يدهس واحد الثاني بالحفظ
            $itemKey = $item['item_type'] . '|' . $item['serial'];
            if (isset($rooms[$currentKey]['items'][$itemKey])) {
                $old = $rooms[$currentKey]['items'][$itemKey];
                if (!empty($item['quantity_blank'])
                    && !empty($old['quantity_blank'])) {
                    // صفان بلا كمية: العدد المسجل يبقى، ما نجمع
                    // واحدين مفترضين ونكتبهم فوقه
                    $item['quantity'] = 1;
                } else {
                    $item['quantity'] += (int)$old['quantity'];
                    $item['quantity_blank'] = 0;
                }
                if ($item['brand_model'] === '') {
                    $item['brand_model'] = (string)$old['brand_model'];
                }
                $notes = array_values(array_unique(array_filter(
                    [(string)$old['notes'], (string)$item['notes']]
                )));
                $item['notes'] = mb_substr(implode(' — ', $notes), 0, 2000);
            }
            $rooms[$currentKey]['items'][$itemKey] = $item;
        }
        foreach ($rooms as $key => $roomData) {
            $rooms[$key]['items'] = array_values($roomData['items']);
        }
        return [
            'campus' => $campus,
            'building' => $building,
            'rooms' => $rooms,
            'skipped' => $skipped,
        ];
    }

    /**
     * قراءة ورقة جولة ميدانية: عنوان ومشرف ومقر ومبنى وتاريخ، ثم صف عناوين
     * فيه رقم القاعة وبنود الفحص. كل ورقة مبنى، وكل صف قاعة، وكل عمود
     * فحص عنصر بالقاعة. صف الاعتماد وأي صف رقمه مو رقم يُتخطى.
     * تعيد null إذا الورقة مو بصيغة الجولة، فيكمل الاستيراد العادي.
     */
    private function parseTourSheet(string $sheetName, array $rows): ?array
    {
        $headerNames = [
            'رقم القاعة' => 'room', 'رقم القاعه' => 'room', 'القاعة' => 'room', 'القاعه' => 'room',
            'النظافة' => 'cleanliness', 'النظافه' => 'cleanliness',
            'التكييف' => 'air_conditioning', 'المكيف' => 'air_conditioning',
            'الإضاءة' => 'lighting', 'الاضاءه' => 'lighting',
            'طاولات وكراسي الطلاب' => 'student_chairs',
            'طاولات وكراسي' => 'student_chairs',
            'البروجيكتر' => 'projector', 'البروجكتر' => 'projector',
            'السبورة' => 'board', 'السبوره' => 'board',
            'ستارة العرض' => 'projection_screen', 'ستاره العرض' => 'projection_screen',
            'ستارة عرض' => 'projection_screen', 'ستاره عرض' => 'projection_screen',
            'كمبيوتر المعلم' => 'teacher_computer', 'كمبيوتر معلم' => 'teacher_computer',
            'حاسب المعلم' => 'teacher_computer', 'حاسب معلم' => 'teacher_computer',
            'حاسوب المعلم' => 'teacher_computer', 'حاسوب معلم' => 'teacher_computer',
            'الحاسب' => 'teacher_computer', 'حاسب' => 'teacher_computer',
            'الحاسوب' => 'teacher_computer', 'حاسوب' => 'teacher_computer',
            'الكمبيوتر' => 'teacher_computer', 'كمبيوتر' => 'teacher_computer',
            'الملاحظات' => 'notes', 'ملاحظات' => 'notes',
        ];
        $headerMap = [];
        foreach ($headerNames as $name => $field) {
            $headerMap[$this->normalizeArabicForMatch($name)] = $field;
        }

        $headerIdx = -1;
        $colMap = [];
        foreach (array_slice($rows, 0, 10, true) as $i => $row) {
            $map = [];
            foreach ((array)$row as $ci => $h) {
                $field = $headerMap[$this->normalizeArabicForMatch((string)$h)] ?? '';
                if ($field !== '' && !in_array($field, $map, true)) {
                    $map[$ci] = $field;
                }
            }
            $checks = array_diff(array_values($map), ['room', 'notes']);
            if (in_array('room', $map, true) && count($checks) >= 3) {
                $headerIdx = $i;
                $colMap = $map;
                break;
            }
        }
        if ($headerIdx < 0) {
            return null;
        }

        // بيانات الجولة قبل صف العناوين: اسم المشرف / المقر / المبنى / التاريخ
        $metaNames = [
            'اسم المشرف' => 'supervisor', 'إسم المشرف' => 'supervisor', 'المشرف' => 'supervisor',
            'المقر' => 'campus', 'المبنى' => 'building', 'التاريخ' => 'date',
            'اليوم' => 'day', 'الوقت' => 'time',
        ];
        $metaMap = [];
        foreach ($metaNames as $name => $field) {
            $metaMap[$this->normalizeArabicForMatch($name)] = $field;
        }
        $meta = ['supervisor' => '', 'campus' => '', 'building' => '', 'date' => ''];
        for ($i = 0; $i < $headerIdx; $i++) {
            $row = array_values((array)($rows[$i] ?? []));
            foreach ($row as $ci => $cell) {
                $field = $metaMap[$this->normalizeArabicForMatch((string)$cell)] ?? '';
                if ($field === '' || !array_key_exists($field, $meta) || $meta[$field] !== '') {
                    continue;
                }
                for ($j = $ci + 1; $j < count($row); $j++) {
                    if (trim((string)$row[$j]) !== '') {
                        $meta[$field] = trim((string)$row[$j]);
                        break;
                    }
                }
            }
        }

        // مقر الجولة من بياناتها بس: غيابه ما يعني «الرئيسي»،
        // يختاره المستخدم من مجموعات المعاينة قبل الحفظ
        $campus = $meta['campus'] !== ''
            ? $this->normalizeImportCampus($meta['campus']) : '';
        $buildingRaw = $meta['building'] !== '' ? $meta['building']
            : (preg_match('/^(sheet|worksheet|department|lists?)\s*\d*$/iu', trim($sheetName))
                || preg_match('/^ورقة\s*\d*$/u', trim($sheetName))
                ? '' : trim($sheetName));
        $building = $this->normalizeImportBuilding($buildingRaw);
        $date = trim($meta['date']);
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $date, $m)) {
            $date = sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
        } elseif (preg_match('/^\d{4}-\d{2}-\d{2}/', $date, $m)) {
            $date = $m[0];
        }

        $itemDefs = [
            'cleanliness' => ['cleanliness', 'النظافة'],
            'air_conditioning' => ['air_conditioning', 'التكييف'],
            'lighting' => ['lighting', 'الإضاءة'],
            'student_chairs' => ['student_chairs', 'طاولات وكراسي الطلاب'],
            'projector' => ['projector', 'البروجيكتر'],
            'board' => ['board', 'السبورة'],
            'projection_screen' => ['projection_screen', 'ستارة العرض'],
            'teacher_computer' => ['teacher_computer', 'حاسب المعلم'],
        ];
        $colByField = array_flip($colMap);
        $rooms = [];
        $skipped = 0;
        for ($i = $headerIdx + 1; $i < count($rows); $i++) {
            $row = (array)$rows[$i];
            if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) {
                continue;
            }
            $roomRaw = trim((string)($row[$colByField['room']] ?? ''));
            $roomDigits = strtr($roomRaw, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4',
                                           '٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
            if (preg_match('/^\d+\.0+$/', $roomDigits)) {
                $roomDigits = substr($roomDigits, 0, strpos($roomDigits, '.'));
            }
            if (!ctype_digit($roomDigits)) {
                $skipped++; // صف الاعتماد وغيره
                continue;
            }
            $roomName = 'قاعة ' . (int)$roomDigits;
            $note = isset($colByField['notes'])
                ? trim((string)($row[$colByField['notes']] ?? '')) : '';
            $noteNorm = $this->normalizeArabicForMatch($note);

            $roomNoteParts = ['جولة ميدانية' . ($date !== '' ? ' ' . $date : '')];
            if ($meta['supervisor'] !== '') {
                $roomNoteParts[] = 'المشرف: ' . $meta['supervisor'];
            }
            if ($note !== '') {
                $roomNoteParts[] = 'ملاحظات: ' . $note;
            }

            $items = [];
            foreach ($itemDefs as $field => [$itemType, $label]) {
                if (!isset($colByField[$field])) {
                    continue;
                }
                $statusText = trim((string)($row[$colByField[$field]] ?? ''));
                if ($statusText === '') {
                    continue;
                }
                $itemNotes = $label . ': ' . $statusText;
                if ($field === 'board' && $note !== '' && str_contains($noteNorm, 'سبور')) {
                    $itemNotes .= ' — ' . $note;
                }
                $items[$itemType . '|'] = [
                    'item_type' => $itemType,
                    'quantity' => 1,
                    'status' => $this->normalizeStatusText($statusText),
                    'brand_model' => '',
                    'serial' => '',
                    'notes' => mb_substr($itemNotes, 0, 2000),
                    // الجولة تفحص الحالة ولا تعدّ، فلا نمسح عدداً معروفاً
                    'preserve_quantity' => true,
                ];
            }
            // ملاحظة سبورة بدون حالة بالعمود: تنحفظ على السبورة
            if ($note !== '' && str_contains($noteNorm, 'سبور') && !isset($items['board|'])) {
                $items['board|'] = [
                    'item_type' => 'board', 'quantity' => 1,
                    'status' => 'needs_maintenance', 'brand_model' => '', 'serial' => '',
                    'notes' => mb_substr('السبورة: ' . $note, 0, 2000),
                    'preserve_quantity' => true,
                ];
            }
            // ستارة العرض المقطوعة من الملاحظات عنصر ستارة تالف،
            // إلا إذا عمود ستارة العرض موجود فحالته هي المعتمدة والملاحظة تنضاف له
            if ($note !== '' && (str_contains($noteNorm, 'ستاره العرض')
                || str_contains($noteNorm, 'ستاره عرض'))
                && isset($items['projection_screen|'])) {
                $items['projection_screen|']['notes'] = mb_substr(
                    $items['projection_screen|']['notes'] . ' — ' . $note, 0, 2000);
            } elseif ($note !== '' && (str_contains($noteNorm, 'ستاره العرض')
                || str_contains($noteNorm, 'ستاره عرض'))) {
                $items['projection_screen|'] = [
                    'item_type' => 'projection_screen', 'quantity' => 1,
                    'status' => $this->normalizeStatusText($note) === 'working'
                        ? 'needs_maintenance' : $this->normalizeStatusText($note),
                    'brand_model' => '', 'serial' => '',
                    'notes' => mb_substr('ستارة العرض: ' . $note, 0, 2000),
                    'preserve_quantity' => true,
                ];
            }

            $key = $campus . '|' . $building . '|' . $roomName . '|classroom';
            if (isset($rooms[$key])) {
                // نفس القاعة مكررة بالملف: آخر صف يحدّث عناصرها وملاحظتها
                foreach ($items as $itemKey => $item) {
                    $rooms[$key]['items'][$itemKey] = $item;
                }
                $rooms[$key]['notes'] = implode(' — ', $roomNoteParts);
            } else {
                $rooms[$key] = [
                    'campus' => $campus,
                    'building' => $building,
                    'name' => $roomName,
                    'place_type' => 'classroom',
                    'place_type_explicit' => true,
                    'campus_unknown' => $campus === '',
                    'capacity' => 0,
                    'notes' => implode(' — ', $roomNoteParts),
                    'items' => $items,
                ];
            }
        }
        foreach ($rooms as $key => $roomData) {
            $rooms[$key]['items'] = array_values($roomData['items']);
        }

        return [
            'campus' => $campus,
            'building' => $building,
            'supervisor' => $meta['supervisor'],
            'date' => $date,
            'rooms' => $rooms,
            'skipped' => $skipped,
        ];
    }

    /**
     * العنصر الموجود الذي سيحدّثه الاستيراد: تطابق النوع والرقم التسلسلي،
     * ولعناصر الجولة (حالة بدون رقم تسلسلي) العنصر الوحيد من نفس النوع
     * حتى لو له رقم تسلسلي، فلا تتكرر السبورة أو البروجيكتر.
     */
    private function importExistingItemMatch(array $existingItems, array $item)
    {
        $type = (string)($item['item_type'] ?? '');
        $serial = (string)($item['serial'] ?? '');
        $sameType = [];
        foreach ($existingItems as $existingItem) {
            if ((string)$existingItem->item_type !== $type) {
                continue;
            }
            if ((string)($existingItem->serial ?? '') === $serial) {
                return $existingItem;
            }
            $sameType[] = $existingItem;
        }
        if (!empty($item['preserve_quantity']) && count($sameType) === 1) {
            return $sameType[0];
        }
        return null;
    }

    /** «بدون مقر»/«No campus» اسم ورقة/قيمة عرضية، مو مقر حقيقي */
    private function normalizeImportCampus(string $campus): string
    {
        $campus = trim($campus);
        $sentinels = ['بدون مقر', 'no campus'];
        if (function_exists('t')) {
            $sentinels[] = mb_strtolower(trim(t('classrooms_no_campus')));
        }
        return in_array(mb_strtolower($campus), array_unique($sentinels), true) ? '' : $campus;
    }

    /**
     * اسم ورقة مقصوص لحد Excel (31) أو منظف: يطابَق بمقر قاعات موجود
     * وحيد ينتج نفس الاسم عند التصدير. عمود المقر بالصفوف يغلب أصلاً
     * ويرجع بالاسم الكامل، فهذا احتياط لملفات بلا عمود مقر.
     */
    private function resolveSheetCampus(string $sheetName): string
    {
        $campus = $this->normalizeImportCampus($sheetName);
        if ($campus === '') {
            return '';
        }
        // اسم ورقة عام أو اسم مبنى مو مقر: Sheet1/Department3 ما
        // تصير مقراً جديداً، و«مبنى 3» مبنى لا مقر. المقر يجي من
        // عمود المقر أو اختيار المستخدم بمجموعات المعاينة.
        if (preg_match('/^(sheet|worksheet|workbook|department|lists?|data|import|export)\s*\d*$/iu', $campus)
            || preg_match('/^(ورقة|بيانات|استيراد)\s*\d*$/u', $campus)
            || preg_match('/^(مبن[يى]|مباني|building|bld)\s*\S*$/iu', $campus)
            || preg_match('/^\d+$/', $campus)) {
            return '';
        }
        // ورقة «التخصصات الإنسانية الفيصلية» مو مقر: مكانها المقر
        // الرئيسي طالبات، وما تصير مقراً جديداً باسم الورقة
        if ((str_contains($campus, 'فيصلية') || str_contains($campus, 'الفيصليه'))
            && !str_contains($campus, 'طالبات')) {
            return $this->resolveFaysalyahCampus();
        }
        try {
            $existing = $this->roomModel->getCampuses(null, Classroom::PLACE_TYPES) ?: [];
        } catch (Throwable $e) {
            return $campus;
        }
        if (in_array($campus, $existing, true)) {
            return $campus;
        }
        $clean = static function (string $name): string {
            $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
            $name = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', $name));
            return mb_substr(trim($name, " \t'"), 0, 31);
        };
        $candidates = [];
        foreach ($existing as $known) {
            $known = trim((string)$known);
            if ($known === '' || $known === $campus) continue;
            if ($clean($known) === $campus) {
                $candidates[] = $known;
            } elseif (preg_match('/^(.*) \(\d+\)$/u', $campus, $m)
                && mb_substr($clean($known), 0, mb_strlen($m[1])) === $m[1]
                && mb_strlen($clean($known)) > mb_strlen($m[1])) {
                $candidates[] = $known;
            }
        }
        $candidates = array_values(array_unique($candidates));
        return count($candidates) === 1 ? $candidates[0] : $campus;
    }

    /**
     * تحويل معاينة الاستيراد: fetch ياخذ الرابط JSON بلا تحميل
     * الصفحة مرتين. الرابط يحمل import_preview_ready=<رمز> قبل
     * #، لأن الرجوع لنفس الصفحة مع # بس تغيير جزء عنوان عند
     * المتصفح: لا يعيد التحميل، فيبقى المودال «يحمّل» والمعاينة
     * المحفوظة بالجلسة ما تظهر إلا بإلغاء + تحديث يدوي.
     */
    private function importPreviewRedirect(string $target): void
    {
        $preview = $_SESSION[$this->importPreviewKey()] ?? null;
        if (is_array($preview)
            && (int)($preview['owner_id'] ?? 0) !== $this->importUserId()) {
            $preview = null;
        }
        $token = is_array($preview)
            ? trim((string)($preview['preview_token'] ?? '')) : '';
        if ($token === '') {
            $token = bin2hex(random_bytes(8));
        }
        $fragment = '';
        $hashPos = strpos($target, '#');
        if ($hashPos !== false) {
            $fragment = substr($target, $hashPos);
            $target = substr($target, 0, $hashPos);
        }
        if (!str_contains($target, 'import_preview_ready=')) {
            $target .= (str_contains($target, '?') ? '&' : '?')
                . 'import_preview_ready=' . rawurlencode($token);
        }
        $target .= $fragment;

        if (($_SERVER['HTTP_X_IMPORT_PREVIEW'] ?? '') === 'fetch') {
            $body = json_encode([
                'ok' => true,
                'redirect' => $target,
                'preview_ready' => is_array($preview)
                    && !empty($preview['parsed']),
                'preview_token' => $token,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($body === false) {
                $body = '{"ok":true,"redirect":'
                    . json_encode($target) . '}';
            }
            // نظّف أي إخراج سابق، واكتب الجلسة وحرّر قفلها قبل
            // الرد، وصرّح بطول الجسم وإغلاق الاتصال: رد JSON صغير
            // بدون طول كان ممكن يبقى معلّقاً عند العميل رغم أن
            // المعاينة انحفظت بالجلسة أصلاً.
            while (ob_get_level() > 0) {
                if (!@ob_end_clean()) break;
            }
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=UTF-8');
                header('Cache-Control: no-store, no-cache, must-revalidate');
                header('Content-Length: ' . strlen($body));
                header('Connection: close');
            }
            echo $body;
            @flush();
            exit;
        }
        redirect($target);
    }

    /**
     * حالة معاينة الاستيراد للاسترداد عند إلغاء/مهلة fetch:
     * العميل يسأل هل انبنت معاينة جديدة (رمز مختلف عن اللي
     * كان بالصفحة) فينتقل لها بدل ما يعلّق أو يطلب رفعاً ثانياً.
     */
    public function importPreviewStatus()
    {
        $preview = $_SESSION[$this->importPreviewKey()] ?? null;
        $ready = is_array($preview) && !empty($preview['parsed'])
            && (int)($preview['owner_id'] ?? 0) === $this->importUserId();
        $token = $ready
            ? trim((string)($preview['preview_token'] ?? '')) : '';
        $target = url($this->routeBase() . '/index')
            . '?import_preview_ready='
            . rawurlencode($token !== '' ? $token : bin2hex(random_bytes(8)))
            . '#classrooms-import-preview';
        $body = json_encode([
            'ok' => true,
            'ready' => $ready,
            'preview_token' => $token,
            'file_name' => $ready
                ? (string)($preview['file_name'] ?? '') : '',
            'built_at' => $ready
                ? (int)($preview['built_at'] ?? 0) : 0,
            'redirect' => $target,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            $body = '{"ok":true,"ready":false}';
        }
        while (ob_get_level() > 0) {
            if (!@ob_end_clean()) break;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-store, no-cache, must-revalidate');
            header('Content-Length: ' . strlen($body));
            header('Connection: close');
        }
        echo $body;
        @flush();
        exit;
    }

    public function importPreview()
    {
        // أي خطأ غير متوقع يوقف التحميل برسالة واضحة، ما يعلّق
        // المتصفح على معاينة ما تفتح ولا تقول وش صار
        try {
            $this->importPreviewInternal();
        } catch (Throwable $e) {
            error_log('[ClassroomsController::importPreview] ' . $e->getMessage());
            // فشل الرفع ما يبقي معاينة قديمة تظهر كأنها للملف الجديد
            unset($_SESSION[$this->importPreviewKey()]);
            flash('classrooms_msg', t('msg_classrooms_import_failed'),
                'alert alert-danger');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
        }
    }

    private function importPreviewInternal()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('create'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        // رفع جديد يلغي المعاينة السابقة من أوله: لو فشل الملف
        // الجديد ما تبقى القديمة معروضة وقابلة للحفظ بالغلط
        unset($_SESSION[$this->importPreviewKey()]);
        if (empty($_FILES['classrooms_file']['tmp_name'])
            || !is_uploaded_file($_FILES['classrooms_file']['tmp_name'])) {
            flash('classrooms_msg', t('msg_classrooms_import_choose'), 'alert alert-danger');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
            return;
        }
        if ((int)($_FILES['classrooms_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || (int)($_FILES['classrooms_file']['size'] ?? 0) > 10 * 1024 * 1024) {
            flash('classrooms_msg', t('msg_classrooms_import_unreadable'), 'alert alert-danger');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
            return;
        }
        $fileName = (string)($_FILES['classrooms_file']['name'] ?? '');
        $ext      = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            flash('classrooms_msg', t('msg_classrooms_import_xlsx_only'), 'alert alert-danger');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
            return;
        }
        if (!class_exists('XlsxReader') && defined('APPROOT')
            && is_file(APPROOT . '/libraries/XlsxReader.php')) {
            require_once APPROOT . '/libraries/XlsxReader.php';
        }
        $sheets = class_exists('XlsxReader')
            ? XlsxReader::readAllSheets((string)$_FILES['classrooms_file']['tmp_name'])
            : [];
        $readerError = class_exists('XlsxReader') && method_exists('XlsxReader', 'lastError')
            ? XlsxReader::lastError() : '';
        if ($sheets === [] || $readerError === 'truncated') {
            $msgKey = $readerError === 'truncated'
                ? 'msg_xlsx_truncated'
                : (in_array($readerError, ['needs_zip', 'no_simplexml'], true)
                    ? 'msg_xlsx_needs_zip' : 'msg_classrooms_import_unreadable');
            flash('classrooms_msg', t($msgKey), 'alert alert-danger');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
            return;
        }
        $hiddenSkipped = class_exists('XlsxReader') && method_exists('XlsxReader', 'hiddenSheetsSkipped')
            ? XlsxReader::hiddenSheetsSkipped() : 0;
        // حدود صريحة لعدد الأوراق والصفوف: ملف ضخم ما يعلّق
        // المعاينة ولا يبني معاينة جلسة عملاقة ما تنحفظ أصلاً
        $totalRows = 0;
        foreach ($sheets as $sheetRows) {
            $totalRows += count((array)$sheetRows);
        }
        if (count($sheets) > 64 || $totalRows > 60000) {
            flash('classrooms_msg', t('msg_classrooms_import_too_large'),
                'alert alert-danger');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
            return;
        }

        $parsed  = [];   // "campus|building|name|place_type" => room data + items
        $skipped = 0;
        $scopeSkipped = 0;
        $typeSkipped = 0;
        $importableTypes = $this->importablePlaceTypes();
        $sheetStats = [];
        $tourInfo = null;
        $asfanInfo = null;
        // مقر الحصر من اسم الملف/الأكواد مع مطابقة مقر موجود،
        // والمعاينة تعرضه بمنتقي يقدر المستخدم يغيّره قبل الحفظ
        [$censusCampus, $censusIsAsfan] = $this->detectCensusCampus($fileName, $sheets);
        // روابط محفوظة مبكراً: صف مقره المكتشف برا النطاق بس ربطه
        // المحفوظ داخله يبقى للمعاينة بدل ما يتخطى قبل خطوة الربط
        $preMappings = [];
        if (class_exists('ImportMapping')) {
            try {
                $preMappings = (new ImportMapping())->findForPatterns(
                    ImportMapping::patternCandidates($fileName, $sheets, false),
                    $this->importUserId());
            } catch (Throwable $e) {
                $preMappings = [];
            }
        }
        foreach ($sheets as $sheetName => $rows) {
            $sheetCampus = $this->resolveSheetCampus((string)$sheetName);
            // ورقة القوائم المنسدلة بملف الجولة ليست قاعات
            if (mb_strtolower(trim((string)$sheetName)) === 'lists') {
                continue;
            }
            // حصر عسفان أولاً (أعمدته مميزة)، ثم الجولة، ثم الصيغة العادية
            $asfan = $this->parseAsfanSheet(trim((string)$sheetName), (array)$rows, $fileName, $censusCampus);
            $tour = $asfan ?? $this->parseTourSheet(trim((string)$sheetName), (array)$rows);
            if ($tour !== null) {
                if ($asfan !== null) {
                    if ($asfanInfo === null) {
                        $asfanInfo = ['campus' => $tour['campus'], 'buildings' => [],
                                      'is_asfan' => $censusIsAsfan];
                    }
                    if (!in_array($tour['building'], $asfanInfo['buildings'], true)) {
                        $asfanInfo['buildings'][] = $tour['building'];
                    }
                } else {
                    if ($tourInfo === null) {
                        $tourInfo = [
                            'campus' => $tour['campus'],
                            'campuses' => [],
                            'buildings' => [],
                            'supervisor' => $tour['supervisor'],
                            'date' => $tour['date'],
                        ];
                    }
                    if (!in_array($tour['campus'], $tourInfo['campuses'], true)) {
                        $tourInfo['campuses'][] = $tour['campus'];
                        $tourInfo['campus'] = implode('، ', $tourInfo['campuses']);
                    }
                    if (!in_array($tour['building'], $tourInfo['buildings'], true)) {
                        $tourInfo['buildings'][] = $tour['building'];
                    }
                    if ($tourInfo['supervisor'] === '') {
                        $tourInfo['supervisor'] = $tour['supervisor'];
                    }
                    if ($tourInfo['date'] === '') {
                        $tourInfo['date'] = $tour['date'];
                    }
                }
                $sheetSkipped = (int)$tour['skipped'];
                $sheetRooms = [];
                $sheetItems = 0;
                {
                    foreach ($tour['rooms'] as $key => $roomData) {
                        // نوع ما عند المستخدم صلاحية إنشائه يتخطى
                        // وينحسب بالمعاينة، ما يدخل من باب ثاني
                        if (!in_array((string)($roomData['place_type'] ?? 'classroom'),
                                      $importableTypes, true)) {
                            $typeSkipped++;
                            $sheetSkipped++;
                            continue;
                        }
                        if (!$this->importDestinationInScope(
                            (string)($roomData['campus'] ?? $tour['campus']),
                            (string)($roomData['building'] ?? ''),
                            (string)($roomData['name'] ?? ''))
                            && !$this->importMappingRescuesScope(
                                (string)($roomData['campus'] ?? $tour['campus']),
                                (string)($roomData['building'] ?? ''),
                                $preMappings)) {
                            $scopeSkipped++;
                            $sheetSkipped++;
                            continue;
                        }
                        if (isset($parsed[$key])) {
                            $merged = [];
                            foreach ($parsed[$key]['items'] as $oldItem) {
                                $merged[$oldItem['item_type'] . '|' . ($oldItem['serial'] ?? '')] = $oldItem;
                            }
                            foreach ($roomData['items'] as $item) {
                                $merged[$item['item_type'] . '|' . ($item['serial'] ?? '')] = $item;
                            }
                            $parsed[$key]['items'] = array_values($merged);
                            if ((int)($roomData['capacity'] ?? 0) > 0) {
                                $parsed[$key]['capacity'] = (int)$roomData['capacity'];
                            }
                            if (trim((string)$roomData['notes']) !== '') {
                                $parsed[$key]['notes'] = $roomData['notes'];
                            }
                        } else {
                            $parsed[$key] = $roomData;
                        }
                        $sheetRooms[$key] = true;
                        $sheetItems += count($roomData['items']);
                    }
                }
                $sheetStats[] = [
                    'campus'  => $tour['campus'] . ' — ' . $tour['building'],
                    'rooms'   => count($sheetRooms),
                    'items'   => $sheetItems,
                    'skipped' => $sheetSkipped,
                ];
                $skipped += $sheetSkipped;
                continue;
            }
            if (count($rows) < 2) {
                $sheetStats[] = ['campus' => $sheetCampus !== '' ? $sheetCampus : t('classrooms_no_campus'), 'rooms' => 0, 'items' => 0, 'skipped' => 0];
                continue;
            }
            $headerIdx = -1;
            $colMap    = [];
            foreach (array_slice($rows, 0, 5, true) as $i => $row) {
                $map = [];
                foreach ((array)$row as $ci => $h) {
                    $field = $this->normalizeHeader((string)$h);
                    if ($field !== '' && $field !== '_ignore' && !in_array($field, $map, true)) {
                        $map[$ci] = $field;
                    }
                }
                if (in_array('room_name', $map, true) || in_array('item_type', $map, true)) {
                    $headerIdx = $i;
                    $colMap    = $map;
                    break;
                }
            }
            if ($headerIdx < 0) {
                $sheetStats[] = ['campus' => $sheetCampus !== '' ? $sheetCampus : t('classrooms_no_campus'), 'rooms' => 0, 'items' => 0,
                                 'skipped' => count($rows), 'no_header' => true];
                $skipped += count($rows);
                continue;
            }
            $sheetSkipped = 0;
            $sheetRooms = [];
            $sheetItems = 0;
            // خلايا مدمجة: المقر/المبنى/القاعة تظهر بأول صف وتتكرر ضمنياً
            $last = ['campus' => '', 'building' => '', 'room_name' => '', 'place_type' => ''];
            for ($i = $headerIdx + 1; $i < count($rows); $i++) {
                $row = (array)$rows[$i];
                if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) {
                    continue;
                }
                $assoc = [];
                foreach ($colMap as $ci => $field) {
                    $assoc[$field] = trim((string)($row[$ci] ?? ''));
                }
                foreach (['campus', 'building', 'room_name', 'place_type'] as $carry) {
                    if (trim((string)($assoc[$carry] ?? '')) !== '') {
                        $last[$carry] = trim((string)$assoc[$carry]);
                    } else {
                        $assoc[$carry] = $last[$carry];
                    }
                }
                // عمود المقر يغلب اسم الورقة (ويرجع بالاسم الكامل لو اسم
                // الورقة مقصوص)؛ بدونه اسم الورقة هو المقر.
                // «بدون مقر» بالعمود أو الورقة يعني مقراً فارغاً، مو مقراً جديداً
                $campus = trim((string)($assoc['campus'] ?? '')) !== ''
                    ? $this->normalizeImportCampus((string)$assoc['campus'])
                    : $sheetCampus;
                $building = $this->normalizeImportBuilding((string)($assoc['building'] ?? ''));
                $rawRoom  = trim((string)($assoc['room_name'] ?? ''));
                if ($rawRoom === '') {
                    $sheetSkipped++;
                    continue;
                }
                // رقم مجرد بملف قاعات = قاعة، وبملف مستودعات ومكاتب
                // يبقى الرقم كما هو ونوعه من عمود النوع أو الوضع
                $roomName = ctype_digit($rawRoom) && !$this->isPlaces()
                    ? 'قاعة ' . $rawRoom : $rawRoom;
                [$building, $roomName] = Classroom::normalizeIdentity($building, $roomName);
                [$placeType, $placeTypeExplicit] = $this->detectImportPlaceType(
                    $roomName, (string)($assoc['place_type'] ?? ''));
                if (!$placeTypeExplicit && $this->isPlaces()) {
                    // ملف عادي من صفحة المستودعات والمكاتب بلا دليل
                    // نوع: مكتب افتراضياً؟ لا — مستودع هو الافتراضي
                    // المعلن بالواجهة، ويبقى غير صريح فلا يعيد تصنيف قائم
                    $placeType = 'warehouse';
                }
                if (!in_array($placeType, $importableTypes, true)) {
                    $typeSkipped++;
                    $sheetSkipped++;
                    continue;
                }
                if (!$this->importDestinationInScope($campus, $building, $roomName)
                    && !$this->importMappingRescuesScope($campus, $building, $preMappings)) {
                    $scopeSkipped++;
                    $sheetSkipped++;
                    continue;
                }
                $key = $campus . '|' . $building . '|' . $roomName . '|' . $placeType;
                if (!isset($parsed[$key])) {
                    $parsed[$key] = [
                        'campus'   => $campus,
                        'building' => $building,
                        'name'     => $roomName,
                        'place_type' => $placeType,
                        'place_type_explicit' => $placeTypeExplicit,
                        'capacity' => $this->parseCount((string)($assoc['capacity'] ?? '0')),
                        'notes'    => trim((string)($assoc['room_notes'] ?? '')),
                        'items'    => [],
                    ];
                } else {
                    if ($this->parseCount((string)($assoc['capacity'] ?? '0')) > 0) {
                        $parsed[$key]['capacity'] = $this->parseCount((string)$assoc['capacity']);
                    }
                    if (trim((string)($assoc['room_notes'] ?? '')) !== '') {
                        $parsed[$key]['notes'] = trim((string)$assoc['room_notes']);
                    }
                }
                $sheetRooms[$key] = true;

                $itemType = trim((string)($assoc['item_type'] ?? ''));
                if ($itemType === '') {
                    continue; // صف قاعة فقط بدون عنصر
                }
                $qtyRaw = trim((string)($assoc['quantity'] ?? ''));
                $qtyHasDigits = preg_match(
                    '/[0-9\x{0660}-\x{0669}]/u', $qtyRaw) === 1;
                $statusNorm = $this->normalizeStatusTextOrNull(
                    (string)($assoc['status'] ?? ''));
                $specName = mb_substr(trim((string)($assoc['spec_name'] ?? '')), 0, 190);
                $specUnlinked = in_array(mb_strtolower($specName),
                    ['مو مربوط بنوع', 'غير مربوط بنوع', 'not linked to a type',
                     mb_strtolower(trim(t('classrooms_device_type_none')))], true);
                $parsed[$key]['items'][] = [
                    'item_type'   => $this->normalizeItemType($itemType, $placeType),
                    // كمية/حالة فارغة أو غير مفهومة: الجديد يبدأ
                    // بواحد/شغال، والقائم تبقى قيمته المسجلة
                    'quantity'    => $qtyHasDigits ? $this->parseCount($qtyRaw) : 1,
                    'quantity_blank' => $qtyHasDigits ? 0 : 1,
                    'status'      => $statusNorm ?? 'working',
                    'status_blank' => $statusNorm === null ? 1 : 0,
                    'brand_model' => mb_substr(trim((string)($assoc['brand_model'] ?? '')), 0, 190),
                    'serial'      => mb_substr(trim((string)($assoc['serial'] ?? '')), 0, 190),
                    'notes'       => mb_substr(trim((string)($assoc['notes'] ?? '')), 0, 2000),
                    // عمود نوع الجهاز الإضافي: اسم النوع يرجع الربط،
                    // و«مو مربوط بنوع» فكّ صريح يثبت. غياب العمود (ملفات
                    // قديمة) يبقي المطابقة بالموديل كما كانت.
                    'spec_name'     => $specUnlinked ? '' : $specName,
                    'spec_unlinked' => $specUnlinked ? 1 : 0,
                ];
                $sheetItems++;
            }
            $sheetStats[] = [
                'campus'  => $sheetCampus !== '' ? $sheetCampus : t('classrooms_no_campus'),
                'rooms'   => count($sheetRooms),
                'items'   => $sheetItems,
                'skipped' => $sheetSkipped,
            ];
            $skipped += $sheetSkipped;
        }

        if ($parsed === []) {
            flash('classrooms_msg', t($this->isPlaces() ? 'msg_places_import_empty' : 'msg_classrooms_import_empty'), 'alert alert-warning');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
            return;
        }
        $totalItems = 0;
        foreach ($parsed as $parsedRoom) {
            $totalItems += count((array)($parsedRoom['items'] ?? []));
        }
        if (count($parsed) > 3000 || $totalItems > 20000) {
            flash('classrooms_msg', t('msg_classrooms_import_too_large'),
                'alert alert-danger');
            $this->importPreviewRedirect(url($this->routeBase() . '/index'));
            return;
        }

        // سيريال واحد بقاعتين مختلفتين بالحصر: نفس الجهاز بينحسب
        // مرتين. تنبيه بالمعاينة يسمي السيريال وقاعاته، بدون ما
        // يوقف الاستيراد (القرار للمستخدم قبل الحفظ).
        $duplicateSerials = [];
        if ($asfanInfo !== null) {
            $serialRooms = [];
            foreach ($parsed as $roomData) {
                $roomLabel = trim((string)($roomData['building'] ?? '')
                    . ' — ' . (string)($roomData['name'] ?? ''), ' —');
                foreach ((array)($roomData['items'] ?? []) as $item) {
                    $serial = trim((string)($item['serial'] ?? ''));
                    if ($serial === '') {
                        continue;
                    }
                    $serialKey = mb_strtoupper(preg_replace('/\s+/u', '', $serial) ?? $serial);
                    if (!isset($serialRooms[$serialKey])) {
                        $serialRooms[$serialKey] = ['serial' => $serial, 'rooms' => []];
                    }
                    if (!in_array($roomLabel, $serialRooms[$serialKey]['rooms'], true)) {
                        $serialRooms[$serialKey]['rooms'][] = $roomLabel;
                    }
                }
            }
            foreach ($serialRooms as $entry) {
                if (count($entry['rooms']) > 1) {
                    $duplicateSerials[] = $entry;
                }
            }
            if ($duplicateSerials !== []) {
                $asfanInfo['duplicate_serials'] = $duplicateSerials;
            }
        }

        // تعليق كل صف بمفتاح ثابت ومعامل مكررة وإجراء افتراضي،
        // فالمعاينة تعرض القرار والحفظ يقرأ تجاوزات المستخدم بنفس
        // الفهرس. المكرر افتراضيه التخطي، فلا ينحسب قاعة جديدة.
        $parsedList = array_values($parsed);
        // أنماط ربط محفوظ لهالملف ومجموعات مقر/مبنى للمعاينة
        $mappingPatterns = class_exists('ImportMapping')
            ? ImportMapping::patternCandidates($fileName, $sheets, $asfanInfo !== null)
            : [];
        [$parsedList, $importGroups] = $this->buildImportGroups(
            $parsedList, $mappingPatterns);
        // الأماكن القائمة مرة وحدة للمعاينة كلها (مو لكل صف)
        $existingPlacesIndex = $this->importExistingPlacesIndex();
        foreach ($parsedList as $importIndex => &$roomData) {
            $parsedType = Classroom::normalizePlaceType(
                (string)($roomData['place_type'] ?? 'classroom'));
            [$effectiveCampus, $effectiveBuilding] =
                $this->importEffectivePlace($roomData, $importGroups);
            $roomData['effective_campus'] = $effectiveCampus;
            $roomData['effective_building'] = $effectiveBuilding;
            $duplicateLabs = $parsedType === 'classroom'
                ? $this->duplicateLabsFor($effectiveCampus, $effectiveBuilding,
                    (string)($roomData['name'] ?? ''))
                : [];
            $roomData['import_index'] = $importIndex;
            $roomData['import_key'] = (string)($roomData['campus'] ?? '') . '|'
                . (string)($roomData['building'] ?? '') . '|'
                . (string)($roomData['name'] ?? '') . '|' . $parsedType;
            $roomData['parsed_place_type'] = $parsedType;
            // تفاصيل معمل قسم ثانٍ ما تظهر لمن ما عنده عرض معامل:
            // يبقى التخطي الآمن وتحذير عام بلا اسم/مقر المعمل
            $canSeeLabs = !function_exists('can') || can('labs.view');
            $roomData['duplicate_lab_hidden'] = $duplicateLabs !== []
                && !$canSeeLabs;
            $roomData['duplicate_labs'] = $canSeeLabs
                ? array_map(static fn(array $lab): array => [
                    'id' => (int)($lab['id'] ?? 0),
                    'name' => (string)($lab['name'] ?? ''),
                    'clean_name' => (string)($lab['clean_name'] ?? ''),
                    'campus' => (string)($lab['campus'] ?? ''),
                    'building' => (string)($lab['building'] ?? ''),
                    'number' => isset($lab['number']) ? (int)$lab['number'] : null,
                    'location_id' => (int)($lab['location_id'] ?? 0),
                ], $duplicateLabs)
                : array_map(static fn(array $lab): array => [
                    'id' => 0, 'name' => '', 'clean_name' => '',
                    'campus' => '', 'building' => '', 'number' => null,
                    'location_id' => 0,
                ], $duplicateLabs);
            $defaultAction = $this->importDefaultAction(
                $roomData, $duplicateLabs);
            // نوع افتراضي محفوظ للمجموعة يعبّي القرار، بس تخطي
            // مكرر المعمل يبقى آمناً فوقه لين يختار المستخدم
            $mappedAction = (string)($importGroups[
                (int)($roomData['import_group'] ?? -1)]['mapped_action'] ?? '');
            // ربط محفوظ لنوع ما عند المستخدم صلاحية إنشائه الحين
            // ما يعبّي قراراً بينرفض بالحفظ؛ التخطي المحفوظ يبقى
            if ($mappedAction !== '' && $mappedAction !== 'skip'
                && !(in_array($mappedAction, $importableTypes, true)
                    || ($mappedAction === 'lab'
                        && (!function_exists('can') || can('labs.create'))))) {
                $mappedAction = '';
            }
            if ($mappedAction !== '' && $defaultAction !== 'skip') {
                $defaultAction = $mappedAction;
            }
            // نفس الهوية قائمة بنوع ثانٍ (قاعة/مستودع/مكتب):
            // تحذير بالمعاينة. نوع صريح/مستنتج (STORE) يعيد
            // تصنيفها، ونوع غامض افتراضيه التخطي فلا تتكرر الهوية
            $roomData['existing_other_type'] = null;
            $roomData['existing_other_type_hidden'] = false;
            if (in_array($defaultAction, Classroom::PLACE_TYPES, true)) {
                $existingAny = $this->importExistingPlace(
                    $existingPlacesIndex, $effectiveCampus, $effectiveBuilding,
                    (string)($roomData['name'] ?? ''), Classroom::PLACE_TYPES);
                if ($existingAny) {
                    $existingType = Classroom::normalizePlaceType(
                        (string)($existingAny->place_type ?? 'classroom'));
                    if ($existingType !== $defaultAction) {
                        // مكان قسم ثانٍ: تفاصيله لمن عنده عرض قسمه
                        // بس، وغيره يشوف تحذيراً عاماً والتخطي الآمن
                        if ($this->canViewPlaceType($existingType)) {
                            $roomData['existing_other_type'] = [
                                'id' => (int)$existingAny->id,
                                'place_type' => $existingType,
                                'name' => (string)($existingAny->name ?? ''),
                                'campus' => (string)($existingAny->campus ?? ''),
                                'building' => (string)($existingAny->building ?? ''),
                            ];
                        } else {
                            $roomData['existing_other_type_hidden'] = true;
                        }
                        if (empty($roomData['place_type_explicit'])
                            && $mappedAction === ''
                            && $defaultAction === $parsedType) {
                            $defaultAction = 'skip';
                        }
                    }
                }
            }
            $roomData['default_action'] = $defaultAction;
        }
        unset($roomData);
        $parsed = $parsedList;

        $newRooms = $updRooms = $newItems = $updItems = 0;
        $reclassifiedRooms = 0;
        $duplicateLabRooms = $duplicateSkippedItems = 0;
        $otherTypeRooms = $otherTypeSkippedRooms = 0;
        $roomsByType = ['classroom' => 0, 'warehouse' => 0, 'office' => 0];
        // حسم المكان القائم لكل صف من الفهرس، وعناصر القائمين
        // باستعلام واحد، بدل استعلامين/ثلاثة لكل قاعة بالمعاينة
        $existingByParsedIndex = [];
        $existingIdsForItems = [];
        foreach ($parsed as $parsedIndex => $roomData) {
            $parsedType0 = (string)($roomData['parsed_place_type'] ?? 'classroom');
            $defaultAction0 = (string)($roomData['default_action'] ?? $parsedType0);
            if ($defaultAction0 === 'skip') {
                continue;
            }
            $roomPlaceType0 = Classroom::normalizePlaceType($defaultAction0);
            $existing0 = $this->importExistingPlace(
                $existingPlacesIndex,
                (string)($roomData['effective_campus'] ?? $roomData['campus']),
                (string)($roomData['effective_building'] ?? $roomData['building']),
                (string)$roomData['name'], [$roomPlaceType0]);
            $reclassified0 = false;
            if (!$existing0 && (!empty($roomData['place_type_explicit'])
                || $defaultAction0 !== $parsedType0)) {
                $existing0 = $this->importExistingPlace(
                    $existingPlacesIndex,
                    (string)($roomData['effective_campus'] ?? $roomData['campus']),
                    (string)($roomData['effective_building'] ?? $roomData['building']),
                    (string)$roomData['name'], Classroom::PLACE_TYPES);
                $reclassified0 = $existing0 !== null;
            }
            $existingByParsedIndex[$parsedIndex] = [$existing0, $reclassified0];
            if ($existing0) {
                $existingIdsForItems[] = (int)$existing0->id;
            }
        }
        $existingItemsByRoom = $existingIdsForItems !== []
            && method_exists($this->roomModel, 'getItemsForClassrooms')
            ? $this->roomModel->getItemsForClassrooms($existingIdsForItems)
            : [];
        foreach ($parsed as $parsedIndex => $roomData) {
            $parsedType = (string)($roomData['parsed_place_type'] ?? 'classroom');
            $defaultAction = (string)($roomData['default_action'] ?? $parsedType);
            if (!empty($roomData['duplicate_labs'])) {
                $duplicateLabRooms++;
            }
            if (!empty($roomData['existing_other_type'])
                || !empty($roomData['existing_other_type_hidden'])) {
                $otherTypeRooms++;
            }
            if ($defaultAction === 'skip') {
                // مرتبط بمعمل قائم أو هوية قائمة بنوع ثانٍ غامض:
                // لا مكان جديد ولا عناصر تنحسب بالأعداد
                if (!empty($roomData['duplicate_labs'])) {
                    $duplicateSkippedItems += count((array)($roomData['items'] ?? []));
                }
                if ((!empty($roomData['existing_other_type'])
                        || !empty($roomData['existing_other_type_hidden']))
                    && empty($roomData['duplicate_labs'])) {
                    $otherTypeSkippedRooms++;
                }
                continue;
            }
            $roomPlaceType = Classroom::normalizePlaceType($defaultAction);
            $roomsByType[$roomPlaceType]++;
            [$existing, $wasReclassified] =
                $existingByParsedIndex[$parsedIndex] ?? [null, false];
            if ($wasReclassified) {
                $reclassifiedRooms++;
            }
            if ($existing) {
                $updRooms++;
                $existingItems = $existingItemsByRoom[(int)$existing->id] ?? [];
            } else {
                $newRooms++;
                $existingItems = [];
            }
            foreach ($roomData['items'] as $item) {
                if ($this->importExistingItemMatch($existingItems, $item)) {
                    $updItems++;
                } else {
                    $newItems++;
                }
            }
        }

        $_SESSION[$this->importPreviewKey()] = [
            'preview_token' => bin2hex(random_bytes(16)),
            'owner_id' => $this->importUserId(),
            'mode' => $this->isPlaces() ? 'places' : 'classrooms',
            'built_at' => time(),
            'file_name' => $fileName,
            'parsed'    => $parsed,
            'sheets'    => $sheetStats,
            'tour'      => $tourInfo,
            'asfan'     => $asfanInfo,
            'groups'    => $importGroups,
            'mapping_patterns' => $mappingPatterns,
            'stats'     => [
                'new_rooms' => $newRooms, 'upd_rooms' => $updRooms,
                'new_items' => $newItems, 'upd_items' => $updItems,
                'skipped' => $skipped, 'scope_skipped' => $scopeSkipped,
                'type_skipped' => $typeSkipped,
                'reclassified_rooms' => $reclassifiedRooms,
                'rooms_by_type' => $roomsByType,
                'duplicate_lab_rooms' => $duplicateLabRooms,
                'duplicate_skipped_rooms' => $duplicateLabRooms,
                'duplicate_skipped_items' => $duplicateSkippedItems,
                'other_type_rooms' => $otherTypeRooms,
                'other_type_skipped_rooms' => $otherTypeSkippedRooms,
            ],
        ];
        if ($hiddenSkipped > 0) {
            flash('classrooms_msg', t('msg_xlsx_hidden_sheets_skipped', ['count' => $hiddenSkipped]),
                'alert alert-warning');
        }
        $this->importPreviewRedirect(url($this->routeBase() . '/index') . '#classrooms-import-preview');
    }

    public function importCommit()
    {
        if (function_exists('requireCan')) {
            requireCan($this->perm('create'), $this->routeBase() . '/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $preview = $_SESSION[$this->importPreviewKey()] ?? null;
        if (!$preview || empty($preview['parsed'])) {
            flash('classrooms_msg', t('msg_classrooms_import_no_preview'), 'alert alert-warning');
            redirect(url($this->routeBase() . '/index'));
            return;
        }
        // حقل أخير بنموذج المعاينة: غيابه يعني PHP قصّ النموذج
        // عند max_input_vars، فقرارات صفوف أخيرة ضاعت بصمت.
        // نوقف الحفظ كله والمعاينة تبقى، ما نحفظ نصف قرارات.
        if (empty($_POST['import_form_end'])) {
            flash('classrooms_msg', t('msg_classrooms_import_form_truncated'),
                'alert alert-danger');
            redirect(url($this->routeBase() . '/index')
                . '#classrooms-import-preview');
            return;
        }
        // الحفظ مربوط برمز المعاينة وصاحبها ووضعها: تبويب قديم
        // ما يحفظ معاينة ملف ثانٍ انرفع بعده بنفس الجلسة
        $submittedToken = trim((string)($_POST['import_preview_token'] ?? ''));
        if ((int)($preview['owner_id'] ?? 0) !== $this->importUserId()
            || (string)($preview['mode'] ?? '')
                !== ($this->isPlaces() ? 'places' : 'classrooms')
            || $submittedToken === ''
            || !hash_equals(
                (string)($preview['preview_token'] ?? ''), $submittedToken)) {
            flash('classrooms_msg', t('msg_classrooms_import_stale_preview'),
                'alert alert-danger');
            redirect(url($this->routeBase() . '/index')
                . '#classrooms-import-preview');
            return;
        }
        $roomsDone = $itemsDone = $scopeSkipped = $typeSkipped = $reclassified = 0;
        $duplicateSkipped = $labLinked = $labCreated = $labSkipped = 0;
        $typeOverridden = $userSkipped = $otherTypeSkipped = $editSkipped = 0;
        $mappingSaved = $mappingCleared = $mappingSkipped = 0;
        $mappingNoPattern = false;
        $importableTypes = $this->importablePlaceTypes();
        $actionOverrides = isset($_POST['import_action'])
            && is_array($_POST['import_action']) ? $_POST['import_action'] : [];
        // مقر الحصر المختار/المؤكد بالمعاينة: نص حر يغلب المنتقي،
        // وغيابهما (معاينة قديمة) يبقي مقر المعاينة كما هو
        $censusCampusOverride = null;
        if (isset($_POST['census_campus_custom']) && trim((string)$_POST['census_campus_custom']) !== '') {
            $censusCampusOverride = mb_substr(trim((string)$_POST['census_campus_custom']), 0, 190);
        } elseif (isset($_POST['census_campus'])) {
            $censusCampusOverride = mb_substr(trim((string)$_POST['census_campus']), 0, 190);
        }
        // مقر مكتشف بالمعاينة ما يرجع «بدون مقر» بالحفظ: اختيار
        // فارغ (منتقي ما انختار) يبقي المقر المكتشف/المقترح
        if ($censusCampusOverride === ''
            && trim((string)($preview['asfan']['campus'] ?? '')) !== '') {
            $censusCampusOverride = trim((string)$preview['asfan']['campus']);
        }
        // ربط المجموعات من المعاينة: مقر/مبنى/نوع افتراضي لكل
        // مجموعة، فوق منتقي مقر الحصر العام وتحت قرار كل صف
        $importGroups = array_values((array)($preview['groups'] ?? []));
        if ($importGroups === []) {
            // معاينة قديمة بلا مجموعات: نبنيها من المقر+المبنى
            [$ignoredRows, $importGroups] = $this->buildImportGroups(
                array_values((array)$preview['parsed']), []);
        }
        $groupInput = static function (string $field) : array {
            return isset($_POST[$field]) && is_array($_POST[$field])
                ? $_POST[$field] : [];
        };
        $groupCampuses = $groupInput('import_group_campus');
        $groupCampusCustoms = $groupInput('import_group_campus_custom');
        $groupBuildings = $groupInput('import_group_building');
        $groupActions = $groupInput('import_group_action');
        $finalPlaces = [];
        $unknownCensusCampus = false;
        foreach ($preview['parsed'] as $parsedPos => $roomData) {
            $gid = isset($roomData['import_group'])
                ? (int)$roomData['import_group'] : -1;
            if ($gid < 0 || !isset($importGroups[$gid])) {
                // معاينة قديمة: طابق المجموعة بمفتاح المقر+المبنى
                $gid = 0;
                foreach ($importGroups as $candidate) {
                    if ((string)($candidate['campus'] ?? '')
                            === trim((string)($roomData['campus'] ?? ''))
                        && (string)($candidate['building'] ?? '')
                            === trim((string)($roomData['building'] ?? ''))) {
                        $gid = (int)$candidate['id'];
                        break;
                    }
                }
            }
            $group = $importGroups[$gid] ?? [];
            $groupCampus = trim((string)($groupCampusCustoms[$gid] ?? '')) !== ''
                ? mb_substr(trim((string)$groupCampusCustoms[$gid]), 0, 190)
                : mb_substr(trim((string)($groupCampuses[$gid] ?? '')), 0, 190);
            $campus = $this->normalizeImportCampus(
                (string)($roomData['campus'] ?? ''));
            if ($groupCampus !== '') {
                $campus = $this->normalizeImportCampus($groupCampus);
            } elseif (!empty($roomData['census'])
                && $censusCampusOverride !== null
                && $censusCampusOverride !== '') {
                $campus = $this->normalizeImportCampus($censusCampusOverride);
            } elseif (trim((string)($group['mapped_campus'] ?? '')) !== '') {
                $campus = trim((string)$group['mapped_campus']);
            } elseif (!empty($preview['asfan']['is_asfan'])
                && mb_stripos($campus, 'عسفان') !== false) {
                // سلوك عسفان القديم: المقر المدموج الموجود يغلب الافتراضي
                $campus = $this->roomModel->resolveCampusContaining('عسفان', 'عسفان');
            }
            $groupBuilding = mb_substr(
                trim((string)($groupBuildings[$gid] ?? '')), 0, 190);
            $building = $groupBuilding !== ''
                ? $groupBuilding
                : (trim((string)($group['mapped_building'] ?? '')) !== ''
                    ? trim((string)$group['mapped_building'])
                    : (string)($roomData['building'] ?? ''));
            $groupAction = mb_strtolower(trim((string)($groupActions[$gid] ?? '')));
            if (!in_array($groupAction,
                ['skip', 'lab', 'classroom', 'warehouse', 'office'], true)) {
                $groupAction = '';
            }
            // نوع المجموعة المحفوظ انطبق أصلاً على افتراضي الصف،
            // فإرساله كما هو مو اختيار جديد يتجاوز تخطي المكرر
            if ($groupAction !== ''
                && $groupAction === (string)($group['mapped_action'] ?? '')) {
                $groupAction = '';
            }
            $finalPlaces[$parsedPos] = [
                'campus' => $campus,
                'building' => $this->normalizeImportBuilding($building),
                'group' => $gid,
                'group_action' => $groupAction,
            ];
            if ((!empty($roomData['census'])
                    || !empty($roomData['campus_unknown']))
                && $campus === '') {
                $unknownCensusCampus = true;
            }
        }
        // مقر حصر مجهول ما ينخمّن ولا ينحفظ «بدون مقر»: المعاينة
        // تبقى، والمستخدم يختار/يكتب مقر المجموعة ثم يحفظ
        if ($unknownCensusCampus) {
            flash('classrooms_msg',
                t('msg_classrooms_import_campus_required'),
                'alert alert-danger');
            redirect(url($this->routeBase() . '/index')
                . '#classrooms-import-preview');
            return;
        }
        // حفظ الاستيراد كله معاملة وحدة: أماكن وعناصر ومعامل
        // ومواقع وربط محفوظ، يا تنحفظ كلها يا ولا شيء والمعاينة
        // تبقى لإعادة المحاولة. أي DDL (ensureTables) يسبق البدء
        // لأن MySQL يثبّت المعاملة ضمنياً عند DDL.
        if (class_exists('Lab')) {
            new Lab();
        }
        if (class_exists('ImportMapping')
            && (!empty($_POST['import_mapping_clear'])
                || !empty($_POST['import_mapping_remember']))) {
            (new ImportMapping())->ensureTables();
        }
        try {
            if (!$this->roomModel->beginImportTransaction()) {
                throw new RuntimeException(
                    'Import transaction already active');
            }
        } catch (Throwable $e) {
            error_log('[Classrooms import commit] ' . $e->getMessage());
            flash('classrooms_msg', t('msg_classrooms_import_commit_failed'),
                'alert alert-danger');
            redirect(url($this->routeBase() . '/index')
                . '#classrooms-import-preview');
            return;
        }
        try {
        foreach ($preview['parsed'] as $parsedPos => $roomData) {
            // معاملة انقطعت من تحتنا (deadlock): نوقف قبل أي
            // كتابة ثانية برا المعاملة
            if (!$this->roomModel->importTransactionActive()) {
                throw new RuntimeException('Import transaction lost');
            }
            $roomData['campus'] = $finalPlaces[$parsedPos]['campus'];
            $roomData['building'] = $finalPlaces[$parsedPos]['building'];
            [$roomData['building'], $roomData['name']] = Classroom::normalizeIdentity((string)($roomData['building'] ?? ''), (string)($roomData['name'] ?? ''));
            // إجراء الصف: تجاوز المستخدم بفهرس المعاينة، وإلا
            // الافتراضي. القائمة ترسل الافتراضي نفسه لكل صف،
            // فالتجاوز الصريح هو اللي يختلف عن افتراضي المعاينة؛
            // كذا تغيير المقر بالحفظ ما يحوّل افتراضياً قديماً
            // لموافقة على قاعة مكررة ما شاف تحذيرها المستخدم.
            $parsedType = Classroom::normalizePlaceType(
                (string)($roomData['parsed_place_type']
                    ?? $roomData['place_type'] ?? 'classroom'));
            $roomData['place_type'] = $parsedType;
            $storedDefault = (string)($roomData['default_action'] ?? '');
            if (!in_array($storedDefault,
                ['skip', 'lab', 'classroom', 'warehouse', 'office'], true)) {
                $storedDefault = $this->importDefaultAction($roomData, []);
            }
            $importIndex = isset($roomData['import_index'])
                ? (int)$roomData['import_index'] : (int)$parsedPos;
            $submittedAction = isset($actionOverrides[$importIndex])
                ? mb_strtolower(trim((string)$actionOverrides[$importIndex])) : null;
            if ($submittedAction !== null && !in_array($submittedAction,
                ['skip', 'lab', 'classroom', 'warehouse', 'office'], true)) {
                $submittedAction = null;
            }
            // إعادة فحص التكرار بعد تجاوز المقر وقبل أي إنشاء،
            // ويشمل تحويل صف مستودع/مكتب لقاعة بنفس رقم معمل
            $duplicateLabs = ($parsedType === 'classroom'
                || $submittedAction === 'classroom')
                ? $this->duplicateLabsFor((string)$roomData['campus'],
                    (string)$roomData['building'], (string)$roomData['name'])
                : [];
            $explicitOverride = $submittedAction !== null
                && $submittedAction !== $storedDefault ? $submittedAction : null;
            // قرار الصف الصريح يغلب نوع المجموعة، ونوع المجموعة
            // يغلب الافتراضي المحسوب
            if ($explicitOverride === null
                && ($finalPlaces[$parsedPos]['group_action'] ?? '') !== '') {
                $explicitOverride = $finalPlaces[$parsedPos]['group_action'];
            }
            if ($explicitOverride !== null) {
                $action = $explicitOverride;
                // تجاوز «قاعة» الصريح يمشي بس لو التحذير انعرض
                // بالمعاينة لهالصف؛ مكرر ظهر بتغيير المقر أو
                // بالتحويل لقاعة ما شافه المستخدم فيتخطى آمناً
                if ($action === 'classroom' && $duplicateLabs !== []
                    && empty($roomData['duplicate_labs'])) {
                    $action = 'skip';
                } elseif ($action !== $parsedType) {
                    $typeOverridden++;
                }
            } elseif ($duplicateLabs !== []) {
                // بلا تجاوز صريح: مكرر المعمل يتخطى بعناصره،
                // وما تنشأ قاعة أبداً. اختيار «قاعة» الصريح وحده
                // يتجاوز التحذير.
                $action = 'skip';
            } else {
                // افتراضي التخطي يبقى تخطياً مهما كان سببه: مكرر
                // معمل، هوية قائمة بنوع ثانٍ، أو ربط محفوظ اختار
                // التخطي لهالمجموعة. ما يرجع لنوع الملف من عنده؛
                // اختيار نوع صريح بالصف/المجموعة وحده يتجاوزه.
                $action = $storedDefault;
            }
            if ($action === 'skip') {
                if ($duplicateLabs !== []) {
                    $duplicateSkipped++;
                } else {
                    $userSkipped++;
                }
                continue;
            }
            if ($action === 'lab') {
                // إنشاء معمل فوق هوية مكان قائم بقسم ثانٍ إعادة
                // تصنيف مقنّعة: يحتاج تعديل قسم المكان القائم،
                // والارتباط بمعمل قائم وحده ما يغيّر شيئاً فيمر
                if ($duplicateLabs === []) {
                    $existingPlace = $this->roomModel
                        ->findByCampusBuildingName(
                            (string)$roomData['campus'],
                            (string)$roomData['building'],
                            (string)$roomData['name'],
                            Classroom::PLACE_TYPES);
                    if ($existingPlace && !$this->canEditPlaceType(
                        (string)($existingPlace->place_type ?? 'classroom'))) {
                        $editSkipped++;
                        continue;
                    }
                }
                [$labStatus] = $this->createLabFromImport($roomData);
                if ($labStatus === 'linked') {
                    $labLinked++;
                } elseif ($labStatus === 'created') {
                    $labCreated++;
                } else {
                    $labSkipped++;
                }
                continue;
            }
            // معاينة قديمة بلا نوع = قاعة، والصلاحية تنفحص من جديد
            // وقت الحفظ فما تدخل أنواع انلغت صلاحيتها بعد المعاينة.
            // المستودع/المكتب يبقى باسمه، وتحويل صف مستودع لقاعة
            // (والعكس) يمشي على النوع المختار وإعادة التصنيف تحت.
            $roomPlaceType = Classroom::normalizePlaceType($action);
            if (!in_array($roomPlaceType, $importableTypes, true)) {
                $typeSkipped++;
                continue;
            }
            $existing = $this->roomModel->findByCampusBuildingName(
                (string)$roomData['campus'], (string)$roomData['building'], (string)$roomData['name'],
                [$roomPlaceType]
            );
            if (!$existing) {
                // نفس الهوية بنوع ثانٍ: نوع صريح/مختار يعيد تصنيفها
                // بمكانها، ونوع غامض بلا اختيار يتخطى فلا تتكرر
                // الهوية قاعةً ومستودعاً بنفس الوقت
                $existing = $this->roomModel->findByCampusBuildingName(
                    (string)$roomData['campus'], (string)$roomData['building'], (string)$roomData['name'],
                    Classroom::PLACE_TYPES
                );
                if ($existing) {
                    if ($explicitOverride === null
                        && empty($roomData['place_type_explicit'])
                        && $roomPlaceType === $parsedType) {
                        $otherTypeSkipped++;
                        continue;
                    }
                }
            }
            if (!$this->destinationInScope(
                (string)$roomData['campus'], (string)$roomData['building'], $existing)) {
                $scopeSkipped++;
                continue;
            }
            if ($existing) {
                // مكان قائم: تحديثه أو إعادة تصنيفه تعديل، فيحتاج
                // صلاحية تعديل قسمه الحالي، وإعادة التصنيف تحتاج
                // تعديل القسم الهدف بعد فوق إنشائه. إنشاء وحده
                // ما يعدّل قائماً ولا ينقله بين الأقسام.
                $existingType = Classroom::normalizePlaceType(
                    (string)($existing->place_type ?? 'classroom'));
                if (!$this->canEditPlaceType($existingType)
                    || ($existingType !== $roomPlaceType
                        && !$this->canEditPlaceType($roomPlaceType))) {
                    $editSkipped++;
                    continue;
                }
            }
            if ($existing) {
                $roomId = (int)$existing->id;
                $capacity = (int)($roomData['capacity'] ?? 0) > 0
                    ? (int)$roomData['capacity'] : (int)($existing->capacity ?? 0);
                $notes = trim((string)($roomData['notes'] ?? '')) !== ''
                    ? (string)$roomData['notes'] : (string)($existing->notes ?? '');
                if ($capacity !== (int)($existing->capacity ?? 0)
                    || $notes !== (string)($existing->notes ?? '')
                    || trim((string)($existing->building ?? '')) !== (string)$roomData['building']
                    || trim((string)($existing->name ?? '')) !== (string)$roomData['name']
                    || Classroom::normalizePlaceType((string)($existing->place_type ?? 'classroom')) !== $roomPlaceType) {
                    try {
                        $this->roomModel->update($roomId, [
                            'name' => (string)$roomData['name'],
                            'campus' => (string)$existing->campus,
                            'building' => (string)$roomData['building'],
                            'capacity' => $capacity,
                            'place_type' => $roomPlaceType,
                            'location_id' => (int)($existing->location_id ?? 0),
                            'notes' => $notes,
                        ]);
                    } catch (Throwable $e) {
                        // إعادة تصنيف ممنوعة لحجز مستقبلي مؤكد:
                        // يتخطى هالصف وحده، ما يرجع الاستيراد كله
                        if (str_starts_with(
                            $e->getMessage(), 'future_bookings:')) {
                            $editSkipped++;
                            continue;
                        }
                        throw $e;
                    }
                    if (Classroom::normalizePlaceType(
                        (string)($existing->place_type ?? 'classroom'))
                            !== $roomPlaceType) {
                        $reclassified++;
                    }
                }
            } else {
                $roomId = $this->roomModel->create([
                    'name' => (string)$roomData['name'],
                    'campus' => (string)$roomData['campus'],
                    'building' => (string)$roomData['building'],
                    'capacity' => (int)($roomData['capacity'] ?? 0),
                    'place_type' => $roomPlaceType,
                    'notes' => (string)($roomData['notes'] ?? ''),
                ]);
            }
            $this->roomModel->syncLocation($roomId, class_exists('Location') && Location::canMaintainBuildingTree());
            $roomsDone++;
            $existingItems = $existing ? $this->roomModel->getItems($roomId) : [];
            foreach (($roomData['items'] ?? []) as $item) {
                $item = is_array($item) ? $item : [];
                if (!empty($item['preserve_quantity'])
                    || !empty($item['preserve_status'])
                    || !empty($item['quantity_blank'])
                    || !empty($item['status_blank'])) {
                    $oldItem = $this->importExistingItemMatch($existingItems, $item);
                    if ($oldItem) {
                        if (!empty($item['preserve_quantity'])) {
                            // تحديث نفس العنصر برقمه التسلسلي وعدده المعروف
                            $item['serial'] = (string)($oldItem->serial ?? '');
                            if ((int)($oldItem->quantity ?? 0) > 0) {
                                $item['quantity'] = (int)$oldItem->quantity;
                            }
                        }
                        // كمية/حالة فارغة بالملف تبقي المسجلة،
                        // والصريحة بس تحدّثها
                        if (!empty($item['quantity_blank'])) {
                            $item['quantity'] = (int)($oldItem->quantity ?? 0);
                        }
                        if (!empty($item['preserve_status'])
                            || !empty($item['status_blank'])) {
                            $item['status'] = (string)($oldItem->status ?? 'working');
                        }
                    }
                }
                unset($item['preserve_quantity'], $item['preserve_status']);
                $this->roomModel->addItem($roomId, $item);
                $itemsDone++;
                // عنصر انضاف بنفس الاستيراد يدخل قائمة القائمين،
                // فصف مكرر بعده بكمية/حالة فارغة ما يدهسه
                $existingItems[] = (object)[
                    'item_type' => (string)($item['item_type'] ?? ''),
                    'serial' => (string)($item['serial'] ?? ''),
                    'quantity' => (int)($item['quantity'] ?? 0),
                    'status' => (string)($item['status'] ?? 'working'),
                ];
            }
        }
        // ربط محفوظ: مسح يغلب الحفظ، وبس بتأكيد المستخدم
        // وبصلاحية تعديل هالقسم فوق إنشاء الاستيراد، ولربطه هو
        // بس. داخل نفس معاملة الحفظ: فشله يرجع بالاستيراد كله
        // والمعاينة تبقى، ما ينحفظ نصف ونصف.
        $mappingPatterns = array_values((array)($preview['mapping_patterns'] ?? []));
        $wantMappingClear = !empty($_POST['import_mapping_clear']);
        $wantMappingRemember = !empty($_POST['import_mapping_remember']);
        if (($wantMappingClear || $wantMappingRemember)
            && class_exists('ImportMapping')) {
            $canManageMapping = !function_exists('can')
                || can($this->perm('edit'));
            if (!$canManageMapping) {
                $mappingSkipped = 1;
            } elseif ($mappingPatterns === []) {
                // اسم ملف عام وبلا أكواد غالبة: ما فيه نمط محدد
                // ينحفظ عليه الربط بدون ما يعم على ملفات ثانية
                $mappingNoPattern = $wantMappingRemember;
            } else {
                $mappingModel = new ImportMapping();
                if ($wantMappingClear) {
                    $mappingCleared = $mappingModel->deleteForPatterns(
                        $mappingPatterns, $this->importUserId());
                    if ($mappingCleared < 0) {
                        throw new RuntimeException(
                            'Import mapping clear failed');
                    }
                } else {
                    // الحفظ تحت النمط الأخص بس (اسم الملف المحدد
                    // أو بادئة الأكواد)، ما يتضاعف على كل نمط
                    $savePattern = (string)$mappingPatterns[0];
                    foreach ($importGroups as $group) {
                        $gid = (int)$group['id'];
                        if (trim((string)($group['group_key'] ?? '')) === '') {
                            continue;
                        }
                        $groupFinal = null;
                        foreach ($finalPlaces as $finalPlace) {
                            if ((int)$finalPlace['group'] === $gid) {
                                $groupFinal = $finalPlace;
                                break;
                            }
                        }
                        if ($groupFinal === null
                            || trim((string)$groupFinal['campus']) === '') {
                            continue;
                        }
                        $saveAction = mb_strtolower(trim(
                            (string)($groupActions[$gid] ?? '')));
                        if (!in_array($saveAction,
                            ['skip', 'lab', 'classroom', 'warehouse', 'office'],
                            true)) {
                            $saveAction = (string)($group['mapped_action'] ?? '');
                        }
                        if (!$mappingModel->saveMapping(
                            $savePattern,
                            (string)($group['group_key'] ?? ''),
                            (string)$groupFinal['campus'],
                            (string)$groupFinal['building'],
                            $saveAction,
                            $this->importUserId())) {
                            throw new RuntimeException(
                                'Import mapping save failed');
                        }
                        $mappingSaved++;
                    }
                }
            }
        }
        $this->roomModel->commitImportTransaction();
        } catch (Throwable $e) {
            $this->roomModel->rollBackImportTransaction();
            error_log('[Classrooms import commit] ' . $e->getMessage());
            flash('classrooms_msg', t('msg_classrooms_import_commit_failed'),
                'alert alert-danger');
            redirect(url($this->routeBase() . '/index')
                . '#classrooms-import-preview');
            return;
        }
        unset($_SESSION[$this->importPreviewKey()]);
        $this->log('import', null, (string)($preview['file_name'] ?? ''),
            'استورد ' . ($this->isPlaces() ? 'مستودعات ومكاتب' : 'قاعات دراسية')
            . " من ملف Excel وزامنها مع المواقع: {$roomsDone} مكان، {$itemsDone} عنصر"
            . ($reclassified > 0 ? " — تمت إعادة تصنيف {$reclassified} مكان قائم" : '')
            . ($duplicateSkipped > 0 ? " — تم تخطي {$duplicateSkipped} مكان لأنه معمل قائم بالهوية نفسها" : '')
            . ($labLinked > 0 ? " — تم ربط {$labLinked} صف بمعمل قائم دون إنشاء قاعة" : '')
            . ($labCreated > 0 ? " — تم إنشاء {$labCreated} معمل من صفوف الحصر" : '')
            . ($labSkipped > 0 ? " — تم تخطي {$labSkipped} صف معمل لعدم توفر الصلاحية/النطاق أو تعذر الإنشاء" : '')
            . ($typeOverridden > 0 ? " — غيّر المستخدم نوع {$typeOverridden} صف بالمعاينة" : '')
            . ($userSkipped > 0 ? " — تم تخطي {$userSkipped} صف باختيار المستخدم" : '')
            . ($otherTypeSkipped > 0 ? " — تم تخطي {$otherTypeSkipped} مكان هويته قائمة بنوع آخر دون اختيار صريح" : '')
            . ($mappingSaved > 0 ? " — تم حفظ ربط الاستيراد ({$mappingSaved}) للمرة القادمة" : '')
            . ($mappingCleared > 0 ? " — تم حذف ربط الاستيراد المحفوظ ({$mappingCleared})" : '')
            . ($scopeSkipped > 0 ? " — تم تخطي {$scopeSkipped} مكان خارج نطاق صلاحياته" : '')
            . ($editSkipped > 0 ? " — تم تخطي {$editSkipped} مكان قائم دون صلاحية تعديل قسمه" : '')
            . ($mappingSkipped > 0 ? " — لم يتم حفظ/حذف ربط الاستيراد لعدم توفر صلاحية التعديل" : '')
            . ($typeSkipped > 0 ? " — تم تخطي {$typeSkipped} مكان دون صلاحية إنشاء لنوعه" : ''));
        $doneMessage = t($this->isPlaces() ? 'msg_places_import_done' : 'msg_classrooms_import_done', [
            'rooms' => $roomsDone, 'items' => $itemsDone,
        ]);
        $doneParts = [];
        foreach ([
            'classrooms_import_done_duplicate_skipped' => $duplicateSkipped,
            'classrooms_import_done_lab_linked' => $labLinked,
            'classrooms_import_done_lab_created' => $labCreated,
            'classrooms_import_done_lab_skipped' => $labSkipped,
            'classrooms_import_done_type_overridden' => $typeOverridden,
            'classrooms_import_done_user_skipped' => $userSkipped,
            'classrooms_import_done_other_type_skipped' => $otherTypeSkipped,
            'classrooms_import_done_mapping_saved' => $mappingSaved,
            'classrooms_import_done_mapping_cleared' => $mappingCleared,
            'classrooms_import_done_edit_skipped' => $editSkipped,
            'classrooms_import_done_mapping_skipped' => $mappingSkipped,
            'classrooms_import_done_mapping_no_pattern' => $mappingNoPattern ? 1 : 0,
        ] as $doneKey => $doneCount) {
            if ($doneCount > 0) {
                $doneParts[] = t($doneKey, ['count' => $doneCount]);
            }
        }
        if ($doneParts !== []) {
            $doneMessage .= ' — ' . implode('، ', $doneParts);
        }
        flash('classrooms_msg', $doneMessage);
        redirect(url($this->routeBase() . '/index'));
    }

    public function importClear()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url($this->routeBase() . '/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url($this->routeBase() . '/index'));
        }
        // إلغاء مربوط برمز المعاينة وصاحبها: تبويب قديم ما يمسح
        // معاينة ملف انرفع بعده
        $preview = $_SESSION[$this->importPreviewKey()] ?? null;
        if (is_array($preview) && !empty($preview['parsed'])) {
            $submittedToken = trim(
                (string)($_POST['import_preview_token'] ?? ''));
            if ((int)($preview['owner_id'] ?? 0) !== $this->importUserId()
                || $submittedToken === ''
                || !hash_equals(
                    (string)($preview['preview_token'] ?? ''),
                    $submittedToken)) {
                flash('classrooms_msg',
                    t('msg_classrooms_import_stale_preview'),
                    'alert alert-warning');
                redirect(url($this->routeBase() . '/index')
                    . '#classrooms-import-preview');
                return;
            }
        }
        unset($_SESSION[$this->importPreviewKey()]);
        redirect(url($this->routeBase() . '/index'));
    }
}
