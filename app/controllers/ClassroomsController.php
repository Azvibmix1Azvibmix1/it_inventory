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
    private $allowedLocsCache = false; // false = لم يُحسب بعد

    public function __construct()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.view', 'dashboard/index');
        } elseif (function_exists('requireLogin')) {
            requireLogin();
        }
        $this->roomModel = new Classroom();
    }

    private function log(string $type, ?int $id, string $name, string $note): void
    {
        if (class_exists('ActionLog')) {
            ActionLog::record([
                'module'      => 'classrooms',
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
        $extra = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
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
        $matched = $this->roomModel->classroomLocationIdsForBuildingScope($scope['location_ids'] ?? []);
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
        if ($this->destinationInScope($campus, $building)) {
            return true;
        }
        $existing = $this->roomModel->findByCampusBuildingName($campus, $building, $name);
        return $existing !== null && $this->destinationInScope($campus, $building, $existing);
    }

    private function guardRoom(int $id)
    {
        $room = $this->roomModel->getById($id);
        if (!$room || !$this->roomInScope($room)) {
            flash('classrooms_msg', t('msg_classrooms_not_found'), 'alert alert-danger');
            redirect(url('classrooms/index'));
            return null;
        }
        return $room;
    }

    private function requirePostCsrf(string $back = 'classrooms/index'): bool
    {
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
        if (class_exists('Location') && Location::canMaintainBuildingTree()) {
            $this->roomModel->syncAllLocations();
        }
        $q         = trim((string)($_GET['q'] ?? ''));
        $campus    = trim((string)($_GET['campus'] ?? ''));
        $readiness = trim((string)($_GET['readiness'] ?? ''));
        if (!in_array($readiness, ['', 'ready', 'attention', 'empty'], true)) {
            $readiness = '';
        }
        $allowed = $this->allowedLocs();
        $rooms   = $this->roomModel->getAll($q, $campus, $allowed);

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

        $this->view('classrooms/index', [
            'by_campus' => $byCampus,
            'items_by_room' => $itemsByRoom,
            'campuses'  => $this->roomModel->getCampuses($allowed),
            'q'         => $q,
            'campus'    => $campus,
            'readiness' => $readiness,
            'totals'    => $totals,
            'preview'   => $_SESSION['classrooms_import_preview'] ?? null,
        ]);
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
        $this->view('classrooms/show', [
            'room'  => $room,
            'items' => $this->roomModel->getItems($id),
            'specs' => $this->roomModel->getDeviceSpecs(),
        ]);
    }

    /** إنشاء/تعديل قاعة (POST من مودال) */
    public function save()
    {
        $id = (int)($_POST['id'] ?? 0);
        if (function_exists('requireCan')) {
            requireCan($id > 0 ? 'classrooms.edit' : 'classrooms.create', 'classrooms/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $data = [
            'name'        => trim((string)($_POST['name'] ?? '')),
            'campus'      => trim((string)($_POST['campus'] ?? '')),
            'building'    => $this->normalizeImportBuilding((string)($_POST['building'] ?? '')),
            'capacity'    => max(0, (int)($_POST['capacity'] ?? 0)),
            'location_id' => 0,
            'notes'       => trim((string)($_POST['notes'] ?? '')),
        ];
        // «G» بحقل المبنى أو «G - قاعة 1» بالاسم: مبنى G + قاعة 1
        [$data['building'], $data['name']] = Classroom::normalizeIdentity(
            $data['building'],
            $data['name']
        );
        if ($data['name'] === '') {
            flash('classrooms_msg', t('msg_classrooms_name_required'), 'alert alert-danger');
            redirect(url('classrooms/index'));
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
            redirect(url('classrooms/index'));
            return;
        }
        try {
            if ($id > 0) {
                $data['location_id'] = (int)($before->location_id ?? 0);
                $this->roomModel->update($id, $data);
                $locId = $this->roomModel->syncLocation($id, class_exists('Location') && Location::canMaintainBuildingTree());
                $this->log('update', $id, $data['name'],
                    'عدّل بيانات قاعة دراسية (' . $data['campus'] . ')'
                    . ($locId ? " — موقع #{$locId}" : ''));
                flash('classrooms_msg', t('msg_classrooms_updated'));
                redirect(url('classrooms/show', ['id' => $id]));
            } else {
                $newId = $this->roomModel->create($data);
                $locId = $this->roomModel->syncLocation($newId, class_exists('Location') && Location::canMaintainBuildingTree());
                $templateAdded = 0;
                if (!empty($_POST['apply_template'])) {
                    $templateAdded = $this->roomModel->addTemplateItems(
                        $newId,
                        $data['capacity'] > 0 ? $data['capacity'] : null
                    );
                }
                $this->log('create', $newId, $data['name'],
                    'أضاف قاعة دراسية (' . $data['campus'] . ')'
                    . ($locId ? " — موقع #{$locId}" : '')
                    . ($templateAdded > 0 ? " — قالب التجهيز القياسي: {$templateAdded} عنصر" : ''));
                flash('classrooms_msg', t('msg_classrooms_created'));
                redirect(url('classrooms/show', ['id' => $newId]));
            }
        } catch (Throwable $e) {
            flash('classrooms_msg', t('msg_classrooms_duplicate'), 'alert alert-danger');
            redirect(url('classrooms/index'));
        }
    }

    public function delete()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.delete', 'classrooms/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $id   = (int)($_POST['id'] ?? 0);
        $room = $this->guardRoom($id);
        if (!$room) {
            return;
        }
        $locId = (int)($room->location_id ?? 0);
        if ($this->roomModel->delete($id)) {
            $locDeleted = $this->roomModel->deleteSyncedLocation($locId ?: null);
            $this->log('delete', $id, (string)$room->name,
                'حذف قاعة دراسية وعناصرها (' . (string)$room->campus . ')'
                . ($locDeleted ? ' — وانحذف موقعها معها' : ' — وبقّينا موقعها لأنه مربوط بأشياء ثانية'));
            flash('classrooms_msg', t('msg_classrooms_deleted'));
        }
        redirect(url('classrooms/index'));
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
            requireCan($itemId > 0 ? 'classrooms.edit' : 'classrooms.create', 'classrooms/index');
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
            redirect(url('classrooms/show', ['id' => $roomId]));
            return;
        }
        // منع الدهس الصامت: عنصر بنفس النوع والرقم التسلسلي موجود أصلاً
        $duplicate = $this->roomModel->findDuplicateItem($roomId, $d['item_type'], $d['serial'], $itemId);
        if ($duplicate) {
            flash('classrooms_msg', t('msg_classrooms_item_exists', [
                'item' => Classroom::itemTypeLabel($d['item_type']),
            ]), 'alert alert-warning');
            redirect(url('classrooms/show', ['id' => $roomId]));
            return;
        }
        try {
            if ($itemId > 0) {
                $existing = $this->roomModel->getItemById($itemId);
                if (!$existing || (int)$existing->classroom_id !== $roomId) {
                    flash('classrooms_msg', t('msg_classrooms_not_found'), 'alert alert-danger');
                    redirect(url('classrooms/show', ['id' => $roomId]));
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
        redirect(url('classrooms/show', ['id' => $roomId]));
    }

    public function itemDelete()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.delete', 'classrooms/index');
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
        redirect(url('classrooms/show', ['id' => $roomId]));
    }

    /** تعديل سريع للعدد من أزرار + / − */
    public function itemAdjust()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.edit', 'classrooms/index');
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
        redirect(url('classrooms/show', ['id' => $roomId]));
    }

    /** تغيير حالة العنصر بسرعة من قائمة الحالة بصف العنصر */
    public function itemStatus()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.edit', 'classrooms/index');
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
        redirect(url('classrooms/show', ['id' => $roomId]));
    }

    /** إضافة قالب التجهيز القياسي لقاعة قائمة (الموجود لا يُمس) */
    public function itemTemplate()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.create', 'classrooms/index');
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
        $added = $this->roomModel->addTemplateItems($roomId, $capacity > 0 ? $capacity : null);
        $this->log('create', $roomId, (string)$room->name,
            "أضاف قالب التجهيز القياسي: {$added} عنصر");
        flash('classrooms_msg', t('msg_classrooms_template_added', ['count' => $added]));
        redirect(url('classrooms/show', ['id' => $roomId]));
    }

    /** فتح بلاغ صيانة معبّأ مسبقاً من عنصر قاعة */
    public function ticket()
    {
        if (function_exists('can') && !can('tickets.create')) {
            flash('classrooms_msg', t('msg_classrooms_ticket_no_perm'), 'alert alert-danger');
            redirect(url('classrooms/index'));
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
        if ($item) {
            $subject = t('classrooms_ticket_subject_item', [
                'item' => Classroom::itemTypeLabel((string)$item->item_type),
                'room' => $place,
            ]);
            $description = t('classrooms_ticket_desc_item', [
                'item'   => Classroom::itemTypeLabel((string)$item->item_type),
                'room'   => $place,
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
            $subject = t('classrooms_ticket_subject_room', ['room' => $place]);
            $description = t('classrooms_ticket_desc_room', ['room' => $place]);
        }
        redirect(url('tickets/add', [
            'classroom_id' => $roomId,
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
        $rooms = $this->roomModel->getAll($q, $campus, $allowed);
        $keepIds = [];
        foreach ($rooms as $room) {
            $pct = Classroom::roomReadiness($room);
            if ($readiness === 'ready' && !(Classroom::roomReadinessTotal($room) > 0 && $pct >= 90)) continue;
            if ($readiness === 'empty' && Classroom::roomReadinessTotal($room) !== 0) continue;
            if ($readiness === 'attention' && !(Classroom::roomReadinessTotal($room) > 0 && $pct < 90)) continue;
            $keepIds[(int)$room->id] = $pct;
        }

        $rows = [];
        foreach ($this->roomModel->getAllItemsWithClassroom($allowed) as $r) {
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
            t('classrooms_campus'), t('classrooms_building'), t('classrooms_col_room'),
            t('classrooms_capacity'), t('classrooms_item'), t('classrooms_quantity'),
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
            requireCan('reports.export', 'classrooms/index');
        }
        $rows = $this->exportRows();
        $headers = $this->exportHeaders();
        $widths = [22, 16, 18, 10, 20, 10, 16, 20, 16, 26, 26, 24];

        $byCampus = [];
        foreach ($rows as $r) {
            $c = trim((string)($r->campus ?? '')) !== '' ? (string)$r->campus : t('classrooms_no_campus');
            $byCampus[$c][] = $this->exportRow($r);
        }
        if ($byCampus === []) {
            $byCampus[t('classrooms_title')] = [];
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
        $this->log('export', null, t('classrooms_title'),
            'صدّر القاعات الدراسية ' . ($xlsx !== null ? 'Excel' : 'CSV') . " — {$itemsCount} عنصر");

        if ($xlsx !== null) {
            ExcelExport::send($xlsx, $sheets, 'classrooms_' . date('Y-m-d_His'));
        }
        $this->sendCsv($rows);
    }

    public function exportCsv()
    {
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'classrooms/index');
        }
        $rows = $this->exportRows();
        $this->log('export', null, t('classrooms_title'), 'صدّر القاعات الدراسية CSV');
        $this->sendCsv($rows);
    }

    private function sendCsv(array $rows): void
    {
        $csvRows = [$this->exportHeaders()];
        foreach ($rows as $r) {
            $csvRows[] = $this->exportRow($r);
        }
        ExcelExport::sendCsv($csvRows, 'classrooms_' . date('Y-m-d'));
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
            $rooms = $this->roomModel->getAll($q, $campus, $this->allowedLocs());
        }
        // رابط مطلق نظيف يفتحه جوال المعلم: من URLROOT (بدون /public)
        foreach ($rooms as $room) {
            [$room->building, $room->name] = Classroom::normalizeIdentity(
                (string)($room->building ?? ''),
                (string)($room->name ?? '')
            );
            $room->qr_url = function_exists('absoluteUrl')
                ? absoluteUrl('qr/classroom', ['id' => (int)$room->id])
                : absoluteUrl('qr/classroom', ['id' => (int)$room->id]);
        }
        $this->view('classrooms/qr_stickers', ['rooms' => $rooms]);
    }

    public function printList()
    {
        // كشف جماعي بنفس بيانات التصدير: صلاحية التصدير، مو العرض بس
        if (function_exists('requireCan')) {
            requireCan('reports.export', 'classrooms/index');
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

        $this->view('classrooms/print', [
            'by_campus' => $byCampus,
            'totals'    => $totals,
            'filters'   => [
                'q' => trim((string)($_GET['q'] ?? '')),
                'campus' => trim((string)($_GET['campus'] ?? '')),
                'readiness' => trim((string)($_GET['readiness'] ?? '')),
            ],
        ]);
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
            'السعة' => 'capacity', 'سعة القاعة' => 'capacity', 'عدد الطلاب' => 'capacity',
            'السعة (طالب)' => 'capacity', 'سعة (طالب)' => 'capacity',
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
            'ملاحظات القاعة' => 'room_notes', 'room notes' => 'room_notes',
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

    /** توحيد نوع العنصر: المرادفات العربية/الإنجليزية ترجع للمفتاح الجاهز */
    private function normalizeItemType(string $type): string
    {
        $t = $this->normalizeArabicForMatch($type);
        $synonyms = [
            'teacher_computer' => ['teacher_computer', 'كمبيوتر معلم', 'كمبيوتر المعلم', 'حاسب معلم',
                'حاسب المعلم', 'جهاز معلم', 'جهاز المعلم', 'كمبيوتر', 'حاسب', 'teacher computer',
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
        ];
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
        $s = $this->normalizeArabicForMatch($status);
        $map = [
            'working' => ['working', 'شغال', 'يعمل', 'تعمل', 'نظيف', 'نظيفة', 'جيدة', 'جيد',
                'سليم', 'جاهز', 'ok', 'good'],
            'needs_maintenance' => ['needs_maintenance', 'needs maintenance', 'يحتاج صيانة',
                'تحتاج صيانة', 'يحتاج إلى صيانة', 'تحتاج إلى صيانة', 'صيانة',
                'يحتاج إلى نظافة', 'تحتاج إلى نظافة', 'تحتاج إلى تنظيف', 'يحتاج إلى تنظيف',
                'تحتاج تنظيف', 'يحتاج تنظيف', 'تحتاج إلى تغير', 'يحتاج إلى تغير',
                'تحتاج إلى تغيير', 'يحتاج إلى تغيير', 'maintenance', 'under maintenance'],
            'missing' => ['missing', 'ناقص', 'مفقود', 'غير موجود', 'يوجد نقص في العدد',
                'نقص في العدد', 'not available'],
            'damaged' => ['damaged', 'تالف', 'معطل', 'خربان', 'مكسور', 'مقطوعة', 'مقطوع',
                'لا يعمل', 'لا تعمل', 'broken', 'faulty'],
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
        return 'working';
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
        $generic = $sheet === ''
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
                if (preg_match('/^A(\d+)-/i', $code, $m)) {
                    return $this->normalizeImportBuilding($m[1] === '211' ? 'مباني A2-11' : 'مبنى ' . $m[1]);
                }
            }
        }
        return $this->normalizeImportBuilding($sheet);
    }

    /**
     * قراءة ورقة حصر عسفان: أعمدة mach_name و(floor) وvul وtype وx2
     * وS N وModel وManufac وremark وcode. صف فيه mach_name هو القاعة
     * (vul سعتها)، والصفوف اللي تحته عناصرها لين القاعة اللي بعدها.
     * كل ورقة مبنى بمقر عسفان. تعيد null إذا الورقة مو بهالصيغة.
     */
    private function parseAsfanSheet(string $sheetName, array $rows, string $fileName, string $campus = 'عسفان'): ?array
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
        $campus = trim($campus) !== '' ? trim($campus) : 'عسفان';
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
                // «قاعة(301)» و«قاعة رقم 1» تصير «قاعة 301» و«قاعة 1»
                $roomName = preg_replace('/\s+/u', ' ', $roomRaw) ?? $roomRaw;
                if (preg_match('/^قاعة\s*\(?\s*(\d+)\s*\)?$/u', $roomName, $m)
                    || preg_match('/^قاعة\s+رقم\s+(\d+)$/u', $roomName, $m)) {
                    $roomName = 'قاعة ' . $m[1];
                }
                $noteParts = [];
                $floor = $this->cleanImportPlaceholder($cell($row, $col, 'floor'));
                if ($floor !== '') {
                    $noteParts[] = $floor;
                }
                $roomType = $this->cleanImportPlaceholder($cell($row, $col, 'type'));
                if ($roomType !== '' && $roomType !== 'قاعة') {
                    $noteParts[] = $roomType;
                }
                $currentKey = $campus . '|' . $building . '|' . $roomName;
                if (!isset($rooms[$currentKey])) {
                    $rooms[$currentKey] = [
                        'campus' => $campus,
                        'building' => $building,
                        'name' => mb_substr($roomName, 0, 190),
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
            $itemType = $this->normalizeItemType($remark);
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
                $item['quantity'] += (int)$old['quantity'];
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

        $campus = $meta['campus'] !== ''
            ? $this->normalizeImportCampus($meta['campus']) : 'الرئيسي';
        $buildingRaw = $meta['building'] !== '' ? $meta['building'] : trim($sheetName);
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
            'teacher_computer' => ['teacher_computer', 'كمبيوتر المعلم'],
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

            $key = $campus . '|' . $building . '|' . $roomName;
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
        try {
            $existing = $this->roomModel->getCampuses() ?: [];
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

    public function importPreview()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.create', 'classrooms/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        if (empty($_FILES['classrooms_file']['tmp_name'])
            || !is_uploaded_file($_FILES['classrooms_file']['tmp_name'])) {
            flash('classrooms_msg', t('msg_classrooms_import_choose'), 'alert alert-danger');
            redirect(url('classrooms/index'));
            return;
        }
        if ((int)($_FILES['classrooms_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
            || (int)($_FILES['classrooms_file']['size'] ?? 0) > 10 * 1024 * 1024) {
            flash('classrooms_msg', t('msg_classrooms_import_unreadable'), 'alert alert-danger');
            redirect(url('classrooms/index'));
            return;
        }
        $fileName = (string)($_FILES['classrooms_file']['name'] ?? '');
        $ext      = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            flash('classrooms_msg', t('msg_classrooms_import_xlsx_only'), 'alert alert-danger');
            redirect(url('classrooms/index'));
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
            redirect(url('classrooms/index'));
            return;
        }
        $hiddenSkipped = class_exists('XlsxReader') && method_exists('XlsxReader', 'hiddenSheetsSkipped')
            ? XlsxReader::hiddenSheetsSkipped() : 0;

        $parsed  = [];   // "campus|building|name" => room data + items
        $skipped = 0;
        $scopeSkipped = 0;
        $sheetStats = [];
        $tourInfo = null;
        $asfanInfo = null;
        // مقر عسفان الموجود يغلب الاسم الافتراضي، والمعاينة تسميه
        $asfanCampus = $this->roomModel->resolveCampusContaining('عسفان', 'عسفان');
        foreach ($sheets as $sheetName => $rows) {
            $sheetCampus = $this->resolveSheetCampus((string)$sheetName);
            // ورقة القوائم المنسدلة بملف الجولة ليست قاعات
            if (mb_strtolower($sheetCampus) === 'lists') {
                continue;
            }
            // حصر عسفان أولاً (أعمدته مميزة)، ثم الجولة، ثم الصيغة العادية
            $asfan = $this->parseAsfanSheet(trim((string)$sheetName), (array)$rows, $fileName, $asfanCampus);
            $tour = $asfan ?? $this->parseTourSheet(trim((string)$sheetName), (array)$rows);
            if ($tour !== null) {
                if ($asfan !== null) {
                    if ($asfanInfo === null) {
                        $asfanInfo = ['campus' => $tour['campus'], 'buildings' => []];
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
                        if (!$this->importDestinationInScope(
                            (string)($roomData['campus'] ?? $tour['campus']),
                            (string)($roomData['building'] ?? ''),
                            (string)($roomData['name'] ?? ''))) {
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
            $last = ['campus' => '', 'building' => '', 'room_name' => ''];
            for ($i = $headerIdx + 1; $i < count($rows); $i++) {
                $row = (array)$rows[$i];
                if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) {
                    continue;
                }
                $assoc = [];
                foreach ($colMap as $ci => $field) {
                    $assoc[$field] = trim((string)($row[$ci] ?? ''));
                }
                foreach (['campus', 'building', 'room_name'] as $carry) {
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
                $roomName = ctype_digit($rawRoom) ? 'قاعة ' . $rawRoom : $rawRoom;
                [$building, $roomName] = Classroom::normalizeIdentity($building, $roomName);
                if (!$this->importDestinationInScope($campus, $building, $roomName)) {
                    $scopeSkipped++;
                    $sheetSkipped++;
                    continue;
                }
                $key = $campus . '|' . $building . '|' . $roomName;
                if (!isset($parsed[$key])) {
                    $parsed[$key] = [
                        'campus'   => $campus,
                        'building' => $building,
                        'name'     => $roomName,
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
                $specName = mb_substr(trim((string)($assoc['spec_name'] ?? '')), 0, 190);
                $specUnlinked = in_array(mb_strtolower($specName),
                    ['مو مربوط بنوع', 'not linked to a type',
                     mb_strtolower(trim(t('classrooms_device_type_none')))], true);
                $parsed[$key]['items'][] = [
                    'item_type'   => $this->normalizeItemType($itemType),
                    'quantity'    => $qtyRaw === '' ? 1 : $this->parseCount($qtyRaw),
                    'status'      => $this->normalizeStatusText((string)($assoc['status'] ?? '')),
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
            flash('classrooms_msg', t('msg_classrooms_import_empty'), 'alert alert-warning');
            redirect(url('classrooms/index'));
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

        $newRooms = $updRooms = $newItems = $updItems = 0;
        foreach ($parsed as $roomData) {
            $existing = $this->roomModel->findByCampusBuildingName(
                $roomData['campus'], $roomData['building'], $roomData['name']
            );
            if ($existing) {
                $updRooms++;
                $existingItems = $this->roomModel->getItems((int)$existing->id);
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

        $_SESSION['classrooms_import_preview'] = [
            'file_name' => $fileName,
            'parsed'    => array_values($parsed),
            'sheets'    => $sheetStats,
            'tour'      => $tourInfo,
            'asfan'     => $asfanInfo,
            'stats'     => [
                'new_rooms' => $newRooms, 'upd_rooms' => $updRooms,
                'new_items' => $newItems, 'upd_items' => $updItems,
                'skipped' => $skipped, 'scope_skipped' => $scopeSkipped,
            ],
        ];
        if ($hiddenSkipped > 0) {
            flash('classrooms_msg', t('msg_xlsx_hidden_sheets_skipped', ['count' => $hiddenSkipped]),
                'alert alert-warning');
        }
        redirect(url('classrooms/index') . '#classrooms-import-preview');
    }

    public function importCommit()
    {
        if (function_exists('requireCan')) {
            requireCan('classrooms.create', 'classrooms/index');
        }
        if (!$this->requirePostCsrf()) {
            return;
        }
        $preview = $_SESSION['classrooms_import_preview'] ?? null;
        if (!$preview || empty($preview['parsed'])) {
            flash('classrooms_msg', t('msg_classrooms_import_no_preview'), 'alert alert-warning');
            redirect(url('classrooms/index'));
            return;
        }
        $roomsDone = $itemsDone = $scopeSkipped = 0;
        $asfanCampus = !empty($preview['asfan'])
            ? $this->roomModel->resolveCampusContaining('عسفان', 'عسفان') : null;
        foreach ($preview['parsed'] as $roomData) {
            // جلسات معاينة قديمة قد تحمل «بدون مقر» كمقر: لا نزرعه حقيقياً
            $roomData['campus'] = $this->normalizeImportCampus((string)($roomData['campus'] ?? ''));
            if ($asfanCampus !== null && mb_stripos((string)$roomData['campus'], 'عسفان') !== false) {
                $roomData['campus'] = $asfanCampus;
            }
            [$roomData['building'], $roomData['name']] = Classroom::normalizeIdentity((string)($roomData['building'] ?? ''), (string)($roomData['name'] ?? ''));
            $existing = $this->roomModel->findByCampusBuildingName(
                (string)$roomData['campus'], (string)$roomData['building'], (string)$roomData['name']
            );
            if (!$this->destinationInScope(
                (string)$roomData['campus'], (string)$roomData['building'], $existing)) {
                $scopeSkipped++;
                continue;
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
                    || trim((string)($existing->name ?? '')) !== (string)$roomData['name']) {
                    $this->roomModel->update($roomId, [
                        'name' => (string)$roomData['name'],
                        'campus' => (string)$existing->campus,
                        'building' => (string)$roomData['building'],
                        'capacity' => $capacity,
                        'location_id' => (int)($existing->location_id ?? 0),
                        'notes' => $notes,
                    ]);
                }
            } else {
                $roomId = $this->roomModel->create([
                    'name' => (string)$roomData['name'],
                    'campus' => (string)$roomData['campus'],
                    'building' => (string)$roomData['building'],
                    'capacity' => (int)($roomData['capacity'] ?? 0),
                    'notes' => (string)($roomData['notes'] ?? ''),
                ]);
            }
            $this->roomModel->syncLocation($roomId, class_exists('Location') && Location::canMaintainBuildingTree());
            $roomsDone++;
            $existingItems = $existing ? $this->roomModel->getItems($roomId) : [];
            foreach (($roomData['items'] ?? []) as $item) {
                $item = is_array($item) ? $item : [];
                if ((!empty($item['preserve_quantity']) || !empty($item['preserve_status']))
                    && $existing) {
                    $oldItem = $this->importExistingItemMatch($existingItems, $item);
                    if ($oldItem) {
                        if (!empty($item['preserve_quantity'])) {
                            // تحديث نفس العنصر برقمه التسلسلي وعدده المعروف
                            $item['serial'] = (string)($oldItem->serial ?? '');
                            if ((int)($oldItem->quantity ?? 0) > 0) {
                                $item['quantity'] = (int)$oldItem->quantity;
                            }
                        }
                        if (!empty($item['preserve_status'])) {
                            $item['status'] = (string)($oldItem->status ?? 'working');
                        }
                    }
                }
                unset($item['preserve_quantity'], $item['preserve_status']);
                $this->roomModel->addItem($roomId, $item);
                $itemsDone++;
            }
        }
        unset($_SESSION['classrooms_import_preview']);
        $this->log('import', null, (string)($preview['file_name'] ?? ''),
            "استورد قاعات دراسية من ملف Excel وزامنها مع المواقع: {$roomsDone} قاعة، {$itemsDone} عنصر"
            . ($scopeSkipped > 0 ? " — تخطينا {$scopeSkipped} قاعة برا نطاق صلاحياته" : ''));
        flash('classrooms_msg', t('msg_classrooms_import_done', [
            'rooms' => $roomsDone, 'items' => $itemsDone,
        ]));
        redirect(url('classrooms/index'));
    }

    public function importClear()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            redirect(url('classrooms/index'));
            return;
        }
        if (function_exists('verify_csrf')) {
            verify_csrf(url('classrooms/index'));
        }
        unset($_SESSION['classrooms_import_preview']);
        redirect(url('classrooms/index'));
    }
}
